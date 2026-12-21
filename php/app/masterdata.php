<?php
declare(strict_types=1);

function crm_list_clients(PDO $db): array {
    return $db->query("SELECT id,legal_name,trading_name,country,tax_number,registration_number,status,created_at FROM clients WHERE status<>'deleted' ORDER BY legal_name LIMIT 500")->fetchAll();
}
function crm_create_client(PDO $db,array $user,array $in): array {
    crm_require_role(['admin','manager']);
    $name=trim((string)($in['legal_name']??''));
    if($name===''||mb_strlen($name)>200) crm_json(422,['error'=>'invalid_client_name']);
    $country=strtoupper(trim((string)($in['country']??'')));
    if($country!==''&&!preg_match('/^[A-Z]{2}$/',$country)) crm_json(422,['error'=>'invalid_country_code']);
    $s=$db->prepare('INSERT INTO clients(legal_name,trading_name,country,tax_number,registration_number,address,created_by) VALUES(?,?,?,?,?,?,?)');
    $s->execute([$name,trim((string)($in['trading_name']??''))?:null,$country?:null,trim((string)($in['tax_number']??''))?:null,trim((string)($in['registration_number']??''))?:null,trim((string)($in['address']??''))?:null,$user['id']]);
    $id=(int)$db->lastInsertId(); crm_audit($db,$user,'client.created','client',(string)$id,null,['legal_name'=>$name]);
    return ['id'=>$id,'legal_name'=>$name];
}
function crm_list_products(PDO $db): array {
    return $db->query('SELECT id,code,name,category,specification,unit,active,created_at FROM products ORDER BY name LIMIT 500')->fetchAll();
}
function crm_create_product(PDO $db,array $user,array $in): array {
    crm_require_role(['admin','manager']);
    $code=strtoupper(trim((string)($in['code']??''))); $name=trim((string)($in['name']??''));
    if(!preg_match('/^[A-Z0-9_-]{2,40}$/',$code)||$name===''||mb_strlen($name)>160) crm_json(422,['error'=>'invalid_product_fields']);
    $unit=strtoupper(trim((string)($in['unit']??'MT')));
    if(!preg_match('/^[A-Z0-9_-]{1,20}$/',$unit)) crm_json(422,['error'=>'invalid_product_unit']);
    $s=$db->prepare('INSERT INTO products(code,name,category,specification,unit,created_by) VALUES(?,?,?,?,?,?)');
    try{$s->execute([$code,$name,trim((string)($in['category']??''))?:null,trim((string)($in['specification']??''))?:null,$unit,$user['id']]);}
    catch(PDOException $e){if((string)$e->getCode()==='23000')crm_json(409,['error'=>'product_code_exists']);throw $e;}
    $id=(int)$db->lastInsertId();crm_audit($db,$user,'product.created','product',(string)$id,null,['code'=>$code,'name'=>$name]);
    return ['id'=>$id,'code'=>$code,'name'=>$name];
}
function crm_list_users(PDO $db): array {
    return $db->query('SELECT id,name,email,role,active,must_change_password,(password_hash IS NOT NULL) has_password,last_login_at,created_at FROM users ORDER BY name LIMIT 500')->fetchAll();
}
function crm_create_user(PDO $db,array $actor,array $in): array {
    crm_require_role(['admin']);
    $name=trim((string)($in['name']??''));$email=strtolower(trim((string)($in['email']??'')));
    $role=(string)($in['role']??'member');
    if($name===''||mb_strlen($name)>160||!filter_var($email,FILTER_VALIDATE_EMAIL)||!in_array($role,['admin','manager','member'],true))crm_json(422,['error'=>'invalid_user_fields']);
    $password=(string)($in['temporary_password']??'');
    if(strlen($password)<14||strlen($password)>200||!preg_match('/[A-Z]/',$password)||!preg_match('/[a-z]/',$password)||!preg_match('/[0-9]/',$password))crm_json(422,['error'=>'temporary_password_policy_failed']);
    $s=$db->prepare('INSERT INTO users(name,email,password_hash,must_change_password,role,active) VALUES(?,?,?,1,?,1)');
    try{$s->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT),$role]);}
    catch(PDOException $e){if((string)$e->getCode()==='23000')crm_json(409,['error'=>'email_already_exists']);throw $e;}
    $id=(int)$db->lastInsertId();crm_audit($db,$actor,'user.created','user',(string)$id,null,['email'=>$email,'role'=>$role]);
    return ['id'=>$id,'name'=>$name,'email'=>$email,'role'=>$role,'active'=>true];
}
function crm_set_user_active(PDO $db,array $actor,int $id,bool $active): array {
    crm_require_role(['admin']);
    if($id===(int)$actor['id']&&!$active)crm_json(409,['error'=>'cannot_deactivate_self']);
    $s=$db->prepare('SELECT id,role,active FROM users WHERE id=?');$s->execute([$id]);$target=$s->fetch();
    if(!$target)crm_json(404,['error'=>'user_not_found']);
    if($target['role']==='admin'&&$active===false){
        $count=(int)$db->query("SELECT COUNT(*) FROM users WHERE role='admin' AND active=1")->fetchColumn();
        if($count<=1)crm_json(409,['error'=>'cannot_deactivate_last_admin']);
    }
    $db->prepare('UPDATE users SET active=? WHERE id=?')->execute([$active?1:0,$id]);
    crm_audit($db,$actor,$active?'user.activated':'user.deactivated','user',(string)$id,null,['active'=>$active]);
    return ['id'=>$id,'active'=>$active];
}

