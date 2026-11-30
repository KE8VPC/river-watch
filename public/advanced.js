'use strict';
let agencyOptions=[],draftSaveBusy=false,advancedDraftTimer=null;
const isAdmin=()=>session.user?.role==='admin',isEditor=()=>['admin','editor'].includes(session.user?.role),isReviewer=()=>['admin','reviewer'].includes(session.user?.role);
const originalRoleUI=applyRoleUI;
applyRoleUI=function(){
 originalRoleUI();if(!session.user)return;const role=session.user.role;
 $('#account-menu').hidden=!isAdmin();$('#account-identity').textContent=session.user.name+' ('+session.user.username+') · '+role;$('#user-form').closest('.panel').hidden=!isAdmin();$('#invite-account').hidden=!isAdmin();
 $('#import').hidden=!isEditor();
 if(role==='viewer')return;
 for(const selector of ['.dashboard-buttons','.dashboard-layout','.event-branding','#user-form','#new-user','#users-list','#rain-region-form','#alert-settings','#data-services-panel','#agency-admin-panel']){const el=$(selector);if(el)el.hidden=!isAdmin();}
 for(const view of ['dashboard-settings','manage','alerts'])$(`[data-view="${view}"]`).hidden=!isAdmin();
 const frozen=currentReport?.status==='final'||!!currentLifecycle||!!ops.events?.find(e=>e.id===eventId)?.lifecycle_state;
 $('#event-form').querySelectorAll('input,textarea,select,button').forEach(el=>el.disabled=!isEditor()||!!ops.events?.find(e=>e.id===eventId)?.lifecycle_state);
 $('#new-event').hidden=!isEditor();$('#new-report').hidden=!isEditor();$('#delete-event').hidden=!isAdmin()||!eventId||!!ops.events?.find(e=>e.id===eventId)?.lifecycle_state;$('#restore-event').hidden=!isAdmin()||!ops.events?.find(e=>e.id===eventId)?.lifecycle_state;
 $('#report-fields').disabled=!isEditor()||frozen;$('#report-rain').disabled=!isEditor()||frozen;$('#report-autosave').disabled=!isEditor()||frozen;
 $('#save-report').hidden=!isEditor()||frozen;$('#finalize-report').hidden=!isReviewer();$('#delete-report').hidden=!isAdmin()||!currentReport?.id||frozen;
 $('#restore-report').hidden=!isAdmin()||currentLifecycle?.state!=='deleted';$('#withdraw-report').hidden=!isReviewer()||currentReport?.status!=='final'||!!currentLifecycle;
 $('#camera-observation-editor').hidden=!isEditor()||frozen;$('#attachment-form').hidden=!isEditor()||frozen;$('#tile-tools').hidden=!isAdmin()||!$('#edit-layout').checked;
 $$('[data-rain-select],[data-rain-poll],[data-rain-toggle],[data-ack]').forEach(el=>el.hidden=!isAdmin());
 const id=currentReport?.id;$('#report-pdf').hidden=!id;$('#report-pdf').href=`report.php?id=${id}&format=pdf`;
};
$('#recovery-form').onsubmit=e=>{e.preventDefault();run(async()=>{const r=await api('recover-request',formData(e.currentTarget));$('#recovery-status').textContent=r.message;});};
const userForm=$('#user-form');userForm.insertAdjacentHTML('afterbegin','<label>Email for invitations / recovery <input name="email" type="email" maxlength="254" autocomplete="off"></label><label>Agency <select name="agency_id" id="user-agency"><option value="1">Default agency</option></select></label>');
userForm.insertAdjacentHTML('afterend','<button id="invite-account" type="button">Email invitation to selected user</button><p>Save the account and email first. Invitations and recovery mail are delivered by the scheduled worker after SMTP is configured.</p>');
$('#invite-account').onclick=()=>run(async()=>{const id=Number(userForm.elements.id.value);if(!id)throw Error('Select and save an existing account first.');await api('account-invite',{id});$('#user-status').textContent='Invitation queued for the next scheduled worker.';});
$('#account').insertAdjacentHTML('beforeend','<div id="agency-admin-panel" class="panel" hidden><h2>Agency workspaces</h2><p>Each agency has separate operational records, branding, images and dashboards. Existing records belong to Default agency. Installation administrators can switch workspaces; other accounts stay in their assigned agency.</p><div class="row"><label>Active agency <select id="active-agency"></select></label><button id="switch-agency" type="button">Switch workspace</button></div><form id="agency-form"><label>New agency name <input name="name" required maxlength="160"></label><button>Create isolated agency</button></form></div>');
async function loadAgencyOptions(){if(!session.user||session.user.role==='viewer')return;const r=await api('agency-state',{});agencyOptions=r.agencies;const options=r.agencies.map(a=>`<option value="${a.id}" ${a.id===r.active?'selected':''}>${esc(a.name)}</option>`).join('');$('#active-agency').innerHTML=options;$('#active-agency').value=r.active;$('#user-agency').innerHTML=options;$('#agency-admin-panel').hidden=!isAdmin()||session.user.agency_id!==1;}
$('[data-view="account"]').addEventListener('click',()=>run(loadAgencyOptions));
$('#agency-form').onsubmit=e=>{e.preventDefault();run(async()=>{await api('agency-save',formData(e.currentTarget));e.target.reset();await loadAgencyOptions();message('Isolated agency created. Assign its users and switch workspace to configure its dashboard.');});};
$('#switch-agency').onclick=()=>run(async()=>{if(dirty||eventDirty||reportDirty)throw Error('Save or discard your edits before switching agencies.');await api('agency-switch',{id:Number($('#active-agency').value)});sessionStorage.removeItem('river-event');localStorage.removeItem('river-dashboard');for(let i=sessionStorage.length-1;i>=0;i--){const key=sessionStorage.key(i);if(key.startsWith('river-report-'))sessionStorage.removeItem(key);}location.reload();});

