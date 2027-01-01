<?php
/** No site bootstrap. An explicit valid scope alone can never enable writes under CLI. */
declare(strict_types=1);

use AvadaMcp\Lab\Runtime;

require_once dirname(__DIR__,2).'/lab/licensed/Runtime.php';
$origin = 'http://127.0.0.1:18080';
$base = ['home'=>$origin, 'siteurl'=>$origin, 'user_id'=>1, 'blog_id'=>1, 'page_ids'=>[4,5],
    'generation_file'=>'/private/editor-generation'];
$cases = [
    'valid'=>[], 'empty'=>['page_ids'=>[]], 'duplicate'=>['page_ids'=>[4,4]],
    'unordered'=>['page_ids'=>[5,4]], 'noninteger'=>['page_ids'=>['4']],
    'zero'=>['page_ids'=>[0]], 'oversized'=>['page_ids'=>range(1,9)],
    'nonlist'=>['page_ids'=>[2=>4]], 'extra'=>['other'=>true],
    'invalid_user'=>['user_id'=>false], 'wrong_site'=>['siteurl'=>'http://127.0.0.1:18081'],
    'relative'=>['generation_file'=>'generation'], 'bad_port'=>['home'=>'http://127.0.0.1:65536','siteurl'=>'http://127.0.0.1:65536'],
    'remote'=>['home'=>'https://example.invalid','siteurl'=>'https://example.invalid'],
];
$case = $argv[1] ?? '';
if (!isset($cases[$case])) {
    throw new RuntimeException('Select a known scope case.');
}
define('CLASSIC_AVADA_MCP_LOCAL_EDIT_SCOPE', $cases[$case] + $base);
$valid = $case === 'valid';
if (Runtime::scope() !== ($valid ? $base : []) || Runtime::selected(4) !== $valid
    || Runtime::selected(5) !== $valid || Runtime::selected(2) || Runtime::local()) {
    throw new RuntimeException('Unexpected edit scope.');
}
echo "Local edit scope $case passed.\n";
