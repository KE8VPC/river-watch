'use strict';
let notificationOffset=0;
let opsPending=null,eventRestored=false,eventDirty=false,recordConfirmation=null,currentLifecycle=null;
let ops={},eventId=0,currentReport=null,reportCameras=[],reportDirty=false,historyPage=1,historyResult=null,historyRefs=[],opsBusy=false;
const deviceTime=t=>new Date((t??Date.now()/1000)*1000-new Date((t??Date.now()/1000)*1000).getTimezoneOffset()*60000).toISOString().slice(0,16);
const isoDevice=s=>new Date(s).toISOString();
function fillDefaults(){const now=Date.now()/1000;$('#event-form').elements.started.value=deviceTime(now);$('#history-form').elements.start.value=deviceTime(now-86400);$('#history-form').elements.end.value=deviceTime(now);$('#observation-form').elements.observed.value=deviceTime(now);}
fillDefaults();
$('#delete-dashboard').onclick=()=>run(async()=>{const d=data.dashboards.find(d=>d.id===selected);if(!d)return;if(!confirm(`Delete dashboard "${d.name}"? Only this saved layout will be removed. Gauges and readings remain. Unsaved changes to this dashboard will be discarded.`))return;const r=await api('dashboard-delete',{id:d.id,name:d.name});selected=r.selected;localStorage.setItem('river-dashboard',selected);dirty=false;cancelCameraEdit();$('#save-dashboard').textContent='Save layout';await refresh();message(`Dashboard "${d.name}" deleted.`)});
$('#gauge-save').onclick=()=>run(async()=>{const g=data.gauges.find(g=>g.id===Number($('#settings-gauge').value));if(!g)throw Error('Choose a gauge.');const ref=$('#gauge-reference').value;if(g.source==='manual'&&ref!==g.reference&&!confirm('Change this gauge’s reference? Older readings retain their original reference; they remain available in History & export. New trends will use the new reference.'))return;await api('gauge-edit',{id:g.id,name:$('#gauge-name').value,reference:ref});await refresh();message('Gauge details saved; history retained.')});
$('#gauge-archive').onclick=()=>run(async()=>{const g=data.gauges.find(g=>g.id===Number($('#settings-gauge').value));if(!g)return;const archive=!g.archived;if(!confirm(`${archive?'Archive':'Restore'} "${g.name}"? History and report snapshots remain available.`))return;await api('gauge-archive',{id:g.id,archived:archive});await refresh();message(archive?'Gauge archived. Provider polling and new readings are paused.':'Gauge restored.')});
$('#gauge-delete').onclick=()=>run(async()=>{const g=data.gauges.find(g=>g.id===Number($('#settings-gauge').value));if(!g)return;if(dirty)throw Error('Save or discard dashboard layout changes before deleting a gauge.');const confirmation=prompt(`Permanently delete gauge #${g.id}: ${g.name}\n${g.measurement} (${g.unit})\nAll its readings and dashboard tiles will be removed. Archive instead to preserve history.\nType DELETE ${g.id} to confirm.`);if(confirmation===null)return;await api('gauge-delete',{id:g.id,confirmation});await refresh();message(`Gauge #${g.id} deleted permanently.`)});
$('#gauge-sensors').onclick=()=>{const g=data.gauges.find(g=>g.id===Number($('#settings-gauge').value));if(!g||g.source!=='usgs')return;$('#discover-form').elements.station.value=g.station;$('#discover-form').scrollIntoView({behavior:'smooth'});$('#discover-form').requestSubmit()};
$('#station-search-form').onsubmit=e=>{e.preventDefault();run(async()=>{message('Searching USGS stations…');const r=await api('station-search',formData(e.target));$('#station-results').innerHTML=r.stations.length?r.stations.map(s=>`<p><button data-station="${esc(s.id)}">${esc(s.name)}</button><br>${esc(s.id)} · ${esc(s.county)} · ${esc(s.state)}</p>`).join(''):'<p>No stations found. Try different capitalization or a narrower area.</p>';$$('[data-station]').forEach(b=>b.onclick=()=>{$('#discover-form').elements.station.value=b.dataset.station;$('#discover-form').requestSubmit()});message(`${r.stations.length} stations found. Select one to discover its measurements.`)})};
async function loadHistoryReferences(){const id=$('#history-gauge').value;if(!id)return;const f=$('#history-form'),r=await api('history',{id,start:isoDevice(f.elements.start.value),end:isoDevice(f.elements.end.value),page:1});historyRefs=r.references;if(!historyRefs.length)historyRefs=[{unit:r.gauge.unit,reference:r.gauge.reference}];$('#history-reference').innerHTML=historyRefs.map((r,i)=>`<option value="${i}">${esc(r.unit)} · ${esc(r.reference)}</option>`).join('');const i=historyRefs.findIndex(x=>x.unit===r.gauge.unit&&x.reference===r.gauge.reference);$('#history-reference').value=Math.max(0,i);}
function historyInput(){const f=$('#history-form'),ref=historyRefs[Number($('#history-reference').value)];if(!ref)throw Error('Choose a gauge and reference first.');return {id:Number(f.elements.id.value),start:isoDevice(f.elements.start.value),end:isoDevice(f.elements.end.value),unit:ref.unit,reference:ref.reference,page:historyPage};}
async function loadHistory(){historyResult=await api('history',historyInput());const r=historyResult;$('#history-summary').textContent=`${r.count} retained readings in range • ${r.sampled?'Graph preserves bucket minima/maxima; CSV includes every reading.':'All range points shown.'} • page ${r.page} of ${Math.max(1,Math.ceil(r.count/100))}`;const g={...r.gauge,history:r.rows,state:{latest:r.rows.at(-1)||null,rate:null,trend:'Selected historical range'}};$('#history-plot').innerHTML=graph(g);$('#history-table').innerHTML=`<table><tr><th>Observed</th><th>Value</th><th>Observer</th><th>Quality</th></tr>${r.records.map(x=>`<tr><td>${esc(new Date(x.observed*1000).toLocaleString())}</td><td>${level(x.value,x.unit)}</td><td>${esc(x.observer)}</td><td>${esc(x.quality)}</td></tr>`).join('')}</table>`;$('#history-previous').disabled=historyPage<=1;$('#history-next').disabled=historyPage*100>=r.count;}
$('#history-gauge').onchange=()=>run(async()=>{historyPage=1;await loadHistoryReferences();await loadHistory()});$('#history-reference').onchange=()=>run(async()=>{historyPage=1;await loadHistory()});$('#history-form').onsubmit=e=>{e.preventDefault();run(async()=>{historyPage=1;await loadHistory()})};$('#history-previous').onclick=()=>run(async()=>{historyPage=Math.max(1,historyPage-1);await loadHistory()});$('#history-next').onclick=()=>run(async()=>{historyPage++;await loadHistory()});$('#history-export').onclick=()=>run(async()=>{const input=historyInput();const a=document.createElement('a');a.href='api.php?'+new URLSearchParams({action:'history-csv',...input});a.click()});
function rememberEvent(){sessionStorage.setItem('river-event',String(eventId));}
function eventFill(){eventDirty=false;const e=ops.events?.find(e=>e.id===eventId);const f=$('#event-form');f.reset();f.elements.started.value=deviceTime(e?.started);if(e){for(const key of ['name','location','status','description'])f.elements[key].value=e[key];}$('#new-report').disabled=!eventId||!!e?.lifecycle_state;$('#delete-event').hidden=!eventId||!!e?.lifecycle_state;$('#restore-event').hidden=!e?.lifecycle_state;for(const field of f.elements)field.disabled=!!e?.lifecycle_state;$('#event-save-status').textContent=e?.lifecycle_state?'Deleted event — restore it to edit or use its drafts.':e?'Saved event · updated '+new Date(e.updated*1000).toLocaleString():'New event — not saved yet.';}
async function eventDetail(restore=false){if(!eventId){$('#report-list').innerHTML='<p>Save an event before creating reports.</p>';return;}const requestedEvent=eventId;$('#report-list').innerHTML='<p>Loading saved SITREPs…</p>';const r=await api('event-detail',{id:requestedEvent});if(eventId!==requestedEvent)return;$('#report-list').innerHTML=r.reports.filter(x=>$('#show-deleted-events').checked||x.lifecycle_state!=='deleted').length?r.reports.filter(x=>$('#show-deleted-events').checked||x.lifecycle_state!=='deleted').map(x=>`<p><button data-report="${x.id}">SITREP #${x.number} · ${esc(x.lifecycle_state||x.status)}</button> · ${esc(new Date(x.updated*1000).toLocaleString())}</p>`).join(''):(session.user?.role==='viewer'?'<p>No saved SITREPs for this event.</p>':'<p>No saved SITREPs for this event. Choose New SITREP to start one.</p>');$$('[data-report]').forEach(b=>b.onclick=()=>run(async()=>{if((reportDirty||eventDirty)&&!confirm('Discard unsaved event or report edits?'))return;await reportLoad(Number(b.dataset.report))}));if(restore&&!reportDirty&&!currentReport){const saved=Number(sessionStorage.getItem('river-report-'+eventId));const match=r.reports.find(x=>x.id===saved&&x.lifecycle_state!=='deleted');if(match)await reportLoad(match.id);}}