function draftFingerprint(input){const {id,version,...body}=input;return JSON.stringify(body);}
async function persistAdvancedDraft(autosave=false){
 if(draftSaveBusy||!isEditor()||currentReport?.status==='final'||currentLifecycle||!eventId)return;
 if(eventDirty){if(!autosave)throw Error('Save event edits before saving the report.');return;}
 const form=$('#report-form');if(!form.checkValidity()){if(!autosave)form.reportValidity();return;}const input=reportInput(),fingerprint=draftFingerprint(input),requestedEvent=eventId;
 draftSaveBusy=true;$('#save-report').disabled=true;$('#finalize-report').disabled=true;$('#report-status').textContent=autosave?'Autosaving…':'Saving…';
 try{const r=await api('report-save',{...input,autosave});if(eventId!==requestedEvent)return;currentReport=r.report;sessionStorage.setItem('river-report-'+eventId,String(r.report.id));reportDirty=draftFingerprint(reportInput())!==fingerprint;$('#report-heading').textContent=`SITREP #${r.report.number} · draft`;reportLinks();await eventDetail();$('#report-status').textContent=`${autosave?'Autosaved':'Saved'} SITREP #${r.report.number} · revision ${r.report.version} at ${new Date().toLocaleTimeString()}.${reportDirty?' Newer edits are still waiting to save.':''}`;
 }catch(error){$('#report-autosave').checked=false;$('#report-status').textContent='Not saved: '+error.message+' Your edits remain on this page. Autosave paused.';if(!autosave)throw error;}
 finally{draftSaveBusy=false;$('#save-report').disabled=false;reportLinks();}
}
$('#report-form').onsubmit=e=>{e.preventDefault();run(()=>persistAdvancedDraft(false));};
advancedDraftTimer=setInterval(()=>{if($('#report-autosave').checked&&reportDirty&&!$('#report-editor').hidden&&!recordConfirmation)run(()=>persistAdvancedDraft(true));},8000);
$('#load-report-revisions').onclick=()=>run(async()=>{if(!currentReport?.id)throw Error('Select a saved report.');const r=await api('report-revisions',{id:currentReport.id});$('#report-revisions').innerHTML=r.revisions.length?r.revisions.map(v=>`<details><summary>Revision ${v.version} · ${esc(v.source)} · ${esc(new Date(v.created*1000).toLocaleString())} · ${esc(v.actor?.name||'Unknown')}</summary>${Object.entries(v.body).filter(([k])=>!['gauges','cameras'].includes(k)).map(([k,value])=>`<h3>${esc(k)}</h3><div class="narrative">${esc(typeof value==='string'?value:JSON.stringify(value))}</div>`).join('')}<details><summary>Complete saved content</summary><pre>${esc(JSON.stringify(v.body,null,2))}</pre></details></details>`).join(''):'<p>No retained narrative revisions. Historical unsaved text cannot be reconstructed.</p>';});
$('#alerts').insertAdjacentHTML('beforeend','<div id="data-services-panel" class="panel" hidden><h2>Background updates and data services</h2><button id="load-data-services">Load service status</button><h3>DreamHost cron — every 10 minutes</h3><p>Use the command below with minutes 0,10,20,30,40,50, every hour/day/month. Enable locking. The same configuration is read by web and CLI PHP.</p><pre id="cron-command"></pre><h3>History backfill</h3><form id="backfill-form"><label>USGS gauge <select name="id" id="backfill-gauge"></select></label><div class="row"><label>Start <input name="start" type="datetime-local" required></label><label>End <input name="end" type="datetime-local" required></label></div><button>Queue provider history</button></form><p>Processes bounded six-hour windows per scheduled run. Historical datum metadata is unverified and kept under a separate reference; raw values are never adjusted.</p><div id="backfill-jobs"></div><h3>USGS reference checks</h3><button id="datum-check-button">Check selected USGS gauge metadata</button><div id="datum-versions"></div><h3>CoCoRaHS extended feeds</h3><label class="inline"><input type="checkbox" id="extended-enabled"> Automatically check multi-day / configured significant-weather exports</label><button id="save-extended">Save extended feed preference</button><p id="extended-feed-status"></p><p id="extended-errors"></p><form id="extended-import"><label>Region <select name="region_id" id="extended-region" required></select></label><label>Report format <select name="kind"><option value="multiday">Multi-day</option><option value="significant">Significant weather</option></select></label><label>Official XML export <input id="extended-file" type="file" accept=".xml,text/xml,application/xml" required></label><button>Import extended XML</button></form><h3>Account email queue</h3><div id="account-mail-jobs"></div></div>');
$('#rain-history-form').insertAdjacentHTML('beforeend','<button id="rain-total-button" type="button">Calculate retained rainfall total</button><button id="rain-extended-button" type="button">View extended reports</button>');
$('#rain-history-form').insertAdjacentHTML('afterend','<div id="rain-total-result" role="status"></div><div id="rain-extended-result"></div>');
function rainfallInput(){const p=formData($('#rain-history-form'));p.start=isoDevice(p.start);p.end=isoDevice(p.end);return p;}
$('#rain-total-button').onclick=()=>run(async()=>{const r=await api('rain-total',rainfallInput());$('#rain-total-result').textContent=`${r.station}: ${r.inches} in${r.trace?' plus trace':''}. ${r.label}. Missing interval coverage: ${(r.gap_seconds/3600).toFixed(1)} hours; unknown intervals: ${r.excluded}; overlaps excluded: ${r.overlapping}.`;});
$('#rain-extended-button').onclick=()=>run(async()=>{const r=await api('rain-extended-history',rainfallInput());$('#rain-extended-result').innerHTML=r.rows.length?r.rows.map(row=>`<details><summary>${esc(row.kind)} · ${esc(new Date(row.end*1000).toLocaleString())}</summary><pre>${esc(JSON.stringify(JSON.parse(row.payload),null,2))}</pre></details>`).join(''):'<p>No retained extended reports in this period.</p>';});
async function loadDataServices(){if(!isAdmin())return;const r=await api('data-services',{}),cron=await api('cron-info',{});$('#cron-command').textContent=cron.command;$('#backfill-gauge').innerHTML=data.gauges.filter(g=>g.source==='usgs'&&!g.archived).map(g=>`<option value="${g.id}">${esc(g.name+' · '+g.unit)}</option>`).join('');const f=$('#backfill-form');f.elements.start.value||=(deviceTime(Date.now()/1000-30*86400));f.elements.end.value||=deviceTime();$('#backfill-jobs').innerHTML=r.jobs.map(j=>`<p>#${j.id} · ${esc(j.name)} · ${esc(j.status)} · through ${esc(new Date(j.cursor*1000).toLocaleString())}${j.error?' · '+esc(j.error):''}${j.status==='pending'?` <button data-cancel-history="${j.id}">Cancel</button>`:''}</p>`).join('')||'<p>No history jobs.</p>';$('#datum-versions').innerHTML=r.datum_versions.map(v=>`<details><summary>Gauge #${v.gauge_id} · ${esc(v.reference)} · ${esc(new Date(v.received*1000).toLocaleString())}</summary><pre>${esc(JSON.stringify(JSON.parse(v.metadata),null,2))}</pre></details>`).join('');$('#extended-enabled').checked=r.extended_enabled;$('#extended-region').innerHTML='<option value="">Choose a region</option>'+r.rain_regions.map(g=>`<option value="${g.id}">${esc(g.state+'-'+g.county)}</option>`).join('');$('#extended-feed-status').textContent=r.significant_configured?'A significant-weather URL is configured; returned XML is still validated.':'Automatic significant-weather checks are not configured. Multi-day checks remain available; import significant-weather XML manually when available.';$('#extended-errors').textContent=Object.entries(r.extended_errors).filter(([,v])=>v).map(([k,v])=>k+': '+v).join(' ');$('#account-mail-jobs').innerHTML=r.mail.map(j=>`<p>#${j.id} · user #${j.user_id} · ${esc(j.status)} · attempts ${j.attempts}${j.error?' · '+esc(j.error):''}</p>`).join('')||'<p>No queued account mail.</p>';$$('[data-cancel-history]').forEach(b=>b.onclick=()=>run(async()=>{await api('history-cancel',{id:Number(b.dataset.cancelHistory)});await loadDataServices();}));}
$('#load-data-services').onclick=()=>run(loadDataServices);$('[data-view="alerts"]').addEventListener('click',()=>run(loadDataServices));
$('#backfill-form').onsubmit=e=>{e.preventDefault();run(async()=>{const p=formData(e.currentTarget);p.start=isoDevice(p.start);p.end=isoDevice(p.end);await api('history-queue',p);await loadDataServices();message('Provider history queued for scheduled processing.');});};
$('#datum-check-button').onclick=()=>run(async()=>{await api('datum-check',{id:Number($('#backfill-gauge').value)});await loadDataServices();message('Metadata checked. Reference changes preserve existing readings and snapshots.');});
$('#save-extended').onclick=()=>run(async()=>{await api('extended-rain-settings',{enabled:$('#extended-enabled').checked});message('Extended feed preference saved.');});
$('#extended-import').onsubmit=e=>{e.preventDefault();run(async()=>{const p=formData(e.currentTarget),file=$('#extended-file').files[0];if(!file||file.size>1500000)throw Error('Choose an XML file up to 1.5 MB.');p.xml=await file.text();const r=await api('extended-rain-import',p);message(`Extended reports added: ${r.added}; revised: ${r.revised}.`);});};
$('#rain-rule-form').onsubmit=e=>{e.preventDefault();run(async()=>{await api('rain-rule-save',formData(e.currentTarget));resetRainRuleEditor();await loadAlertSettings();message('Rainfall rule saved.');});};

