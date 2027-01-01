<?php
/** Pure contract checks. No WordPress bootstrap, licensed code or editor emulation. */
declare(strict_types=1);

use AvadaMcp\Lab\Guard;
use AvadaMcp\Lab\Runtime;
use AvadaMcp\Lab\DraftCommands;

if (PHP_SAPI !== 'cli' || defined('ABSPATH')) {
    exit(1);
}
require_once dirname(__DIR__,2).'/src/Foundation/ChangeReceipt.php';
foreach (['Runtime','Guard','DraftCommands'] as $name) {
    require_once dirname(__DIR__,2).'/lab/licensed/'.$name.'.php';
}
function wp_salt(string $type): string {
    static $salt;
    return $salt ??= bin2hex(random_bytes(32));
}
function get_current_user_id(): int { return $GLOBALS['lab_owner']; }
function get_current_blog_id(): int { return 1; }

function check_guard(bool $ok): void {
    if (!$ok) {
        throw new RuntimeException('Editor guard contract failed.');
    }
}
function refused(callable $test, string $reason): void {
    try {
        $test();
    } catch (RuntimeException $failure) {
        check_guard($failure->getMessage() === $reason);
        return;
    }
    throw new RuntimeException('Expected refusal: '.$reason);
}

check_guard(!Runtime::local());
if (isset($argv[1]) && extension_loaded('Zend OPcache')) {
    check_guard(Runtime::uncached() === ($argv[1] === 'uncached'));
}
DraftCommands::boot();
$GLOBALS['lab_owner'] = 1;
$state = [
    'post'=>['ID'=>'42','post_content'=>'original','post_status'=>'draft',
        'post_date'=>'1','post_date_gmt'=>'1','post_modified'=>'1','post_modified_gmt'=>'1'],
    'version'=>['option_value'=>'1'],
    'generation'=>bin2hex(random_bytes(32)), 'scope_hash'=>hash('sha256','local'),
    'meta'=>[
        ['meta_key'=>'_edit_lock','meta_value'=>'first'],
        ['meta_key'=>'_fusion','meta_value'=>serialize(['layout'=>'boxed'])],
        ['meta_key'=>'_wp_page_template','meta_value'=>'100-width.php'],
        ['meta_key'=>'fusion_builder_status','meta_value'=>'active'],
    ],
    'revisions'=>[], 'revision_meta'=>[], 'settings'=>[], 'record'=>[],
];
$proof = Runtime::token($state, 'live');
$other = Runtime::token($state, 'live');
check_guard($proof['session_id'] !== $other['session_id'] && $proof['snapshot'] === $other['snapshot']);
check_guard(!str_contains(json_encode($proof, JSON_THROW_ON_ERROR), $state['generation']));
Runtime::verify($state, 'live', $proof);
$state['meta'][0]['meta_value'] = 'renewed';
Runtime::verify($state, 'live', $proof);
array_shift($state['meta']);
Runtime::verify($state, 'live', $proof);
$copy = $proof;
$copy['session_id'] = $other['session_id'];
refused(static fn() => Runtime::verify($state, 'live', $copy), 'stale_load');
refused(static fn() => Runtime::verify($state, 'backend', $proof), 'stale_load');
$GLOBALS['lab_owner'] = 2;
refused(static fn() => Runtime::verify($state, 'live', $proof), 'stale_load');
$GLOBALS['lab_owner'] = 1;
foreach ([
    ['post'=>['post_content'=>'changed']], ['version'=>['option_value'=>'2']],
    ['generation'=>bin2hex(random_bytes(32))], ['scope_hash'=>hash('sha256','changed')], ['settings'=>['changed']], ['record'=>['changed']],
    ['meta'=>[['meta_value'=>serialize(['layout'=>'wide'])]]], ['meta'=>[1=>['meta_value'=>'default']]],
    ['meta'=>[2=>['meta_value'=>'inactive']]], ['revisions'=>[['ID'=>'43']]], ['revision_meta'=>['changed']],
] as $change) {
    $now = array_replace_recursive($state, $change);
    refused(static fn() => Runtime::verify($now, 'live', $proof), 'stale_load');
}

// Keep malformed success envelopes and receipt checks in the real browser
// matrix. Test the underlying storage comparison here without a fake editor.
$guard = new ReflectionClass(Guard::class);
$guard->getProperty('before')->setValue(null, $state);
$guard->getProperty('intent')->setValue(null, ['layout'=>'wide','content'=>'original']);
$verify = $guard->getMethod('verifySave');
$after = $state;
$after['meta'][0]['meta_value'] = serialize(['layout'=>'wide']);
$verify->invoke(null, $after);
refused(static fn() => $verify->invoke(null, $state), 'page_options_changed');
foreach ([
    'unsupported_date_edit'=>['post'=>['post_date'=>'2036-07-01 02:00:00']],
    'protected_state_changed'=>['settings'=>['other']],
    'metadata_changed'=>['meta'=>[1=>['meta_value'=>'default']]],
    'page_options_changed'=>['meta'=>[['meta_value'=>serialize(['layout'=>'wide','other'=>'unknown'])]]],
    'parent_changed'=>['post'=>['post_status'=>'publish']],
    'revision_count'=>['revisions'=>[['ID'=>'43'],['ID'=>'44']]],
] as $reason=>$change) {
    refused(static fn() => $verify->invoke(null, array_replace_recursive($after, $change)), $reason);
}
$guard->getProperty('committing')->setValue(null, true);
check_guard(!Guard::rollback());
$guard->getProperty('committing')->setValue(null, false);
$GLOBALS['wpdb'] = new class {
    public string $last_error = '';
    public function query($query): bool {
        check_guard($query === 'ROLLBACK');
        return false;
    }
};
$guard->getProperty('transaction')->setValue(null, true);
check_guard(!Guard::rollback());
echo "Local editor proof and persistence contracts passed.\n";
