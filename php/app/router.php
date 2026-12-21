<?php
declare(strict_types=1);

require_once __DIR__.'/security.php';
require_once __DIR__.'/auth.php';
require_once __DIR__.'/projects.php';
require_once __DIR__.'/tasks.php';
require_once __DIR__.'/masterdata.php';
require_once __DIR__.'/commercial.php';

function crm_route(array $services): never {
    $db=$services['db'];
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH) ?: '/';
    $base=rtrim(dirname($_SERVER['SCRIPT_NAME']??''),'/');
    if($base!==''&&str_starts_with($path,$base)) $path=substr($path,strlen($base))?:'/';
    if($path==='/health'&&$method==='GET') crm_json(200,['status'=>'ok','app'=>'MARSHIPPING CRM']);
    if($path==='/api/auth/login') {crm_require_method('POST');$user=crm_login($db,crm_input());crm_json(200,['user'=>$user,'csrf_token'=>crm_csrf_token()]);}
    if($path==='/api/auth/logout') {crm_require_method('POST');$user=crm_require_auth();crm_require_csrf();crm_logout($db,$user);crm_json(200,['status'=>'signed_out']);}
    if($path==='/api/auth/me') {crm_require_method('GET');$user=crm_require_auth();crm_json(200,['user'=>$user,'csrf_token'=>crm_csrf_token()]);}
    if($path==='/api/auth/change-password') {
        crm_require_method('POST');$user=crm_require_auth();crm_require_csrf();
        crm_json(200,['data'=>crm_change_password($db,$user,crm_input()),'csrf_token'=>crm_csrf_token()]);
    }
    $user=crm_require_auth();
    if(!empty($user['must_change_password'])) crm_json(403,['error'=>'password_change_required']);
    if($method!=='GET') crm_require_csrf();

    if($path==='/api/projects'&&$method==='GET') crm_json(200,['data'=>crm_list_projects($db,$user)]);
    if($path==='/api/projects'&&$method==='POST') crm_json(201,['data'=>crm_create_project($db,$user,crm_input())]);
    if(preg_match('#^/api/projects/(\d+)/approval$#',$path,$m)&&$method==='POST'){
        crm_require_role(['admin','manager']);$in=crm_input();
        crm_json(200,['data'=>crm_decide_project($db,$user,(int)$m[1],(string)($in['decision']??''),(string)($in['comment']??''))]);
    }
    if(preg_match('#^/api/tasks/(\\d+)/reports$#',$path,$m)&&$method==='GET') crm_json(200,['data'=>crm_list_task_reports($db,$user,(int)$m[1])]);
    if($path==='/api/tasks'&&$method==='GET') crm_json(200,['data'=>crm_list_tasks($db,$user)]);
    if($path==='/api/tasks'&&$method==='POST') crm_json(201,['data'=>crm_create_task($db,$user,crm_input())]);
    if(preg_match('#^/api/tasks/(\d+)/(accept|start|submit|review)$#',$path,$m)&&$method==='POST')
        crm_json(200,['data'=>crm_task_transition($db,$user,(int)$m[1],$m[2],crm_input())]);

    if(preg_match('#^/api/clients/(\\d+)/contacts$#',$path,$m)&&$method==='GET') crm_json(200,['data'=>crm_list_client_contacts($db,(int)$m[1])]);
    if(preg_match('#^/api/clients/(\\d+)/contacts$#',$path,$m)&&$method==='POST') crm_json(201,['data'=>crm_create_client_contact($db,$user,(int)$m[1],crm_input())]);
    if($path==='/api/counterparties'&&$method==='GET') crm_json(200,['data'=>crm_list_counterparties($db)]);
    if($path==='/api/counterparties'&&$method==='POST') crm_json(201,['data'=>crm_create_counterparty($db,$user,crm_input())]);
    if(preg_match('#^/api/opportunities/(\\d+)/counterparties$#',$path,$m)&&$method==='POST') { $in=crm_input(); crm_json(200,['data'=>crm_link_opportunity_counterparty($db,$user,(int)$m[1],(int)($in['counterparty_id']??0))]); }
    if($path==='/api/clients'&&$method==='GET') crm_json(200,['data'=>crm_list_clients($db)]);
    if($path==='/api/clients'&&$method==='POST') crm_json(201,['data'=>crm_create_client($db,$user,crm_input())]);
    if($path==='/api/products'&&$method==='GET') crm_json(200,['data'=>crm_list_products($db)]);
    if($path==='/api/products'&&$method==='POST') crm_json(201,['data'=>crm_create_product($db,$user,crm_input())]);
    if($path==='/api/users'&&$method==='GET'){crm_require_role(['admin']);crm_json(200,['data'=>crm_list_users($db)]);}
    if($path==='/api/users'&&$method==='POST') crm_json(201,['data'=>crm_create_user($db,$user,crm_input())]);
    if(preg_match('#^/api/users/(\d+)/credentials$#',$path,$m)&&$method==='PATCH'){ $in=crm_input(); crm_json(200,['data'=>crm_set_user_credentials($db,$user,(int)$m[1],(string)($in['temporary_password']??''))]); }
    if(preg_match('#^/api/users/(\d+)/status$#',$path,$m)&&$method==='PATCH'){
        $in=crm_input();if(!is_bool($in['active']??null))crm_json(422,['error'=>'active_boolean_required']);
        crm_json(200,['data'=>crm_set_user_active($db,$user,(int)$m[1],$in['active'])]);
    }

    if($path==='/api/opportunities'&&$method==='GET') crm_json(200,['data'=>crm_list_opportunities($db,$user)]);
    if($path==='/api/opportunities'&&$method==='POST') crm_json(201,['data'=>crm_create_opportunity($db,$user,crm_input())]);
    if($path==='/api/offers'&&$method==='GET') crm_json(200,['data'=>crm_list_offers($db,$user)]);
    if($path==='/api/offers'&&$method==='POST') crm_json(201,['data'=>crm_create_offer($db,$user,crm_input())]);
    if(preg_match('#^/api/offers/(\d+)/submit-approval$#',$path,$m)&&$method==='POST')
        crm_json(200,['data'=>crm_submit_offer_for_approval($db,$user,(int)$m[1])]);
    if(preg_match('#^/api/offers/(\d+)/approval$#',$path,$m)&&$method==='POST'){
        crm_require_role(['admin','manager']);$in=crm_input();
        crm_json(200,['data'=>crm_decide_offer($db,$user,(int)$m[1],(string)($in['decision']??''),(string)($in['comment']??''))]);
    }
    if($path==='/api/notifications'&&$method==='GET') crm_json(200,['data'=>crm_list_notifications($db,$user)]);
    if(preg_match('#^/api/notifications/(\d+)/read$#',$path,$m)&&$method==='POST')
        crm_json(200,['data'=>crm_mark_notification_read($db,$user,(int)$m[1])]);

    crm_json(404,['error'=>'route_not_found']);
}
