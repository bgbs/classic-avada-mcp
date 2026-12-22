<?php
// Disposable CI only: test the hosted path with a synthetic runtime and origin.
use AvadaMcp\Foundation\DraftWriteGate;
use AvadaMcp\Foundation\DraftWriter;
function stage_check($ok,$msg){if(!$ok){throw new RuntimeException($msg);}}
wp_set_current_user(get_user_by('login','ci-admin')->ID);
$mode=getenv('MCP_CI_STAGE_TEST')?:'preview';
$variant=getenv('MCP_CI_STAGE_VARIANT')?:'success';
$plan=['title'=>'CI staged fixture '.$variant,'containers'=>[['columns'=>[['elements'=>[
    ['kind'=>'title','content'=>'A & B','size'=>'2'],
    ['kind'=>'text','content'=>'<p>Reviewed <strong>draft</strong></p>','format'=>'rich'],
]]]]]];
if($mode==='preview'){
    stage_check(!DraftWriteGate::available(),'Staging writer registered without operator grant.');
    $p=wp_get_ability('classic-avada/preview-draft-page')->execute($plan);
    stage_check(is_array($p)&&!$p['persisted'],'Staging preview fixture failed.');
    echo json_encode(['plan'=>$plan,'policy_snapshot'=>$p['policy_snapshot'],'plan_hash'=>$p['plan_hash'],
        'receipt'=>$p['receipt'],'confirm_create'=>true],JSON_THROW_ON_ERROR);
    return;
}
$proof=json_decode(file_get_contents(getenv('MCP_CI_STAGE_GRANT_FILE')),true,32,JSON_THROW_ON_ERROR);
$ability=wp_get_ability(DraftWriter::ABILITY);
if($mode==='closed'){
    stage_check(!DraftWriteGate::available()&&!DraftWriteGate::authorized()&&!$ability,'Invalid or absent staging grant opened writer.');
    stage_check(is_wp_error((new DraftWriter())->create($proof)),'Direct service bypassed closed grant.');
    echo "Closed staging grant: ".(getenv('MCP_CI_STAGE_GRANT_MODE')?:'absent')." passed.\n";
    return;
}
if($mode==='denied'){
    stage_check(DraftWriteGate::available()&&!DraftWriteGate::authorized()&&$ability instanceof WP_Ability,
        'Scoped denial fixture not exercised: '.(getenv('MCP_CI_STAGE_GRANT_MODE')?:'valid').
        ' mode='.DraftWriteGate::mode().' authorized='.(DraftWriteGate::authorized()?'yes':'no').
        ' registered='.($ability instanceof WP_Ability?'yes':'no').' theme='.get_template().
        ' version='.wp_get_theme(get_template())->get('Version').' env='.wp_get_environment_type());
    stage_check(is_wp_error($ability->execute($proof))&&is_wp_error((new DraftWriter())->create($proof)),'Identity/role/raw origin denial failed.');
    echo "Staging grant authorization denial: ".getenv('MCP_CI_STAGE_GRANT_MODE')." passed.\n";return;
}
stage_check(DraftWriteGate::mode()==='one_plan_staging_fixture'&&DraftWriteGate::authorized()&&$ability instanceof WP_Ability,'Valid grant unavailable.');
stage_check(!$ability->get_meta()['annotations']['readonly']&&!$ability->get_meta()['show_in_rest'],'Writer metadata incorrect.');
wp_set_current_user(get_user_by('login','ci-editor')->ID);
stage_check(is_wp_error($ability->execute($proof)),'Editor accessed staging writer.');
wp_set_current_user(get_user_by('login','ci-admin')->ID);
$bad=$proof;$bad['receipt']['signature']=str_repeat('0',64);
stage_check(is_wp_error($ability->execute($bad)),'Different proof signature accepted.');
$other=$proof['plan'];$other['title']='Different valid CI plan';
$other_preview=wp_get_ability('classic-avada/preview-draft-page')->execute($other);
stage_check(is_array($other_preview),'Independent preview fixture failed.');
$other_proof=['plan'=>$other,'policy_snapshot'=>$other_preview['policy_snapshot'],'plan_hash'=>$other_preview['plan_hash'],
    'receipt'=>$other_preview['receipt'],'confirm_create'=>true];
stage_check(is_wp_error($ability->execute($other_proof)),'Valid but unapproved plan accepted.');
$bad=$proof;$bad['plan']['title']='Changed approved plan';
stage_check(is_wp_error($ability->execute($bad)),'Tampered approved plan accepted.');
global $wpdb;
$title=$proof['plan']['title'];
$count=static fn()=>(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_title=%s",$title));
stage_check($count()===0,'Fixture title already exists.');
if(in_array($variant,['publish_guard','content_guard'],true)){
    $filter=static function($data)use($variant){
        if($variant==='publish_guard'){$data['post_status']='publish';}
        else{$data['post_content'].=' unexpected filter change';}
        return $data;
    };
    add_filter('wp_insert_post_data',$filter,99);
    $result=$ability->execute($proof);
    remove_filter('wp_insert_post_data',$filter,99);
    stage_check(is_array($result)&&$result['status']==='needs_review'&&$result['reason']==='preinsert_guard_refused'&&$result['post_id']===null&&$result['ledger_recorded'],'Unsafe preinsert state was not refused.');
    stage_check($count()===0,'Rejected draft left a post row.');
    stage_check($ability->execute($proof)['status']==='duplicate_refused','Rejected reservation was reused.');
    echo "Staging preinsert guard refused ".$variant." before main post insertion.\n";return;
}
$result=$ability->execute($proof);
stage_check(is_array($result)&&$result['status']==='created'&&$result['storage_verified']&&$count()===1,'Approved staging fixture save failed.');
$id=$result['post_id'];$post=get_post($id);
stage_check($post->post_status==='draft'&&$post->post_type==='page'&&get_post_meta($id,'fusion_builder_status',true)==='active','Incorrect saved staging fixture state.');
stage_check($ability->execute($proof)['status']==='duplicate_refused'&&$count()===1,'Exact grant replay created another draft.');
stage_check(wp_trash_post($id)!==false&&get_post_status($id)==='trash','Explicit synthetic fixture cleanup failed.');
echo "Approved staging grant created one draft; different valid plans, tampering, limited identity and replay denied.\n";
