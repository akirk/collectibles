<?php
/**
 * ISBN validation and read-only book lookups from Open Library.
 *
 * @package Collectibles
 */

namespace Collectibles;

/**
 * Cached edition and author metadata, without a provider account.
 */
class Books {

	/**
	 * Identify an existing book without making one request per collection item.
	 *
	 * @param int $item_id Book item ID.
	 */
	public static function get_cached_work_key( int $item_id ): string {
		$isbn = self::normalize_isbn( (string) get_post_meta( $item_id, 'isbn', true ) );
		if ( '' === $isbn ) {
			return '';
		}
		$edition = get_transient( 'coll_books_' . md5( 'isbn/' . $isbn . '.json' ) );
		if ( is_array( $edition ) && is_array( $edition['works'] ?? null ) && 1 === count( $edition['works'] ) ) {
			$ref = reset( $edition['works'] );
			$key = is_array( $ref ) ? ( $ref['key'] ?? '' ) : '';
			if ( is_string( $key ) && preg_match( '~^/works/OL\d+W$~', $key ) ) {
				return $key;
			}
		}
		$identity = get_post_meta( $item_id, '_coll_book_identity', true );
		$resolved = get_transient( 'coll_book_work_' . $isbn );
		if ( is_string( $resolved ) && preg_match( '~^/works/OL\d+W$~', $resolved ) ) {
			return $resolved;
		}
		return is_array( $identity ) && ( $identity['isbn'] ?? '' ) === $isbn && is_string( $identity['work'] ?? null ) && preg_match( '~^/works/OL\d+W$~', $identity['work'] ) ? $identity['work'] : '';
	}

	/**
	 * Resolve older, unlinked ISBNs in batches, accepting only unambiguous works.
	 *
	 * @param string[] $isbns ISBNs from the authorized collection.
	 * @return true|\WP_Error
	 */
	public static function resolve_work_keys( array $isbns ) {
		$isbns = array_values( array_unique( array_filter( array_map( array( __CLASS__, 'normalize_isbn' ), $isbns ) ) ) );
		sort( $isbns, SORT_STRING );
		foreach ( array_chunk( $isbns, 50 ) as $batch ) {
			$path = 'search.json?' . http_build_query(
				array(
					'q'      => 'isbn:(' . implode( ' OR ', $batch ) . ')',
					'fields' => 'key,isbn',
					'limit'  => 100,
				),
				'',
				'&',
				PHP_QUERY_RFC3986
			);
			$data = self::request( $path );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			$matches = array();
			foreach ( (array) ( $data['docs'] ?? array() ) as $doc ) {
				$key = is_array( $doc ) ? ( $doc['key'] ?? '' ) : '';
				if ( ! is_string( $key ) || ! preg_match( '~^/works/OL\d+W$~', $key ) ) {
					continue;
				}
				foreach ( (array) ( $doc['isbn'] ?? array() ) as $ref ) {
					$isbn = is_string( $ref ) ? self::normalize_isbn( $ref ) : '';
					if ( in_array( $isbn, $batch, true ) ) {
						$matches[ $isbn ][ $key ] = true;
					}
				}
			}
			foreach ( $matches as $isbn => $works ) {
				if ( 1 === count( $works ) ) {
					set_transient( 'coll_book_work_' . $isbn, (string) array_key_first( $works ), YEAR_IN_SECONDS );
				}
			}
		}
		return true;
	}

	/**
	 * Retain a verified work identity across metadata cache expiry and ISBN edits.
	 *
	 * @param int $item_id Book item ID; the save caller has authorized the edit.
	 */
	public static function remember_work( int $item_id ): void {
		$key = self::get_cached_work_key( $item_id );
		if ( '' === $key ) {
			delete_post_meta( $item_id, '_coll_book_identity' );
			return;
		}
		update_post_meta(
			$item_id,
			'_coll_book_identity',
			array(
				'isbn' => self::normalize_isbn( (string) get_post_meta( $item_id, 'isbn', true ) ),
				'work' => $key,
			)
		);
	}

