<?php
declare(strict_types=1);
use AvadaMcp\Avada\DraftPlan;
use AvadaMcp\Avada\NativeLayout;
use AvadaMcp\Foundation\DraftWriter;
use AvadaMcp\Foundation\DraftPreview;

foreach (['LosslessDocument','RichText','DraftPlan','DynamicBindings','AttributeEditor','NativeLayout'] as $name) {
    require __DIR__.'/../src/Avada/'.$name.'.php';
}
foreach (['SchemaProjection','DraftPreview','DraftWriter'] as $name) {
    require __DIR__.'/../src/Foundation/'.$name.'.php';
}
function check(bool $condition,string $msg):void{
    if(!$condition)throw new RuntimeException($msg);
}
function rejected(callable $run,string $msg):void{
    try{$run();}catch(InvalidArgumentException|RuntimeException $e){return;}
    throw new RuntimeException($msg);
}
$schemas=[];
foreach(array_merge(DraftPlan::TAGS,NativeLayout::TAGS) as $tag){
    $schemas[$tag]=['id'=>$tag,'render_shortcode_registered'=>true,'stored_attribute_hints'=>[],'fields'=>[]];
}
$schemas['fusion_builder_container']['stored_attribute_hints']=['type','id','padding_top_small'];
$schemas['fusion_builder_container']['fields']=[
    ['id'=>'padding','details'=>['type'=>'dimension','component_fields'=>['padding_top'],'responsive'=>true]],
    ['id'=>'flex_wrap','details'=>['type'=>'select','choices'=>[['value'=>'nowrap']]]],
];
$schemas['fusion_builder_column']['stored_attribute_hints']=['type','type_small','type_medium'];
$schemas['fusion_builder_column']['fields']=[
    ['id'=>'type','details'=>['type'=>'column_width','responsive'=>true]],
    ['id'=>'background_color','details'=>['type'=>'colorpicker']],
    ['id'=>'width','details'=>['type'=>'textfield']],
];
$schemas['fusion_title']['stored_attribute_hints']=['title_type','size'];
$schemas['fusion_title']['fields']=[['id'=>'size','details'=>['choices'=>[['value'=>'2'],['value'=>'3']]]]];
$schemas['fusion_button']['stored_attribute_hints']=['link','size'];
$schemas['fusion_button']['fields']=[['id'=>'size','details'=>['type'=>'select','choices'=>[['value'=>'large']]]]];
$button=['kind'=>'button','anchor'=>'#walk','content'=>'See details','design'=>[['attribute'=>'size','value'=>'large']]];
$row=[
    'id'=>'walk','design'=>[['attribute'=>'padding_top_small','value'=>'12px']],
    'widths'=>['small'=>['1_1','1_1'],'large'=>['2_3','1_3'],'medium'=>['1_2','1_2']],
    'columns'=>[
        ['design'=>[['attribute'=>'background_color','value'=>'#123456']],
            'elements'=>[['kind'=>'title','content'=>'Travel & walk'],['kind'=>'text','format'=>'rich','content'=>'<p>A <strong>walk</strong></p>'],$button]],
        ['elements'=>[['kind'=>'separator'],['kind'=>'alert','content'=>'Bring water']]],
    ],
];
$plan=['title'=>'Layout','layout'=>'responsive','containers'=>[$row]];
$compile=static fn($input,$maps)=>DraftPlan::compile($input,$maps,true);
$r=$compile($plan,$schemas);
check($r['counts']['shortcode_nodes']===9 && $r['counts']['elements']===5,'Element counts');
$source=$r['post']['post_content'];
check(str_contains($source,'type="2_3" type_medium="1_2" type_small="1_1" background_color="#123456"') &&
    str_contains($source,'padding_top_small="12px"') && str_contains($source,'Travel &amp; walk') &&
    str_contains($source,'[fusion_separator /]') && str_contains($source,'[fusion_button link="#walk" size="large"]'),
    'Generated attributes or content differ');