function closeReport(){$('#record-confirm').hidden=true;recordConfirmation=null;currentLifecycle=null;currentReport=null;reportDirty=false;reportCameras=[];$('#report-editor').hidden=true;}
$('#event-select').onchange=()=>run(async()=>{if((reportDirty||eventDirty)&&!confirm('Discard unsaved event or report edits?')){$('#event-select').value=eventId;return;}eventId=Number($('#event-select').value);rememberEvent();closeReport();eventFill();await eventDetail(true)});$('#new-event').onclick=()=>{if((reportDirty||eventDirty)&&!confirm('Discard unsaved event or report edits?'))return;eventId=0;rememberEvent();$('#event-select').value='0';closeReport();eventFill();run(eventDetail)};
async function savingForm(form,status,work){const button=form.querySelector('button[type="submit"],button:not([type])');if(button)button.disabled=true;status.textContent='Saving…';try{await work();}catch(error){status.textContent='Not saved: '+error.message;throw error;}finally{if(button)button.disabled=false;}}
$('#event-form').onsubmit=e=>{e.preventDefault();const form=e.currentTarget;run(()=>savingForm(form,$('#event-save-status'),async()=>{const input=formData(form);input.started=isoDevice(input.started);input.id=eventId;const r=await api('event-save',input);eventId=r.id;rememberEvent();await operationsRefresh(true);eventFill();await eventDetail();message('Flood event saved.');$('#event-save-status').textContent='Event saved at '+new Date().toLocaleTimeString()+'. It is available in the Flood event list.';}))};

