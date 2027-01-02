<?php
/**
 * Plugin Name: Classic Avada MCP Local Editor
 * Description: Opt-in draft editing for an isolated licensed loopback installation only.
 * Version: 0.4.0-beta.4
 * Requires PHP: 8.1
 * Requires at least: 7.2
 * Requires Plugins: classic-avada-mcp, mcp-adapter
 * License: MIT
 */
declare(strict_types=1);

namespace AvadaMcp\Lab;

if (!defined('ABSPATH')) {
    return;
}
if (!defined('CLASSIC_AVADA_MCP_LOCAL_EDIT_SCOPE') || PHP_SAPI !== 'cli-server') {
    // A tab opened while enabled may outlive its grant. Do not pass its
    // protected form, AJAX save or heartbeat on to an unguarded WP handler.
    if (isset($_POST['ca_request']) || isset($_POST['ca_token']) || isset($_POST['ca_intent'])
        || isset($_POST['ca_mode']) || isset($_POST['data']['ca_token'])) {
        http_response_code(409);
        header('Content-Type: application/json; charset=UTF-8');
        echo '{"status":"conflict","reason":"editor_scope_closed"}';
        exit;
    }
    return;
}
require_once __DIR__ . '/Runtime.php';
// A misconfigured lab must not silently fall back to an unprotected editor.
if (!Runtime::local()) {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/DraftStore.php';
require_once __DIR__ . '/DraftCommands.php';
require_once __DIR__ . '/Guard.php';
DraftCommands::boot();
add_action('wp_loaded', [Guard::class, 'route'], PHP_INT_MIN);
