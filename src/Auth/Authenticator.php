<?php
declare( strict_types=1 );

namespace AvadaMcp\Auth;

/**
 * Authenticates MCP requests.
 *
 * Two accepted credentials:
 *   1. A bearer token matching the `AVADA_MCP_TOKEN` constant (wp-config.php)
 *      or the auto-generated `avada_mcp_token` option.
 *   2. A logged-in user with `manage_options` (cookie/application-password auth),
 *      handy for local testing in a browser or via WP-CLI.
 */
final class Authenticator {

	public function authorize(): bool {
		if ( $this->bearer_matches() ) {
			return true;
		}

		return current_user_can( 'manage_options' );
	}

	private function bearer_matches(): bool {
		$token = $this->configured_token();
		if ( '' === $token ) {
			return false;
		}

		$provided = $this->bearer_from_request();
		if ( '' === $provided ) {
			return false;
		}

		return hash_equals( $token, $provided );
	}

	private function configured_token(): string {
		if ( defined( 'AVADA_MCP_TOKEN' ) && is_string( AVADA_MCP_TOKEN ) && '' !== AVADA_MCP_TOKEN ) {
			return AVADA_MCP_TOKEN;
		}
		$option = get_option( 'avada_mcp_token' );
		return is_string( $option ) ? $option : '';
	}

	private function bearer_from_request(): string {
		$header = '';

		if ( isset( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
			$header = (string) $_SERVER['HTTP_AUTHORIZATION'];
		} elseif ( isset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
			$header = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
		} elseif ( function_exists( 'getallheaders' ) ) {
			foreach ( getallheaders() as $key => $value ) {
				if ( 'authorization' === strtolower( (string) $key ) ) {
					$header = (string) $value;
					break;
				}
			}
		}

		$header = trim( $header );
		if ( 0 === stripos( $header, 'bearer ' ) ) {
			return trim( substr( $header, 7 ) );
		}

		return '';
	}
}