<?php
declare(strict_types=1);

function crm_list_client_contacts(PDO $db,int $clientId): array {
    $q=$db->prepare('SELECT id,client_id,name,position,email,phone,is_primary,created_at FROM client_contacts WHERE client_id=? ORDER BY is_primary DESC,name');
    $q->execute([$clientId]);return $q->fetchAll();
}
function crm_create_client_contact(PDO $db,array $actor,int $clientId,array $in): array {
    crm_require_role(['admin','manager']);
    $q=$db->prepare("SELECT id FROM clients WHERE id=? AND status<>'deleted'");$q->execute([$clientId]);
    if(!$q->fetchColumn())crm_json(404,['error'=>'client_not_found']);
    $name=trim((string)($in['name']??''));$email=trim((string)($in['email']??''));$phone=trim((string)($in['phone']??''));
    if($name===''||mb_strlen($name)>160)crm_json(422,['error'=>'invalid_contact_name']);
    if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))crm_json(422,['error'=>'invalid_contact_email']);
    $primary=!empty($in['is_primary'])?1:0;
    $db->beginTransaction();
    try{
        if($primary)$db->prepare('UPDATE client_contacts SET is_primary=0 WHERE client_id=?')->execute([$clientId]);
        $q=$db->prepare('INSERT INTO client_contacts(client_id,name,position,email,phone,is_primary) VALUES(?,?,?,?,?,?)');
        $q->execute([$clientId,$name,trim((string)($in['position']??''))?:null,$email?:null,$phone?:null,$primary]);
        $id=(int)$db->lastInsertId();crm_audit($db,$actor,'client.contact.created','client_contact',(string)$id,null,['client_id'=>$clientId,'name'=>$name]);
        $db->commit();return ['id'=>$id,'client_id'=>$clientId,'name'=>$name];
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function crm_list_counterparties(PDO $db): array {
    return $db->query("SELECT id,legal_name,trading_name,country,registration_number,email,phone,address,status,created_at FROM counterparties WHERE status<>'deleted' ORDER BY legal_name LIMIT 500")->fetchAll();
}
function crm_create_counterparty(PDO $db,array $actor,array $in): array {
    crm_require_role(['admin','manager']);
    $name=trim((string)($in['legal_name']??''));$country=strtoupper(trim((string)($in['country']??'')));
    if($name===''||mb_strlen($name)>200)crm_json(422,['error'=>'invalid_counterparty_name']);
    if($country!==''&&!preg_match('/^[A-Z]{2}$/',$country))crm_json(422,['error'=>'invalid_country_code']);
    $email=trim((string)($in['email']??''));if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))crm_json(422,['error'=>'invalid_counterparty_email']);
    $q=$db->prepare('INSERT INTO counterparties(legal_name,trading_name,country,registration_number,email,phone,address,created_by) VALUES(?,?,?,?,?,?,?,?)');
    $q->execute([$name,trim((string)($in['trading_name']??''))?:null,$country?:null,trim((string)($in['registration_number']??''))?:null,$email?:null,trim((string)($in['phone']??''))?:null,trim((string)($in['address']??''))?:null,$actor['id']]);
    $id=(int)$db->lastInsertId();crm_audit($db,$actor,'counterparty.created','counterparty',(string)$id,null,['legal_name'=>$name]);
    return ['id'=>$id,'legal_name'=>$name];
}
function crm_link_opportunity_counterparty(PDO $db,array $actor,int $opportunityId,int $counterpartyId): array {
    $q=$db->prepare('SELECT id,owner_id,created_by FROM opportunities WHERE id=?');$q->execute([$opportunityId]);$o=$q->fetch();
    if(!$o)crm_json(404,['error'=>'opportunity_not_found']);
    if($actor['role']==='member'&&(int)$o['owner_id']!==(int)$actor['id']&&(int)$o['created_by']!==(int)$actor['id'])crm_json(403,['error'=>'forbidden']);
    $q=$db->prepare("SELECT id FROM counterparties WHERE id=? AND status<>'deleted'");$q->execute([$counterpartyId]);
    if(!$q->fetchColumn())crm_json(404,['error'=>'counterparty_not_found']);
    $q=$db->prepare('INSERT IGNORE INTO opportunity_counterparties(opportunity_id,counterparty_id) VALUES(?,?)');$q->execute([$opportunityId,$counterpartyId]);
    crm_audit($db,$actor,'opportunity.counterparty.linked','opportunity',(string)$opportunityId,null,['counterparty_id'=>$counterpartyId]);
    return ['opportunity_id'=>$opportunityId,'counterparty_id'=>$counterpartyId];
}
function crm_list_task_reports(PDO $db,array $user,int $taskId): array {
    $q=$db->prepare('SELECT t.id,t.assignee_id,t.created_by,t.project_id FROM tasks t WHERE t.id=?');$q->execute([$taskId]);$task=$q->fetch();
    if(!$task)crm_json(404,['error'=>'task_not_found']);
    if($user['role']==='member'&&(int)$task['assignee_id']!==(int)$user['id']&&(int)$task['created_by']!==(int)$user['id'])crm_json(403,['error'=>'forbidden']);
    $q=$db->prepare('SELECT id,user_id,body,hours,review_status,reviewed_by,review_comment,submitted_at,reviewed_at FROM task_reports WHERE task_id=? ORDER BY submitted_at DESC');
    $q->execute([$taskId]);return $q->fetchAll();
}

function crm_set_user_credentials(PDO $db,array $actor,int $id,string $temporaryPassword): array {
    crm_require_role(['admin']);
    if(strlen($temporaryPassword)<14||strlen($temporaryPassword)>200||!preg_match('/[A-Z]/',$temporaryPassword)||!preg_match('/[a-z]/',$temporaryPassword)||!preg_match('/[0-9]/',$temporaryPassword))crm_json(422,['error'=>'temporary_password_policy_failed']);
    $q=$db->prepare('SELECT id,email FROM users WHERE id=?');$q->execute([$id]);$target=$q->fetch();
    if(!$target)crm_json(404,['error'=>'user_not_found']);
    $db->prepare('UPDATE users SET password_hash=?,must_change_password=1,active=1,password_changed_at=NULL WHERE id=?')->execute([password_hash($temporaryPassword,PASSWORD_DEFAULT),$id]);
    crm_audit($db,$actor,'user.credentials_reset','user',(string)$id,null,['email'=>$target['email'],'must_change_password'=>true]);
    return ['id'=>$id,'active'=>true,'must_change_password'=>true];
}