	/**
	 * Read ordered series members and suggested editions in the book's language.
	 *
	 * @param string $reference ISBN of the current book.
	 * @param string $language  Three-letter MARC code, "all", or empty to follow the book.
	 * @return array|\WP_Error
	 */
	public static function get_series_catalog( string $reference, string $language = '' ) {
		$isbn = self::normalize_isbn( $reference );
		if ( '' === $isbn || ( '' !== $language && 'all' !== $language && ! preg_match( '/^[a-z]{3}$/', $language ) ) ) {
			return new \WP_Error( 'coll_series_input', __( 'A valid book ISBN and language are required.', 'collectibles' ) );
		}
		$edition = self::request( 'isbn/' . $isbn . '.json' );
		if ( is_wp_error( $edition ) ) {
			return $edition;
		}
		if ( '' === $language ) {
			$language = 'all';
			foreach ( (array) ( $edition['languages'] ?? array() ) as $ref ) {
				if ( is_array( $ref ) && is_string( $ref['key'] ?? null ) && preg_match( '~^/languages/([a-z]{3})$~', $ref['key'], $matches ) ) {
					$language = $matches[1];
					break;
				}
			}
		}
		$work     = self::get_work( $edition );
		$sections = array();
		$keys     = array();
		foreach ( array_slice( (array) ( $work['series'] ?? array() ), 0, 3 ) as $edge ) {
			$key = is_array( $edge ) && is_array( $edge['series'] ?? null ) ? ( $edge['series']['key'] ?? '' ) : '';
			if ( ! is_string( $key ) || ! preg_match( '~^/series/OL\d+L$~', $key ) || isset( $sections[ $key ] ) ) {
				continue;
			}
			$series = self::request( ltrim( $key, '/' ) . '.json' );
			$seeds  = self::request( ltrim( $key, '/' ) . '/seeds.json?limit=100' );
			if ( is_wp_error( $series ) || is_wp_error( $seeds ) ) {
				return is_wp_error( $series ) ? $series : $seeds;
			}
			$entries = array();
			foreach ( array_slice( (array) ( $seeds['entries'] ?? array() ), 0, 100 ) as $seed ) {
				$work_key = is_array( $seed ) ? ( $seed['url'] ?? '' ) : '';
				if ( ! is_string( $work_key ) || ! preg_match( '~^/works/OL\d+W$~', $work_key ) || isset( $entries[ $work_key ] ) ) {
					continue;
				}
				$cover = '';
				$image = is_array( $seed['picture'] ?? null ) ? ( $seed['picture']['url'] ?? '' ) : '';
				if ( is_string( $image ) && preg_match( '~^(?:https?:)?//covers\.openlibrary\.org/[bw]/id/([1-9]\d*)-[SML]\.jpg$~', $image, $matches ) ) {
					$cover = 'https://covers.openlibrary.org/b/id/' . $matches[1] . '-M.jpg?default=false';
				}
				$entries[ $work_key ] = array(
					'work'       => $work_key,
					'title'      => self::text( $seed['title'] ?? '' ),
					'work_title' => self::text( $seed['title'] ?? '' ),
					'cover'      => $cover,
					'isbn'       => '',
				);
				$keys[ $work_key ]    = $work_key;
			}
			$sections[ $key ] = array(
				'key'     => $key,
				'name'    => self::text( $series['name'] ?? '' ),
				'entries' => $entries,
				'total'   => max( count( $entries ), (int) ( $seeds['size'] ?? 0 ) ),
			);
		}
		if ( $keys ) {
			// One search for all displayed works, never one search per card.
			$search = self::request( self::get_series_search_path( array_values( $keys ), $language ) );
			if ( is_wp_error( $search ) ) {
				return $search;
			}
			foreach ( (array) ( $search['docs'] ?? array() ) as $doc ) {
				$key       = is_array( $doc ) ? ( $doc['key'] ?? '' ) : '';
				$candidate = is_array( $doc['editions']['docs'][0] ?? null ) ? $doc['editions']['docs'][0] : array();
				if ( ! is_string( $key ) || ! isset( $keys[ $key ] ) || ( 'all' !== $language && ! in_array( $language, (array) ( $candidate['language'] ?? array() ), true ) ) ) {
					continue;
				}
				$isbn = '';
				foreach ( (array) ( $candidate['isbn'] ?? array() ) as $identifier ) {
					$valid = is_string( $identifier ) ? self::normalize_isbn( $identifier ) : '';
					if ( strlen( $valid ) > strlen( $isbn ) ) {
						$isbn = $valid;
					}
				}
				foreach ( $sections as &$section ) {
					if ( isset( $section['entries'][ $key ] ) && '' !== $isbn ) {
						$section['entries'][ $key ]['isbn']  = $isbn;
						$section['entries'][ $key ]['title'] = '' !== self::get_edition_title( $candidate ) ? self::get_edition_title( $candidate ) : $section['entries'][ $key ]['title'];
						if ( is_int( $candidate['cover_i'] ?? null ) && $candidate['cover_i'] > 0 ) {
							$section['entries'][ $key ]['cover'] = 'https://covers.openlibrary.org/b/id/' . $candidate['cover_i'] . '-M.jpg?default=false';
						}
					}
				}
				unset( $section );
			}
		}
		return array(
			'language' => $language,
			'sections' => array_values( $sections ),
		);
	}

