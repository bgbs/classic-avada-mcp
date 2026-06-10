<?php
declare( strict_types=1 );

namespace AvadaMcp\Tools;

use AvadaMcp\Avada\ElementCatalog;
use AvadaMcp\Mcp\Tool;

/**
 * Lists available Avada / Fusion Builder elements (compact form).
 */
final class ListElementsTool implements Tool {

	private ElementCatalog $catalog;

	public function __construct( ElementCatalog $catalog ) {
		$this->catalog = $catalog;
	}

	public function name(): string {
		return 'list_elements';
	}

	public function description(): string {
		return 'List the available Avada / Fusion Builder elements (shortcodes) that can be used to build a page. '
			. 'Returns each element\'s name, label, description and parameter count. '
			. 'Use get_element_schema to fetch the full parameter list for a specific element before building.';
	}

	public function input_schema(): array {
		return [
			'type'                 => 'object',
			'properties'           => [
				'search' => [
					'type'        => 'string',
					'description' => 'Optional case-insensitive filter matched against element name, label and description.',
				],
			],
			'additionalProperties' => false,
		];
	}

	public function execute( array $arguments ) {
		if ( ! $this->catalog->is_available() ) {
			return [ 'error' => 'Fusion Builder is not active; no elements available.' ];
		}

		$search   = isset( $arguments['search'] ) ? strtolower( trim( (string) $arguments['search'] ) ) : '';
		$elements = $this->catalog->summaries();

		if ( '' !== $search ) {
			$elements = array_values(
				array_filter(
					$elements,
					static function ( array $el ) use ( $search ): bool {
						$haystack = strtolower( $el['name'] . ' ' . $el['label'] . ' ' . $el['description'] );
						return false !== strpos( $haystack, $search );
					}
				)
			);
		}

		return [
			'count'    => count( $elements ),
			'elements' => $elements,
		];
	}
}
