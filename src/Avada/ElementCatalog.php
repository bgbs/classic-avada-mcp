<?php
declare( strict_types=1 );

namespace AvadaMcp\Avada;

/**
 * Reads the live Fusion Builder element registry and exposes it as plain,
 * serialisable data structures suitable for MCP tool schemas.
 *
 * Fusion registers every element on the `fusion_builder_before_init` action and
 * stores the module (including its raw `params`) in the global
 * `$all_fusion_builder_elements`. The full param processing is gated to the
 * admin/builder context, but the raw params we need are always present.
 */
final class ElementCatalog {

	/** @var array<string,array<string,mixed>>|null */
	private ?array $raw = null;

	/**
	 * Whether Fusion Builder is available. Evaluated lazily (not in the
	 * constructor) because plugin load order is not guaranteed — Fusion Builder
	 * may be loaded after this plugin on the `plugins_loaded` hook.
	 */
	public function is_available(): bool {
		return function_exists( 'fusion_builder_map' );
	}

	public function exists( string $shortcode ): bool {
		$raw = $this->raw();
		return isset( $raw[ $shortcode ] );
	}

	/**
	 * Whether a shortcode is usable when building a page. True if it is a known
	 * Fusion element, or any registered WordPress shortcode (covers structural
	 * or third-party shortcodes not present in the element picker registry).
	 */
	public function is_valid_element( string $shortcode ): bool {
		if ( $this->exists( $shortcode ) ) {
			return true;
		}
		return function_exists( 'shortcode_exists' ) && shortcode_exists( $shortcode );
	}

	/**
	 * Lightweight list of elements: name, label, description, category, param count.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function summaries(): array {
		$out = [];
		foreach ( $this->raw() as $shortcode => $module ) {
			$params = isset( $module['params'] ) && is_array( $module['params'] ) ? $module['params'] : [];
			$out[]  = [
				'name'        => $shortcode,
				'label'       => isset( $module['name'] ) ? (string) $module['name'] : $shortcode,
				'description' => isset( $module['description'] ) ? wp_strip_all_tags( (string) $module['description'] ) : '',
				'category'    => $this->category( $module ),
				'param_count' => count( $this->only_real_params( $params ) ),
				'has_content' => ! empty( $module['inline_editor'] ) || $this->has_content_param( $params ),
			];
		}
		usort( $out, static fn( $a, $b ) => strcmp( $a['name'], $b['name'] ) );
		return $out;
	}

	/**
	 * Full parameter schema for a single element.
	 *
	 * @return array<string,mixed>|null
	 */
	public function schema( string $shortcode ): ?array {
		$raw = $this->raw();
		if ( ! isset( $raw[ $shortcode ] ) ) {
			return null;
		}

		$module = $raw[ $shortcode ];
		$params = isset( $module['params'] ) && is_array( $module['params'] ) ? $module['params'] : [];

		$fields = [];
		foreach ( $this->only_real_params( $params ) as $param ) {
			$field = [
				'param_name'  => (string) $param['param_name'],
				'type'        => isset( $param['type'] ) ? (string) $param['type'] : 'textfield',
				'label'       => isset( $param['heading'] ) ? wp_strip_all_tags( (string) $param['heading'] ) : '',
				'description' => isset( $param['description'] ) ? wp_strip_all_tags( (string) $param['description'] ) : '',
			];

			if ( array_key_exists( 'default', $param ) && is_scalar( $param['default'] ) ) {
				$field['default'] = $param['default'];
			}

			if ( isset( $param['value'] ) && is_array( $param['value'] ) ) {
				$field['options'] = $this->normalise_options( $param['value'] );
			}

			$fields[] = $field;
		}

		return [
			'name'        => $shortcode,
			'label'       => isset( $module['name'] ) ? (string) $module['name'] : $shortcode,
			'description' => isset( $module['description'] ) ? wp_strip_all_tags( (string) $module['description'] ) : '',
			'category'    => $this->category( $module ),
			'accepts_content'  => ! empty( $module['inline_editor'] ) || $this->has_content_param( $params ),
			'accepts_children' => $this->accepts_children( $shortcode, $module ),
			'params'      => $fields,
		];
	}

	/**
	 * Ensure the registry is populated and return it.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function raw(): array {
		if ( null !== $this->raw ) {
			return $this->raw;
		}

		global $all_fusion_builder_elements;

		if ( $this->is_available() ) {
			// Element callbacks are hooked to these actions; firing them populates
			// the registry. pagenow is referenced inside fusion_builder_map().
			// Most elements register on `fusion_builder_before_init`; the
			// structural ones (container, column, column_inner) register on
			// `fusion_builder_wp_loaded`, so we fire both.
			if ( empty( $GLOBALS['pagenow'] ) ) {
				$GLOBALS['pagenow'] = 'post.php';
			}
			if ( 0 === did_action( 'fusion_builder_before_init' ) ) {
				do_action( 'fusion_builder_before_init' );
			}
			if ( 0 === did_action( 'fusion_builder_wp_loaded' ) ) {
				do_action( 'fusion_builder_wp_loaded' );
			}
		}

		$this->raw = is_array( $all_fusion_builder_elements ) ? $all_fusion_builder_elements : [];
		return $this->raw;
	}

	/**
	 * Filter out UI-only "params" that have no param_name (info boxes, subgroups).
	 *
	 * @param array<int,mixed> $params
	 * @return array<int,array<string,mixed>>
	 */
	private function only_real_params( array $params ): array {
		$out = [];
		foreach ( $params as $param ) {
			if ( is_array( $param ) && ! empty( $param['param_name'] ) ) {
				$out[] = $param;
			}
		}
		return $out;
	}

	/**
	 * @param array<int,mixed> $params
	 */
	private function has_content_param( array $params ): bool {
		foreach ( $params as $param ) {
			if ( is_array( $param ) && ( $param['param_name'] ?? '' ) === 'element_content' ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array<string,mixed> $module
	 */
	private function accepts_children( string $shortcode, array $module ): bool {
		// Containers, rows and columns are the structural elements that nest others.
		$structural = [
			'fusion_builder_container',
			'fusion_builder_row',
			'fusion_builder_row_inner',
			'fusion_builder_column',
			'fusion_builder_column_inner',
		];
		if ( in_array( $shortcode, $structural, true ) ) {
			return true;
		}
		// Multi-element parents (tabs, accordions, sliders…) contain child elements.
		return isset( $module['multi'] ) && 'multi_element_parent' === $module['multi'];
	}

	/**
	 * @param array<string,mixed> $module
	 */
	private function category( array $module ): string {
		if ( isset( $module['category'] ) && is_string( $module['category'] ) ) {
			return $module['category'];
		}
		if ( isset( $module['component'] ) && $module['component'] ) {
			return 'design';
		}
		return 'element';
	}

	/**
	 * Convert Fusion's option maps to a flat {value: label} array of scalars.
	 *
	 * @param array<mixed> $value
	 * @return array<string,string>
	 */
	private function normalise_options( array $value ): array {
		$out = [];
		foreach ( $value as $key => $label ) {
			if ( is_scalar( $label ) ) {
				$out[ (string) $key ] = (string) $label;
			} elseif ( is_array( $label ) && isset( $label['label'] ) && is_scalar( $label['label'] ) ) {
				$out[ (string) $key ] = (string) $label['label'];
			}
		}
		return $out;
	}
}
