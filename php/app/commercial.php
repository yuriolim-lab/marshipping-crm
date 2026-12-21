<?php
declare(strict_types=1);

function crm_notify_roles(PDO $db,array $roles,string $type,string $title,string $message,string $targetType,int $targetId): void {
    if(!$roles) return;
    $marks=implode(',',array_fill(0,count($roles),'?'));
    $q=$db->prepare("SELECT id FROM users WHERE active=1 AND role IN ($marks)");
    $q->execute($roles);
    $insert=$db->prepare('INSERT INTO notifications(user_id,type,title,message,target_type,target_id) VALUES(?,?,?,?,?,?)');
    foreach($q->fetchAll(PDO::FETCH_COLUMN) as $uid) $insert->execute([(int)$uid,$type,$title,$message,$targetType,$targetId]);
}
function crm_list_opportunities(PDO $db,array $user): array {
    if($user['role']==='member') {
        $q=$db->prepare('SELECT o.id,o.reference_code,o.type,o.product_id,p.name product_name,o.volume,o.unit,o.location,o.incoterm,o.stage,o.owner_id,o.created_at FROM opportunities o LEFT JOIN products p ON p.id=o.product_id WHERE o.owner_id=? ORDER BY o.created_at DESC LIMIT 300');
        $q->execute([$user['id']]);
    } else {
        $q=$db->query('SELECT o.id,o.reference_code,o.type,o.product_id,p.name product_name,o.volume,o.unit,o.location,o.incoterm,o.stage,o.owner_id,o.created_at FROM opportunities o LEFT JOIN products p ON p.id=o.product_id ORDER BY o.created_at DESC LIMIT 500');
    }
    return $q->fetchAll();
}
function crm_create_opportunity(PDO $db,array $user,array $in): array {
    $type=strtolower(trim((string)($in['type']??'')));
    if(!in_array($type,['buy','sell','bunkering','service','charter'],true)) crm_json(422,['error'=>'invalid_opportunity_type']);
    $product=!empty($in['product_id'])?(int)$in['product_id']:null;
    if($product!==null){$q=$db->prepare('SELECT id FROM products WHERE id=? AND active=1');$q->execute([$product]);if(!$q->fetchColumn())crm_json(422,['error'=>'invalid_product']);}
    $volume=isset($in['volume'])?(float)$in['volume']:null;
    if($volume!==null&&($volume<=0||$volume>1000000000))crm_json(422,['error'=>'invalid_volume']);
    $owner=(int)($in['owner_id']??$user['id']);
    if($user['role']==='member'&&$owner!==(int)$user['id'])crm_json(403,['error'=>'cannot_assign_other_owner']);
    if(!in_array($user['role'],['admin','manager'],true))$owner=(int)$user['id'];
    $q=$db->prepare('SELECT id FROM users WHERE id=? AND active=1');$q->execute([$owner]);if(!$q->fetchColumn())crm_json(422,['error'=>'invalid_owner']);
    $ref='MTS-OPP-'.date('Y').'-'.strtoupper(bin2hex(random_bytes(4)));
    $s=$db->prepare("INSERT INTO opportunities(reference_code,type,product_id,volume,unit,location,incoterm,stage,owner_id,created_by) VALUES(?,?,?,?,?,?,?,'lead',?,?)");
    $s->execute([$ref,$type,$product,$volume,trim((string)($in['unit']??'MT'))?:null,trim((string)($in['location']??''))?:null,trim((string)($in['incoterm']??''))?:null,$owner,$user['id']]);
    $id=(int)$db->lastInsertId();crm_audit($db,$user,'opportunity.created','opportunity',(string)$id,null,['reference_code'=>$ref,'type'=>$type]);
    return ['id'=>$id,'reference_code'=>$ref,'stage'=>'lead'];
}
function crm_list_offers(PDO $db,array $user): array {
    if($user['role']==='member'){$q=$db->prepare('SELECT o.id,o.reference_code,o.opportunity_id,o.client_id,c.legal_name client_name,o.product_id,p.name product_name,o.quantity,o.unit,o.currency,o.unit_price,o.status,o.approval_status,o.created_by,o.created_at FROM offers o LEFT JOIN clients c ON c.id=o.client_id LEFT JOIN products p ON p.id=o.product_id WHERE o.created_by=? ORDER BY o.created_at DESC LIMIT 300');$q->execute([$user['id']]);}
    else $q=$db->query('SELECT o.id,o.reference_code,o.opportunity_id,o.client_id,c.legal_name client_name,o.product_id,p.name product_name,o.quantity,o.unit,o.currency,o.unit_price,o.status,o.approval_status,o.created_at FROM offers o LEFT JOIN clients c ON c.id=o.client_id LEFT JOIN products p ON p.id=o.product_id ORDER BY o.created_at DESC LIMIT 500');
    return $q->fetchAll();
}
function crm_create_offer(PDO $db,array $user,array $in): array {
    $opportunity=!empty($in['opportunity_id'])?(int)$in['opportunity_id']:null;
    $client=!empty($in['client_id'])?(int)$in['client_id']:null;
    $product=!empty($in['product_id'])?(int)$in['product_id']:null;
    foreach([['opportunities',$opportunity],['clients',$client],['products',$product]] as [$table,$id]){
        if($id!==null){$q=$db->prepare("SELECT id FROM $table WHERE id=?");$q->execute([$id]);if(!$q->fetchColumn())crm_json(422,['error'=>"invalid_$table"]);}
    }
    $qty=isset($in['quantity'])?(float)$in['quantity']:null;$price=isset($in['unit_price'])?(float)$in['unit_price']:null;
    if($qty!==null&&$qty<=0)crm_json(422,['error'=>'invalid_quantity']);
    if($price!==null&&$price<0)crm_json(422,['error'=>'invalid_unit_price']);
    $currency=strtoupper(trim((string)($in['currency']??'USD')));
    if(!preg_match('/^[A-Z]{3}$/',$currency))crm_json(422,['error'=>'invalid_currency']);
    if($client===null||$product===null||$qty===null||$price===null)crm_json(422,['error'=>'offer_requires_client_product_quantity_price']);
    $ref='MTS-OFF-'.date('Y').'-'.strtoupper(bin2hex(random_bytes(4)));
    $s=$db->prepare("INSERT INTO offers(reference_code,opportunity_id,client_id,product_id,quantity,unit,currency,unit_price,terms,status,approval_status,created_by) VALUES(?,?,?,?,?,?,?,?,?,'draft','draft',?)");
    $s->execute([$ref,$opportunity,$client,$product,$qty,trim((string)($in['unit']??'MT'))?:'MT',$currency,$price,trim((string)($in['terms']??''))?:null,$user['id']]);
    $id=(int)$db->lastInsertId();crm_audit($db,$user,'offer.created','offer',(string)$id,null,['reference_code'=>$ref]);
    return ['id'=>$id,'reference_code'=>$ref,'status'=>'draft','approval_status'=>'draft'];
}
function crm_submit_offer_for_approval(PDO $db,array $user,int $id): array {
    $db->beginTransaction();
    try {
        $q=$db->prepare('SELECT id,created_by,approval_status FROM offers WHERE id=? FOR UPDATE');$q->execute([$id]);$o=$q->fetch();
        if(!$o){$db->rollBack();crm_json(404,['error'=>'offer_not_found']);}
        if((int)$o['created_by']!==(int)$user['id']&&!in_array($user['role'],['admin','manager'],true)){$db->rollBack();crm_json(403,['error'=>'forbidden']);}
        if($o['approval_status']!=='draft'){$db->rollBack();crm_json(409,['error'=>'offer_not_in_draft']);}
        $db->prepare("UPDATE offers SET approval_status='pending_manager',status='pending_approval' WHERE id=?")->execute([$id]);
        $db->prepare("INSERT INTO approvals(entity_type,entity_id,stage,requested_by,status) VALUES('offer',?,1,?,'pending')")->execute([$id,$o['created_by']]);
        crm_notify_roles($db,['manager'],'approval_required','Oferta para aprovação','Uma oferta aguarda aprovação de gestão.','offer',$id);
        crm_audit($db,$user,'offer.submitted_for_approval','offer',(string)$id,null);
        $db->commit();return ['id'=>$id,'approval_status'=>'pending_manager'];
    } catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function crm_decide_offer(PDO $db,array $user,int $id,string $decision,string $comment=''): array {
    if(!in_array($decision,['approve','reject'],true))crm_json(422,['error'=>'invalid_decision']);
    $db->beginTransaction();
    try {
        $q=$db->prepare('SELECT id,created_by,approval_status FROM offers WHERE id=? FOR UPDATE');$q->execute([$id]);$o=$q->fetch();
        if(!$o){$db->rollBack();crm_json(404,['error'=>'offer_not_found']);}
        if((int)$o['created_by']===(int)$user['id']){$db->rollBack();crm_json(409,['error'=>'requester_cannot_approve']);}
        $stage=$o['approval_status']==='pending_manager'?1:($o['approval_status']==='pending_admin'?2:0);
        if($stage===0||($stage===1&&$user['role']!=='manager')||($stage===2&&$user['role']!=='admin')){$db->rollBack();crm_json(409,['error'=>'approval_stage_not_allowed']);}
        if($stage===2){
            $q=$db->prepare("SELECT assigned_to FROM approvals WHERE entity_type='offer' AND entity_id=? AND stage=1 AND decision='approve' ORDER BY id DESC LIMIT 1");$q->execute([$id]);$first=(int)$q->fetchColumn();
            if(!$first||$first===(int)$user['id']){$db->rollBack();crm_json(409,['error'=>'second_approver_must_be_different']);}
        }
        $q=$db->prepare("UPDATE approvals SET status='decided',decision=?,comment=?,assigned_to=?,decided_at=NOW() WHERE entity_type='offer' AND entity_id=? AND stage=? AND status='pending'");
        $q->execute([$decision,$comment?:null,$user['id'],$id,$stage]);
        if($q->rowCount()!==1){$db->rollBack();crm_json(409,['error'=>'approval_record_not_pending']);}
        if($decision==='reject'){$state='rejected';$db->prepare("UPDATE offers SET approval_status='rejected',status='rejected' WHERE id=?")->execute([$id]);}
        elseif($stage===1){$state='pending_admin';$db->prepare("UPDATE offers SET approval_status='pending_admin' WHERE id=?")->execute([$id]);$db->prepare("INSERT INTO approvals(entity_type,entity_id,stage,requested_by,status) VALUES('offer',?,2,?,'pending')")->execute([$id,$o['created_by']]);crm_notify_roles($db,['admin'],'approval_required','Oferta para aprovação final','Uma oferta aguarda aprovação final do administrador.','offer',$id);}
        else{$state='approved';$db->prepare("UPDATE offers SET approval_status='approved',status='approved' WHERE id=?")->execute([$id]);}
        crm_audit($db,$user,'offer.approval.'.$decision,'offer',(string)$id,null,['stage'=>$stage,'approval_status'=>$state]);
        crm_notify_user($db,(int)$o['created_by'],'offer_approval_update','Actualização da oferta','Foi registada uma decisão sobre a sua oferta.','offer',$id);
        crm_notify_roles($db,[$stage===1?'admin':'manager'],'approval_update','Decisão de aprovação','Foi registada uma decisão numa oferta.','offer',$id);
        $db->commit();return ['id'=>$id,'approval_status'=>$state];
    } catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function crm_list_notifications(PDO $db,array $user): array {
    $q=$db->prepare('SELECT id,type,title,message,target_type,target_id,read_at,created_at FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 100');$q->execute([$user['id']]);return $q->fetchAll();
}
function crm_mark_notification_read(PDO $db,array $user,int $id): array {
    $q=$db->prepare('UPDATE notifications SET read_at=COALESCE(read_at,NOW()) WHERE id=? AND user_id=?');$q->execute([$id,$user['id']]);
    if(!$q->rowCount()){$q=$db->prepare('SELECT id FROM notifications WHERE id=? AND user_id=?');$q->execute([$id,$user['id']]);if(!$q->fetchColumn())crm_json(404,['error'=>'notification_not_found']);}
    return ['id'=>$id,'read'=>true];
}
