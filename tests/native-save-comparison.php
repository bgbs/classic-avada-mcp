<?php
declare(strict_types=1);
require __DIR__.'/../src/Avada/LosslessDocument.php';
require __DIR__.'/../src/Avada/NativeSaveComparison.php';
use AvadaMcp\Avada\NativeSaveComparison as Compare;

function check(bool $ok,string $message):void{if(!$ok){throw new RuntimeException($message);}}
function column(string $width,string $body):string{
    return '[fusion_builder_column type="'.$width.'" type_small="1_1"]'.$body.'[/fusion_builder_column]';
}
function row(string $body):string{
    return '[fusion_builder_container type="flex"][fusion_builder_row]'.$body.'[/fusion_builder_row][/fusion_builder_container]';
}
function leaf(string $heading,string $text,string $size):string{
    return '[fusion_title title_type="text" size="'.$size.'"]'.$heading.'[/fusion_title][fusion_text]'.$text.'[/fusion_text]';
}
// Independent synthetic text, not the private staging fixture. The layout
// and attribute delta match the documented 13-node, three-column example.
$original=row(column('1_1',leaf('Synthetic heading','<p>Intro &amp; example</p>','2'))).
    row(column('1_2',leaf('First','<p>Example left</p>','3')).column('1_2',leaf('Second','Example right','3')));
function expand(string $source,bool $overlay,bool $keep_empty):string{
    $i=0;
    return preg_replace_callback('/\[fusion_builder_column type="(1_[12])" type_small="1_1"\]/',
        static function($m)use(&$i,$overlay,$keep_empty){
            $first=$i<2?'true':'false';$last=$i===1?'false':'true';$i++;
            return '[fusion_builder_column type="'.$m[1].'" layout="'.$m[1].'" type_small="1_1"'.
                ($overlay?' background_blend_mode="overlay"':'').' first="'.$first.'" last="'.$last.'"'.
                ($keep_empty?' min_height=""':'').' hover_type="none"'.($keep_empty?' link=""':'').' border_position="all"]';
        },$source);
}
$expanded=expand($original,true,true);
$before=['fusion_builder_status'=>['active'],'_fusion'=>[],'_wp_page_template'=>[]];
$after=['fusion_builder_status'=>['active'],'_fusion'=>['synthetic private serialized value'],'_wp_page_template'=>['100-width.php']];
$r=Compare::compare($original,$expanded,$expanded,$before,$after);
check(strlen($expanded)-strlen($original)===398,'Observed attribute delta fixture drifted.');
check($r['node_counts']===['approved'=>13,'saved'=>13]&&$r['hierarchy_match']&&$r['text_html_gap_bytes_match']&&
    !$r['body_bytes_match']&&$r['revision_bytes_match'],'Structure or revision comparison failed.');
check(count($r['attribute_changes'])===24&&$r['reviewed_additions']===21&&$r['styling_caveats']===3&&
    $r['tag_syntax_changes']===[]&&$r['body_classification']==='requires_review','Blend caveat or attribute accounting lost.');
check($r['metadata']['rows']['_fusion']['state']==='added'&&$r['metadata']['rows']['_wp_page_template']['state']==='added'&&
    $r['requires_review']&&!$r['semantic_equivalence_verified']&&!$r['write_authorized'],'Metadata changes were hidden or treated as authority.');
$encoded=json_encode($r);
check(!str_contains($encoded,'Synthetic heading')&&!str_contains($encoded,'synthetic private serialized value')&&
    !str_contains($encoded,'100-width.php'),'Private content or metadata leaked.');
