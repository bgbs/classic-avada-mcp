<?php
declare( strict_types=1 );

namespace AvadaMcp\Avada;

/**
 * Parses a Fusion Builder shortcode string back into the JSON element tree
 * used by create_page / update_page. The inverse of ShortcodeSerializer.
 *
 * Node shape: { element, params?, content?, children? }
 */
final class ShortcodeParser {

	private ElementCatalog $catalog;

	public function __construct( ElementCatalog $catalog ) {
		$this->catalog = $catalog;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public function parse( string $content ): array {
		return $this->parse_level( $content );
	}

	/**
	 * Parse one nesting level, recursing into the inner content of each element.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function parse_level( string $s ): array {
		$nodes  = [];
		$offset = 0;
		$len    = strlen( $s );
		$re     = '/\[(\/?)([a-zA-Z0-9_]+)([^\]]*?)(\/?)\]/';

		while ( $offset < $len && preg_match( $re, $s, $m, PREG_OFFSET_CAPTURE, $offset ) ) {
			$full       = $m[0][0];
			$pos        = $m[0][1];
			$is_close   = '/' === $m[1][0];
			$tag        = $m[2][0];
			$attrs      = $m[3][0];
			$self_close = '/' === $m[4][0];
			$after      = $pos + strlen( $full );

			if ( $is_close || ! $this->is_element( $tag ) ) {
				$offset = $after;
				continue;
			}

			if ( $self_close ) {
				$nodes[] = $this->make_node( $tag, $attrs, '', [] );
				$offset  = $after;
				continue;
			}

			// Find the matching close tag, accounting for same-tag nesting.
			$close_re    = '/\[(\/?)' . preg_quote( $tag, '/' ) . '\b[^\]]*?\]/';
			$depth       = 1;
			$search_from = $after;
			$inner       = '';
			$close_end   = $len;

			while ( preg_match( $close_re, $s, $cm, PREG_OFFSET_CAPTURE, $search_from ) ) {
				$c_full  = $cm[0][0];
				$c_pos   = $cm[0][1];
				$c_close = '/' === $cm[1][0];

				if ( $c_close ) {
					$depth--;
					if ( 0 === $depth ) {
						$inner     = substr( $s, $after, $c_pos - $after );
						$close_end = $c_pos + strlen( $c_full );
						break;
					}
				} else {
					$depth++;
				}
				$search_from = $c_pos + strlen( $c_full );
			}

			if ( 1 === $depth && '' === $inner ) {
				// Unbalanced: treat the remainder as inner content.
				$inner     = substr( $s, $after );
				$close_end = $len;
			}

			$children = $this->parse_level( $inner );
			$text     = empty( $children ) ? trim( $inner ) : '';

			$nodes[] = $this->make_node( $tag, $attrs, $text, $children );
			$offset  = $close_end;
		}

		return $nodes;
	}

	private function is_element( string $tag ): bool {
		if ( 0 === strpos( $tag, 'fusion_' ) || 0 === strpos( $tag, 'awb_' ) ) {
			return true;
		}
		return $this->catalog->is_valid_element( $tag );
	}

	/**
	 * @param array<int,array<string,mixed>> $children
	 * @return array<string,mixed>
	 */
	private function make_node( string $tag, string $attrs, string $content, array $children ): array {
		$node = [ 'element' => $tag ];

		$params = shortcode_parse_atts( $attrs );
		if ( is_array( $params ) && ! empty( $params ) ) {
			$node['params'] = $params;
		}

		if ( '' !== $content ) {
			$node['content'] = $content;
		}

		if ( ! empty( $children ) ) {
			$node['children'] = $children;
		}

		return $node;
	}
}
