'use strict';
// Camera requests go directly from the viewer's browser to the configured feed.
const cameraTimers=new Map();let cameraEdit=null;
function stopCameras(){for(const stop of cameraTimers.values())stop();cameraTimers.clear();$('#tiles').replaceChildren();}
function cameraFormToggle(){const camera=$('#tile-type').value==='camera';$('#camera-fields').hidden=!camera;const rain=$('#tile-type').value.startsWith('rain-');$('#tile-gauge-label').hidden=camera||rain;$('#tile-rain-label').hidden=!rain;if(!camera)cancelCameraEdit();}
function cancelCameraEdit(){cameraEdit=null;$('#add-tile').textContent='Add tile';$('#cancel-camera-edit').hidden=true;}
function cameraFromForm(){
 const name=$('#camera-name').value.trim(),url=$('#camera-url').value.trim(),refresh=Number($('#camera-refresh').value),mode=$('#camera-mode').value;
 if(!name||name.length>100)throw Error('Enter a camera name (up to 100 characters).');
 let parsed;try{parsed=new URL(url)}catch{throw Error('Enter an absolute HTTP or HTTPS camera URL.')}
 if(!/^https?:$/.test(parsed.protocol)||parsed.username||parsed.password)throw Error('Use an HTTP/HTTPS camera URL without embedded username/password.');
 if(mode==='embed'&&parsed.origin===location.origin)throw Error('Use a camera page on a different origin from River Watch.');
 if(location.protocol==='https:'&&parsed.protocol!=='https:')throw Error('This HTTPS installation requires an HTTPS camera address.');
 if(!Number.isInteger(refresh)||refresh<5||refresh>3600)throw Error('Image refresh must be 5–3600 seconds.');
 const previous=cameraEdit===null?null:tiles[cameraEdit];return {type:'camera',camera_id:previous?.camera_id||crypto.randomUUID().replaceAll('-',''),name,url:parsed.href,mode,refresh,cache_bust:$('#camera-cache-bust').checked,width:previous?.width||2,height:previous?.height||2};
}
function editCamera(index){const t=tiles[index];if(!t||t.type!=='camera')return;cameraEdit=index;$('#tile-type').value='camera';cameraFormToggle();$('#camera-name').value=t.name;$('#camera-url').value=t.url;$('#camera-mode').value=t.mode;$('#camera-refresh').value=t.refresh;$('#camera-cache-bust').checked=t.cache_bust;$('#add-tile').textContent='Apply camera changes';$('#cancel-camera-edit').hidden=false;$('#tile-tools').scrollIntoView({block:'nearest'});}
function cameraControls(t){return `<div class="tile-controls"><button data-move="-1" aria-label="Move earlier">←</button><button data-move="1" aria-label="Move later">→</button><label>Width<select data-size="width">${[1,2,3,4].map(v=>`<option ${v===t.width?'selected':''}>${v}</option>`).join('')}</select></label><label>Height<select data-size="height">${[1,2,3].map(v=>`<option ${v===t.height?'selected':''}>${v}</option>`).join('')}</select></label><button data-camera-edit>Edit camera</button><button data-remove>Remove</button></div>`;}
function cameraSignature(t){return JSON.stringify([t.camera_id,t.name,t.url,t.mode,t.refresh,t.cache_bust]);}
function renderCamera(t,i,edit){return `<article class="tile camera-tile" style="grid-column:span ${t.width};grid-row:span ${t.height}" data-index="${i}"><header draggable="${edit}"><div><h2>${esc(t.name)}</h2><div class="subtitle">Camera · ${esc({snapshot:'Snapshot image',mjpeg:'MJPEG stream',video:'Video',embed:'Embedded page'}[t.mode])}</div></div><a class="camera-link" href="${esc(t.url)}" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer">Open camera ↗</a></header><div class="camera-media" data-camera-key="${esc(cameraSignature(t))}" data-camera-id="${t.camera_id}"></div>${edit?cameraControls(t):''}</article>`;}
function captureCameras(){return new Map($$('.camera-media').map(el=>[el.dataset.cameraKey,el]));}
function updateTileMarkup(markup){
 const container=$('#tiles'),next=document.createElement('div');next.innerHTML=markup;const current=[...container.children],future=[...next.children];
 // Do not detach a running iframe or video on ordinary gauge auto-refresh.
 if(current.length===future.length){future.forEach((tile,i)=>{const old=current[i],a=old.querySelector('.camera-media'),b=tile.querySelector('.camera-media');
 if(a&&b&&a.dataset.cameraKey===b.dataset.cameraKey&&!!old.querySelector('.tile-controls')===!!tile.querySelector('.tile-controls')){old.setAttribute('style',tile.getAttribute('style'));return;}
 old.replaceWith(tile);});}else container.replaceChildren(...future);
}
function attachCameras(previous){
 const active=new Set();$$('.camera-media').forEach(placeholder=>{
 const t=tiles[Number(placeholder.closest('.tile').dataset.index)],key=placeholder.dataset.cameraKey;active.add(key);
 if(previous.has(key)){placeholder.replaceWith(previous.get(key));return;}
 const box=placeholder,status=document.createElement('div');status.className='camera-status';status.setAttribute('role','status');box.append(status);
 let parsed;try{parsed=new URL(t.url)}catch{status.textContent='Invalid camera address.';return;}
 if(location.protocol==='https:'&&parsed.protocol!=='https:'){status.textContent='Camera blocked: use an HTTPS address on this HTTPS installation.';return;}
 if(t.mode==='embed'&&parsed.origin===location.origin){status.textContent='Camera page must use a different origin from River Watch.';return;}
 if(t.mode==='embed'){
 const frame=document.createElement('iframe');frame.title=t.name;frame.referrerPolicy='no-referrer';frame.setAttribute('sandbox','allow-scripts allow-forms allow-presentation');frame.allow='fullscreen';status.textContent='Embedded page requested. If it is blank or blocked, use Open camera.';frame.src=t.url;box.prepend(frame);return;
 }
 if(t.mode==='video'){
 const video=document.createElement('video');video.controls=true;video.muted=true;video.playsInline=true;video.preload='metadata';video.src=t.url;video.onloadedmetadata=()=>{status.textContent='Video ready. Use playback controls.'};video.onerror=()=>{status.textContent='Video unavailable or unsupported. Use a browser-playable feed or Open camera.'};status.textContent='Loading video…';box.prepend(video);return;
 }
 const img=document.createElement('img');img.alt=t.name;img.referrerPolicy='no-referrer';box.prepend(img);
 if(t.mode==='mjpeg'){status.textContent='MJPEG stream requested; verify the displayed image.';img.onerror=()=>{status.textContent='Stream unavailable. Check the address or use Open camera.';img.hidden=true};img.src=t.url;return;}
 let pending=false,timeout;
 const load=()=>{if(document.hidden||pending)return;pending=true;status.textContent='Requesting camera image…';img.hidden=false;const url=new URL(t.url);if(t.cache_bust)url.searchParams.set('_river_refresh',String(Date.now()));
 timeout=setTimeout(()=>{pending=false;status.textContent='No image response within 12 seconds. Retrying; any displayed image may be older.'},12000);img.src=url.href;};
 img.onload=()=>{clearTimeout(timeout);pending=false;img.hidden=false;status.textContent='Image loaded '+new Date().toLocaleTimeString()+' • camera capture time unverified.'};
 img.onerror=()=>{clearTimeout(timeout);pending=false;img.hidden=true;status.textContent='Image unavailable. Retrying; check the URL and camera access.'};
 load();const interval=setInterval(load,t.refresh*1000);cameraTimers.set(key,()=>{clearInterval(interval);clearTimeout(timeout);img.onload=null;img.onerror=null;img.removeAttribute('src');});
 });
 for(const [key,stop] of cameraTimers)if(!active.has(key)){stop();cameraTimers.delete(key);}
}
