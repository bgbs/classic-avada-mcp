<?php
declare( strict_types=1 );

namespace AvadaMcp\Tools;

use AvadaMcp\Avada\ElementCatalog;
use AvadaMcp\Avada\ShortcodeSerializer;
use AvadaMcp\Mcp\McpException;
use AvadaMcp\Mcp\Tool;

/**
 * Creates a WordPress page from a JSON element tree, serialised to Fusion
 * Builder shortcodes and flagged so Avada renders it with the builder.
 */
final class CreatePageTool implements Tool {

	private ElementCatalog $catalog;

	private ShortcodeSerializer $serializer;

	public function __construct( ElementCatalog $catalog ) {
		$this->catalog    = $catalog;
		$this->serializer = new ShortcodeSerializer( $catalog );
	}

	public function name(): string {
		return 'create_page';
	}

	public function description(): string {
		return 'Create a new WordPress page built with Avada / Fusion Builder. '
			. 'Provide a title and a "tree" of elements; each node has an "element" (shortcode name), optional '
			. '"params" (attribute map), optional "content" (inner text/HTML) and optional "children" (nested nodes). '
			. 'Top-level nodes are normally fusion_builder_container > fusion_builder_row > fusion_builder_column > elements. '
			. 'Returns the new page id and its view/edit URLs.';
	}

	public function input_schema(): array {
		$node = [
			'type'                 => 'object',
			'properties'           => [
				'element'  => [
					'type'        => 'string',
					'description' => 'Registered Fusion shortcode, e.g. fusion_builder_container, fusion_title, fusion_button.',
				],
				'params'   => [
					'type'        => 'object',
					'description' => 'Attribute map for the element (see get_element_schema). Booleans are converted to yes/no.',
					'additionalProperties' => [ 'type' => [ 'string', 'number', 'boolean' ] ],
				],
				'content'  => [
					'type'        => 'string',
					'description' => 'Inner content for elements that accept it (e.g. button label, title text).',
				],
				'children' => [
					'type'        => 'array',
					'description' => 'Nested child nodes (for containers, rows, columns, tabs, etc.).',
					'items'       => [ '$ref' => '#/$defs/node' ],
				],
			],
			'required'             => [ 'element' ],
			'additionalProperties' => false,
		];

		return [
			'type'                 => 'object',
			'properties'           => [
				'title'  => [
					'type'        => 'string',
					'description' => 'The page title.',
				],
				'status' => [
					'type'        => 'string',
					'enum'        => [ 'publish', 'draft' ],
					'default'     => 'draft',
					'description' => 'Publish state of the new page.',
				],
				'tree'   => [
					'type'        => 'array',
					'description' => 'Ordered list of top-level element nodes.',
					'items'       => [ '$ref' => '#/$defs/node' ],
				],
			],
			'required'             => [ 'title', 'tree' ],
			'additionalProperties' => false,
			'$defs'                => [ 'node' => $node ],
		];
	}

	public function execute( array $arguments ) {
		if ( ! $this->catalog->is_available() ) {
			throw new McpException( 'Fusion Builder is not active; cannot build pages.' );
		}

		$title = isset( $arguments['title'] ) ? trim( (string) $arguments['title'] ) : '';
		if ( '' === $title ) {
			throw McpException::invalid_params( 'The "title" argument is required.' );
		}

		$tree = $arguments['tree'] ?? null;
		if ( ! is_array( $tree ) || empty( $tree ) ) {
			throw McpException::invalid_params( 'The "tree" argument must be a non-empty array of element nodes.' );
		}

		$status = isset( $arguments['status'] ) && 'publish' === $arguments['status'] ? 'publish' : 'draft';

		$content = $this->serializer->serialize_tree( $tree );

		$post_id = wp_insert_post(
			[
				'post_title'   => $title,
				'post_status'  => $status,
				'post_type'    => 'page',
				'post_content' => $content,
			],
			true
		);

		if ( is_wp_error( $post_id ) ) {
			throw new McpException( 'Failed to create page: ' . $post_id->get_error_message() );
		}

		// Tell Avada this page is built with Fusion Builder so it renders the shortcodes.
		update_post_meta( $post_id, 'fusion_builder_status', 'active' );

		return [
			'id'       => $post_id,
			'title'    => $title,
			'status'   => $status,
			'view_url' => get_permalink( $post_id ),
			'edit_url' => admin_url( 'post.php?post=' . $post_id . '&action=edit' ),
			'shortcode_preview' => mb_substr( $content, 0, 500 ),
		];
	}
}
