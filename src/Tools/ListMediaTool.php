<?php
declare( strict_types=1 );

namespace AvadaMcp\Tools;

use AvadaMcp\Mcp\Tool;

/**
 * Lists media library attachments so an agent can find existing assets to reuse.
 */
final class ListMediaTool implements Tool {

	public function name(): string {
		return 'list_media';
	}

	public function description(): string {
		return 'List items in the WordPress media library (id, title, URL, mime type, date). '
			. 'Optionally filter by a search keyword and/or mime type ("image", "video", or a full type like "image/png").';
	}

	public function input_schema(): array {
		return [
			'type'                 => 'object',
			'properties'           => [
				'search' => [
					'type'        => 'string',
					'description' => 'Optional keyword to match against the media title/filename.',
				],
				'type'   => [
					'type'        => 'string',
					'description' => 'Optional mime filter: "image", "video", "audio", or a full mime type like "image/png".',
				],
				'limit'  => [
					'type'        => 'integer',
					'default'     => 50,
					'description' => 'Maximum number of items to return (1-200).',
				],
			],
			'additionalProperties' => false,
		];
	}

	public function execute( array $arguments ) {
		$search = isset( $arguments['search'] ) ? trim( (string) $arguments['search'] ) : '';
		$type   = isset( $arguments['type'] ) ? trim( (string) $arguments['type'] ) : '';
		$limit  = isset( $arguments['limit'] ) ? max( 1, min( 200, (int) $arguments['limit'] ) ) : 50;

		$query_args = [
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'numberposts'    => $limit,
			'orderby'        => 'date',
			'order'          => 'DESC',
		];
		if ( '' !== $search ) {
			$query_args['s'] = $search;
		}
		if ( '' !== $type ) {
			$query_args['post_mime_type'] = $type;
		}

		$attachments = get_posts( $query_args );
		$items       = [];

		foreach ( $attachments as $att ) {
			$items[] = [
				'id'    => $att->ID,
				'title' => $att->post_title,
				'url'   => wp_get_attachment_url( $att->ID ),
				'mime'  => $att->post_mime_type,
				'date'  => $att->post_date_gmt,
			];
		}

		return [
			'count' => count( $items ),
			'media' => $items,
		];
	}
}
