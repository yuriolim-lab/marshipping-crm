<?php
declare(strict_types=1);
function crm_list_projects(PDO $db,array $u): array {
 if($u['role']==='member') { $s=$db->prepare('SELECT p.id,p.code,p.type,p.name,p.status,p.approval_status,p.start_date,p.due_date,p.created_at FROM projects p WHERE p.owner_id=? OR EXISTS(SELECT 1 FROM tasks t WHERE t.project_id=p.id AND t.assignee_id=?) ORDER BY p.created_at DESC LIMIT 200'); $s->execute([$u['id'],$u['id']]); }
 else $s=$db->query('SELECT id,code,type,name,status,approval_status,start_date,due_date,created_at FROM projects ORDER BY created_at DESC LIMIT 500');
 return $s->fetchAll();
}
function crm_create_project(PDO $db,array $u,array $in): array {
 if(!in_array($u['role'],['admin','manager'],true)) crm_json(403,['error'=>'forbidden']);
 $type=strtoupper(trim((string)($in['type']??''))); $name=trim((string)($in['name']??''));
 if(!in_array($type,['OPS','BUY','SELL','BUNKER','OFFSHORE','MARITIME'],true)||$name===''||mb_strlen($name)>200) crm_json(422,['error'=>'invalid_project_fields']);
 $year=(int)date('Y'); $client=!empty($in['client_id'])?(int)$in['client_id']:null; $owner=!empty($in['owner_id'])?(int)$in['owner_id']:(int)$u['id'];
 if($client!==null){$q=$db->prepare("SELECT id FROM clients WHERE id=? AND status<>'deleted'");$q->execute([$client]);if(!$q->fetchColumn())crm_json(422,['error'=>'invalid_client']);}
 $q=$db->prepare('SELECT id FROM users WHERE id=? AND active=1');$q->execute([$owner]);if(!$q->fetchColumn())crm_json(422,['error'=>'invalid_owner']);
 $db->beginTransaction();
 try{
  $db->prepare('INSERT INTO project_counters(type,year,last_number) VALUES(?,?,0) ON DUPLICATE KEY UPDATE last_number=last_number')->execute([$type,$year]);
  $q=$db->prepare('SELECT last_number FROM project_counters WHERE type=? AND year=? FOR UPDATE');$q->execute([$type,$year]);$seq=(int)$q->fetchColumn()+1;
  $db->prepare('UPDATE project_counters SET last_number=? WHERE type=? AND year=?')->execute([$seq,$type,$year]);$code=sprintf('MTS-%s-%d-%04d',$type,$year,$seq);
  $q=$db->prepare("INSERT INTO projects(code,type,year,sequence_no,name,client_id,description,status,approval_status,owner_id,created_by,start_date,due_date) VALUES(?,?,?,?,?,?,?,'draft','draft',?,?,?,?)");
  $q->execute([$code,$type,$year,$seq,$name,$client,trim((string)($in['description']??'')),$owner,$u['id'],$in['start_date']??null,$in['due_date']??null]);
  $id=(int)$db->lastInsertId();crm_audit($db,$u,'project.created','project',(string)$id,$id,['code'=>$code,'name'=>$name]);crm_notify_roles($db,['manager'],'project_approval_required','Projecto para aprovação','Um projecto aguarda a primeira aprovação.','project',$id);$db->commit();return ['id'=>$id,'code'=>$code,'status'=>'draft','approval_status'=>'draft'];
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function crm_decide_project(PDO $db,array $u,int $id,string $decision,string $comment=''): array {
 if(!in_array($decision,['approve','reject'],true))crm_json(422,['error'=>'invalid_decision']);
 $db->beginTransaction();
 try{
  $q=$db->prepare('SELECT id,created_by,approval_status FROM projects WHERE id=? FOR UPDATE');$q->execute([$id]);$p=$q->fetch();
  if(!$p){$db->rollBack();crm_json(404,['error'=>'project_not_found']);}$state=$p['approval_status'];$stage=0;
  if($decision==='approve'&&$state==='draft'&&$u['role']==='manager'&&(int)$p['created_by']!==(int)$u['id']){
   $db->prepare("UPDATE projects SET approval_status='manager_approved' WHERE id=?")->execute([$id]);$stage=1;
  }elseif($decision==='approve'&&$state==='manager_approved'&&$u['role']==='admin'&&(int)$p['created_by']!==(int)$u['id']){
   $q=$db->prepare("SELECT assigned_to FROM approvals WHERE entity_type='project' AND entity_id=? AND stage=1 AND decision='approve' ORDER BY id DESC LIMIT 1");$q->execute([$id]);$prior=(int)$q->fetchColumn();
   if(!$prior||$prior===(int)$u['id']){$db->rollBack();crm_json(409,['error'=>'second_approver_must_be_different']);}
   $db->prepare("UPDATE projects SET approval_status='approved',status='active' WHERE id=?")->execute([$id]);$stage=2;
  }elseif($decision==='reject'&&in_array($u['role'],['admin','manager'],true)&&$state!=='approved'){
   $db->prepare("UPDATE projects SET approval_status='rejected',status='rejected' WHERE id=?")->execute([$id]);
  }else{$db->rollBack();crm_json(409,['error'=>'approval_transition_not_allowed']);}
  $db->prepare('INSERT INTO approvals(entity_type,entity_id,stage,requested_by,assigned_to,status,decision,comment,decided_at) VALUES(?,?,?,?,?,?,?,?,NOW())')->execute(['project',$id,$stage,$p['created_by'],$u['id'],'decided',$decision,$comment]);
  crm_audit($db,$u,'project.approval.'.$decision,'project',(string)$id,$id,['stage'=>$stage]);crm_notify_user($db,(int)$p['created_by'],'project_approval_update','Actualização de aprovação','Foi registada uma decisão sobre o seu projecto.','project',$id);if($stage===1)crm_notify_roles($db,['admin'],'project_approval_required','Projecto para aprovação final','Um projecto aguarda aprovação final.','project',$id);$db->commit();
  return ['id'=>$id,'approval_status'=>$decision==='reject'?'rejected':($stage===1?'manager_approved':'approved')];
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
