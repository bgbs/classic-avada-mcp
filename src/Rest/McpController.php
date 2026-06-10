<?php
declare( strict_types=1 );

namespace AvadaMcp\Rest;

use AvadaMcp\Auth\Authenticator;
use AvadaMcp\Mcp\Server;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Exposes the MCP server over a WordPress REST route using the MCP
 * Streamable HTTP transport (JSON response variant, no SSE).
 *
 * Endpoint: POST /wp-json/avada-mcp/v1/rpc
 */
final class McpController {

	private const NAMESPACE = 'avada-mcp/v1';
	private const ROUTE     = '/rpc';

	private Server $server;

	private Authenticator $auth;

	public function __construct( Server $server, ?Authenticator $auth = null ) {
		$this->server = $server;
		$this->auth   = $auth ?? new Authenticator();
	}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE,
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle' ],
				'permission_callback' => [ $this, 'permission' ],
			]
		);
	}

	public function permission() {
		if ( $this->auth->authorize() ) {
			return true;
		}

		return new WP_Error(
			'avada_mcp_unauthorized',
			'Missing or invalid MCP credentials.',
			[ 'status' => 401 ]
		);
	}

	public function handle( WP_REST_Request $request ): WP_REST_Response {
		$body = $request->get_body();
		$data = json_decode( $body, true );

		if ( null === $data && JSON_ERROR_NONE !== json_last_error() ) {
			return $this->respond(
				[
					'jsonrpc' => '2.0',
					'id'      => null,
					'error'   => [
						'code'    => -32700,
						'message' => 'Parse error: ' . json_last_error_msg(),
					],
				]
			);
		}

		// JSON-RPC batch (array of messages).
		if ( $this->is_batch( $data ) ) {
			$responses = [];
			foreach ( $data as $message ) {
				if ( is_array( $message ) ) {
					$response = $this->server->handle( $message );
					if ( null !== $response ) {
						$responses[] = $response;
					}
				}
			}
			// All-notification batch: nothing to return.
			return empty( $responses )
				? $this->respond( null, 202 )
				: $this->respond( $responses );
		}

		if ( ! is_array( $data ) ) {
			return $this->respond(
				[
					'jsonrpc' => '2.0',
					'id'      => null,
					'error'   => [ 'code' => -32600, 'message' => 'Invalid Request.' ],
				]
			);
		}

		$response = $this->server->handle( $data );

		// Notification: HTTP 202 with empty body per Streamable HTTP transport.
		if ( null === $response ) {
			return $this->respond( null, 202 );
		}

		return $this->respond( $response );
	}

	/**
	 * @param mixed $data
	 */
	private function is_batch( $data ): bool {
		return is_array( $data ) && array_keys( $data ) === range( 0, count( $data ) - 1 ) && ! empty( $data );
	}

	/**
	 * @param mixed $payload
	 */
	private function respond( $payload, int $status = 200 ): WP_REST_Response {
		$response = new WP_REST_Response( $payload, $status );
		$response->header( 'Content-Type', 'application/json; charset=utf-8' );
		return $response;
	}
}
