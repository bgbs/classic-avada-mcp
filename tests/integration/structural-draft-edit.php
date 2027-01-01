<?php
// Own synthetic page, CLI only. Never run on staging or ship in the plugin.
use AvadaMcp\Foundation\ChangeReceipt;
use AvadaMcp\Foundation\DraftWriteGate;
use AvadaMcp\Lab\DraftStore;
use AvadaMcp\Tests\LocalDraftEditExperiment as Edit;

require_once __DIR__.'/LocalDraftEditExperiment.php';
require_once dirname(__DIR__,2).'/lab/licensed/DraftStore.php';
function structural_check($ok,string $message):void {
    if(!$ok){throw new RuntimeException($message);}
}
structural_check(PHP_SAPI==='cli'&&defined('WP_CLI')&&WP_CLI===true&&
    DraftWriteGate::mode()==='explicit_local_only'&&!wp_using_ext_object_cache(),'Disposable local CLI required.');
structural_check(get_parent_class(Edit::class)===get_parent_class(DraftStore::class)
    &&DraftStore::VERSION_PREFIX!==Edit::VERSION_PREFIX,'Unexpected storage engine or version namespace.');
foreach(['apply','preview','editor_load','editor_submit','editor_heartbeat'] as $method){
    structural_check(!method_exists(DraftStore::class,$method),'Synthetic editor method in local package.');
}
$admin=get_user_by('login','ci-admin');
$editor=get_user_by('login','ci-editor');
structural_check($admin&&$editor,'Missing CI identities.');
wp_set_current_user($admin->ID);
structural_check(DraftWriteGate::authorized(),'CI owner required.');
add_filter('theme_page_templates',static fn(array $templates)=>$templates+['100-width.php'=>'Synthetic full-width fixture']);

$rich='<p>Preserve <strong>this block</strong></p>';
$plan=['title'=>'CI signed structural draft fixture','containers'=>[['columns'=>[['elements'=>[
    ['kind'=>'title','content'=>'Original heading','size'=>'2'],
    ['kind'=>'text','format'=>'rich','content'=>$rich],
]]]]]];
$create=wp_get_ability('classic-avada/preview-draft-page')->execute($plan);
structural_check(is_array($create),'Fixture plan unavailable.');
$created=wp_get_ability('classic-avada/create-draft-page')->execute([
    'plan'=>$plan,'policy_snapshot'=>$create['policy_snapshot'],'plan_hash'=>$create['plan_hash'],
    'receipt'=>$create['receipt'],'confirm_create'=>true,
]);
structural_check(is_array($created)&&$created['status']==='created','New fixture required.');
$id=$created['post_id'];
define('CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE',$id);
structural_check(add_option(Edit::VERSION_PREFIX.$id,'1','',false),'Missing version row.');
update_post_meta($id,'_fusion',['layout'=>'wide','unrelated_fixture'=>'preserve']);
update_post_meta($id,'_wp_page_template','100-width.php');
$baseline=Edit::native_snapshot($id);
$original=$baseline['post']['post_content'];
$hash=hash('sha256',$original);
$title='[fusion_title title_type="text" size="2"]Original heading[/fusion_title]';
$block='[fusion_text]'.$rich.'[/fusion_text]';
$column=strpos($original,'[fusion_builder_column ');
$heading=strpos($original,$title);
$text=strpos($original,$block);
structural_check(is_int($heading)&&is_int($text)&&is_int($column)&&str_contains($original,$title.$block),'Unexpected fixture layout.');

$updated='<p>Edited <strong>café</strong></p>';
$operations=[
    ['op'=>'update','target'=>$heading,'attribute'=>'size','value'=>'3'],
    ['op'=>'replace_text','target'=>$text,'text'=>$updated],
];
$preview=Edit::preview_edits($id,$hash,$operations);
$proof=$preview['proof'];
$scope=CLASSIC_AVADA_MCP_LOCAL_DRAFT_SCOPE+['page_ids'=>[$id]];
structural_check($baseline['scope_hash']===hash('sha256',serialize($scope))&&
    $proof['snapshot']===ChangeReceipt::snapshot('owned-draft-state-v2',[hash('sha256',serialize($baseline))]),
    'Signed snapshot omitted the normalized edit scope.');
