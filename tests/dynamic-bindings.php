<?php
declare(strict_types=1);
use AvadaMcp\Avada\DynamicBindings;
require_once __DIR__.'/../src/Avada/DynamicBindings.php';

function binding_check(bool $ok, string $case): void {
    if (!$ok) throw new RuntimeException('Dynamic binding check failed for '.$case);
}

$encoded = DynamicBindings::encodePostTitle();
binding_check($encoded === 'eyJlbGVtZW50X2NvbnRlbnQiOnsiZGF0YSI6InBvc3RfdGl0bGUiLCJpbmNsdWRlX2NvbnRleHQiOiJubyJ9fQ==','exact encoding');
binding_check(DynamicBindings::describe(['size'=>'2']) === null,'absence');
$inspect = static function (array $attrs): array {
    $result = DynamicBindings::describe($attrs);
    binding_check(is_array($result) && array_keys($result) === ['status','source','target']
        && in_array($result['status'],['recognized','unsupported','invalid'],true)
        && in_array($result['source'],['post_title','acf_text','other'],true)
        && in_array($result['target'],['element_content','other'],true),'redacted response');
    binding_check(!DynamicBindings::canBindPostTitle('fusion_text',$attrs,'Original'),'existing binding protected');
    return $result;
};
$binding = static fn(string $json) => $inspect(['dynamic_params'=>base64_encode($json)]);
binding_check($inspect(['dynamic_params'=>$encoded]) ===
    ['status'=>'recognized','source'=>'post_title','target'=>'element_content'],'post title');
binding_check($binding('{"element_content":{"data":"post_title"}}')['status']==='recognized','implicit context');
binding_check($binding('{"element_content":{"data":"acf_text","field":"private_field"}}') ===
    ['status'=>'recognized','source'=>'acf_text','target'=>'element_content'],'ACF field redaction');
binding_check($binding('{"private_target":{"data":"private_source","secret":"private"}}') ===
    ['status'=>'unsupported','source'=>'other','target'=>'other'],'unknown binding redaction');
foreach ([
    '{"element_content":{"data":"post_title","include_context":null}}',
    '{"element_content":{"data":"post_title","fallback":"private"}}',
    '{"element_content":{"data":"acf_text","field":"awb_acfop_secret"}}',
    '{"element_content":{"data":"acf_text","field":[]}}',
    '{"element_content":{"data":"private","data":"post_title"}}',
    '{"element_content":{"data":"private"},"element_content":{"data":"post_title"}}',
    '{"element_content":{"data":"post_title"},"link":{"data":"private"}}',
    '{"link":{"data":"post_title"}}',
] as $json) binding_check($binding($json)['status']==='unsupported','unreviewed shape');
foreach ([null,false,[],123,'','!!!',$encoded."\n",rtrim($encoded,'='),str_repeat('a',4097),
    base64_encode('{'),base64_encode('[]'),base64_encode('{}'),base64_encode('{"element_content":null}'),
    base64_encode('{"element_content":{"data":[[[[[["private"]]]]]]}}')] as $bad) {
    binding_check($inspect(['dynamic_params'=>$bad])['status']==='invalid','invalid envelope');
}
$inspect(['dynamic_data'=>'private']);
$inspect(['DYNAMIC_PARAMS'=>$encoded]);
$inspect(['dynamic_params'=>$encoded,'dynamic_data'=>'private']);

$title = ['title_type'=>'text','size'=>'2','title_link'=>'off','text_color'=>'#123456','margin_top_small'=>'12px','class'=>'hero'];
binding_check(DynamicBindings::canBindPostTitle('fusion_title',$title,'Café 東京 🏔'),'styled title');
binding_check(DynamicBindings::canBindPostTitle('fusion_text',['id'=>'intro'],str_repeat('é',2048)),'UTF-8 byte limit');
foreach (['','  ',"\t","x\0y","x\ny","\xff",str_repeat('é',2049),'{post_title}','{','}','&#123;post_title&#125;',
    '%7Bpost_title%7D','[awb_dd]','<p>Text</p>','<script>private</script>'] as $body) {
    binding_check(!DynamicBindings::canBindPostTitle('fusion_text',[],$body),'nonliteral body');
}
foreach ([['fusion_global'=>'0'],['global'=>''],['template_id'=>'1'],['library_id'=>'1'],['element_id'=>'1'],
    ['logics'=>''],['element_content'=>'literal'],['title_type'=>'rotating'],['title_type'=>'highlight'],
    ['title_link'=>'on'],['link_url'=>'private'],['size'=>'0'],['class'=>'{post_title}'],['text_color'=>'[private]'],
    ['margin_top'=>'12px;private'],['id'=>[]],['unknown'=>'']] as $attrs) {
    binding_check(!DynamicBindings::canBindPostTitle('fusion_title',$attrs,'Heading'),'unsupported attributes');
}
binding_check(!DynamicBindings::canBindPostTitle('fusion_text',$title,'Heading'),'wrong title controls');
binding_check(!DynamicBindings::canBindPostTitle('fusion_button',[],'Heading'),'unsupported element');
echo "Dynamic binding inspection, redaction and literal eligibility checks passed.\n";
