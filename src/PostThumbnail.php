<?php
/**
 * Validation and output of a post's featured image (`_thumbnail_id`).
 *
 * @package gn-mcp-bridge
 * @since   1.10.0
 */

namespace GN\McpBridge;

/**
 * Resolves and validates the `featured_image` input of create-post/update-post,
 * and builds the `featured_image` output of get-post/create-post/update-post.
 *
 * `_thumbnail_id` is protected meta, so it never goes through
 * update-post-meta's allow-list: the attachment ID is validated here (an
 * existing image attachment the current user can read, on a post type that
 * supports thumbnails), then written with set_post_thumbnail().
 *
 * @since 1.10.0
 */
class PostThumbnail {

	/**
	 * Validate a requested featured image and return the attachment ID to set.
	 *
	 * `0` means "no featured image" (removal on update-post). Validation does not
	 * check the post type for `0`, so removing a thumbnail always works.
	 *
	 * @since 1.10.0
	 * @param mixed  $value     Requested attachment ID.
	 * @param string $post_type Post type of the target post.
	 * @return int|\WP_Error Attachment ID (`0` for none), or error explaining the refusal.
	 */
	public static function resolve( $value, $post_type ) {
		if ( is_string( $value ) && ctype_digit( $value ) ) {
			$value = (int) $value;
		}

		if ( ! is_int( $value ) || $value < 0 ) {
			return self::error(
				__( 'featured_image must be an attachment ID (a positive integer), or 0 to remove the featured image.', 'gn-mcp-bridge' )
			);
		}

		if ( 0 === $value ) {
			return 0;
		}

		if ( ! post_type_supports( $post_type, 'thumbnail' ) ) {
			return new \WP_Error(
				'gn_mcp_featured_image_unsupported',
				sprintf(
					/* translators: %s: post type. */
					__( 'Post type "%s" does not support featured images.', 'gn-mcp-bridge' ),
					$post_type
				),
				array( 'status' => 400 )
			);
		}

		$attachment = get_post( $value );

		// An unreadable attachment gets the same answer as a missing one, so a
		// caller can't probe for private media by ID.
		if (
			! $attachment instanceof \WP_Post
			|| 'attachment' !== $attachment->post_type
			|| ! current_user_can( 'read_post', $value )
		) {
			return self::error(
				sprintf(
					/* translators: %d: attachment ID. */
					__( 'No media library attachment with ID %d was found. featured_image must be the ID of an existing image in the media library.', 'gn-mcp-bridge' ),
					$value
				)
			);
		}

		if ( ! wp_attachment_is_image( $value ) ) {
			return self::error(
				sprintf(
					/* translators: %d: attachment ID. */
					__( 'Attachment %d is not an image and cannot be used as a featured image.', 'gn-mcp-bridge' ),
					$value
				)
			);
		}

		return $value;
	}

	/**
	 * Current featured image of a post.
	 *
	 * @since 1.10.0
	 * @param int|\WP_Post $post Post ID or object.
	 * @return array{id: int, url: string, alt: string}|null Featured image, or null when none.
	 */
	public static function current( $post ) {
		$id = (int) get_post_thumbnail_id( $post );

		if ( $id <= 0 ) {
			return null;
		}

		$url = wp_get_attachment_image_url( $id, 'full' );
		$alt = get_post_meta( $id, '_wp_attachment_image_alt', true );

		return array(
			'id'  => $id,
			'url' => is_string( $url ) ? $url : '',
			'alt' => is_string( $alt ) ? $alt : '',
		);
	}

	/**
	 * JSON schema of the `featured_image` output, shared by the three abilities.
	 *
	 * @since 1.10.0
	 * @return array JSON schema.
	 */
	public static function output_schema() {
		return array(
			'type'       => array( 'object', 'null' ),
			'properties' => array(
				'id'  => array( 'type' => 'integer' ),
				'url' => array( 'type' => 'string' ),
				'alt' => array( 'type' => 'string' ),
			),
		);
	}

	/**
	 * Build the generic invalid-value error.
	 *
	 * @since 1.10.0
	 * @param string $message Error message.
	 * @return \WP_Error
	 */
	private static function error( $message ) {
		return new \WP_Error( 'gn_mcp_invalid_featured_image', $message, array( 'status' => 400 ) );
	}
}
