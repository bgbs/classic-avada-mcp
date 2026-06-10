<?php
declare( strict_types=1 );

namespace AvadaMcp\Mcp;

/**
 * Minimal MCP server implementing the JSON-RPC 2.0 methods needed for a
 * stateless, tool-only Streamable HTTP endpoint:
 *   - initialize
 *   - notifications/initialized (notification, no response)
 *   - ping
 *   - tools/list
 *   - tools/call
 */
final class Server {

	/** Protocol version this server defaults to if the client does not send one. */
	private const DEFAULT_PROTOCOL_VERSION = '2025-06-18';

	private ToolRegistry $tools;

	public function __construct( ToolRegistry $tools ) {
		$this->tools = $tools;
	}

	/**
	 * Handle one decoded JSON-RPC message.
	 *
	 * @param array<string,mixed> $message Decoded JSON-RPC request/notification.
	 * @return array<string,mixed>|null    JSON-RPC response, or null for notifications.
	 */
	public function handle( array $message ): ?array {
		$id     = $message['id'] ?? null;
		$method = isset( $message['method'] ) && is_string( $message['method'] ) ? $message['method'] : '';
		$params = isset( $message['params'] ) && is_array( $message['params'] ) ? $message['params'] : [];

		// Notifications have no `id` and never receive a response.
		$is_notification = ! array_key_exists( 'id', $message );

		try {
			if ( '' === $method ) {
				throw new McpException( 'Missing method.', McpException::INVALID_REQUEST );
			}

			$result = $this->dispatch( $method, $params );

			if ( $is_notification ) {
				return null;
			}

			return [
				'jsonrpc' => '2.0',
				'id'      => $id,
				'result'  => $result,
			];
		} catch ( McpException $e ) {
			if ( $is_notification ) {
				return null;
			}
			return $this->error( $id, $e->getCode(), $e->getMessage(), $e->data() );
		} catch ( \Throwable $e ) {
			if ( $is_notification ) {
				return null;
			}
			return $this->error( $id, McpException::INTERNAL_ERROR, $e->getMessage() );
		}
	}

	/**
	 * @param array<string,mixed> $params
	 * @return mixed
	 * @throws McpException
	 */
	private function dispatch( string $method, array $params ) {
		switch ( $method ) {
			case 'initialize':
				return $this->initialize( $params );

			case 'ping':
				return (object) [];

			case 'notifications/initialized':
			case 'notifications/cancelled':
				return null; // Notification; response suppressed by caller.

			case 'tools/list':
				return [ 'tools' => $this->tools->definitions() ];

			case 'tools/call':
				return $this->call_tool( $params );

			default:
				throw new McpException( "Unknown method: {$method}", McpException::METHOD_NOT_FOUND );
		}
	}

	/**
	 * @param array<string,mixed> $params
	 * @return array<string,mixed>
	 */
	private function initialize( array $params ): array {
		$client_version = isset( $params['protocolVersion'] ) && is_string( $params['protocolVersion'] )
			? $params['protocolVersion']
			: self::DEFAULT_PROTOCOL_VERSION;

		return [
			'protocolVersion' => $client_version,
			'capabilities'    => [
				'tools' => [ 'listChanged' => false ],
			],
			'serverInfo'      => [
				'name'    => 'avada-mcp',
				'version' => defined( 'AVADA_MCP_VERSION' ) ? AVADA_MCP_VERSION : '0.0.0',
			],
		];
	}

	/**
	 * @param array<string,mixed> $params
	 * @return array<string,mixed>
	 * @throws McpException
	 */
	private function call_tool( array $params ): array {
		$name = isset( $params['name'] ) && is_string( $params['name'] ) ? $params['name'] : '';
		if ( '' === $name ) {
			throw McpException::invalid_params( 'Missing tool name.' );
		}

		$tool = $this->tools->get( $name );
		if ( null === $tool ) {
			throw McpException::invalid_params( "Unknown tool: {$name}" );
		}

		$arguments = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : [];

		try {
			$result = $tool->execute( $arguments );
		} catch ( McpException $e ) {
			// Tool execution errors are reported in-band so the model can react.
			return [
				'content' => [ [ 'type' => 'text', 'text' => $e->getMessage() ] ],
				'isError' => true,
			];
		}

		$text = is_string( $result ) ? $result : (string) wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );

		$payload = [
			'content' => [ [ 'type' => 'text', 'text' => $text ] ],
			'isError' => false,
		];

		if ( ! is_string( $result ) && ( is_array( $result ) || is_object( $result ) ) ) {
			$payload['structuredContent'] = $result;
		}

		return $payload;
	}

	/**
	 * @param int|string|null      $id
	 * @param array<string,mixed>|null $data
	 * @return array<string,mixed>
	 */
	private function error( $id, int $code, string $message, ?array $data = null ): array {
		$error = [
			'code'    => $code,
			'message' => $message,
		];
		if ( null !== $data ) {
			$error['data'] = $data;
		}
		return [
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => $error,
		];
	}
}
