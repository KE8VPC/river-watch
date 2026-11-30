<?php
declare(strict_types=1);
function runWorker():array {
 $lockPath=dataDirectory().'/worker.lock';db();$lock=fopen($lockPath,'c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))return ['busy'=>true];
 try{setSetting('worker_started',(string)time());$results=[];foreach(query("SELECT * FROM gauges WHERE source='usgs' AND archived=0 ORDER BY COALESCE(last_poll,0) LIMIT 8")->fetchAll() as $g){$gate='datum_check_'.$g['id'];if(time()-(int)setting($gate,'0')>=86400){try{reconcileDatum($g);setSetting($gate,(string)time());$g=gauge($g['id']);}catch(Throwable $e){setSetting($gate,(string)(time()-82800));$results[]=['id'=>$g['id'],'error'=>$e->getMessage()];continue;}}$results[]=pollGauge($g);}$rain=rainPoll();$extended=pollExtendedRain();$backfill=runBackfill();$alerts=evaluateAlerts()+evaluateRainRules();$failed=count(array_filter($results,fn($r)=>!empty($r['error'])))+count(array_filter($rain,fn($r)=>!empty($r['error'])));$failed+=(int)!empty($backfill['error'])+count(array_filter($extended,fn($item)=>is_array($item)&&!empty($item['error'])));$result=['extended_rain'=>$extended,'backfill'=>$backfill,'rain'=>$rain,'polls'=>$results,'alerts'=>$alerts,'errors'=>$failed];setSetting('worker_finished',(string)time());setSetting('worker_result',json_encode($result));setSetting('worker_error',$failed?'One or more provider checks failed.':'');return $result;}
 catch(Throwable $e){setSetting('worker_finished',(string)time());setSetting('worker_error',substr($e->getMessage(),0,500));throw $e;}finally{flock($lock,LOCK_UN);fclose($lock);}
}

function runAllAgencies():array {
 $out=[];dbForAgency(1);$globalLock=fopen(rootDataDirectory().'/all-agencies.lock','c');if(!$globalLock||!flock($globalLock,LOCK_EX|LOCK_NB))return ['busy'=>true];
 try{foreach(identityQuery('SELECT id FROM agencies ORDER BY id')->fetchAll() as $agency){$GLOBALS['river_worker_agency']=$agency['id'];try{$out['agencies'][$agency['id']]=runWorker();$out['agencies'][$agency['id']]['alert_mail']=dispatchAlertMail();$out['agencies'][$agency['id']]['errors']+=(int)($out['agencies'][$agency['id']]['alert_mail']['failed']??0);}catch(Throwable $e){$out['agencies'][$agency['id']]=['error'=>$e->getMessage()];}}$out['mail']=dispatchAccountMail();$out['errors']=array_sum(array_map(fn($item)=>(int)!empty($item['error'])+(int)($item['errors']??0),$out['agencies']??[]))+(int)($out['mail']['failed']??0);return $out;}
 finally{unset($GLOBALS['river_worker_agency']);flock($globalLock,LOCK_UN);fclose($globalLock);}
}
