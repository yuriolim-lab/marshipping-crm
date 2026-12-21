import { chromium } from 'playwright';
import { createServer } from 'node:http';
import { readFile, writeFile } from 'node:fs/promises';
import { extname, resolve, sep } from 'node:path';
import { fileURLToPath } from 'node:url';

const rootDir = resolve(fileURLToPath(new URL('../', import.meta.url)));
const localConfig = resolve(rootDir, 'firebase-config.js');
try { await readFile(localConfig); }
catch { await writeFile(localConfig, await readFile(resolve(rootDir, 'firebase-config.emulator.example.js'))); }
const mime = {'.html':'text/html; charset=utf-8','.js':'text/javascript; charset=utf-8','.css':'text/css; charset=utf-8'};
const staticServer = createServer(async (req,res) => {
  try {
    const pathname = decodeURIComponent(new URL(req.url, 'http://localhost').pathname);
    const relative = pathname === '/' ? 'index.html' : pathname.slice(1);
    const filePath = resolve(rootDir, relative);
    if (filePath !== rootDir && !filePath.startsWith(rootDir + sep)) {
      res.writeHead(403).end('Forbidden'); return;
    }
    const body = await readFile(filePath);
    res.writeHead(200, {'content-type':mime[extname(filePath)] || 'application/octet-stream'});
    res.end(body);
  } catch {
    res.writeHead(404).end('Not found');
  }
});
await new Promise(resolveListen => staticServer.listen(0, '127.0.0.1', resolveListen));
const base = 'http://127.0.0.1:' + staticServer.address().port;
const projectId = 'demo-marshipping-crm';
const authUrl = 'http://127.0.0.1:9199/identitytoolkit.googleapis.com/v1';
const firestoreUrl = 'http://127.0.0.1:8180/v1/projects/' + projectId + '/databases/(default)/documents';

async function createAuthUser(email, password) {
  const response = await fetch(authUrl + '/accounts:signUp?key=demo-api-key', {
    method: 'POST', headers: {'content-type':'application/json'},
    body: JSON.stringify({email, password, returnSecureToken:true})
  });
  const data = await response.json();
  if (!response.ok) throw new Error('Auth Emulator seed failed: ' + JSON.stringify(data));
  return data.localId;
}
async function seedProfile(uid, name, email, role) {
  const fields = {
    uid:{stringValue:uid}, name:{stringValue:name}, email:{stringValue:email},
    role:{stringValue:role}, active:{booleanValue:true}
  };
  const response = await fetch(firestoreUrl + '/users/' + uid, {
    method:'PATCH', headers:{'content-type':'application/json', authorization:'Bearer owner'},
    body:JSON.stringify({fields})
  });
  const data = await response.json();
  if (!response.ok) throw new Error('Firestore Emulator seed failed: ' + JSON.stringify(data));
}
const results = [];
const pass = (name) => { results.push({name,status:'PASS'}); console.log('PASS ' + name); };
const fail = (name, error) => { results.push({name,status:'FAIL',error:String(error)}); console.error('FAIL ' + name + ': ' + error); };

const runId = Date.now();
const adminEmail = 'admin.functional.' + runId + '@example.test';
const adminPassword = 'TestPass!2026';
const memberEmail = 'member.functional.' + runId + '@example.test';
const memberPassword = 'TestPass!2026';
const memberResetPassword = 'ResetPass!2026';
const managerEmail = 'manager.functional.' + runId + '@example.test';
const managerPassword = 'TestPass!2026';
const projectName = 'Projecto Funcional de Teste ' + runId;
const taskTitle = 'Executar teste de integração ' + runId;
const adminUid = await createAuthUser(adminEmail, adminPassword);
await seedProfile(adminUid, 'Administrador Teste', adminEmail, 'admin');
const managerUid = await createAuthUser(managerEmail, managerPassword);
await seedProfile(managerUid, 'Gestor Teste', managerEmail, 'manager');

