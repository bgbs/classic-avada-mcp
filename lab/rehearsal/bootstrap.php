<?php
/** Private loopback MU loader target. Excluded from both plugin packages. */
declare(strict_types=1);
namespace AvadaMcp\Rehearsal;

if (!defined('ABSPATH') || PHP_SAPI !== 'cli-server' || !defined('CLASSIC_AVADA_REHEARSAL')) return;
require_once __DIR__.'/Approval.php';
require_once __DIR__.'/Quarantine.php';
require_once __DIR__.'/RehearsalStore.php';
require_once __DIR__.'/Commands.php';

$pin = CLASSIC_AVADA_REHEARSAL['page_id'] ?? null;
if (!is_int($pin) || $pin <= 0 || !RehearsalStore::loopback()) {
    http_response_code(403);
    exit;
}
// The protected page is pinned for this process, even with no readable grant.
Quarantine::boot($pin);
Commands::boot();

// Measure cached standard page results even when the separate writer refuses
// to initialize. The WordPress 7.2 filter runs after native permission checks.
require_once __DIR__.'/PageReadGuard.php';
add_filter('wp_ability_execute_result', [PageReadGuard::class,'filter'], PHP_INT_MAX, 3);
