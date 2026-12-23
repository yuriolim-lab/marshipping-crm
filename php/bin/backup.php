<?php
declare(strict_types=1);

if(PHP_SAPI!=='cli'){fwrite(STDERR,"CLI only.\n");exit(2);}
$host=getenv('DB_HOST')?:'localhost';$port=getenv('DB_PORT')?:'3306';$name=getenv('DB_NAME')?:'';$user=getenv('DB_USER')?:'';$password=getenv('DB_PASSWORD')?:'';
if($name===''||$user===''||!preg_match('/^[A-Za-z0-9_]+$/',$name)){fwrite(STDERR,"DB_NAME and DB_USER are required.\n");exit(2);}
$dir=getenv('CRM_BACKUP_DIR')?:'/home/mtsangol/private/marshipping-crm/staging/backups';
if(!is_dir($dir)&&!mkdir($dir,0700,true)){fwrite(STDERR,"Cannot create private backup directory.\n");exit(2);}
chmod($dir,0700);umask(0077);
$stamp=date('Ymd_His');$base='marshipping_crm_'.$stamp;$dump=$dir.'/'.$base.'.sql.gz';$tmp=$dump.'.part';$defaults=tempnam(sys_get_temp_dir(),'crm-db-');
if($defaults===false){fwrite(STDERR,"Cannot create temporary DB option file.\n");exit(2);}
file_put_contents($defaults,"[client]\nhost=".str_replace(["\n","\r"],'',$host)."\nport=".(int)$port."\nuser=".str_replace(["\n","\r"],'',$user)."\npassword=".str_replace(["\n","\r"],'',$password)."\n");
chmod($defaults,0600);
$cmd=['mysqldump','--defaults-extra-file='.$defaults,'--skip-ssl','--single-transaction','--routines','--triggers','--events','--hex-blob','--skip-lock-tables',$name];
$spec=[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']];$proc=proc_open($cmd,$spec,$pipes);
if(!is_resource($proc)){unlink($defaults);fwrite(STDERR,"Cannot start mysqldump.\n");exit(2);}
fclose($pipes[0]);$gz=gzopen($tmp,'wb9');if(!$gz){proc_terminate($proc);unlink($defaults);fwrite(STDERR,"Cannot create compressed backup.\n");exit(2);}
while(!feof($pipes[1])){$chunk=fread($pipes[1],1024*1024);if($chunk===false)break;if($chunk!=='')gzwrite($gz,$chunk);}
fclose($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[2]);$code=proc_close($proc);gzclose($gz);unlink($defaults);
if($code!==0||!is_file($tmp)||filesize($tmp)===0){@unlink($tmp);fwrite(STDERR,"mysqldump failed: ".$error."\n");exit(1);}
$check=hash_file('sha256',$tmp);$size=filesize($tmp);if(!rename($tmp,$dump)){@unlink($tmp);fwrite(STDERR,"Cannot finalize backup.\n");exit(1);}
$manifest=['database'=>$name,'created_at'=>gmdate('c'),'file'=>basename($dump),'sha256'=>$check,'bytes'=>$size,'format'=>'mysqldump-gzip'];
file_put_contents($dump.'.json',json_encode($manifest,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n",LOCK_EX);chmod($dump,0600);chmod($dump.'.json',0600);
echo json_encode($manifest,JSON_UNESCAPED_SLASHES)."\n";
