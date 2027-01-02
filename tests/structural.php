<?php
declare(strict_types=1);
use AvadaMcp\Avada\StructuralEditor;
require __DIR__.'/../src/Avada/LosslessDocument.php';
require __DIR__.'/../src/Avada/RichText.php';
require __DIR__.'/../src/Avada/DraftPlan.php';
require __DIR__.'/../src/Foundation/SchemaProjection.php';
require __DIR__.'/../src/Avada/DynamicBindings.php';
require __DIR__.'/../src/Avada/AttributeEditor.php';
require __DIR__.'/../src/Avada/NativeLayout.php';
require __DIR__.'/../src/Avada/StructuralEditor.php';
function check(bool $ok,string $msg):void{if(!$ok){throw new RuntimeException($msg);}}
function rejected(callable $f,string $msg):void{try{$f();}catch(RuntimeException|InvalidArgumentException $e){return;}throw new RuntimeException($msg);}
$a='[fusion_title size="2"]Welcome[/fusion_title]';
$b='[fusion_text]Plain text[/fusion_text]';
$c='[fusion_title size="3"]Second[/fusion_title]';
$col='[fusion_builder_column type="1_2"]';$end='[/fusion_builder_column]';
$source="[fusion_builder_container][fusion_builder_row]".$col."\n".$a."\n".$b."\n".$end."\n".$col."\n".$c."\n".$end."[/fusion_builder_row][/fusion_builder_container]";
$editor=new StructuralEditor($source,['fusion_title','fusion_text'],['1','2','3','4','5','6']);
$index=$editor->inspect();$hash=$index['source_hash'];
check($index['document_editable']&&count(array_filter($index['items'],fn($n)=>$n['targetable']))===3,'Eligible leaf indexing failed.');
$one=strpos($source,$col);$two=strpos($source,$col,$one+1);$aa=strpos($source,$a);$bb=strpos($source,$b);$cc=strpos($source,$c);
$updated=$editor->preview($hash,[['op'=>'update','target'=>$aa,'attribute'=>'size','value'=>'4']]);
check($updated['source']===str_replace('size="2"','size="4"',$source)&&!$updated['persisted'],'Exact title update failed.');
$inserted=$editor->preview($hash,[['op'=>'insert','column'=>$two,'before'=>$cc,'element'=>'fusion_text','text'=>'New']]);
check($inserted['source']===str_replace($c,'[fusion_text]New[/fusion_text]'.$c,$source),'Insert changed unrelated bytes.');
$removed=$editor->preview($hash,[['op'=>'remove','target'=>$bb]]);
check($removed['source']===str_replace($b,'',$source),'Remove changed unrelated bytes.');
$duplicate=$editor->preview($hash,[['op'=>'duplicate','target'=>$aa,'column'=>$two]]);
check(substr_count($duplicate['source'],$a)===2&&substr_count($source,$a)===1,'Duplicate failed.');
$moved=$editor->preview($hash,[['op'=>'move','target'=>$aa,'column'=>$two,'before'=>$cc]]);
check($moved['source']===str_replace($c,$a.$c,str_replace($a,'',$source)),'Move did not retain exact bytes.');
$batch=$editor->preview($hash,[['op'=>'remove','target'=>$bb],['op'=>'update','target'=>$cc,'attribute'=>'size','value'=>'5']]);
check($batch['source']===str_replace([$b,'size="3"'],['','size="5"'],$source),'Independent batch failed.');
rejected(fn()=>$editor->preview(str_repeat('0',64),[['op'=>'remove','target'=>$bb]]),'Stale hash accepted.');
rejected(fn()=>$editor->preview($hash,[['op'=>'move','target'=>$aa,'column'=>$one,'before'=>$aa]]),'Overlapping move accepted.');
rejected(fn()=>$editor->preview($hash,[['op'=>'remove','target'=>$aa],['op'=>'update','target'=>$aa,'attribute'=>'size','value'=>'4']]),'Overlapping batch accepted.');
rejected(fn()=>$editor->preview($hash,[['op'=>'insert','column'=>$one,'before'=>$cc,'element'=>'fusion_text','text'=>'New']]),'Cross-column anchor accepted.');
rejected(fn()=>$editor->preview($hash,[['op'=>'insert','column'=>$one,'element'=>'fusion_text','text'=>'[bad]']]),'Arbitrary shortcode accepted.');
rejected(fn()=>$editor->preview($hash,[['op'=>'insert','column'=>$one,'element'=>'fusion_title','text'=>'New','size'=>'9']]),'Unsupported size accepted.');
foreach([
    str_replace($a,'[fusion_title size="2" fusion_global="42"]Welcome[/fusion_title]',$source),
    str_replace($a,'[fusion_title size="2"]<b>Welcome</b>[/fusion_title]',$source),
    str_replace($a,'[fusion_title size="2"][other]X[/other][/fusion_title]',$source),
    str_replace($col,'[fusion_builder_column fusion_global="42"]',$source),
    str_replace($a,'<div>'.$a.'</div>',$source),
    '<div>'.$source.'</div>',
] as $bad){
    $e=new StructuralEditor($bad,['fusion_title','fusion_text'],['2','3']);
    $i=strpos($bad,'[fusion_title');
    rejected(fn()=>$e->preview($e->inspect()['source_hash'],[['op'=>'remove','target'=>$i]]),'Unsafe markup or shared leaf accepted.');
}
$e=new StructuralEditor($source,['fusion_text'],[]);
rejected(fn()=>$e->preview($e->inspect()['source_hash'],[['op'=>'remove','target'=>$aa]]),'Unregistered leaf edited.');
$rich='<p>Hello <strong>world</strong></p>';
$replacement=$editor->preview($hash,[['op'=>'replace_text','target'=>$bb,'text'=>$rich]]);
check($replacement['source']===str_replace('Plain text',$rich,$source),'Rich text replacement failed.');
$richsource=$replacement['source'];$richEditor=new StructuralEditor($richsource,['fusion_title','fusion_text'],['2','3']);
$richMoved=$richEditor->preview($richEditor->inspect()['source_hash'],[['op'=>'move','target'=>strpos($richsource,'[fusion_text]'),'column'=>strpos($richsource,$col,$one+1)]]);
check(str_contains($richMoved['source'],$rich),'Approved rich text did not survive move.');
foreach(['<script>x</script>','<strong onclick="bad">X</strong>','<b><i>x</b></i>','[fusion_text]x','<a href="https://example.test">X</a>'] as $bad){
    rejected(fn()=>$editor->preview($hash,[['op'=>'replace_text','target'=>$bb,'text'=>$bad]]),'Unsafe rich text accepted.');
}
$styledTitle='[fusion_title size = "2" text_color="var(--awb-color5)" margin_top_small="10px" class="hero-title" title_type="text" logics=""]Welcome[/fusion_title]';
$styledText='[fusion_text columns="1" text_color="#123456" id="intro-copy"]<p>Old <strong>copy</strong></p>[/fusion_text]';
$styledSource=str_replace([$a,$b],[$styledTitle,$styledText],$source);
$hints=['fusion_title'=>['size','text_color','margin_top_small','class','title_type','logics','dynamic_params'],'fusion_text'=>['columns','text_color','id']];
$se=new StructuralEditor($styledSource,['fusion_title','fusion_text'],['2','3','4'],$hints);
$si=$se->inspect();$sa=strpos($styledSource,$styledTitle);$sb=strpos($styledSource,$styledText);
$sr=array_column($si['items'],null,'offset');
check($sr[$sa]['targetable']&&$sr[$sa]['supported_operations']===['replace_text','update']&&in_array('margin_top_small',$sr[$sa]['preserved_attribute_names'],true),'Styled title not indexed safely.');
check($sr[$sb]['supported_operations']===['replace_text'],'Styled text incorrectly permits structural moves.');
$p=$se->preview($si['source_hash'],[['op'=>'replace_text','target'=>$sa,'text'=>'New headline'],['op'=>'replace_text','target'=>$sb,'text'=>'<p>New copy</p>']]);
check($p['source']===str_replace(['Welcome','<p>Old <strong>copy</strong></p>'],['New headline','<p>New copy</p>'],$styledSource),'Styled replacements changed native attributes or other bytes.');
$p=$se->preview($si['source_hash'],[['op'=>'update','target'=>$sa,'attribute'=>'size','value'=>'4']]);
check($p['source']===str_replace('size = "2"','size = "4"',$styledSource),'Styled title update rewrote attributes.');
foreach(['remove','move','duplicate'] as $op){
    $o=['op'=>$op,'target'=>$sa];
    if($op!=='remove'){$o['column']=strpos($styledSource,$col);}
    rejected(fn()=>$se->preview($si['source_hash'],[$o]),'Styled element structural mutation allowed.');
}
foreach([
    str_replace('title_type="text"','title_type="rotating"',$styledSource),
    str_replace('logics=""','logics="encoded-rule"',$styledSource),
    str_replace('logics=""','dynamic_params="opaque-reference"',$styledSource),
    str_replace('[fusion_builder_container','[fusion_builder_container dynamic_params="opaque"',$styledSource),
    str_replace('Welcome','{post_title}',$styledSource),
    str_replace('logics=""','unknown_attribute="opaque"',$styledSource),
    str_replace('logics=""','fusion_global="42"',$styledSource),
    str_replace('logics=""','html_attributes="opaque-html"',$styledSource)
] as $bad){
    $unsafe=new StructuralEditor($bad,['fusion_title','fusion_text'],['2','3','4'],$hints);
    rejected(fn()=>$unsafe->preview($unsafe->inspect()['source_hash'],[['op'=>'replace_text','target'=>strpos($bad,'[fusion_title'),'text'=>'New']]),'Protected styled content modified.');
}

