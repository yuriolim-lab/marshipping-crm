const fs = require('fs');
const app = fs.readFileSync(process.argv[2], 'utf8');
const rules = fs.readFileSync(process.argv[3], 'utf8');
const html = fs.readFileSync('index.html', 'utf8');
const checks = [
 ['registration is pending by default', /role:'member',active:false/.test(app)],
 ['registration signs out after request', /await signOut\(auth\);state\.registering=false/.test(app)],
 ['missing profiles are rejected', /if\(!snap\.exists\(\)\)/.test(app)],
 ['inactive profiles are rejected', /state\.profile\.active!==true/.test(app)],
 ['self registration cannot self-promote', /request\.resource\.data\.role == 'member'[\s\S]*request\.resource\.data\.active == false/.test(rules)],
 ['admin and manager permissions are distinguished', /function admin\(\)[\s\S]*me\(\)\.role == 'admin'/.test(rules)],
 ['self profile edits limited to name', /affectedKeys\(\)\.hasOnly\(\['name'\]\)/.test(rules)],
 ['audit history immutable', /allow update, delete: if false/.test(rules)],
 ['assigned task report enforcement', /\.data\.assigneeId == request\.auth\.uid/.test(rules)],
 ['emulator requires explicit demo mode', /firebaseConfig\.projectId === 'demo-marshipping-crm'[\s\S]*connectAuthEmulator[\s\S]*connectFirestoreEmulator/.test(app)],
 ['transactional project numbering implemented', /runTransaction\(db[\s\S]*lastNumber[\s\S]*projectCode/.test(app) && /existsAfter\([\s\S]*projects/.test(rules)],
 ['two-step approval requires distinct users', /manager_approved[\s\S]*managerApprovedBy != request\.auth\.uid[\s\S]*adminApprovedBy/.test(rules)],
 ['commercial collections are protected', /match \/clients\//.test(rules) && /match \/counterparties\//.test(rules) && /match \/products\//.test(rules) && /match \/opportunities\//.test(rules) && /match \/offers\//.test(rules)],
 ['private document metadata blocks public paths', /storageRef[\s\S]*public_html/.test(rules)],
 ['audit events are allowlisted', /project_manager_approved[\s\S]*project_admin_approved/.test(rules)],
 ['project code and audit commit in one transaction', /runTransaction\(db[\s\S]*tx\.set\(auditRef/.test(app)],
 ['commercial records and audit commit atomically', /const ref=doc\(collection\(db,coll\)\),batch=writeBatch\(db\)/.test(app)],
 ['commercial navigation exposes all six modules', ['clients','counterparties','products','opportunities','offers','compliance'].every(x=>html.includes('data-page=\"'+x+'\"'))],
 ['browser Firebase SDK matches tested dependency version', /firebasejs\/13\.5\.1\//.test(app)],
 ['document declares UTF-8', /<meta charset=\"utf-8\">/i.test(html)],
 ['commercial modules are restricted to managers in the UI and Firestore', /if\(isAdmin\(\)\)\['clients','counterparties','products','opportunities','offers','complianceRecords'\]/.test(app) && (rules.match(/match \/clients\/\{id\}[\s\S]*?allow read: if manager\(\)/) !== null)],
 ['commercial creates reject fields outside their contract', /keys\(\)\.hasOnly\(\['name','description','status','createdBy','createdByName','createdAt','updatedAt','product','stage','recordType','approvalStatus','managerApprovedBy','managerApprovedAt','adminApprovedBy','adminApprovedAt'\]\)/.test(rules)],
 ['offer and approval transitions are identity-bound', /request\.resource\.data\.managerApprovedBy != resource\.data\.createdBy/.test(rules) && /resource\.data\.requestedBy != request\.auth\.uid/.test(rules) && /request\.resource\.data\.diff\(resource\.data\)\.affectedKeys\(\)\.hasOnly\(\['name','description','status','product','stage','recordType','updatedAt'\]\)/.test(rules)],
 ['document metadata updates are disabled until a secure file service exists', /match \/documents\/\{id\}[\s\S]*?allow update: if false;/.test(rules)],
 ['commercial update provenance is immutable', /request\.resource\.data\.createdAt == resource\.data\.createdAt[\s\S]*affectedKeys\(\)\.hasOnly/.test(rules)],
 ['report, task and audit commit atomically', /batch\.set\(reportRef[\s\S]*batch\.update\(doc\(db,'tasks',t\.id\)[\s\S]*commitAudited\(batch,'report_submitted'/.test(app)]
];
for (const [name, ok] of checks) console.log((ok ? 'PASS ' : 'FAIL ') + name);
if (checks.some(x => !x[1])) process.exit(1);
