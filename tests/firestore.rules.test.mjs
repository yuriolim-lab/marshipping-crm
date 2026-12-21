import { readFileSync } from 'node:fs';
import { before, after, beforeEach, test } from 'node:test';
import { initializeTestEnvironment, assertFails, assertSucceeds } from '@firebase/rules-unit-testing';
import { doc, getDoc, setDoc, updateDoc, deleteDoc, serverTimestamp } from 'firebase/firestore';

const projectId = 'demo-marshipping-crm';
const rules = readFileSync(new URL('../firestore.rules', import.meta.url), 'utf8');
let env;
const profile = (uid, role = 'member', active = true) => ({
  uid, name: uid, email: uid + '@example.test', role, active
});

async function seed() {
  await env.withSecurityRulesDisabled(async (context) => {
    const db = context.firestore();
    await setDoc(doc(db, 'users/admin'), profile('admin', 'admin'));
    await setDoc(doc(db, 'users/manager'), profile('manager', 'manager'));
    await setDoc(doc(db, 'users/member'), profile('member'));
    await setDoc(doc(db, 'users/other'), profile('other'));
    await setDoc(doc(db, 'users/pending'), profile('pending', 'member', false));
    await setDoc(doc(db, 'projects/project-1'), { name: 'Project 1' });
    await setDoc(doc(db, 'tasks/task-member'), {
      title: 'Assigned task', assigneeId: 'member', createdBy: 'manager',
      status: 'accepted', progress: 0
    });
    await setDoc(doc(db, 'tasks/task-other'), {
      title: 'Other task', assigneeId: 'other', createdBy: 'manager',
      status: 'accepted', progress: 0
    });
  });
}

before(async () => {
  env = await initializeTestEnvironment({ projectId, firestore: { rules } });
});
beforeEach(async () => {
  await env.clearFirestore();
  await seed();
});
after(async () => { await env.cleanup(); });

test('unauthenticated users cannot read private project data', async () => {
  const db = env.unauthenticatedContext().firestore();
  await assertFails(getDoc(doc(db, 'projects/project-1')));
});

test('self-registration creates only a pending member profile', async () => {
  const db = env.authenticatedContext('new-user').firestore();
  await assertSucceeds(setDoc(doc(db, 'users/new-user'), profile('new-user', 'member', false)));
  await assertSucceeds(getDoc(doc(db, 'users/new-user')));
  await assertFails(setDoc(doc(db, 'users/attacker'), profile('attacker', 'member', false)));
  await assertFails(setDoc(doc(db, 'users/admin-attack'), profile('admin-attack', 'admin', true)));
});

test('pending or inactive profiles cannot read protected project or task data', async () => {
  const db = env.authenticatedContext('pending').firestore();
  await assertSucceeds(getDoc(doc(db, 'users/pending')));
  await assertFails(getDoc(doc(db, 'projects/project-1')));
  await assertFails(getDoc(doc(db, 'tasks/task-member')));
});

test('active members can read only tasks assigned to them', async () => {
  const db = env.authenticatedContext('member').firestore();
  await assertSucceeds(getDoc(doc(db, 'tasks/task-member')));
  await assertFails(getDoc(doc(db, 'tasks/task-other')));
  await assertFails(getDoc(doc(db, 'users/other')));
});

test('members may update permitted task progress fields only', async () => {
  const db = env.authenticatedContext('member').firestore();
  await assertSucceeds(updateDoc(doc(db, 'tasks/task-member'), { status: 'progress', progress: 40 }));
  await assertFails(updateDoc(doc(db, 'tasks/task-member'), { assigneeId: 'other' }));
  await assertFails(updateDoc(doc(db, 'tasks/task-member'), { title: 'Tampered title' }));
  await assertFails(setDoc(doc(db, 'projects/unauthorized'), { name: 'No' }));
});

test('manager can administer tasks but project creation requires a valid counter transaction and cannot approve users', async () => {
  const db = env.authenticatedContext('manager').firestore();
  await assertSucceeds(getDoc(doc(db, 'users/member')));
  await assertFails(setDoc(doc(db, 'projects/project-2'), { name: 'Project 2' }));
  await assertSucceeds(setDoc(doc(db, 'tasks/task-new'), {
    title: 'New task', assigneeId: 'member', createdBy: 'manager', status: 'accepted'
  }));
  await assertFails(updateDoc(doc(db, 'users/pending'), { active: true }));
  await assertFails(updateDoc(doc(db, 'users/member'), { role: 'admin' }));
  await assertFails(deleteDoc(doc(db, 'users/other')));
});

test('only admin can approve users; admin cannot delete its own profile', async () => {
  const adminDb = env.authenticatedContext('admin').firestore();
  await assertSucceeds(updateDoc(doc(adminDb, 'users/pending'), { active: true }));
  await assertSucceeds(updateDoc(doc(adminDb, 'users/member'), { role: 'manager' }));
  await assertFails(deleteDoc(doc(adminDb, 'users/admin')));
  await assertSucceeds(deleteDoc(doc(adminDb, 'users/other')));
});