check($r===$compile($r['normalized_plan'],$schemas),'Object order changes normalization');
check(hash('sha256',$source)===$r['source_hash'] && strlen($source)===$r['source_bytes'],'Source integrity');
rejected(fn()=>DraftPlan::compile($plan,$schemas),'Responsive input reached the writer compiler');
$writer=DraftWriter::input_schema()['properties']['plan'];
check(!isset($writer['properties']['layout']) && !str_contains(json_encode($writer),'button') &&
    !str_contains(json_encode($writer),'design') && !str_contains(json_encode($writer),'widths'),'Draft creation schema expanded');
check(isset(DraftPreview::verification_schema()['properties']['plan']['properties']['layout']),'Preview grammar missing');
$altered=$schemas;
$altered['fusion_button']['fields'][0]['details']['choices'][]=['value'=>'small'];
$new=$compile($plan,$altered);
check($new['source_hash']===$r['source_hash'] && $new['policy']!==$r['policy'],'Used policy drift undetected');

foreach([
    ['large'=>['1_2','1_3']],['large'=>['1_1','1_1']],['medium'=>['1_2','2_3']],
    ['small'=>['1_1','1_2']],['large'=>['0_1','1_1']],['medium'=>['1_1']],['medium'=>null],
    ['medium'=>['1_2',1]],['mobile'=>['1_1','1_1']],['large'=>'1_1'],
] as $bad){
    rejected(fn()=>NativeLayout::widths($bad,2,$schemas),'Malformed width vector accepted');
}
$wrapped=NativeLayout::widths(['large'=>['1_4','1_2','1_4'],'medium'=>['1_2','1_2','1_1']],3,$schemas);
check($wrapped['type_small']===['1_1','1_1','1_1'],'Phone stack default');
foreach(['type','type_small','type_medium'] as $id){
    $ambiguous=$schemas;
    $ambiguous['fusion_builder_column']['fields'][]=['id'=>$id,'details'=>['type'=>'textfield']];
    rejected(fn()=>$compile($plan,$ambiguous),'Conflicting native field accepted');
    $missing=$schemas;
    $missing['fusion_builder_column']['stored_attribute_hints']=array_values(array_diff(['type','type_small','type_medium'],[$id]));
    rejected(fn()=>$compile($plan,$missing),'Missing state storage evidence accepted');
}
$invalid=[];
$bad=$row; unset($bad['id']); $invalid[]=$bad;
$invalid[]=['id'=>'break" link="']+$row;
$invalid[]=['design'=>[['attribute'=>'flex_wrap','value'=>'nowrap']]]+$row;
$invalid[]=['design'=>[['attribute'=>'padding_top_small','value'=>'12px','op'=>'bind']]]+$row;
$bad=$row;$bad['columns'][0]['design']=[['attribute'=>'width','value'=>'10px']];$invalid[]=$bad;
$bad=$row;$bad['columns'][0]['elements'][2]['anchor']='https://example.test';$invalid[]=$bad;
$bad=$row;$bad['columns'][0]['elements'][0]['content']='{post_title}';$invalid[]=$bad;
$bad=$row;$bad['columns'][1]['elements'][0]['content']='ignored';$invalid[]=$bad;
$bad=$row;$bad['columns'][1]['elements'][1]['content']='[fusion_code]';$invalid[]=$bad;
$bad=$row;$bad['columns'][1]['elements']=array_fill(0,5,['kind'=>'text','content'=>str_repeat('🙂',4096)]);$invalid[]=$bad;
foreach($invalid as $bad){
    rejected(fn()=>$compile(['containers'=>[$bad]]+$plan,$schemas),'An unsafe layout survived preview');
}
rejected(fn()=>$compile(['containers'=>[$row,$row]]+$plan,$schemas),'Duplicate native ID accepted');
$missing=$schemas;unset($missing['fusion_alert']);
rejected(fn()=>$compile($plan,$missing),'Missing element accepted');
$legacy=['title'=>'Plain','containers'=>[['columns'=>[['elements'=>[['kind'=>'text','content'=>'{post_title}']]]]]]];
rejected(fn()=>DraftPlan::compile($legacy,$schemas),'Inline binding accepted by original compiler');
echo "Responsive layout integrity, native shapes, anchor restrictions and writer isolation passed.\n";
