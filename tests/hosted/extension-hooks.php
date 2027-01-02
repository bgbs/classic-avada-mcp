<?php
/** Generated inert fixtures. Never load the inspected files. */
declare(strict_types=1);

use AvadaMcp\Tools\ExtensionHooks;

if (PHP_SAPI !== 'cli' || defined('ABSPATH')) {
    exit(1);
}
require_once dirname(__DIR__,2).'/tools/ExtensionHooks.php';

function hooks_expect(bool $ok): void {
    if (!$ok) {
        throw new RuntimeException('Extension hook inventory contract failed.');
    }
}

function hooks_report(string $source, bool $snippet = false): array {
    ob_start();
    $result = $snippet ? ExtensionHooks::snippet($source) : ExtensionHooks::scan($source);
    $output = ob_get_clean();
    hooks_expect($output === '' && !isset($GLOBALS['executed_inspected_file']));
    hooks_expect(!$result['authorized'] && $result['registrations'] === array_sum($result['categories']));
    hooks_expect(!preg_match('~private|secret|script|save_post|\.php|/|\\\\~i',json_encode($result)));
    hooks_expect(isset($result['effects']) === $snippet);
    return $result;
}

function cache_report(string $path): array {
    ob_start();
    $result = ExtensionHooks::cacheSurface($path);
    hooks_expect(ob_get_clean() === '' && !isset($GLOBALS['executed_inspected_file']));
    hooks_expect(!$result['authorized'] && !$result['runtime_verified']);
    hooks_expect(!preg_match('~private|secret|script|\.php|/|\\\\~i',json_encode($result)));
    if ($result['status']==='incomplete') {
        hooks_expect(array_sum($result['issues']) > 0 && !$result['declarations'] && !$result['conditional'] && !$result['missing']);
    }
    return $result;
}

$snippet = <<<'FIXTURE'
$GLOBALS['executed_inspected_file'] = true;
throw new Exception('private-secret');
/* add_action('save_post','secret'); wp_insert_post([]); */
$example = "wp_mail('secret'); add_filter('save_post','secret');";
function &wp_insert_post() {}
$ref = \wp_update_post(...);
add_action('save_post_page',static function () {
    \WP_UPDATE_POST([]);
    wp_save_post_revision(1);
    update_post_meta(1,'private','secret');
    delete_metadata_by_mid('post',1);
    wp_safe_remote_get('private');
    wp_mail('private','secret','private');
    $wpdb->query('private');
    update_site_option('private','secret');
    wp_cache_delete('secret');
    set_transient('private','secret');
    file_put_contents('private','secret');
    $filesystem->put_contents('private','secret');
});
add_filter(hook_name:'get_post_metadata', callback:'private');
FIXTURE;
$report = hooks_report($snippet,true);
hooks_expect($report['files']===1 && $report['bytes']===strlen($snippet) && $report['status']==='review_required');
hooks_expect($report['registrations']===2 && $report['categories']['save']===1 && $report['categories']['metadata']===1);
hooks_expect($report['effects'] === [
    'save'=>2,'metadata'=>2,'outbound'=>2,'database'=>2,'cache'=>2,'file_write'=>2,'indirect'=>0,
]);

$dynamic = <<<'FIXTURE'
add_action($hook,$callback);
$callback();
$object?->$method();
$handlers['private']();
call_user_func('private');
include 'private';
apply_filters('private',false);
FIXTURE;
$report = hooks_report($dynamic,true);
hooks_expect($report['categories']['dynamic']===1 && $report['effects']['indirect']===6 && $report['status']==='incomplete');
$report = hooks_report('call_user_func("private");',true);
hooks_expect($report['status']==='incomplete' && $report['effects']['indirect']===1 && !$report['registrations']);
foreach (['',"\n ", "private\0secret",'<?php private();','?>private','__halt_compiler(); private'] as $bad) {
    $report = hooks_report($bad,true);
    hooks_expect($report['status']==='incomplete' && $report['issues']['unsupported']===1);
}
$report = hooks_report('secret_private( ;',true);
hooks_expect($report['status']==='incomplete' && $report['issues']['syntax']===1);
$boundary = str_pad('clean_post_cache(1);',262144);
$report = hooks_report($boundary,true);
hooks_expect($report['status']==='review_required' && $report['effects']['cache']===1 && $report['bytes']===262144);
$report = hooks_report($boundary.' ',true);
hooks_expect($report['status']==='incomplete' && $report['issues']['limit']===1 && !$report['files'] && !$report['bytes']);

