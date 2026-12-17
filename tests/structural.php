<?php
declare(strict_types=1);
use AvadaMcp\Avada\StructuralEditor;
require __DIR__.'/../src/Avada/LosslessDocument.php';
require __DIR__.'/../src/Avada/RichText.php';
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
echo "Granular structural preview tests passed.\n";
