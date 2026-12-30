<?php
// Disposable local CI only. Coordinates two independent processes, not a
// deployed editor save route or an actual backup restore.
use AvadaMcp\Tests\LocalDraftEditExperiment as Edit;
use AvadaMcp\Foundation\DraftWriteGate;
require __DIR__.'/LocalDraftEditExperiment.php';
require_once ABSPATH.'wp-admin/includes/post.php';
function integrity_check($ok,$msg){if(!$ok){throw new RuntimeException($msg);}}
wp_set_current_user(get_user_by('login','ci-admin')->ID);
$id=(int)getenv('MCP_CI_INTEGRITY_ID');
define('CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE',$id);
integrity_check(DraftWriteGate::authorized()&&$id>0,'Integrity fixture scope unavailable.');
add_filter('theme_page_templates',static function(array $templates):array{
    $templates['100-width.php']='Synthetic full-width fixture';return $templates;
});
$mode=getenv('MCP_CI_INTEGRITY_MODE')?:'prepare';
$dir=getenv('MCP_CI_INTEGRITY_DIR');
$body=static fn()=>get_post($id)->post_content;
$preview=static function(string $text)use($id,$body){
    $offset=strpos($body(),'[fusion_title ');
    integrity_check($offset!==false,'Heading missing.');
    return Edit::preview($id,['op'=>'replace_text','target'=>$offset,'text'=>$text]);
};
$native_body=static fn($source)=>preg_replace('~(\[fusion_title [^\]]+\])[^[]+(\[/fusion_title\])~','$1Native winner heading$2',$source,1);
$raw=static function()use($id){
    global $wpdb;
    $p=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->posts} WHERE ID=%d",$id),ARRAY_A);
    $m=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->postmeta} WHERE post_id=%d ORDER BY meta_id",$id),ARRAY_A);
    $r=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->posts} WHERE post_parent=%d AND post_type='revision' ORDER BY ID",$id),ARRAY_A);
    $rm=$wpdb->get_results($wpdb->prepare("SELECT m.* FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} r ON r.ID=m.post_id WHERE r.post_parent=%d AND r.post_type='revision' ORDER BY m.meta_id",$id),ARRAY_A);
    $v=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",Edit::VERSION_PREFIX.$id));
    return ['post'=>$p,'meta'=>$m,'revisions'=>$r,'revision_meta'=>$rm,'version'=>$v];
};
if($mode==='state'){
    $s=$raw();
    echo json_encode(['digest'=>hash('sha256',serialize($s)),'post'=>hash('sha256',serialize($s['post'])),
        'meta'=>hash('sha256',serialize($s['meta'])),'revisions'=>hash('sha256',serialize([$s['revisions'],$s['revision_meta']])),
        'version'=>(int)$s['version'],'content'=>$s['post']['post_content']],JSON_THROW_ON_ERROR);
    return;
}
if($mode==='http_mcp'){
    $r=Edit::apply($preview('MCP latest HTTP heading'));
    integrity_check($r['status']==='updated','HTTP test MCP edit failed.');
    echo json_encode($r,JSON_THROW_ON_ERROR);return;
}
if($mode==='unguarded_lock'){
    // Model a native heartbeat renewal that didn't pass our adapter. This
    // is only fixture bookkeeping, not a live lock bypass.
    integrity_check(is_array(wp_set_post_lock($id)),'Native lock renewal failed.');
    echo "Native own-user lock renewed.\n";return;
}
if($mode==='other_lock'){
    $user=get_user_by('login','ci-editor');
    update_post_meta($id,'_edit_lock',time().':'.$user->ID);
    integrity_check(wp_check_post_lock($id)===$user->ID,'Other-user fixture lock not active.');
    echo "Synthetic other-user lock active.\n";return;
}
if($mode==='prepare'){
    // Each race has two independently signed operations for the same
    // original state. The expected body/version is never guessed.
    echo json_encode(['mcp'=>$preview('MCP winner heading'),
        'editor'=>Edit::editor_open($id),'native_body'=>$native_body($body()),
        'state_hash'=>hash('sha256',serialize($raw()))],JSON_THROW_ON_ERROR);
    return;
}
if($mode==='cleanup'){
    integrity_check(get_post_status($id)==='draft','Fixture unexpectedly published.');
    integrity_check(wp_trash_post($id)!==false&&get_post_status($id)==='trash','Fixture cleanup failed.');
    delete_option(Edit::VERSION_PREFIX.$id);
    echo "Integrity fixture cleanup passed.\n";return;
}
if($mode==='clear_lock'){
    // Only a known synthetic test fixture. Do not use against live locks.
    delete_post_meta($id,'_edit_lock');echo "Synthetic lock cleared.\n";return;
}
$proof=json_decode(file_get_contents($dir.'/proof.json'),true,32,JSON_THROW_ON_ERROR);
if($mode==='generation'){
    $before=$raw();
    integrity_check(hash('sha256',serialize($before))===$proof['state_hash'],'Generation test database was not identical.');
    $mcp=Edit::apply($proof['mcp']);
    $editor=Edit::editor_submit($proof['editor'],'manual',$proof['native_body'],wp_create_nonce('update-post_'.$id));
    $heartbeat=Edit::editor_heartbeat($proof['editor'],wp_create_nonce('update-post_'.$id));
    integrity_check($mcp['reason']==='stale_snapshot'&&$editor['reason']==='editor_generation_conflict'&&
        $heartbeat['reason']==='editor_generation_conflict'&&$raw()===$before,'Pre-rotation proof survived unchanged database.');
    $fresh=Edit::editor_open($id);
    integrity_check($fresh['version']===$proof['editor']['version']&&$fresh['generation']!==$proof['editor']['generation'],'External generation not independent of DB version.');
    $r=Edit::apply($preview('Post rotation heading'));
    integrity_check($r['status']==='updated','Fresh generation proof failed.');
    echo "Rotated external generation invalidated old editor, heartbeat and signed MCP edit/revert proof on identical stored state.\n";return;
}
if($mode==='missing_generation'){
    $before=$raw();$r=Edit::apply($proof['mcp']);
    $e=Edit::editor_submit($proof['editor'],'manual',$proof['native_body'],wp_create_nonce('update-post_'.$id));
    $h=Edit::editor_heartbeat($proof['editor'],wp_create_nonce('update-post_'.$id));
    integrity_check($r['status']==='refused'&&$e['status']==='refused'&&$h['status']==='refused'&&$raw()===$before,'Missing generation did not fail closed.');
    echo "Missing external generation refused every participating write.\n";return;
}
if($mode==='race_verify'){
    $winner=getenv('MCP_CI_RACE_LEADER');
    $current=$raw();
    $expected=$winner==='mcp'?'MCP winner heading':'Native winner heading';
    integrity_check(str_contains($current['post']['post_content'],$expected)&&
        (int)$current['version']===$proof['editor']['version']+1&&
        $current['post']['post_status']==='draft','Race winner or version was wrong.');
    // Native save can establish a lock. Only after the two test processes
    // have ended, clear that CI fixture lock and test the stale proof again.
    delete_post_meta($id,'_edit_lock');
    $before=$raw();
    $mcp=Edit::apply($proof['mcp']);
    $native=Edit::editor_submit($proof['editor'],'manual',$proof['native_body'],wp_create_nonce('update-post_'.$id));
    integrity_check($mcp['reason']==='stale_snapshot'&&$native['reason']==='editor_version_conflict'&&$before===$raw(),
        'Stale proof succeeded after synthetic lock release.');
    $r=Edit::apply($preview('Reset for next race'));
    integrity_check($r['status']==='updated','Signed reset failed.');
    echo "Mixed race winner, exact version and stale proofs after synthetic lock release passed.\n";return;
}
$kind=getenv('MCP_CI_RACE_KIND');$role=getenv('MCP_CI_RACE_ROLE');
integrity_check(in_array($kind,['mcp','native'],true)&&in_array($role,['leader','follower'],true),'Unknown race worker.');
$wait=static function(string $path):void{
    $deadline=microtime(true)+12;
    do{clearstatcache(true,$path);if(is_file($path)){return;}usleep(20000);}while(microtime(true)<$deadline);
    throw new RuntimeException('race_barrier_timeout');
};
add_action('classic_avada_ci_before_lock',static function($type,$post)use($kind,$role,$id,$dir,$wait){
    if($type!==$kind||$post!==$id||$role!=='follower'){return;}
    $wait($dir.'/leader_locked');
    file_put_contents($dir.'/follower_attempt','1');
},10,2);
add_action('classic_avada_ci_after_validation',static function($type,$post)use($kind,$role,$id,$dir,$wait){
    if($type!==$kind||$post!==$id||$role!=='leader'){return;}
    file_put_contents($dir.'/leader_locked','1');
    $wait($dir.'/follower_attempt');
    // The second process has reached the locking read while the first
    // holds it. A completed follower before release is a test failure.
    usleep(250000);
    clearstatcache(true,$dir.'/follower_done');
    if(is_file($dir.'/follower_done')){throw new RuntimeException('race_follower_did_not_wait');}
},10,2);
$result=$kind==='mcp'?Edit::apply($proof['mcp']):
    Edit::editor_submit($proof['editor'],'manual',$proof['native_body'],wp_create_nonce('update-post_'.$id));
if($role==='follower'){file_put_contents($dir.'/follower_done','1');}
echo json_encode($result,JSON_THROW_ON_ERROR);
