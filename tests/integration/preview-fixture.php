<?php
// Disposable WordPress integration fixture. No Avada packages are bundled.
// Emulate only selected registered definitions and post-type names, then
// exercise actual WordPress abilities, post/meta storage and permissions.
function fixture_check($condition,$message){
    if(!$condition){throw new RuntimeException($message);}
}
function fusion_builder_map(){}
class Fusion_Data_PostMeta {const ROOT='_fusion';}
add_filter('template',static fn($name)=>'Avada');
$GLOBALS['all_fusion_builder_elements']=[
    'fusion_builder_container'=>['name'=>'Container','params'=>[
        ['param_name'=>'padding_top','type'=>'textfield','default'=>'20px'],
        ['param_name'=>'padding_top_small','type'=>'textfield','responsive'=>true],
    ]],
    'fusion_builder_row'=>['name'=>'Row','params'=>[]],
    'fusion_builder_column'=>['name'=>'Column','params'=>[]],
    'fusion_title'=>['name'=>'Title','params'=>[
        ['param_name'=>'size','type'=>'select','default'=>'2','value'=>['1'=>'H1','2'=>'H2','3'=>'H3']],
    ]],
    'fusion_text'=>['name'=>'Text','params'=>[]],
];
wp_set_current_user(get_user_by('login','ci-admin')->ID);
$source='[fusion_builder_container padding_top="20px" padding_top_small="10px"][fusion_builder_row][fusion_builder_column type="1_1"][fusion_title size="2"]Heading[/fusion_title][fusion_text]Text[/fusion_text][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
$id=wp_insert_post(['post_type'=>'page','post_title'=>'Synthetic preview fixture','post_status'=>'draft','post_content'=>$source],true);
fixture_check(!is_wp_error($id)&&$id>0,'Could not create disposable page.');
update_post_meta($id,'fusion_builder_status','active');
$meta=['layout'=>'boxed','seo_title'=>'Old SEO title','opaque_example'=>'keep'];
update_post_meta($id,'_fusion',$meta);
$call=static function($name,$args=[]){
    $result=wp_get_ability('classic-avada/'.$name)->execute($args);
    if(is_wp_error($result)){throw new RuntimeException($name.': '.$result->get_error_message());}
    return $result;
};
$original=get_post($id)->post_content;
$options=$call('get-page-options',['page_id'=>$id,'ids'=>['layout','seo_title']]);
fixture_check($options['items'][0]['value']==='boxed','Actual stored page option not returned.');
$changes=[['id'=>'seo_title','value'=>'New title'],['id'=>'layout','reset'=>true]];
$p=$call('preview-page-options',['page_id'=>$id,'snapshot'=>$options['snapshot'],'changes'=>$changes]);
fixture_check(!$p['persisted']&&count($p['changes'])===2,'Page Options preview incorrect.');
$gate=['kind'=>'page-options','page_id'=>$id,'before_hash'=>$options['snapshot'],'after_hash'=>$p['proposed_hash'],'operations'=>$changes,'receipt'=>$p['receipt']];
$verified=$call('verify-change-receipt',$gate);
fixture_check($verified['verified']&&!$verified['persisted']&&!$verified['write_supported'],'Receipt revalidation failed.');
$bad=$gate;$bad['operations'][0]['value']='Tampered';
fixture_check(is_wp_error(wp_get_ability('classic-avada/verify-change-receipt')->execute($bad)),'Tampered receipt accepted.');
$index=$call('inspect-page',['page_id'=>$id]);
$attributes=$call('inspect-element-attributes',['page_id'=>$id,'offset'=>0]);
fixture_check(count($attributes['attributes'])===2,'Native-shaped fixture attributes not discovered.');
$edits=[['offset'=>0,'attribute'=>'padding_top_small','value'=>'15px']];
$e=$call('preview-element-attributes',['page_id'=>$id,'source_hash'=>$index['source_hash'],'edits'=>$edits]);
fixture_check(!$e['persisted']&&$e['changes'][0]['after']==='15px','Responsive attribute preview failed.');
$ops=[['op'=>'replace_text','target'=>strpos($original,'[fusion_text]'),'text'=>'<p>New <strong>text</strong></p>']];
$s=$call('preview-page',['page_id'=>$id,'source_hash'=>$index['source_hash'],'operations'=>$ops]);
fixture_check(!$s['persisted']&&isset($s['receipt']),'Rich-text preview failed.');
$g=$call('verify-change-receipt',['kind'=>'page-structure','page_id'=>$id,'before_hash'=>$s['before_hash'],'after_hash'=>$s['after_hash'],'operations'=>$ops,'receipt'=>$s['receipt']]);
fixture_check($g['verified']&&!$g['write_supported'],'Structural receipt revalidation failed.');
register_post_type('fusion_form',['public'=>false,'show_ui'=>true,'supports'=>['title']]);
$form=wp_insert_post(['post_type'=>'fusion_form','post_title'=>'Synthetic form','post_status'=>'draft'],true);
fixture_check(!is_wp_error($form)&&$form>0,'Could not create fixture form.');
$list=$call('list-builder-objects',['family'=>'forms']);
fixture_check(in_array($form,array_column($list['items'],'id'),true),'Fixture form missing from inventory.');
fixture_check(get_post($id)->post_content===$original&&get_post_meta($id,'_fusion',true)===$meta,'A preview mutated the disposable WordPress page or metadata.');
// Deliberate external fixture change, not a plugin write.
update_post_meta($id,'_fusion',['layout'=>'wide']+$meta);
fixture_check(is_wp_error(wp_get_ability('classic-avada/verify-change-receipt')->execute($gate)),'Stale page option receipt accepted.');
wp_set_current_user(get_user_by('login','ci-editor')->ID);
fixture_check(is_wp_error(wp_get_ability('classic-avada/get-page-options')->execute(['page_id'=>$id])),'Editor access unexpectedly allowed.');
echo "Real WordPress fixture previews, signed receipt verification, stale/tampered rejection and database non-mutation passed.\n";
