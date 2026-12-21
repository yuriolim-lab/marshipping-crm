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
   ['offers','api/offers',x=>x.reference_code+' · '+(x.client_name||'Cliente')+' · '+x.quantity+' '+x.unit+' · '+x.currency+' '+x.unit_price+' · '+x.approval_status],
   ['notifications','api/notifications',x=>(x.read_at?'[Lida] ':'[Nova] ')+x.title+' — '+x.message]
  ];
  await Promise.all(requests.map(async ([id,path,render])=>{try{const r=await api(path);showList(id,r.data,render);}catch(e){document.getElementById(id).textContent=e.message;}}));
  if(currentUser.role==='admin'){try{const r=await api('api/users');showList('users',r.data,x=>x.name+' · '+x.email+' · '+x.role+' · '+(x.active?'Activo':'Inactivo')+(x.must_change_password?' · alteração de palavra-passe pendente':''));}catch(e){document.getElementById('users').textContent=e.message;}}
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