const browser = await chromium.launch({
  ...(process.env.CHROME_EXECUTABLE_PATH ? {executablePath:process.env.CHROME_EXECUTABLE_PATH} : process.platform === 'win32' ? {executablePath:'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe'} : {}),
  headless:true,
  args:['--no-sandbox','--disable-dev-shm-usage']
});
const context = await browser.newContext();
const page = await context.newPage();
const pageErrors = [];
const consoleErrors = [];
page.on('pageerror', e => pageErrors.push(e.message));
page.on('console', msg => { if (msg.type() === 'error') consoleErrors.push(msg.text()); });
try {
  await page.goto(base + '/?emulator=1', {waitUntil:'domcontentloaded'});
  await page.waitForSelector('#authForm');

  // Registration: UI must create a pending member profile, then sign out.
  await page.locator('[data-auth="register"]').click();
  await page.locator('#authName').fill('Colaborador Funcional');
  await page.locator('#authEmail').fill(memberEmail);
  await page.locator('#authPassword').fill(memberPassword);
  await page.locator('#authSubmit').click();
  await page.getByText('Pedido de acesso registado.', {exact:false}).waitFor({timeout:12000});
  await page.waitForTimeout(1000);
  // Sign in through Auth Emulator to obtain the ID token required by accounts:lookup.
  const memberLogin = await fetch(authUrl + '/accounts:signInWithPassword?key=demo-api-key', {
    method:'POST',headers:{'content-type':'application/json'},
    body:JSON.stringify({email:memberEmail,password:memberPassword,returnSecureToken:true})
  });
  const memberLoginData = await memberLogin.json();
  if (!memberLogin.ok) throw new Error('Registered user could not sign in to Auth Emulator: ' + JSON.stringify(memberLoginData));
  const lookup = await fetch(authUrl + '/accounts:lookup?key=demo-api-key', {
    method:'POST',headers:{'content-type':'application/json'},
    body:JSON.stringify({idToken:memberLoginData.idToken})
  });
  const lookupData = await lookup.json();
  if (!lookup.ok || !lookupData.users?.length) throw new Error('Could not locate registered test user: ' + JSON.stringify(lookupData));
  const memberUid = lookupData.users[0].localId;
  const profileResponse = await fetch(firestoreUrl + '/users/' + memberUid, {headers:{authorization:'Bearer owner'}});
  const profile = await profileResponse.json();
  if (!profileResponse.ok || profile.fields?.role?.stringValue !== 'member' || profile.fields?.active?.booleanValue !== false) {
    throw new Error('Registration profile is not pending member: ' + JSON.stringify(profile));
  }
  pass('UI registration writes pending member profile and signs out');

  // Password recovery must request an emulator reset code and allow the password to be changed.
  await page.locator('#forgotPasswordBtn').click();
  await page.getByText('Se o endereço estiver associado a uma conta', {exact:false}).waitFor({timeout:10000});
  const oobResponse = await fetch('http://127.0.0.1:9199/emulator/v1/projects/' + projectId + '/oobCodes');
  const oobData = await oobResponse.json();
  const resetEntry = (oobData.oobCodes || []).reverse().find(x => x.email === memberEmail && x.requestType === 'PASSWORD_RESET');
  if (!resetEntry?.oobCode) throw new Error('Auth Emulator did not issue a password reset code: ' + JSON.stringify(oobData));
  const resetResponse = await fetch(authUrl + '/accounts:resetPassword?key=demo-api-key', {
    method:'POST',headers:{'content-type':'application/json'},
    body:JSON.stringify({oobCode:resetEntry.oobCode,newPassword:memberResetPassword})
  });
  const resetData = await resetResponse.json();
  if (!resetResponse.ok || resetData.email !== memberEmail) throw new Error('Password reset did not complete: ' + JSON.stringify(resetData));
  const resetLogin = await fetch(authUrl + '/accounts:signInWithPassword?key=demo-api-key', {
    method:'POST',headers:{'content-type':'application/json'},
    body:JSON.stringify({email:memberEmail,password:memberResetPassword,returnSecureToken:true})
  });
  if (!resetLogin.ok) throw new Error('New password could not authenticate after reset.');
  pass('Password recovery sends reset code and the new password authenticates');

  // A pending member may authenticate with Firebase Auth but must be rejected by the CRM.
  await page.locator('[data-auth="login"]').click();
  await page.locator('#authEmail').fill(memberEmail);
  await page.locator('#authPassword').fill(memberResetPassword);
  await page.locator('#authSubmit').click();
  await page.getByText('aguarda aprovação administrativa', {exact:false}).waitFor({timeout:12000});
  await page.locator('#authForm').waitFor({state:'visible',timeout:12000});
  if (await page.locator('#appView').isVisible()) throw new Error('Pending user entered the private CRM.');
  pass('Pending user login is rejected before access to private CRM data');

  // Admin login and project creation.
  await page.locator('[data-auth="login"]').click();
  await page.locator('#authEmail').fill(adminEmail);
  await page.locator('#authPassword').fill(adminPassword);
  await page.locator('#authSubmit').click();
  await page.locator('#appView').waitFor({state:'visible',timeout:12000});
  pass('Admin login and authenticated dashboard load');

  await page.locator('[data-page="team"]').click();
  const adminMemberCard = page.locator('.member-card').filter({hasText:memberEmail});
  await adminMemberCard.waitFor({timeout:10000});
  if (await adminMemberCard.locator('[data-action="delete-user"]').count() !== 1) throw new Error('Admin delete-user button is missing for another user.');
  pass('Admin sees delete-user control for another user');

  await page.locator('[data-page="projects"]').click();
  await page.getByRole('button', {name:/Novo projecto/}).click();
  await page.locator('#projectForm input[name="name"]').fill(projectName);
  await page.locator('#projectForm select[name="type"]').selectOption('OPS');
  await page.locator('#projectForm input[name="startDate"]').fill('2026-12-20');
  await page.locator('#projectForm input[name="dueDate"]').fill('2027-01-20');
  await page.locator('#projectForm textarea[name="description"]').fill('Projecto criado pelo teste de integração isolado.');
  await page.locator('#projectForm button.btn.primary').click();
  await page.getByText(projectName, {exact:true}).waitFor({timeout:10000});
  const projectResponse = await fetch(firestoreUrl + '/projects?pageSize=100', {headers:{authorization:'Bearer owner'}});
  const projectData = await projectResponse.json();
  const projectDoc = (projectData.documents || []).find(d => d.fields?.name?.stringValue === projectName);
  if (!projectDoc) throw new Error('Project not persisted in Firestore: ' + JSON.stringify(projectData));
  const projectDocId = projectDoc.name.split('/').pop();
  const projectCode = projectDoc.fields?.code?.stringValue;
  if (!/^MTS-OPS-2026-\d{4}$/.test(projectCode || '')) throw new Error('Generated project code is not canonical: ' + projectCode);
  pass('Project creation persists with canonical transactional code ' + projectCode);

  // First approval must be performed by a manager; final approval by a different admin.
  await page.locator('#logoutBtn').click();
  await page.waitForSelector('#authForm');
  await page.locator('#authEmail').fill(managerEmail);
  await page.locator('#authPassword').fill(managerPassword);
  await page.locator('#authSubmit').click();
  await page.locator('#appView').waitFor({state:'visible',timeout:12000});
  await page.locator('[data-page="projects"]').click();
  const projectCard = page.locator('.project-card').filter({hasText:projectCode});
  await projectCard.getByRole('button', {name:'Aprovar revisão'}).click();
  await projectCard.getByText('manager_approved', {exact:true}).waitFor({timeout:10000});
  if (await projectCard.getByRole('button', {name:'Aprovação final'}).count()) throw new Error('Manager was allowed to perform final approval.');
  pass('Manager performs first-stage project review');

  await page.locator('#logoutBtn').click();
  await page.waitForSelector('#authForm');
  await page.locator('#authEmail').fill(adminEmail);
  await page.locator('#authPassword').fill(adminPassword);
  await page.locator('#authSubmit').click();
  await page.locator('#appView').waitFor({state:'visible',timeout:12000});
  await page.locator('[data-page="projects"]').click();
  const finalProjectCard = page.locator('.project-card').filter({hasText:projectCode});
  await finalProjectCard.getByRole('button', {name:'Aprovação final'}).click();
  await finalProjectCard.getByText('approved', {exact:true}).waitFor({timeout:10000});
  let finalProject = null;
  for (let attempt=0; attempt<12; attempt++) {
    const finalProjectResponse = await fetch(firestoreUrl + '/projects/' + projectDocId, {headers:{authorization:'Bearer owner'}});
    finalProject = await finalProjectResponse.json();
    if (finalProject.fields?.approvalStatus?.stringValue === 'approved') break;
    await new Promise(resolve => setTimeout(resolve,250));
  }
  if (finalProject.fields?.approvalStatus?.stringValue !== 'approved'
      || finalProject.fields?.managerApprovedBy?.stringValue !== managerUid
      || finalProject.fields?.adminApprovedBy?.stringValue !== adminUid) {
    throw new Error('Two-stage approval identities/status incorrect: ' + JSON.stringify(finalProject.fields));
  }
  pass('Distinct manager and admin complete the two-stage project approval');

  // Exercise every commercial module through the UI and verify persisted records.
  const commercialCases = [
    {page:'clients',collection:'clients',name:'Cliente QA '+runId},
    {page:'counterparties',collection:'counterparties',name:'Contraparte QA '+runId},
    {page:'products',collection:'products',name:'Produto QA '+runId,field:'product',value:'AGO EN590 10 PPM'},
    {page:'opportunities',collection:'opportunities',name:'Oportunidade QA '+runId,field:'stage',value:'qualified'},
    {page:'offers',collection:'offers',name:'Oferta FCO QA '+runId},
    {page:'compliance',collection:'complianceRecords',name:'Compliance QA '+runId,field:'recordType',value:'certificate'}
  ];
  for (const item of commercialCases) {
    await page.locator('[data-page="'+item.page+'"]').click();
    await page.getByRole('button', {name:/Novo registo/}).click();
    await page.locator('#commercialForm input[name="name"]').fill(item.name);
    await page.locator('#commercialForm input[name="description"]').fill('Registo de validação RC2.');
    if (item.field) await page.locator('#commercialForm select[name="'+item.field+'"]').selectOption(item.value);
    await page.locator('#commercialForm button.btn.primary').click();
    await page.locator('#modal').waitFor({state:'hidden',timeout:10000});
    const recordsResponse = await fetch(firestoreUrl + '/' + item.collection + '?pageSize=100', {headers:{authorization:'Bearer owner'}});
    const recordsData = await recordsResponse.json();
    const record = (recordsData.documents || []).find(d => d.fields?.name?.stringValue === item.name);
    if (!record || record.fields?.createdBy?.stringValue !== adminUid) throw new Error('Commercial module did not persist record with owner: '+item.page+' '+JSON.stringify(recordsData));
    if (item.collection === 'offers' && record.fields?.approvalStatus?.stringValue !== 'draft') throw new Error('New offer must start in draft approval status.');
    pass('Commercial module '+item.page+' creates and persists a validated record');
  }

  // Approve newly registered user.
  await page.locator('[data-page="team"]').click();
  const memberCard = page.locator('.member-card').filter({hasText:memberEmail});
  await memberCard.waitFor({timeout:10000});
  page.once('dialog', dialog => dialog.accept());
  await memberCard.getByRole('button', {name:'Aprovar acesso'}).click();
  await memberCard.getByText('ACESSO ACTIVO', {exact:true}).waitFor({timeout:10000});
  await page.waitForTimeout(300);
  const approvedResponse = await fetch(firestoreUrl + '/users/' + memberUid, {headers:{authorization:'Bearer owner'}});
  const approved = await approvedResponse.json();
  if (!approvedResponse.ok || approved.fields?.active?.booleanValue !== true) {
    throw new Error('Admin approval did not persist: HTTP ' + approvedResponse.status + ' ' + JSON.stringify(approved));
  }
  pass('Admin approval updates pending profile to active');

  // Create and assign task to the approved member.
  await page.locator('[data-page="tasks"]').click();
  await page.getByRole('button', {name:/Criar tarefa/}).click();
  await page.locator('#taskForm input[name="title"]').fill(taskTitle);
  await page.locator('#taskForm select[name="projectId"]').selectOption({label:projectName});
  await page.locator('#taskForm select[name="assigneeId"]').selectOption(memberUid);
  await page.locator('#taskForm input[name="dueDate"]').fill('2027-01-10');
  await page.locator('#taskForm select[name="priority"]').selectOption('high');
  await page.locator('#taskForm input[name="estimatedHours"]').fill('4');
  await page.locator('#taskForm textarea[name="description"]').fill('Validar atribuição, execução, relatório e KPIs no emulador.');
  await page.locator('#taskForm button[type="submit"]').click();
  await page.locator('#modal').waitFor({state:'hidden',timeout:10000});
  await page.getByText(taskTitle, {exact:true}).waitFor({timeout:10000});
  const taskCard = page.locator('.task-card').filter({hasText:taskTitle});
  const taskId = await taskCard.locator('[data-action="edit-task"]').getAttribute('data-id');
  if (!taskId) throw new Error('Created task card did not expose its persisted Firestore document ID.');
  const taskResponse = await fetch(firestoreUrl + '/tasks/' + taskId, {headers:{authorization:'Bearer owner'}});
  const taskDoc = await taskResponse.json();
  if (!taskResponse.ok || taskDoc.fields?.title?.stringValue !== taskTitle) throw new Error('Created task not found by document ID in Firestore Emulator: HTTP ' + taskResponse.status + ' ' + JSON.stringify(taskDoc));
  pass('Task creation and assignment persist in Firestore');

  // Member login, accept, start and submit report.
  await page.locator('#logoutBtn').click();
  await page.waitForSelector('#authForm');
  await page.locator('#authEmail').fill(memberEmail);
  await page.locator('#authPassword').fill(memberResetPassword);
  await page.locator('#authSubmit').click();
  await page.locator('#appView').waitFor({state:'visible',timeout:12000});
  await page.locator('[data-page="tasks"]').click();
  await page.getByText(taskTitle, {exact:true}).waitFor({timeout:10000});
  await page.getByRole('button', {name:'Aceitar'}).click();
  await page.locator('.task-card .status').filter({hasText:'Aceite'}).waitFor({timeout:10000});
  await page.getByRole('button', {name:'Iniciar execução'}).click();
  await page.locator('.task-card .status').filter({hasText:'Em execução'}).waitFor({timeout:10000});
  await page.getByRole('button', {name:'Enviar relatório'}).click();
  await page.locator('#reportForm input[name="progress"]').fill('100');
  await page.locator('#reportForm input[name="actualHours"]').fill('3.5');
  await page.locator('#reportForm textarea[name="summary"]').fill('Execução concluída durante o teste funcional.');
  await page.locator('#reportForm textarea[name="blockers"]').fill('Sem impedimentos.');
  await page.locator('#reportForm textarea[name="nextSteps"]').fill('Aguardar validação administrativa.');
  await page.locator('#reportForm button.btn.primary').click();
  await page.getByText('Relatório enviado para validação.', {exact:false}).waitFor({timeout:10000});
  const reportResponse = await fetch(firestoreUrl + '/reports?pageSize=100', {headers:{authorization:'Bearer owner'}});
  const reportData = await reportResponse.json();
  if (!(reportData.documents||[]).some(d => d.fields?.taskId?.stringValue === taskId && d.fields?.userId?.stringValue === memberUid)) {
    throw new Error('Submitted report not found or not linked to the assigned member/task.');
  }
  pass('Member accepts task, starts work and submits linked execution report');

  // Admin validates submitted task; verify KPI inputs.
  await page.locator('#logoutBtn').click();
  await page.waitForSelector('#authForm');
  await page.locator('#authEmail').fill(adminEmail);
  await page.locator('#authPassword').fill(adminPassword);
  await page.locator('#authSubmit').click();
  await page.locator('#appView').waitFor({state:'visible',timeout:12000});
  await page.locator('[data-page="tasks"]').click();
  await page.getByText(taskTitle, {exact:true}).waitFor({timeout:10000});
  page.once('dialog', dialog => dialog.accept());
  await page.getByRole('button', {name:'Validar'}).click();
  await page.locator('.task-card .status').filter({hasText:'Concluída'}).waitFor({timeout:10000});
  await page.locator('[data-page="team"]').click();
  await memberCard.waitFor({timeout:10000});
  const kpiScore = await memberCard.locator('.member-score').innerText();
  if (Number(kpiScore.match(/\d+/)?.[0] || 0) < 95) throw new Error('Expected KPI score to reflect validated task; observed ' + kpiScore);
  pass('Admin validates report and KPI reflects completed/on-time task');

  // Managers may monitor the team but the UI must not expose admin-only account controls.
  await page.locator('#logoutBtn').click();
  await page.waitForSelector('#authForm');
  await page.locator('#authEmail').fill(managerEmail);
  await page.locator('#authPassword').fill(managerPassword);
  await page.locator('#authSubmit').click();
  await page.locator('#appView').waitFor({state:'visible',timeout:12000});
  await page.locator('[data-page="team"]').click();
  await page.locator('.member-card').filter({hasText:managerEmail}).waitFor({timeout:10000});
  if (await page.getByRole('button', {name:'Aprovar acesso'}).count() !== 0) throw new Error('Manager was shown admin approval controls.');
  if (await page.getByRole('button', {name:'Alterar perfil'}).count() !== 0) throw new Error('Manager was shown admin role-change controls.');
  if (await page.getByRole('button', {name:'Eliminar utilizador'}).count() !== 0) throw new Error('Manager was shown delete-user controls.');
  pass('Manager can inspect team KPIs but does not receive admin-only user controls');

  if (pageErrors.length) throw new Error('Browser page errors: ' + pageErrors.join(' | '));
  pass('No uncaught browser JavaScript errors');
} catch (error) {
  console.error('DIAGNOSTICS', JSON.stringify({
    url: page.url(),
    pageText: (await page.locator('body').innerText().catch(() => 'unavailable')).slice(0,3000),
    modalText: await page.locator('#modalContent').innerText().catch(() => 'unavailable'),
    modalOpen: await page.locator('#modal').getAttribute('open').catch(() => null),
    consoleErrors,
    pageErrors
  }, null, 2));
  await page.screenshot({path:'tests/functional-failure.png',fullPage:true}).catch(()=>{});
  fail('Functional integration workflow', error);
} finally {
  await browser.close();
  await new Promise(resolveClose => staticServer.close(resolveClose));
}
const failed = results.filter(r => r.status === 'FAIL');
console.log(JSON.stringify({summary:{passed:results.length-failed.length,failed:failed.length},results},null,2));
if (failed.length) process.exitCode = 1;
