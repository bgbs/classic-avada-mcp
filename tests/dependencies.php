<?php
declare(strict_types=1);
use AvadaMcp\Foundation\SchemaProjection;
use AvadaMcp\Foundation\RegistryInspector;
function check(bool $ok,string $msg):void{if(!$ok){throw new RuntimeException($msg);}}
function wp_strip_all_tags($v){return strip_tags($v);}
function get_template(){return 'Avada';}
function fusion_builder_map(){}
class WP_Error {public function __construct(public $code,public $message){}}
define('FUSION_BUILDER_VERSION','3.17.3');
require __DIR__.'/../src/Foundation/SchemaProjection.php';
require __DIR__.'/../src/Foundation/RegistryInspector.php';
$rule=static fn($name,$value,$op='==')=>['element'=>$name,'value'=>$value,'operator'=>$op];
$d=SchemaProjection::field('layout',['type'=>'select','or'=>false,'dependency'=>[
    ['conditions'=>[$rule('source','posts','='),$rule('post_type','product')]],
    ['or'=>true,'conditions'=>[$rule('source','terms'),$rule('source','archive')]]
]]);
$x=$d['dependency_expression'];
check($x['logic']==='any'&&$x['children'][0]['logic']==='all'&&$x['children'][1]['logic']==='any','Native group logic lost.');
check($x['children'][0]['children'][0]['operator']==='='&&$d['dependency_projection_complete']&&!isset($d['dependencies']),'Grouped expression flattened or operator changed.');
$scoped=SchemaProjection::field('alignment',['type'=>'select','dependency'=>[
    ['element'=>'fusion_builder_container','param'=>'type','value'=>'flex','operator'=>'=='],
    $rule('parent_size','large'),$rule('_post_type_edited','page')
]]);
$r=$scoped['dependency_expression']['children'];
check($r[0]['reference']===['scope'=>'ancestor_container','element'=>'fusion_builder_container','field'=>'type'],'Ancestor parameter lost.');
check($r[1]['reference']['scope']==='parent'&&$r[1]['reference']['field']==='size'&&$r[2]['reference']['scope']==='editor_context','Context reference lost.');
$protected=SchemaProjection::field('size',['type'=>'select','dependency'=>[$rule('api_token','SECRET'),['element'=>'layout','operator'=>'unknown','value'=>'SECRET']]]);
check(!$protected['dependency_projection_complete']&&!str_contains(json_encode($protected),'SECRET'),'Protected/unsupported rule leaked or marked complete.');
$mixed=SchemaProjection::field('size',['type'=>'select','dependency'=>[['conditions'=>[$rule('size','2')]],$rule('size','3')]]);
check(!$mixed['dependency_projection_complete'],'Mixed group falsely supported.');
$GLOBALS['all_fusion_builder_elements']=['fusion_title'=>['name'=>'Title','params'=>[
    ['param_name'=>'border_sizes','type'=>'dimension','value'=>['border_sizes_top'=>'','border_sizes_bottom'=>'']],
    ['param_name'=>'border_color','type'=>'colorpickeralpha','default'=>'#123456','or'=>true,'dependency'=>[$rule('border_sizes_top','','!='),$rule('border_sizes_bottom','','!='),$rule('unknown','1')]],
    ['param_name'=>'layout','type'=>'select','dependency'=>[$rule('border_color','1')]]
]]];
$i=new RegistryInspector();$s=$i->element_schema('fusion_title');
$fields=array_column($s['fields'],null,'id');$refs=$fields['border_color']['details']['dependency_expression']['children'];
check($refs[0]['reference']['component_of']==='border_sizes'&&$refs[1]['reference']['resolution']==='composite_component'&&$refs[2]['reference']['resolution']==='unresolved_in_rest_projection','Composite resolution failed.');
check($fields['border_color']['details']['dependency_resolution_status']==='incomplete'&&$fields['border_color']['details']['dependency_reference_summary']['unresolved']===1,'Unresolved reference marked complete.');
check($fields['layout']['details']['dependency_resolution_status']==='local_references_resolved','Local resolution status missing.');
check($fields['border_color']['details']['default']==='#123456','Native alpha color default omitted.');
check($fields['layout']['details']['dependency_expression']['children'][0]['reference']['resolution']==='local_field','Local resolution failed.');
$b=$i->element_schemas(['fusion_title','missing']);check(count($b['items'])===2&&$b['items'][0]['schema']===$s&&$b['items'][1]['error']==='element_unavailable','Batch schema mismatch.');
check($i->element_schemas(['fusion_title','fusion_title']) instanceof WP_Error,'Duplicate batch accepted.');
check($i->element_schemas(array_map(static fn($v)=>'id'.$v,range(1,9))) instanceof WP_Error,'Oversized batch accepted.');
$GLOBALS['all_fusion_builder_elements']['fusion_table']=['name'=>'Table','params'=>[
    'fusion_margin_placeholder'=>['param_name'=>'margin','value'=>['margin_top'=>'','margin_right'=>'','margin_bottom'=>'','margin_left'=>'']]
]];
$t=$i->element_schema('fusion_table')['fields'][0];
check($t['type']==='dimension'&&count($t['details']['component_fields'])===4&&$t['details']['editor_expansion_required']&&!$t['details']['compound_value_edit_supported'],'Table margin placeholder not projected safely.');
$GLOBALS['all_fusion_builder_elements']['fusion_table']['params']['fusion_margin_placeholder']['value']['margin_top']='opaque';
check($i->element_schema('fusion_table')['fields'][0]['type']==='unknown','Unsupported margin placeholder guessed.');
$GLOBALS['all_fusion_builder_elements']['fusion_post_cards']=['name'=>'Post Cards','defaults'=>['post_type'=>'post'],'params'=>[
    ['param_name'=>'out_of_stock','type'=>'select','dependency'=>[$rule('post_type','product')]],
    ['param_name'=>'columns','type'=>'range','min'=>'-1','max'=>'6','step'=>'0.5','responsive'=>['state'=>'large']]
]];
$pc=$i->element_schema('fusion_post_cards');$pf=array_column($pc['fields'],null,'id');
check($pc['editor_generated_field_hints']['post_type']['availability']==='editor_generated'&&!$pc['editor_generated_field_hints']['post_type']['choices_available']&&!isset($pf['post_type']),'Invented live Post Type selector.');
check($pf['out_of_stock']['details']['dependency_resolution_status']==='requires_editor_context'&&$pf['out_of_stock']['details']['dependency_reference_summary']['context_required']===1,'Known editor-only dependency not distinguished.');
check($pf['columns']['details']['responsive_value_semantics']['sentinels']===[['value'=>'0','meaning'=>'automatic_breaking'],['value'=>'-1','meaning'=>'inherit_larger_state']],'Column sentinel semantics lost.');
unset($GLOBALS['all_fusion_builder_elements']['fusion_post_cards']['defaults']);
$pf=array_column($i->element_schema('fusion_post_cards')['fields'],null,'id');
check($pf['out_of_stock']['details']['dependency_resolution_status']==='incomplete','Unattested editor control incorrectly resolved.');
echo "Grouped dependency projection, scoped references, composite fields and batched schemas passed.\n";
