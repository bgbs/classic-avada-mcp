<?php
declare( strict_types=1 );

namespace AvadaMcp\Mcp;

/**
 * Contract for an MCP tool.
 */
interface Tool {

	/** Machine name (must be unique, snake_case). */
	public function name(): string;

	/** Human-readable description shown to the model. */
	public function description(): string;

	/**
	 * JSON Schema describing the tool's arguments.
	 *
	 * @return array<string,mixed>
	 */
	public function input_schema(): array;

	/**
	 * Execute the tool.
	 *
	 * @param array<string,mixed> $arguments Validated-ish arguments from the client.
	 * @return mixed Result payload (encoded into MCP content by the server).
	 * @throws McpException On invalid input or execution failure.
	 */
	public function execute( array $arguments );
}
