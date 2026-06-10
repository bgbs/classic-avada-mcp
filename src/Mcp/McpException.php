<?php
declare( strict_types=1 );

namespace AvadaMcp\Mcp;

use Exception;

/**
 * Exception carrying a JSON-RPC error code, used to abort tool/method handling.
 *
 * @see https://www.jsonrpc.org/specification#error_object
 */
class McpException extends Exception {

	public const PARSE_ERROR      = -32700;
	public const INVALID_REQUEST  = -32600;
	public const METHOD_NOT_FOUND = -32601;
	public const INVALID_PARAMS   = -32602;
	public const INTERNAL_ERROR   = -32603;

	/** @var array<string,mixed>|null */
	private ?array $data;

	/**
	 * @param array<string,mixed>|null $data Optional structured error data.
	 */
	public function __construct( string $message, int $code = self::INTERNAL_ERROR, ?array $data = null ) {
		parent::__construct( $message, $code );
		$this->data = $data;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function data(): ?array {
		return $this->data;
	}

	public static function invalid_params( string $message, ?array $data = null ): self {
		return new self( $message, self::INVALID_PARAMS, $data );
	}
}
