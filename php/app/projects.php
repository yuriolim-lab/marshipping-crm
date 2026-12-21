<?php
declare(strict_types=1);

function crm_list_projects(PDO $db, array $user): array {
    if ($user['role'] === 'member') {
        $stmt = $db->prepare('SELECT p.code,p.type,p.name,p.status,p.approval_status,p.start_date,p.due_date,p.created_at FROM projects p LEFT JOIN tasks t ON t.project_id=p.id WHERE p.owner_id=? OR t.assignee_id=? GROUP BY p.id ORDER BY p.created_at DESC LIMIT 200');
        $stmt->execute([$user['id'], $user['id']]);
    } else {
        $stmt = $db->query('SELECT code,type,name,status,approval_status,start_date,due_date,created_at FROM projects ORDER BY created_at DESC LIMIT 500');
    }
    return $stmt->fetchAll();
}

function crm_create_project(PDO $db, array $user, array $input): array {
    if (!in_array($user['role'], ['admin','manager'], true)) crm_json(403, ['error'=>'forbidden']);
    $type = strtoupper(trim((string)($input['type'] ?? '')));
    $allowed = ['OPS','BUY','SELL','BUNKER','OFFSHORE','MARITIME'];
    $name = trim((string)($input['name'] ?? ''));
    if (!in_array($type, $allowed, true) || $name === '' || mb_strlen($name) > 200) {
        crm_json(422, ['error'=>'invalid_project_fields']);
    }
    $year = (int)date('Y');
    $db->beginTransaction();
    try {
        $db->prepare('INSERT INTO project_counters (type, year, last_number) VALUES (?, ?, 0) ON DUPLICATE KEY UPDATE type=VALUES(type)')->execute([$type,$year]);
        $counter = $db->prepare('SELECT last_number FROM project_counters WHERE type=? AND year=? FOR UPDATE');
        $counter->execute([$type,$year]);
        $sequence = (int)$counter->fetchColumn() + 1;
        $db->prepare('UPDATE project_counters SET last_number=? WHERE type=? AND year=?')->execute([$sequence,$type,$year]);
        $code = sprintf('MTS-%s-%d-%04d', $type, $year, $sequence);
        $stmt = $db->prepare('INSERT INTO projects (code,type,year,sequence_no,name,client_id,description,status,approval_status,owner_id,created_by,start_date,due_date) VALUES (?,?,?,?,?,?,?,\'draft\',\'draft\',?,?,?,?)');
        $stmt->execute([
            $code,$type,$year,$sequence,$name,
            !empty($input['client_id']) ? (int)$input['client_id'] : null,
            trim((string)($input['description'] ?? '')),
            !empty($input['owner_id']) ? (int)$input['owner_id'] : $user['id'],
            $user['id'],
            !empty($input['start_date']) ? $input['start_date'] : null,
            !empty($input['due_date']) ? $input['due_date'] : null,
        ]);
        $id = (int)$db->lastInsertId();
        crm_audit($db,$user,'project.created','project',(string)$id,$id,['code'=>$code,'type'=>$type,'name'=>$name]);
        $db->commit();
        return ['id'=>$id,'code'=>$code,'status'=>'draft','approval_status'=>'draft'];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function crm_decide_project(PDO $db, array $user, int $id, string $decision, string $comment=''): array {
    if (!in_array($decision,['approve','reject'],true)) crm_json(422,['error'=>'invalid_decision']);
    $db->beginTransaction();
    try {
        $q=$db->prepare('SELECT id,created_by,approval_status FROM projects WHERE id=? FOR UPDATE');
        $q->execute([$id]); $project=$q->fetch();
        if (!$project) { $db->rollBack(); crm_json(404,['error'=>'project_not_found']); }
        $state=$project['approval_status'];
        if ($decision==='approve' && $state==='draft' && $user['role']==='manager' && (int)$project['created_by']!==(int)$user['id']) {
            $db->prepare("UPDATE projects SET approval_status='manager_approved' WHERE id=?")->execute([$id]);
            $stage=1;
        } elseif ($decision==='approve' && $state==='manager_approved' && $user['role']==='admin' && (int)$project['created_by']!==(int)$user['id']) {
            $db->prepare("UPDATE projects SET approval_status='approved',status='active' WHERE id=?")->execute([$id]);
            $stage=2;
        } elseif ($decision==='reject' && in_array($user['role'],['admin','manager'],true) && $state!=='approved') {
            $db->prepare("UPDATE projects SET approval_status='rejected',status='rejected' WHERE id=?")->execute([$id]);
            $stage=0;
        } else {
            $db->rollBack(); crm_json(409,['error'=>'approval_transition_not_allowed']);
        }
        $db->prepare('INSERT INTO approvals (entity_type,entity_id,stage,requested_by,assigned_to,status,decision,comment,decided_at) VALUES (?,?,?,?,?,?,?,?,NOW())')
            ->execute(['project',$id,$stage,(int)$project['created_by'],(int)$user['id'],'decided',$decision,$comment]);
        crm_audit($db,$user,'project.approval.'.$decision,'project',(string)$id,$id,['stage'=>$stage,'comment'=>$comment]);
        $db->commit();
        return ['id'=>$id,'approval_status'=>$decision==='reject'?'rejected':($stage===1?'manager_approved':'approved')];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
