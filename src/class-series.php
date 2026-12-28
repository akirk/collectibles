<?php
/**
 * Private collection membership for Open Library series cards.
 *
 * @package Collectibles
 */

namespace Collectibles;

/**
 * Enrich public catalogue results with this collection's private item states.
 */
class Series {
	/**
	 * Read series suggestions for a book the current user can manage.
	 *
	 * @param int    $item_id  Source item ID.
	 * @param string $language MARC code, "all", or empty to follow the source book.
	 * @return array|\WP_Error
	 */
	public static function get_for_item( int $item_id, string $language = '' ) {
		$item = Item::get( $item_id );
		if ( ! $item || ! current_user_can( 'edit_post', $item_id ) || ! current_user_can( 'edit_post', (int) $item->post_parent ) || ! Books::supports_kind( Collection::get_kind( (int) $item->post_parent ) ) ) {
			return new \WP_Error( 'coll_series_forbidden', __( 'You cannot view series suggestions for this book.', 'collectibles' ) );
		}
		if ( '' === $language ) {
			$language = Books::get_language_code( (string) get_post_meta( $item_id, 'language', true ) );
		}

		$catalog = Books::get_series_catalog( (string) get_post_meta( $item_id, 'isbn', true ), $language );
		if ( is_wp_error( $catalog ) || ! $catalog['sections'] ) {
			return $catalog;
		}
		$matches      = array();
		$owned        = Schema::get_owned_statuses();
		$books        = Item::query( array( 'collection' => (int) $item->post_parent ) );
		$edition_keys = array();
		foreach ( $catalog['sections'] as $section ) {
			foreach ( $section['entries'] as $entry ) {
				if ( $entry['isbn'] ) {
					$edition_keys[ $entry['isbn'] ][ $entry['work'] ] = true;
				}
			}
		}
		$unlinked = array();
		foreach ( $books as $book ) {
			$isbn = Books::normalize_isbn( (string) get_post_meta( $book->ID, 'isbn', true ) );
			if ( $isbn && '' === Books::get_cached_work_key( $book->ID ) && ! isset( $edition_keys[ $isbn ] ) ) {
				$unlinked[] = $isbn;
			}
		}
		if ( $unlinked ) {
			$resolved = Books::resolve_work_keys( $unlinked );
			if ( is_wp_error( $resolved ) ) {
				return $resolved;
			}
		}
		foreach ( $books as $book ) {
			$key  = Books::get_cached_work_key( $book->ID );
			$isbn = Books::normalize_isbn( (string) get_post_meta( $book->ID, 'isbn', true ) );
			if ( '' === $key && isset( $edition_keys[ $isbn ] ) && 1 === count( $edition_keys[ $isbn ] ) ) {
				$key = (string) array_key_first( $edition_keys[ $isbn ] );
			}
			if ( '' === $key ) {
				continue;
			}
			$status            = Item::get_status( $book->ID );
			$front             = Item::get_side_photo_id( $book->ID, Item::FRONT_META_KEY );
			$matches[ $key ][] = array(
				'id'       => $book->ID,
				'title'    => get_the_title( $book ),
				'url'      => App::get_url( $item->post_parent . '/item/' . $book->ID ),
				'cover'    => (string) wp_get_attachment_image_url( $front ? $front : get_post_thumbnail_id( $book->ID ), 'medium' ),
				'status'   => $status,
				'language' => (string) get_post_meta( $book->ID, 'language', true ),
				'isbn'     => $isbn,
				'owned'    => in_array( $status, $owned, true ),
				'wishlist' => Schema::STATUS_WANTED === $status,
				'current'  => $book->ID === $item_id,
			);
		}
		foreach ( $catalog['sections'] as &$section ) {
			$section['owned']    = 0;
			$section['wishlist'] = 0;
			foreach ( $section['entries'] as &$entry ) {
				$entry['matches']  = $matches[ $entry['work'] ] ?? array();
				$entry['owned']    = in_array( true, array_column( $entry['matches'], 'owned' ), true );
				$entry['wishlist'] = in_array( true, array_column( $entry['matches'], 'wishlist' ), true );
				$entry['current']  = in_array( true, array_column( $entry['matches'], 'current' ), true );
				$match             = $entry['matches'] ? reset( $entry['matches'] ) : null;
				foreach ( $entry['matches'] as $candidate ) {
					if ( $candidate['owned'] || $candidate['current'] ) {
						$match = $candidate;
						if ( $candidate['current'] ) {
							break;
						}
					}
				}
				$state                = $entry['owned'] ? 'owned' : ( $entry['wishlist'] ? 'wishlist' : 'missing' );
				$labels               = array(
					'owned'    => '✓ ' . __( 'You have this title', 'collectibles' ),
					'wishlist' => '★ ' . __( 'On your wishlist', 'collectibles' ),
					'missing'  => $match ? Schema::get_status_label( $match['status'] ) : __( 'Not matched in this collection', 'collectibles' ),
				);
				$entry['class']       = 'coll-series-card is-' . $state . ( $entry['current'] ? ' is-current' : '' );
				$entry['label']       = $labels[ $state ];
				$entry['url']         = $match['url'] ?? '';
				$entry['title']       = $match ? $match['title'] : $entry['title'];
				$entry['cover']       = ! empty( $match['cover'] ) ? $match['cover'] : $entry['cover'];
				$entry['details']     = array_filter( array( $entry['current'] ? __( 'This book', 'collectibles' ) : '', $match['language'] ?? '', $match['isbn'] ?? '' ) );
				$section['owned']    += $entry['owned'] ? 1 : 0;
				$section['wishlist'] += ! $entry['owned'] && $entry['wishlist'] ? 1 : 0;
			}
			unset( $entry );
		}
		unset( $section );
		return $catalog;
	}
}