function resetRainRuleEditor(){
 const f=$('#rain-rule-form');f.reset();f.elements.id.value='0';
 $('#save-rain-rule').textContent='Add rainfall alert rule';
 $('#cancel-rain-rule-edit').hidden=true;
}
$('#cancel-rain-rule-edit').onclick=resetRainRuleEditor;

function rainRuleStatus(rule){
 const c=rule.coverage,t=c.total;
 const observed=c.observed?' Latest daily report: '+new Date(c.observed*1000).toLocaleString()+'.':'';
 const checked=rule.last_checked?' Last evaluated '+new Date(rule.last_checked*1000).toLocaleString()+': '+(rule.triggered?'threshold reached.':'below threshold.'):' No completed evaluation yet.';
 switch(c.status){
  case 'paused':return 'Paused.'+checked;
  case 'no_observations':return 'Waiting for a daily report.';
  case 'stale':return 'Waiting for fresh data (latest report is older than 48 hours).'+observed+checked;
  case 'incomplete':return 'Waiting for complete coverage.'+observed+' Gap: '+(t.gap_seconds/3600).toFixed(1)+' h; unknown or out-of-window intervals: '+t.excluded+'; missing amounts: '+t.missing+'; overlaps: '+t.overlapping+'.'+checked;
  case 'ready':return 'Fresh reports cover the window.'+observed+checked;
  default:return 'Evaluation status unavailable.';
 }
}