$expected=str_replace(['size="2"',$rich],['size="3"',$updated],$original);
structural_check(!$preview['persisted']&&count($preview['changes'])===2&&hash('sha256',$expected)===$proof['after_hash']
    &&!isset($proof['confirm_edit'])&&!isset($proof['source']),'Preview did not describe the exact proposed change.');
$reject=static function(string $source,array $ops)use($id):void {
    try{Edit::preview_edits($id,$source,$ops);}
    catch(InvalidArgumentException|RuntimeException $e){return;}
    throw new RuntimeException('Invalid preview accepted.');
};
$reject(str_repeat('0',64),$operations);
$reject($hash,[$operations[0],$operations[0]]);
$reject($hash,[['op'=>'replace_text','target'=>$text,'text'=>'[unreviewed]']]);
$reject($hash,[['op'=>'replace_text','target'=>$text,'text'=>'<script>1</script>']]);
$reject($hash,[['op'=>'replace_text','target'=>$text,'text'=>str_repeat('é',2049)]]);
$reject($hash,[['op'=>'update','target'=>$heading,'attribute'=>'class','value'=>'3']]);
$reject($hash,[['op'=>'remove','target'=>$heading]]); // title_type is preserved in place.
$reject($hash,[['op'=>'insert','column'=>$column,'element'=>'fusion_code','text'=>'No']]);
$reject($hash,array_fill(0,21,$operations[0]));
structural_check(Edit::apply_edits($proof,false)['reason']==='confirmation_required','Missing confirmation accepted.');
structural_check(Edit::apply_edits($proof,'false')['reason']==='confirmation_required','String confirmation accepted.');
$bad=$proof;$bad['receipt']['expires_at']=time()-1;
structural_check(Edit::apply_edits($bad,true)['reason']==='invalid_receipt','Expired receipt accepted.');
$bad=$proof;$bad['operations']=array_reverse($operations);
structural_check(Edit::apply_edits($bad,true)['status']==='refused','Operation reorder accepted.');
$bad=$proof;$bad['operations'][1]['text']='Tampered';
structural_check(Edit::apply_edits($bad,true)['status']==='refused','Tampered text accepted.');
structural_check(Edit::revert_edits($proof,true)['status']==='refused','Edit proof usable for revert.');
wp_set_current_user($editor->ID);
structural_check(Edit::apply_edits($proof,true)['status']==='refused','Limited user accepted.');
wp_set_current_user($admin->ID);
update_post_meta($id,'_edit_lock',time().':'.$admin->ID);
$blocked=Edit::native_snapshot($id);
structural_check(Edit::apply_edits($proof,true)['reason']==='editor_lock_present'&&Edit::native_snapshot($id)===$blocked,'Own lock bypassed or changed.');
delete_post_meta($id,'_edit_lock'); // Test-only lock on this script's fixture.
$keep=static fn()=>count($baseline['revisions'])+$preview['new_revisions'];
add_filter('wp_revisions_to_keep',$keep);
structural_check(Edit::apply_edits($proof,true)['reason']==='revision_retention_insufficient','No undo slot reserved.');
remove_filter('wp_revisions_to_keep',$keep);
$interrupt=static function():void{throw new RuntimeException('private_hook_detail');};
add_action('classic_avada_before_draft_lock',$interrupt);
try{$refused=Edit::apply_edits($proof,true);}
finally{remove_action('classic_avada_before_draft_lock',$interrupt);}
structural_check($refused===['status'=>'refused','reason'=>'draft_save_interrupted'],'Callback details disclosed.');
structural_check(Edit::native_snapshot($id)===$baseline,'Preview or refused operation changed storage.');

// A hook changes Page Options after native persistence. The first-save
// baseline revision, if needed, must also disappear on rollback.
$mutate=static function($post)use($id):void {
    if((int)$post===$id){update_post_meta($id,'_fusion',['layout'=>'unexpected']);}
};
add_action('save_post_page',$mutate);
try{$rolled=Edit::apply_edits($proof,true);}
finally{remove_action('save_post_page',$mutate);}
structural_check($rolled['status']==='rolled_back'&&$rolled['reason']==='unexpected_metadata_or_settings_changed'
    &&Edit::native_snapshot($id)===$baseline,'Rollback did not restore the original state.');

