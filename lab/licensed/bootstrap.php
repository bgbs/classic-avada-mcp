<?php
/**
 * Plugin Name: Classic Avada MCP Local Editor
 * Description: Opt-in draft editing for an isolated licensed loopback installation only.
 * Version: 0.4.0-beta.2
 * Requires PHP: 8.1
 * Requires at least: 7.2
 * Requires Plugins: classic-avada-mcp, mcp-adapter
 * License: MIT
 */
declare(strict_types=1);

namespace AvadaMcp\Lab;

if (!defined('ABSPATH') || !defined('CLASSIC_AVADA_MCP_LOCAL_EDIT_SCOPE') || PHP_SAPI !== 'cli-server') {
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