async function loadAlertSettings(){
 if(!isAdmin())return;
 const r=await api('alert-settings',{}),f=$('#rain-rule-form'),select=f.elements.station,previous=select.value;
 select.innerHTML='<option value="">Choose a station</option>'+r.stations.map(st=>`<option value="${esc(st.id)}">${esc(st.id+' · '+st.name)}</option>`).join('');
 if(r.stations.some(st=>st.id===previous))select.value=previous;
 $('#save-rain-rule').disabled=!r.stations.length;
 $('#rain-rule-status').textContent=r.stations.length?'':'Add a region and import observations on CoCoRaHS rainfall first.';
 $('#rain-rules').innerHTML=r.rain_rules.map(rule=>`<p>${esc(rule.station)} · ${rule.threshold} in / ${rule.hours} h · ${esc(rainRuleStatus(rule))} <button data-edit-rain-rule="${rule.id}">Edit</button> <button data-toggle-rain-rule="${rule.id}" data-enabled="${rule.enabled?'0':'1'}">${rule.enabled?'Pause':'Enable'}</button></p>`).join('')||'<p>No rainfall alert rules configured.</p>';$$('[data-edit-rain-rule]').forEach(b=>b.onclick=()=>{const rule=r.rain_rules.find(rule=>String(rule.id)===b.dataset.editRainRule);if(!rule)return;for(const field of ['id','station','hours','threshold'])f.elements[field].value=rule[field];$('#save-rain-rule').textContent='Save rainfall rule';$('#cancel-rain-rule-edit').hidden=false;select.focus();});$$('[data-toggle-rain-rule]').forEach(b=>b.onclick=()=>run(async()=>{await api('rain-rule-toggle',{id:Number(b.dataset.toggleRainRule),enabled:b.dataset.enabled==='1'});await loadAlertSettings();}));
}
$('[data-view="alerts"]').addEventListener('click',()=>run(loadAlertSettings));
$('#open-gauge-thresholds').onclick=()=>{
 if(!isAdmin())return;
 $('[data-view="manage"]').click();
 $('#settings-gauge').focus();
};