function reportLinks(){const id=currentReport?.id,removed=!!currentLifecycle||!!ops.events?.find(e=>e.id===eventId)?.lifecycle_state;$('#delete-report').hidden=!id||currentReport?.status!=='draft'||removed;$('#restore-report').hidden=!id||currentLifecycle?.state!=='deleted'||!!ops.events?.find(e=>e.id===eventId)?.lifecycle_state;$('#withdraw-report').hidden=!id||currentReport?.status!=='final'||removed;$('#report-print').hidden=!id;$('#report-json').hidden=!id;$('#report-print').href=`report.php?id=${id}`;$('#report-json').href=`report.php?id=${id}&format=json`;$('#report-json').textContent=currentReport?.status==='final'?'Download frozen report JSON':'Download draft JSON';$('#finalize-report').disabled=!id||(currentReport.status==='final'||removed);$('#upload-attachment').disabled=!id||(currentReport.status==='final'||removed);$('#save-report').hidden=(currentReport?.status==='final'||removed);$('#report-rain').disabled=(currentReport?.status==='final'||removed);$('#report-fields').disabled=(currentReport?.status==='final'||removed);$('#camera-observation-editor').hidden=(currentReport?.status==='final'||removed);$('#attachment-form').hidden=(currentReport?.status==='final'||removed);if(typeof applyRoleUI==='function')applyRoleUI();}
function reportFill(){$('#report-attachments').innerHTML='';const b=currentReport?.body,f=$('#report-form');f.reset();$('#report-rain').checked=!!b?.include_rain;const now=Date.now()/1000;for(const key of ['preparer','summary','changes','impacts','actions','resources','needs','next_steps'])f.elements[key].value=b?.[key]||'';f.elements.start.value=deviceTime(b?.start??now-86400);f.elements.end.value=deviceTime(b?.end??now);f.elements.next_update.value=b?.next_update?deviceTime(b.next_update):'';$('#report-gauges').innerHTML=data.gauges.map(g=>`<option value="${g.id}" ${b?.gauges?.includes(g.id)?'selected':''}>${esc(g.name)}${g.archived?' (archived)':''} · ${esc(g.unit)}</option>`).join('');reportCameras=structuredClone(b?.cameras||[]);$('#report-editor').hidden=false;$('#report-heading').textContent=currentReport?.id?`SITREP #${currentReport.number} · ${currentLifecycle?.state||currentReport.status}`:'New draft SITREP';$('#report-status').textContent=currentLifecycle?`${currentLifecycle.state.toUpperCase()}: ${currentLifecycle.reason}. Retained for history.`:currentReport?.status==='final'?'Final report is frozen. Create a new SITREP for updates or corrections.':'Draft. Save edits before previewing or finalizing; images are uploaded only to a saved draft.';reportLinks();renderObservations();reportDirty=false;}
$('#new-report').onclick=()=>{if(!eventId){message('Save an event first.');return;}if((reportDirty||eventDirty)&&!confirm('Discard unsaved event or report edits?'))return;currentLifecycle=null;currentReport=null;reportFill();$('#report-editor').scrollIntoView({block:'start'})};
async function reportLoad(id){const r=await api('report-get',{id});if(r.report.event_id!==eventId)return;currentLifecycle=r.lifecycle;currentReport=r.report;sessionStorage.setItem('river-report-'+eventId,String(id));reportFill();$('#report-attachments').innerHTML=r.preview.attachments.map(a=>`<figure><img src="attachment.php?id=${a.id}" alt="${esc(a.name)}"><figcaption>${esc(a.name)} · ${number(a.bytes/1024)} KB</figcaption></figure>`).join('');}
function reportInput(){const f=$('#report-form'),input=formData(f);input.id=currentReport?.id||0;input.version=currentReport?.version||0;input.event_id=eventId;input.start=isoDevice(input.start);input.end=isoDevice(input.end);input.next_update=input.next_update?isoDevice(input.next_update):'';input.gauges=[...$('#report-gauges').selectedOptions].map(o=>Number(o.value));input.include_rain=$('#report-rain').checked;input.cameras=reportCameras.map(c=>({...c,observed:new Date(c.observed*1000).toISOString()}));return input;}
$('#report-form').addEventListener('input',e=>{if(e.target.id!=='report-autosave')reportDirty=true});$('#report-form').onsubmit=e=>{e.preventDefault();const form=e.currentTarget;run(()=>savingForm(form,$('#report-status'),async()=>{const r=await api('report-save',reportInput());currentReport=r.report;reportDirty=false;sessionStorage.setItem('river-report-'+eventId,String(r.report.id));reportLinks();await eventDetail();await reportLoad(r.report.id);message('Draft saved.');$('#report-status').textContent='SITREP #'+r.report.number+' saved at '+new Date().toLocaleTimeString()+'. Finalize only when ready to issue.';}))};
$('#finalize-report').onclick=()=>run(async()=>{
 if(reportDirty||eventDirty){$('#report-status').textContent='Not finalized: save the event and draft edits first, then review & finalize.';return;}
 if(!currentReport?.id)return;
 const id=currentReport.id,version=currentReport.version;
 openRecordConfirmation(`Finalize SITREP #${currentReport.number}`,`Issue the saved draft and freeze its text, agency branding, event details, readings and images. Preview the saved report before confirming. Corrections require a new SITREP.`,`FINALIZE ${id}`,false,async()=>{
  if(reportDirty||eventDirty||currentReport?.id!==id)throw Error('The open event or draft changed. Save and review it again before finalizing.');const r=await api('report-finalize',{id,version});await reportLoad(r.report.id);await eventDetail();await operationsRefresh();$('#report-status').textContent=`SITREP #${r.report.number} finalized successfully. Use Print / Save PDF to issue a copy.`;message('SITREP finalized successfully.');
 });
});
function renderObservations(){$('#report-observations').innerHTML=reportCameras.map((c,i)=>`<div class="observation"><h3>${esc(c.name)}</h3><p>${esc(new Date(c.observed*1000).toLocaleString())} · ${esc(c.observer)}</p><p>${esc(c.observation)}</p>${currentReport?.status==='final'?'':`<button type="button" data-remove-observation="${i}">Remove observation</button>`}</div>`).join('');$$('[data-remove-observation]').forEach(b=>b.onclick=()=>{reportCameras.splice(Number(b.dataset.removeObservation),1);reportDirty=true;renderObservations()});}
$('#observation-camera').onchange=()=>{const t=allCameraTiles().find(t=>t.camera_id===$('#observation-camera').value);if(t){$('#observation-form').elements.name.value=t.name;$('#observation-form').elements.url.value=t.url;}};
function allCameraTiles(){const m=new Map();for(const d of data.dashboards)for(const t of d.tiles)if(t.type==='camera')m.set(t.camera_id,t);return [...m.values()];}
$('#observation-form').onsubmit=e=>{e.preventDefault();run(async()=>{const c=formData(e.target);const url=new URL(c.url);if(!/^https?:$/.test(url.protocol)||url.username||url.password)throw Error('Use a camera HTTP/HTTPS URL without embedded credentials.');c.observed=new Date(c.observed).getTime()/1000;reportCameras.push(c);reportDirty=true;renderObservations();message('Observation added locally. Save draft to retain it.')})};
$('#attachment-form').onsubmit=e=>{e.preventDefault();run(async()=>{if(reportDirty)throw Error('Save draft edits before uploading an image.');const file=$('#attachment-file').files[0];if(!file||file.size>1000000)throw Error('Choose an image no larger than 1 MB.');const base64=await new Promise((resolve,reject)=>{const reader=new FileReader();reader.onload=()=>resolve(String(reader.result).split(',')[1]);reader.onerror=reject;reader.readAsDataURL(file)});await api('attachment-add',{report_id:currentReport.id,name:file.name,base64});await reportLoad(currentReport.id);message('Image retained privately in this draft.')})};
function alertDescription(n){
 let p={};try{p=JSON.parse(n.payload)||{};}catch{}
 const when=t=>new Date(t*1000).toLocaleString();
 if(n.kind==='gauge.status'){
  const unit=p.unit?' '+p.unit:'',t=p.thresholds||{},reading=p.reading;
  const lines=[(p.previous??'initial')+' → '+(p.state||'unknown')];
  if(Number.isFinite(reading?.value))lines.push('Reading: '+reading.value+unit+(reading.observed?' at '+when(reading.observed):''));
  if(p.state==='warning'&&Number.isFinite(t.warning))lines.push('Warning threshold: '+t.warning+unit);
  if(p.state==='critical'&&Number.isFinite(t.critical))lines.push('Critical threshold: '+t.critical+unit);
  if(p.state==='stale'&&Number.isFinite(t.stale_minutes))lines.push('Stale after '+t.stale_minutes+' minutes');
  return [p.name||'Gauge status',lines];
 }
 if(n.kind==='rain.threshold'){
  const lines=[];
  if(Number.isFinite(p.total?.inches))lines.push(p.total.inches+' in'+(p.total.trace?' plus trace':'')+(p.hours?' over '+p.hours+' h':''));
  if(Number.isFinite(p.threshold))lines.push('Threshold: '+p.threshold+' in');
  if(p.observed)lines.push('Window ended '+when(p.observed));
  return ['Rainfall threshold'+(p.station?' · '+p.station:''),lines];
 }
 if(n.kind==='gauge.reference')return ['Reference change'+(p.name?' · '+p.name:''),['Historical references retained']];
 if(n.kind==='sitrep.finalized')return ['SITREP'+(p.number?' #'+p.number:'')+(p.event?' · '+p.event:''),['Report finalized']];
 return ['Alert',[]];
}
function alertCard(n,canAcknowledge){
 const [title,lines]=alertDescription(n);
 const details=[(canAcknowledge?'':'Created: ')+new Date(n.created*1000).toLocaleString(),...lines].map(esc).join(' · ');
 const actor=n.actor_name&&n.actor_name!==n.actor_username?n.actor_name+' ('+n.actor_username+')':n.actor_username;
 const acknowledgement=n.acknowledged_at?'Acknowledged by '+actor+' at '+new Date(n.acknowledged_at*1000).toLocaleString()+'.':'Acknowledgement time and account were not recorded.';
 return `<div class="observation"><strong>${esc(title)}</strong><p>${details}</p>${canAcknowledge?`<button data-ack="${Number(n.id)}">Acknowledge</button>`:`<p>${esc(acknowledgement)}</p>`}</div>`;
}
let alertHistoryNext=null,alertHistoryBusy=false,alertHistoryPages=[],alertHistoryKind=null;
async function loadAlertHistory(pages=[0]){
 if(alertHistoryBusy||session.user?.role!=='admin')return;
 const status=$('#alert-history-status'),latest=$('#alert-history-latest'),older=$('#alert-history-older'),newer=$('#alert-history-newer'),filter=$('#alert-history-kind');
 const kind=filter.value;
 if(kind!==alertHistoryKind){
  alertHistoryNext=null;alertHistoryPages=[];$('#acknowledged-alerts').innerHTML='';
 }
 alertHistoryBusy=true;latest.disabled=older.disabled=newer.disabled=filter.disabled=true;status.textContent='Loading acknowledged alerts…';
 try{
  const result=await api('notification-history',{before:pages.at(-1),kind});
  $('#acknowledged-alerts').innerHTML=result.alerts.map(n=>alertCard(n,false)).join('')||'<p>No acknowledged alerts match this selection.</p>';
  alertHistoryPages=pages;alertHistoryKind=kind;alertHistoryNext=result.next_before;
  status.textContent=result.alerts.length?'Page '+pages.length+(alertHistoryNext?' · more alerts available':' · last page'):'';
 }catch(e){status.textContent=e.message;}
 finally{alertHistoryBusy=false;latest.disabled=filter.disabled=false;older.disabled=alertHistoryNext===null;newer.disabled=alertHistoryPages.length<2;}
}
$('#alert-history').addEventListener('toggle',()=>{if($('#alert-history').open)run(()=>loadAlertHistory());});
$('#alert-history-latest').onclick=()=>run(()=>loadAlertHistory());
$('#alert-history-newer').onclick=()=>{if(alertHistoryPages.length>1)return run(()=>loadAlertHistory(alertHistoryPages.slice(0,-1)));};
$('#alert-history-older').onclick=()=>{if(alertHistoryNext!==null)return run(()=>loadAlertHistory([...alertHistoryPages,alertHistoryNext]));};
$('#alert-history-kind').onchange=()=>run(()=>loadAlertHistory());
function displayNotifications(){
 const pending=(ops.notifications||[]).filter(n=>!n.acknowledged);
 $('#notification-list').innerHTML=pending.length?pending.map(n=>alertCard(n,true)).join(''):'<p>No alerts need acknowledgement.</p>';
 notificationOffset=ops.notification_offset||0;$('#notification-paging').hidden=!ops.unread;$('#notification-page').textContent=ops.unread?`${notificationOffset+1}–${notificationOffset+(ops.notifications?.length||0)} of ${ops.unread} awaiting acknowledgement`:'';$('#notifications-previous').disabled=notificationOffset===0;$('#notifications-next').disabled=notificationOffset+10>=ops.unread;$$('[data-ack]').forEach(b=>b.onclick=()=>run(async()=>{await api('notification-ack',{id:Number(b.dataset.ack)});await operationsRefresh();if($('#alert-history').open)await loadAlertHistory();}));}
