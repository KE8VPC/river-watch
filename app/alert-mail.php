<?php
declare(strict_types=1);

function alertEmailSettings():array {
 return ['enabled'=>setting('alert_email_enabled')==='1','recipients'=>json_decode(setting('alert_email_recipients','[]'),true,16,JSON_THROW_ON_ERROR),'smtp_configured'=>smtpReady(),
  'counts'=>query('SELECT status,COUNT(*) count FROM alert_mail GROUP BY status')->fetchAll(),
  'recent'=>query('SELECT id,notification_id,recipient,status,attempts,error,created,sent FROM alert_mail ORDER BY id DESC LIMIT 25')->fetchAll()];
}
function saveAlertEmailSettings(array $in):array {
 requireAdmin();$raw=$in['recipients']??'';
 if(!is_string($raw)||strlen($raw)>6000)throw new InvalidArgumentException('Enter up to 20 email addresses.');
 $recipients=[];foreach(preg_split('/[\s,;]+/',trim($raw),-1,PREG_SPLIT_NO_EMPTY) as $address){$address=accountEmail($address);$recipients[$address]=$address;}
 $recipients=array_values($recipients);if(count($recipients)>20)throw new InvalidArgumentException('At most 20 alert recipients.');
 $enabled=!empty($in['enabled']);if($enabled&&(!$recipients||!smtpReady()))throw new InvalidArgumentException('Configure SMTP and the HTTPS site URL, and add a recipient before enabling email alerts.');
 return transaction(function()use($enabled,$recipients){
  setSetting('alert_email_enabled',$enabled?'1':'0');setSetting('alert_email_recipients',json_encode($recipients,JSON_THROW_ON_ERROR));
  // Retire queued messages immediately when delivery is disabled or a recipient is removed.
  foreach(query("SELECT id,recipient FROM alert_mail WHERE status='pending'")->fetchAll() as $job)if(!$enabled||!in_array($job['recipient'],$recipients,true))query("UPDATE alert_mail SET status='cancelled' WHERE id=?",[$job['id']]);
  audit('alert.email_settings',['enabled'=>$enabled,'recipient_count'=>count($recipients)]);return ['ok'=>true];
 });
}
function queueAlertEmail(int $id,string $kind):void {
 if(setting('alert_email_enabled')!=='1'||!in_array($kind,['gauge.status','rain.threshold','gauge.reference'],true))return;
 $recipients=json_decode(setting('alert_email_recipients','[]'),true,16,JSON_THROW_ON_ERROR);
 foreach($recipients as $recipient)query('INSERT OR IGNORE INTO alert_mail(notification_id,recipient,created,next_try) VALUES(?,?,?,?)',[$id,$recipient,time(),time()]);
}
function alertEmailMessage(array $job):array {
 $payload=json_decode($job['payload'],true,32,JSON_THROW_ON_ERROR);$name=is_string($payload['name']??null)?$payload['name']:'Gauge';
 $body='River Watch alert'."\n".'Created: '.gmdate('Y-m-d H:i:s \U\T\C',(int)$job['notification_created'])."\n";
 if($job['kind']==='gauge.status'){
  $state=is_string($payload['state']??null)?$payload['state']:'unknown';$subject=$name.': '.$state;
  $body.=$subject."\n";if(is_array($payload['reading']??null))$body.='Reading: '.($payload['reading']['value']??'unknown').' '.($payload['unit']??'')."\nObserved: ".gmdate('Y-m-d H:i:s \U\T\C',(int)($payload['reading']['observed']??0))."\n";
  if(isset($payload['thresholds'][$state]))$body.='Threshold: '.$payload['thresholds'][$state].' '.($payload['unit']??'')."\n";
 }elseif($job['kind']==='rain.threshold'){
  $subject=($payload['station']??$name).': rainfall threshold reached';$body.=$subject."\nRetained rainfall: ".($payload['total']['inches']??'unknown').(!empty($payload['total']['trace'])?' plus trace':'').' in over '.($payload['hours']??'?')." hours\nThreshold: ".($payload['threshold']??'?')." in\n";
 }else{$subject=$name.': reference metadata changed';$body.=$subject."\nPrevious: ".($payload['previous']??'unknown')."\nCurrent: ".($payload['reference']??'unknown')."\nHistorical readings keep their original reference.\n";}
 $body.="\nOpen River Watch to review and acknowledge: ".(validBaseUrl()??'')."/\nEmail delivery does not acknowledge this alert.\n";
 // The agency's name distinguishes otherwise identical gauges in separate workspaces.
 $agencyName=identityQuery('SELECT name FROM agencies WHERE id=?',[activeAgencyId()])->fetchColumn();
 return ['recipient'=>$job['recipient'],'subject'=>preg_replace('/[\r\n]+/',' ','River Watch · '.$agencyName.' · '.$subject),'body'=>$body];
}
function dispatchAlertMail(?callable $sender=null):array {
 $lock=fopen(dataDirectory().'/alert-mail.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))return ['busy'=>true];$sent=0;$failed=0;$cancelled=0;
 try{
  $config=alertEmailSettings();
  foreach(query("SELECT m.*,n.kind,n.payload,n.created notification_created FROM alert_mail m JOIN notifications n ON n.id=m.notification_id WHERE m.status='pending' AND m.next_try<=? ORDER BY m.id LIMIT 10",[time()])->fetchAll() as $job){
   if(!$config['enabled']||!in_array($job['recipient'],$config['recipients'],true)||time()-$job['created']>86400){query("UPDATE alert_mail SET status='cancelled' WHERE id=?",[$job['id']]);$cancelled++;continue;}
   try{($sender??'sendAccountMail')(alertEmailMessage($job));query("UPDATE alert_mail SET status='sent',sent=?,attempts=attempts+1,error=NULL WHERE id=?",[time(),$job['id']]);$sent++;}
   catch(Throwable){$attempt=$job['attempts']+1;query('UPDATE alert_mail SET attempts=?,status=?,next_try=?,error=? WHERE id=?',[$attempt,$attempt>=5?'failed':'pending',time()+min(3600,60*2**$attempt),'SMTP delivery failed; review private server configuration.',$job['id']]);$failed++;}
  }
  return compact('sent','failed','cancelled');
 }finally{flock($lock,LOCK_UN);fclose($lock);}
}
