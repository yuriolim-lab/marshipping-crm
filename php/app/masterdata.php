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
    return $db->query('SELECT id,name,email,role,active,must_change_password,last_login_at,created_at FROM users ORDER BY name LIMIT 500')->fetchAll();
}
function crm_create_user(PDO $db,array $actor,array $in): array {
    crm_require_role(['admin']);
    $name=trim((string)($in['name']??''));$email=strtolower(trim((string)($in['email']??'')));
    $role=(string)($in['role']??'member');
    if($name===''||mb_strlen($name)>160||!filter_var($email,FILTER_VALIDATE_EMAIL)||!in_array($role,['admin','manager','member'],true))crm_json(422,['error'=>'invalid_user_fields']);
    $password=(string)($in['temporary_password']??'');
    if(strlen($password)<14)crm_json(422,['error'=>'temporary_password_too_short']);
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
