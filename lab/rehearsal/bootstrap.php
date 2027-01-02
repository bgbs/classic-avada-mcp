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
