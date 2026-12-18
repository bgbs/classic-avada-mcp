<?php
declare(strict_types=1);
use AvadaMcp\Foundation\SchemaProjection;
use AvadaMcp\Foundation\GlobalDesign;
function check(bool $ok,string $message):void{if(!$ok){throw new RuntimeException($message);}}
class WP_Error {public function __construct(public $code,public $message){}}
function wp_strip_all_tags($v){return strip_tags($v);}
function get_template(){return $GLOBALS['theme']??'Avada';}
function get_option($key,$default){check($key==='fusion_options','Unexpected option store read.');return $GLOBALS['options'];}
class Avada {public static function get_option_name(){return 'fusion_options';}}
class Avada_Options {
    public static function get_option_fields(){
        return [
            'site_width'=>['id'=>'site_width','type'=>'dimension','default'=>'1200px','choices'=>['px','%']],
            'responsive'=>['id'=>'responsive','type'=>'radio-buttonset','default'=>'1','choices'=>['1'=>'On','0'=>'Off']],
            'mobile_zoom'=>['id'=>'mobile_zoom','type'=>'switch','default'=>'1','choices'=>['on'=>'On','off'=>'Off']],
            'link_hover_color'=>['id'=>'link_hover_color','type'=>'color-alpha','default'=>'#123456'],
            'layout'=>['id'=>'layout','type'=>'radio-buttonset','default'=>'wide','choices'=>['wide'=>'Wide','boxed'=>'Boxed']],
            'visibility_small'=>['id'=>'visibility_small','type'=>'slider','default'=>'640','choices'=>['min'=>0,'max'=>2000,'step'=>1]],
            'visibility_medium'=>['id'=>'visibility_medium','type'=>'slider','default'=>'1024','choices'=>['min'=>0,'max'=>2000,'step'=>1]],
            'focus_ring_offset'=>['id'=>'focus_ring_offset','type'=>'slider','default'=>'2','choices'=>['min'=>-8,'max'=>10,'step'=>1]],
            'focus_ring_style'=>['id'=>'focus_ring_style','type'=>'radio-buttonset','default'=>'custom','choices'=>['custom'=>'Custom','browser'=>'Browser Default']],
            'primary_color'=>['id'=>'primary_color','type'=>'color-alpha','default'=>'var(--awb-color5)'],
            'color_palette'=>['id'=>'color_palette','type'=>'color-palette','default'=>['color5'=>['color'=>'#123456','label'=>'Brand']]],
            'typography_sets'=>['id'=>'typography_sets','type'=>'typography-sets','default'=>['typography1'=>['label'=>'Headings','font-family'=>'Inter','font-size'=>'48px','font-weight'=>'600','api_key'=>'SECRET']]],
            'api_key'=>['id'=>'api_key','type'=>'text','default'=>'SECRET'],
        ];
    }
}
$GLOBALS['options']=['site_width'=>'1440px','mobile_zoom'=>'on','link_hover_color'=>'unsupported-native-encoding','api_key'=>'SECRET','color_palette'=>['color5'=>['color'=>'#abcdef','label'=>'Brand','secret'=>'SECRET']]];
require __DIR__.'/../src/Foundation/SchemaProjection.php';
require __DIR__.'/../src/Foundation/GlobalDesign.php';
$schema=SchemaProjection::field('size',['type'=>'select','default'=>'2','value'=>['1'=>'H1','2'=>'H2'],'dependency'=>[['param_name'=>'alignment','operator'=>'==','value'=>'center'],['param_name'=>'api_key','operator'=>'==','value'=>'SECRET']],'responsive'=>true,'dynamic_data'=>true]);
check($schema['default']==='2'&&count($schema['choices'])===2&&count($schema['dependencies'])===1&&$schema['responsive']&&$schema['dynamic_data_supported'],'Advanced schema projection failed.');
check(!str_contains(json_encode($schema),'SECRET'),'Sensitive dependency leaked.');
$projection=SchemaProjection::field('arbitrary',['type'=>'text','default'=>'SECRET','callback'=>fn()=>1]);
check(!isset($projection['default'])&&!isset($projection['callback']),'Unreviewed defaults or callbacks leaked.');
foreach(['#12345','rgb(999,0,0)','rgba(1,2,3,2)','url(https://example.invalid)','red;display:none'] as $bad){check(!SchemaProjection::color($bad),'Bad color accepted.');}
check(SchemaProjection::color('rgba(1,2,3,0.5)')&&SchemaProjection::color('var(--awb-color5)'),'Valid color rejected.');
$design=new GlobalDesign();
$r=$design->read(['site_width','visibility_small','primary_color','color_palette','typography_sets','focus_ring_style']);
check(is_array($r)&&count($r['items'])===6&&$r['items'][0]['source']==='stored'&&$r['items'][1]['source']==='schema_default','Design source semantics failed.');
check($r['items'][2]['value']==='var(--awb-color5)'&&$r['items'][3]['value']['color5']['color']==='#abcdef','Color tokens not preserved.');
check($r['items'][4]['value']['typography1']['font-family']==='Inter'&&$r['items'][5]['value']==='custom','Native typography/accessibility projection failed.');
check(!str_contains(json_encode($r),'SECRET'),'Design snapshot leaked secret.');
check($design->read(['api_key']) instanceof WP_Error,'Unallowlisted option read accepted.');
$changes=[['id'=>'site_width','value'=>'1280px'],['id'=>'visibility_small','value'=>768],['id'=>'primary_color','value'=>'#abcdef'],['id'=>'focus_ring_offset','value'=>-3],['id'=>'focus_ring_style','value'=>'browser']];
$before=$GLOBALS['options'];
$p=$design->preview($r['snapshot'],$changes);
check(is_array($p)&&count($p['changes'])===5&&!$p['persisted']&&$GLOBALS['options']===$before,'Valid preview failed or saved settings.');
foreach([
    [['id'=>'visibility_small','value'=>1200]],
    [['id'=>'visibility_medium','value'=>2001]],
    [['id'=>'focus_ring_offset','value'=>-9]],
    [['id'=>'color_palette','value'=>'anything']],
    [['id'=>'api_key','value'=>'anything']],
    [['id'=>'primary_color','value'=>'#12345']],
    [['id'=>'layout','value'=>'bad']],
    [['id'=>'layout','value'=>'wide'],['id'=>'layout','value'=>'boxed']],
] as $bad){check($design->preview($r['snapshot'],$bad) instanceof WP_Error,'Invalid preview accepted.');}
$bools=$design->read(['responsive','mobile_zoom','link_hover_color','site_width','color_palette']);
check($bools['items'][0]['normalized_boolean']===true&&$bools['items'][1]['normalized_boolean']===true,'Boolean read normalization failed.');
check($bools['items'][1]['preview_constraints']['normalized_choices']===['1','0'],'Switch choice normalization failed.');
check(!$bools['items'][2]['preview_supported']&&$bools['items'][2]['preview_reason']==='stored_or_default_value_uninterpretable','Unknown stored color not protected.');
check($bools['items'][3]['preview_constraints']['units']===['px','%']&&!$bools['items'][4]['preview_supported'],'Field preview policy missing.');
foreach([false,0,0.0,'0','off','no'] as $value){
    $p=$design->preview($bools['snapshot'],[['id'=>'responsive','value'=>$value],['id'=>'mobile_zoom','value'=>$value]]);
    check(is_array($p)&&$p['changes'][0]['after']==='0'&&$p['changes'][1]['after']==='0','False/disabled alias failed.');
}
foreach([true,1,1.0,'1','on','yes'] as $value){
    $p=$design->preview($bools['snapshot'],[['id'=>'mobile_zoom','value'=>$value]]);
    check(is_array($p)&&$p['changes'][0]['after']==='1','Enabled alias failed.');
}
foreach([0.5,2,-1,2.0,'0.0','1.0','maybe',''] as $bad){
    foreach(['responsive','mobile_zoom'] as $id){
        check($design->preview($bools['snapshot'],[['id'=>$id,'value'=>$bad]]) instanceof WP_Error,'Non-binary switch value accepted.');
    }
}
foreach(['80em','80rem','auto','inherit','100'] as $bad){
    check($design->preview($bools['snapshot'],[['id'=>'site_width','value'=>$bad]]) instanceof WP_Error,'Unadvertised site width unit or keyword accepted.');
}
check(is_array($design->preview($bools['snapshot'],[['id'=>'site_width','value'=>'80%']])),'Native percent unit rejected.');
check($design->preview($bools['snapshot'],[['id'=>'link_hover_color','value'=>'#abcdef']]) instanceof WP_Error,'Unsupported existing color overwritten in preview.');
$k=SchemaProjection::field('link_decoration_underline_offset',['type'=>'dimension','choices'=>['units'=>['px','em','rem']],'default'=>'auto']);
check($k['keywords']===['auto']&&$k['units']===['px','em','rem'],'Native default keyword not advertised.');
$dep=SchemaProjection::field('size',['type'=>'select','dependency'=>[['field'=>'layout','comparison'=>'==','value'=>'wide']]]);
check($dep['dependencies'][0]['field']==='layout','Native metabox dependency field not recognized.');
$GLOBALS['options']['site_width']='1500px';
check($design->preview($r['snapshot'],$changes) instanceof WP_Error,'Stale snapshot accepted.');
$GLOBALS['theme']='Other';
check($design->read() instanceof WP_Error,'Non-Avada theme accepted.');
echo "Advanced schema and global design contract tests passed.\n";
