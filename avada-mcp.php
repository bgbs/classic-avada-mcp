<?php
/**
 * Plugin Name:       Avada MCP
 * Plugin URI:        https://github.com/gerardaskes2/avada-mcp
 * Description:       Exposes Avada / Fusion Builder element functionality as MCP tools over a REST endpoint, so an AI agent can build pages.
 * Version:           0.2.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            studioimpres
 * License:           MIT
 * Text Domain:       avada-mcp
 *
 * @package AvadaMcp
 */

declare( strict_types=1 );

namespace AvadaMcp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AVADA_MCP_VERSION', '0.2.0' );
define( 'AVADA_MCP_FILE', __FILE__ );
define( 'AVADA_MCP_DIR', plugin_dir_path( __FILE__ ) );

// Composer autoloader (preferred) with a lightweight fallback so the plugin
// still loads if `composer install` has not been run yet.
$avada_mcp_autoload = __DIR__ . '/vendor/autoload.php';
if ( is_readable( $avada_mcp_autoload ) ) {
	require $avada_mcp_autoload;
} else {
	spl_autoload_register(
		static function ( $class ) {
			$prefix = 'AvadaMcp\\';
			if ( 0 !== strpos( $class, $prefix ) ) {
				return;
			}
			$relative = substr( $class, strlen( $prefix ) );
			$path     = __DIR__ . '/src/' . str_replace( '\\', '/', $relative ) . '.php';
			if ( is_readable( $path ) ) {
				require $path;
			}
		}
	);
}

register_activation_hook( __FILE__, [ Plugin::class, 'activate' ] );

add_action(
	'plugins_loaded',
	static function () {
		Plugin::instance()->boot();
	}
);
