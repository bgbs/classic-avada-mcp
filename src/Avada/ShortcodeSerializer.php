<?php
declare( strict_types=1 );

namespace AvadaMcp\Avada;

use AvadaMcp\Mcp\McpException;

/**
 * Serialises a JSON element tree into a Fusion Builder shortcode string.
 *
 * Node shape:
 *   {
 *     "element":  "fusion_button",     // required, a registered shortcode
 *     "params":   { "color": "blue" }, // optional attribute map
 *     "content":  "Click me",          // optional inner text/HTML
 *     "children": [ ...nodes ]          // optional nested nodes
 *   }
 */
final class ShortcodeSerializer {

	private ElementCatalog $catalog;

	public function __construct( ElementCatalog $catalog ) {
		$this->catalog = $catalog;
	}

	/**
	 * @param array<int,mixed> $tree
	 * @throws McpException
	 */
	public function serialize_tree( array $tree ): string {
		$parts = [];
		foreach ( $tree as $node ) {
			if ( ! is_array( $node ) ) {
				throw McpException::invalid_params( 'Each tree node must be an object.' );
			}
			$parts[] = $this->serialize_node( $node, [] );
		}
		return implode( "\n", $parts );
	}

	/**
	 * @param array<string,mixed> $node
	 * @param array<int,string>   $path For error messages.
	 * @throws McpException
	 */
	private function serialize_node( array $node, array $path ): string {
		$element = isset( $node['element'] ) ? (string) $node['element'] : '';
		if ( '' === $element ) {
			throw McpException::invalid_params( 'Node is missing "element".', [ 'path' => $path ] );
		}

		if ( $this->catalog->is_available() && ! $this->catalog->is_valid_element( $element ) ) {
			throw McpException::invalid_params(
				"Unknown element \"{$element}\". Use list_elements to see valid elements.",
				[ 'path' => array_merge( $path, [ $element ] ) ]
			);
		}

		$attrs    = isset( $node['params'] ) && is_array( $node['params'] ) ? $node['params'] : [];
		$content  = isset( $node['content'] ) ? (string) $node['content'] : '';
		$children = isset( $node['children'] ) && is_array( $node['children'] ) ? $node['children'] : [];

		$attr_string = $this->render_attributes( $attrs );

		$inner = $content;
		if ( ! empty( $children ) ) {
			$child_parts = [];
			foreach ( $children as $child ) {
				if ( ! is_array( $child ) ) {
					throw McpException::invalid_params( 'Each child node must be an object.', [ 'path' => array_merge( $path, [ $element ] ) ] );
				}
				$child_parts[] = $this->serialize_node( $child, array_merge( $path, [ $element ] ) );
			}
			$inner .= implode( '', $child_parts );
		}

		return "[{$element}{$attr_string}]{$inner}[/{$element}]";
	}

	/**
	 * @param array<string,mixed> $attrs
	 */
	private function render_attributes( array $attrs ): string {
		$out = '';
		foreach ( $attrs as $key => $value ) {
			$key = preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $key ) );
			if ( '' === $key ) {
				continue;
			}
			$out .= ' ' . $key . '="' . $this->sanitize_value( $value ) . '"';
		}
		return $out;
	}

	/**
	 * @param mixed $value
	 */
	private function sanitize_value( $value ): string {
		if ( is_bool( $value ) ) {
			return $value ? 'yes' : 'no';
		}
		if ( is_array( $value ) ) {
			$value = implode( ',', array_map( 'strval', $value ) );
		}
		$value = (string) $value;
		// Shortcode attribute values cannot safely contain double quotes or `]`.
		return str_replace( [ '"', ']', '[' ], [ '”', '］', '［' ], $value );
	}
}
