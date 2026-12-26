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
	 * @return array|\WP_Error Editable draft or lookup error.
	 */
	public static function lookup( string $reference ) {
		$isbn = self::normalize_isbn( $reference );
		if ( '' === $isbn ) {
			return new \WP_Error( 'collectibles_isbn_invalid', __( 'Enter a valid ISBN-10 or ISBN-13. Spaces and hyphens are welcome.', 'collectibles' ) );
		}
		$edition = self::request( 'isbn/' . $isbn . '.json' );
		if ( is_wp_error( $edition ) ) {
			return $edition;
		}
		if ( '' === self::text( $edition['title'] ?? '' ) ) {
			return new \WP_Error( 'collectibles_book_invalid', __( 'Open Library returned an incomplete book record. You can enter the book manually.', 'collectibles' ) );
		}
		$authors     = array();
		$author_refs = is_array( $edition['authors'] ?? null ) ? $edition['authors'] : array();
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
		$draft['values'] = array_merge( $draft['values'], self::get_work_series( $edition ) );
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
			'title'  => self::text( $edition['title'] ?? '' ),
			'values' => array_filter( $values, 'strlen' ),
			'tags'   => '',
			'notes'  => '',
		);
	}

	/**
	 * Read a single work's unambiguous series membership, including its position.
	 *
	 * @param array $edition Edition record; anthologies with several works stay manual.
	 */
	private static function get_work_series( array $edition ): array {
		$works = $edition['works'] ?? array();
		if ( ! is_array( $works ) || 1 !== count( $works ) ) {
			return array();
		}
		$ref = reset( $works );
		if ( ! is_array( $ref ) || ! is_string( $ref['key'] ?? null ) || ! preg_match( '~^/works/OL\d+W$~', $ref['key'] ) ) {
			return array();
		}
		$work = self::request( ltrim( $ref['key'], '/' ) . '.json' );
		if ( is_wp_error( $work ) || ! is_array( $work['series'] ?? null ) || 1 !== count( $work['series'] ) ) {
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
