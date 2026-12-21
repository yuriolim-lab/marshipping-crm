'use strict';
let csrf=sessionStorage.getItem('crm_csrf')||'',currentUser=null;
async function api(path,options={}){const method=(options.method||'GET').toUpperCase(),headers={'Content-Type':'application/json',...(options.headers||{})};if(method!=='GET')headers['X-CSRF-Token']=csrf;const response=await fetch(path,{...options,method,headers,credentials:'same-origin'});const data=await response.json();if(!response.ok)throw new Error(data.error||'request_failed');return data;}
function formData(form){const raw=Object.fromEntries(new FormData(form).entries());for(const k of Object.keys(raw))if(raw[k]==='')delete raw[k];return raw;}
function button(label,handler){const b=document.createElement('button');b.type='button';b.textContent=label;b.addEventListener('click',handler);return b;}
function row(el,content){const p=document.createElement('p');p.textContent=content;el.append(p);return p;}
function list(id,items,render){const el=document.getElementById(id);el.replaceChildren();if(!items?.length){el.textContent='Sem registos.';return;}items.forEach(x=>row(el,render(x)));}
function showProjects(items){
 const el=document.getElementById('projects');el.replaceChildren();if(!items.length){el.textContent='Sem projectos.';return;}
 items.forEach(p=>{const r=row(el,p.code+' · '+p.name+' · '+p.approval_status+' ');if(['admin','manager'].includes(currentUser.role)&&p.approval_status!=='approved'&&p.approval_status!=='rejected'){
  const stage1=p.approval_status==='draft'&&currentUser.role==='manager',stage2=p.approval_status==='manager_approved'&&currentUser.role==='admin';
  if(stage1||stage2){r.append(button(stage1?'Aprovar etapa 1':'Aprovar etapa 2',async()=>{try{await api('api/projects/'+p.id+'/approval',{method:'POST',body:JSON.stringify({decision:'approve'})});await load();}catch(e){alert(e.message);}}));}
  r.append(button('Rejeitar',async()=>{try{await api('api/projects/'+p.id+'/approval',{method:'POST',body:JSON.stringify({decision:'reject'})});await load();}catch(e){alert(e.message);}}));
 }});
}
function showTasks(items){
 const el=document.getElementById('tasks');el.replaceChildren();if(!items.length){el.textContent='Sem tarefas.';return;}
 items.forEach(t=>{const r=row(el,t.project_code+' · '+t.title+' · '+t.status+' · '+(t.due_date||'Sem prazo')+' ');const call=async(action,payload={})=>{try{await api('api/tasks/'+t.id+'/'+action,{method:'POST',body:JSON.stringify(payload)});await load();}catch(e){alert(e.message);}};
  if(t.status==='pending'&&Number(t.assignee_id)===Number(currentUser.id))r.append(button('Aceitar',()=>call('accept')));
  if(t.status==='accepted'&&Number(t.assignee_id)===Number(currentUser.id))r.append(button('Iniciar',()=>call('start')));
  if(t.status==='in_progress'&&Number(t.assignee_id)===Number(currentUser.id))r.append(button('Submeter relatório',()=>{const report=prompt('Descreva o trabalho realizado:');if(report===null)return;const hours=prompt('Horas (opcional):');call('submit',{report,hours:hours||null});}));
  if(t.status==='submitted'&&['admin','manager'].includes(currentUser.role)){r.append(button('Aprovar relatório',()=>call('review',{decision:'approve'})));r.append(button('Devolver relatório',()=>{const comment=prompt('Indique o motivo da devolução:')||'';call('review',{decision:'return',comment});}));}
  r.append(button('Ver relatórios',async()=>{try{const x=await api('api/tasks/'+t.id+'/reports');alert(x.data.map(a=>a.submitted_at+'\n'+a.body+'\nEstado: '+a.review_status).join('\n\n')||'Sem relatórios.');}catch(e){alert(e.message);}}));
 });
}
function showUsers(items){const el=document.getElementById('users');el.replaceChildren();if(!items.length){el.textContent='Sem utilizadores.';return;}items.forEach(u=>{const r=row(el,u.name+' · '+u.email+' · '+u.role+' · '+(u.active?'Activo':'Inactivo')+(u.must_change_password?' · alteração de palavra-passe pendente':''));if(u.id!==currentUser.id&&!(u.role==='admin'&&u.active&&items.filter(x=>x.role==='admin'&&x.active).length===1))r.append(button(u.active?'Desactivar':'Activar',async()=>{try{await api('api/users/'+u.id+'/status',{method:'PATCH',body:JSON.stringify({active:!u.active})});await load();}catch(e){alert(e.message);}}));});}
function showOffers(items){const el=document.getElementById('offers');el.replaceChildren();if(!items.length){el.textContent='Sem ofertas.';return;}items.forEach(o=>{const r=row(el,o.reference_code+' · '+(o.client_name||'Cliente')+' · '+o.quantity+' '+o.unit+' · '+o.currency+' '+o.unit_price+' · '+o.approval_status+' ');const call=async(decision)=>{try{await api('api/offers/'+o.id+'/approval',{method:'POST',body:JSON.stringify({decision})});await load();}catch(e){alert(e.message);}};if(o.approval_status==='draft'&&(Number(o.created_by)===Number(currentUser.id)||['admin','manager'].includes(currentUser.role)))r.append(button('Submeter para aprovação',async()=>{try{await api('api/offers/'+o.id+'/submit-approval',{method:'POST',body:'{}'});await load();}catch(e){alert(e.message);}}));else if(o.approval_status==='pending_manager'&&currentUser.role==='manager'){r.append(button('Aprovar etapa 1',()=>call('approve')),button('Rejeitar',()=>call('reject')));}else if(o.approval_status==='pending_admin'&&currentUser.role==='admin'){r.append(button('Aprovar etapa 2',()=>call('approve')),button('Rejeitar',()=>call('reject')));}});}
function showNotifications(items){const el=document.getElementById('notifications');el.replaceChildren();if(!items.length){el.textContent='Sem notificações.';return;}items.forEach(n=>{const r=row(el,(n.read_at?'[Lida] ':'[Nova] ')+n.title+' — '+n.message+' ');if(!n.read_at)r.append(button('Marcar como lida',async()=>{try{await api('api/notifications/'+n.id+'/read',{method:'POST',body:'{}'});await load();}catch(e){alert(e.message);}}));});}
async function load(){
 try{
  const me=await api('api/auth/me');currentUser=me.user;csrf=me.csrf_token;sessionStorage.setItem('crm_csrf',csrf);document.querySelector('#identity').textContent=currentUser.name+' · '+currentUser.role;
  if(currentUser.must_change_password){document.querySelector('#password-gate').hidden=false;document.querySelector('#workspace').hidden=true;return;}
  document.querySelector('#password-gate').hidden=true;document.querySelector('#workspace').hidden=false;
  const requests=[['projects','api/projects',showProjects],['tasks','api/tasks',showTasks],['clients','api/clients',x=>list('clients',x,a=>a.legal_name+' · '+(a.country||''))],['counterparties','api/counterparties',x=>list('counterparties',x,a=>a.legal_name+' · '+(a.country||''))],['products','api/products',x=>list('products',x,a=>a.code+' — '+a.name+' ('+a.unit+')')],['opportunities','api/opportunities',x=>list('opportunities',x,a=>a.reference_code+' · '+a.type+' · '+(a.product_name||'Produto por definir')+' · '+a.stage)],['offers','api/offers',showOffers],['notifications','api/notifications',showNotifications]];
  await Promise.all(requests.map(async([id,path,render])=>{try{const x=await api(path);render(x.data);}catch(e){document.getElementById(id).textContent=e.message;}}));
  if(currentUser.role==='admin'){try{const x=await api('api/users');showUsers(x.data);}catch(e){document.getElementById('users').textContent=e.message;}}else{document.getElementById('users').textContent='A gestão de utilizadores está reservada ao Administrador.';document.getElementById('new-user').hidden=true;}
  if(!['admin','manager'].includes(currentUser.role)){['new-project','new-task','new-user','new-client','new-contact','new-counterparty','new-product'].forEach(id=>{const e=document.getElementById(id);if(e)e.hidden=true;});}
 }catch(e){if(e.message==='password_change_required'){document.querySelector('#password-gate').hidden=false;document.querySelector('#workspace').hidden=true;return;}location.href='login.html';}
}
function bind(id,path,msg,success){document.getElementById(id).addEventListener('submit',async e=>{e.preventDefault();const out=document.getElementById(msg);try{const data=formData(e.currentTarget);await api(path,{method:'POST',body:JSON.stringify(data)});out.textContent=success;e.currentTarget.reset();await load();}catch(err){out.textContent=err.message;}});}
bind('new-project','api/projects','project-message','Projecto criado.');
bind('new-task','api/tasks','task-message','Tarefa criada.');
bind('new-user','api/users','user-message','Utilizador criado; alteração de palavra-passe obrigatória no primeiro acesso.');
bind('new-client','api/clients','client-message','Cliente criado.');
document.getElementById('new-contact').addEventListener('submit',async e=>{e.preventDefault();const d=formData(e.currentTarget);try{await api('api/clients/'+d.client_id+'/contacts',{method:'POST',body:JSON.stringify(d)});document.getElementById('contact-message').textContent='Contacto criado.';e.currentTarget.reset();}catch(x){document.getElementById('contact-message').textContent=x.message;}});
bind('new-counterparty','api/counterparties','counterparty-message','Contraparte criada.');
bind('new-product','api/products','product-message','Produto criado.');
bind('new-opportunity','api/opportunities','opportunity-message','Oportunidade criada.');
document.getElementById('link-counterparty').addEventListener('submit',async e=>{e.preventDefault();const d=formData(e.currentTarget);try{await api('api/opportunities/'+d.opportunity_id+'/counterparties',{method:'POST',body:JSON.stringify({counterparty_id:d.counterparty_id})});document.getElementById('link-message').textContent='Contraparte associada.';e.currentTarget.reset();}catch(x){document.getElementById('link-message').textContent=x.message;}});
bind('new-offer','api/offers','offer-message','Oferta criada em Draft.');
document.querySelector('#password-form').addEventListener('submit',async e=>{e.preventDefault();const d=formData(e.currentTarget),out=document.querySelector('#password-message');if(d.new_password!==d.confirm_password){out.textContent='A confirmação não coincide.';return;}delete d.confirm_password;try{const x=await api('api/auth/change-password',{method:'POST',body:JSON.stringify(d)});csrf=x.csrf_token;sessionStorage.setItem('crm_csrf',csrf);out.textContent='Palavra-passe actualizada.';await load();}catch(x){out.textContent=x.message;}});
document.querySelector('#logout').addEventListener('click',async()=>{try{await api('api/auth/logout',{method:'POST',body:'{}'});}finally{sessionStorage.removeItem('crm_csrf');location.href='login.html';}});
load();
