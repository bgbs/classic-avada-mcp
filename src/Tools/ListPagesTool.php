<?php
declare( strict_types=1 );

namespace AvadaMcp\Tools;

use AvadaMcp\Mcp\Tool;

/**
 * Lists WordPress pages so an agent can discover ids to read or update.
 */
final class ListPagesTool implements Tool {

	public function name(): string {
		return 'list_pages';
	}

	public function description(): string {
		return 'List WordPress pages (id, title, status, whether built with Fusion Builder, and URLs). '
			. 'Use this to find the id of a page to read with get_page or modify with update_page.';
	}

	public function input_schema(): array {
		return [
			'type'                 => 'object',
			'properties'           => [
				'status'       => [
					'type'        => 'string',
					'enum'        => [ 'any', 'publish', 'draft', 'pending', 'private' ],
					'default'     => 'any',
					'description' => 'Filter by publish status.',
				],
				'search'       => [
					'type'        => 'string',
					'description' => 'Optional keyword to match against page titles/content.',
				],
				'builder_only' => [
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'When true, only return pages built with Fusion Builder.',
				],
				'limit'        => [
					'type'        => 'integer',
					'default'     => 50,
					'description' => 'Maximum number of pages to return (1-200).',
				],
			],
			'additionalProperties' => false,
		];
	}

	public function execute( array $arguments ) {
		$status = isset( $arguments['status'] ) ? (string) $arguments['status'] : 'any';
		$search = isset( $arguments['search'] ) ? trim( (string) $arguments['search'] ) : '';
		$limit  = isset( $arguments['limit'] ) ? max( 1, min( 200, (int) $arguments['limit'] ) ) : 50;

		$query_args = [
			'post_type'        => 'page',
			'post_status'      => 'any' === $status ? [ 'publish', 'draft', 'pending', 'private', 'future' ] : $status,
			'numberposts'      => $limit,
			'orderby'          => 'modified',
			'order'            => 'DESC',
			'suppress_filters' => false,
		];
		if ( '' !== $search ) {
			$query_args['s'] = $search;
		}

		$posts        = get_posts( $query_args );
		$builder_only = ! empty( $arguments['builder_only'] );
		$pages        = [];

		foreach ( $posts as $post ) {
			$is_builder = 'active' === get_post_meta( $post->ID, 'fusion_builder_status', true );
			if ( $builder_only && ! $is_builder ) {
				continue;
			}
			$pages[] = [
				'id'         => $post->ID,
				'title'      => $post->post_title,
				'status'     => $post->post_status,
				'is_builder' => $is_builder,
				'modified'   => $post->post_modified_gmt,
				'view_url'   => get_permalink( $post->ID ),
				'edit_url'   => admin_url( 'post.php?post=' . $post->ID . '&action=edit' ),
			];
		}

		return [
			'count' => count( $pages ),
			'pages' => $pages,
		];
	}
}
