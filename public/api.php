<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/core.php';
require dirname(__DIR__).'/app/session.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
function respond(array $a,int $status=200):never {http_response_code($status);echo json_encode($a,JSON_THROW_ON_ERROR);exit;}
try {
 $action=$_GET['action']??'state';$post=$_SERVER['REQUEST_METHOD']==='POST';
 if((int)($_SERVER['CONTENT_LENGTH']??0)>2097152)respond(['error'=>'Request too large.'],413);
 $in=$post?json_decode(file_get_contents('php://input'),true,32,JSON_THROW_ON_ERROR):[];
 $_SESSION['csrf']??=bin2hex(random_bytes(24));
 if($action==='session'){$u=currentUser();respond(['setup'=>(int)identityQuery('SELECT COUNT(*) FROM users')->fetchColumn()===0,'authenticated'=>$u!==null,'user'=>$u?publicUser($u):null,'csrf'=>$_SESSION['csrf']]);}
 if($post&&!hash_equals($_SESSION['csrf'],(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'')))respond(['error'=>'Session changed. Reload the page.'],403);
 if(in_array($action,['recover-request','token-redeem'],true)){if(!$post)respond(['error'=>'POST required'],405);if($action==='recover-request')respond(requestRecovery($in));redeemAccountToken($in);respond(['ok'=>true]);}
 if(in_array($action,['setup','login'],true)){if(!$post)respond(['error'=>'POST required'],405);$u=$action==='setup'?setupAccount($in):loginAccount($in);session_regenerate_id(true);$_SESSION=['user_id'=>$u['id'],'auth_version'=>$u['auth_version'],'csrf'=>bin2hex(random_bytes(24))];audit($action==='setup'?'user.setup':'user.login',['user_id'=>$u['id']]);respond(['ok'=>true,'user'=>publicUser($u),'csrf'=>$_SESSION['csrf']]);}
 $u=currentUser();if(!$u)respond(['error'=>'Sign in required.'],401);authorizeAction($action,$u);
 if($post&&($advanced=advancedApi($action,$in))!==null)respond($advanced);
 if($action==='users-list'){if(!$post)respond(['error'=>'POST required'],405);requireAdmin();respond(['users'=>array_map(fn($row)=>publicUser(accountRecord($row['id'])),identityQuery('SELECT u.id FROM users u LEFT JOIN account_roles r ON r.user_id=u.id WHERE ?=1 OR COALESCE(r.agency_id,1)=CAST(? AS INTEGER) ORDER BY username',[(int)($u['agency_id']===1),$u['agency_id']])->fetchAll())]);}
 if($action==='user-save'){if(!$post)respond(['error'=>'POST required'],405);$saved=saveAccount($in);respond(['user'=>$saved,'reauthenticate'=>currentUser()===null]);}
 if($action==='password-change'){if(!$post)respond(['error'=>'POST required'],405);changeOwnPassword($in);respond(['ok'=>true]);}
 if($action==='state')respond($u['role']==='viewer'?viewerSnapshot():snapshot());
 if($action==='rain-csv')rainCsv($_GET);
 if($action==='history-csv')exportHistory($_GET);
 if(!$post)respond(['error'=>'POST required'],405);
 if($result=rainApi($action,$in))respond($result);
 if($result=operationsApi($action,$in))respond($result);
 switch($action){
 case 'logout':audit('user.logout',['user_id'=>$u['id']]);$_SESSION=[];session_destroy();respond(['ok'=>true]);
 case 'manual-gauge':
 $a=thresholds($in);query('INSERT INTO gauges(name,source,measurement,unit,reference,min,max,warning,critical,stale_minutes) VALUES(?,?,?,?,?,?,?,?,?,?)',[textField($in['name']??''),'manual','Water level','ft',textField($in['reference']??''),$a['min'],$a['max'],$a['warning'],$a['critical'],$a['stale_minutes']]);respond(['id'=>(int)db()->lastInsertId()]);
 case 'thresholds':$g=gauge((int)$in['id']);$a=thresholds($in);query('UPDATE gauges SET min=?,max=?,warning=?,critical=?,stale_minutes=? WHERE id=?',[$a['min'],$a['max'],$a['warning'],$a['critical'],$a['stale_minutes'],$g['id']]);respond(['ok'=>true]);
 case 'reading':$g=gauge((int)$in['id']);if(!empty($g['archived']))throw new InvalidArgumentException('Restore this archived gauge before adding readings.');if($g['source']!=='manual')throw new InvalidArgumentException('Manual entry requires a manual gauge.');$added=insertReading($g,timestamp($in['time']??''),manualValue($in['feet']??null,$in['inches']??''),textField($in['observer']??''));respond(['inserted'=>$added,'message'=>$added?'Reading saved.':'Duplicate timestamp retained; no overwrite.']);
 case 'discover':$d=discover(textField($in['station']??''));$_SESSION['discovery']=$d;respond($d);
 case 'usgs-gauge':
 $d=$_SESSION['discovery']??null;$choice=null;foreach($d['choices']??[] as $c)if($c['series']===($in['series']??''))$choice=$c;if(!$choice)throw new InvalidArgumentException('Discover the station and select a measurement first.');$a=thresholds($in);
 $id=transaction(function()use($in,$d,$choice,$a){ensureNewSensor($d['station'],$choice['series']);query('INSERT INTO gauges(name,source,station,series,measurement,unit,reference,min,max,warning,critical,stale_minutes) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',[textField($in['name']??$d['name']),'usgs',$d['station'],$choice['series'],$choice['measurement'],$choice['unit'],$choice['reference'],$a['min'],$a['max'],$a['warning'],$a['critical'],$a['stale_minutes']]);return (int)db()->lastInsertId();});$g=gauge($id);respond(['id'=>$g['id'],'poll'=>pollGauge($g,true)]);
 case 'poll':
 session_write_close();
 $rain=rainPoll();$results=[];$gs=isset($in['id'])?[gauge((int)$in['id'])]:query("SELECT * FROM gauges WHERE source='usgs' AND archived=0 ORDER BY COALESCE(last_poll,0) LIMIT 8")->fetchAll();foreach($gs as $g)$results[]=pollGauge($g,!empty($in['history']));respond(['results'=>$results,'rain'=>$rain]);
 case 'dashboard':$tiles=validateTiles($in['tiles']??[]);$name=textField($in['name']??'',80);if(!empty($in['id'])){query('UPDATE dashboards SET name=?,tiles=? WHERE id=?',[$name,json_encode($tiles),(int)$in['id']]);$id=(int)$in['id'];}else{query('INSERT INTO dashboards(name,tiles) VALUES(?,?)',[$name,json_encode($tiles)]);$id=(int)db()->lastInsertId();}respond(['id'=>$id]);
 case 'csv-preview':
 $g=gauge((int)$in['id']);if(!empty($g['archived']))throw new InvalidArgumentException('Restore this archived gauge before adding readings.');if($g['source']!=='manual')throw new InvalidArgumentException('CSV import requires a manual gauge.');
 $csv=textField($in['csv']??'',1000000);$f=fopen('php://temp','w+');fwrite($f,$csv);rewind($f);$headers=fgetcsv($f,0,',','"','');if(!$headers||count($headers)>50)throw new InvalidArgumentException('CSV needs a header and at most 50 columns.');$headers[0]=preg_replace('/^\xEF\xBB\xBF/','',$headers[0]);$rows=[];
 while(($r=fgetcsv($f,0,',','"',''))!==false){if($r===[null])continue;if(count($r)!==count($headers))throw new InvalidArgumentException('CSV row has a different number of columns.');$rows[]=$r;if(count($rows)>5000)throw new InvalidArgumentException('Maximum 5000 rows per import.');}fclose($f);if(!$rows)throw new InvalidArgumentException('CSV has no readings.');
 $_SESSION['csv']=['gauge'=>$g['id'],'headers'=>$headers,'rows'=>$rows];respond(['headers'=>$headers,'sample'=>array_slice($rows,0,5),'rows'=>count($rows)]);
 case 'csv-validate':
 $csv=$_SESSION['csv']??null;if(!$csv)throw new InvalidArgumentException('Upload CSV first.');$map=$in['map']??[];$parsed=[];$errors=[];$g=gauge($csv['gauge']);
 $get=function($row,$key,$optional=false)use($map,$csv){$idx=$map[$key]??'';if($optional&&$idx==='')return '';if(!is_numeric($idx)||(int)$idx<0||(int)$idx>=count($csv['headers']))throw new InvalidArgumentException('Map '.$key.' to a column.');return $row[(int)$idx];};
 foreach($csv['rows'] as $i=>$row){try{$t=timestamp($get($row,'time'));$v=manualValue($get($row,'feet'),$get($row,'inches',true));$o=textField($get($row,'observer'));$parsed[]=['time'=>$t,'value'=>$v,'observer'=>$o];}catch(Throwable $e){$errors[]=['row'=>$i+2,'error'=>$e->getMessage()];}}
 $_SESSION['csv_parsed']=$errors?null:['gauge'=>$g['id'],'rows'=>$parsed];respond(['valid'=>count($parsed),'errors'=>array_slice($errors,0,30),'error_count'=>count($errors),'preview'=>array_slice($parsed,0,5)]);
 case 'csv-commit':
 $data=$_SESSION['csv_parsed']??null;if(!$data)throw new InvalidArgumentException('Validate a complete column mapping with no errors first.');$g=gauge($data['gauge']);$count=0;db()->beginTransaction();foreach($data['rows'] as $r)$count+=insertReading($g,$r['time'],$r['value'],$r['observer'])?1:0;db()->commit();unset($_SESSION['csv'],$_SESSION['csv_parsed']);respond(['inserted'=>$count,'duplicates'=>count($data['rows'])-$count]);
 case 'demo':
 if(query('SELECT COUNT(*) FROM gauges')->fetchColumn()>0)throw new InvalidArgumentException('Synthetic demo is available only in an empty installation.');
 db()->beginTransaction();foreach(['Demo • North bridge','Demo • Reservoir'] as $n=>$name){query('INSERT INTO gauges(name,source,measurement,unit,reference) VALUES(?,?,?,?,?)',[$name,'manual','Water level','ft','SYNTHETIC local reference']);$g=gauge((int)db()->lastInsertId());for($i=24;$i>=0;$i--)insertReading($g,time()-$i*900,4+7/12+$n*6-$i*(2/12/4),'Synthetic demo');$tiles[]=['gauge'=>$g['id'],'type'=>'indicator','width'=>2,'height'=>2];$tiles[]=['gauge'=>$g['id'],'type'=>'graph','width'=>2,'height'=>2];}query('UPDATE dashboards SET tiles=? WHERE id=(SELECT MIN(id) FROM dashboards)',[json_encode($tiles)]);db()->commit();respond(['ok'=>true]);
 default:respond(['error'=>'Unknown action'],404);
 }
}catch(Throwable $e){try{if(db()->inTransaction())db()->rollBack();}catch(Throwable){}respond(['error'=>$e instanceof PDOException?'Database operation failed. Enable PDO SQLite and check writable private storage.':$e->getMessage()],in_array($e->getCode(),[401,403,429],true)?$e->getCode():422);}
