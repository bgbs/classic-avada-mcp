<?php
/**
 * Plugin Name:       Classic Avada MCP
 * Plugin URI:        https://github.com/bgbs/classic-avada-mcp
 * Description:       Default-read-only Avada framework discovery and explicitly scoped draft tests through the WordPress Abilities API and MCP Adapter (development preview).
 * Version:           0.4.0-alpha.9
 * Requires at least: 6.9
 * Requires PHP:      8.1
 * Requires Plugins:  mcp-adapter
 * Author:            studioimpres, Classic Avada MCP contributors
 * License:           MIT
 * Text Domain:       avada-mcp
 */

declare(strict_types=1);
namespace AvadaMcp;

if (!defined('ABSPATH')) {
    exit;
}

define('AVADA_MCP_VERSION', '0.4.0-alpha.9');
define('AVADA_MCP_FILE', __FILE__);
define('AVADA_MCP_DIR', plugin_dir_path(__FILE__));

$autoload = __DIR__ . '/vendor/autoload.php';
if (is_readable($autoload)) {
    require $autoload;
} else {
    spl_autoload_register(static function ($class) {
        $prefix = 'AvadaMcp\\';
        if (0 !== strpos($class, $prefix)) {
            return;
        }
        $path = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_readable($path)) {
            require $path;
        }
    });
}

// Register hooks before either the adapter or the abilities registry initializes.
Plugin::instance()->boot();