function displayWorker(){const w=ops.worker,finished=Number(w?.finished||0),age=finished?Date.now()/1000-finished:null;$('#worker-health').innerHTML=`<p>Last started: ${w?.started?esc(new Date(Number(w.started)*1000).toLocaleString()):'Never'}</p><p>Last finished: ${finished?esc(new Date(finished*1000).toLocaleString()):'Never'}</p><p>${age===null?'No scheduled run recorded.':age>1800?'Scheduler has not completed a run within 30 minutes.':'Recent scheduled run recorded.'}</p>${w?.error?`<p class="provider-error">${esc(w.error)}</p>`:''}`;$('#worker-health').insertAdjacentHTML('beforeend',`<p>Database schema ${esc(ops.runtime?.schema)} ready • PHP ${esc(ops.runtime?.php)} • SQLite ${esc(ops.runtime?.sqlite)} • USGS network support: ${ops.runtime?.curl?'available':'cURL missing'}</p>`);}

async function operationsRefresh(fresh=false){if(opsPending){await opsPending;if(!fresh)return;}opsPending=operationsRefreshWork().finally(()=>{opsPending=null});return opsPending;}
async function operationsRefreshWork(){opsBusy=true;try{ops=await api('operations',{notification_offset:notificationOffset});$('[data-view="alerts"]').textContent=`Alerts & scheduler${ops.unread?' ('+ops.unread+')':''}`;const select=$('#event-select');renderEventOptions();if(!eventRestored){eventRestored=true;const saved=sessionStorage.getItem('river-event');eventId=saved===null?(ops.events.find(e=>!e.lifecycle_state)?.id||0):Number(saved);if(eventId&&!ops.events.some(e=>e.id===eventId))eventId=ops.events[0]?.id||0;select.value=eventId;eventFill();await eventDetail(true);}renderEventOptions();const prev=$('#history-gauge').value;$('#history-gauge').innerHTML=options(data.gauges);if(data.gauges.some(g=>String(g.id)===prev))$('#history-gauge').value=prev;if(!historyRefs.length&&data.gauges.length)await loadHistoryReferences();const currentCamera=$('#observation-camera').value;$('#observation-camera').innerHTML='<option value="">Enter a camera manually</option>'+allCameraTiles().map(t=>`<option value="${t.camera_id}">${esc(t.name)}</option>`).join('');$('#observation-camera').value=currentCamera;displayNotifications();displayWorker();$('#new-report').disabled=!eventId||!!ops.events?.find(e=>e.id===eventId)?.lifecycle_state;if(typeof applyRoleUI==='function')applyRoleUI();}finally{opsBusy=false}}
window.addEventListener('beforeunload',e=>{if(reportDirty||eventDirty){e.preventDefault();e.returnValue=''}});

