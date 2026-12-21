<?php
declare(strict_types=1);
// CLI-only first administrator bootstrap. Run once on the server; never expose via HTTP.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$configPath=getenv('MARSHIPPING_CRM_CONFIG')?:'/home/mtsangol/private/marshipping-crm/config.php';
if(!is_file($configPath)){fwrite(STDERR,"Private CRM config not found.\n");exit(1);}
$c=require $configPath;
$required=['CRM_ADMIN_NAME','CRM_ADMIN_EMAIL','CRM_ADMIN_PASSWORD'];
foreach($required as $k)if(!getenv($k)){fwrite(STDERR,"Missing environment variable {$k}.\n");exit(1);}
if(strlen((string)getenv('CRM_ADMIN_PASSWORD'))<14){fwrite(STDERR,"Initial password must be at least 14 characters.\n");exit(1);}
$pdo=new PDO(sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4',$c['db_host'],$c['db_name']),$c['db_user'],$c['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn()>0){fwrite(STDERR,"Bootstrap refused: users table is not empty.\n");exit(1);}
$name=trim((string)getenv('CRM_ADMIN_NAME'));$email=strtolower(trim((string)getenv('CRM_ADMIN_EMAIL')));
if(!filter_var($email,FILTER_VALIDATE_EMAIL)||$name===''){fwrite(STDERR,"Invalid administrator name or email.\n");exit(1);}
$hash=password_hash((string)getenv('CRM_ADMIN_PASSWORD'),PASSWORD_DEFAULT);
$s=$pdo->prepare("INSERT INTO users(name,email,password_hash,must_change_password,role,active) VALUES(?,?,?,1,'admin',1)");$s->execute([$name,$email,$hash]);
fwrite(STDOUT,"Initial administrator created. Clear the environment variables now.\n");
