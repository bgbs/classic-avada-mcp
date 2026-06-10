<?php
declare( strict_types=1 );

namespace AvadaMcp\Tools;

use AvadaMcp\Avada\ElementCatalog;
use AvadaMcp\Mcp\McpException;
use AvadaMcp\Mcp\Tool;

/**
 * Returns the full parameter schema for a single Avada element.
 */
final class GetElementSchemaTool implements Tool {

	private ElementCatalog $catalog;

	public function __construct( ElementCatalog $catalog ) {
		$this->catalog = $catalog;
	}

	public function name(): string {
		return 'get_element_schema';
	}

	public function description(): string {
		return 'Get the full parameter schema for a single Avada / Fusion Builder element: every parameter\'s '
			. 'name, type, label, description, default value and allowed options (for enum-like params). '
			. 'Also reports whether the element accepts inner content or child elements.';
	}

	public function input_schema(): array {
		return [
			'type'                 => 'object',
			'properties'           => [
				'element' => [
					'type'        => 'string',
					'description' => 'The element shortcode name, e.g. "fusion_button" (from list_elements).',
				],
			],
			'required'             => [ 'element' ],
			'additionalProperties' => false,
		];
	}

	public function execute( array $arguments ) {
		if ( ! $this->catalog->is_available() ) {
			return [ 'error' => 'Fusion Builder is not active; no elements available.' ];
		}

		$element = isset( $arguments['element'] ) ? trim( (string) $arguments['element'] ) : '';
		if ( '' === $element ) {
			throw McpException::invalid_params( 'The "element" argument is required.' );
		}

		$schema = $this->catalog->schema( $element );
		if ( null === $schema ) {
			throw McpException::invalid_params( "Unknown element \"{$element}\". Use list_elements to see valid elements." );
		}

		return $schema;
	}
}
