<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

/** Discover native object families without assuming absent plugins are loaded. */
final class BuilderInventory {
    private const FAMILIES=[
        'layouts'=>'fusion_tb_layout','layout_sections'=>'fusion_tb_section',
        'forms'=>'fusion_form','off_canvas'=>'awb_off_canvas',
        'library'=>'fusion_element','templates'=>'fusion_template',
        'mega_menus'=>'fusion_element','post_cards'=>'fusion_element',
    ];

    public static function families():array{return array_keys(self::FAMILIES);}

    public function inspect():array{
        $active=strtolower(get_template())==='avada';
        $rows=[];
        foreach(self::FAMILIES as $family=>$type){
            $ready=$active&&post_type_exists($type);
            if($family==='mega_menus'){$ready=$ready&&taxonomy_exists('element_category')&&is_object(get_term_by('slug','mega_menus','element_category'));}
            if($family==='post_cards'){$ready=$ready&&taxonomy_exists('element_category')&&function_exists('fusion_is_post_card')&&is_object(get_term_by('name','post_cards','element_category'));}
            $rows[]=['family'=>$family,'post_type'=>$type,'registered'=>$ready,'write_supported'=>false];
        }
        return ['classic_theme_active'=>$active,'families'=>$rows,'scope'=>'registration_only_not_feature_certification'];
    }

    public function listing(string $family,int $offset=0,int $limit=25){
        if(strtolower(get_template())!=='avada'||!isset(self::FAMILIES[$family])||!post_type_exists(self::FAMILIES[$family])){
            return new \WP_Error('avada_mcp_builder_unavailable','Native builder object family is not registered.');
        }
        $type=self::FAMILIES[$family];
        $args=['post_type'=>$type,'post_status'=>['publish','draft','pending','private','future'],'posts_per_page'=>max(1,min(50,$limit)),
            'offset'=>max(0,$offset),'orderby'=>'ID','order'=>'ASC','no_found_rows'=>true,'suppress_filters'=>false];
        if($family==='mega_menus'){
            if(!taxonomy_exists('element_category')||!is_object(get_term_by('slug','mega_menus','element_category'))){
                return new \WP_Error('avada_mcp_builder_unavailable','Mega Menu classification unavailable.');
            }
            $args['tax_query']=[['taxonomy'=>'element_category','field'=>'slug','terms'=>['mega_menus']]];
        }
        if($family==='post_cards'){
            $term=taxonomy_exists('element_category')?get_term_by('name','post_cards','element_category'):false;
            if(!is_object($term)||!isset($term->term_id)||!function_exists('fusion_is_post_card')){
                return new \WP_Error('avada_mcp_builder_unavailable','Post Card classification unavailable.');
            }
            $args['tax_query']=[['taxonomy'=>'element_category','field'=>'term_id','terms'=>[(int)$term->term_id]]];
        }
        $posts=get_posts($args);$items=[];
        foreach($posts as $p){
            if(!$p instanceof \WP_Post||$p->post_type!==$type||!current_user_can('read_post',$p->ID)||!current_user_can('edit_post',$p->ID)){continue;}
            if($family==='post_cards'&&!fusion_is_post_card($p->ID)){continue;}
            $row=['id'=>$p->ID,'title'=>SchemaProjection::label($p->post_title),'status'=>$p->post_status,'modified_gmt'=>$p->post_modified_gmt];
            $tax=$type==='fusion_element'?'element_category':($type==='fusion_tb_section'?'fusion_tb_category':null);
            if($tax&&taxonomy_exists($tax)){
                $terms=wp_get_object_terms($p->ID,$tax,['fields'=>'slugs']);
                if(is_array($terms)){$row['category_slugs']=array_values(array_filter($terms,[SchemaProjection::class,'identifier']));}
            }
            $items[]=$row;
        }
        return ['family'=>$family,'post_type'=>$type,'items'=>$items,'offset'=>$offset,'next_offset'=>count($posts)===$args['posts_per_page']?$offset+count($posts):null,
            'scope'=>$family==='library'?'all_reusable_fusion_elements_including_specialized_categories':'registered_objects_only','write_supported'=>false];
    }
}
