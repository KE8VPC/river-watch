<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
putenv('RIVER_DATA_DIR='.sys_get_temp_dir().'/river-workflow-'.bin2hex(random_bytes(6)));require dirname(__DIR__).'/app/core.php';$checks=0;
function test(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL '.$label);$checks++;echo 'PASS '.$label.PHP_EOL;}
function refused(callable $fn,string $label):void{try{$fn();}catch(Throwable){test(true,$label);return;}test(false,$label);}
$now=time();$iso=gmdate('Y-m-d\TH:i:s\Z',$now-3600);$event=['name'=>'Old closed event','location'=>'Synthetic','started'=>$iso,'status'=>'closed'];$e=saveEvent($event);
for($i=0;$i<205;$i++)saveEvent(array_merge($event,['name'=>'Later '.$i]));
test(count(operationsState()['events'])===206,'all events beyond previous 200 record cutoff are accessible');test(in_array($e,array_column(operationsState()['events'],'id'),true),'old closed event remains listed');
$input=['event_id'=>$e,'preparer'=>'Tester','start'=>$iso,'end'=>$iso,'summary'=>'Synthetic summary','gauges'=>[]];$id=saveReport($input);$r=reportRecord($id);
$change=fn($entity,$rid,$operation,$version=0)=>changeLifecycle(['entity'=>$entity,'id'=>$rid,'operation'=>$operation,'version'=>$version,'reason'=>'Synthetic correction','confirmation'=>strtoupper($operation).' '.$rid]);
refused(fn()=>changeLifecycle(['entity'=>'report','id'=>$id,'operation'=>'delete','reason'=>'Test','confirmation'=>'wrong']),'typed confirmation enforced');
refused(fn()=>$change('report',$id,'delete',0),'stale version cannot delete draft');$change('report',$id,'delete',$r['version']);test(lifecycle('report',$id)['state']==='deleted','draft deletion retained separately');
refused(fn()=>saveReport(array_merge($input,['id'=>$id,'version'=>reportRecord($id)['version']])),'deleted draft cannot be edited');refused(fn()=>finalizeReport($id,reportRecord($id)['version']),'deleted draft cannot be finalized');
$next=saveReport($input);test(reportRecord($next)['number']===2,'deleted draft number is never reused');$change('report',$id,'restore',reportRecord($id)['version']);test(lifecycle('report',$id)===null,'draft can be restored');
refused(fn()=>finalizeReport($id,$r['version']),'delete and restore invalidate old versions');setSetting('webhook_enabled','1');$final=finalizeReport($id,reportRecord($id)['version']);$frozen=query('SELECT snapshot FROM reports WHERE id=?',[$id])->fetchColumn();
refused(fn()=>$change('report',$id,'delete',$final['version']),'issued report cannot be deleted');refused(fn()=>$change('event',$e,'delete'),'event with issued reports must be closed');
$change('report',$id,'withdraw',$final['version']);test(query("SELECT status FROM outbox o JOIN notifications n ON n.id=o.notification_id WHERE CAST(json_extract(n.payload,'$.report_id') AS INTEGER)=?",[$id])->fetchColumn()==='cancelled','withdrawal cancels pending finalized-report delivery');test(lifecycle('report',$id)['state']==='withdrawn','issued report withdrawal records reason');test(query('SELECT snapshot FROM reports WHERE id=?',[$id])->fetchColumn()===$frozen,'withdrawal preserves frozen snapshot bytes');refused(fn()=>$change('report',$id,'restore',$final['version']),'withdrawn report cannot be silently reinstated');
$e2=saveEvent(array_merge($event,['name'=>'Mistaken event']));$d=saveReport(array_merge($input,['event_id'=>$e2]));$change('event',$e2,'delete');refused(fn()=>saveReport(array_merge($input,['event_id'=>$e2])),'deleted event rejects new drafts');refused(fn()=>finalizeReport($d,reportRecord($d)['version']),'deleted event rejects draft finalization');refused(fn()=>saveEvent(array_merge($event,['id'=>$e2])),'deleted event rejects edits');$change('event',$e2,'restore');test(eventRecord($e2)['name']==='Mistaken event'&&reportRecord($d)['event_id']===$e2,'restoring event preserves child drafts');
$a=eventAudit(['event_id'=>$e]);test(in_array('sitrep.withdrawn',array_column($a['rows'],'action'),true),'withdrawal visible in event audit');test(in_array('sitrep.deleted',array_column($a['rows'],'action'),true),'draft deletion visible in event audit');
refused(fn()=>authorizeAction('record-lifecycle',['role'=>'viewer']),'viewer cannot delete restore or withdraw records');
echo "$checks workflow checks passed".PHP_EOL;

