<?php
declare(strict_types=1);
// Synthetic lifecycle tests. No vendor code or WordPress installation required.
use AvadaMcp\Foundation\RegistryInspector;
function check(bool $ok,string $msg):void{if(!$ok){throw new RuntimeException($msg);}}
$mode=$argv[1]??'success';
define('FUSION_BUILDER_VERSION',$mode==='unsupported'?'3.18.0':'3.17.3');
define('REST_REQUEST',true);
$GLOBALS['counts']=['wp_loaded'=>$mode==='early'?0:1];
$GLOBALS['calls']=0;
$GLOBALS['user']=$mode!=='anonymous';
$GLOBALS['admin']=$mode!=='editor';
$GLOBALS['template']='Avada';
function get_template(){return $GLOBALS['template'];}
function is_user_logged_in(){return $GLOBALS['user'];}
function current_user_can($cap){return $cap==='manage_options'&&$GLOBALS['admin'];}
function is_admin(){return false;}
function did_action($name){return $GLOBALS['counts'][$name]??0;}
function has_action($name){global $mode;return $mode!=='missing_callbacks';}
function wp_strip_all_tags($v){return strip_tags($v);}
function fusion_builder_map(){}
class WP_Error{public function __construct(public $code,public $message){}}
function awb_maybe_init_element_maps(){
    global $mode;
    $GLOBALS['calls']++;
    $GLOBALS['counts']['fusion_builder_before_init']=1;
    $GLOBALS['all_fusion_builder_elements']=[
        'fusion_title'=>['name'=>'Title','params'=>[['param_name'=>'size','type'=>'radio_button_set','value'=>['1'=>'H1','2'=>'H2'],'default'=>'2']]],
    ];
    if($mode==='throw'){throw new RuntimeException('PRIVATE_EXCEPTION_SHOULD_NOT_ESCAPE');}
    if($mode==='incomplete'){return;}
    $GLOBALS['counts']['fusion_builder_wp_loaded']=1;
    if($mode==='empty'){$GLOBALS['all_fusion_builder_elements']=[];}
}
require __DIR__.'/../src/Foundation/SchemaProjection.php';
require __DIR__.'/../src/Foundation/RegistryInspector.php';
$inspector=new RegistryInspector();
$d=$inspector->diagnostics();
check(!$d['ready']&&$d['reason']==='registry_global_absent'&&!$d['native_initialization_attempted']&&$GLOBALS['calls']===0,'Passive diagnostic initialized registry.');
$list=$inspector->list_elements();
$expected=match($mode){
    'success'=>'native_helper_ready','throw'=>'native_helper_failed','incomplete'=>'incomplete_native_lifecycle','empty'=>'native_helper_returned_empty',
    'unsupported'=>'builder_version_not_reviewed_for_lazy_init','early'=>'wordpress_lifecycle_not_ready','missing_callbacks'=>'native_mapping_callbacks_unavailable',
    'editor','anonymous'=>'permission_denied',default=>throw new RuntimeException('Unknown test mode'),
};
check($list['registry_diagnostics']['native_initialization_result']===$expected,'Incorrect lazy initialization outcome for '.$mode);
check(!str_contains(json_encode($list),'PRIVATE_EXCEPTION'),'Exception leaked.');
$attempt=in_array($mode,['success','throw','incomplete','empty'],true);
check($GLOBALS['calls']===($attempt?1:0),'Helper executed unexpectedly or more than once.');
if($mode==='success'){
    check($list['registry_ready']&&$list['total']===1,'Native definitions not returned.');
    $schema=(new RegistryInspector())->element_schema('fusion_title');
    check(is_array($schema)&&$schema['fields'][0]['details']['choices'][0]['value']==='1','Native field schema not projected.');
    check($schema['schema_context']==='rest_native_definition_projection'&&!$schema['full_editor_processing_verified'],'REST projection mislabeled.');
}else{
    check(!$list['registry_ready']&&$list['total']===0,'Unavailable/partial registry exposed.');
    check((new RegistryInspector())->element_schema('fusion_title') instanceof WP_Error,'Unavailable schema accepted.');
}
check($GLOBALS['calls']===($attempt?1:0),'Repeated request-local initialization.');
check(!is_admin()&&!isset($GLOBALS['pagenow']),'Test unexpectedly changed editor context.');
if (in_array($mode,['success','unsupported'],true)) {
    // A preloaded registry still needs independent runtime and storage evidence.
    $components = ['font_size','line_height','letter_spacing','text_transform'];
    foreach (['title','text','button'] as $kind) {
        $tag = 'fusion_'.$kind;
        $choices = ['font-family'=>$kind.'_font'];
        foreach ($components as $name) $choices[str_replace('_','-',$name)] = $name;
        $group = ['param_name'=>'main_typography','type'=>'typography','global'=>true,'remove_from_atts'=>true,
            'choices'=>$choices,'default'=>array_fill_keys(array_keys($choices),'')];
        $definition = ['shortcode'=>$tag,'params'=>[$group],'subparam_map'=>array_fill_keys($components,'main_typography'),
            'defaults'=>array_fill_keys($components,'')];
        if ($kind === 'title') $definition['defaults']['text_transform'] = 'none';
        $project = static function (array $input) use ($tag,$inspector): array {
            $GLOBALS['all_fusion_builder_elements'] = [$tag=>$input];
            return $inspector->element_schema($tag);
        };
        $schema = $project($definition);
        $details = $schema['fields'][0]['details'];
        if ($mode==='unsupported') {
            check(!isset($details['component_fields']),'Unreviewed version inferred typography attributes.');
            continue;
        }
        check($details['type']==='typography' && $details['projection_source']==='reviewed_main_typography'
            && $details['component_fields']===$components && !$details['compound_value_edit_supported']
            && !array_diff($components,$schema['stored_attribute_hints']) && !$details['responsive'],
            'Reviewed typography mapping missing for '.$tag);
        $bad = [];
        foreach (['type'=>'dimension','responsive'=>true,'remove_from_atts'=>false,'dynamic_data'=>true,
                  'dependency'=>[['element'=>'layout']],'choices'=>['font-size'=>'private_field']+$choices] as $key=>$value) {
            $bad[] = ['params'=>[[$key=>$value]+$group]] + $definition;
        }
        $bad[] = ['params'=>[$group,$group]] + $definition;
        $bad[] = ['params'=>[$group,['param_name'=>'font_size','type'=>'textfield']]] + $definition;
        $bad[] = ['defaults'=>['line_height'=>null]+$definition['defaults']] + $definition;
        $bad[] = ['subparam_map'=>['letter_spacing'=>'other']+$definition['subparam_map']] + $definition;
        $bad[] = ['shortcode'=>'other'] + $definition;
        foreach ($bad as $input) {
            $schema = $project($input);
            check(!isset($schema['fields'][0]['details']['projection_source'])
                && !str_contains(json_encode($schema),'private_field'),'Unverified typography control or argument exposed.');
        }
    }
}
echo "Native lazy registry fixture: ".$mode." passed.\n";
