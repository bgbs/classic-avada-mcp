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

function hooks_report(string $path): array {
    ob_start();
    $result = ExtensionHooks::scan($path);
    $output = ob_get_clean();
    hooks_expect($output === '' && !isset($GLOBALS['executed_inspected_file']));
    hooks_expect(!$result['authorized'] && $result['registrations'] === array_sum($result['categories']));
    hooks_expect(!preg_match('~private|secret|script|save_post|\.php|/|\\\\~i',json_encode($result)));
    return $result;
}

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