$changeDate=static function($data,$postarr,$raw,$update)use($id){
    if($update&&(int)($raw['ID']??0)===$id){$data['post_date']='2036-07-01 02:00:00';}
    return $data;
};
add_filter('wp_insert_post_data',$changeDate,99,4);
try{$rolled=Edit::apply_edits($proof,true);}
finally{remove_filter('wp_insert_post_data',$changeDate,99);}
structural_check($rolled['status']==='rolled_back'&&$rolled['reason']==='native_preinsert_identity_changed'
    &&$rolled['selected_storage_verified']&&Edit::native_snapshot($id)===$baseline,'Draft date override survived.');

// JSON object property order is immaterial, while operation order is signed.
$proof['operations'][0]=array_reverse($proof['operations'][0],true);
$events=[];
$observe=static function(...$args)use(&$events):void{$events[]=$args;};
add_action('classic_avada_before_draft_lock',$observe,10,10);
try{$result=Edit::apply_edits($proof,true);}
finally{remove_action('classic_avada_before_draft_lock',$observe);}
structural_check($events===[[$id]],'Draft lock notification must carry only the page ID.');
structural_check($result['status']==='updated'&&$result['version']===2&&get_post($id)->post_content===$expected,
    'Batch update failed: '.($result['reason']??'result mismatch'));
$saved=Edit::native_snapshot($id);
structural_check($saved['meta']===$baseline['meta']&&count($saved['revisions'])===count($baseline['revisions'])+$preview['new_revisions']
    &&$saved['post']['post_status']==='draft','Unexpected metadata, status or native history.');
$undo=$result['revert_proof'];
$bad=$undo;$bad['revision_id']++;
structural_check(Edit::revert_edits($bad,true)['status']==='refused','Arbitrary revision selection accepted.');
structural_check(Edit::revert_edits($undo,false)['reason']==='confirmation_required','Revert bypassed confirmation.');
update_post_meta($id,'_fusion',['layout'=>'boxed']);
$intervening=Edit::native_snapshot($id);
structural_check(Edit::revert_edits($undo,true)['reason']==='stale_snapshot'&&Edit::native_snapshot($id)===$intervening,
    'Revert ignored intervening Page Options.');
update_post_meta($id,'_fusion',['layout'=>'wide','unrelated_fixture'=>'preserve']);
structural_check(Edit::apply_edits($proof,true)['reason']==='stale_snapshot'&&Edit::native_snapshot($id)===$saved,'Replay changed storage.');
$restored=Edit::revert_edits($undo,true);
structural_check($restored['status']==='reverted'&&$restored['version']===3&&get_post($id)->post_content===$original
    &&$restored['revision_count']===count($saved['revisions'])+1,'Initial content not restored byte for byte.');

$inserted='[fusion_title size="3"]Inserted[/fusion_title]';
$cases=[
    [['op'=>'insert','column'=>$column,'before'=>$heading,'element'=>'fusion_title','text'=>'Inserted','size'=>'3'],$inserted.$title.$block],
    [['op'=>'duplicate','target'=>$text,'column'=>$column,'before'=>$heading],$block.$title.$block],
    [['op'=>'move','target'=>$text,'column'=>$column,'before'=>$heading],$block.$title],
    [['op'=>'remove','target'=>$text],$title],
];
foreach($cases as [$operation,$leaves]){
    $preview=Edit::preview_edits($id,$hash,[$operation]);
    structural_check($preview['new_revisions']===1,'Usable baseline revision ignored.');
    $edit=Edit::apply_edits($preview['proof'],true);
    $wanted=str_replace($title.$block,$leaves,$original);
    structural_check($edit['status']==='updated'&&get_post($id)->post_content===$wanted,'Wrong bytes after '.$operation['op']);
    if($operation['op']==='insert'){
        // A later edit and undo restore the exact body, but invalidate the older revert.
        $next=Edit::preview_edits($id,hash('sha256',$wanted),[['op'=>'replace_text','target'=>$heading,'text'=>'Intervening']]);
        $second=Edit::apply_edits($next['proof'],true);
        structural_check($second['status']==='updated'&&Edit::revert_edits($second['revert_proof'],true)['status']==='reverted'
            &&get_post($id)->post_content===$wanted,'Intervening edit round trip failed.');
        $prior=Edit::native_snapshot($id);
        structural_check(Edit::revert_edits($edit['revert_proof'],true)['reason']==='stale_snapshot'
            &&Edit::native_snapshot($id)===$prior,'Stale revert after content restoration accepted.');
        $remove=Edit::preview_edits($id,hash('sha256',$wanted),[['op'=>'remove','target'=>$heading]]);
        structural_check(Edit::apply_edits($remove['proof'],true)['status']==='updated','Freshly approved removal failed.');
    }else{
        structural_check(Edit::revert_edits($edit['revert_proof'],true)['status']==='reverted','Signed revert failed.');
    }
    $state=Edit::native_snapshot($id);
    structural_check($state['post']['post_content']===$original&&$state['meta']===$baseline['meta'],'Original bytes or metadata lost.');
}

