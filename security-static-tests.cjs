const fs = require('fs');
const app = fs.readFileSync(process.argv[2], 'utf8');
const rules = fs.readFileSync(process.argv[3], 'utf8');
const checks = [
 ['registration creates pending account', /role:'member',active:false/.test(app)],
 ['registration signs out after request', /await signOut\(auth\);state\.registering=false/.test(app)],
 ['auth observer does not auto-create profile', !/if\(!snap\.exists\(\)\)\{await setDoc/.test(app)],
 ['missing profile is rejected', /Perfil de acesso não encontrado/.test(app)],
 ['inactive profile is rejected', /state\.profile\.active!==true/.test(app)],
 ['Firestore creation requires inactive member', /request\.resource\.data\.role == 'member'[\s\S]*request\.resource\.data\.active == false/.test(rules)],
 ['only admins can change access and roles', /allow update: if admin\(\)/.test(rules)],
 ['self update limited to name', /affectedKeys\(\)\.hasOnly\(\['name'\]\)/.test(rules)],
 ['audit logs cannot be edited or deleted', /allow update, delete: if false/.test(rules)],
 ['reports tied to assigned task', /\.data\.assigneeId == request\.auth\.uid/.test(rules)],
 ['emulator connections require explicit local demo mode', /new URLSearchParams\(location\.search\)[\s\S]*?firebaseConfig\.projectId === 'demo-marshipping-crm'[\s\S]*?connectAuthEmulator[\s\S]*?connectFirestoreEmulator/.test(app)],
 ['admin role changes are audited', /user_role_changed/.test(app)],
 ['project deletion is audited', /project_deleted/.test(app)],
 ['report and task submission use one atomic batch', /const batch=writeBatch\(db\)[\s\S]*?batch\.set\(reportRef[\s\S]*?batch\.update\(doc\(db,'tasks',t\.id\)/.test(app)]
];
for (const [name, ok] of checks) console.log((ok?'PASS':'FAIL')+' '+name);
if (checks.some(x=>!x[1])) process.exit(1);
