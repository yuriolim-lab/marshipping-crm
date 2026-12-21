<?php
declare(strict_types=1);

// Lightweight syntax/contract smoke checks. Run with PHP CLI; no database required.
$root=dirname(__DIR__);
$files=[
  $root.'/app/bootstrap.php',
  $root.'/app/security.php',
  $root.'/app/auth.php',
  $root.'/app/projects.php',
  $root.'/app/tasks.php',
  $root.'/app/router.php',
  $root.'/public/index.php',
];
foreach($files as $file){
  if(!is_file($file)) {fwrite(STDERR,"Missing: {$file}\n");exit(1);}
  $output=[];$code=0;exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($file).' 2>&1',$output,$code);
  if($code!==0){fwrite(STDERR,implode("\n",$output)."\n");exit($code);}
}
$schema=file_get_contents($root.'/database/schema.sql');
foreach(['users','clients','projects','project_counters','tasks','task_reports','approvals','audit_logs','documents'] as $table){
  if(!str_contains($schema,'CREATE TABLE IF NOT EXISTS '.$table.' ')){fwrite(STDERR,"Missing schema table {$table}\n");exit(1);}
}
echo "PHP syntax and schema smoke checks passed.\n";
