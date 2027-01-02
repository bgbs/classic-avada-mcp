<?php
// Inspect and explicitly clean up only the two known successful CI drafts.
use AvadaMcp\Foundation\DraftWriter;
wp_set_current_user(get_user_by('login','ci-admin')->ID);
foreach(['CI HTTP draft','CI draft race'] as $title){
    $posts=get_posts(['post_type'=>'page','post_status'=>'draft','title'=>$title,'numberposts'=>2]);
    if(count($posts)!==1){throw new RuntimeException('Expected exactly one draft for fixture.');}
    $id=$posts[0]->ID;
    if($posts[0]->post_title!==$title||(int)$posts[0]->post_author!==get_current_user_id()||
        get_post_meta($id,'fusion_builder_status',true)!=='active'||!str_starts_with(get_post_meta($id,DraftWriter::MARKER,true),'_classic_avada_mcp_draft_v1_')){
        throw new RuntimeException('Wrong fixture ownership or Builder metadata.');
    }
    if(!wp_trash_post($id)||get_post_status($id)!=='trash'){throw new RuntimeException('Fixture-only trash failed.');}
}
echo "Independent WP-CLI storage/ownership and explicit cleanup of successful draft fixtures passed.\n";