function renderEventOptions(){
 const term=$('#event-search').value.trim().toLowerCase(),show=$('#show-deleted-events').checked;
 const events=(ops.events||[]).filter(e=>e.id===eventId||((show||!e.lifecycle_state)&&`${e.name} ${e.location} ${e.status}`.toLowerCase().includes(term)));
 $('#event-select').innerHTML='<option value="0">New event</option>'+events.map(e=>`<option value="${e.id}">#${e.id} · ${esc(e.name)} · ${esc(e.lifecycle_state||e.status)} · ${esc(new Date(e.started*1000).toLocaleDateString())}</option>`).join('');$('#event-select').value=eventId;
}
$('#event-search').oninput=renderEventOptions;
$('#show-deleted-events').onchange=()=>{renderEventOptions();run(()=>eventDetail())};
$('#event-form').addEventListener('input',()=>{eventDirty=true});
function openRecordConfirmation(title,description,expected,reason,work){
 recordConfirmation={expected,work};$('#record-confirm-title').textContent=title;$('#record-confirm-description').textContent=description;
 $('#record-confirm-form').reset();$('#record-result').textContent='';$('#record-reason-label').hidden=!reason;$('#record-reason').required=reason;
 $('#record-confirmation').placeholder=`Type ${expected}`;$('#record-confirm').hidden=false;$('#record-confirm').scrollIntoView({block:'center'});$('#record-confirmation').focus();
}
$('#record-cancel').onclick=()=>{recordConfirmation=null;$('#record-confirm').hidden=true};
$('#record-confirm-form').onsubmit=async e=>{
 e.preventDefault();if(!recordConfirmation)return;const pending=recordConfirmation;
 if($('#record-confirmation').value!==pending.expected){$('#record-result').textContent='Type '+pending.expected+' exactly to confirm.';return;}
 $('#record-proceed').disabled=true;$('#record-cancel').disabled=true;$('#record-result').textContent='Processing…';
 try{await pending.work($('#record-reason').value);recordConfirmation=null;$('#record-confirm').hidden=true;}
 catch(error){$('#record-result').textContent='Not completed: '+error.message;}
 finally{$('#record-proceed').disabled=false;$('#record-cancel').disabled=false;}
};
function lifecycleAction(entity,operation){
 if(reportDirty||eventDirty){message('Save or discard your edits before removing or restoring a record.');return;}
 const id=entity==='event'?eventId:currentReport?.id,version=currentReport?.version;if(!id)return;
 const label=operation==='withdraw'?'Withdraw issued SITREP':operation==='restore'?'Restore record':entity==='event'?'Delete event':'Delete draft';
 const description=operation==='withdraw'?'The issued snapshot stays frozen. Future previews and exports will show the withdrawal reason. Issue a new SITREP for corrections.':operation==='restore'?'Return this record to the normal list. Its identity and report numbering are preserved.':'Remove this record from normal lists. Its records, attachments and audit history are retained; use Show deleted events / drafts to restore it. Events with issued reports must be Closed instead.';
 openRecordConfirmation(label,description,operation.toUpperCase()+' '+id,true,async reason=>{
  if(reportDirty||eventDirty||(entity==='event'?eventId:currentReport?.id)!==id)throw Error('The open record changed. Review it again.');await api('record-lifecycle',{entity,id,version,operation,reason,confirmation:operation.toUpperCase()+' '+id});
  if(entity==='event'){eventId=operation==='restore'?id:0;rememberEvent();closeReport();await operationsRefresh(true);eventFill();await eventDetail();}
  else{await reportLoad(id);await eventDetail();}
  message(label+' completed. Audit history retained.');
 });
}
$('#delete-event').onclick=()=>lifecycleAction('event','delete');$('#restore-event').onclick=()=>lifecycleAction('event','restore');
$('#delete-report').onclick=()=>lifecycleAction('report','delete');$('#restore-report').onclick=()=>lifecycleAction('report','restore');$('#withdraw-report').onclick=()=>lifecycleAction('report','withdraw');

$('#notifications-previous').onclick=()=>run(async()=>{notificationOffset=Math.max(0,notificationOffset-10);await operationsRefresh();});
$('#notifications-next').onclick=()=>run(async()=>{notificationOffset+=10;await operationsRefresh();});
