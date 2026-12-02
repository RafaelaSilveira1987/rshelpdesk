'use strict';
const reveal=document.querySelector('.reveal');if(reveal){reveal.addEventListener('click',()=>{const field=document.getElementById('password');const show=field.type==='password';field.type=show?'text':'password';reveal.textContent=show?'Ocultar':'Mostrar';reveal.setAttribute('aria-pressed',String(show));});}
const menu=document.querySelector('.menu-toggle');if(menu){const mobile=()=>window.matchMedia('(max-width:800px)').matches;const sync=()=>menu.setAttribute('aria-expanded',String(mobile()?document.body.classList.contains('mobile-open'):!document.body.classList.contains('collapsed')));menu.addEventListener('click',()=>{document.body.classList.toggle(mobile()?'mobile-open':'collapsed');sync();});window.addEventListener('resize',sync);document.querySelectorAll('.sidebar nav a').forEach(a=>a.addEventListener('click',()=>{document.body.classList.remove('mobile-open');sync();}));sync();}
// Workspace controls — no external dependencies.
document.querySelectorAll('[data-dialog]').forEach(button=>button.addEventListener('click',()=>{const dialog=document.getElementById(button.dataset.dialog);if(dialog&&!dialog.open)dialog.showModal();}));
document.querySelectorAll('[data-close]').forEach(button=>button.addEventListener('click',()=>button.closest('dialog').close()));
const normalize=s=>s.toLocaleLowerCase('pt-BR').normalize('NFD').replace(/[\u0300-\u036f]/g,'');
for(const type of ['company','user']){const search=document.querySelector(`[data-search="${type}"]`),filter=document.querySelector(`[data-filter="${type}"]`);if(!search||!filter)continue;const items=[...document.querySelectorAll(`[data-item="${type}"]`)];const update=()=>{let count=0;for(const item of items){const visible=normalize(item.dataset.key).includes(normalize(search.value.trim()))&&(filter.value==='all'||item.dataset.status===filter.value);item.hidden=!visible;if(visible)count++;}const label=document.querySelector(`[data-count="${type}"]`);if(label)label.textContent=`${count} ${type==='company'?'empresa(s)':'usuário(s)'}`;const empty=document.querySelector(`[data-empty="${type}"]`);if(empty)empty.hidden=count>0;};search.addEventListener('input',update);filter.addEventListener('change',update);}
for(const button of document.querySelectorAll('[data-copy]'))button.addEventListener('click',async()=>{try{if(navigator.clipboard&&window.isSecureContext){await navigator.clipboard.writeText(button.dataset.copy);}else{const field=document.createElement('textarea');field.value=button.dataset.copy;field.style.position='fixed';field.style.opacity='0';document.body.append(field);field.select();const ok=document.execCommand('copy');field.remove();if(!ok)throw Error('copy');}const old=button.innerHTML;button.textContent='Copiado!';setTimeout(()=>{button.innerHTML=old;},1400);}catch{window.prompt('Copie o endereço do portal:',button.dataset.copy);}});
// Live updates: authenticated, scoped polling; never replace the draft or uploaded file.
let uploadInProgress=false;
let feedController=null;
let inboxController=null;
const live=document.querySelector('[data-feed-url]');
if(live){
 const thread=document.querySelector('[data-thread]'),notice=document.querySelector('[data-feed-alert]');
 let cursor=thread?Math.max(0,...Array.from(thread.querySelectorAll('[data-message-id]'),m=>Number(m.dataset.messageId))):0;
 let busy=false,stopped=false,initialQueue=null;
 const flag=(text,locked=false)=>{if(notice){notice.hidden=false;notice.textContent=text+' ';const a=document.createElement('a');a.href=location.href;a.textContent='Atualizar tela';notice.append(a);}if(locked){stopped=true;document.querySelectorAll('[data-reply] button,.ticket-meta form button').forEach(b=>b.disabled=true);}};
 const scrollEnd=()=>{if(thread)thread.scrollTop=thread.scrollHeight;};scrollEnd();
 async function poll(){if(busy||stopped||document.hidden||uploadInProgress)return;busy=true;feedController=new AbortController();try{
  const result=await fetch(live.dataset.feedUrl,{method:'POST',signal:feedController.signal,credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded','X-CSRF-Token':live.dataset.feedToken},body:new URLSearchParams({after:String(cursor),visible:thread?'1':'0'})});
  if(result.status===403||result.status===404){flag('Sessão ou acesso alterado. Recarregue a página.',true);live.title='Acesso alterado. Recarregue a página.';return;}
  if(!result.ok)throw Error('feed');const data=await result.json();const unread=new Map(data.unread.map(x=>[String(x.id),Number(x.unread)]));
  live.querySelector('[data-unread-total]').textContent=String([...unread.values()].reduce((a,b)=>a+b,0));document.querySelectorAll('[data-unread-id]').forEach(el=>el.textContent=unread.get(el.dataset.unreadId)||'');
  const q=Number(data.counts.open);live.querySelector('[data-queue-count]').textContent=` · ${q} na fila`;
  if(initialQueue!==null&&q!==initialQueue&&!thread){live.title='A fila foi atualizada. Abra a lista para consultar.';live.classList.add('queue-changed');}initialQueue=q;
  if(thread&&data.ticket){const original=JSON.parse(thread.dataset.fingerprint);if(Object.keys(original).some(k=>String(original[k])!==String(data.ticket[k]))){flag('O chamado sofreu alterações. Atualize para ver a situação e os controles atuais. Seu rascunho não será apagado automaticamente.',true);}
   const atBottom=thread.scrollHeight-thread.scrollTop-thread.clientHeight<70;
   for(const m of data.messages){if(Number(m.id)<=cursor)continue;const a=document.createElement('article');a.className='message'+(String(m.author_id)===thread.dataset.user?' own':'')+(m.visibility==='internal'?' internal':'');a.dataset.messageId=String(m.id);const name=document.createElement('strong');name.textContent=m.name+(m.visibility==='internal'?' · Nota interna':'');const date=document.createElement('small');date.textContent=m.created_at;const body=document.createElement('p');body.textContent=m.body;a.append(name,date,body);if(m.attachment_id){const link=document.createElement('a');link.className='attachment';link.href=live.dataset.ticketUrl+'&ticket='+new URL(location.href).searchParams.get('ticket')+'&attachment='+encodeURIComponent(m.attachment_id);link.textContent='↓ '+m.filename;a.append(link);}thread.append(a);cursor=Number(m.id);}
   if(atBottom)scrollEnd();
  }
  live.classList.remove('feed-offline');
 }catch(err){if(err.name!=='AbortError'){live.classList.add('feed-offline');live.title='Atualização temporariamente indisponível. Tente recarregar.';}}finally{busy=false;feedController=null;}}
 poll();setInterval(poll,5000);document.addEventListener('visibilitychange',()=>{if(!document.hidden)poll();});
}
const toast=document.querySelector('.notice');if(toast){toast.classList.add('toast');setTimeout(()=>toast.remove(),4500);}
const environmentSwitch=document.getElementById('environment-switch');if(environmentSwitch){environmentSwitch.addEventListener('change',()=>{window.location.assign(environmentSwitch.value);});}
const activeNav=document.querySelector('.sidebar nav [aria-current="page"]');if(activeNav){const nav=activeNav.closest('nav');if(nav&&activeNav.offsetTop+activeNav.offsetHeight>nav.offsetTop+nav.clientHeight)nav.scrollTop=activeNav.offsetTop-nav.offsetTop-10;}

// Read the selected file into memory before creating the multipart request. This
// separates a local file-read stall from HTTP processing and avoids lazy file handles.
function hdDeadline(promise,ms){let timer;return Promise.race([promise,new Promise((_,reject)=>{timer=setTimeout(()=>reject(new Error('deadline')),ms);})]).finally(()=>clearTimeout(timer));}
async function hdJson(target,body,ms,upload=false){const controller=new AbortController();const timer=setTimeout(()=>controller.abort(),ms);try{const headers={'Accept':'application/json'};if(upload)headers['X-Helpdesk-Upload']='1';const res=await fetch(target,{method:'POST',credentials:'same-origin',headers,body,signal:controller.signal,redirect:'error',cache:'no-store'});let result;try{result=await res.json();}catch{throw new Error('invalid response');}return {status:res.status,result};}finally{clearTimeout(timer);}}
for(const form of document.querySelectorAll('[data-upload-form]')){
 const file=form.querySelector('input[type=file]'),feedback=form.querySelector('[data-upload-feedback]'),key=form.querySelector('[name=_submission]');
 const max=Number(form.dataset.uploadMax),storageKey='hd.pending.'+form.dataset.submissionScope;
 const readSaved=()=>{try{return sessionStorage.getItem(storageKey);}catch{return null;}};
 const save=()=>{try{sessionStorage.setItem(storageKey,key.value);}catch{}};
 const clear=()=>{try{sessionStorage.removeItem(storageKey);}catch{}};
 const destinationUrl=()=>new URL(form.getAttribute('action')||location.href,document.baseURI);
 const statusUrl=()=>{const url=destinationUrl();url.searchParams.set('submission_status','1');return url.href;};
 const checkButton=document.createElement('button');checkButton.type='button';checkButton.className='btn secondary';checkButton.textContent='Consultar confirmação';checkButton.hidden=true;feedback.after(checkButton);
 const show=(text,error=false)=>{feedback.hidden=false;feedback.textContent=text;feedback.classList.toggle('upload-error',error);};
 let pending=false;
 const setPending=value=>{pending=value;checkButton.hidden=!value;if(value)save();else clear();};
 const validate=()=>{const f=file.files[0];if(!f)return true;if(max<=0){show('O servidor está com o envio de arquivos indisponível.',true);return false;}if(f.size===0||f.size>max){show('Arquivo vazio ou acima do limite de '+(max/1048576).toLocaleString('pt-BR',{maximumFractionDigits:2})+' MB. Escolha outro arquivo.',true);return false;}return true;};
 const redirect=raw=>{if(typeof raw!=='string')return false;try{const dest=new URL(raw,location.href);if(dest.origin!==location.origin)return false;setPending(false);show('Registro confirmado. Abrindo chamado…');location.assign(dest.href);return true;}catch{return false;}};
 const check=async()=>{const body=new URLSearchParams({_submission:key.value,_token:form.querySelector('[name=_token]').value});try{const {status,result}=await hdJson(statusUrl(),body,8000);if(status===200&&result.confirmed===true&&redirect(result.redirect))return true;if(status===200&&result.confirmed===false){show('Ainda não há confirmação. Você pode reenviar esta mesma solicitação com segurança: o identificador de envio será mantido.',true);return false;}show(result.error||'Confirmação indisponível. Tente consultar novamente.',true);}catch{show('Não foi possível consultar a confirmação. O identificador foi mantido; tente consultar ou reenviar a mesma solicitação.',true);}return false;};
 const saved=readSaved();if(saved&&/^[0-9a-f]{32}$/.test(saved)){key.value=saved;setPending(true);show('Existe um envio anterior aguardando confirmação. Consulte antes de iniciar outra solicitação. Se necessário, reenvie os mesmos dados e anexo.',true);}
 checkButton.addEventListener('click',async()=>{if(uploadInProgress)return;uploadInProgress=true;if(feedController)feedController.abort();if(inboxController)inboxController.abort();checkButton.disabled=true;show('Consultando confirmação…');try{await check();}finally{checkButton.disabled=false;uploadInProgress=false;}});
 file.addEventListener('change',()=>{if(!pending)feedback.hidden=true;if(validate()&&file.files[0]&&!pending)show('Anexo selecionado. Clique no botão de envio para concluir.');});
 form.addEventListener('submit',async event=>{
  event.preventDefault();if(uploadInProgress||!validate())return;
  const submitter=event.submitter||form.querySelector('button[name=action][value="ticket.reply"],button[name=action][value="ticket.create"]');
  if(!submitter||submitter.disabled||submitter.name!=='action')return;
  const data=new FormData(form);data.set('action',submitter.value);const selected=file.files[0];
  const dialog=form.closest('dialog');const preventClose=e=>e.preventDefault();
  const controls=[...new Set([...form.querySelectorAll('button,input,select,textarea'),...(dialog?dialog.querySelectorAll('[data-close]'):[])])];const disabled=controls.map(b=>b.disabled);
  uploadInProgress=true;if(feedController)feedController.abort();if(inboxController)inboxController.abort();controls.forEach(b=>b.disabled=true);if(dialog)dialog.addEventListener('cancel',preventClose);form.setAttribute('aria-busy','true');
  let sent=false,confirmed=false;const wasPending=pending;
  try{
   const target=destinationUrl();if(target.origin!==location.origin||!['http:','https:'].includes(target.protocol))throw new Error('destination');
   if(selected){show('Lendo imagem ou documento selecionado…');const bytes=await hdDeadline(selected.arrayBuffer(),12000);if(bytes.byteLength!==selected.size)throw new Error('file read');data.set('attachment',new Blob([bytes],{type:selected.type||'application/octet-stream'}),selected.name);}
   else data.delete('attachment');
   show('Enviando solicitação ao servidor…');setPending(true);sent=true;
   const {status,result}=await hdJson(target.href,selected?data:new URLSearchParams(data),35000,true);
   if(status===200&&redirect(result.redirect)){confirmed=true;return;}
   if([400,403,413,422].includes(status)&&result.error){show(result.error,true);if(!wasPending){setPending(false);}return;}
   confirmed=await check();
  }catch(err){if(sent){show('Consultando se o servidor registrou a solicitação…');confirmed=await check();}else show(err.message==='destination'?'Não foi possível iniciar o envio. Confira o endereço.':'Não foi possível ler o arquivo selecionado. Escolha uma cópia local e tente novamente.',true);}
  finally{if(!confirmed){uploadInProgress=false;controls.forEach((b,i)=>b.disabled=disabled[i]);checkButton.hidden=!pending;checkButton.disabled=false;if(dialog)dialog.removeEventListener('cancel',preventClose);form.removeAttribute('aria-busy');}}
 });
}
// Inbox polling is read-only; never interfere with ticket upload and receipt flow.
const inboxBell=document.querySelector('[data-inbox-url]');
if(inboxBell){
 const soundButton=document.querySelector('[data-sound-toggle]'),soundStatus=document.querySelector('[data-sound-status]');
 const prefKey='hd.inbox.sound.'+inboxBell.dataset.inboxUser;let enabled=false,audio=null,latest=null,polling=false;
 try{enabled=localStorage.getItem(prefKey)==='1';}catch{}
 function soundLabel(){if(soundButton)soundButton.textContent=enabled?'Desativar som neste navegador':'Ativar som neste navegador';if(soundStatus)soundStatus.textContent=enabled?'Som ativado. O navegador pode exigir interação após recarregar.':'Som opcional para novas notificações durante a navegação.';}
 async function unlock(){if(!enabled)return;try{const Audio=window.AudioContext||window.webkitAudioContext;if(!Audio)return;if(!audio)audio=new Audio();if(audio.state==='suspended')await audio.resume();}catch{}}
 function ping(){try{if(!enabled||!audio||audio.state!=='running')return;const o=audio.createOscillator(),g=audio.createGain();o.type='sine';o.frequency.value=660;g.gain.setValueAtTime(.06,audio.currentTime);g.gain.exponentialRampToValueAtTime(.001,audio.currentTime+.23);o.connect(g);g.connect(audio.destination);o.start();o.stop(audio.currentTime+.24);}catch{}}
 if(soundButton)soundButton.addEventListener('click',async()=>{enabled=!enabled;try{localStorage.setItem(prefKey,enabled?'1':'0');}catch{}soundLabel();if(enabled){await unlock();ping();}});document.addEventListener('pointerdown',unlock,{passive:true});document.addEventListener('keydown',unlock);soundLabel();
 async function pollInbox(){if(polling||uploadInProgress||document.hidden)return;polling=true;const controller=new AbortController();inboxController=controller;const timer=setTimeout(()=>controller.abort(),8000);try{const r=await fetch(inboxBell.dataset.inboxUrl,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded','X-CSRF-Token':inboxBell.dataset.inboxToken},body:new URLSearchParams({inbox:'1'}),signal:controller.signal,cache:'no-store'});if(!r.ok)throw Error('inbox');const d=await r.json();if(!Number.isFinite(d.unread)||!Number.isFinite(d.latest))throw Error('inbox');inboxBell.querySelector('[data-inbox-count]').textContent=String(d.unread);inboxBell.removeAttribute('data-offline');inboxBell.title=d.unread+' notificações não lidas';if(latest!==null&&d.latest>latest)ping();latest=Math.max(latest??0,d.latest);}catch{inboxBell.dataset.offline='1';inboxBell.title='Notificações temporariamente indisponíveis';}finally{clearTimeout(timer);polling=false;inboxController=null;}}
 pollInbox();setInterval(pollInbox,10000);document.addEventListener('visibilitychange',()=>{if(!document.hidden)pollInbox();});
}
// Branding replaces one row per tenant, not a new ticket. Use the same buffered
// file transport as the validated ticket upload, without ticket receipt keys.
for(const form of document.querySelectorAll('[data-brand-upload]')){
 const file=form.querySelector('[name=logo]'),feedback=form.querySelector('[data-brand-feedback]');
 const max=Number(form.dataset.uploadMax);
 const show=(message,error=false)=>{feedback.hidden=false;feedback.textContent=message;feedback.classList.toggle('upload-error',error);};
 const validate=()=>{const f=file.files[0];if(!f)return true;if(!max||!f.size||f.size>max){show('Logotipo vazio ou acima do limite de '+Math.floor(max/1024)+' KB. Escolha outra imagem.',true);return false;}return true;};
 file.addEventListener('change',()=>{feedback.hidden=true;if(validate()&&file.files[0])show('Logotipo selecionado. Clique em Salvar personalização.');});
 form.addEventListener('submit',async event=>{
  event.preventDefault();if(uploadInProgress||!validate())return;
  const data=new FormData(form),selected=file.files[0];data.set('action','branding.save');
  const controls=[...form.querySelectorAll('button,input,select,textarea')],disabled=controls.map(el=>el.disabled);
  uploadInProgress=true;if(feedController)feedController.abort();if(inboxController)inboxController.abort();controls.forEach(el=>el.disabled=true);form.setAttribute('aria-busy','true');
  let sent=false;
  try{
   const target=new URL(form.getAttribute('action')||location.href,document.baseURI);
   if(target.origin!==location.origin||!['http:','https:'].includes(target.protocol))throw new Error('destination');
   if(selected){show('Lendo logotipo selecionado…');const bytes=await hdDeadline(selected.arrayBuffer(),12000);if(bytes.byteLength!==selected.size)throw new Error('file read');data.set('logo',new Blob([bytes],{type:selected.type||'application/octet-stream'}),selected.name);}
   else data.delete('logo');
   show('Salvando personalização…');sent=true;
   const {status,result}=await hdJson(target.href,selected?data:new URLSearchParams(data),35000,true);
   if(status===200&&result.saved===true){show('Personalização salva. Atualizando página…');location.assign(target.href);return;}
   show(typeof result.error==='string'?result.error:'Não foi possível confirmar a personalização. Confira o portal antes de repetir.',true);
  }catch(err){show(sent?'Não foi possível confirmar a personalização. Confira o portal antes de repetir.':err.message==='destination'?'Endereço de envio inválido.':'Não foi possível ler o logotipo. Escolha uma cópia local da imagem.',true);}
  finally{uploadInProgress=false;controls.forEach((el,i)=>el.disabled=disabled[i]);form.removeAttribute('aria-busy');}
 });
}

// A verified visitor can go straight to the existing ticket form.
if(new URLSearchParams(location.search).get("new")==="1"){const dialog=document.getElementById("new-ticket");if(dialog&&!dialog.open)dialog.showModal();}
