<?php
/**
 * CI-only synthetic schema provider for the real WP ability/HTTP tests.
 * Copied to the disposable environment after other integration suites.
 * Never included in the distributable plugin or installed on staging.
 */
class Avada {
    public static function get_option_name(){return 'fusion_options';}
}
class Avada_Options {
    public static function get_option_fields(){
        return [
            'responsive'=>['id'=>'responsive','type'=>'radio-buttonset','default'=>'1','choices'=>['1'=>'On','0'=>'Off']],
            'mobile_zoom'=>['id'=>'mobile_zoom','type'=>'switch','default'=>'1','choices'=>['on'=>'On','off'=>'Off']],
            'site_width'=>['id'=>'site_width','type'=>'dimension','default'=>'1200px','choices'=>['px','%']],
        ];
    }
}
// Leave the real default theme's bootstrap alone. Only the synthetic
// fixture changes the theme identity after theme loading, in disposable CI.
add_action('init',static function(){
    add_filter('template',static fn($name)=>'Avada',PHP_INT_MAX);
},PHP_INT_MAX);


// Synthetic, request-local mapping lifecycle. Not the vendor implementation.
define('FUSION_BUILDER_VERSION','3.17.3');
function fusion_builder_map(){}
// Deliberately unusable small alignment query and usable medium query.
$GLOBALS['small_media_query']='screen and (max-width: 0px)';
$GLOBALS['medium_media_query']='screen and (max-width: 1024px)';
add_action('fusion_builder_before_init',static function(){
    $GLOBALS['all_fusion_builder_elements']=[
        'fusion_title'=>['name'=>'Title','defaults'=>['title_type'=>'text','size'=>'2','text_color'=>'','margin_top_small'=>'','class'=>'','content_align_medium'=>'','content_align_small'=>''],'params'=>[
            ['param_name'=>'size','type'=>'radio_button_set','default'=>'2','value'=>['1'=>'H1','2'=>'H2','3'=>'H3']],
            ['param_name'=>'content_align','type'=>'radio_button_set','responsive'=>['state'=>'large'],'value'=>['left'=>'Left','center'=>'Center']],
        ]],
        'fusion_text'=>['name'=>'Text','defaults'=>['text_color'=>'','id'=>''],'params'=>[
            ['param_name'=>'element_content','type'=>'tinymce','dynamic_data'=>true],
        ]],
    ];
});
add_action('fusion_builder_wp_loaded',static function(){
    $GLOBALS['all_fusion_builder_elements']+= [
        'fusion_builder_container'=>['name'=>'Container','defaults'=>['type'=>'flex','id'=>'','margin_bottom_small'=>''],'params'=>[
            ['param_name'=>'margin','type'=>'dimension','value'=>['margin_bottom'=>''],'responsive'=>['state'=>'large']],
            ['param_name'=>'padding_top','type'=>'textfield','default'=>'20px'],
            ['param_name'=>'padding_top_small','type'=>'textfield','responsive'=>['small']],
        ]],
        'fusion_builder_row'=>['name'=>'Row','params'=>[]],
        'fusion_builder_column'=>['name'=>'Column','defaults'=>['type'=>'1_1','type_medium'=>'','type_small'=>'1_1'],'params'=>[
            ['param_name'=>'type','type'=>'column_width','responsive'=>['state'=>'large','states'=>['large','medium','small']]],
        ]],
        'fusion_button'=>['name'=>'Button','defaults'=>['link'=>'','size'=>''],'params'=>[
            ['param_name'=>'link','type'=>'textfield'],
            ['param_name'=>'size','type'=>'radio_button_set','value'=>['small'=>'Small','large'=>'Large']],
        ]],
        'fusion_separator'=>['name'=>'Separator','params'=>[]],
        'fusion_alert'=>['name'=>'Alert','params'=>[]],
    ];
});
function awb_maybe_init_element_maps(){
    // Simulate both mapping phases; throw if the application calls twice.
    if(did_action('fusion_builder_before_init')||did_action('fusion_builder_wp_loaded')){
        throw new RuntimeException('Repeated synthetic initialization.');
    }
    do_action('fusion_builder_before_init');
    do_action('fusion_builder_wp_loaded');
}

// Synthetic render registration: callback must never be executed by preview.
add_action('init',static function(){
    foreach(['fusion_builder_container','fusion_builder_row','fusion_builder_column','fusion_title','fusion_text',
             'fusion_button','fusion_separator','fusion_alert'] as $tag){
        add_shortcode($tag,static function(){throw new RuntimeException('Preview unexpectedly rendered a shortcode.');});
    }
});
