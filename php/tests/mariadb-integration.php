<?php
declare(strict_types=1);

$dsn=sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',getenv('DB_HOST')?:'127.0.0.1',getenv('DB_PORT')?:'3306',getenv('DB_NAME')?:'marshipping_test');
$db=new PDO($dsn,getenv('DB_USER')?:'root',getenv('DB_PASSWORD')?:'root',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$root=dirname(__DIR__);
$schema=file_get_contents($root.'/database/schema.sql');
$schema=preg_replace('/^\s*--.*$/m','',$schema);
foreach(preg_split('/;\s*(?:\r?\n|$)/',$schema) as $statement){
 $statement=trim($statement);
 if($statement!=='')$db->exec($statement);
}
require_once $root.'/app/security.php';
require_once $root.'/app/auth.php';
require_once $root.'/app/projects.php';
require_once $root.'/app/tasks.php';
require_once $root.'/app/masterdata.php';
require_once $root.'/app/commercial.php';

$users=[];
foreach([
 ['CEO Integration','ceo@example.test','admin'],
 ['Manager Integration','manager@example.test','manager'],
 ['Admin Approver','approver@example.test','admin'],
 ['Commercial User','member@example.test','member']
] as [$name,$email,$role]){
 $s=$db->prepare('INSERT INTO users(name,email,password_hash,must_change_password,role,active) VALUES(?,?,?,1,?,1)');
 $s->execute([$name,$email,password_hash('Temporary1234567!',PASSWORD_DEFAULT),$role]);
 $users[$role.':'.$email]=['id'=>(int)$db->lastInsertId(),'name'=>$name,'email'=>$email,'role'=>$role,'active'=>true];
}
$ceo=$users['admin:ceo@example.test'];$manager=$users['manager:manager@example.test'];$approver=$users['admin:approver@example.test'];$member=$users['member:member@example.test'];
$_SESSION['crm_user']=$ceo;
$client=crm_create_client($db,$ceo,['legal_name'=>'MARSHIPPING Integration Client','country'=>'AO']);
$product=crm_create_product($db,$ceo,['code'=>'AGO10PPM','name'=>'AGO EN590 10 PPM','unit'=>'MT']);
$contact=crm_create_client_contact($db,$ceo,(int)$client['id'],['name'=>'Integration Contact','email'=>'contact@example.test','is_primary'=>true]);
if(count(crm_list_client_contacts($db,(int)$client['id']))!==1)throw new RuntimeException('Client contacts CRUD failed');
$counterparty=crm_create_counterparty($db,$ceo,['legal_name'=>'Integration Seller','country'=>'AO','email'=>'seller@example.test']);
if(count(crm_list_counterparties($db))!==1)throw new RuntimeException('Counterparty CRUD failed');
$project=crm_create_project($db,$ceo,['type'=>'BUY','name'=>'MariaDB integration project']);
crm_decide_project($db,$manager,$project['id'],'approve','Stage one integration approval');
crm_decide_project($db,$approver,$project['id'],'approve','Stage two integration approval');
$q=$db->prepare('SELECT approval_status FROM projects WHERE id=?');$q->execute([$project['id']]);
if($q->fetchColumn()!=='approved')throw new RuntimeException('Project two-stage approval failed');
$task=crm_create_task($db,$ceo,['project_id'=>$project['id'],'title'=>'Integration task','assignee_id'=>$member['id'],'priority'=>'high']);
$_SESSION['crm_user']=$member;
crm_task_transition($db,$member,$task['id'],'accept',[]);
crm_task_transition($db,$member,$task['id'],'start',[]);
crm_task_transition($db,$member,$task['id'],'submit',['report'=>'Completed test work','hours'=>2.5]);
crm_task_transition($db,$manager,$task['id'],'review',['decision'=>'approve','comment'=>'Validated']);
if(count(crm_list_task_reports($db,$manager,$task['id']))!==1)throw new RuntimeException('Task report lifecycle failed');
$opportunity=crm_create_opportunity($db,$member,['type'=>'buy','product_id'=>$product['id'],'volume'=>1000,'unit'=>'MT','location'=>'Luanda']);
crm_link_opportunity_counterparty($db,$member,$opportunity['id'],$counterparty['id']);
$offer=crm_create_offer($db,$member,['opportunity_id'=>$opportunity['id'],'client_id'=>$client['id'],'product_id'=>$product['id'],'quantity'=>1000,'unit'=>'MT','currency'=>'USD','unit_price'=>510]);
crm_submit_offer_for_approval($db,$member,$offer['id']);
crm_decide_offer($db,$manager,$offer['id'],'approve','Commercial stage one');
crm_decide_offer($db,$approver,$offer['id'],'approve','Final stage');
$q=$db->prepare('SELECT approval_status FROM offers WHERE id=?');$q->execute([$offer['id']]);
if($q->fetchColumn()!=='approved')throw new RuntimeException('Offer two-stage approval failed');
$q=$db->prepare('SELECT COUNT(*) FROM notifications WHERE user_id IN (?,?)');$q->execute([$manager['id'],$approver['id']]);
if((int)$q->fetchColumn()<2)throw new RuntimeException('Approval notifications were not created');
$q=$db->query('SELECT COUNT(*) FROM users WHERE must_change_password=1');
if((int)$q->fetchColumn()!==4)throw new RuntimeException('Initial password rotation flag failed');
$_SESSION['crm_user']=$ceo;
crm_set_user_credentials($db,$ceo,$member['id'],'NewTemporary12345!');
$q=$db->prepare('SELECT active,must_change_password,password_hash FROM users WHERE id=?');$q->execute([$member['id']]);$credential=$q->fetch();
if(!(int)$credential['active']||!(int)$credential['must_change_password']||!password_verify('NewTemporary12345!',$credential['password_hash']))throw new RuntimeException('Imported-user credential provisioning failed');
echo "MariaDB integration passed: master data, contacts, counterparties, project approvals, task reports, commercial approvals, notifications and credential provisioning.\n";
