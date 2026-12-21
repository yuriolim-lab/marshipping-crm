<?php
declare(strict_types=1);

if(PHP_SAPI!=='cli'){fwrite(STDERR,"CLI only.\n");exit(2);}
$name=getenv('DB_NAME')?:'';$user=getenv('DB_USER')?:'';$password=getenv('DB_PASSWORD')?:'';$host=getenv('DB_HOST')?:'localhost';$port=getenv('DB_PORT')?:'3306';
if(getenv('CRM_RESTORE_TARGET')!=='staging'||getenv('CRM_RESTORE_CONFIRM')!=='RESTORE_STAGING_ONLY'||!preg_match('/^[A-Za-z0-9_]+_(staging|test)$/',$name)){
 fwrite(STDERR,"Restore blocked: target must be an explicitly confirmed *_staging or *_test database.\n");exit(2);
}
$dir=realpath(getenv('CRM_BACKUP_DIR')?:'/home/mtsangol/private/marshipping-crm/backups');$file=$argv[1]??'';
$real=$file!==''?realpath($file):false;
if(!$dir||!$real||!str_starts_with($real,$dir.DIRECTORY_SEPARATOR)||!str_ends_with($real,'.sql.gz')||!is_file($real)){
 fwrite(STDERR,"Provide a backup .sql.gz file inside the private backup directory.\n");exit(2);
}
$manifestPath=$real.'.json';$manifest=is_file($manifestPath)?json_decode((string)file_get_contents($manifestPath),true):null;
if(!is_array($manifest)||!hash_equals((string)($manifest['sha256']??''),hash_file('sha256',$real))){
 fwrite(STDERR,"Backup checksum/manifest validation failed.\n");exit(2);
}
$defaults=tempnam(sys_get_temp_dir(),'crm-db-');file_put_contents($defaults,"[client]\nhost=".str_replace(["\n","\r"],'',$host)."\nport=".(int)$port."\nuser=".str_replace(["\n","\r"],'',$user)."\npassword=".str_replace(["\n","\r"],'',$password)."\n");chmod($defaults,0600);
$proc=proc_open(['mysql','--defaults-extra-file='.$defaults,'--skip-ssl','--database='.$name],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
if(!is_resource($proc)){unlink($defaults);fwrite(STDERR,"Cannot start mysql client.\n");exit(2);}
$gz=gzopen($real,'rb');while(!gzeof($gz)){$chunk=gzread($gz,1024*1024);if($chunk===false)break;fwrite($pipes[0],$chunk);}gzclose($gz);fclose($pipes[0]);
$out=stream_get_contents($pipes[1]);fclose($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[2]);$code=proc_close($proc);unlink($defaults);
if($code!==0){fwrite(STDERR,"Restore failed: ".$err." ".$out."\n");exit(1);}
echo "Staging database restore completed. Run integrity and application smoke tests before use.\n";