	/**
	 * Build a stable, cacheable batch search for series works and their editions.
	 *
	 * @param string[] $keys     Validated Open Library work keys.
	 * @param string   $language MARC code or "all".
	 */
	private static function get_series_search_path( array $keys, string $language ): string {
		sort( $keys, SORT_STRING );
		return 'search.json?' . http_build_query(
			array(
				'q'      => 'key:(' . implode( ' OR ', $keys ) . ')' . ( 'all' === $language ? '' : ' language:' . $language ),
				'fields' => 'key,title,editions,editions.key,editions.title,editions.subtitle,editions.language,editions.isbn,editions.cover_i',
				'limit'  => 300,
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	/**
	 * Display a provider language code consistently with imported book metadata.
	 *
	 * @param string $code Three-letter MARC code.
	 */
	public static function get_language_name( string $code ): string {
		return self::map_languages( array( array( 'key' => '/languages/' . $code ) ) );
	}

	/**
	 * Find an edition's cover using a provider-issued cover ID, never a remote URL.
	 *
	 * @param string $reference ISBN.
	 * @return string|\WP_Error Cover URL, empty when unavailable, or lookup error.
	 */
	public static function get_cover_url( string $reference ) {
		$isbn = self::normalize_isbn( $reference );
		if ( '' === $isbn ) {
			return '';
		}
		$edition = self::request( 'isbn/' . $isbn . '.json' );
		if ( is_wp_error( $edition ) ) {
			return 'collectibles_book_not_found' === $edition->get_error_code() ? '' : $edition;
		}
		foreach ( (array) ( $edition['covers'] ?? array() ) as $cover ) {
			if ( ( is_int( $cover ) || is_string( $cover ) ) && preg_match( '/^[1-9]\d*$/', (string) $cover ) ) {
				return 'https://covers.openlibrary.org/b/id/' . $cover . '-L.jpg?default=false';
			}
		}
		return '';
	}

	/**
	 * Import an available cover as the front and featured photo of a bare book.
	 *
	 * @param int $item_id Item ID.
	 * @return int|\WP_Error Attachment ID, zero when unnecessary/unavailable, or error.
	 */
	public static function import_photo( int $item_id ) {
		$item = Item::get( $item_id );
		if ( ! $item || ! current_user_can( 'edit_post', $item_id ) || ! current_user_can( 'upload_files' ) || ! self::supports_kind( Collection::get_kind( (int) $item->post_parent ) ) ) {
			return new \WP_Error( 'coll_photo_forbidden', __( 'You cannot import a cover for this book.', 'collectibles' ) );
		}
		if ( Item::get_photo_ids( $item_id ) ) {
			delete_post_meta( $item_id, '_coll_photo_warning' );
			return 0;
		}
		$isbn = self::normalize_isbn( (string) get_post_meta( $item_id, 'isbn', true ) );
		if ( '' === $isbn ) {
			return 0;
		}
		$lock   = 'coll_photo_import_' . $item_id;
		$locked = get_option( $lock );
		if ( $locked && (int) $locked < time() - 300 ) {
			delete_option( $lock );
		}
		if ( ! add_option( $lock, time(), '', false ) ) {
			return new \WP_Error( 'coll_photo_busy', __( 'A cover import is already running for this book.', 'collectibles' ) );
		}
		try {
			$url = self::get_cover_url( $isbn );
			self::remember_work( $item_id );
			if ( is_wp_error( $url ) || '' === $url ) {
				return is_wp_error( $url ) ? $url : 0;
			}
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$attachment = media_sideload_image( $url, $item_id, $item->post_title . ' — Open Library cover', 'id' );
			if ( is_wp_error( $attachment ) ) {
				$data = $attachment->get_error_data();
				// An edition can reference a cover that has since been removed.
				if ( is_array( $data ) && ( $data['code'] ?? null ) === 404 ) {
					return 0;
				}
				return new \WP_Error( 'coll_book_cover_failed', __( 'The book was saved, but its Open Library cover could not be imported. You can try saving again or upload your own photo.', 'collectibles' ) );
			}
			// Own uploads and a changed ISBN win if they arrived during the download.
			if ( get_post_thumbnail_id( $item_id ) || count( Item::get_photo_ids( $item_id ) ) > 1 || self::normalize_isbn( (string) get_post_meta( $item_id, 'isbn', true ) ) !== $isbn ) {
				wp_delete_attachment( $attachment, true );
				return 0;
			}
			$source = 'https://openlibrary.org/isbn/' . $isbn;
			wp_update_post(
				array(
					'ID'           => $attachment,
					'post_excerpt' => 'Open Library cover: ' . $source,
				)
			);
			update_post_meta( $attachment, '_coll_catalog_source', $source );
			update_post_meta( $item_id, Item::FRONT_META_KEY, $attachment );
			set_post_thumbnail( $item_id, $attachment );
			delete_post_meta( $item_id, '_coll_photo_warning' );
			return $attachment;
		} finally {
			delete_option( $lock );
		}
	}

	/**
	 * Whether this kind declares the book lookup provider.
	 *
	 * @param string $kind Collection kind.
	 */
	public static function supports_kind( string $kind ): bool {
		return 'books' === ( Schema::get_kind( $kind )['catalog']['provider'] ?? '' );
	}

	/**
	 * Remove formatting and validate an ISBN-10 or ISBN-13 checksum.
	 *
	 * @param string $reference ISBN, optionally prefixed with ISBN, ISBN-10 or ISBN-13.
	 * @return string Normalized ISBN, or empty for invalid input.
	 */
	public static function normalize_isbn( string $reference ): string {
		$isbn = preg_replace( '/^ISBN(?:-1[03])?\s*:?\s*/i', '', trim( $reference ) );
		$isbn = strtoupper( preg_replace( '/[\s-]+/', '', $isbn ) );
		$sum  = 0;
		if ( preg_match( '/^\d{9}[\dX]$/', $isbn ) ) {
			for ( $i = 0; $i < 10; ++$i ) {
				$sum += ( 10 - $i ) * ( 'X' === $isbn[ $i ] ? 10 : (int) $isbn[ $i ] );
			}
			return 0 === $sum % 11 ? $isbn : '';
		}
		if ( preg_match( '/^97[89]\d{10}$/', $isbn ) ) {
			for ( $i = 0; $i < 13; ++$i ) {
				$sum += (int) $isbn[ $i ] * ( 0 === $i % 2 ? 1 : 3 );
			}
			return 0 === $sum % 10 ? $isbn : '';
		}
		return '';
	}

	/**
	 * Look up the edition identified by an ISBN and resolve its authors.
	 *
	 * @param string $reference ISBN.
	 * @param string $language Optional MARC language required for series suggestions.
	 * @return array|\WP_Error Editable draft or lookup error.
	 */
	public static function lookup( string $reference, string $language = '' ) {
		$isbn = self::normalize_isbn( $reference );
		if ( '' === $isbn ) {
			return new \WP_Error( 'collectibles_isbn_invalid', __( 'Enter a valid ISBN-10 or ISBN-13. Spaces and hyphens are welcome.', 'collectibles' ) );
		}
		$edition = self::request( 'isbn/' . $isbn . '.json' );
		if ( is_wp_error( $edition ) ) {
			return $edition;
		}
		if ( '' !== $language ) {
			$verified = false;
			foreach ( (array) ( $edition['languages'] ?? array() ) as $ref ) {
				if ( is_array( $ref ) && is_string( $ref['key'] ?? null ) && preg_match( '~^/languages/([a-z]{3})$~', $ref['key'], $matches ) && self::get_language_name( $matches[1] ) === self::get_language_name( $language ) ) {
					$verified = true;
				}
			}
			if ( ! preg_match( '/^[a-z]{3}$/', $language ) || ! $verified ) {
				return new \WP_Error( 'coll_book_language', __( 'Open Library could not verify this edition in the selected language. Please choose another edition or enter its ISBN.', 'collectibles' ) );
			}
		}
		if ( '' === self::text( $edition['title'] ?? '' ) ) {
			return new \WP_Error( 'collectibles_book_invalid', __( 'Open Library returned an incomplete book record. You can enter the book manually.', 'collectibles' ) );
		}
		$work        = self::get_work( $edition );
		$authors     = array();
		$author_refs = is_array( $edition['authors'] ?? null ) ? $edition['authors'] : array();
		if ( ! $author_refs && is_array( $work['authors'] ?? null ) ) {
			// Editions often omit authors; work records nest them in author roles.
			foreach ( $work['authors'] as $role ) {
				if ( is_array( $role ) && is_array( $role['author'] ?? null ) ) {
					$author_refs[] = $role['author'];
				}
			}
		}

		// Bound the number of requests; large contributor lists can be entered manually.
		foreach ( count( $author_refs ) <= 10 ? $author_refs : array() as $author ) {
			if ( ! is_array( $author ) || ! is_string( $author['key'] ?? null ) || ! preg_match( '~^/authors/OL\d+A$~', $author['key'] ) ) {
				$authors = array();
				break;
			}
			$record = self::request( ltrim( $author['key'], '/' ) . '.json' );
			if ( is_wp_error( $record ) ) {
				// Keep the edition usable, but never silently import a partial author list.
				$authors = array();
				break;
			}
			$name = self::text( $record['name'] ?? '' );
			if ( '' === $name ) {
				$authors = array();
				break;
			}
			$authors[] = $name;
		}
		$draft           = self::map_edition( $edition, $isbn, $authors );
		$draft['values'] = array_merge( $draft['values'], self::get_work_series( $work ) );
		return $draft;
	}

	/**
	 * Translate edition metadata into the shared catalogue draft shape.
	 *
	 * Edition series text is preserved; structured work series are resolved separately.
	 *
	 * @param array  $edition Open Library edition.
	 * @param string $isbn    Queried ISBN.
	 * @param array  $authors Resolved author names.
	 */
	public static function map_edition( array $edition, string $isbn, array $authors = array() ): array {
		$values = array(
			'isbn'      => self::normalize_isbn( $isbn ),
			'author'    => self::join_text( $authors ),
			'publisher' => self::join_text( $edition['publishers'] ?? array() ),
			'edition'   => self::text( $edition['edition_name'] ?? '' ),
			'series'    => self::join_text( $edition['series'] ?? array() ),
			'language'  => self::map_languages( $edition['languages'] ?? array() ),
		);
		if ( preg_match( '/\b(\d{4})\b/', self::text( $edition['publish_date'] ?? '' ), $matches ) ) {
			$values['year'] = $matches[1];
		}
		$binding = strtolower( self::text( $edition['physical_format'] ?? '' ) );
		if ( in_array( $binding, array( 'hardcover', 'paperback', 'leather', 'spiral' ), true ) ) {
			$values['binding'] = $binding;
		}
		return array(
			'title'  => self::get_edition_title( $edition ),
			'values' => array_filter( $values, 'strlen' ),
			'tags'   => '',
			'notes'  => '',
		);
	}

	/**
	 * Read an edition's single work without guessing for multi-work anthologies.
	 *
	 * @param array $edition Edition record.
	 */
	private static function get_work( array $edition ): array {
		$works = $edition['works'] ?? array();
		if ( ! is_array( $works ) || 1 !== count( $works ) ) {
			return array();
		}
		$ref = reset( $works );
		if ( ! is_array( $ref ) || ! is_string( $ref['key'] ?? null ) || ! preg_match( '~^/works/OL\d+W$~', $ref['key'] ) ) {
			return array();
		}
		$work = self::request( ltrim( $ref['key'], '/' ) . '.json' );
		return is_wp_error( $work ) ? array() : $work;
	}

	/**
	 * Resolve a single work's unambiguous series membership and numeric position.
	 *
	 * @param array $work Work record.
	 */
	private static function get_work_series( array $work ): array {
		if ( ! is_array( $work['series'] ?? null ) || 1 !== count( $work['series'] ) ) {
			return array();
		}
		$edge = reset( $work['series'] );
		if ( ! is_array( $edge ) || ! is_array( $edge['series'] ?? null ) || ! is_string( $edge['series']['key'] ?? null ) || ! preg_match( '~^/series/OL\d+L$~', $edge['series']['key'] ) ) {
			return array();
		}
		$series = self::request( ltrim( $edge['series']['key'], '/' ) . '.json' );
		if ( is_wp_error( $series ) || '' === self::text( $series['name'] ?? '' ) ) {
			return array();
		}
		$values   = array( 'series' => self::text( $series['name'] ) );
		$position = self::text( $edge['position'] ?? '' );
		if ( preg_match( '/^\d+(?:\.\d+)?$/', $position ) ) {
			$values['series_index'] = $position;
		}
		return $values;
	}

	/**
	 * Convert MARC language references into readable, stable English names.
	 *
	 * Names are editable metadata. Use codes for less common languages without
	 * intl rather than silently dropping a language or requiring another request.
	 *
	 * @param mixed $languages Edition language references.
	 */
	private static function map_languages( $languages ): string {
		if ( ! is_array( $languages ) ) {
			return '';
		}
		$fallback = array(
			'eng' => 'English',
			'ger' => 'German',
			'deu' => 'German',
			'fre' => 'French',
			'fra' => 'French',
			'spa' => 'Spanish',
			'ita' => 'Italian',
			'por' => 'Portuguese',
			'dut' => 'Dutch',
			'nld' => 'Dutch',
			'rus' => 'Russian',
			'jpn' => 'Japanese',
			'chi' => 'Chinese',
			'zho' => 'Chinese',
			'mul' => 'Multiple languages',
			'und' => 'Unknown language',
		);
		$names    = array();
		foreach ( $languages as $language ) {
			if ( ! is_array( $language ) || ! is_string( $language['key'] ?? null ) || ! preg_match( '~^/languages/([a-z]{3})$~', $language['key'], $matches ) ) {
				continue;
			}
			$code    = $matches[1];
			$names[] = $fallback[ $code ] ?? ( class_exists( '\Locale' ) ? \Locale::getDisplayLanguage( $code, 'en' ) : $code );
		}
		return self::join_text( array_unique( $names ) );
	}

	/**
	 * Keep translated subtitles that identify individual volumes of a series.
	 *
	 * @param array $edition Edition record or edition search result.
	 */
	private static function get_edition_title( array $edition ): string {
		$title    = self::text( $edition['title'] ?? '' );
		$subtitle = self::text( $edition['subtitle'] ?? '' );
		if ( '' !== $subtitle && false === stripos( $title, $subtitle ) ) {
			return '' === $title ? $subtitle : $title . ': ' . $subtitle;
		}
		return $title;
	}

	/**
	 * Treat remote bibliographic text as plain text, never HTML.
	 *
	 * @param mixed $value Remote value.
	 */
	private static function text( $value ): string {
		return is_string( $value ) ? sanitize_text_field( $value ) : '';
	}

	/**
	 * Join a list of remote names without accepting nested data.
	 *
	 * @param mixed $values Remote list.
	 */
	private static function join_text( $values ): string {
		return is_array( $values ) ? implode( '; ', array_filter( array_map( array( __CLASS__, 'text' ), $values ), 'strlen' ) ) : '';
	}

	/**
	 * Read a fixed Open Library endpoint, caching successful records for a year.
	 *
	 * The site-wide lock spaces requests by at least one second, including author
	 * resolutions. Cached reads need neither the lock nor a network request.
	 *
	 * @param string $path Internally constructed edition or author path.
	 * @return array|\WP_Error
	 */
	private static function request( string $path ) {
		$cache  = 'coll_books_' . md5( $path );
		$cached = get_transient( $cache );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$lock   = 'coll_books_request';
		$locked = get_option( $lock );
		if ( $locked && (int) $locked < time() - 60 ) {
			delete_option( $lock );
		}
		if ( get_transient( 'coll_books_cooldown' ) || ! add_option( $lock, time(), '', false ) ) {
			return new \WP_Error( 'collectibles_books_busy', __( 'Open Library lookups are busy. Please try again shortly.', 'collectibles' ) );
		}
		$started = microtime( true );
		try {
			$response = wp_safe_remote_get(
				'https://openlibrary.org/' . $path,
				array(
					'timeout'             => 15,
					'limit_response_size' => 1024 * 1024,
					'user-agent'          => 'Collectibles WordPress plugin (https://github.com/akirk/collectibles)',
					'headers'             => array( 'Accept' => 'application/json' ),
				)
			);
			if ( is_wp_error( $response ) ) {
				return new \WP_Error( 'collectibles_books_network', __( 'Could not reach Open Library. Try again later or enter the book manually.', 'collectibles' ) );
			}
			$status = wp_remote_retrieve_response_code( $response );
			if ( 404 === $status ) {
				return new \WP_Error( 'collectibles_book_not_found', __( 'No Open Library record was found for this ISBN. You can enter the book manually.', 'collectibles' ) );
			}
			if ( 429 === $status ) {
				set_transient( 'coll_books_cooldown', 1, MINUTE_IN_SECONDS );
			}
			$data = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( 200 !== $status || ! is_array( $data ) || empty( $data ) || isset( $data['error'] ) ) {
				return new \WP_Error( 'collectibles_books_response', __( 'Open Library could not complete the lookup. Please try again later.', 'collectibles' ) );
			}
			set_transient( $cache, $data, YEAR_IN_SECONDS );
			return $data;
		} finally {
			$remaining = 1.1 - ( microtime( true ) - $started );
			if ( $remaining > 0 ) {
				usleep( (int) ( $remaining * 1000000 ) );
			}
			delete_option( $lock );
		}
	}
}