// The preview controller alone supplies native schemas. Existing callers,
// including writers that already have field hints, cannot use this operation.
$schemas=[];
foreach(['fusion_title','fusion_text','fusion_button','fusion_alert','fusion_separator'] as $tag){
    $schemas[$tag]=['id'=>$tag,'render_shortcode_registered'=>true,'stored_attribute_hints'=>[],'fields'=>[]];
}
$schemas['fusion_button']['stored_attribute_hints']=['link'];
$schemas['fusion_title']['stored_attribute_hints']=['title_type','size','text_color'];
$schemas['fusion_title']['fields']=[
    ['id'=>'size','details'=>['type'=>'select','choices'=>[['value'=>'2'],['value'=>'3']]]],
    ['id'=>'text_color','details'=>['type'=>'colorpicker']],
];
$withSchemas=static fn(string $raw,array $registry)=>new StructuralEditor(
    $raw,['fusion_title','fusion_text'],['2','3'],['fusion_title'=>['title_type','size','text_color']],$registry
);
$button=['kind'=>'button','content'=>'Details','anchor'=>'#details'];
$alert=['kind'=>'alert','content'=>'Attention'];
$separator=['kind'=>'separator'];
$insert=static fn(int $column,array $node)=>['op'=>'insert_element','column'=>$column,'node'=>$node];
$buttonOp=$insert($one,$button)+['before'=>$aa];
rejected(fn()=>$editor->preview($hash,[$buttonOp]),'Default constructor enabled a preview-only insertion.');
rejected(fn()=>$se->preview($si['source_hash'],[$insert(strpos($styledSource,$col),$separator)]),'Stored hints enabled native insertion.');
foreach([[],['fusion_title'=>$schemas['fusion_title']],
    ['fusion_button'=>['render_shortcode_registered'=>false]+$schemas['fusion_button']],
    ['fusion_button'=>['id'=>'fusion_text']+$schemas['fusion_button']],
    ['fusion_button'=>['stored_attribute_hints'=>[]]+$schemas['fusion_button']],
] as $unavailable){
    $restricted=$withSchemas($source,$unavailable);
    check(!in_array('fusion_button',$restricted->inspect()['native_insert_elements']??[],true),'Unsupported button advertised for insertion.');
    rejected(fn()=>$restricted->preview($hash,[$buttonOp]),'Button inserted with absent or incompatible registry evidence.');
}

