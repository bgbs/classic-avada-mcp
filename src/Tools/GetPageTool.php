<?php
declare( strict_types=1 );

namespace AvadaMcp\Tools;

use AvadaMcp\Avada\ShortcodeParser;
use AvadaMcp\Mcp\McpException;
use AvadaMcp\Mcp\Tool;

/**
 * Reads a page and returns its Fusion Builder content parsed back into the
 * JSON element tree, so an agent can edit it and feed it to update_page.
 */
final class GetPageTool implements Tool {

	private ShortcodeParser $parser;

	public function __construct( ShortcodeParser $parser ) {
		$this->parser = $parser;
	}

	public function name(): string {
		return 'get_page';
	}

	public function description(): string {
		return 'Read a page by id and return its title, status, URLs and its Fusion Builder content parsed into the '
			. 'JSON element tree (same shape used by create_page / update_page). Use this to inspect or edit an '
			. 'existing page: fetch it, modify the returned tree, then pass it to update_page.';
	}

	public function input_schema(): array {
		return [
			'type'                 => 'object',
			'properties'           => [
				'id'      => [
					'type'        => 'integer',
					'description' => 'The id of the page to read (from list_pages).',
				],
				'include_raw' => [
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'When true, also include the raw shortcode string in the response.',
				],
			],
			'required'             => [ 'id' ],
			'additionalProperties' => false,
		];
	}

	public function execute( array $arguments ) {
		$id = isset( $arguments['id'] ) ? (int) $arguments['id'] : 0;
		if ( $id <= 0 ) {
			throw McpException::invalid_params( 'A positive "id" is required.' );
		}

		$post = get_post( $id );
		if ( null === $post ) {
			throw McpException::invalid_params( "No post found with id {$id}." );
		}

		$tree = $this->parser->parse( (string) $post->post_content );

		$result = [
			'id'         => $id,
			'title'      => $post->post_title,
			'status'     => $post->post_status,
			'type'       => $post->post_type,
			'is_builder' => 'active' === get_post_meta( $id, 'fusion_builder_status', true ),
			'view_url'   => get_permalink( $id ),
			'edit_url'   => admin_url( 'post.php?post=' . $id . '&action=edit' ),
			'tree'       => $tree,
		];

		if ( ! empty( $arguments['include_raw'] ) ) {
			$result['raw'] = (string) $post->post_content;
		}

		return $result;
	}
}
