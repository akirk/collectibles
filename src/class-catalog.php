<?php
/**
 * Shared catalogue photo imports.
 *
 * @package Collectibles
 */

namespace Collectibles;

/**
 * Providers supply a trusted photo source and retain their own validation rules.
 */
abstract class Catalog {
	protected const PHOTO_FRONT = false;

	/**
	 * Import a catalogue photo without replacing an existing collector photo.
	 *
	 * @param int $item_id Item ID.
	 * @return int|\WP_Error Attachment ID, zero when skipped, or error.
	 */
	public static function import_photo( int $item_id ) {
		$item = Item::get( $item_id );
		if ( ! $item || ! current_user_can( 'edit_post', $item_id ) || ! current_user_can( 'upload_files' ) || ! static::supports_kind( Collection::get_kind( (int) $item->post_parent ) ) ) {
			return new \WP_Error( 'coll_photo_forbidden', __( 'You cannot import a photo for this item.', 'collectibles' ) );
		}
		if ( Item::get_photo_ids( $item_id ) ) {
			delete_post_meta( $item_id, '_coll_photo_warning' );
			return 0;
		}
		$lock   = 'coll_photo_import_' . $item_id;
		$locked = get_option( $lock );
		if ( $locked && (int) $locked < time() - 300 ) {
			delete_option( $lock );
		}
		if ( ! add_option( $lock, time(), '', false ) ) {
			return new \WP_Error( 'coll_photo_busy', __( 'A photo import is already running for this item.', 'collectibles' ) );
		}
		try {
			$source = static::photo_source( $item_id );
			if ( is_wp_error( $source ) || ! $source ) {
				return is_wp_error( $source ) ? $source : 0;
			}
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$attachment = media_sideload_image( $source['url'], $item_id, $item->post_title . ' — ' . $source['label'], 'id' );
			if ( is_wp_error( $attachment ) ) {
				return static::photo_error( $attachment );
			}
			if ( get_post_thumbnail_id( $item_id ) || count( Item::get_photo_ids( $item_id ) ) > 1 || ! static::photo_is_current( $item_id, $source ) ) {
				wp_delete_attachment( $attachment, true );
				return 0;
			}
			wp_update_post(
				array(
					'ID'           => $attachment,
					'post_excerpt' => $source['label'] . ': ' . $source['source'],
				)
			);
			update_post_meta( $attachment, '_coll_catalog_source', $source['source'] );
			if ( static::PHOTO_FRONT ) {
				update_post_meta( $item_id, Item::FRONT_META_KEY, $attachment );
			}
			set_post_thumbnail( $item_id, $attachment );
			delete_post_meta( $item_id, '_coll_photo_warning' );
			return $attachment;
		} finally {
			delete_option( $lock );
		}
	}

	/**
	 * Resolve the provider's validated URL, attribution and optional reference.
	 *
	 * @param int $item_id Item ID.
	 * @return array|\WP_Error Empty when no catalogue image is available.
	 */
	abstract protected static function photo_source( int $item_id );

	/**
	 * Providers can reject a source whose reference changed during the download.
	 *
	 * @param int   $item_id Item ID.
	 * @param array $source  Resolved source.
	 */
	protected static function photo_is_current( int $item_id, array $source ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Provider hook.
		return true;
	}

	/**
	 * Providers can treat a missing image differently from a download failure.
	 *
	 * @param \WP_Error $error Media error.
	 * @return int|\WP_Error
	 */
	protected static function photo_error( \WP_Error $error ) {
		return $error;
	}
}
