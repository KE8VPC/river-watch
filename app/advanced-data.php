<?php
declare(strict_types=1);
function extendedRainUrl(array $region,string $kind):string {
 if($kind==='significant'){
  $template=getenv('RIVER_COCORAHS_SIGNIFICANT_URL')?:'';if($template==='')throw new RuntimeException('Significant-weather export URL is not configured; daily data will not be substituted.');
  $url=strtr($template,['{state}'=>rawurlencode($region['state']),'{county}'=>rawurlencode($region['county']),'{start}'=>rawurlencode(gmdate('n/j/Y',time()-9*86400)),'{end}'=>rawurlencode(gmdate('n/j/Y'))]);$p=parse_url($url);
  if(!$p||($p['scheme']??'')!=='https'||strtolower($p['host']??'')!=='data.cocorahs.org'||($p['path']??'')!=='/export/exportreports.aspx'||isset($p['user'])||isset($p['pass'])||isset($p['port'])||isset($p['fragment']))throw new InvalidArgumentException('Use the official data.cocorahs.org HTTPS export URL.');return $url;
 }
 return str_replace('ReportType=Daily','ReportType=MultiDay',rainUrl($region['state'],$region['county'],new DateTimeImmutable('today',new DateTimeZone('UTC'))));
}
function providerRainTime(string $value):int {
 foreach(['!Y-m-d h:i A','!Y-m-d H:i:s','!Y-m-d\TH:i:s\Z'] as $format){$d=DateTimeImmutable::createFromFormat($format,$value,new DateTimeZone('UTC'));$error=DateTimeImmutable::getLastErrors();if($d&&(!$error||!$error['warning_count']&&!$error['error_count'])&&$d->getTimestamp()>=0&&$d->getTimestamp()<=time()+300)return $d->getTimestamp();}throw new RuntimeException('Invalid provider report timestamp.');
}
function parseExtendedRain(string $xmlText,array $region,string $kind):array {
 if(!in_array($kind,['multiday','significant'],true)||strlen($xmlText)>4194304||preg_match('/<!DOCTYPE|<!ENTITY/i',$xmlText))throw new InvalidArgumentException('Invalid extended rainfall export.');
 $prior=libxml_use_internal_errors(true);try{$xml=simplexml_load_string($xmlText,SimpleXMLElement::class,LIBXML_NONET);$container=$kind==='multiday'?'MultiDayPrecipReports':'SignificantWeatherReports';$item=$kind==='multiday'?'MultiDayPrecipReport':'SignificantWeatherReport';
 if(!$xml||$xml->getName()!=='Cocorahs'||!isset($xml->$container))throw new RuntimeException('Provider did not return the requested '.$kind.' XML format. Existing data retained.');$rows=[];
 foreach($xml->$container->$item as $node){if(count($rows)>=10000)throw new RuntimeException('Too many reports.');$p=[];foreach($node->children() as $k=>$v){$p[$k]=trim((string)$v);if(strlen($p[$k])>12000)throw new RuntimeException('Provider field too long.');}
 $station=$p['StationNumber']??'';if(!preg_match('/^[A-Z0-9-]{1,40}$/',$station)||!str_starts_with($station,$region['state'].'-'.$region['county'].'-'))throw new RuntimeException('Rainfall station outside selected region.');
 $end=providerRainTime($p['EndDateTime']??$p['ObservationDateTime']??(($p['ObservationDate']??'').' '.($p['ObservationTime']??'')));$start=!empty($p['StartDateTime'])?providerRainTime($p['StartDateTime']):null;if($start!==null&&$start>=$end)throw new RuntimeException('Invalid rainfall interval.');
 $value=strtoupper($p['TotalPrecipAmt']??'NA');if(!in_array($value,['T','TRACE','NA',''],true)&&(!is_numeric($value)||!is_finite((float)$value)||(float)$value<0||(float)$value>10000))throw new RuntimeException('Invalid rainfall amount.');
 // StartDate in a multi-day form is a date label, not a measured UTC start instant.
 $key=$p['ReportID']??$p['SignificantWeatherReportID']??($station.'|'.($p['StartDate']??'').'|'.$end);ksort($p);$payload=json_encode($p,JSON_THROW_ON_ERROR);$rows[]=['station'=>$station,'kind'=>$kind,'provider_id'=>hash('sha256',$key),'start'=>$start,'end'=>$end,'payload'=>$payload,'hash'=>hash('sha256',$payload)];}
 return $rows;}finally{libxml_clear_errors();libxml_use_internal_errors($prior);}
}
function storeExtendedRain(array $rows):array {
 return transaction(function()use($rows){$added=0;$revised=0;foreach($rows as $r){$old=query('SELECT * FROM extended_rain WHERE kind=? AND provider_id=?',[$r['kind'],$r['provider_id']])->fetch();if($old&&$old['hash']===$r['hash'])continue;if($old){query('INSERT INTO extended_rain_revisions(kind,provider_id,payload,hash,replaced) VALUES(?,?,?,?,?)',[$old['kind'],$old['provider_id'],$old['payload'],$old['hash'],time()]);$revised++;}else $added++;
 query('INSERT INTO extended_rain VALUES(?,?,?,?,?,?,?,?) ON CONFLICT(kind,provider_id) DO UPDATE SET start=excluded.start,end=excluded.end,payload=excluded.payload,hash=excluded.hash,received=excluded.received',[$r['station'],$r['kind'],$r['provider_id'],$r['start'],$r['end'],$r['payload'],$r['hash'],time()]);}return compact('added','revised');});
}
function pollExtendedRain(?callable $transport=null):array {
 if(setting('extended_rain_enabled')!=='1')return ['enabled'=>false];$regions=query('SELECT * FROM rain_regions WHERE enabled=1 ORDER BY id')->fetchAll();if(!$regions)return [];
 $cursor=(int)setting('extended_rain_cursor','0');$region=$regions[$cursor%count($regions)];$gate='extended_rain_check_'.$region['id'];if(time()-(int)setting($gate,'0')<1800)return ['cached'=>true];setSetting($gate,(string)time());setSetting('extended_rain_cursor',(string)($cursor+1));$out=[];
 foreach(['multiday','significant'] as $kind){if($kind==='significant'&&!(getenv('RIVER_COCORAHS_SIGNIFICANT_URL')?:'')){$out[$kind]=['configured'=>false];setSetting('extended_significant_error','');continue;}try{$url=extendedRainUrl($region,$kind);$rows=parseExtendedRain($transport?$transport($url):rainFetch($url),$region,$kind);$out[$kind]=storeExtendedRain($rows);setSetting('extended_'.$kind.'_error','');}catch(Throwable $e){$out[$kind]=['error'=>$e->getMessage()];setSetting('extended_'.$kind.'_error',$e->getMessage());}}return $out;
}
function rainfallTotal(string $station,int $start,int $end):array {
 if($start>=$end||$end-$start>366*86400)throw new InvalidArgumentException('Choose a rainfall period of at most 366 days.');
 $rows=query('SELECT observed,payload FROM rain_observations WHERE station=? AND observed>=? AND observed<=? ORDER BY observed',[$station,$start-28*3600,$end])->fetchAll();$intervals=[];$excluded=0;$previous=null;
 foreach($rows as $row){$p=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);$endTime=$row['observed'];if($endTime>$start){$gap=$previous===null?null:$endTime-$previous;if($gap!==null&&$gap>=20*3600&&$gap<=28*3600&&$previous>=$start)$intervals[]=['start'=>$previous,'end'=>$endTime,'value'=>$p['TotalPrecipAmt']??'NA','kind'=>'daily'];else $excluded++;}$previous=$endTime;}
 foreach(query('SELECT * FROM extended_rain WHERE station=? AND end>? AND end<=? ORDER BY end',[$station,$start,$end])->fetchAll() as $row){$p=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);if($row['start']===null||$row['start']<$start){$excluded++;continue;}$intervals[]=['start'=>$row['start'],'end'=>$row['end'],'value'=>$p['TotalPrecipAmt']??'NA','kind'=>$row['kind']];}
 usort($intervals,fn($a,$b)=>($a['end']-$a['start'])<=>($b['end']-$b['start']));$accepted=[];$sum=0.0;$trace=false;$overlap=0;$missing=0;
 foreach($intervals as $r){$v=strtoupper($r['value']);if(in_array($v,['','NA'],true)){$missing++;continue;}foreach($accepted as $a)if($r['start']<$a['end']&&$r['end']>$a['start']){$overlap++;continue 2;}$r['amount']=in_array($v,['T','TRACE'],true)?0.0:(float)$v;$trace=$trace||in_array($v,['T','TRACE'],true);$sum+=$r['amount'];$accepted[]=$r;}
 usort($accepted,fn($a,$b)=>$a['start']<=>$b['start']);$cursor=$start;$gaps=0;foreach($accepted as $r){if($r['start']>$cursor)$gaps+=$r['start']-$cursor;$cursor=max($cursor,$r['end']);}$gaps+=max(0,$end-$cursor);$complete=$gaps===0&&$excluded===0&&$missing===0&&$overlap===0;
 return ['station'=>$station,'start'=>$start,'end'=>$end,'inches'=>round($sum,4),'trace'=>$trace,'complete'=>$complete,'gap_seconds'=>$gaps,'excluded'=>$excluded,'overlapping'=>$overlap,'missing'=>$missing,'intervals'=>$accepted,'label'=>$complete?($trace?'At least this amount; includes trace':'Complete retained interval coverage'):'Partial retained amount; not a complete period total'];
}
function rainRuleCoverage(array $rule,int $now):array {
 if(!$rule['enabled'])return ['status'=>'paused'];
 $end=(int)query('SELECT MAX(observed) FROM rain_observations WHERE station=?',[$rule['station']])->fetchColumn();
 if(!$end)return ['status'=>'no_observations'];
 if($now-$end>48*3600)return ['status'=>'stale','observed'=>$end];
 $total=rainfallTotal($rule['station'],$end-$rule['hours']*3600,$end);
 return ['status'=>$total['complete']?'ready':'incomplete','observed'=>$end,'total'=>$total];
}
function rainAlertSettings():array {
 $rules=query('SELECT * FROM rainfall_rules ORDER BY id')->fetchAll();$now=time();
 foreach($rules as &$rule){
  $coverage=rainRuleCoverage($rule,$now);
  unset($coverage['total']['intervals']);
  $rule['coverage']=$coverage;
 }
 unset($rule);
 return ['stations'=>query('SELECT id,name FROM rain_stations ORDER BY id LIMIT 2000')->fetchAll(),'rain_rules'=>$rules];
}
function evaluateRainRules():int {
 $count=0;$now=time();foreach(query('SELECT * FROM rainfall_rules WHERE enabled=1')->fetchAll() as $rule){
  $coverage=rainRuleCoverage($rule,$now);if($coverage['status']!=='ready')continue;
  $total=$coverage['total'];$end=$coverage['observed'];
  $count+=transaction(function()use($rule,$total,$end){
   $current=query('SELECT * FROM rainfall_rules WHERE id=? AND enabled=1',[$rule['id']])->fetch();
   if(!$current||$current['station']!==$rule['station']||$current['hours']!==$rule['hours']||$current['threshold']!==$rule['threshold'])return 0;
   $trigger=$total['inches']>=$current['threshold'];$newAlert=$trigger&&!$current['triggered'];
   if($newAlert)notify('rain.threshold',['name'=>$rule['station'],'station'=>$rule['station'],'hours'=>$rule['hours'],'threshold'=>$rule['threshold'],'total'=>$total,'observed'=>$end]);
   query('UPDATE rainfall_rules SET triggered=?,last_checked=? WHERE id=?',[(int)$trigger,time(),$rule['id']]);
   return (int)$newAlert;
  });}return $count;
}
function queueBackfill(array $in):array {
 $g=gauge((int)($in['id']??0));if($g['source']!=='usgs'||$g['archived'])throw new InvalidArgumentException('Choose an active USGS gauge.');$start=isoTime($in['start']??'');$end=timestamp($in['end']??'');if($start>=$end||$end-$start>10*366*86400)throw new InvalidArgumentException('Choose a history range of at most ten years.');if((int)query("SELECT COUNT(*) FROM provider_jobs WHERE status='pending'")->fetchColumn()>=20)throw new InvalidArgumentException('At most 20 pending history jobs.');query('INSERT INTO provider_jobs(gauge_id,start,end,cursor,created) VALUES(?,?,?,?,?)',[$g['id'],$start,$end,$start,time()]);$id=(int)db()->lastInsertId();audit('history.queued',['gauge_id'=>$g['id'],'start'=>$start,'end'=>$end]);return ['id'=>$id];
}
function datumMetadata(array $g,?callable $provider=null):array {
 $provider??='usgs';$features=$provider('monitoring-locations',['id'=>$g['station']]);$location=null;foreach($features as $f)if(($f['properties']['id']??'')===$g['station'])$location=$f['properties'];if(!$location)throw new RuntimeException('Provider station metadata unavailable.');
 $metadata=$provider('time-series-metadata',['monitoring_location_id'=>$g['station']]);$series=null;foreach($metadata as $f)if(($f['properties']['id']??'')===$g['series'])$series=$f['properties'];if(!$series)throw new RuntimeException('Saved series is no longer listed; select its replacement explicitly.');
 return ['station'=>$g['station'],'series'=>$g['series'],'unit'=>$series['unit_of_measure']??$g['unit'],'vertical_datum'=>$location['vertical_datum']??null,'vertical_datum_name'=>$location['vertical_datum_name']??null,'altitude'=>$location['altitude']??null,'altitude_accuracy'=>$location['altitude_accuracy']??null,'parameter'=>$series['parameter_code']??null];
}
function reconcileDatum(array $g,?callable $provider=null):array {
 $metadata=datumMetadata($g,$provider);$json=json_encode($metadata,JSON_THROW_ON_ERROR);$hash=hash('sha256',$json);$last=query('SELECT * FROM datum_versions WHERE gauge_id=? ORDER BY id DESC LIMIT 1',[$g['id']])->fetch();if($last&&$last['fingerprint']===$hash)return ['changed'=>false];
 return transaction(function()use($g,$metadata,$json,$hash,$last){$reference=$last?$g['series'].'@'.substr($hash,0,16):$g['reference'];query('INSERT INTO datum_versions(gauge_id,fingerprint,metadata,reference,received) VALUES(?,?,?,?,?)',[$g['id'],$hash,$json,$reference,time()]);
 if($last){query('UPDATE gauges SET reference=?,unit=?,error=? WHERE id=?',[$reference,$metadata['unit'],'USGS reference metadata changed; historical readings retain their original reference.',$g['id']]);audit('gauge.datum_changed',['id'=>$g['id'],'old_reference'=>$g['reference'],'new_reference'=>$reference,'metadata'=>$metadata]);notify('gauge.reference',['name'=>$g['name'],'gauge_id'=>$g['id'],'previous'=>$g['reference'],'reference'=>$reference]);}return ['changed'=>$last!==false,'reference'=>$reference,'metadata'=>$metadata];});
}
function runBackfill(?callable $provider=null):array {
 $provider??='usgs';$job=query("SELECT * FROM provider_jobs WHERE status='pending' AND next_try<=? ORDER BY next_try,id LIMIT 1",[time()])->fetch();if(!$job)return [];
 try{$g=gauge($job['gauge_id']);if($g['archived'])throw new RuntimeException('Gauge archived; cancel or restore it.');$cursor=$job['cursor'];$end=min($job['end'],$cursor+(int)$job['window_seconds']);$features=$provider('continuous',['monitoring_location_id'=>$g['station'],'time_series_id'=>$g['series'],'datetime'=>gmdate('c',$cursor).'/'.gmdate('c',$end)]);$count=transaction(function()use($job,$g,$features,$cursor,$end){$current=query("SELECT * FROM provider_jobs WHERE id=? AND status='pending' AND cursor=?",[$job['id'],$cursor])->fetch();if(!$current)return null;$count=0;foreach($features as $f){$p=$f['properties']??[];if(($p['monitoring_location_id']??'')!==$g['station']||($p['time_series_id']??'')!==$g['series']||($p['unit_of_measure']??'')!==$g['unit'])continue;$t=timestamp($p['time']??'');if($t<$cursor||$t>$end)throw new RuntimeException('Provider history escaped its requested window.');
 // Historic metadata epochs are not reconstructed from current station metadata.
 $historic=$g;$historic['reference']=$g['series'].'@historical-unverified';$count+=(int)insertReading($historic,$t,finiteValue($p['value']??null),'USGS backfill',substr('Historical reference unverified; '.($p['approval_status']??''),0,190));}query('UPDATE provider_jobs SET cursor=?,status=?,error=NULL,next_try=? WHERE id=?',[$end,$end>=$job['end']?'complete':'pending',time()+600,$job['id']]);return $count;});if($count===null)return ['job'=>$job['id'],'cancelled'=>true];return ['job'=>$job['id'],'inserted'=>$count,'cursor'=>$end];}
 catch(Throwable $e){$window=(int)$job['window_seconds'];if(str_contains($e->getMessage(),'bounded limit')&&$window>60){$window=max(60,(int)floor($window/2));query('UPDATE provider_jobs SET window_seconds=? WHERE id=?',[$window,$job['id']]);}query("UPDATE provider_jobs SET error=?,next_try=? WHERE id=? AND status='pending' AND cursor=?",[$e->getMessage(),time()+600,$job['id'],$job['cursor']]);return ['job'=>$job['id'],'error'=>$e->getMessage()];}
}
function recordReportRevision(array $r,string $source='save'):void {query('INSERT OR IGNORE INTO report_revisions(report_id,version,body,created,actor,source) VALUES(?,?,?,?,?,?)',[$r['id'],$r['version'],json_encode($r['body'],JSON_THROW_ON_ERROR),time(),json_encode(currentUser()?publicUser(currentUser()):['name'=>'Background worker']),$source]);}
function reportRevisions(int $id):array {reportRecord($id);$rows=query('SELECT * FROM report_revisions WHERE report_id=? ORDER BY version DESC',[$id])->fetchAll();foreach($rows as &$r){$r['body']=json_decode($r['body'],true,64,JSON_THROW_ON_ERROR);$r['actor']=json_decode($r['actor'],true,16,JSON_THROW_ON_ERROR);}return ['revisions'=>$rows];}
