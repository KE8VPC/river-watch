<?php
declare(strict_types=1);
function lifecycleSchema(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS record_lifecycle(entity TEXT NOT NULL,record_id INTEGER NOT NULL,state TEXT NOT NULL,reason TEXT NOT NULL,changed INTEGER NOT NULL,PRIMARY KEY(entity,record_id));");
}
function lifecycle(string $entity,int $id):?array {
 return query('SELECT state,reason,changed FROM record_lifecycle WHERE entity=? AND record_id=?',[$entity,$id])->fetch()?:null;
}
function requireLiveEvent(int $id):array {
 $e=eventRecord($id);if(lifecycle('event',$id))throw new InvalidArgumentException('This event is deleted. Restore it before making changes.');return $e;
}
function requireLiveReport(int $id):array {
 $r=reportRecord($id);requireLiveEvent($r['event_id']);if((lifecycle('report',$id)['state']??'')==='deleted')throw new InvalidArgumentException('This draft is deleted. Restore it before making changes.');return $r;
}
function changeLifecycle(array $in):array {
 $entity=$in['entity']??'';$id=(int)($in['id']??0);$action=$in['operation']??'';
 if(!in_array($entity,['event','report'],true)||!in_array($action,['delete','restore','withdraw'],true))throw new InvalidArgumentException('Unknown record operation.');
 $reason=textField($in['reason']??'',1000);
 if(($in['confirmation']??'')!==strtoupper($action).' '.$id)throw new InvalidArgumentException('Type '.strtoupper($action).' '.$id.' to confirm.');
 return transaction(function()use($entity,$id,$action,$reason,$in){
  $record=$entity==='event'?eventRecord($id):reportRecord($id);$old=lifecycle($entity,$id);
  $event=$entity==='event'?$record:eventRecord($record['event_id']);
  if($entity==='report'){
   requireLiveEvent($event['id']);
   if((int)($in['version']??0)!==$record['version'])throw new InvalidArgumentException('Draft changed. Reload it before continuing.');
   if($action==='delete'&&$record['status']!=='draft')throw new InvalidArgumentException('Issued reports must be withdrawn, not deleted.');
   if($action==='withdraw'&&$record['status']!=='final')throw new InvalidArgumentException('Only an issued report can be withdrawn.');
   if($action==='restore'&&($old['state']??'')!=='deleted')throw new InvalidArgumentException('Only deleted drafts can be restored. Withdrawal of an issued report is permanent; issue a correction.');
  }else{
   if($action==='withdraw')throw new InvalidArgumentException('Withdraw an issued SITREP instead.');
   if($action==='delete'&&(int)query("SELECT COUNT(*) FROM reports WHERE event_id=? AND status='final'",[$id])->fetchColumn())throw new InvalidArgumentException('This event has issued reports. Set its status to Closed to keep its report history accessible.');
  }
  if($action==='restore'){
   if(!$old)throw new InvalidArgumentException('This record is not deleted.');
   query('DELETE FROM record_lifecycle WHERE entity=? AND record_id=?',[$entity,$id]);
  }else{
   if($old)throw new InvalidArgumentException('This record has already been removed. Reload the list.');
   query('INSERT INTO record_lifecycle VALUES(?,?,?,?,?)',[$entity,$id,$action==='withdraw'?'withdrawn':'deleted',$reason,time()]);
  }
  // Advance draft versions on deletion/restoration without changing immutable issued reports.
  if($entity==='report'&&$record['status']==='draft')query('UPDATE reports SET version=version+1,updated=? WHERE id=?',[time(),$id]);
  if($action==='withdraw')query("UPDATE outbox SET status='cancelled',error='SITREP withdrawn before queued delivery' WHERE status='pending' AND notification_id IN (SELECT id FROM notifications WHERE kind='sitrep.finalized' AND CAST(json_extract(payload,'$.report_id') AS INTEGER)=?)",[$id]);
  $label=$action==='restore'?'restored':($action==='withdraw'?'withdrawn':'deleted');
  audit(($entity==='event'?'event.':'sitrep.').$label,['id'=>$id,'event_id'=>$event['id'],'event_name'=>$event['name'],'number'=>$record['number']??null,'reason'=>$reason]);
  return ['ok'=>true];
 });
}
