<?php
// Disposable WP only. This file is not a plugin endpoint.
use AvadaMcp\Foundation\DraftWriter;
use AvadaMcp\Foundation\DraftWriteGate;
function draft_check($condition,$message){if(!$condition){throw new RuntimeException($message);}}
$mode=getenv('MCP_DRAFT_MODE')?:'direct';
wp_set_current_user(get_user_by('login','ci-admin')->ID);
if($mode==='disabled'){
    draft_check(!DraftWriteGate::available()&&is_wp_error((new DraftWriter())->create([])),'Default local writer gate was open.');
    draft_check(!wp_get_ability(DraftWriter::ABILITY),'Writer registered without opt-in.');
    echo "Default writer disabled, including direct service invocation.\n";return;
}
draft_check(DraftWriteGate::authorized(),'Disposable writer scope unavailable.');
$ability=wp_get_ability(DraftWriter::ABILITY);
draft_check($ability instanceof WP_Ability&&!$ability->get_meta()['annotations']['readonly']&&!$ability->get_meta()['show_in_rest'],'Wrong writer registration metadata.');
$plan=['title'=>'CI draft '.$mode,'containers'=>[['columns'=>[['elements'=>[['kind'=>'title','size'=>'2','content'=>'Draft & safe'],['kind'=>'text','content'=>'<p>Text <strong>only</strong></p>','format'=>'rich']]]]]]];
$preview=wp_get_ability('classic-avada/preview-draft-page')->execute($plan);
draft_check(is_array($preview)&&!$preview['persisted'],'Plan preview failed.');
$input=['plan'=>$plan,'policy_snapshot'=>$preview['policy_snapshot'],'plan_hash'=>$preview['plan_hash'],'receipt'=>$preview['receipt'],'confirm_create'=>true];
if($mode==='race'){
    $result=$ability->execute($input);
    draft_check(is_array($result),'Concurrent fixture returned an error.');
    echo json_encode($result,JSON_THROW_ON_ERROR);return;
}
wp_set_current_user(get_user_by('login','ci-editor')->ID);
draft_check(is_wp_error($ability->execute($input)),'Editor writer was not denied.');
wp_set_current_user(get_user_by('login','ci-admin')->ID);
$bad=$input;$bad['plan']['title']='Altered';
draft_check(is_wp_error($ability->execute($bad)),'Tampered receipt accepted.');
$bad=$input;$bad['confirm_create']=false;
draft_check(is_wp_error($ability->execute($bad)),'Missing explicit confirmation accepted.');
$bad=$input;$bad['page_id']=1;
draft_check(is_wp_error($ability->execute($bad)),'Existing page ID accepted.');
// Simulate a native save filter rewriting content. The writer must report
// the residual draft, not retry or claim verified success.
$filter=static function($data){
    if(($data['post_title']??null)==='CI draft direct'){$data['post_content'].=' Changed by fixture filter.';}
    return $data;
};
add_filter('wp_insert_post_data',$filter,99);
$result=$ability->execute($input);
remove_filter('wp_insert_post_data',$filter,99);
draft_check(is_array($result)&&$result['status']==='needs_review'&&$result['reason']==='saved_state_mismatch'&&$result['ledger_recorded']&&$result['post_id']>0,'Save mismatch not reported with residual ID.');
$id=$result['post_id'];$post=get_post($id);
draft_check($post->post_type==='page'&&$post->post_status==='draft'&&$post->post_title==='CI draft direct','Unexpected residual post.');
draft_check($ability->execute($input)['status']==='duplicate_refused','Failed save retried.');
// Explicit fixture-only cleanup of the known newly created draft.
draft_check(wp_trash_post($id)!==false&&get_post_status($id)==='trash','Fixture trash failed.');
draft_check($ability->execute($input)['status']==='duplicate_refused','Trash enabled replay of a consumed plan.');
echo "Direct writer permission, tamper, confirmation, post-filter mismatch and controlled fixture cleanup passed.\n";
