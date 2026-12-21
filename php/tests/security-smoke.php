<?php
declare(strict_types=1);

// Static contract checks; live MariaDB integration is a separate staging gate.
$root=dirname(__DIR__);
$files=[
 $root.'/app/bootstrap.php',$root.'/app/security.php',$root.'/app/auth.php',
 $root.'/app/projects.php',$root.'/app/tasks.php',$root.'/app/masterdata.php',
 $root.'/app/commercial.php',$root.'/app/router.php',$root.'/public/index.php',
 $root.'/bin/create-admin.php',$root.'/bin/backup.php',$root.'/bin/restore-staging.php',$root.'/tests/mariadb-integration.php'
];
foreach($files as $file){
 if(!is_file($file)){fwrite(STDERR,"Missing: {$file}\n");exit(1);}
 $output=[];$code=0;exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($file).' 2>&1',$output,$code);
 if($code!==0){fwrite(STDERR,implode("\n",$output)."\n");exit($code);}
}
$schema=file_get_contents($root.'/database/schema.sql');
foreach(['users','clients','products','projects','project_counters','tasks','task_reports','opportunities','offers','approvals','notifications','audit_logs','security_login_attempts'] as $table){
 if(!str_contains($schema,'CREATE TABLE IF NOT EXISTS '.$table.' ')){fwrite(STDERR,"Missing schema table {$table}\n");exit(1);}
}
foreach(['must_change_password','password_changed_at'] as $column){
 if(!str_contains($schema,$column)){fwrite(STDERR,"Missing password policy column {$column}\n");exit(1);}
}
$router=file_get_contents($root.'/app/router.php');
foreach(['/api/auth/change-password','/api/opportunities','/api/offers','/api/notifications'] as $route){
 if(!str_contains($router,$route)){fwrite(STDERR,"Missing route {$route}\n");exit(1);}
}
$auth=file_get_contents($root.'/app/auth.php');
if(!str_contains($auth,'password_verify')||!str_contains($auth,'must_change_password=0')){fwrite(STDERR,"Password rotation contract missing\n");exit(1);}
echo "PHP syntax and CRM static contract checks passed.\n";
