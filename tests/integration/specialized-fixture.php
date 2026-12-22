<?php
// Run only in disposable CI. Real WordPress storage with synthetic Avada APIs.
function special_check($ok,$message){if(!$ok){throw new RuntimeException($message);}}
function fusion_builder_map(){}
function fusion_is_post_card($id){return get_post_type($id)==='fusion_element'&&has_term('post_cards','element_category',$id);}
class Fusion_Data_PostMeta{const ROOT='_fusion';}
class SyntheticLayoutRegistry{
    public function get_template_terms(){return ['header'=>'Header','page_title_bar'=>'Title Bar','content'=>'Content','footer'=>'Footer'];}
    public function get_registered_layouts(){return $GLOBALS['synthetic_layouts'];}
    public function get_layout_conditions(){return ['singular'=>['label'=>'Singular','conditions'=>[
        ['id'=>'all_pages','type'=>'singular','label'=>'All Pages'],
        ['id'=>'specific_page','type'=>'singular','label'=>'Specific Page','multiple'=>true],
    ]]];}
}
function Fusion_Template_Builder(){return new SyntheticLayoutRegistry();}
add_filter('template',static fn($name)=>'Avada');
wp_set_current_user(get_user_by('login','ci-admin')->ID);
foreach(['fusion_tb_layout','fusion_tb_section','fusion_form','awb_off_canvas','fusion_element','fusion_template'] as $type){
    register_post_type($type,['public'=>false,'show_ui'=>true,'supports'=>['title','editor']]);
}
register_taxonomy('fusion_tb_category','fusion_tb_section',['public'=>false]);
register_taxonomy('element_category','fusion_element',['public'=>false]);
foreach(['header','footer','page_title_bar','content'] as $term){wp_insert_term($term,'fusion_tb_category');}
foreach(['mega_menus','post_cards','normal'] as $term){wp_insert_term($term,'element_category');}
$make=static function($type,$title,$content=''){
    $id=wp_insert_post(['post_type'=>$type,'post_title'=>$title,'post_status'=>'publish','post_content'=>$content],true);
    special_check(!is_wp_error($id)&&$id>0,'Fixture creation failed: '.$type);
    return $id;
};
$call=static function($name,$args=[]){
    $r=wp_get_ability('classic-avada/'.$name)->execute($args);
    if(is_wp_error($r)){throw new RuntimeException($name.': '.$r->get_error_message());}
    return $r;
};
$reject=static function($name,$args){special_check(is_wp_error(wp_get_ability('classic-avada/'.$name)->execute($args)),'Unexpectedly accepted: '.$name);};
$layout=$make('fusion_tb_layout','Fixture Layout');
$header=$make('fusion_tb_section','Header A');$header2=$make('fusion_tb_section','Header B');$footer=$make('fusion_tb_section','Footer');
wp_set_object_terms($header,'header','fusion_tb_category');wp_set_object_terms($header2,'header','fusion_tb_category');wp_set_object_terms($footer,'footer','fusion_tb_category');
$GLOBALS['synthetic_layouts']=[$layout=>['data'=>['template_terms'=>['header'=>(string)$header],'conditions'=>['all_pages'=>['mode'=>'include','label'=>'All Pages']]]]];
$global=wp_json_encode(['template_terms'=>['header'=>(string)$header],'conditions'=>[]]);
update_option('fusion_tb_layout_default',$global);
$originalLayouts=$GLOBALS['synthetic_layouts'];
$g=$call('get-layout',['layout_id'=>0]);$a=$call('get-layout',['layout_id'=>$layout]);
special_check($g['is_global']&&$g['sections'][0]['section_id']===$header&&$a['conditions'][0]['mode']==='include','Layout read failed.');
$catalog=$call('list-layout-conditions');
special_check(count($catalog['items'])===2&&$catalog['items'][1]['requires_child'],'Native condition discovery failed.');
$changes=[['op'=>'assign','slot'=>'header','section_id'=>$header2],['op'=>'exclude','condition'=>'all_pages']];
$preview=$call('preview-layout',['layout_id'=>$layout,'snapshot'=>$a['snapshot'],'operations'=>$changes]);
special_check(!$preview['persisted']&&$preview['changes'][0]['after']===$header2&&$preview['changes'][1]['after']==='exclude','Layout proposal failed.');
$reject('preview-layout',['layout_id'=>$layout,'snapshot'=>$a['snapshot'],'operations'=>[['op'=>'assign','slot'=>'header','section_id'=>$footer]]]);
$reject('preview-layout',['layout_id'=>$layout,'snapshot'=>$a['snapshot'],'operations'=>[['op'=>'include','condition'=>'specific_page']]]);
$reject('preview-layout',['layout_id'=>0,'snapshot'=>$g['snapshot'],'operations'=>[['op'=>'include','condition'=>'all_pages']]]);
special_check($GLOBALS['synthetic_layouts']===$originalLayouts&&get_option('fusion_tb_layout_default')===$global,'Layout preview mutated data.');
$GLOBALS['synthetic_layouts'][$layout]['data']['conditions']['all_pages']['mode']='exclude';
$reject('preview-layout',['layout_id'=>$layout,'snapshot'=>$a['snapshot'],'operations'=>$changes]);

