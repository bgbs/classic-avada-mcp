<?php
declare( strict_types=1 );

namespace AvadaMcp\Mcp;

/**
 * Holds the set of registered MCP tools.
 */
final class ToolRegistry {

	/** @var array<string,Tool> */
	private array $tools = [];

	public function add( Tool $tool ): void {
		$this->tools[ $tool->name() ] = $tool;
	}

	public function has( string $name ): bool {
		return isset( $this->tools[ $name ] );
	}

	public function get( string $name ): ?Tool {
		return $this->tools[ $name ] ?? null;
	}

	/**
	 * @return array<string,Tool>
	 */
	public function all(): array {
		return $this->tools;
	}

	/**
	 * Tool definitions in MCP `tools/list` shape.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function definitions(): array {
		$out = [];
		foreach ( $this->tools as $tool ) {
			$out[] = [
				'name'        => $tool->name(),
				'description' => $tool->description(),
				'inputSchema' => $tool->input_schema(),
			];
		}
		return $out;
	}
}
