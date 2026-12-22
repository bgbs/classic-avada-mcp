<?php
declare(strict_types=1);
use AvadaMcp\Avada\AttributeEditor;
function check(bool $ok,string $msg):void{if(!$ok){throw new RuntimeException($msg);}}
function rejected(callable $f,string $msg):void{try{$f();}catch(RuntimeException|InvalidArgumentException $e){return;}throw new RuntimeException($msg);}
require __DIR__.'/../src/Foundation/SchemaProjection.php';
require __DIR__.'/../src/Avada/LosslessDocument.php';
require __DIR__.'/../src/Avada/AttributeEditor.php';
$fields=static fn($items)=>['fields'=>$items];
$f=static fn($id,$details)=>['id'=>$id,'details'=>$details];
$schema=[
    'fusion_builder_container'=>$fields([$f('padding_top',['type'=>'textfield']),$f('padding_top_small',['type'=>'textfield','responsive'=>true]),$f('background_color',['type'=>'colorpicker'])]),
    'fusion_builder_row'=>$fields([]),
    'fusion_builder_column'=>$fields([$f('width',['type'=>'dimension'])]),
    'fusion_button'=>$fields([$f('size',['type'=>'select','choices'=>[['value'=>'small'],['value'=>'large']]]),$f('color',['type'=>'colorpicker']),$f('link',['type'=>'textfield'])]),
];
$source='[fusion_builder_container padding_top="20px" padding_top_small="10px" background_color="#fff"][fusion_builder_row][fusion_builder_column width="50%"][fusion_button size="small" color="#123456" link="/contact"]Click[/fusion_button][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
$e=new AttributeEditor($source,$schema);
$inspect=$e->inspect(0);
check(count($inspect['attributes'])===3,'Container/responsive attributes not discovered.');
$button=strpos($source,'[fusion_button');$column=strpos($source,'[fusion_builder_column');$hash=$inspect['source_hash'];
$r=$e->preview($hash,[['offset'=>0,'attribute'=>'padding_top_small','value'=>'15px'],['offset'=>$column,'attribute'=>'width','value'=>'100%'],['offset'=>$button,'attribute'=>'size','value'=>'large']]);
check($r['source']===str_replace(['padding_top_small="10px"','width="50%"','size="small"'],['padding_top_small="15px"','width="100%"','size="large"'],$source)&&!$r['persisted'],'Unrelated bytes changed.');
check(count($e->inspect($button)['attributes'])===2,'Non-design link exposed.');
foreach([
    ['offset'=>$button,'attribute'=>'link','value'=>'/new'],
    ['offset'=>$button,'attribute'=>'size','value'=>'huge'],
    ['offset'=>$button,'attribute'=>'color','value'=>'url(bad)'],
    ['offset'=>0,'attribute'=>'padding_top_small','value'=>'10px;display:none'],
    ['offset'=>0,'attribute'=>'padding_left','value'=>'10px'],
] as $bad){rejected(fn()=>$e->preview($hash,[$bad]),'Unapproved preview accepted.');}
$global=str_replace('[fusion_builder_container ','[fusion_builder_container fusion_global="2" ',$source);
$g=new AttributeEditor($global,$schema);
rejected(fn()=>$g->inspect(strpos($global,'[fusion_button')),'Global ancestry accepted.');
$unknown='[third-party]'.$source.'[/third-party]';$u=new AttributeEditor($unknown,$schema);
rejected(fn()=>$u->inspect(strpos($unknown,'[fusion_button')),'Unknown ancestry accepted.');
rejected(fn()=>$e->preview(str_repeat('0',64),[['offset'=>0,'attribute'=>'padding_top','value'=>'30px']]),'Stale source accepted.');
echo "Expanded native attribute previews passed.\n";