$root = realpath(sys_get_temp_dir()).'/private-extension-'.bin2hex(random_bytes(10));
hooks_expect(mkdir($root,0700));
$files = [];
$dirs = [$root];
$write = static function(string $path, string $body) use (&$files): void {
    $files[] = $path;
    hooks_expect(file_put_contents($path,$body) === strlen($body));
};
try {
    foreach (['','/','.','relative.php','php://memory',"bad\0path"] as $bad) {
        $report = hooks_report($bad);
        hooks_expect($report['status'] === 'incomplete' && $report['issues']['unsupported'] === 1);
        hooks_expect(cache_report($bad)['issues']['unsupported']===1);
    }
    $first = <<<'FIXTURE'
<?php
$GLOBALS['executed_inspected_file'] = true;
throw new Exception('private-secret');
/* add_filter('save_post', 'secret'); */
$label = "add_action('save_post', 'secret')";
function &add_action() {}
$ref = add_filter(...);
\add_action('save_post_page','secret');
ADD_FILTER /* before */ ( /* after */ "wp_insert_post_data", $callback );
add_action('transition_post_status', static function(){
    add_filter('rest_pre_insert_page', 'secret');
});
add_action(hook_name:'wp_ajax_fusion_app_save_post_content',callback:'secret');
add_filter('update_post_metadata_by_mid', $callback);
add_action('added_postmeta',$callback);
add_filter('sanitize_post_meta_anything', $callback);
add_filter('wp_page_revisions_to_keep', $callback);
add_action('wp_ajax_autosave', $callback);
add_action('save_post_revision',$callback);
add_action('clean_post_cache', $callback);
add_filter('custom_cache_purge_after', $callback);
add_action('private_hook', $callback);
?>
add_action('save_post', 'secret');
FIXTURE;
    $write($root.'/private.php',$first);
    $report = hooks_report($root.'/private.php');
    hooks_expect($report['status']==='review_required' && $report['files']===1 && $report['bytes']===strlen($first));
    hooks_expect($report['categories'] === [
        'save'=>5,'metadata'=>3,'revision'=>3,'cache'=>2,'other_literal'=>1,'dynamic'=>0,
    ]);

    $sub = $root.'/nested';
    hooks_expect(mkdir($sub,0700));
    $dirs[] = $sub;
    $write($root.'/ignored.css',$first);
    $write($sub.'/second.INC',<<<'FIXTURE'
<?php
add_action($tag, $callback);
add_filter('save_post_' . $type, $callback);
add_action("custom_$type", $callback);
add_action("escaped\x20literal", $callback);
add_filter(...$args);
add_filter('all', $callback);
$this->add_filter('save_post','secret');
Custom::add_action('save_post','secret');
FIXTURE);
    $report = hooks_report($root);
    hooks_expect($report['files']===2 && $report['registrations']===20 &&
        $report['categories']['dynamic']===6 && $report['issues']['unsupported']===2 &&
        $report['status']==='incomplete');

    $write($root.'/bad.phtml',"<?php add_action(;");
    $write($root.'/large.php',str_repeat(' ',262145));
    $write($root.'/.hidden.php',$first);
    $report = hooks_report($root);
    hooks_expect($report['issues']===['unsupported'=>3,'limit'=>1,'unreadable'=>0,'syntax'=>1]
        && $report['files']===3 && $report['registrations']===20);

    $link = $root.'/link.php';
    hooks_expect(symlink($root.'/private.php',$link));
    $files[] = $link;
    hooks_expect(hooks_report($link)['issues']['unsupported']===1);
    $linked = $root.'/linked';
    hooks_expect(symlink($root,$linked));
    $files[] = $linked;
    $report = hooks_report($root);
    hooks_expect($report['files']===3 && $report['issues']['unsupported']===5);
    $deep = $sub;
    for ($i=0;$i<12;$i++) {
        $deep .= '/fixed';
        hooks_expect(mkdir($deep,0700));
        $dirs[] = $deep;
    }
    $write($deep.'/private.php',$first);
    hooks_expect(hooks_report($sub)['issues']['limit']===1);

    $dropIn = $root.'/private-cache.php';
    $write($dropIn,<<<'FIXTURE'
<?php
namespace PrivateStub {
    function wp_cache_delete() {}
}
namespace {
    $GLOBALS['executed_inspected_file'] = true;
    throw new Exception('private-secret');
    require 'secret.php';
    // function wp_cache_delete_multiple() {}
    $str = 'function wp_cache_close() {}';
    $label = "private {$str}";
    class PrivateStub { public function wp_cache_get() {} }
    interface PrivateInterface { public function wp_cache_supports(); }
    $ignored = new class(function () {}) { function wp_cache_delete() {} };
    function wp_cache_secret() {}
    function &WP_CACHE_GET() { return secret(); }
    function wp_cache_set_multiple() { return false; }
    if (!function_exists('wp_cache_supports')) {
        function wp_cache_supports() { return false; }
    }
    if (secret()):
        function wp_cache_flush_group() {}
    else:
        function wp_cache_flush_group() {}
    endif;
    function secret() { function wp_cache_add() {} }
    wp_cache_close();
    wp_cache_flush();
}
FIXTURE);
    $report = cache_report($dropIn);
    hooks_expect($report['status']==='review_required' && $report['files']===1 && $report['bytes']===filesize($dropIn));
    hooks_expect(array_filter($report['declarations'])===['wp_cache_get'=>1,'wp_cache_add'=>1,'wp_cache_set_multiple'=>1,
        'wp_cache_flush_group'=>2,'wp_cache_supports'=>1]);
    hooks_expect(array_filter($report['conditional'])===['wp_cache_add'=>1,'wp_cache_flush_group'=>2,'wp_cache_supports'=>1]);
    hooks_expect($report['missing']===['wp_cache_init','wp_cache_get_multiple','wp_cache_add_multiple','wp_cache_set',
        'wp_cache_delete','wp_cache_delete_multiple','wp_cache_replace','wp_cache_incr','wp_cache_decr','wp_cache_flush',
        'wp_cache_flush_runtime','wp_cache_add_global_groups','wp_cache_add_non_persistent_groups','wp_cache_switch_to_blog',
        'wp_cache_reset','wp_cache_close']);
    $write($root.'/empty.php','<?php /* private */');
    hooks_expect(count(cache_report($root.'/empty.php')['missing'])===21);
    $write($root.'/invalid.php','<?php function secret( ;');
    hooks_expect(cache_report($root.'/invalid.php')['issues']['syntax']===1);
    hooks_expect(cache_report($root.'/large.php')['issues']['limit']===1);
    // Some drop-ins switch out of PHP to render inline diagnostic markup.
    $write($root.'/mixed.php','<?php function wp_cache_get() {} ?>function wp_cache_set() {}<?php function wp_cache_close() {}');
    hooks_expect(array_filter(cache_report($root.'/mixed.php')['declarations'])===['wp_cache_get'=>1,'wp_cache_close'=>1]);
    $write($root.'/markup.php','private');
    $hard = $root.'/hard.php';
    hooks_expect(link($dropIn,$hard));
    $files[] = $hard;
    foreach ([$root,$link,$linked.'/private.php',$hard,$dropIn,$root.'/.hidden.php',$root.'/markup.php',$sub.'/second.INC'] as $bad) {
        hooks_expect(cache_report($bad)['issues']['unsupported']===1);
    }
} finally {
    foreach (array_reverse($files) as $file) {
        if (is_link($file) || is_file($file)) {
            unlink($file);
        }
    }
    foreach (array_reverse($dirs) as $dir) {
        rmdir($dir);
    }
}
echo "Static extension hook inventory and bounded traversal checks passed.\n";
