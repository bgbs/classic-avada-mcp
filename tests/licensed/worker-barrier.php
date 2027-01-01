<?php
/**
 * Test fixture only. Require from a private loopback MU loader.
 * A controller creates one fresh, private, non-web directory per race.
 * Its "first" file contains "either", "native" or "mcp".
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli-server' || !defined('ABSPATH') || !defined('CLASSIC_AVADA_WORKER_BARRIER') ||
    ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1' || wp_get_environment_type() !== 'local') {
    return;
}
add_action('classic_avada_before_draft_lock', static function (int $id): void {
    $dir = CLASSIC_AVADA_WORKER_BARRIER;
    if (!is_dir($dir)) {
        return;
    }
    if (realpath($dir) !== $dir || str_starts_with($dir.'/', realpath(ABSPATH).'/') ||
        (fileperms($dir) & 0777) !== 0700 || !AvadaMcp\Lab\Runtime::selected($id)) {
        throw new RuntimeException('invalid_worker_fixture');
    }
    $first = trim((string) file_get_contents($dir.'/first'));
    $mode = isset($_POST['ca_request']) ? 'native' : 'mcp';
    if (!in_array($first, ['either','mcp','native'], true) ||
        !file_put_contents($dir.'/arrived-'.getmypid(), $mode, LOCK_EX)) {
        throw new RuntimeException('invalid_worker_fixture');
    }
    $until = hrtime(true) + 8000000000;
    while (count(glob($dir.'/arrived-*')) < 2 ||
        ($first !== 'either' && $first !== $mode && !is_file($dir.'/finished'))) {
        if (hrtime(true) > $until) {
            throw new RuntimeException('worker_timeout');
        }
        usleep(10000);
    }
    if ($first === $mode) {
        register_shutdown_function(static fn() => file_put_contents($dir.'/finished', '1', LOCK_EX));
    }
}, 10, 1);
