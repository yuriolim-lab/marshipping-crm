<?php
declare(strict_types=1);

require_once __DIR__.'/security.php';
require_once __DIR__.'/auth.php';
require_once __DIR__.'/projects.php';
require_once __DIR__.'/tasks.php';

function crm_route(array $services): never {
    $db=$services['db'];
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH) ?: '/';
    $base=rtrim(dirname($_SERVER['SCRIPT_NAME']??''),'/');
    if ($base!=='' && str_starts_with($path,$base)) $path=substr($path,strlen($base)) ?: '/';
    if ($path==='/health' && $method==='GET') crm_json(200,['status'=>'ok','app'=>'MARSHIPPING CRM']);
    if ($path==='/api/auth/login') {
        crm_require_method('POST');
        $user=crm_login($db,crm_input());
        crm_json(200,['user'=>$user,'csrf_token'=>crm_csrf_token()]);
    }
    if ($path==='/api/auth/logout') {
        crm_require_method('POST'); $user=crm_require_auth(); crm_require_csrf();
        crm_logout($db,$user); crm_json(200,['status'=>'signed_out']);
    }
    if ($path==='/api/auth/me') {
        crm_require_method('GET'); $user=crm_require_auth();
        crm_json(200,['user'=>$user,'csrf_token'=>crm_csrf_token()]);
    }
    $user=crm_require_auth();
    if ($method!=='GET') crm_require_csrf();

    if ($path==='/api/projects' && $method==='GET') crm_json(200,['data'=>crm_list_projects($db,$user)]);
    if ($path==='/api/projects' && $method==='POST') crm_json(201,['data'=>crm_create_project($db,$user,crm_input())]);
    if (preg_match('#^/api/projects/(\d+)/approval$#',$path,$m) && $method==='POST') {
        crm_require_role(['admin','manager']); $input=crm_input();
        crm_json(200,['data'=>crm_decide_project($db,$user,(int)$m[1],(string)($input['decision']??''),(string)($input['comment']??''))]);
    }
    if ($path==='/api/tasks' && $method==='GET') crm_json(200,['data'=>crm_list_tasks($db,$user)]);
    if ($path==='/api/tasks' && $method==='POST') crm_json(201,['data'=>crm_create_task($db,$user,crm_input())]);
    if (preg_match('#^/api/tasks/(\d+)/(accept|start|submit|review)$#',$path,$m) && $method==='POST') {
        crm_json(200,['data'=>crm_task_transition($db,$user,(int)$m[1],$m[2],crm_input())]);
    }
    crm_json(404,['error'=>'route_not_found']);
}
