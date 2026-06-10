<?php
declare( strict_types=1 );

namespace AvadaMcp\Tools;

use AvadaMcp\Avada\ElementCatalog;
use AvadaMcp\Avada\ShortcodeSerializer;
use AvadaMcp\Mcp\McpException;
use AvadaMcp\Mcp\Tool;

/**
 * Updates an existing page: its title, publish status and/or its Fusion
 * Builder content (from a JSON element tree). Lets an agent iterate on a page
 * it previously created instead of producing duplicates.
 */
final class UpdatePageTool implements Tool {

	private ElementCatalog $catalog;

	private ShortcodeSerializer $serializer;

	public function __construct( ElementCatalog $catalog ) {
		$this->catalog    = $catalog;
		$this->serializer = new ShortcodeSerializer( $catalog );
	}

	public function name(): string {
		return 'update_page';
	}

	public function description(): string {
		return 'Update an existing page built with Avada / Fusion Builder. Identify the page by "id" and pass any '
			. 'combination of: "title", "status", and "tree" (the element tree, same shape as create_page). '
			. 'When "tree" is given, "mode" controls whether it replaces the whole page content (default) or is '
			. 'appended after the existing content. At least one of title/status/tree must be provided. '
			. 'Returns the page id and its view/edit URLs.';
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
				'id'     => [
					'type'        => 'integer',
					'description' => 'The id of the page to update (from create_page or list_pages).',
				],
				'title'  => [
					'type'        => 'string',
					'description' => 'New page title. Omit to leave unchanged.',
				],
				'status' => [
					'type'        => 'string',
					'enum'        => [ 'publish', 'draft' ],
					'description' => 'New publish state. Omit to leave unchanged.',
				],
				'tree'   => [
					'type'        => 'array',
					'description' => 'Ordered list of top-level element nodes. Omit to leave content unchanged.',
					'items'       => [ '$ref' => '#/$defs/node' ],
				],
				'mode'   => [
					'type'        => 'string',
					'enum'        => [ 'replace', 'append' ],
					'default'     => 'replace',
					'description' => 'How to apply "tree": replace all page content (default) or append after existing content.',
				],
			],
			'required'             => [ 'id' ],
			'additionalProperties' => false,
			'$defs'                => [ 'node' => $node ],
		];
	}

	public function execute( array $arguments ) {
		if ( ! $this->catalog->is_available() ) {
			throw new McpException( 'Fusion Builder is not active; cannot build pages.' );
		}

		$id = isset( $arguments['id'] ) ? (int) $arguments['id'] : 0;
		if ( $id <= 0 ) {
			throw McpException::invalid_params( 'A positive "id" is required.' );
		}

		$post = get_post( $id );
		if ( null === $post ) {
			throw McpException::invalid_params( "No post found with id {$id}." );
		}

		$has_title  = array_key_exists( 'title', $arguments );
		$has_status = array_key_exists( 'status', $arguments );
		$has_tree   = array_key_exists( 'tree', $arguments );

		if ( ! $has_title && ! $has_status && ! $has_tree ) {
			throw McpException::invalid_params( 'Provide at least one of "title", "status" or "tree" to update.' );
		}

		$update = [ 'ID' => $id ];

		if ( $has_title ) {
			$title = trim( (string) $arguments['title'] );
			if ( '' === $title ) {
				throw McpException::invalid_params( 'The "title" argument cannot be empty.' );
			}
			$update['post_title'] = $title;
		}

		if ( $has_status ) {
			$update['post_status'] = 'publish' === $arguments['status'] ? 'publish' : 'draft';
		}

		if ( $has_tree ) {
			$tree = $arguments['tree'];
			if ( ! is_array( $tree ) || empty( $tree ) ) {
				throw McpException::invalid_params( 'The "tree" argument must be a non-empty array of element nodes.' );
			}

			$serialized = $this->serializer->serialize_tree( $tree );
			$mode       = isset( $arguments['mode'] ) && 'append' === $arguments['mode'] ? 'append' : 'replace';

			$update['post_content'] = 'append' === $mode
				? trim( $post->post_content . "\n" . $serialized )
				: $serialized;
		}

		$result = wp_update_post( $update, true );

		if ( is_wp_error( $result ) ) {
			throw new McpException( 'Failed to update page: ' . $result->get_error_message() );
		}

		// Ensure the page still renders through Fusion Builder.
		if ( $has_tree && 'active' !== get_post_meta( $id, 'fusion_builder_status', true ) ) {
			update_post_meta( $id, 'fusion_builder_status', 'active' );
		}

		$updated = [];
		if ( $has_title ) {
			$updated[] = 'title';
		}
		if ( $has_status ) {
			$updated[] = 'status';
		}
		if ( $has_tree ) {
			$updated[] = 'content';
		}

		$fresh = get_post( $id );

		return [
			'id'       => $id,
			'updated'  => $updated,
			'title'    => $fresh->post_title,
			'status'   => $fresh->post_status,
			'view_url' => get_permalink( $id ),
			'edit_url' => admin_url( 'post.php?post=' . $id . '&action=edit' ),
		];
	}
}
