<?php
/** Offline observer contract. Never bootstrap WordPress or dispatch its listeners. */
declare(strict_types=1);
namespace AvadaMcp\Tools;

if (PHP_SAPI !== 'cli' || defined('ABSPATH') || defined('WP_PLUGIN_DIR') || defined('WP_ENVIRONMENT_TYPE')) exit(1);
require_once dirname(__DIR__,2).'/tools/LocalHookTrace.php';

function trace_expect(bool $ok): void {
    if (!$ok) throw new \RuntimeException('Local trace contract failed.');
}
function wp_get_environment_type(): string { return $GLOBALS['environment']; }
function is_multisite(): bool { return $GLOBALS['multisite']; }
function add_action($tag,$callback,$priority,$accepted): void {
    global $observer;
    trace_expect(!isset($observer) && $tag==='all' && $priority===PHP_INT_MIN && $accepted===1);
    $observer = $callback;
}
function remove_action($tag,$callback,$priority): void {
    global $observer;
    trace_expect($observer===$callback && $tag==='all' && $priority===PHP_INT_MIN);
    $observer = null;
}
function trace_refused(array $selection): void {
    try {
        LocalHookTrace::begin($selection);
    } catch (\RuntimeException $e) {
        trace_expect(!isset($GLOBALS['observer']) && !preg_match('~private|hosted|/~i',$e->getMessage()));
        return;
    }
    throw new \RuntimeException('Unsafe trace accepted.');
}

trace_refused(['hosted']);
define('ABSPATH',dirname(__DIR__,2).'/');
define('WP_PLUGIN_DIR',dirname(__DIR__));
define('WP_ENVIRONMENT_TYPE','local');
$environment = 'production';
$multisite = false;
trace_refused(['hosted']);
$environment = 'local';
$multisite = true;
trace_refused(['hosted']);
$multisite = false;
foreach ([[], ['dir'=>'hosted'], ['../hosted'], [__DIR__], ['.private'], ['private/hosted'],
    ['missing-private-dir'], [null], array_fill(0,33,'hosted')] as $selection) trace_refused($selection);

$invoked = $autoloaded = false;
$listener = static function () use (&$invoked) { $invoked = true; };
$loader = static function () use (&$autoloaded) { $autoloaded = true; };
$wp_filter = [
    'save_post'=>(object)['callbacks'=>[10=>[['function'=>$listener],['function'=>$listener]]]],
    'wp_insert_post_data'=>(object)['callbacks'=>[10=>[['function'=>'strlen']]]],
    'get_post_metadata'=>(object)['callbacks'=>[10=>[['function'=>$listener],['function'=>'PrivateMissing::secret'],
        ['function'=>['PrivateMissing','hidden']]]]],
];
spl_autoload_register($loader);
ob_start();
try {
    $trace = LocalHookTrace::begin(['hosted']);
    $saved = $observer;
    $observer('save_post');
    $observer('wp_insert_post_data');
    $observer('private_hook');
    $result = $trace->finish();
    trace_expect(!$result['authorized'] && $result['status']==='review_required' && $observer===null);
    trace_expect($result['groups']['content']===['dispatches'=>2,'with_selected'=>1,'unresolved'=>0]);
    $saved('save_post');
    trace_expect($trace->finish()===$result);

    $trace = LocalHookTrace::begin(['hosted']);
    $observer('get_post_metadata');
    $partial = $trace->finish();
    trace_expect($partial['status']==='incomplete' && !$partial['authorized'] && $observer===null);
    trace_expect($partial['groups']['metadata_read']===['dispatches'=>1,'with_selected'=>1,'unresolved'=>2]);
    trace_expect(array_sum(array_column($partial['groups'],'dispatches'))===1);
    trace_expect(!preg_match('~private|secret|hosted|save_post|strlen|\.php|/|\\\\~i',json_encode([$result,$partial],JSON_THROW_ON_ERROR)));
} finally {
    $output = ob_get_clean();
    spl_autoload_unregister($loader);
}
trace_expect($output==='' && !$invoked && !$autoloaded);
echo "Offline local hook trace checks passed.\n";
