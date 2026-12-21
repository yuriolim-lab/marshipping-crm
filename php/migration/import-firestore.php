<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){fwrite(STDERR,"CLI only.\n");exit(2);}
$name=getenv('DB_NAME')?:'';$user=getenv('DB_USER')?:'';$password=getenv('DB_PASSWORD')?:'';$mode=getenv('CRM_MIGRATION_MODE')?:'';$confirmation=getenv('CRM_MIGRATION_CONFIRM')?:'';
$expectedConfirmation=$mode==='dry-run'?'DRY_RUN_STAGING':($mode==='apply'?'APPLY_STAGING_IMPORT':'');
if(getenv('CRM_MIGRATION_TARGET')!=='staging'||!in_array($mode,['dry-run','apply'],true)||$confirmation!==$expectedConfirmation||!preg_match('/^[A-Za-z0-9_]+_(staging|test)$/',$name)){
 fwrite(STDERR,"Blocked: explicitly select staging/test database, mode and confirmation token.\n");exit(2);
}
$dir=realpath($argv[1]??'');
if(!$dir||!is_file($dir.'/manifest.json')){fwrite(STDERR,"Export directory with manifest.json required.\n");exit(2);}
$manifest=json_decode((string)file_get_contents($dir.'/manifest.json'),true);
if(!is_array($manifest)||($manifest['format']??'')!=='ndjson-v1'||($manifest['source']??'')!=='Cloud Firestore'){fwrite(STDERR,"Unsupported export manifest.\n");exit(2);}
$db=new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',getenv('DB_HOST')?:'127.0.0.1',getenv('DB_PORT')?:'3306',$name),$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
function records(string $path): Generator {
 if(!is_file($path))throw new RuntimeException("Missing export file: ".basename($path));
 $h=fopen($path,'rb');if(!$h)throw new RuntimeException('Cannot read export file');
 try{while(($line=fgets($h))!==false){if(trim($line)==='')continue;$row=json_decode($line,true,512,JSON_THROW_ON_ERROR);if(!is_array($row)||!isset($row['id'])||!is_array($row['data']??null))throw new RuntimeException('Invalid NDJSON document record');yield $row;}}finally{fclose($h);}
}
function dt($v): ?string {if(!$v)return null;try{return (new DateTimeImmutable((string)$v))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');}catch(Throwable){return null;}}
function dateOnly($v): ?string {if(!$v)return null;try{return (new DateTimeImmutable((string)$v))->format('Y-m-d');}catch(Throwable){return null;}}
function statusValue($v,$allowed,$fallback){return in_array($v,$allowed,true)?$v:$fallback;}
$counts=['users'=>0,'projects'=>0,'tasks'=>0,'reports'=>0,'auditLogs'=>0];$uidMap=[];$projectMap=[];$taskMap=[];$taskSource=[];
$db->beginTransaction();
try{
 $firstUser=null;
 foreach(records($dir.'/users.ndjson') as $r){
  $d=$r['data'];$uid=(string)($d['uid']??$r['id']);$email=strtolower(trim((string)($d['email']??'')));$display=trim((string)($d['name']??$email));
  if($uid===''||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Invalid Firebase user record: '.$r['id']);
  $role=statusValue($d['role']??'member',['admin','manager','member'],'member');
  $q=$db->prepare('INSERT INTO users(firebase_uid,name,email,password_hash,must_change_password,role,active,created_at) VALUES(?,?,?,NULL,1,?,0,COALESCE(?,NOW())) ON DUPLICATE KEY UPDATE name=VALUES(name),email=VALUES(email),role=VALUES(role)');
  $q->execute([$uid,$display?:$email,$email,$role,dt($d['createdAt']??null)]);
  $q=$db->prepare('SELECT id FROM users WHERE firebase_uid=?');$q->execute([$uid]);$id=(int)$q->fetchColumn();$uidMap[$uid]=$id;$firstUser??=$id;$counts['users']++;
 }
 if(!$firstUser)throw new RuntimeException('No valid Firebase users found; import stopped.');
 $seq=[];
 foreach(records($dir.'/projects.ndjson') as $r){
  $d=$r['data'];$created=(string)($d['createdBy']??'');$creator=$uidMap[$created]??$firstUser;$year=(int)(substr((string)($d['startDate']??$d['createdAt']??date('Y')),0,4));if($year<2000||$year>2100)$year=(int)date('Y');
  $rawCode=strtoupper(trim((string)($d['code']??'')));$legacyReference=trim((string)($d['code']??''))?:null;$type='OPS';$code='';$sequenceNo=0;
  if(preg_match('/^MTS-([A-Z]+)-(20[0-9]{2})-([0-9]{1,8})$/',$rawCode,$m)){$type=$m[1];$year=(int)$m[2];$sequenceNo=(int)$m[3];$code=sprintf('MTS-%s-%d-%04d',$type,$year,$sequenceNo);$legacyReference=null;$seq[$type.':'.$year]=max($seq[$type.':'.$year]??0,$sequenceNo);}
  else{$key=$type.':'.$year;$seq[$key]=($seq[$key]??0)+1;$sequenceNo=$seq[$key];$code=sprintf('MTS-LEGACY-%d-%04d',$year,$sequenceNo);}
  $state=statusValue($d['status']??'active',['active','paused','completed','draft','rejected'],'active');
  $q=$db->prepare("INSERT INTO projects(code,type,year,sequence_no,name,firebase_id,legacy_reference,description,status,approval_status,owner_id,created_by,start_date,due_date,created_at) VALUES(?,?,?,?,?,?,?,?,?,'approved',?,?,?,?,COALESCE(?,NOW())) ON DUPLICATE KEY UPDATE name=VALUES(name),legacy_reference=VALUES(legacy_reference),description=VALUES(description),status=VALUES(status)");
  $q->execute([$code,$type,$year,$sequenceNo,trim((string)($d['name']??'Projecto importado'))?:'Projecto importado',$r['id'],$legacyReference,trim((string)($d['description']??''))?:null,$state,$uidMap[$created]??$creator,$creator,dateOnly($d['startDate']??null),dateOnly($d['dueDate']??null),dt($d['createdAt']??null)]);
  $q=$db->prepare('SELECT id FROM projects WHERE firebase_id=?');$q->execute([$r['id']]);$projectMap[$r['id']]=(int)$q->fetchColumn();$counts['projects']++;
 }
 foreach(records($dir.'/tasks.ndjson') as $r){
  $d=$r['data'];$pid=$projectMap[(string)($d['projectId']??'')]??null;if(!$pid)throw new RuntimeException('Task references a missing Firebase project: '.$r['id']);
  $creator=$uidMap[(string)($d['createdBy']??'')]??$firstUser;$assignee=$uidMap[(string)($d['assigneeId']??'')]??null;
  $state=(string)($d['status']??'pending');if($state==='progress')$state='in_progress';if($state==='rejected')$state='in_progress';
  $state=statusValue($state,['pending','accepted','in_progress','submitted','completed'],'pending');
  $validatedBy=$uidMap[(string)($d['validatedBy']??'')]??null;$progress=max(0,min(100,(int)($d['progress']??0)));$quality=isset($d['qualityScore'])?(float)$d['qualityScore']:null;$taskSource[$r['id']]=$d;
  $q=$db->prepare('INSERT INTO tasks(project_id,title,firebase_id,description,assignee_id,created_by,status,priority,estimated_hours,progress_pct,quality_score,validated_by,validated_at,return_reason,due_date,accepted_at,started_at,submitted_at,completed_at,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,COALESCE(?,NOW())) ON DUPLICATE KEY UPDATE title=VALUES(title),description=VALUES(description),status=VALUES(status),assignee_id=VALUES(assignee_id),estimated_hours=VALUES(estimated_hours),progress_pct=VALUES(progress_pct),quality_score=VALUES(quality_score),validated_by=VALUES(validated_by),validated_at=VALUES(validated_at),return_reason=VALUES(return_reason)');
  $q->execute([$pid,trim((string)($d['title']??'Tarefa importada'))?:'Tarefa importada',$r['id'],trim((string)($d['description']??''))?:null,$assignee,$creator,$state,statusValue($d['priority']??'normal',['low','normal','high','urgent'],'normal'),isset($d['estimatedHours'])?(float)$d['estimatedHours']:null,$progress,$quality,$validatedBy,dt($d['validatedAt']??null),trim((string)($d['returnReason']??''))?:null,dateOnly($d['dueDate']??null),dt($d['acceptedAt']??null),dt($d['startedAt']??null),dt($d['submittedAt']??null),dt($d['completedAt']??null),dt($d['createdAt']??null)]);
  $q=$db->prepare('SELECT id FROM tasks WHERE firebase_id=?');$q->execute([$r['id']]);$taskMap[$r['id']]=(int)$q->fetchColumn();$counts['tasks']++;
 }
 foreach(records($dir.'/reports.ndjson') as $r){
  $d=$r['data'];$tid=$taskMap[(string)($d['taskId']??'')]??null;$pid=$projectMap[(string)($d['projectId']??'')]??null;$uid=$uidMap[(string)($d['userId']??'')]??null;if(!$tid||!$pid||!$uid)throw new RuntimeException('Report has unresolved task, project or user reference: '.$r['id']);
  $body=trim((string)($d['summary']??''));if(!empty($d['blockers']))$body.="\n\nImpedimentos: ".$d['blockers'];if(!empty($d['nextSteps']))$body.="\n\nPróximos passos: ".$d['nextSteps'];if($body==='')$body='Relatório importado do Firebase.';
  $taskDoc=$taskSource[(string)($d['taskId']??'')]??[];$reviewDefault=($taskDoc['status']??'')==='completed'?'approved':((($taskDoc['status']??'')==='rejected')?'returned':'pending');$review=statusValue($d['reviewStatus']??$reviewDefault,['pending','approved','returned'],'pending');$reviewer=$uidMap[(string)($taskDoc['validatedBy']??'')]??null;$reviewComment=trim((string)($taskDoc['returnReason']??''))?:null;$reportProgress=max(0,min(100,(int)($d['progress']??$taskDoc['progress']??0)));
  $q=$db->prepare('INSERT INTO task_reports(task_id,firebase_id,project_id,user_id,task_title,body,progress_pct,hours,review_status,reviewed_by,review_comment,submitted_at,reviewed_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE task_title=VALUES(task_title),body=VALUES(body),progress_pct=VALUES(progress_pct),hours=VALUES(hours),review_status=VALUES(review_status),reviewed_by=VALUES(reviewed_by),review_comment=VALUES(review_comment),reviewed_at=VALUES(reviewed_at)');
  $q->execute([$tid,$r['id'],$pid,$uid,trim((string)($d['taskTitle']??$taskDoc['title']??''))?:null,$body,$reportProgress,isset($d['actualHours'])?(float)$d['actualHours']:null,$review,$reviewer,$reviewComment,dt($d['createdAt']??null)??gmdate('Y-m-d H:i:s'),$reviewer?dt($taskDoc['validatedAt']??null):null]);$counts['reports']++;
 }
 foreach(records($dir.'/auditLogs.ndjson') as $r){
  $d=$r['data'];$actor=$uidMap[(string)($d['userId']??'')]??null;$payload=['description'=>(string)($d['description']??'')];
  $q=$db->prepare("INSERT INTO audit_logs(event_type,firebase_id,actor_id,actor_role,target_type,target_id,after_json,created_at) VALUES(?,?,?,NULL,'legacy',?,?,COALESCE(?,NOW())) ON DUPLICATE KEY UPDATE after_json=VALUES(after_json)");
  $q->execute([substr((string)($d['type']??'legacy.event'),0,80),$r['id'],$actor,$r['id'],json_encode($payload,JSON_UNESCAPED_UNICODE),dt($d['createdAt']??null)]);$counts['auditLogs']++;
 }
 foreach($seq as $key=>$last){[$counterType,$counterYear]=explode(':',$key,2);$q=$db->prepare('INSERT INTO project_counters(type,year,last_number) VALUES(?,?,?) ON DUPLICATE KEY UPDATE last_number=GREATEST(last_number,VALUES(last_number))');$q->execute([$counterType,(int)$counterYear,$last]);}
 $expected=$manifest['collections']??[];
 foreach($counts as $collection=>$actual){if(isset($expected[$collection])&&(int)$expected[$collection]!==$actual)throw new RuntimeException('Collection count mismatch for '.$collection.': expected '.$expected[$collection].', processed '.$actual);}
 $authFile=$dir.'/auth-users.ndjson';if(!is_file($authFile))throw new RuntimeException('Firebase Authentication inventory file is missing.');
 $authCount=0;$authIds=[];$authEmails=[];
 foreach(file($authFile,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) as $line){
     $auth=json_decode($line,true,512,JSON_THROW_ON_ERROR);
     if(!empty($auth['uid'])){$authIds[(string)$auth['uid']]=true;$authEmails[(string)$auth['uid']]=strtolower((string)($auth['email']??''));}
     $authCount++;
 }
 if(isset($manifest['authUsers'])&&(int)$manifest['authUsers']!==$authCount)throw new RuntimeException('Firebase Authentication inventory count mismatch.');
 $profileUids=[];$emailMismatches=[];
 foreach(records($dir.'/users.ndjson') as $profile){
     $uid=(string)($profile['data']['uid']??$profile['id']);$profileUids[$uid]=true;
     $profileEmail=strtolower((string)($profile['data']['email']??''));
     if(isset($authEmails[$uid])&&$authEmails[$uid]!==''&&$profileEmail!==$authEmails[$uid])$emailMismatches[]=['uid'=>$uid,'profile_email'=>$profileEmail,'auth_email'=>$authEmails[$uid]];
 }
 $profilesWithoutAuth=array_values(array_diff(array_keys($profileUids),array_keys($authIds)));
 $authWithoutProfile=array_values(array_diff(array_keys($authIds),array_keys($profileUids)));
 if($mode==='apply'&&($profilesWithoutAuth||$authWithoutProfile||$emailMismatches))throw new RuntimeException('Firebase Auth reconciliation has unresolved identity mismatches; apply blocked.');
 $targetCounts=[];foreach(['users'=>['users','firebase_uid'],'projects'=>['projects','firebase_id'],'tasks'=>['tasks','firebase_id'],'reports'=>['task_reports','firebase_id'],'auditLogs'=>['audit_logs','firebase_id']] as $label=>[$table,$column]){$targetCounts[$label]=(int)$db->query("SELECT COUNT(*) FROM $table WHERE $column IS NOT NULL")->fetchColumn();if($targetCounts[$label]!==$counts[$label])throw new RuntimeException('Target reconciliation mismatch for '.$label.': expected '.$counts[$label].', found '.$targetCounts[$label]);}
 if($mode==='dry-run'){$db->rollBack();}else{$db->commit();}
} catch(Throwable $e){if($db->inTransaction())$db->rollBack();fwrite(STDERR,"Migration failed: ".$e->getMessage()."\n");exit(1);}
$result=['target_database'=>$name,'mode'=>$mode,'processed_counts'=>$counts,'target_counts'=>$targetCounts,'completed_at'=>gmdate('c'),'auth_reconciliation'=>['authentication_accounts'=>$authCount,'firestore_profiles'=>count($profileUids),'profiles_without_auth'=>$profilesWithoutAuth,'auth_accounts_without_profile'=>$authWithoutProfile,'email_mismatches'=>$emailMismatches],'notes'=>['Imported Firebase users are intentionally inactive with no password hash until an administrator issues new temporary credentials.','Legacy projects are marked approved to preserve existing operational continuity; confirm this policy before staging sign-off.','Firestore document IDs are stored in firebase_id columns for idempotent re-runs.']];
if($mode==='dry-run')$result['result']='dry-run completed; transaction rolled back';
else $result['result']='staging import committed';
file_put_contents($dir.'/mariadb-import-result.json',json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n",LOCK_EX);
echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
