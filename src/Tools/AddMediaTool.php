<?php
declare( strict_types=1 );

namespace AvadaMcp\Tools;

use AvadaMcp\Mcp\McpException;
use AvadaMcp\Mcp\Tool;

/**
 * Uploads a file into the WordPress media library from a public URL or an
 * absolute server file path, returning the attachment id + URL so it can be
 * referenced by image elements (e.g. fusion_imageframe / fusion_image).
 */
final class AddMediaTool implements Tool {

	public function name(): string {
		return 'add_media';
	}

	public function description(): string {
		return 'Add a file to the WordPress media library from a public http(s) URL or an absolute file path on the '
			. 'server, and return its attachment id and URL. Use the returned id/url in image elements: pass the URL '
			. 'as fusion_imageframe / fusion_image content and the id as image_id. Supports images and video (e.g. mp4).';
	}

	public function input_schema(): array {
		return [
			'type'                 => 'object',
			'properties'           => [
				'source'   => [
					'type'        => 'string',
					'description' => 'A public http(s) URL to download, or an absolute file path on the server.',
				],
				'title'    => [
					'type'        => 'string',
					'description' => 'Optional title for the media item.',
				],
				'alt'      => [
					'type'        => 'string',
					'description' => 'Optional alt text (for images).',
				],
				'filename' => [
					'type'        => 'string',
					'description' => 'Optional filename override (with extension).',
				],
			],
			'required'             => [ 'source' ],
			'additionalProperties' => false,
		];
	}

	public function execute( array $arguments ) {
		$source = isset( $arguments['source'] ) ? trim( (string) $arguments['source'] ) : '';
		if ( '' === $source ) {
			throw McpException::invalid_params( 'A "source" URL or file path is required.' );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$is_url = (bool) preg_match( '#^https?://#i', $source );

		if ( $is_url ) {
			$tmp = download_url( $source );
			if ( is_wp_error( $tmp ) ) {
				throw new McpException( 'Failed to download source: ' . $tmp->get_error_message() );
			}
			$default_name = basename( (string) wp_parse_url( $source, PHP_URL_PATH ) );
		} else {
			if ( ! is_readable( $source ) || ! is_file( $source ) ) {
				throw McpException::invalid_params( "File not readable: {$source}" );
			}
			// media_handle_sideload() moves/deletes tmp_name, so work on a copy.
			$tmp = wp_tempnam( basename( $source ) );
			if ( ! $tmp || ! @copy( $source, $tmp ) ) {
				throw new McpException( "Could not stage file for import: {$source}" );
			}
			$default_name = basename( $source );
		}

		$name = isset( $arguments['filename'] ) && '' !== trim( (string) $arguments['filename'] )
			? sanitize_file_name( (string) $arguments['filename'] )
			: sanitize_file_name( $default_name ?: 'upload' );

		$file_array = [
			'name'     => $name,
			'tmp_name' => $tmp,
		];

		$title = isset( $arguments['title'] ) ? (string) $arguments['title'] : '';

		$id = media_handle_sideload( $file_array, 0, '' !== $title ? $title : null );

		if ( is_wp_error( $id ) ) {
			if ( file_exists( $tmp ) ) {
				@unlink( $tmp );
			}
			throw new McpException( 'Media import failed: ' . $id->get_error_message() );
		}

		if ( isset( $arguments['alt'] ) && '' !== trim( (string) $arguments['alt'] ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( (string) $arguments['alt'] ) );
		}

		$meta  = wp_get_attachment_metadata( $id );
		$sizes = ( is_array( $meta ) && isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) )
			? array_keys( $meta['sizes'] )
			: [];

		return [
			'id'       => $id,
			'url'      => wp_get_attachment_url( $id ),
			'mime'     => get_post_mime_type( $id ),
			'title'    => get_the_title( $id ),
			'filename' => $name,
			'sizes'    => $sizes,
		];
	}
}
