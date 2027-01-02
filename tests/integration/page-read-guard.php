<?php
// The existing registry fixture is a CI-only draft. Change the request-local
// cache only, never the underlying page, its metadata or the active plugins.
use AvadaMcp\Rehearsal\PageReadGuard;

if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'local' || wp_using_ext_object_cache()
    || home_url() !== 'http://127.0.0.1:8089' || !getenv('MCP_REGISTRY_PAGE_ID')) {
    throw new RuntimeException('Expected the isolated integration site without a shared cache.');
}
require_once getenv('GITHUB_WORKSPACE').'/lab/rehearsal/PageReadGuard.php';
class Fusion_Data_PostMeta { const ROOT = '_fusion'; }

function expect_page_read($ok,$case) {
    if (!$ok) throw new RuntimeException('Page read guard failed for '.$case);
}
wp_set_current_user(get_user_by('login','ci-admin')->ID);
$id = (int)getenv('MCP_REGISTRY_PAGE_ID');
$page = get_post($id);
$meta = get_post_meta($id);
expect_page_read($page->post_status === 'draft' && isset($meta['_fusion']), 'fixture');
$cached = wp_cache_get($id,'posts');
expect_page_read(is_object($cached), 'warm post');
$native = version_compare(get_bloginfo('version'),'7.1','>=');
if ($native) add_filter('wp_ability_execute_result',[PageReadGuard::class,'filter'],PHP_INT_MAX,3);
$read = static function () use ($native,$id) {
    $name = 'classic-avada/get-page-options';
    $input = ['page_id'=>$id,'ids'=>['layout']];
    $value = wp_get_ability($name)->execute($input);
    return $native ? $value : PageReadGuard::filter($value,$name,$input);
};
$denied = static fn($value)=>is_wp_error($value) && $value->get_error_code() === 'classic_avada_unverified_page_read';
$base = $read();
expect_page_read(is_array($base) && $base['items'][0]['value'] === 'boxed', 'positive');
try {
    $wrong = clone $cached;
    $wrong->post_content .= ' discarded';
    wp_cache_set($id,$wrong,'posts');
    expect_page_read($denied($read()), 'stale body with same modification time');
    wp_cache_set($id,$cached,'posts');
    $cases = [
        'Page Options'=>['_fusion'=>[serialize(['layout'=>'wide'])]],
        'template'=>['_wp_page_template'=>['default']],
        'Builder'=>['fusion_builder_status'=>['inactive']],
        'duplicate'=>['fusion_builder_status'=>['active','active']],
        'lock'=>['_edit_lock'=>['100:1']],
    ];
    foreach ($cases as $case=>$change) {
        wp_cache_set($id,$change + $meta,'post_meta');
        expect_page_read($denied($read()), $case);
    }
    $missing = $meta;
    unset($missing['_fusion']);
    wp_cache_set($id,$missing,'post_meta');
    expect_page_read($denied($read()), 'missing options');
} finally {
    wp_cache_set($id,$cached,'posts');
    wp_cache_set($id,$meta,'post_meta');
}
expect_page_read($read() === $base, 'consistent again');
$input = ['page_id'=>$id];
$error = new WP_Error('denied','denied');
expect_page_read(PageReadGuard::filter($error,'classic-avada/inspect-page',$input) === $error, 'prior failure preserved');
expect_page_read(PageReadGuard::filter($base,'other/inspect-page',$input) === $base, 'unrelated ability');
foreach (['inspect-page','inspect-element-attributes','preview-page','preview-element-attributes','verify-change-receipt'] as $verb) {
    $result = $input + ['source_hash'=>str_repeat('0',64),'before_hash'=>str_repeat('0',64),'kind'=>'page-structure'];
    expect_page_read($denied(PageReadGuard::filter($result,'classic-avada/'.$verb,$input)), $verb);
}
echo 'Page cache checks passed via '.($native ? 'WordPress ability filter' : 'direct result check').".\n";
