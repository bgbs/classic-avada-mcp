<?php
/** Setting the enrollment constant in a different SAPI must not install an editor or grant a writer. */
declare(strict_types=1);

use AvadaMcp\Rehearsal\RehearsalStore;

if (PHP_SAPI !== 'cli' || defined('ABSPATH')) exit(1);
define('ABSPATH', __DIR__);
define('CLASSIC_AVADA_REHEARSAL', ['page_id'=>42,'directory'=>__DIR__]);
define('WP_HOME','http://127.0.0.1:18080');
define('WP_SITEURL',WP_HOME);
$_SERVER['REMOTE_ADDR'] = $_SERVER['SERVER_NAME'] = '127.0.0.1';
$_SERVER['HTTP_HOST'] = '127.0.0.1:18080';
$_SERVER['SERVER_PORT'] = '18080';
$root = dirname(__DIR__,2).'/lab/rehearsal/';
require $root.'bootstrap.php';
if (class_exists(RehearsalStore::class, false)) {
    throw new RuntimeException('Rehearsal bootstrap active outside loopback development server.');
}
require $root.'Approval.php';
require $root.'RehearsalStore.php';
if (RehearsalStore::allowed() || RehearsalStore::loopback() || RehearsalStore::claimed(42)) {
    throw new RuntimeException('A writer was available under CLI.');
}
foreach (['apply_edits','revert_edits'] as $method) {
    if (RehearsalStore::$method(['page_id'=>42],true)['status'] !== 'refused') {
        throw new RuntimeException('Direct method bypassed the rehearsal guard.');
    }
}
echo "Rehearsal entry closed outside the local development server.\n";
