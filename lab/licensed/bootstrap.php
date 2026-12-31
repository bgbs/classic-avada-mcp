<?php
/**
 * Only require this from a private MU loader on a throwaway loopback fixture.
 * Nothing in the packaged plugin includes this file.
 */
declare(strict_types=1);

namespace AvadaMcp\Lab;

if (!defined('ABSPATH') || !defined('CLASSIC_AVADA_MCP_LICENSED_LAB') || PHP_SAPI !== 'cli-server') {
    return;
}
require_once __DIR__ . '/Runtime.php';
if (!Runtime::local() || defined('CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE') || defined('CLASSIC_AVADA_MCP_CI_HTTP_ENTRY')) {
    http_response_code(403);
    exit;
}
define('CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE', CLASSIC_AVADA_MCP_LICENSED_LAB);
define('CLASSIC_AVADA_MCP_CI_HTTP_ENTRY', true);
require_once dirname(__DIR__, 2) . '/tests/integration/LocalDraftEditExperiment.php';
require_once __DIR__ . '/DraftCommands.php';
require_once __DIR__ . '/Guard.php';
DraftCommands::boot([Runtime::class, 'permitted']);
add_action('wp_loaded', [Guard::class, 'route'], PHP_INT_MIN);