test('users may change their own name but not role or active status', async () => {
  const db = env.authenticatedContext('member').firestore();
  await assertSucceeds(updateDoc(doc(db, 'users/member'), { name: 'Updated Name' }));
  await assertFails(updateDoc(doc(db, 'users/member'), { role: 'admin' }));
  await assertFails(updateDoc(doc(db, 'users/member'), { active: false }));
});

test('reports must belong to the authenticated user and an assigned task', async () => {
  const db = env.authenticatedContext('member').firestore();
  await assertSucceeds(setDoc(doc(db, 'reports/report-own'), {
    userId: 'member', taskId: 'task-member', body: 'Completed'
  }));
  await assertFails(setDoc(doc(db, 'reports/report-forged'), {
    userId: 'other', taskId: 'task-member', body: 'Forged'
  }));
  await assertFails(setDoc(doc(db, 'reports/report-unassigned'), {
    userId: 'member', taskId: 'task-other', body: 'Wrong task'
  }));
  await assertSucceeds(getDoc(doc(db, 'reports/report-own')));
  await assertFails(getDoc(doc(env.authenticatedContext('other').firestore(), 'reports/report-own')));
});

test('audit logs are owner-created, manager-readable, and immutable', async () => {
  const memberDb = env.authenticatedContext('member').firestore();
  const ownLog = { type:'task_updated', description:'Task updated', userId:'member', userName:'member', createdAt:serverTimestamp(), taskId:'task-member' };
  await assertSucceeds(setDoc(doc(memberDb, 'auditLogs/log-own'), ownLog));
  await assertFails(setDoc(doc(memberDb, 'auditLogs/log-forged'), {...ownLog, userId:'other'}));
  await assertFails(setDoc(doc(memberDb, 'auditLogs/log-extra'), {...ownLog, secret:'unexpected'}));
  await assertFails(setDoc(doc(memberDb, 'auditLogs/log-invalid-type'), {...ownLog, type:'forged_event'}));
  await assertFails(setDoc(doc(memberDb, 'auditLogs/log-user-delete-forged'), {...ownLog, type:'user_deleted', targetUserId:'other'}));
  const adminDb = env.authenticatedContext('admin').firestore();
  await assertSucceeds(setDoc(doc(adminDb, 'auditLogs/log-user-delete'), {type:'user_deleted', description:'Profile removed', userId:'admin', userName:'admin', createdAt:serverTimestamp(), targetUserId:'other'}));
  await assertFails(getDoc(doc(memberDb, 'auditLogs/log-own')));
  const managerDb = env.authenticatedContext('manager').firestore();
  await assertSucceeds(getDoc(doc(managerDb, 'auditLogs/log-own')));
  await assertFails(updateDoc(doc(managerDb, 'auditLogs/log-own'), { action: 'tampered' }));
  await assertFails(deleteDoc(doc(managerDb, 'auditLogs/log-own')));
});


test('project sequence requires atomic counter and canonical code', async () => {
  const db=env.authenticatedContext('manager').firestore();
  const {runTransaction}=await import('firebase/firestore');
  const counterRef=doc(db,'counters/BUY-2026'), code='MTS-BUY-2026-0001';
  await assertFails(setDoc(doc(db,'projects/'+code),{code,type:'BUY',year:2026,counterId:'BUY-2026',sequence:1,name:'Procurement',status:'active',approvalStatus:'draft',createdBy:'manager'}));
  await assertSucceeds(runTransaction(db,async tx=>{
    tx.set(counterRef,{type:'BUY',year:2026,counterId:'BUY-2026',lastNumber:1,projectCode:code});
    tx.set(doc(db,'projects',code),{code,type:'BUY',year:2026,counterId:'BUY-2026',sequence:1,name:'Procurement',status:'active',approvalStatus:'draft',createdBy:'manager',createdAt:serverTimestamp(),updatedAt:serverTimestamp()});
  }));
});

test('project approval is manager then distinct admin',async()=>{
  const managerDb=env.authenticatedContext('manager').firestore(), adminDb=env.authenticatedContext('admin').firestore(), code='MTS-BUY-2026-0001';
  await env.withSecurityRulesDisabled(async ctx=>setDoc(doc(ctx.firestore(),'projects',code),{code,type:'BUY',year:2026,counterId:'BUY-2026',sequence:1,name:'Approval',status:'active',approvalStatus:'draft',createdBy:'admin'}));
  await assertSucceeds(updateDoc(doc(managerDb,'projects',code),{approvalStatus:'manager_approved',managerApprovedBy:'manager'}));
  await assertSucceeds(updateDoc(doc(adminDb,'projects',code),{approvalStatus:'approved',adminApprovedBy:'admin'}));
  await assertFails(updateDoc(doc(managerDb,'projects',code),{approvalStatus:'approved',adminApprovedBy:'manager'}));
  await env.withSecurityRulesDisabled(async ctx=>setDoc(doc(ctx.firestore(),'projects','MTS-OPS-2026-0002'),{code:'MTS-OPS-2026-0002',type:'OPS',year:2026,counterId:'OPS-2026',sequence:2,name:'Self approval',status:'active',approvalStatus:'draft',createdBy:'manager'}));
  await assertFails(updateDoc(doc(managerDb,'projects','MTS-OPS-2026-0002'),{approvalStatus:'manager_approved',managerApprovedBy:'manager'}));
});

