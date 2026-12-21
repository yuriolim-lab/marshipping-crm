<?php
declare(strict_types=1);

function crm_list_tasks(PDO $db, array $user): array {
    if ($user['role']==='member') {
        $stmt=$db->prepare('SELECT t.id,t.project_id,p.code project_code,t.title,t.description,t.status,t.priority,t.due_date,t.assignee_id FROM tasks t JOIN projects p ON p.id=t.project_id WHERE t.assignee_id=? ORDER BY t.due_date IS NULL,t.due_date LIMIT 300');
        $stmt->execute([$user['id']]);
    } else {
        $stmt=$db->query('SELECT t.id,t.project_id,p.code project_code,t.title,t.description,t.status,t.priority,t.due_date,t.assignee_id FROM tasks t JOIN projects p ON p.id=t.project_id ORDER BY t.created_at DESC LIMIT 500');
    }
    return $stmt->fetchAll();
}

function crm_create_task(PDO $db,array $user,array $input): array {
    if (!in_array($user['role'],['admin','manager'],true)) crm_json(403,['error'=>'forbidden']);
    $projectId=(int)($input['project_id']??0);
    $title=trim((string)($input['title']??''));
    if ($projectId<1 || $title==='' || mb_strlen($title)>200) crm_json(422,['error'=>'invalid_task_fields']);
    $p=$db->prepare("SELECT id FROM projects WHERE id=? AND approval_status='approved'");
    $p->execute([$projectId]);
    if (!$p->fetchColumn()) crm_json(409,['error'=>'project_must_be_approved']);
    $assignee=!empty($input['assignee_id'])?(int)$input['assignee_id']:null;
    if ($assignee!==null) {
        $u=$db->prepare('SELECT id FROM users WHERE id=? AND active=1');
        $u->execute([$assignee]);
        if (!$u->fetchColumn()) crm_json(422,['error'=>'invalid_assignee']);
    }
    $stmt=$db->prepare('INSERT INTO tasks (project_id,title,description,assignee_id,created_by,status,priority,due_date) VALUES (?,?,?,?,?,\'pending\',?,?)');
    $stmt->execute([$projectId,$title,trim((string)($input['description']??'')),$assignee,$user['id'],in_array(($input['priority']??''),['low','normal','high','urgent'],true)?$input['priority']:'normal',!empty($input['due_date'])?$input['due_date']:null]);
    $id=(int)$db->lastInsertId();
    crm_audit($db,$user,'task.created','task',(string)$id,$projectId,['title'=>$title,'assignee_id'=>$assignee]);
    return ['id'=>$id,'status'=>'pending'];
}

function crm_task_transition(PDO $db,array $user,int $id,string $action,array $input): array {
    $q=$db->prepare('SELECT id,project_id,assignee_id,status FROM tasks WHERE id=?');
    $q->execute([$id]); $task=$q->fetch();
    if (!$task) crm_json(404,['error'=>'task_not_found']);
    $isOwner=(int)$task['assignee_id']===(int)$user['id'];
    $next=null; $timeColumn=null;
    if ($action==='accept' && $isOwner && $task['status']==='pending') {$next='accepted';$timeColumn='accepted_at';}
    elseif ($action==='start' && $isOwner && $task['status']==='accepted') {$next='in_progress';$timeColumn='started_at';}
    elseif ($action==='submit' && $isOwner && $task['status']==='in_progress') {
        $body=trim((string)($input['report']??''));
        if ($body==='') crm_json(422,['error'=>'report_required']);
        $db->beginTransaction();
        $db->prepare("UPDATE tasks SET status='submitted',submitted_at=NOW() WHERE id=?")->execute([$id]);
        $db->prepare("INSERT INTO task_reports (task_id,project_id,user_id,body,hours) VALUES (?,?,?,?,?)")->execute([$id,$task['project_id'],$user['id'],$body,isset($input['hours'])?(float)$input['hours']:null]);
        crm_audit($db,$user,'task.report.submitted','task',(string)$id,(int)$task['project_id']);
        $db->commit();
        return ['id'=>$id,'status'=>'submitted'];
    } elseif ($action==='review' && in_array($user['role'],['manager','admin'],true) && $task['status']==='submitted') {
        $decision=$input['decision']??'';
        if (!in_array($decision,['approve','return'],true)) crm_json(422,['error'=>'invalid_review_decision']);
        $next=$decision==='approve'?'completed':'in_progress';
        $timeColumn=$decision==='approve'?'completed_at':null;
        $db->prepare("UPDATE task_reports SET review_status=?,reviewed_by=?,reviewed_at=NOW() WHERE task_id=? AND review_status='pending' ORDER BY id DESC LIMIT 1")
            ->execute([$decision==='approve'?'approved':'returned',$user['id'],$id]);
    } else crm_json(409,['error'=>'task_transition_not_allowed']);
    if ($timeColumn) $db->prepare("UPDATE tasks SET status=?,{$timeColumn}=NOW() WHERE id=?")->execute([$next,$id]);
    else $db->prepare('UPDATE tasks SET status=? WHERE id=?')->execute([$next,$id]);
    crm_audit($db,$user,'task.'.$action,'task',(string)$id,(int)$task['project_id'],['status'=>$next]);
    return ['id'=>$id,'status'=>$next];
}
