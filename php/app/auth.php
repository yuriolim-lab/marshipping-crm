<?php
declare(strict_types=1);
function crm_login(PDO $db,array $input): array {
 $email=strtolower(trim((string)($input['email']??''))); $password=(string)($input['password']??'');
 if(!filter_var($email,FILTER_VALIDATE_EMAIL)||$password==='') crm_json(422,['error'=>'email_and_password_required']);
 $ip=$_SERVER['REMOTE_ADDR']??'0.0.0.0';
 $q=$db->prepare('SELECT COUNT(*) FROM security_login_attempts WHERE email=? AND ip_address=? AND attempted_at >= (NOW() - INTERVAL 15 MINUTE)');
 $q->execute([$email,$ip]); if((int)$q->fetchColumn()>=8) crm_json(429,['error'=>'login_temporarily_locked']);
 $q=$db->prepare('SELECT id,name,email,password_hash,role,active FROM users WHERE email=? LIMIT 1'); $q->execute([$email]); $u=$q->fetch();
 if(!$u||!$u['password_hash']||!password_verify($password,$u['password_hash'])) {
  $db->prepare('INSERT INTO security_login_attempts(email,ip_address) VALUES(?,?)')->execute([$email,$ip]); crm_json(401,['error'=>'invalid_credentials']);
 }
 if(!(bool)$u['active']) crm_json(403,['error'=>'account_inactive']);
 $db->prepare('DELETE FROM security_login_attempts WHERE email=? AND ip_address=?')->execute([$email,$ip]);
 session_regenerate_id(true); unset($u['password_hash']); $u['active']=(bool)$u['active']; $_SESSION['crm_user']=$u; $_SESSION['csrf_token']=bin2hex(random_bytes(32));
 $db->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([$u['id']]); crm_audit($db,$u,'auth.login','user',(string)$u['id']); return $u;
}
function crm_logout(PDO $db,array $u): void {
 crm_audit($db,$u,'auth.logout','user',(string)$u['id']); $_SESSION=[];
 if(ini_get('session.use_cookies')) { $p=session_get_cookie_params(); setcookie(session_name(),'',time()-42000,$p['path'],$p['domain']??'',(bool)$p['secure'],(bool)$p['httponly']); }
 session_destroy();
}