test('all six commercial modules enforce create contracts and provenance',async()=>{
  const memberDb=env.authenticatedContext('member').firestore(), managerDb=env.authenticatedContext('manager').firestore();
  const base={name:'Record',status:'active',createdBy:'manager',createdByName:'Manager',createdAt:serverTimestamp(),updatedAt:serverTimestamp()};
  await assertFails(setDoc(doc(memberDb,'clients/client-1'),{...base,createdBy:'member'}));
  await assertSucceeds(setDoc(doc(managerDb,'clients/client-1'),base));
  await assertFails(getDoc(doc(memberDb,'clients/client-1')));
  await assertFails(setDoc(doc(managerDb,'clients/client-extra'),{...base,unexpected:'not allowed'}));
  await assertSucceeds(setDoc(doc(managerDb,'counterparties/cp-1'),base));
  await assertSucceeds(setDoc(doc(managerDb,'products/product-1'),{...base,product:'AGO EN590 10 PPM'}));
  await assertFails(setDoc(doc(managerDb,'products/product-invalid'),{...base,product:'UNLISTED PRODUCT'}));
  await assertSucceeds(setDoc(doc(managerDb,'opportunities/opp-1'),{...base,stage:'qualified'}));
  await assertFails(updateDoc(doc(managerDb,'opportunities/opp-1'),{createdAt:serverTimestamp()}));
  await assertFails(updateDoc(doc(managerDb,'opportunities/opp-1'),{unexpected:'tampered'}));
  await assertSucceeds(setDoc(doc(managerDb,'offers/offer-1'),{...base,approvalStatus:'draft'}));
  await assertFails(setDoc(doc(managerDb,'offers/offer-forged'),{...base,approvalStatus:'draft',managerApprovedBy:'manager'}));
  await assertFails(updateDoc(doc(managerDb,'offers/offer-1'),{createdAt:serverTimestamp()}));
  await assertFails(updateDoc(doc(managerDb,'offers/offer-1'),{unexpected:'tampered'}));
  const adminDb=env.authenticatedContext('admin').firestore();
  await assertSucceeds(setDoc(doc(adminDb,'offers/offer-approval'),{...base,createdBy:'admin',createdByName:'Admin',approvalStatus:'draft'}));
  await assertSucceeds(updateDoc(doc(managerDb,'offers/offer-approval'),{approvalStatus:'manager_approved',managerApprovedBy:'manager',managerApprovedAt:serverTimestamp()}));
  await assertSucceeds(updateDoc(doc(adminDb,'offers/offer-approval'),{approvalStatus:'approved',adminApprovedBy:'admin',adminApprovedAt:serverTimestamp()}));
  await assertSucceeds(setDoc(doc(managerDb,'complianceRecords/compliance-1'),{...base,recordType:'certificate'}));
  await assertFails(setDoc(doc(managerDb,'opportunities/opp-invalid'),{...base,stage:'unapproved'}));
  await assertFails(updateDoc(doc(managerDb,'clients/client-1'),{createdBy:'member'}));
  await assertFails(setDoc(doc(managerDb,'documents/public-file'),{name:'Contract',category:'contract',storageRef:'https://mts-angola.com/public_html/file.pdf',visibility:'internal',createdBy:'manager',createdAt:serverTimestamp()}));
  await assertFails(setDoc(doc(managerDb,'documents/extra-field'),{name:'Contract',category:'contract',storageRef:'private://contract-1',visibility:'internal',createdBy:'manager',createdAt:serverTimestamp(),unexpected:'no'}));
  await assertSucceeds(setDoc(doc(managerDb,'documents/private-file'),{name:'Contract',category:'contract',storageRef:'private://contract-1',visibility:'internal',createdBy:'manager',createdAt:serverTimestamp()}));
  await assertFails(updateDoc(doc(managerDb,'documents/private-file'),{visibility:'restricted'}));
  await assertSucceeds(setDoc(doc(adminDb,'approvals/approval-1'),{entityType:'offer',entityId:'offer-approval',status:'draft',requestedBy:'admin',createdAt:serverTimestamp()}));
  await assertSucceeds(updateDoc(doc(managerDb,'approvals/approval-1'),{status:'manager_approved',managerApprovedBy:'manager',managerApprovedAt:serverTimestamp()}));
  await assertSucceeds(updateDoc(doc(adminDb,'approvals/approval-1'),{status:'approved',adminApprovedBy:'admin',adminApprovedAt:serverTimestamp()}));
  await assertSucceeds(setDoc(doc(managerDb,'approvals/approval-self'),{entityType:'project',entityId:'MTS-OPS-2026-0002',status:'draft',requestedBy:'manager',createdAt:serverTimestamp()}));
  await assertFails(updateDoc(doc(managerDb,'approvals/approval-self'),{status:'manager_approved',managerApprovedBy:'manager',managerApprovedAt:serverTimestamp()}));
});
