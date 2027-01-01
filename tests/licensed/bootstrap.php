<?php
/** Closed-scope regression. No WordPress installation or real form data. */
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || defined('ABSPATH')) {
    exit(1);
}
define('ABSPATH', __DIR__.'/');
$cases = ['ordinary'=>['action'=>'editpost'], 'native'=>['ca_request'=>'local'],
    'live'=>['ca_intent'=>'local'], 'heartbeat'=>['data'=>['ca_token'=>'local']]];
$mode = $argv[1] ?? '';
if (!isset($cases[$mode])) {
    exit(1);
}
$_POST = $cases[$mode];
ob_start();
register_shutdown_function(static function () use ($mode) {
    $body = ob_get_clean();
    if ($mode === 'ordinary' ? ($body !== '' || http_response_code() === 409)
        : (http_response_code() !== 409 || json_decode($body,true) !==
            ['status'=>'conflict','reason'=>'editor_scope_closed'])) {
        exit(1);
    }
    echo "Closed companion $mode passed.\n";
});
require dirname(__DIR__,2).'/lab/licensed/bootstrap.php';
