<?php
// WordPress CLI, disposable local CI only. Never distributed with the plugin.
use AvadaMcp\Foundation\DraftWriteGate;
use AvadaMcp\Tests\LocalDraftEditExperiment as Edit;
require __DIR__.'/LocalDraftEditExperiment.php';
function edit_check($ok,$msg){if(!$ok){throw new RuntimeException($msg);}}
wp_set_current_user(get_user_by('login','ci-admin')->ID);
// Synthetic template declaration only for this disposable fixture. WordPress
// validates a persisted page template during native update; the actual Avada
// template file is intentionally absent from public CI.
add_filter('theme_page_templates',static function(array $templates):array{
    $templates['100-width.php']='Synthetic full-width fixture';
    return $templates;
});
edit_check(DraftWriteGate::mode()==='explicit_local_only'&&DraftWriteGate::authorized()&&!wp_using_ext_object_cache(),'Disposable fixture scope missing.');
$mode=getenv('MCP_CI_EDIT_MODE')?:'setup';
if($mode==='setup'){
    $plan=['title'=>match(getenv('MCP_CI_EDIT_VARIANT')){'editor'=>'CI versioned editor session fixture','integrity'=>'CI HTTP integrity fixture','mixed'=>'CI mixed concurrent fixture',default=>'CI existing native draft experiment'},'containers'=>[['columns'=>[['elements'=>[
        ['kind'=>'title','content'=>'Original fixture heading','size'=>'2'],
        ['kind'=>'text','format'=>'rich','content'=>'<p>Preserve <strong>this block</strong></p>'],
    ]]]]]];
    $preview=wp_get_ability('classic-avada/preview-draft-page')->execute($plan);
    edit_check(is_array($preview),'Fixture preview failed.');
    $proof=['plan'=>$plan,'policy_snapshot'=>$preview['policy_snapshot'],'plan_hash'=>$preview['plan_hash'],
        'receipt'=>$preview['receipt'],'confirm_create'=>true];
    $created=wp_get_ability('classic-avada/create-draft-page')->execute($proof);
    edit_check(is_array($created)&&$created['status']==='created','Fixture creation failed.');
    $id=$created['post_id'];define('CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE',$id);
    // Model the independently observed native column expansion using
    // synthetic content and explicitly preserve the styling caveat.
    $source=str_replace('type="1_1" type_small="1_1"',
        'type="1_1" layout="1_1" type_small="1_1" background_blend_mode="overlay" first="true" last="true" min_height="" hover_type="none" link="" border_position="all"',
        get_post($id)->post_content);
    edit_check(wp_update_post(wp_slash(['ID'=>$id,'post_content'=>$source]),true)===$id,'Synthetic native-shaped baseline update failed.');
    update_post_meta($id,'_fusion',['layout'=>'wide','unrelated_fixture'=>'preserve']);
    update_post_meta($id,'_wp_page_template','100-width.php');
    edit_check(add_option(Edit::VERSION_PREFIX.$id,'1','',false),'Version initialization failed.');
    echo $id;return;
}
$id=(int)getenv('MCP_CI_EDIT_ID');
define('CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE',$id);
$heading=static function(string $text)use($id){
    $offset=strpos(get_post($id)->post_content,'[fusion_title ');
    edit_check($offset!==false,'Fixture title missing.');
    return ['op'=>'replace_text','target'=>$offset,'text'=>$text];
};
if($mode==='race_preview'){
    echo json_encode(Edit::preview($id,$heading('Concurrent approved heading')),JSON_THROW_ON_ERROR);return;
}
if($mode==='race_apply'){
    $proof=json_decode(file_get_contents(getenv('MCP_CI_EDIT_PROOF')),true,32,JSON_THROW_ON_ERROR);
    echo json_encode(Edit::apply($proof),JSON_THROW_ON_ERROR);return;
}
if($mode==='race_verify'){
    edit_check(str_contains(get_post($id)->post_content,'Concurrent approved heading'),'Concurrent commit missing.');
    $revert=Edit::preview($id,$heading('Original fixture heading'));
    edit_check(Edit::apply($revert)['status']==='updated','Explicit signed text revert failed.');
    edit_check(str_contains(get_post($id)->post_content,'Original fixture heading')&&get_post_status($id)==='draft','Original text not restored.');
    edit_check(wp_trash_post($id)!==false&&get_post_status($id)==='trash','Known CI fixture cleanup failed.');
    delete_option(Edit::VERSION_PREFIX.$id);
    echo "Concurrent same-proof rejection, signed native revert and fixture cleanup passed.\n";return;
}
$original=get_post($id)->post_content;
$meta=get_post_meta($id);
$proof=Edit::preview($id,$heading('Updated fixture heading'));
$bad=$proof;$bad['operation']['text']='Tampered';
edit_check(Edit::apply($bad)['status']==='refused','Tampered proof accepted.');
$bad=$proof;$bad['page_id']++;
edit_check(Edit::apply($bad)['status']==='refused','Wrong fixture ID accepted.');
$bad=$proof;$bad['confirm']=false;
edit_check(Edit::apply($bad)['status']==='refused','Confirmation bypassed.');
wp_set_current_user(get_user_by('login','ci-editor')->ID);
edit_check(Edit::apply($proof)['status']==='refused','Limited user accepted.');
wp_set_current_user(get_user_by('login','ci-admin')->ID);
update_post_meta($id,'_edit_lock',time().':'.get_current_user_id());
edit_check(Edit::apply($proof)['status']==='refused','Own editor lock bypassed.');
delete_post_meta($id,'_edit_lock'); // Test-only cleanup of our own synthetic lock.
$proof=Edit::preview($id,$heading('Updated fixture heading'));
update_post_meta($id,'_fusion',['layout'=>'boxed']);
edit_check(Edit::apply($proof)['reason']==='stale_snapshot','Changed Page Options not caught.');
update_post_meta($id,'_fusion',['layout'=>'wide','unrelated_fixture'=>'preserve']);
$proof=Edit::preview($id,$heading('Updated fixture heading'));
// An ordinary native update intervenes before the signed experiment.
$other=str_replace('Original fixture heading','Native intervening heading',$original);
$native=wp_update_post(wp_slash(['ID'=>$id,'post_content'=>$other,'edit_date'=>true]),true);
edit_check($native===$id,'Native intervening update failed: '.(is_wp_error($native)?$native->get_error_code():'unexpected_result'));
edit_check(Edit::apply($proof)['reason']==='stale_snapshot'&&get_post($id)->post_content===$other,'Stale update overwrote native change.');
$undo=Edit::preview($id,$heading('Original fixture heading'));
edit_check(Edit::apply($undo)['status']==='updated'&&get_post($id)->post_content===$original,'Native update round trip failed.');
$proof=Edit::preview($id,$heading('Updated fixture heading'));
$filter=static function($data,$postarr,$raw,$update)use($id){
    if($update&&(int)($raw['ID']??0)===$id){$data['post_status']='publish';}
    return $data;
};
add_filter('wp_insert_post_data',$filter,99,4);
$r=Edit::apply($proof);
remove_filter('wp_insert_post_data',$filter,99);
edit_check($r['status']==='rolled_back'&&$r['reason']==='native_preinsert_identity_changed'&&get_post_status($id)==='draft','Publication guard/rollback failed: '.json_encode($r));
// Test a save-hook mutation after WP has updated its actual post and
// revision. Rollback must restore both stored and cache-visible state.
$proof=Edit::preview($id,$heading('Updated fixture heading'));
$revision_ids=array_keys(wp_get_post_revisions($id));
$hook=static function($post_id)use($id){if($post_id===$id){update_post_meta($id,'_fusion',['unexpected'=>'hook mutation']);}};
add_action('save_post_page',$hook,99);
$r=Edit::apply($proof);
remove_action('save_post_page',$hook,99);
edit_check($r['status']==='rolled_back'&&$r['reason']==='unexpected_metadata_or_settings_changed'&&
    get_post($id)->post_content===$original&&get_post_meta($id)===$meta&&
    array_keys(wp_get_post_revisions($id))===$revision_ids,'Native hook rollback failed: '.json_encode($r));
$proof=Edit::preview($id,$heading('Updated fixture heading'));
$r=Edit::apply($proof);
edit_check($r['status']==='updated'&&get_post($id)->post_content===str_replace('Original fixture heading','Updated fixture heading',$original)&&get_post_meta($id)===$meta,'Native update verification failed: '.json_encode($r));
edit_check(Edit::apply($proof)['reason']==='stale_snapshot','Consumed state receipt replayed.');
$undo=Edit::preview($id,$heading('Original fixture heading'));
edit_check(Edit::apply($undo)['status']==='updated'&&get_post($id)->post_content===$original&&get_post_meta($id)===$meta,'Signed explicit revert lost original bytes or metadata.');
echo "Existing-draft native update, stale native edit and metadata detection, permission/lock refusal, guarded publication, transactional post/revision rollback and explicit byte-exact revert passed.\n";
