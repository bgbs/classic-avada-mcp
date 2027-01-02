<?php
// Exercise only the in-process object cache with an existing synthetic option.
// This test does not establish that a particular Redis implementation is safe.
use AvadaMcp\Tools\LocalHookTrace;
use AvadaMcp\Tools\LocalOptionAudit;

if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'local' || wp_using_ext_object_cache()
    || home_url() !== 'http://127.0.0.1:8089' || !getenv('MCP_REGISTRY_PAGE_ID')) {
    throw new RuntimeException('Expected the isolated registry test.');
}
require_once getenv('GITHUB_WORKSPACE').'/tools/LocalHookTrace.php';
require_once getenv('GITHUB_WORKSPACE').'/tools/LocalOptionAudit.php';

function assert_audit($ok) {
    if (!$ok) throw new RuntimeException('Extension diagnostic contract failed.');
}
$id = (int)getenv('MCP_REGISTRY_PAGE_ID');
$trace = LocalHookTrace::begin(['classic-avada-mcp']);
try {
    $value = get_post_meta($id,'fusion_builder_status',true);
} finally {
    $report = $trace->finish();
}
assert_audit($value === 'active' && $report['authorized'] === false
    && $report['groups']['metadata_read']['dispatches'] >= 1 && $report['groups']['content']['dispatches'] === 0);
assert_audit(has_action('all',[$trace,'observe']) === false);

$key = 'fusion_options';
$all = wp_load_alloptions();
$original = get_option($key);
assert_audit(is_array($original) && isset($original['unrelated_fixture']));
assert_audit(LocalOptionAudit::compare([$key]) === ['authorized'=>false,'status'=>'unverified']);
try {
    // Simulate a shared-cache response inside this disposable process only.
    // The fresh CLI process has no drop-in and the SQL comparison is real.
    wp_using_ext_object_cache(true);
    $warm = [$key=>serialize($original)] + $all;
    wp_cache_set('alloptions',$warm,'options');
    $ok = LocalOptionAudit::compare([$key]);
    assert_audit($ok === ['authorized'=>false,'status'=>'matched','matched'=>1,'different'=>0,'unavailable'=>0]);
    $bad = [$key=>'discarded-private-value'] + $warm;
    wp_cache_set('alloptions',$bad,'options');
    $drift = LocalOptionAudit::compare([$key,'avada_missing_fixture']);
    assert_audit($drift === ['authorized'=>false,'status'=>'drift','matched'=>0,'different'=>1,'unavailable'=>1]);
    assert_audit(wp_cache_get('alloptions','options') === $bad);
    foreach ([[],['home'],[$key,$key],['avada_secret!'],[null],array_fill(0,33,$key)] as $invalid) {
        assert_audit(LocalOptionAudit::compare($invalid) === ['authorized'=>false,'status'=>'unverified']);
    }
    unset($bad[$key]);
    wp_cache_set('alloptions',$bad,'options');
    assert_audit(LocalOptionAudit::compare([$key])['status'] === 'unverified');
} finally {
    wp_using_ext_object_cache(false);
    wp_cache_set('alloptions',$all,'options');
}
assert_audit(get_option($key) === $original);
echo "Local hook observation and option cache comparison passed.\n";