$native=$withSchemas($source,$schemas);
$info=$native->inspect();
$rows=array_column($info['items'],null,'offset');
check($rows[$one]['accepts_native_insert']&&$info['native_insert_elements']===array_keys($schemas)
    &&$info['preview_elements']===['fusion_title','fusion_text'],'Native insertion capabilities misreported.');
$ops=[$buttonOp,$insert($one,$alert)+['before'=>$bb],$insert($one,$separator)];
$r=$native->preview($hash,$ops);
$buttonRaw='[fusion_button link="#details"]Details[/fusion_button]';
$alertRaw='[fusion_alert]Attention[/fusion_alert]';
$sepRaw='[fusion_separator /]';
$partial=$withSchemas($source,['fusion_button'=>$schemas['fusion_button']]);
check($partial->preview($hash,[$buttonOp])['source']===substr_replace($source,$buttonRaw,$aa,0),
    'An unrelated unavailable schema disabled the registered button.');
rejected(fn()=>$partial->preview($hash,[$insert($one,$separator)]),'Missing separator schema was silently inferred.');
$want=str_replace([$a,$b],[$buttonRaw.$a,$alertRaw.$b],substr_replace($source,$sepRaw,strpos($source,$end),0));
check($r['source']===$want&&$r['after_hash']===hash('sha256',$want)&&!$r['persisted']
    &&$native->preview($hash,$ops)===$r,'Native insertion did not preserve the original source and offsets.');
