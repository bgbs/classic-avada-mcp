<?php
// Disposable CI only. Create a test page, then verify its bytes after HTTP previews.
$source='[fusion_builder_container padding_top="20px" padding_top_small="10px"][fusion_builder_row][fusion_builder_column type="1_1"][fusion_title size="2" text_color="#123456" margin_top_small="12px" class="hero"]Heading[/fusion_title][fusion_text text_color="#123456" id="intro"]Text[/fusion_text][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
$meta=['layout'=>'boxed','unrelated_fixture'=>'keep'];
$template='100-width.php';
wp_set_current_user(get_user_by('login','ci-admin')->ID);
if(getenv('MCP_VERIFY_REGISTRY_PAGE')==='1'){
    $id=(int)getenv('MCP_REGISTRY_PAGE_ID');
    if(get_post($id)->post_content!==$source||get_post_meta($id,'_fusion',true)!==$meta||
        get_post_meta($id,'fusion_builder_status',true)!=='active'||get_post_meta($id,'_wp_page_template',true)!==$template){
        throw new RuntimeException('HTTP registry preview modified actual page storage.');
    }
    echo "Actual page content and metadata remained unchanged after HTTP lazy-registry previews.\n";
}else{
    $id=wp_insert_post(['post_type'=>'page','post_title'=>'Synthetic lazy registry test','post_status'=>'draft','post_content'=>$source],true);
    if(is_wp_error($id)||$id<1){throw new RuntimeException('Fixture page creation failed.');}
    update_post_meta($id,'fusion_builder_status','active');
    update_post_meta($id,'_fusion',$meta);
    update_post_meta($id,'_wp_page_template',$template);
    echo $id;
}
