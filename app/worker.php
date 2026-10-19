<?php
declare(strict_types=1);
function sendWebhook(array $envelope):void {
 if(!extension_loaded('curl'))throw new RuntimeException('Enable cURL for webhook delivery.');
 $url=getenv('RIVER_WEBHOOK_URL')?:'';$p=parse_url($url);if(!$p||($p['scheme']??'')!=='https'||empty($p['host'])||isset($p['user'])||isset($p['pass'])||isset($p['fragment'])||(($p['port']??443)!==443))throw new RuntimeException('Configure a public HTTPS RIVER_WEBHOOK_URL on port 443 without embedded credentials.');
 $ip=gethostbyname($p['host']);if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))throw new RuntimeException('Webhook destination must resolve to a public IPv4 address.');
 $json=json_encode($envelope,JSON_THROW_ON_ERROR);$headers=['Content-Type: application/json','Idempotency-Key: river-watch-'.$envelope['installation_id'].'-'.$envelope['id']];
 $secret=getenv('RIVER_WEBHOOK_SECRET');if($secret)$headers[]='X-River-Signature: sha256='.hash_hmac('sha256',$json,$secret);
 $token=getenv('RIVER_WEBHOOK_TOKEN');if($token)$headers[]='Authorization: Bearer '.$token;
 $c=curl_init($url);curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$json,CURLOPT_HTTPHEADER=>$headers,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_RESOLVE=>[$p['host'].':443:'.$ip],CURLOPT_WRITEFUNCTION=>static fn($c,$chunk)=>strlen($chunk)]);
 if(PHP_OS_FAMILY==='Windows'&&defined('CURLSSLOPT_NATIVE_CA'))curl_setopt($c,CURLOPT_SSL_OPTIONS,CURLSSLOPT_NATIVE_CA);
 $ok=curl_exec($c);$status=(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE);unset($c);if($ok===false||$status<200||$status>=300)throw new RuntimeException('Webhook delivery failed (HTTP '.$status.').');
}
function dispatchOutbox(?callable $sender=null):array {
 if(setting('webhook_enabled')!=='1'||getenv('RIVER_ALLOW_WEBHOOK_SEND')!=='1')return ['disabled'=>true,'sent'=>0];
 $sender??='sendWebhook';$sent=0;$errors=0;
 for($i=0;$i<8;$i++){
 $job=transaction(function(){ $row=query("SELECT o.*,n.kind,n.payload,n.created FROM outbox o JOIN notifications n ON n.id=o.notification_id WHERE o.status='pending' AND o.next_try<=? AND o.locked_until<? ORDER BY o.id LIMIT 1",[time(),time()])->fetch();if(!$row)return null;query('UPDATE outbox SET locked_until=?,attempts=attempts+1 WHERE id=?',[time()+120,$row['id']]);return $row;});if(!$job)break;
 try{query('INSERT OR IGNORE INTO settings(key,value) VALUES(?,?)',['installation_id',bin2hex(random_bytes(16))]);$sender(['installation_id'=>setting('installation_id'),'id'=>$job['notification_id'],'kind'=>$job['kind'],'created'=>$job['created'],'data'=>json_decode($job['payload'],true)]);query("UPDATE outbox SET status='sent',locked_until=0,error=NULL WHERE id=? AND status='pending'",[$job['id']]);$sent++;}
 catch(Throwable $e){$attempt=(int)$job['attempts']+1;query('UPDATE outbox SET status=?,locked_until=0,next_try=?,error=? WHERE id=? AND status="pending"',[$attempt>=5?'failed':'pending',time()+min(3600,60*(2**$attempt)),substr($e->getMessage(),0,500),$job['id']]);$errors++;}
 }return ['sent'=>$sent,'errors'=>$errors];
}
function runWorker():array {
 $lockPath=(getenv('RIVER_DATA_DIR')?:dirname(__DIR__).'/data').'/worker.lock';db();$lock=fopen($lockPath,'c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))return ['busy'=>true];
 try{setSetting('worker_started',(string)time());$results=[];foreach(query("SELECT * FROM gauges WHERE source='usgs' AND archived=0 ORDER BY COALESCE(last_poll,0) LIMIT 8")->fetchAll() as $g)$results[]=pollGauge($g);$rain=rainPoll();$alerts=evaluateAlerts();$delivery=dispatchOutbox();$failed=count(array_filter($results,fn($r)=>!empty($r['error'])))+(int)($delivery['errors']??0)+count(array_filter($rain,fn($r)=>!empty($r['error'])));$result=['rain'=>$rain,'polls'=>$results,'alerts'=>$alerts,'delivery'=>$delivery,'errors'=>$failed];setSetting('worker_finished',(string)time());setSetting('worker_result',json_encode($result));setSetting('worker_error',$failed?'One or more provider/delivery checks failed.':'');return $result;}
 catch(Throwable $e){setSetting('worker_finished',(string)time());setSetting('worker_error',substr($e->getMessage(),0,500));throw $e;}finally{flock($lock,LOCK_UN);fclose($lock);}
}
