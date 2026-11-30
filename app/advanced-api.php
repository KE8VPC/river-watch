<?php
declare(strict_types=1);
function advancedApi(string $action,array $in):?array {
 switch($action){
 case 'alert-email-settings':requireAdmin();return alertEmailSettings();
 case 'alert-email-save':return saveAlertEmailSettings($in);
 case 'agency-state':return agencyState();
 case 'agency-save':return saveAgency($in);
 case 'agency-switch':switchAgency((int)($in['id']??0));return ['ok'=>true,'csrf'=>$_SESSION['csrf']];
 case 'security-state':return securityState();
 case 'account-invite':$actor=requireAdmin();$u=accountRecord((int)($in['id']??0));if(!$u||($actor['agency_id']!==1&&$u['agency_id']!==$actor['agency_id']))throw new RuntimeException('Account access denied.',403);issueAccountToken($u['id'],'invite');audit('user.invited',['user_id'=>$u['id']]);return ['ok'=>true];
 case 'report-revisions':return reportRevisions((int)($in['id']??0));
 case 'alert-settings':requireAdmin();return rainAlertSettings();
 case 'data-services':return ['jobs'=>query('SELECT j.*,g.name FROM provider_jobs j JOIN gauges g ON g.id=j.gauge_id ORDER BY j.id DESC LIMIT 100')->fetchAll(),'rain_rules'=>query('SELECT * FROM rainfall_rules ORDER BY id')->fetchAll(),'extended_enabled'=>setting('extended_rain_enabled')==='1','rain_regions'=>query('SELECT id,state,county FROM rain_regions ORDER BY state,county')->fetchAll(),'significant_configured'=>(bool)(getenv('RIVER_COCORAHS_SIGNIFICANT_URL')?:''),'extended_errors'=>['multiday'=>setting('extended_multiday_error'),'significant'=>setting('extended_significant_error')],'datum_versions'=>query('SELECT id,gauge_id,reference,received,metadata FROM datum_versions ORDER BY id DESC LIMIT 100')->fetchAll(),'mail'=>currentUser()['agency_id']===1?identityQuery('SELECT id,user_id,status,attempts,error,created FROM mail_queue ORDER BY id DESC LIMIT 50')->fetchAll():[]];
 case 'history-queue':return queueBackfill($in);
 case 'history-cancel':
  requireAdmin();$id=filter_var($in['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id===false)throw new InvalidArgumentException('Choose a history job.');
  return transaction(function()use($id){$job=query('SELECT status FROM provider_jobs WHERE id=?',[$id])->fetch();if(!$job)throw new InvalidArgumentException('History job not found.');if($job['status']==='pending'){query("UPDATE provider_jobs SET status='cancelled' WHERE id=?",[$id]);audit('history.cancelled',['id'=>$id]);}return ['ok'=>true];});
 case 'datum-check':$g=gauge((int)($in['id']??0));if($g['source']!=='usgs')throw new InvalidArgumentException('Choose a USGS gauge.');return reconcileDatum($g);
 case 'extended-rain-settings':setSetting('extended_rain_enabled',!empty($in['enabled'])?'1':'0');return ['ok'=>true];
 case 'extended-rain-import':$region=query('SELECT * FROM rain_regions WHERE id=?',[(int)($in['region_id']??0)])->fetch();if(!$region)throw new InvalidArgumentException('Region not found.');$rows=parseExtendedRain((string)($in['xml']??''),$region,(string)($in['kind']??''));$result=storeExtendedRain($rows);audit('rain.extended_imported',['kind'=>$in['kind'],'rows'=>count($rows)]);return $result;
 case 'rain-total':return rainfallTotal(textField($in['station']??'',40),isoTime($in['start']??''),isoTime($in['end']??''));
 case 'rain-extended-history':$station=textField($in['station']??'',40);$start=isoTime($in['start']??'');$end=isoTime($in['end']??'');if($start>$end)throw new InvalidArgumentException('Invalid range.');return ['rows'=>query('SELECT * FROM extended_rain WHERE station=? AND end>=? AND end<=? ORDER BY end DESC LIMIT 1000',[$station,$start,$end])->fetchAll()];
 case 'rain-rule-save':
  requireAdmin();
  $id=filter_var($in['id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
  $station=textField($in['station']??'',40);
  $hours=filter_var($in['hours']??24,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>720]]);
  $threshold=finiteValue($in['threshold']??'');
  if($id===false||$hours===false||$threshold<0.001||$threshold>1000)throw new InvalidArgumentException('Use a valid rule, a whole number of hours from 1 to 720, and a threshold from 0.001 to 1000 inches.');
  return transaction(function()use($id,$station,$hours,$threshold){
   if(!query('SELECT id FROM rain_stations WHERE id=?',[$station])->fetch())throw new InvalidArgumentException('Station not found.');
   if($id){
    $old=query('SELECT * FROM rainfall_rules WHERE id=?',[$id])->fetch();
    if(!$old)throw new InvalidArgumentException('Rainfall rule not found.');
    if($old['station']===$station&&(int)$old['hours']===$hours&&(float)$old['threshold']===$threshold)return ['ok'=>true,'id'=>$id];
   }
   if(query('SELECT id FROM rainfall_rules WHERE station=? AND hours=? AND threshold=CAST(? AS REAL) AND id<>?',[$station,$hours,$threshold,$id])->fetch())throw new InvalidArgumentException('An identical rainfall rule already exists. Edit or enable that rule instead.');
   if($id){
    query('UPDATE rainfall_rules SET station=?,hours=?,threshold=?,triggered=0,last_checked=NULL WHERE id=?',[$station,$hours,$threshold,$id]);
   }else{
    if((int)query('SELECT COUNT(*) FROM rainfall_rules')->fetchColumn()>=100)throw new InvalidArgumentException('At most 100 rainfall rules.');
    query('INSERT INTO rainfall_rules(station,hours,threshold) VALUES(?,?,?)',[$station,$hours,$threshold]);
    $id=(int)db()->lastInsertId();
   }
   audit('rain.rule_saved',['id'=>$id,'station'=>$station,'hours'=>$hours,'threshold'=>$threshold]);
   return ['ok'=>true,'id'=>$id];
  });
 case 'rain-rule-toggle':
  requireAdmin();$id=filter_var($in['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id===false)throw new InvalidArgumentException('Choose a rainfall rule.');
  return transaction(function()use($id,$in){$rule=query('SELECT * FROM rainfall_rules WHERE id=?',[$id])->fetch();if(!$rule)throw new InvalidArgumentException('Rainfall rule not found.');$enabled=(int)!empty($in['enabled']);if($enabled!==$rule['enabled']){query('UPDATE rainfall_rules SET enabled=? WHERE id=?',[$enabled,$id]);audit('rain.rule_toggled',['id'=>$id,'enabled'=>$enabled]);}return ['ok'=>true];});
 case 'cron-info':$php='/usr/local/php'.PHP_MAJOR_VERSION.PHP_MINOR_VERSION.'/bin/php';return ['interval_minutes'=>10,'command'=>$php.' '.escapeshellarg(dirname(__DIR__).'/bin/poll.php'),'schedule'=>'*/10 * * * *','storage'=>dataDirectory(),'note'=>'Use the same private configuration and data path for web and CLI. Enable DreamHost locking.'];
 }return null;
}
