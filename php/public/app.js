'use strict';
let csrf=sessionStorage.getItem('crm_csrf')||'';
let currentUser=null;
async function api(path,options={}) {
 const method=(options.method||'GET').toUpperCase();
 const headers={'Content-Type':'application/json',...(options.headers||{})};
 if(method!=='GET') headers['X-CSRF-Token']=csrf;
 const response=await fetch(path,{...options,method,headers,credentials:'same-origin'});
 const data=await response.json();
 if(!response.ok) throw new Error(data.error||'request_failed');
 return data;
}
function formData(form){const raw=Object.fromEntries(new FormData(form).entries());for(const k of Object.keys(raw))if(raw[k]==='')delete raw[k];return raw;}
function showList(id,rows,render){
 const el=document.getElementById(id);el.replaceChildren();
 if(!rows||!rows.length){el.textContent='Sem registos.';return;}
 rows.forEach(item=>{const p=document.createElement('p');p.textContent=render(item);el.append(p);});
}
function actionButton(label,handler){
 const button=document.createElement('button');button.type='button';button.textContent=label;
 button.addEventListener('click',handler);return button;
}
function showUsers(rows){
 const el=document.getElementById('users');el.replaceChildren();
 if(!rows.length){el.textContent='Sem utilizadores.';return;}
 rows.forEach(u=>{
  const row=document.createElement('p');row.textContent=u.name+' · '+u.email+' · '+u.role+' · '+(u.active?'Activo':'Inactivo')+(u.must_change_password?' · alteração de palavra-passe pendente':' ');
  if(u.id!==currentUser.id && !(u.role==='admin'&&u.active && rows.filter(x=>x.role==='admin'&&x.active).length===1)){
   row.append(document.createTextNode(' '),actionButton(u.active?'Desactivar':'Activar',async()=>{
    try{await api('api/users/'+u.id+'/status',{method:'PATCH',body:JSON.stringify({active:!u.active})});await load();}
    catch(e){alert(e.message);}
   }));
  }
  el.append(row);
 });
}
function showOffers(rows){
 const el=document.getElementById('offers');el.replaceChildren();
 if(!rows.length){el.textContent='Sem ofertas.';return;}
 rows.forEach(o=>{
  const row=document.createElement('p');
  row.textContent=o.reference_code+' · '+(o.client_name||'Cliente')+' · '+o.quantity+' '+o.unit+' · '+o.currency+' '+o.unit_price+' · '+o.approval_status+' ';
  if(o.approval_status==='draft' && (Number(o.created_by)===Number(currentUser.id)||['admin','manager'].includes(currentUser.role))){
   row.append(actionButton('Submeter para aprovação',async()=>{try{await api('api/offers/'+o.id+'/submit-approval',{method:'POST',body:'{}'});await load();}catch(e){alert(e.message);}}));
  } else if(o.approval_status==='pending_manager'&&currentUser.role==='manager'){
   row.append(actionButton('Aprovar etapa 1',async()=>{try{await api('api/offers/'+o.id+'/approval',{method:'POST',body:JSON.stringify({decision:'approve'})});await load();}catch(e){alert(e.message);}}));
   row.append(actionButton('Rejeitar',async()=>{try{await api('api/offers/'+o.id+'/approval',{method:'POST',body:JSON.stringify({decision:'reject'})});await load();}catch(e){alert(e.message);}}));
  } else if(o.approval_status==='pending_admin'&&currentUser.role==='admin'){
   row.append(actionButton('Aprovar etapa 2',async()=>{try{await api('api/offers/'+o.id+'/approval',{method:'POST',body:JSON.stringify({decision:'approve'})});await load();}catch(e){alert(e.message);}}));
   row.append(actionButton('Rejeitar',async()=>{try{await api('api/offers/'+o.id+'/approval',{method:'POST',body:JSON.stringify({decision:'reject'})});await load();}catch(e){alert(e.message);}}));
  }
  el.append(row);
 });
}
function showNotifications(rows){
 const el=document.getElementById('notifications');el.replaceChildren();
 if(!rows.length){el.textContent='Sem notificações.';return;}
 rows.forEach(n=>{
  const row=document.createElement('p');row.textContent=(n.read_at?'[Lida] ':'[Nova] ')+n.title+' — '+n.message+' ';
  if(!n.read_at)row.append(actionButton('Marcar como lida',async()=>{try{await api('api/notifications/'+n.id+'/read',{method:'POST',body:'{}'});await load();}catch(e){alert(e.message);}}));
  el.append(row);
 });
}
async function load(){
 try{
  const me=await api('api/auth/me');currentUser=me.user;csrf=me.csrf_token;sessionStorage.setItem('crm_csrf',csrf);
  document.querySelector('#identity').textContent=currentUser.name+' · '+currentUser.role;
  if(currentUser.must_change_password){document.querySelector('#password-gate').hidden=false;document.querySelector('#workspace').hidden=true;return;}
  document.querySelector('#password-gate').hidden=true;document.querySelector('#workspace').hidden=false;
  const requests=[
   ['projects','api/projects',x=>x.code+' — '+x.name+' · '+x.approval_status],
   ['clients','api/clients',x=>x.legal_name+' · '+(x.country||'')],
   ['products','api/products',x=>x.code+' — '+x.name+' ('+x.unit+')'],
   ['opportunities','api/opportunities',x=>x.reference_code+' · '+x.type+' · '+(x.product_name||'Produto por definir')+' · '+x.stage],
   ['offers','api/offers',null],
   ['notifications','api/notifications',null]
  ];
  await Promise.all(requests.map(async ([id,path,render])=>{try{const r=await api(path);if(id==='offers')showOffers(r.data);else if(id==='notifications')showNotifications(r.data);else showList(id,r.data,render);}catch(e){document.getElementById(id).textContent=e.message;}}));
  if(currentUser.role==='admin'){try{const r=await api('api/users');showUsers(r.data);}catch(e){document.getElementById('users').textContent=e.message;}}
  else {document.getElementById('users').textContent='A gestão de utilizadores está reservada ao Administrador.';document.getElementById('new-user').hidden=true;}
  if(!['admin','manager'].includes(currentUser.role)){['new-project','new-client','new-product','new-user'].forEach(id=>{const el=document.getElementById(id);if(el)el.hidden=true;});}
 }catch(e){if(e.message==='password_change_required'){document.querySelector('#password-gate').hidden=false;document.querySelector('#workspace').hidden=true;return;}location.href='login.html';}
}
async function bindForm(id,path,messageId,successText,after){
 document.getElementById(id).addEventListener('submit',async e=>{
  e.preventDefault();const message=document.getElementById(messageId);
  try{const payload=formData(e.currentTarget);await api(path,{method:'POST',body:JSON.stringify(payload)});message.textContent=successText;e.currentTarget.reset();if(after)await after();else await load();}
  catch(err){message.textContent=err.message;}
 });
}
bindForm('new-project','api/projects','project-message','Projecto criado.').catch(()=>{});
bindForm('new-user','api/users','user-message','Utilizador criado; a alteração da palavra-passe será obrigatória no primeiro acesso.').catch(()=>{});
bindForm('new-client','api/clients','client-message','Cliente criado.').catch(()=>{});
bindForm('new-product','api/products','product-message','Produto criado.').catch(()=>{});
bindForm('new-opportunity','api/opportunities','opportunity-message','Oportunidade criada.').catch(()=>{});
bindForm('new-offer','api/offers','offer-message','Oferta criada em Draft.').catch(()=>{});
document.querySelector('#password-form').addEventListener('submit',async e=>{
 e.preventDefault();const data=formData(e.currentTarget);const message=document.querySelector('#password-message');
 if(data.new_password!==data.confirm_password){message.textContent='A confirmação não coincide.';return;}
 delete data.confirm_password;
 try{const r=await api('api/auth/change-password',{method:'POST',body:JSON.stringify(data)});csrf=r.csrf_token;sessionStorage.setItem('crm_csrf',csrf);message.textContent='Palavra-passe actualizada.';await load();}
 catch(err){message.textContent=err.message;}
});
document.querySelector('#logout').addEventListener('click',async()=>{
 try{await api('api/auth/logout',{method:'POST',body:'{}'});}finally{sessionStorage.removeItem('crm_csrf');location.href='login.html';}
});
load();