check(array_column($r['changes'],'op')===array_fill(0,3,'insert_element')
    &&array_column($r['changes'],'column')===[$one,$one,$one]
    &&array_column($r['changes'],'at')===[$aa,$bb,strpos($source,$end)]
    &&array_column($r['changes'],'after')===[$buttonRaw,$alertRaw,$sepRaw],'Insertion change records lost source coordinates or proposed bytes.');

// Re-open the exact generated source. These siblings may serve as anchors
// without acquiring remove/move/replace privileges in the structural editor.
$again=$withSchemas($want,$schemas);
$next=$again->inspect();
$rows=array_column($next['items'],null,'offset');
check($next['document_editable']&&$next['source_hash']===$r['after_hash']&&$rows[$one]['accepts_native_insert'],
    'Generated siblings prevented a second structural preview.');
$nextText=strpos($want,$b);
$follow=$again->preview($next['source_hash'],[['op'=>'replace_text','target'=>$nextText,'text'=>'New copy']]);
check($follow['source']===str_replace('Plain text','New copy',$want),'Existing text next to a new element was not targetable.');
foreach([$buttonRaw,$alertRaw,$sepRaw] as $sibling){
    $at=strpos($want,$sibling);
    check(!$rows[$at]['targetable'],'A new sibling became an editable structural leaf.');
    $follow=$again->preview($next['source_hash'],[$insert($one,['kind'=>'text','content'=>'Before'])+['before'=>$at]]);
    check($follow['source']===substr_replace($want,'[fusion_text]Before[/fusion_text]',$at,0),'Sibling anchor moved unrelated bytes.');
    rejected(fn()=>$again->preview($next['source_hash'],[['op'=>'remove','target'=>$at]]),'New sibling became removable.');
}
$heading=['kind'=>'title','content'=>'Résumé','size'=>'3','design'=>[['attribute'=>'text_color','value'=>'#234567']]];
$headingRaw='[fusion_title title_type="text" size="3" text_color="#234567"]Résumé[/fusion_title]';
$inner=str_replace($b,"[fusion_builder_row_inner][fusion_builder_column_inner]\r\n".$b."\r\n[/fusion_builder_column_inner][/fusion_builder_row_inner]",$source);
$inside=strpos($inner,'[fusion_builder_column_inner]');
$innerPreview=$withSchemas($inner,$schemas)->preview(hash('sha256',$inner),[
    $insert($inside,$heading)+['before'=>strpos($inner,$b)],
    $insert(strrpos($inner,$col),['kind'=>'text','format'=>'rich','content'=>$rich])+['before'=>strpos($inner,$c)],
]);
$innerWant=str_replace([$b,$c],[$headingRaw.$b,'[fusion_text]'.$rich.'[/fusion_text]'.$c],$inner);
check($innerPreview['source']===$innerWant,'Styled heading or rich block changed inner layout or CRLF boundaries.');
$retarget=$withSchemas($innerWant,$schemas)->preview($innerPreview['after_hash'],[
    ['op'=>'replace_text','target'=>strpos($innerWant,$headingRaw),'text'=>'Updated'],
]);
check($retarget['source']===str_replace('Résumé','Updated',$innerWant),'New native heading lost targeting or design bytes.');
rejected(fn()=>$withSchemas($inner,$schemas)->preview(hash('sha256',$inner),[
    $insert($one,$heading)+['before'=>strpos($inner,$b)],
]),'Ancestor column accepted a nested anchor.');
$legacy=$native->preview($hash,[['op'=>'insert','column'=>$two,'before'=>$cc,'element'=>'fusion_text','text'=>'New']]);
check($legacy===$inserted,'Opting into native schemas changed the legacy insert path.');
rejected(fn()=>$native->preview($hash,[['op'=>'insert','column'=>$one,'element'=>'fusion_button','text'=>'Legacy']]),
    'Legacy insert gained new element types.');
