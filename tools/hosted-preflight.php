<?php
declare(strict_types=1);

// Read from a trusted, already bootstrapped CLI process only. Never bootstrap a site here.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__.'/HostedPreflight.php';
ob_start();
set_error_handler(static function (int $level): bool {
    if (error_reporting() & $level) {
        throw new RuntimeException();
    }
    return true;
});
try {
    $raw = stream_get_contents(STDIN, 1025);
    if (!is_string($raw) || strlen($raw)>1024) {
        throw new RuntimeException();
    }
    $target = json_decode($raw,true,4,JSON_THROW_ON_ERROR);
    $result = AvadaMcp\Tools\HostedPreflight::run($target);
} catch (Throwable $e) {
    $result = AvadaMcp\Tools\HostedPreflight::failure();
} finally {
    restore_error_handler();
    ob_end_clean();
}
echo json_encode($result,JSON_THROW_ON_ERROR)."\n";
if ($result['decision'] === 'blocked') {
    exit(1);
}
