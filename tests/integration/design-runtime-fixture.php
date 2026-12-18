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
add_action('fusion_builder_before_init',static function(){
    $GLOBALS['all_fusion_builder_elements']=[
        'fusion_title'=>['name'=>'Title','defaults'=>['size'=>'2','text_color'=>'','margin_top_small'=>'','class'=>''],'params'=>[
            ['param_name'=>'size','type'=>'radio_button_set','default'=>'2','value'=>['1'=>'H1','2'=>'H2','3'=>'H3']],
        ]],
        'fusion_text'=>['name'=>'Text','defaults'=>['text_color'=>'','id'=>''],'params'=>[]],
    ];
});
add_action('fusion_builder_wp_loaded',static function(){
    $GLOBALS['all_fusion_builder_elements']+= [
        'fusion_builder_container'=>['name'=>'Container','params'=>[
            ['param_name'=>'padding_top','type'=>'textfield','default'=>'20px'],
            ['param_name'=>'padding_top_small','type'=>'textfield','responsive'=>['small']],
        ]],
        'fusion_builder_row'=>['name'=>'Row','params'=>[]],
        'fusion_builder_column'=>['name'=>'Column','params'=>[]],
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
