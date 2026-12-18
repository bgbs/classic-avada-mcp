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