foreach([true,false] as $keep_empty){
    $without_blend=expand($original,false,$keep_empty);
    $r=Compare::compare($original,$without_blend,$without_blend,$before,$before);
    check($r['body_classification']==='reviewed_column_additions_only'&&$r['reviewed_additions']===($keep_empty?21:15)&&
        !$r['semantic_equivalence_verified']&&!$r['write_authorized'],'Reviewed column-only normalization not identified.');
    $with_blend=expand($original,true,$keep_empty);
    $r=Compare::compare($original,$with_blend,$with_blend,$before,$before);
    check($r['styling_caveats']===3&&$r['requires_review'],'Overlay was ignored under an empty-attribute policy.');
}
check(strlen(expand($original,false,true))-strlen($original)===302,'No-overlay delta mismatch.');
check(strlen(expand($original,true,false))-strlen($original)===332,'Empty-attribute delta mismatch.');
$r=Compare::compare($original,$original,$original,$before,$before);
check($r['body_classification']==='byte_identical'&&!$r['requires_review']&&!$r['write_authorized'],'Identical diagnostic failed.');
$clean=expand($original,false,true);
foreach([
    str_replace('Synthetic heading','Altered heading',$clean),
    str_replace('&amp;','&#38;',$clean),
    str_replace('<p>Example left</p>','<p>Example left </p>',$clean),
    $clean."\n",
] as $changed){
    $r=Compare::compare($original,$changed,$changed,$before,$before);
    check($r['hierarchy_match']&&!$r['text_html_gap_bytes_match']&&count($r['changed_gap_positions'])>0&&
        $r['body_classification']==='requires_review'&&$r['requires_review'],'Text/HTML/whitespace change was accepted.');
}
foreach([
    str_replace('size="3"','size="4"',$clean),
    str_replace('type_small="1_1"','type_small="1_2"',$clean),
    str_replace('type_small="1_1"','type_small="1_1" type_medium="1_1"',$clean),
    str_replace('first="true"','first="false"',$clean),
    str_replace('layout="1_2"','layout="1_1"',$clean),
    str_replace('link=""','link="https://example.invalid"',$clean),
    str_replace('border_position="all"','border_position="top"',$clean),
    str_replace('hover_type="none"','hover_type="zoom"',$clean),
    str_replace('type="1_2"','type="1_4"',$clean),
    str_replace('hover_type="none"','hover_type="none" background_color=""',$clean),
    str_replace('hover_type="none"','hover_type="none" background_image=""',$clean),
    str_replace(' type_small="1_1"','',$clean),
] as $changed){
    $r=Compare::compare($original,$changed,$changed,$before,$before);
    $unexpected=array_filter($r['attribute_changes'],static fn($v)=>$v['classification']!=='reviewed_column_addition');
    check($r['hierarchy_match']&&$r['text_html_gap_bytes_match']&&$unexpected!==[]&&
        $r['body_classification']==='requires_review'&&$r['requires_review'],'Unreviewed attribute change was accepted.');
}
foreach([
    str_replace('type="1_1" layout="1_1" type_small="1_1"','type_small="1_1" type="1_1" layout="1_1"',$clean),
    str_replace('type="1_1"',"type='1_1'",$clean),
    str_replace(' type="1_1"','  type="1_1"',$clean),
] as $changed){
    $r=Compare::compare($original,$changed,$changed,$before,$before);
    check($r['tag_syntax_changes']!==[]&&$r['body_classification']==='requires_review'&&$r['requires_review'],'Tag lexeme change was accepted.');
}
foreach([
    str_replace('[fusion_title title_type="text" size="2"]','[fusion_title title_type="text" size="2" size="3"]',$original),
    str_replace('[/fusion_title]','[/unknown]',$original),
    $original.'[unknown]x[/unknown]',
    $original.'[[fusion_text]]',
    str_replace(' type_small="1_1"',' type_small="1_1" 123="x"',$original),
] as $invalid){
    $r=Compare::compare($original,$invalid,$invalid,$before,$before);
    check($r['body_classification']==='unsupported'&&$r['requires_review'],'Ambiguous or unknown source was accepted.');
}
$outside='unexpected'.$original;
$r=Compare::compare($outside,$outside,$outside,$before,$before);
check($r['body_classification']==='unsupported'&&$r['requires_review'],'Unverified baseline outside generated layout accepted.');
$shorter=row(column('1_1',leaf('Synthetic heading','<p>Intro &amp; example</p>','2')));
$r=Compare::compare($original,$shorter,$shorter,$before,$before);
check($r['hierarchy_match']===false&&$r['requires_review'],'Removed container not detected.');
$r=Compare::compare($original,$original,$expanded,$before,$before);
check(!$r['revision_bytes_match']&&$r['requires_review'],'Revision mismatch ignored.');
$r=Compare::compare($original,$original);
check($r['metadata']['status']==='not_compared'&&$r['revision_bytes_match']===null&&$r['requires_review'],'Missing evidence treated as verified.');
$empty=$before;$empty['_wp_page_template']=[''];
$r=Compare::compare($original,$original,$original,$before,$empty);
check($r['metadata']['rows']['_wp_page_template']['state']==='added'&&$r['requires_review'],'Absent vs explicit empty metadata collapsed.');
$duplicate=$before;$duplicate['_fusion']=['x','x'];
$r=Compare::compare($original,$original,$original,$duplicate,$duplicate);
check($r['metadata']['status']==='ambiguous'&&$r['requires_review'],'Duplicate metadata accepted.');
$inactive=$before;$inactive['fusion_builder_status']=['inactive'];
$r=Compare::compare($original,$original,$original,$inactive,$inactive);
check(!$r['metadata']['active_builder_status_verified']&&$r['requires_review'],'Inactive Builder not flagged.');
foreach([
    static fn()=>Compare::compare($original,$original,$original,$before,null),
    static fn()=>Compare::compare($original,$original,$original,[],[]),
    static fn()=>Compare::compare($original,str_repeat('x',131073)),
] as $bad){
    try{$bad();}catch(InvalidArgumentException $e){continue;}
    throw new RuntimeException('Incomplete or oversized input was accepted.');
}
echo "Native save diagnostic: exact 398-byte synthetic expansion, overlay caveat, reviewed default additions, empty attribute variants, metadata, structure, text, widths and ambiguous inputs passed.\n";