$mega=$make('fusion_element','Reusable Mega Menu','[fusion_text]Menu[/fusion_text]');
$card=$make('fusion_element','Product Card','[fusion_text]Card[/fusion_text]');
$normal=$make('fusion_element','Library Section','[fusion_text]Library[/fusion_text]');
wp_set_object_terms($mega,'mega_menus','element_category');wp_set_object_terms($card,'post_cards','element_category');wp_set_object_terms($normal,'normal','element_category');
$cards=$call('list-builder-objects',['family'=>'post_cards']);
special_check(array_column($cards['items'],'id')===[$card],'Post Card classification leaked another element.');
$megas=$call('list-builder-objects',['family'=>'mega_menus']);
special_check(array_column($megas['items'],'id')===[$mega],'Mega Menu classification failed.');
$menu=wp_create_nav_menu('Fixture Main Menu');
special_check(!is_wp_error($menu)&&$menu>0,'Menu creation failed.');
$top=wp_update_nav_menu_item($menu,0,['menu-item-title'=>'Products','menu-item-url'=>'https://example.invalid/products','menu-item-type'=>'custom','menu-item-status'=>'publish']);
$child=wp_update_nav_menu_item($menu,0,['menu-item-title'=>'Child','menu-item-url'=>'https://example.invalid/child','menu-item-type'=>'custom','menu-item-parent-id'=>$top,'menu-item-status'=>'publish']);
special_check(!is_wp_error($top)&&!is_wp_error($child)&&$top>0&&$child>0,'Menu item creation failed.');
$menuMeta=['select'=>'','highlight_label'=>'New','custom_internal'=>'keep'];
update_post_meta($top,'_menu_item_fusion_megamenu',$menuMeta);
$menuList=$call('list-menus');special_check(in_array($menu,array_column($menuList['menus'],'id'),true),'Menu missing.');
$m=$call('inspect-menu',['menu_id'=>$menu]);special_check(count($m['items'])===2,'Menu hierarchy missing.');
$proposal=$call('preview-menu-assignments',['menu_id'=>$menu,'snapshot'=>$m['snapshot'],'changes'=>[['item_id'=>$top,'mega_menu_id'=>$mega]]]);
special_check(!$proposal['persisted']&&$proposal['changes'][0]['after']===$mega,'Mega Menu assignment preview failed.');
$reject('preview-menu-assignments',['menu_id'=>$menu,'snapshot'=>$m['snapshot'],'changes'=>[['item_id'=>$child,'mega_menu_id'=>$mega]]]);
$reject('preview-menu-assignments',['menu_id'=>$menu,'snapshot'=>$m['snapshot'],'changes'=>[['item_id'=>$top,'mega_menu_id'=>$card]]]);
special_check(get_post_meta($top,'_menu_item_fusion_megamenu',true)===$menuMeta,'Menu preview mutated metadata.');
special_check($m['preview_blockers']===[],'Eligible menu has blockers.');
update_post_meta($top,'_menu_item_fusion_megamenu',['select'=>'unreviewed-format']+$menuMeta);
$blocked=$call('inspect-menu',['menu_id'=>$menu]);
special_check(!$blocked['preview_eligible']&&$blocked['preview_blockers'][0]['reason']==='assignment_encoding_unsupported','Menu exclusion not explained.');
special_check(!str_contains(json_encode($blocked),'unreviewed-format'),'Raw unsupported assignment exposed.');
update_post_meta($top,'_menu_item_fusion_megamenu',$menuMeta);

$GLOBALS['all_fusion_builder_elements']=[
    'fusion_builder_container'=>['name'=>'Container','params'=>[]],
    'fusion_form_text'=>['name'=>'Text Field','params'=>[]],
    'fusion_form_email'=>['name'=>'Email Field','params'=>[]],
];
$form=$make('fusion_form','Form','[fusion_builder_container][fusion_form_text name="first_name" default="PRIVATE_FORM_VALUE" /][fusion_form_email /][/fusion_builder_container]');
$panel=$make('awb_off_canvas','Panel','[fusion_text]Popup[/fusion_text]');
$formMeta=['form_border_radius'=>'4','form_actions'=>['database','url'],'notifications_enabled'=>'1',
    'notifications'=>[['notification_status'=>'1','email'=>'PRIVATE_RECIPIENT','email_message'=>'PRIVATE_MESSAGE']],
    'custom_headers'=>[['header_value'=>'PRIVATE_TOKEN']]];
