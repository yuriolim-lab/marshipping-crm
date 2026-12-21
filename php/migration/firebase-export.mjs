import { applicationDefault, initializeApp } from 'firebase-admin/app';
import { getFirestore } from 'firebase-admin/firestore';
import { createWriteStream } from 'node:fs';
import { mkdir, writeFile } from 'node:fs/promises';
import { resolve, join } from 'node:path';

const projectId=process.env.FIREBASE_PROJECT_ID;
const output=resolve(process.argv[2]||'./firebase-export');
if(!projectId||!process.env.GOOGLE_APPLICATION_CREDENTIALS){
  throw new Error('Set FIREBASE_PROJECT_ID and GOOGLE_APPLICATION_CREDENTIALS to a local Firebase Admin service-account file.');
}
await mkdir(output,{recursive:true,mode:0o700});
initializeApp({credential:applicationDefault(),projectId});
const db=getFirestore();
const collections=['users','projects','tasks','reports','auditLogs'];
const counts={};
function clean(v){
  if(v===null||v===undefined)return null;
  if(typeof v?.toDate==='function')return v.toDate().toISOString();
  if(v instanceof Date)return v.toISOString();
  if(Buffer.isBuffer(v))return {__type:'base64',value:v.toString('base64')};
  if(Array.isArray(v))return v.map(clean);
  if(typeof v==='object'){
    if(typeof v.path==='string'&&v.constructor?.name==='DocumentReference')return {__type:'documentReference',path:v.path};
    return Object.fromEntries(Object.entries(v).map(([k,x])=>[k,clean(x)]));
  }
  return v;
}
for(const name of collections){
  const stream=createWriteStream(join(output,name+'.ndjson'),{flags:'w',mode:0o600});
  let count=0;
  for await(const doc of db.collection(name).stream()){
    const record={id:doc.id,data:clean(doc.data())};
    if(!stream.write(JSON.stringify(record)+'\n'))await new Promise((resolve,reject)=>{stream.once('drain',resolve);stream.once('error',reject);});
    count++;
  }
  await new Promise((resolve,reject)=>{stream.end(resolve);stream.once('error',reject);});
  counts[name]=count;
}
const manifest={source:'Cloud Firestore',projectId,exportedAt:new Date().toISOString(),collections:counts,format:'ndjson-v1',authUsers:'separate Firebase Authentication export; passwords are not migrated'};
await writeFile(join(output,'manifest.json'),JSON.stringify(manifest,null,2)+'\n',{mode:0o600});
console.log(JSON.stringify(manifest,null,2));