rejected(fn()=>$again->preview($hash,[$buttonOp]),'Stale native insertion accepted.');
rejected(fn()=>$native->preview($hash,[$buttonOp,$buttonOp]),'Conflicting native insertion anchors accepted.');
rejected(fn()=>$native->preview($hash,[$buttonOp,['op'=>'remove','target'=>$aa]]),'Native anchor and overlapping deletion accepted.');
foreach([
    ['op'=>'insert_element','column'=>$one],['op'=>'insert_element','column'=>$one,'node'=>'[bad]'],
    $buttonOp+['target'=>$aa],$buttonOp+['source'=>'[bad]'],$insert($one,$alert)+['before'=>$cc],
    $insert($aa,$button),$insert($one,['kind'=>'raw','content'=>'[bad]']),
    $insert($one,['kind'=>'button','content'=>'Details','anchor'=>'https://example.test/']),
    $insert($one,['kind'=>'alert','content'=>'[bad]']),$insert($one,['kind'=>'separator','content'=>'Unexpected']),
    $insert($one,['kind'=>'title','size'=>'6','content'=>'Unavailable']),
    $insert($one,['design'=>[['attribute'=>'dynamic_params','value'=>'opaque']]]+$heading),
    $insert($one,['design'=>[['attribute'=>'text_color','value'=>'url(test)']]]+$heading),
] as $bad){
    rejected(fn()=>$native->preview($hash,[$bad]),'Invalid native insertion accepted.');
}
foreach([
    '[foreign]'.$source.'[/foreign]',
    str_replace('[fusion_builder_container]','[fusion_builder_container fusion_global="1"]',$source),
    str_replace('[fusion_builder_row]','[fusion_builder_row library_id="1"]',$source),
    str_replace($col,'[fusion_builder_column dynamic_params="protected"]',$source),
    str_replace($col,'[fusion_builder_column type="1_2" TYPE="1_1"]',$source),
    str_replace($a,'[foreign]Opaque[/foreign]',$source),
    str_replace($a,'[fusion_title template_id="1"]Shared[/fusion_title]',$source),
    str_replace($a,'[fusion_button /]',$source),
    str_replace($a,'[fusion_separator][/fusion_separator]',$source),
    str_replace($a,'[fusion_separator]',$source),
] as $bad){
    $unsafe=$withSchemas($bad,$schemas);
    $at=strpos($bad,'[fusion_builder_column');
    rejected(fn()=>$unsafe->preview(hash('sha256',$bad),[$insert($at,$separator)]),'Protected or ambiguous native destination accepted.');
}
echo "Granular structural previews and opt-in native element insertion passed.\n";
