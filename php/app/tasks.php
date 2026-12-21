<?php
declare(strict_types=1);

function crm_list_tasks(PDO $db,array $user): array {
    if($user['role']==='member'){
        $s=$db->prepare('SELECT t.id,t.project_id,p.code project_code,t.title,t.description,t.status,t.priority,t.due_date,t.assignee_id FROM tasks t JOIN projects p ON p.id=t.project_id WHERE t.assignee_id=? ORDER BY t.due_date IS NULL,t.due_date LIMIT 300');
        $s->execute([$user['id']]);
    }else{
        $s=$db->query('SELECT t.id,t.project_id,p.code project_code,t.title,t.description,t.status,t.priority,t.due_date,t.assignee_id FROM tasks t JOIN projects p ON p.id=t.project_id ORDER BY t.created_at DESC LIMIT 500');
    }
    return $s->fetchAll();
}

function crm_create_task(PDO $db,array $user,array $input): array {
    crm_require_role(['admin','manager']);
    $projectId=(int)($input['project_id']??0);$title=trim((string)($input['title']??''));
    if($projectId<1||$title===''||mb_strlen($title)>200)crm_json(422,['error'=>'invalid_task_fields']);
    $p=$db->prepare("SELECT id FROM projects WHERE id=? AND approval_status='approved'");$p->execute([$projectId]);
    if(!$p->fetchColumn())crm_json(409,['error'=>'project_must_be_approved']);
    $assignee=!empty($input['assignee_id'])?(int)$input['assignee_id']:null;
    if($assignee!==null){$u=$db->prepare('SELECT id FROM users WHERE id=? AND active=1');$u->execute([$assignee]);if(!$u->fetchColumn())crm_json(422,['error'=>'invalid_assignee']);}
    $priority=in_array(($input['priority']??''),['low','normal','high','urgent'],true)?$input['priority']:'normal';
    $due=trim((string)($input['due_date']??''))?:null;
    if($due!==null&&!preg_match('/^\d{4}-\d{2}-\d{2}$/',$due))crm_json(422,['error'=>'invalid_due_date']);
    $s=$db->prepare("INSERT INTO tasks(project_id,title,description,assignee_id,created_by,status,priority,due_date) VALUES(?,?,?,?,?,'pending',?,?)");
    $s->execute([$projectId,$title,trim((string)($input['description']??''))?:null,$assignee,$user['id'],$priority,$due]);
    $id=(int)$db->lastInsertId();crm_audit($db,$user,'task.created','task',(string)$id,$projectId,['title'=>$title,'assignee_id'=>$assignee]);if($assignee!==null)crm_notify_user($db,$assignee,'task_assigned','Nova tarefa atribuída','Foi-lhe atribuída uma nova tarefa.','task',$id);
    return ['id'=>$id,'status'=>'pending'];
}

function crm_task_transition(PDO $db,array $user,int $id,string $action,array $input): array {
    $db->beginTransaction();
    try{
        $q=$db->prepare('SELECT id,project_id,assignee_id,created_by,status FROM tasks WHERE id=? FOR UPDATE');
        $q->execute([$id]);$task=$q->fetch();
        if(!$task){$db->rollBack();crm_json(404,['error'=>'task_not_found']);}
        $isOwner=(int)$task['assignee_id']===(int)$user['id'];$next=null;$column=null;
        if($action==='accept'&&$isOwner&&$task['status']==='pending'){$next='accepted';$column='accepted_at';}
        elseif($action==='start'&&$isOwner&&$task['status']==='accepted'){$next='in_progress';$column='started_at';}
        elseif($action==='submit'&&$isOwner&&$task['status']==='in_progress'){
            $body=trim((string)($input['report']??''));if($body===''){$db->rollBack();crm_json(422,['error'=>'report_required']);}
            $hours=isset($input['hours'])?(float)$input['hours']:null;
            if($hours!==null&&($hours<0||$hours>1000)){$db->rollBack();crm_json(422,['error'=>'invalid_hours']);}
            $db->prepare("UPDATE tasks SET status='submitted',submitted_at=NOW() WHERE id=?")->execute([$id]);
            $db->prepare('INSERT INTO task_reports(task_id,project_id,user_id,body,hours) VALUES(?,?,?,?,?)')->execute([$id,$task['project_id'],$user['id'],$body,$hours]);
            crm_audit($db,$user,'task.report.submitted','task',(string)$id,(int)$task['project_id'],['status'=>'submitted']);crm_notify_roles($db,['manager'],'task_report_review','Relatório para validação','Um colaborador submeteu um relatório de tarefa.','task',$id);
            $db->commit();return ['id'=>$id,'status'=>'submitted'];
        }elseif($action==='review'&&in_array($user['role'],['manager','admin'],true)&&$task['status']==='submitted'){
            $decision=$input['decision']??'';
            if(!in_array($decision,['approve','return'],true)){$db->rollBack();crm_json(422,['error'=>'invalid_review_decision']);}
            $pending=$db->prepare("SELECT id FROM task_reports WHERE task_id=? AND review_status='pending' ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $pending->execute([$id]);$reportId=$pending->fetchColumn();
            if(!$reportId){$db->rollBack();crm_json(409,['error'=>'pending_report_not_found']);}
            $db->prepare('UPDATE task_reports SET review_status=?,reviewed_by=?,review_comment=?,reviewed_at=NOW() WHERE id=?')
                ->execute([$decision==='approve'?'approved':'returned',$user['id'],trim((string)($input['comment']??''))?:null,$reportId]);
            $next=$decision==='approve'?'completed':'in_progress';$column=$decision==='approve'?'completed_at':null;
        }else{$db->rollBack();crm_json(409,['error'=>'task_transition_not_allowed']);}
        if($column!==null)$db->prepare("UPDATE tasks SET status=?,{$column}=NOW() WHERE id=?")->execute([$next,$id]);
        else $db->prepare('UPDATE tasks SET status=? WHERE id=?')->execute([$next,$id]);
        crm_audit($db,$user,'task.'.$action,'task',(string)$id,(int)$task['project_id'],['status'=>$next]);if($action==='review')crm_notify_user($db,(int)$task['assignee_id'],'task_report_reviewed','Relatório revisto','A gestão reviu o relatório da sua tarefa.','task',$id);
        $db->commit();return ['id'=>$id,'status'=>$next];
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
