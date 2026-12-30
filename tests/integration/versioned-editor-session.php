<?php
// Disposable WP-CLI native-entry tests. No browser bridge or live endpoint.
use AvadaMcp\Tests\LocalDraftEditExperiment as Edit;
use AvadaMcp\Foundation\DraftWriteGate;
require __DIR__.'/LocalDraftEditExperiment.php';
require_once ABSPATH.'wp-admin/includes/post.php';
function session_check($ok,$msg){if(!$ok){throw new RuntimeException($msg);}}
$id=(int)getenv('MCP_CI_EDITOR_ID');
define('CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE',$id);
wp_set_current_user(get_user_by('login','ci-admin')->ID);
session_check(DraftWriteGate::mode()==='explicit_local_only'&&DraftWriteGate::authorized()&&$id>0,'CI scope missing.');
add_filter('theme_page_templates',static function(array $templates):array{
    $templates['100-width.php']='Synthetic full-width fixture';return $templates;
});
$mode=getenv('MCP_CI_EDITOR_MODE')?:'manual';
$nonce=wp_create_nonce('update-post_'.$id);
$raw=static function()use($id){
    global $wpdb;
    $p=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->posts} WHERE ID=%d",$id),ARRAY_A);
    $m=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->postmeta} WHERE post_id=%d ORDER BY meta_id",$id),ARRAY_A);
    $r=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->posts} WHERE post_parent=%d AND post_type='revision' ORDER BY ID",$id),ARRAY_A);
    $rm=$wpdb->get_results($wpdb->prepare("SELECT m.* FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} r ON r.ID=m.post_id WHERE r.post_parent=%d AND r.post_type='revision' ORDER BY m.meta_id",$id),ARRAY_A);
    $v=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",Edit::VERSION_PREFIX.$id));
    return ['post'=>$p,'meta'=>$m,'revisions'=>$r,'revision_meta'=>$rm,'version'=>(int)$v];
};
$replace=static function(string $text)use($id){
    $source=get_post($id)->post_content;
    $offset=strpos($source,'[fusion_title ');
    session_check($offset!==false,'Expected fixture heading missing.');
    return Edit::preview($id,['op'=>'replace_text','target'=>$offset,'text'=>$text]);
};
$body=static fn()=>get_post($id)->post_content;
$rename=static function(string $source,string $text):string{
    return preg_replace('~(\[fusion_title [^\]]+\])[^[]+(\[/fusion_title\])~','$1'.$text.'$2',$source,1);
};
$expect_conflict=static function(array $token,string $route,string $content,string $template='100-width.php')use($nonce,$raw){
    $before=$raw();
    $r=Edit::editor_submit($token,$route,$content,$nonce,$template);
    session_check($r['status']==='conflict'&&$r['http_status']===409&&$r['message']===Edit::CONFLICT&&$raw()===$before,
        'Stale request changed state or did not conflict: '.json_encode($r));
    return $r;
};
if($mode==='manual'){
    $old=Edit::editor_open($id);$original=$body();$meta=get_post_meta($id);
    $before=$raw();
    $bad=$old;$bad['version']++;
    $result=Edit::editor_submit($bad,'manual',$original,$nonce);
    session_check($result['status']==='refused'&&$result['reason']==='invalid_editor_proof'&&$raw()===$before,'Unsigned version change accepted.');
    $bad=$old;unset($bad['receipt']);
    $result=Edit::editor_submit($bad,'manual',$original,$nonce);
    session_check($result['status']==='refused'&&$raw()===$before,'Missing editor receipt accepted.');
    $result=Edit::editor_submit($old,'manual',$original,'invalid');
    session_check($result['status']==='refused'&&$raw()===$before,'Invalid nonce accepted.');
    $p=Edit::apply($replace('MCP newer heading'));
    session_check($p['status']==='updated'&&$p['version']===$old['version']+1,'Versioned MCP edit failed: '.json_encode($p));
    // A stale native form contains older content, Page Options and template.
    // The real edit_post path writes _edit_last before wp_update_post; this
    // synthetic save hook models the additional Builder metabox write.
    $hook_calls=0;
    $hook=static function($pid)use($id,&$hook_calls){if($pid===$id){$hook_calls++;update_post_meta($id,'_fusion',['layout'=>'stale-fixture']);}};
    add_action('save_post_page',$hook,99);
    $r=$expect_conflict($old,'manual',$original,'default');
    remove_action('save_post_page',$hook,99);
    session_check($r['reason']==='editor_version_conflict'&&$hook_calls===0,'Stale form entered native save hooks.');
    $stale_revert=$replace('Original fixture heading');
    $r=Edit::apply($replace('Intervening newer heading'));
    session_check($r['status']==='updated','Intervening MCP edit failed.');
    $before=$raw();$r=Edit::apply($stale_revert);
    session_check($r['reason']==='stale_snapshot'&&$raw()===$before,'Stale signed revert changed state.');
    $r=Edit::apply($replace('Original fixture heading'));
    session_check($r['status']==='updated'&&$body()===$original&&get_post_meta($id)===$meta,'Signed revert did not restore body/meta.');
    $r=$expect_conflict($old,'manual',$original);
    session_check($r['reason']==='editor_version_conflict'&&$raw()['version']===$old['version']+3,'ABA version was lost.');
    // Out-of-band page options and template changes are caught by the
    // fingerprint even when a route did not participate in version tracking.
    foreach(['_fusion'=>['layout'=>'out-of-band'],'_wp_page_template'=>'default'] as $key=>$value){
        $snapshot=Edit::editor_open($id);$prior=get_post_meta($id,$key,true);
        update_post_meta($id,$key,$value);
        $r=$expect_conflict($snapshot,'manual',$original);
        session_check($r['reason']==='editor_snapshot_conflict','Metadata-only snapshot change missed.');
        update_post_meta($id,$key,$prior);
    }
    $fresh=Edit::editor_open($id);$fresh_content=$rename($body(),'Fresh native editor heading');
    $hook=static function($pid)use($id){if($pid===$id){update_post_meta($id,'_fusion',['layout'=>'fresh-native']);}};
    add_action('save_post_page',$hook,99);
    $r=Edit::editor_submit($fresh,'manual',$fresh_content,$nonce,'default');
    remove_action('save_post_page',$hook,99);
    session_check($r['status']==='saved'&&$r['version']===$fresh['version']+1&&$body()===$fresh_content&&
        get_post_meta($id,'_fusion',true)===['layout'=>'fresh-native']&&get_post_meta($id,'_wp_page_template',true)==='default',
        'Fresh classic save did not commit body/metadata/version: '.json_encode($r));
    $expect_conflict($fresh,'manual',$original);
    // Only the synthetic fixture's own new lock is cleaned up so later test
    // modes can exercise the unattended MCP gate. Never a live lock bypass.
    delete_post_meta($id,'_edit_lock');
    echo "Native classic save boundary: same-user stale content and metadata refused, ABA version conflict, stale signed revert refused, metadata-only conflicts and fresh native save passed.\n";
    return;
}
if($mode==='cleanup'){
    session_check(get_post_status($id)==='draft'&&wp_trash_post($id)!==false&&get_post_status($id)==='trash','CI cleanup failed.');
    delete_option(Edit::VERSION_PREFIX.$id);echo "Versioned editor fixture cleanup passed.\n";return;
}
$route=str_starts_with($mode,'rest_')?'rest_autosave':'classic_autosave';
$revision_only=str_ends_with($mode,'_revision');
$old=Edit::editor_open($id);$old_content=$body();
$mcp_heading='MCP before '.$mode;
$p=Edit::apply($replace($mcp_heading));
session_check($p['status']==='updated'&&$p['version']===$old['version']+1,'MCP update before autosave failed: '.json_encode($p));
if($revision_only){
    $editor=get_user_by('login','ci-editor');
    update_post_meta($id,'_edit_lock',time().':'.$editor->ID);
    session_check(wp_check_post_lock($id)===$editor->ID,'Actual other-user lock not active.');
}else{session_check(!wp_check_post_lock($id),'Unexpected other-user lock.');}
$expect_conflict($old,$route,$old_content);
$fresh=Edit::editor_open($id);$before=$raw();
$proposed=$rename($body(),'Fresh '.$mode);
$r=Edit::editor_submit($fresh,$route,$proposed,$nonce);
if($revision_only){
    $after=$raw();
    session_check($r['status']==='revision_only'&&!$r['parent_updated']&&$r['version']===$fresh['version']&&
        $before['post']===$after['post']&&$before['meta']===$after['meta']&&$after['version']===$before['version']&&
        wp_is_post_autosave($r['revision_id'])===$id&&get_post($r['revision_id'])->post_content===$proposed,
        'Revision-only autosave changed parent or version: '.json_encode($r));
    $next=$rename($body(),'Second isolated '.$mode);
    $revision=$r['revision_id'];
    $r=Edit::editor_submit($fresh,$route,$next,$nonce);
    session_check($r['status']==='revision_only'&&$r['revision_id']===$revision&&
        $r['version']===$fresh['version']&&get_post($revision)->post_content===$next&&$body()===$before['post']['post_content'],
        'Isolated autosave update failed: '.json_encode($r));
    $expect_conflict($old,$route,$old_content);
    delete_post_meta($id,'_edit_lock'); // Only the CI-created synthetic lock.
    echo "Native ".$route.": stale revision-only submission refused; fresh per-user revision create/update isolated from parent and version.\n";
}else{
    session_check($r['status']==='saved'&&$r['parent_updated']&&$r['version']===$fresh['version']+1&&$body()===$proposed,
        'Parent autosave failed: '.json_encode($r));
    $expect_conflict($fresh,$route,$old_content);
    delete_post_meta($id,'_edit_lock'); // Own synthetic fixture bookkeeping.
    echo "Native ".$route.": stale parent autosave refused; fresh parent autosave committed one new version.\n";
}
