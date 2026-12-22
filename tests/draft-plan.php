<?php
declare(strict_types=1);
use AvadaMcp\Avada\DraftPlan;
use AvadaMcp\Foundation\ChangeReceipt;
require __DIR__.'/../src/Avada/LosslessDocument.php';
require __DIR__.'/../src/Avada/RichText.php';
require __DIR__.'/../src/Avada/DraftPlan.php';
require __DIR__.'/../src/Foundation/ChangeReceipt.php';
function check(bool $ok,string $msg):void{if(!$ok){throw new RuntimeException($msg);}}
function rejected(callable $f,string $msg):void{try{$f();}catch(RuntimeException|InvalidArgumentException $e){return;}throw new RuntimeException($msg);}
function wp_salt($scheme){return 'synthetic-draft-test-key';}
function get_current_blog_id(){return $GLOBALS['site']??1;}
function get_current_user_id(){return $GLOBALS['user']??7;}
$schemas=[];
foreach(DraftPlan::TAGS as $tag){$schemas[$tag]=['id'=>$tag,'render_shortcode_registered'=>true,'stored_attribute_hints'=>[],'fields'=>[]];}
$schemas['fusion_builder_container']['stored_attribute_hints']=['type'];
$schemas['fusion_builder_column']['stored_attribute_hints']=['type','type_small'];
$schemas['fusion_title']['stored_attribute_hints']=['title_type','size'];
$schemas['fusion_title']['fields']=[['id'=>'size','details'=>['choices'=>[['value'=>'1'],['value'=>'2'],['value'=>'3']]]]];
$plan=['title'=>'Test & draft','containers'=>[
    ['columns'=>[['elements'=>[['kind'=>'title','content'=>'Hello & world'],['kind'=>'text','format'=>'rich','content'=>'<p>Safe <strong>text</strong></p>']]]]],
    ['columns'=>[['elements'=>[['kind'=>'text','content'=>'Left']]],['elements'=>[['kind'=>'text','content'=>'Right']]]]]
]];
$r=DraftPlan::compile($plan,$schemas);
check($r['post']['post_status']==='draft'&&$r['post']['post_type']==='page'&&$r['post']['fusion_builder_status']==='active','Unsafe post plan.');
check($r['counts']===['containers'=>2,'rows'=>2,'columns'=>3,'elements'=>4,'shortcode_nodes'=>11],'Hierarchy count failed.');
check(str_contains($r['post']['post_content'],'[fusion_title title_type="text" size="2"]Hello &amp; world[/fusion_title]'),'Native title compilation failed.');
check(substr_count($r['post']['post_content'],'type="1_2" type_small="1_1"')===2,'Responsive column plan failed.');
check(DraftPlan::compile($r['normalized_plan'],$schemas)===$r,'Canonical plan not deterministic.');
$before=ChangeReceipt::snapshot('draft-plan-v1',['3.17.3',$r['policy']]);
$receipt=ChangeReceipt::issue('draft-plan',0,$before,$r['plan_hash'],[$r['normalized_plan']]);
check(ChangeReceipt::verify($receipt,'draft-plan',0,$before,$r['plan_hash'],[$r['normalized_plan']]),'Valid draft receipt refused.');
$GLOBALS['user']=8;check(!ChangeReceipt::verify($receipt,'draft-plan',0,$before,$r['plan_hash'],[$r['normalized_plan']]),'Cross-user receipt accepted.');$GLOBALS['user']=7;
$GLOBALS['site']=2;check(!ChangeReceipt::verify($receipt,'draft-plan',0,$before,$r['plan_hash'],[$r['normalized_plan']]),'Cross-site receipt accepted.');$GLOBALS['site']=1;
$changed=DraftPlan::compile(['title'=>'Other']+$plan,$schemas);
check(!ChangeReceipt::verify($receipt,'draft-plan',0,$before,$changed['plan_hash'],[$changed['normalized_plan']]),'Changed title receipt accepted.');
foreach([
    ['post_status'=>'publish']+$plan,
    ['page_id'=>5]+$plan,
    ['title'=>'[bad]']+$plan,
    ['containers'=>[]]+$plan,
    ['containers'=>array_fill(0,9,$plan['containers'][0])]+$plan
] as $bad){rejected(fn()=>DraftPlan::compile($bad,$schemas),'Invalid plan accepted.');}
foreach([
    ['kind'=>'code','content'=>'X'],
    ['kind'=>'title','content'=>'X','size'=>'6'],
    ['kind'=>'text','content'=>'X','size'=>'2'],
    ['kind'=>'text','content'=>'[fusion_code]X[/fusion_code]'],
    ['kind'=>'text','format'=>'rich','content'=>'<p onclick="bad">X</p>'],
    ['kind'=>'title','format'=>'rich','content'=>'<b>X</b>'],
    ['kind'=>'text','content'=>'X','attributes'=>['class'=>'bad']],
] as $bad){
    $p=['title'=>'Bad','containers'=>[['columns'=>[['elements'=>[$bad]]]]]];
    rejected(fn()=>DraftPlan::compile($p,$schemas),'Unsafe element accepted.');
}
$bad=$schemas;$bad['fusion_text']['render_shortcode_registered']=false;
rejected(fn()=>DraftPlan::compile($plan,$bad),'Missing native handler accepted.');
$bad=$schemas;$bad['fusion_builder_column']['stored_attribute_hints']=['type'];
rejected(fn()=>DraftPlan::compile($plan,$bad),'Missing native attribute accepted.');
$unicode=static fn($title,$content,$format='plain')=>['title'=>$title,'containers'=>[['columns'=>[['elements'=>[['kind'=>'text','content'=>$content,'format'=>$format]]]]]]];
foreach(["\u{0416}","\u{6F22}","\u{1F642}"] as $char){
    $title=str_repeat($char,200);$body=str_repeat($char,4096);
    $u=DraftPlan::compile($unicode($title,$body),$schemas);
    check($u['post']['post_title']===$title&&str_contains($u['post']['post_content'],$body),'Valid multibyte boundary rejected or changed.');
    check($u['source_bytes']===strlen($u['post']['post_content']),'Source byte accounting failed.');
    check(DraftPlan::compile($u['normalized_plan'],$schemas)===$u,'Unicode plan not deterministic.');
    rejected(fn()=>DraftPlan::compile($unicode($title.$char,'OK'),$schemas),'201 Unicode code points accepted in title.');
    rejected(fn()=>DraftPlan::compile($unicode('OK',$body.$char),$schemas),'4097 Unicode code points accepted in content.');
    $rich='<p>'.str_repeat($char,4089).'</p>';
    check(str_contains(DraftPlan::compile($unicode('Rich',$rich,'rich'),$schemas)['post']['post_content'],$rich),'4096-character rich content rejected.');
    rejected(fn()=>DraftPlan::compile($unicode('Rich','<p>'.str_repeat($char,4090).'</p>','rich'),$schemas),'Over-limit rich text accepted.');
}
$combining=str_repeat("e\u{0301}",100);
check(DraftPlan::compile($unicode($combining,'OK'),$schemas)['post']['post_title']===$combining,'Combining sequence bytes not preserved.');
rejected(fn()=>DraftPlan::compile($unicode($combining."e",'OK'),$schemas),'Grapheme count used instead of code points.');
rejected(fn()=>DraftPlan::compile($unicode('Bad',"\xC3\x28"),$schemas),'Invalid UTF-8 accepted.');
$big=$unicode('Budget','OK');
$big['containers'][0]['columns'][0]['elements']=array_fill(0,5,['kind'=>'text','content'=>str_repeat("\u{1F642}",4096)]);
rejected(fn()=>DraftPlan::compile($big,$schemas),'Aggregate UTF-8 source budget bypassed.');
$big['containers'][0]['columns'][0]['elements']=array_fill(0,4,['kind'=>'text','content'=>str_repeat('&',4096)]);
rejected(fn()=>DraftPlan::compile($big,$schemas),'Entity expansion bypassed aggregate source budget.');
check(!\AvadaMcp\Avada\RichText::valid('<p>'.str_repeat("\u{0416}",3000).'</p>'),'Existing structural rich-text byte limit changed.');
echo "Deterministic draft plans, bounded native structure and signed receipts passed.\n";
