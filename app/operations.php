<?php
declare(strict_types=1);
// Preserve the legacy outbox table for existing databases; no sender or enqueue path uses it.
function upgradeSchema(PDO $db):void {
 if($db->query("SELECT value FROM settings WHERE key='schema_version'")->fetchColumn()==='2')return;
 $db->exec('BEGIN IMMEDIATE');
 try{
 if($db->query("SELECT value FROM settings WHERE key='schema_version'")->fetchColumn()!=='2'){
 $columns=array_column($db->query('PRAGMA table_info(gauges)')->fetchAll(),'name');
 if(!in_array('archived',$columns,true))$db->exec('ALTER TABLE gauges ADD COLUMN archived INTEGER NOT NULL DEFAULT 0');
 $db->exec("CREATE TABLE IF NOT EXISTS events(id INTEGER PRIMARY KEY,name TEXT NOT NULL,location TEXT NOT NULL,started INTEGER NOT NULL,status TEXT NOT NULL DEFAULT 'active',description TEXT NOT NULL DEFAULT '',updated INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS reports(id INTEGER PRIMARY KEY,event_id INTEGER NOT NULL REFERENCES events(id),number INTEGER NOT NULL,status TEXT NOT NULL DEFAULT 'draft',version INTEGER NOT NULL DEFAULT 1,body TEXT NOT NULL,snapshot TEXT,created INTEGER NOT NULL,updated INTEGER NOT NULL,finalized INTEGER,UNIQUE(event_id,number));
 CREATE TRIGGER IF NOT EXISTS reports_frozen_update BEFORE UPDATE ON reports WHEN OLD.status='final' BEGIN SELECT RAISE(ABORT,'Final reports are immutable'); END;
 CREATE TRIGGER IF NOT EXISTS reports_frozen_delete BEFORE DELETE ON reports WHEN OLD.status='final' BEGIN SELECT RAISE(ABORT,'Final reports are immutable'); END;
 CREATE TABLE IF NOT EXISTS attachments(id INTEGER PRIMARY KEY,report_id INTEGER NOT NULL REFERENCES reports(id),name TEXT NOT NULL,mime TEXT NOT NULL,file TEXT NOT NULL,sha256 TEXT NOT NULL,bytes INTEGER NOT NULL,created INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS alert_state(gauge_id INTEGER PRIMARY KEY REFERENCES gauges(id),state TEXT NOT NULL,updated INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS notifications(id INTEGER PRIMARY KEY,created INTEGER NOT NULL,kind TEXT NOT NULL,payload TEXT NOT NULL,acknowledged INTEGER NOT NULL DEFAULT 0);
 CREATE TABLE IF NOT EXISTS outbox(id INTEGER PRIMARY KEY,notification_id INTEGER NOT NULL UNIQUE REFERENCES notifications(id),status TEXT NOT NULL DEFAULT 'pending',attempts INTEGER NOT NULL DEFAULT 0,next_try INTEGER NOT NULL,locked_until INTEGER NOT NULL DEFAULT 0,error TEXT);
 CREATE TABLE IF NOT EXISTS audit(id INTEGER PRIMARY KEY,created INTEGER NOT NULL,action TEXT NOT NULL,detail TEXT NOT NULL);
 INSERT INTO settings(key,value) VALUES('schema_version','2') ON CONFLICT(key) DO UPDATE SET value='2';");
 }
 $db->exec('COMMIT');
 }catch(Throwable $e){$db->exec('ROLLBACK');throw $e;}
}
function transaction(callable $work):mixed {
 $db=db();$db->exec('BEGIN IMMEDIATE');try{$value=$work();$db->exec('COMMIT');return $value;}catch(Throwable $e){$db->exec('ROLLBACK');throw $e;}
}
function audit(string $action,array $detail):void {$actor=currentUser();if($actor)$detail['actor']=['id'=>$actor['id'],'username'=>$actor['username'],'name'=>$actor['name'],'role'=>$actor['role']];query('INSERT INTO audit(created,action,detail) VALUES(?,?,?)',[time(),$action,json_encode($detail,JSON_THROW_ON_ERROR)]);}
function optionalText(mixed $value,int $max=12000):string {if(!is_string($value)||strlen($value)>$max)throw new InvalidArgumentException('Text field is invalid or too long.');return trim($value);}
function isoTime(mixed $value):int {
 $s=textField($value,64);if(!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:\d{2})$/',$s))throw new InvalidArgumentException('Timestamp requires ISO format with timezone.');
 try{$d=new DateTimeImmutable($s);$errors=DateTimeImmutable::getLastErrors();}catch(Throwable){throw new InvalidArgumentException('Invalid timestamp.');}
 if(($errors&&($errors['warning_count']||$errors['error_count']))||$d->getTimestamp()<0)throw new InvalidArgumentException('Invalid calendar timestamp.');return $d->getTimestamp();
}
function deleteDashboard(int $id,string $name):int {
 return transaction(function()use($id,$name){$d=query('SELECT * FROM dashboards WHERE id=?',[$id])->fetch();if(!$d||$d['name']!==$name)throw new InvalidArgumentException('Dashboard changed or was removed. Reload and confirm its current name.');if((int)query('SELECT COUNT(*) FROM dashboards')->fetchColumn()<=1)throw new InvalidArgumentException('Keep at least one dashboard. Create another before deleting this one.');query('DELETE FROM dashboards WHERE id=?',[$id]);audit('dashboard.deleted',['id'=>$id,'name'=>$name]);return (int)query('SELECT MIN(id) FROM dashboards')->fetchColumn();});
}
function editGauge(array $in):void {
 $g=gauge((int)($in['id']??0));$name=textField($in['name']??'');$ref=$g['source']==='manual'?textField($in['reference']??''):$g['reference'];
 transaction(function()use($g,$name,$ref){query('UPDATE gauges SET name=?,reference=? WHERE id=?',[$name,$ref,$g['id']]);audit('gauge.edited',['id'=>$g['id'],'old_name'=>$g['name'],'name'=>$name,'old_reference'=>$g['reference'],'reference'=>$ref]);});
}
function archiveGauge(int $id,bool $archived):void {
 gauge($id);transaction(function()use($id,$archived){query('UPDATE gauges SET archived=? WHERE id=?',[(int)$archived,$id]);audit($archived?'gauge.archived':'gauge.restored',['id'=>$id]);});
}
function deleteGauge(int $id,string $confirmation):void {
 transaction(function()use($id,$confirmation){
 $g=gauge($id);if($confirmation!=="DELETE $id")throw new InvalidArgumentException('Type DELETE followed by the gauge ID to confirm.');
 foreach(query('SELECT body FROM reports')->fetchAll() as $report){$body=json_decode($report['body'],true,32,JSON_THROW_ON_ERROR);if(in_array($id,$body['gauges']??[],true))throw new InvalidArgumentException('This gauge is used by a SITREP. Archive it instead to retain report history.');}
 foreach(query('SELECT id,tiles FROM dashboards')->fetchAll() as $d){$tiles=json_decode($d['tiles'],true,32,JSON_THROW_ON_ERROR);$keep=array_values(array_filter($tiles,fn($t)=>($t['type']??'')==='camera'||(int)($t['gauge']??0)!==$id));if(count($keep)!==count($tiles))query('UPDATE dashboards SET tiles=? WHERE id=?',[json_encode($keep,JSON_THROW_ON_ERROR),$d['id']]);}
 query('DELETE FROM alert_state WHERE gauge_id=?',[$id]);query('DELETE FROM readings WHERE gauge_id=?',[$id]);query('DELETE FROM gauges WHERE id=?',[$id]);audit('gauge.deleted',['id'=>$id,'name'=>$g['name'],'station'=>$g['station'],'series'=>$g['series']]);
 });
}
function ensureNewSensor(string $station,string $series):void {
 $existing=query("SELECT id,archived FROM gauges WHERE source='usgs' AND station=? AND series=?",[$station,$series])->fetch();
 if($existing)throw new InvalidArgumentException('This sensor is already saved as gauge #'.$existing['id'].($existing['archived']?' (archived; restore it in Gauge settings).':'. Select another sensor or use the existing gauge.'));
}
function historyWhere(array $in):array {
 $id=(int)($in['id']??0);$g=gauge($id);$start=isoTime($in['start']??'');$end=isoTime($in['end']??'');if($start>$end)throw new InvalidArgumentException('History start must precede end.');
 $unit=optionalText($in['unit']??$g['unit'],30);$ref=optionalText($in['reference']??$g['reference'],160);
 return [$g,'gauge_id=? AND observed>=? AND observed<=? AND unit=? AND reference=?',[$id,$start,$end,$unit,$ref]];
}
function sampleReadings(string $where,array $args,int $limit=1000):array {
 $count=(int)query('SELECT COUNT(*) FROM readings WHERE '.$where,$args)->fetchColumn();
 if($count<=$limit)return ['count'=>$count,'sampled'=>false,'rows'=>query('SELECT * FROM readings WHERE '.$where.' ORDER BY observed,id',$args)->fetchAll()];
 // Keep min/max in each bucket so brief peaks remain visible. SQLite windows bound the returned payload.
 $buckets=(int)floor($limit/2);
 $sql='WITH ordered AS (SELECT *,CAST((ROW_NUMBER() OVER (ORDER BY observed,id)-1)*?/? AS INTEGER) AS bucket FROM readings WHERE '.$where.'), ranked AS (SELECT *,ROW_NUMBER() OVER(PARTITION BY bucket ORDER BY value,id) AS low,ROW_NUMBER() OVER(PARTITION BY bucket ORDER BY value DESC,id) AS high FROM ordered) SELECT id,gauge_id,observed,value,unit,reference,observer,quality FROM ranked WHERE low=1 OR high=1 ORDER BY observed,id';
 return ['count'=>$count,'sampled'=>true,'rows'=>query($sql,[$buckets,$count,...$args])->fetchAll()];
}
function historyData(array $in):array {
 [$g,$where,$args]=historyWhere($in);$page=max(1,(int)($in['page']??1));$plot=sampleReadings($where,$args);
 $plot['page']=$page;$plot['page_size']=100;$plot['records']=query('SELECT * FROM readings WHERE '.$where.' ORDER BY observed DESC,id DESC LIMIT 100 OFFSET ?', [...$args,($page-1)*100])->fetchAll();$plot['gauge']=$g;
 $plot['references']=query('SELECT DISTINCT unit,reference FROM readings WHERE gauge_id=? ORDER BY unit,reference',[$g['id']])->fetchAll();return $plot;
}
function csvSafe(mixed $v):string {$s=(string)$v;return preg_match('/^[\s]*[=+@-]/u',$s)?"'".$s:$s;}
function exportHistory(array $in):never {
 [$g,$where,$args]=historyWhere($in);header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="river-history-'.$g['id'].'.csv"');header('Cache-Control: no-store');
 session_write_close();$f=fopen('php://output','wb');fputcsv($f,['gauge','observed_utc','value','unit','reference','observer','quality'],',','"','');
 $s=query('SELECT * FROM readings WHERE '.$where.' ORDER BY observed,id',$args);while($r=$s->fetch())fputcsv($f,[csvSafe($g['name']),gmdate('Y-m-d\TH:i:s\Z',$r['observed']),$r['value'],csvSafe($r['unit']),csvSafe($r['reference']),csvSafe($r['observer']),csvSafe($r['quality'])],',','"','');fclose($f);exit;
}
function searchStations(array $in):array {
 $name=optionalText($in['name']??'',100);$state=optionalText($in['state']??'',60);$bbox=optionalText($in['bbox']??'',150);if($name===''&&$state===''&&$bbox==='')throw new InvalidArgumentException('Enter a name, state name, or bounding box.');
 $filter=["agency_code='USGS'"];
 if($name!==''){if(strpbrk($name,'%_')!==false)throw new InvalidArgumentException('Search text must not contain wildcard characters.');$variants=array_unique([$name,strtoupper($name),strtolower($name),ucwords(strtolower($name))]);$clauses=[];foreach($variants as $variant)$clauses[]="monitoring_location_name LIKE '%".str_replace("'","''",$variant)."%'";$filter[]='('.implode(' OR ',$clauses).')';}
 if($state!=='')$filter[]="state_name='".str_replace("'","''",$state)."'";
 $params=['filter'=>implode(' AND ',$filter),'filter-lang'=>'cql2-text'];
 if($bbox!==''){$coords=explode(',',$bbox);if(count($coords)!==4)throw new InvalidArgumentException('Bounding box needs west,south,east,north.');$v=array_map('finiteValue',$coords);if($v[0]<-180||$v[2]>180||$v[1]<-90||$v[3]>90||$v[0]>=$v[2]||$v[1]>=$v[3])throw new InvalidArgumentException('Invalid geographic bounds.');$params['bbox']=implode(',',$v);}
 $features=usgs('monitoring-locations',$params);$out=[];foreach($features as $f){$p=$f['properties']??[];if(!preg_match('/^USGS-\d{8,15}$/',$p['id']??''))continue;$out[]=['id'=>$p['id'],'name'=>$p['monitoring_location_name']??$p['id'],'state'=>$p['state_name']??'','county'=>$p['county_name']??'','coordinates'=>$f['geometry']['coordinates']??null];}
 return ['stations'=>$out];
}
function eventRecord(int $id):array {$e=query('SELECT * FROM events WHERE id=?',[$id])->fetch();if(!$e)throw new InvalidArgumentException('Flood event not found.');return $e;}
function saveEvent(array $in):int {
 $id=(int)($in['id']??0);$name=textField($in['name']??'');$location=textField($in['location']??'',300);$started=timestamp($in['started']??'');$status=$in['status']??'active';if(!in_array($status,['active','monitoring','closed'],true))throw new InvalidArgumentException('Unknown event status.');$description=optionalText($in['description']??'');
 return transaction(function()use($id,$name,$location,$started,$status,$description){$before=$id?requireLiveEvent($id):null;$fields=['name'=>$name,'location'=>$location,'started'=>$started,'status'=>$status,'description'=>$description];$changed=[];foreach($fields as $key=>$value)if(!$before||$before[$key]!==$value)$changed[]=$key;
 if($id)query('UPDATE events SET name=?,location=?,started=?,status=?,description=?,updated=? WHERE id=?',[$name,$location,$started,$status,$description,time(),$id]);else{query('INSERT INTO events(name,location,started,status,description,updated) VALUES(?,?,?,?,?,?)',[$name,$location,$started,$status,$description,time()]);$id=(int)db()->lastInsertId();}
 audit('event.saved',['id'=>$id,'event_id'=>$id,'event_name'=>$name,'operation'=>$before?'updated':'created','status'=>$status,'previous_status'=>$before['status']??null,'changed_fields'=>$changed]);return $id;});
}

function reportRecord(int $id):array {$r=query('SELECT * FROM reports WHERE id=?',[$id])->fetch();if(!$r)throw new InvalidArgumentException('SITREP not found.');$r['body']=json_decode($r['body'],true,64,JSON_THROW_ON_ERROR);$r['snapshot']=$r['snapshot']?json_decode($r['snapshot'],true,64,JSON_THROW_ON_ERROR):null;return $r;}
function reportBody(array $in):array {
 $b=['preparer'=>textField($in['preparer']??'',160),'start'=>isoTime($in['start']??''),'end'=>timestamp($in['end']??'')];if($b['start']>$b['end'])throw new InvalidArgumentException('Reporting period must have start before end.');
 foreach(['summary','changes','impacts','actions','resources','needs','next_steps'] as $key)$b[$key]=optionalText($in[$key]??'');
 $b['next_update']=empty($in['next_update'])?null:isoTime($in['next_update']);if($b['next_update']!==null&&$b['next_update']<$b['end'])throw new InvalidArgumentException('Next update must follow the reporting period.');
 $ids=$in['gauges']??[];if(!is_array($ids)||count($ids)>50)throw new InvalidArgumentException('Choose at most 50 gauges.');$b['include_rain']=!empty($in['include_rain']);$b['gauges']=array_values(array_unique(array_map('intval',$ids)));foreach($b['gauges'] as $id)gauge($id);
 $b['cameras']=[];foreach($in['cameras']??[] as $c){if(count($b['cameras'])>=20)throw new InvalidArgumentException('Maximum 20 camera observations.');$tile=validateTiles([['type'=>'camera','name'=>$c['name']??'','url'=>$c['url']??'','mode'=>'snapshot','refresh'=>30]])[0];$b['cameras'][]=['name'=>$tile['name'],'url'=>$tile['url'],'observed'=>timestamp($c['observed']??''),'observer'=>textField($c['observer']??''),'observation'=>textField($c['observation']??'',4000)];}
 return $b;
}
function saveReport(array $in):int {
 $id=(int)($in['id']??0);$event=(int)($in['event_id']??0);$b=reportBody($in);
 return transaction(function()use($id,$event,$b,$in){requireLiveEvent($event);if($id){$r=requireLiveReport($id);recordReportRevision($r,'baseline');if($r['status']!=='draft'||$r['event_id']!==$event)throw new InvalidArgumentException('Only draft reports can be edited within their event.');if((int)($in['version']??0)!==$r['version'])throw new InvalidArgumentException('Another operator changed this draft. Reload it before saving.');query('UPDATE reports SET body=?,version=version+1,updated=? WHERE id=?',[json_encode($b),time(),$id]);}else{$n=(int)query('SELECT COALESCE(MAX(number),0)+1 FROM reports WHERE event_id=?',[$event])->fetchColumn();query('INSERT INTO reports(event_id,number,body,created,updated) VALUES(?,?,?,?,?)',[$event,$n,json_encode($b),time(),time()]);$id=(int)db()->lastInsertId();}$saved=reportRecord($id);recordReportRevision($saved,!empty($in['autosave'])?'autosave':'save');audit('sitrep.draft_saved',['id'=>$id,'event_id'=>$event,'event_name'=>eventRecord($event)['name'],'number'=>$saved['number'],'version'=>$saved['version'],'preparer'=>$b['preparer']]);return $id;});
}
function reportSnapshot(array $r):array {
 $b=$r['body'];$out=['branding'=>reportBranding(),'rain'=>!empty($b['include_rain'])?rainSnapshot($b['start'],$b['end']):[],'rain_totals'=>!empty($b['include_rain'])?array_map(fn($station)=>rainfallTotal($station['id'],$b['start'],$b['end']),query('SELECT id FROM rain_stations WHERE selected=1 ORDER BY id LIMIT 50')->fetchAll()):[],'extended_rain'=>!empty($b['include_rain'])?query('SELECT * FROM extended_rain WHERE end>=? AND end<=? ORDER BY end DESC LIMIT 1000',[$b['start'],$b['end']])->fetchAll():[],'event'=>eventRecord($r['event_id']),'captured'=>time(),'as_of'=>$b['end'],'gauges'=>[],'cameras'=>$b['cameras'],'attachments'=>query('SELECT id,name,mime,sha256,bytes,created FROM attachments WHERE report_id=? ORDER BY id',[$r['id']])->fetchAll()];
 foreach($b['gauges'] as $id){$g=gauge($id);$rows=query('SELECT * FROM readings WHERE gauge_id=? AND unit=? AND reference=? AND observed<=? ORDER BY observed DESC LIMIT 1000',[$id,$g['unit'],$g['reference'],$b['end']])->fetchAll();$g['state']=state($g,$rows,$b['end']);$g['plot']=sampleReadings('gauge_id=? AND unit=? AND reference=? AND observed>=? AND observed<=?',[$id,$g['unit'],$g['reference'],$b['start'],$b['end']],600);$out['gauges'][]=$g;}
 return $out;
}
function finalizeReport(int $id,int $version):array {
 if(PHP_SAPI!=='cli'&&!canReview())throw new RuntimeException('Reviewer or administrator access required.',403);
 return transaction(function()use($id,$version){$r=requireLiveReport($id);if($r['status']!=='draft')throw new InvalidArgumentException('SITREP already finalized. Create a new report for corrections.');if($r['version']!==$version)throw new InvalidArgumentException('Draft changed. Reload before finalizing.');if($r['body']['summary']==='')throw new InvalidArgumentException('A situation summary is required before finalization.');recordReportRevision($r,'before-finalization');$s=reportSnapshot($r);query("UPDATE reports SET status='final',snapshot=?,finalized=?,updated=?,version=version+1 WHERE id=?",[json_encode($s),time(),time(),$id]);audit('sitrep.finalized',['id'=>$id,'event_id'=>$r['event_id'],'event_name'=>$s['event']['name'],'number'=>$r['number'],'version'=>$r['version']+1,'preparer'=>$r['body']['preparer']]);notify('sitrep.finalized',['report_id'=>$id,'event'=>$s['event']['name'],'number'=>$r['number']]);recordReportRevision(reportRecord($id),'finalized');return reportRecord($id);});
}
function notify(string $kind,array $payload):int {
 query('INSERT INTO notifications(created,kind,payload) VALUES(?,?,?)',[time(),$kind,json_encode($payload,JSON_THROW_ON_ERROR)]);$id=(int)db()->lastInsertId();queueAlertEmail($id,$kind);return $id;
}
function evaluateAlerts():int {
 $count=0;foreach(query('SELECT * FROM gauges WHERE archived=0')->fetchAll() as $g){$rows=query('SELECT * FROM readings WHERE gauge_id=? AND unit=? AND reference=? ORDER BY observed DESC LIMIT 1000',[$g['id'],$g['unit'],$g['reference']])->fetchAll();$s=state($g,$rows,time());
 $count+=transaction(function()use($g,$s){$old=query('SELECT state FROM alert_state WHERE gauge_id=?',[$g['id']])->fetchColumn();if($old===$s['status'])return 0;query('INSERT INTO alert_state VALUES(?,?,?) ON CONFLICT(gauge_id) DO UPDATE SET state=excluded.state,updated=excluded.updated',[$g['id'],$s['status'],time()]);if($old===false&&$s['status']==='normal')return 0;notify('gauge.status',['gauge_id'=>$g['id'],'name'=>$g['name'],'previous'=>$old===false?null:$old,'state'=>$s['status'],'reading'=>$s['latest'],'unit'=>$g['unit'],'reference'=>$g['reference'],'thresholds'=>['warning'=>$g['warning'],'critical'=>$g['critical'],'stale_minutes'=>$g['stale_minutes']]]);return 1;});
 }return $count;
}
function operationsState(int $offset=0):array {
 $unread=(int)query('SELECT COUNT(*) FROM notifications WHERE acknowledged=0')->fetchColumn();$offset=min(max(0,$offset),max(0,(int)(ceil($unread/10)-1)*10));
 return ['events'=>query('SELECT e.*,l.state AS lifecycle_state FROM events e LEFT JOIN record_lifecycle l ON l.entity="event" AND l.record_id=e.id ORDER BY e.updated DESC,e.id DESC')->fetchAll(),'notifications'=>query('SELECT * FROM notifications WHERE acknowledged=0 ORDER BY id DESC LIMIT 10 OFFSET ?',[$offset])->fetchAll(),'notification_offset'=>$offset,'unread'=>$unread,'worker'=>['started'=>setting('worker_started'),'finished'=>setting('worker_finished'),'result'=>setting('worker_result'),'error'=>setting('worker_error')],'runtime'=>['php'=>PHP_VERSION,'sqlite'=>query('SELECT sqlite_version()')->fetchColumn(),'curl'=>extension_loaded('curl'),'schema'=>setting('schema_version')],'audit'=>query('SELECT * FROM audit ORDER BY id DESC LIMIT 50')->fetchAll()];
}
function addAttachment(array $in):array {
 $r=requireLiveReport((int)($in['report_id']??0));if($r['status']!=='draft')throw new InvalidArgumentException('Attachments can only be added to drafts.');$raw=base64_decode((string)($in['base64']??''),true);if($raw===false||strlen($raw)>1000000||strlen($raw)<10)throw new InvalidArgumentException('Upload a JPEG, PNG or WebP image up to 1 MB.');
 $image=@getimagesizefromstring($raw);if(!$image||!in_array($image['mime']??'', ['image/jpeg','image/png','image/webp'],true)||($image[0]*$image[1])>40000000)throw new InvalidArgumentException('Attachment must be a valid bounded JPEG, PNG or WebP image.');
 $name=textField($in['name']??'',160);$dir=dataDirectory().'/attachments';if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new RuntimeException('Cannot create private attachment directory.');$file=bin2hex(random_bytes(20));if(file_put_contents($dir.'/'.$file,$raw,LOCK_EX)===false)throw new RuntimeException('Attachment write failed.');chmod($dir.'/'.$file,0600);
 try{return transaction(function()use($r,$name,$image,$file,$raw){if(requireLiveReport($r['id'])['status']!=='draft')throw new InvalidArgumentException('Report was finalized during upload.');if((int)query('SELECT COUNT(*) FROM attachments WHERE report_id=?',[$r['id']])->fetchColumn()>=20)throw new InvalidArgumentException('Maximum 20 images per report.');query('INSERT INTO attachments(report_id,name,mime,file,sha256,bytes,created) VALUES(?,?,?,?,?,?,?)',[$r['id'],$name,$image['mime'],$file,hash('sha256',$raw),strlen($raw),time()]);$id=(int)db()->lastInsertId();query('UPDATE reports SET version=version+1,updated=? WHERE id=?',[time(),$r['id']]);audit('sitrep.image_added',['id'=>$r['id'],'event_id'=>$r['event_id'],'event_name'=>eventRecord($r['event_id'])['name'],'number'=>$r['number'],'attachment_id'=>$id,'name'=>$name,'sha256'=>hash('sha256',$raw)]);return ['id'=>$id];});}catch(Throwable $e){unlink($dir.'/'.$file);throw $e;}
}
function attachmentPath(array $a):string {return dataDirectory().'/attachments/'.$a['file'];}
function operationsApi(string $action,array $in):?array {
 switch($action){
 case 'event-audit':return eventAudit($in);
 case 'branding-get':return ['branding'=>reportBranding()];
 case 'branding-save':return ['branding'=>saveReportBranding($in)];
 case 'dashboard-delete':return ['selected'=>deleteDashboard((int)$in['id'],textField($in['name']??'',80))];
 case 'gauge-edit':editGauge($in);return ['ok'=>true];
 case 'gauge-delete':deleteGauge((int)$in['id'],(string)($in['confirmation']??''));return ['ok'=>true];
 case 'gauge-archive':archiveGauge((int)$in['id'],!empty($in['archived']));return ['ok'=>true];
 case 'history':return historyData($in);
 case 'station-search':return searchStations($in);
 case 'operations':evaluateAlerts();return operationsState((int)($in['notification_offset']??0));
 case 'record-lifecycle':return changeLifecycle($in);
 case 'event-save':return ['id'=>saveEvent($in)];
 case 'event-detail':$e=eventRecord((int)$in['id']);return ['event'=>$e,'reports'=>query('SELECT r.id,r.event_id,r.number,r.status,r.version,r.created,r.updated,r.finalized,l.state AS lifecycle_state,l.reason FROM reports r LEFT JOIN record_lifecycle l ON l.entity="report" AND l.record_id=r.id WHERE r.event_id=? ORDER BY r.number DESC',[$e['id']])->fetchAll()];
 case 'report-save':$id=saveReport($in);return ['report'=>reportRecord($id)];
 case 'report-get':$r=reportRecord((int)$in['id']);return ['report'=>$r,'lifecycle'=>lifecycle('report',$r['id']),'preview'=>$r['snapshot']??reportSnapshot($r)];
 case 'report-finalize':return ['report'=>finalizeReport((int)$in['id'],(int)$in['version'])];
 case 'attachment-add':return addAttachment($in);
 case 'notification-history':
  requireAdmin();
  $before=filter_var($in['before']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
  if($before===false)throw new InvalidArgumentException('Invalid alert history cursor.');
  $kind=$in['kind']??'';
  if(!in_array($kind,['','gauge.status','rain.threshold','gauge.reference','sitrep.finalized'],true))throw new InvalidArgumentException('Invalid alert type.');
  $sql='SELECT n.id,n.created,n.kind,n.payload,a.acknowledged_at,a.actor_name,a.actor_username FROM notifications n LEFT JOIN alert_acknowledgements a ON a.notification_id=n.id WHERE n.acknowledged=1';
  $args=[];
  if($before){$sql.=' AND n.id<?';$args[]=$before;}
  if($kind!==''){$sql.=' AND n.kind=?';$args[]=$kind;}
  $rows=query($sql.' ORDER BY n.id DESC LIMIT 11',$args)->fetchAll();
  $more=count($rows)>10;if($more)array_pop($rows);
  return ['alerts'=>$rows,'next_before'=>$more?(int)$rows[array_key_last($rows)]['id']:null];
 case 'notification-ack':
  $actor=requireAdmin();
  $id=filter_var($in['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  if($id===false)throw new InvalidArgumentException('Invalid alert ID.');
  return transaction(function()use($id,$actor){
   $changed=query('UPDATE notifications SET acknowledged=1 WHERE id=? AND acknowledged=0',[$id])->rowCount();
   if($changed){
    query('INSERT INTO alert_acknowledgements(notification_id,acknowledged_at,actor_id,actor_name,actor_username) VALUES(?,?,?,?,?)',[$id,time(),$actor['id'],$actor['name'],$actor['username']]);
   }elseif(!query('SELECT 1 FROM notifications WHERE id=?',[$id])->fetchColumn()){
    throw new InvalidArgumentException('Alert not found.');
   }
   return ['ok'=>true];
  });
 }return null;
}