$('#alert-settings').insertAdjacentHTML('beforeend',`<details id="alert-email-panel"><summary>Email alerts</summary><p>Optional email for new gauge status changes, rainfall thresholds and reference changes. Status changes include recovery to normal. Messages go to the saved recipients for this agency. Existing alerts are not replayed. Delivery does not acknowledge alerts.</p><form id="alert-email-form"><label class="inline"><input name="enabled" type="checkbox"> Enable email alerts</label><label>Recipients (up to 20, separated by commas or new lines)<textarea name="recipients" rows="3" maxlength="6000"></textarea></label><button>Save email alert settings</button><p id="alert-email-status" role="status"></p></form><p>Delivered by the scheduled worker; up to five attempts, with backoff. Unsent messages expire after 24 hours. SMTP acceptance can occasionally result in duplicate delivery after a process interruption.</p><button id="reload-alert-email" type="button">Refresh delivery status</button><div id="alert-email-history"></div></details>`);
async function loadAlertEmail(){
 if(!isAdmin())return;const r=await api('alert-email-settings',{}),f=$('#alert-email-form');f.elements.enabled.checked=r.enabled;f.elements.recipients.value=r.recipients.join('\n');
 $('#alert-email-status').textContent=r.smtp_configured?'SMTP is configured. Actual delivery still depends on the mail server.':'Configure SMTP and the HTTPS site URL in private server settings before enabling delivery.';
 $('#alert-email-history').innerHTML='<p>'+r.counts.map(c=>esc(c.status)+': '+c.count).join(' · ')+'</p>'+(r.recent.length?r.recent.map(j=>`<p>#${j.id} · ${esc(j.recipient)} · ${esc(j.status)} · attempts ${j.attempts} · ${esc(new Date(j.created*1000).toLocaleString())}${j.sent?' · sent '+esc(new Date(j.sent*1000).toLocaleString()):''}${j.error?' · '+esc(j.error):''}</p>`).join(''):'<p>No alert email history.</p>');
}
$('#alert-email-panel').addEventListener('toggle',()=>{if($('#alert-email-panel').open)run(loadAlertEmail);});
$('#reload-alert-email').onclick=()=>run(loadAlertEmail);
$('#alert-email-form').onsubmit=e=>{e.preventDefault();const f=e.currentTarget;run(async()=>{await api('alert-email-save',{enabled:f.elements.enabled.checked,recipients:f.elements.recipients.value});await loadAlertEmail();$('#alert-email-status').textContent='Email alert settings saved.';});};