// A registered visual attribute must survive edits, without becoming clonable.
$styled=str_replace('title_type="text"','title_type="text" text_color="#123456" class="hero" margin_top_small="8px"',$original);
structural_check(wp_update_post(wp_slash(['ID'=>$id,'post_content'=>$styled,'edit_date'=>true]),true)===$id,'Styled fixture preparation failed.');
$styledHash=hash('sha256',$styled);
$reject($styledHash,[['op'=>'duplicate','target'=>$heading,'column'=>$column]]);
$change=Edit::preview_edits($id,$styledHash,[$operations[0]]);
$edit=Edit::apply_edits($change['proof'],true);
structural_check($edit['status']==='updated'&&get_post($id)->post_content===str_replace('size="2"','size="3"',$styled)
    &&Edit::revert_edits($edit['revert_proof'],true)['status']==='reverted'&&get_post($id)->post_content===$styled,'Styled title damaged.');

// This edit shrinks a ~109 KiB body by ~60 KiB. The update fits, but its
// inverse needs the full original bytes in BOTH parent and new revision.
$grow=static function(int $blocks,string $letter)use($id,$styled):void {
    $leaf='[fusion_text]'.str_repeat($letter,4000)."[/fusion_text]\n";
    $close='[/fusion_builder_column]';
    $source=str_replace($close,str_repeat($leaf,$blocks).$close,$styled);
    structural_check(wp_update_post(wp_slash(['ID'=>$id,'post_content'=>$source,'edit_date'=>true]),true)===$id
        &&get_post($id)->post_content===$source,'Native history setup failed.');
};
$checkBudget=static function(string $reason)use($id):void {
    $before=Edit::native_snapshot($id);
    $source=$before['post']['post_content'];
    $offset=strpos($source,'[fusion_text]');
    $ops=[];
    for($i=0;$i<15;$i++){
        $offset=strpos($source,'[fusion_text]',$offset+1);
        structural_check(is_int($offset),'Missing large fixture leaf.');
        $ops[]=['op'=>'remove','target'=>$offset];
    }
    $preview=Edit::preview_edits($id,hash('sha256',$source),$ops);
    $result=Edit::apply_edits($preview['proof'],true);
    structural_check($result['status']==='rolled_back'&&$result['reason']===$reason&&!isset($result['revert_proof'])
        &&$result['selected_storage_verified']&&Edit::native_snapshot($id)===$before&&get_post($id)->post_content===$source,
        'Missing verified rollback for '.$reason.': '.($result['reason']??$result['status']));
};
$grow(11,'a');
$grow(27,'b');
$grow(27,'c');
// Leave room for the edit, but less than the ~158 kB net history growth
// of a complete edit/revert pair. This isolates the total snapshot limit.
$pad=1048576-145000-strlen(serialize(Edit::native_snapshot($id)));
structural_check($pad>0&&$pad<=520000&&add_post_meta($id,'_ci_revert_padding',str_repeat('x',$pad),true),
    'Snapshot budget setup failed.');
$checkBudget('revert_snapshot_budget_exceeded');
structural_check(delete_post_meta($id,'_ci_revert_padding'),'Snapshot padding cleanup failed.');
// With the padding removed, only the serialized revision rows exceed their cap.
$grow(27,'d');
$checkBudget('revert_revision_budget_exceeded');
structural_check(wp_trash_post($id)!==false&&get_post_status($id)==='trash','Known CI fixture cleanup failed.');
delete_option(Edit::VERSION_PREFIX.$id);
echo "Signed structural edits, exact revision-backed revert, styling, ownership, lock, stale state, rollback and count/byte retention checks passed.\n";