$panelMeta=['type'=>'popup','width'=>'500px','frequency'=>'once','layout_conditions'=>[['mode'=>'include','private'=>'PRIVATE_CONDITION']]];
update_post_meta($form,'_fusion',$formMeta);update_post_meta($panel,'_fusion',$panelMeta);
$f=$call('get-builder-settings',['family'=>'forms','object_id'=>$form]);$fo=array_column($f['items'],null,'id');
special_check($fo['notifications']['value']['count']===1&&$fo['notifications']['value']['explicitly_enabled_count']===1,'Notification summary failed.');
special_check(!str_contains(json_encode($f),'PRIVATE_'),'Form sensitive configuration leaked.');
$encodedMeta=['form_type'=>'database_email','member_only_form'=>'yes','notifications'=>wp_json_encode($formMeta['notifications'])]+$formMeta;
update_post_meta($form,'_fusion',$encodedMeta);
$legacy=$call('get-builder-settings',['family'=>'forms','object_id'=>$form]);$lo=array_column($legacy['items'],null,'id');
special_check($lo['form_type']['value']==='database_email'&&$lo['member_only_form']['value']==='yes'&&$lo['notifications']['value']['count']===1,'Reviewed legacy/JSON form formats unavailable.');
special_check(!$lo['form_type']['preview_supported']&&!$lo['member_only_form']['preview_supported']&&!str_contains(json_encode($legacy),'PRIVATE_'),'Protected form values exposed or editable.');
update_post_meta($form,'_fusion',$formMeta);
$preview=$call('preview-builder-settings',['family'=>'forms','object_id'=>$form,'snapshot'=>$f['snapshot'],'changes'=>[['id'=>'form_border_radius','value'=>'8']]]);
special_check(!$preview['persisted']&&$preview['changes'][0]['after']==='8','Form appearance preview failed.');
$reject('preview-builder-settings',['family'=>'forms','object_id'=>$form,'snapshot'=>$f['snapshot'],'changes'=>[['id'=>'notifications_enabled','value'=>'0']]]);
$reject('preview-builder-settings',['family'=>'forms','object_id'=>$form,'snapshot'=>$f['snapshot'],'changes'=>[['id'=>'form_border_radius','value'=>'51']]]);
$p=$call('get-builder-settings',['family'=>'off_canvas','object_id'=>$panel]);$po=array_column($p['items'],null,'id');
special_check($po['layout_conditions']['value']['stored_items']===1&&!str_contains(json_encode($p),'PRIVATE_'),'Off Canvas rule summary failed.');
$proposal=$call('preview-builder-settings',['family'=>'off_canvas','object_id'=>$panel,'snapshot'=>$p['snapshot'],'changes'=>[['id'=>'width','value'=>'600px'],['id'=>'frequency','value'=>'session']]]);
special_check(!$proposal['persisted']&&count($proposal['changes'])===2,'Off Canvas preview failed.');
$structure=$call('inspect-builder-content',['family'=>'forms','object_id'=>$form]);
special_check($structure['form_field_candidates']===2&&!str_contains(json_encode($structure),'PRIVATE_'),'Form field inspection failed.');
$savedRegistry=$GLOBALS['all_fusion_builder_elements'];
$GLOBALS['all_fusion_builder_elements']=[];
$unknown=$call('inspect-builder-content',['family'=>'forms','object_id'=>$form]);
special_check(!$unknown['editor_registry_ready']&&$unknown['form_field_candidates']===null&&$unknown['registration_unknown_count']===3,'Unavailable registry mislabeled content as unregistered.');
$GLOBALS['all_fusion_builder_elements']=$savedRegistry;
$cardStructure=$call('inspect-builder-content',['family'=>'post_cards','object_id'=>$card]);
special_check($cardStructure['total']===1,'Card inspection failed.');
$reject('inspect-builder-content',['family'=>'post_cards','object_id'=>$normal]);
special_check(get_post_meta($form,'_fusion',true)===$formMeta&&get_post_meta($panel,'_fusion',true)===$panelMeta,'Specialized preview mutated metadata.');
update_post_meta($form,'_fusion',['unknown'=>'changed']+$formMeta);
$reject('preview-builder-settings',['family'=>'forms','object_id'=>$form,'snapshot'=>$f['snapshot'],'changes'=>[['id'=>'form_border_radius','value'=>'9']]]);
wp_set_current_user(get_user_by('login','ci-editor')->ID);
$reject('get-builder-settings',['family'=>'forms','object_id'=>$form]);
$reject('get-layout',['layout_id'=>0]);
echo "Specialized builder fixtures passed: layout, menus, Post Cards, form and off-canvas previews; no database mutation or sensitive data exposure.\n";
