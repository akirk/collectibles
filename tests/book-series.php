<?php
/**
 * Offline series checks, run by WP-CLI in the CI WordPress instance.
 *
 * Catalogue responses are seeded in expiring caches; no external HTTP is needed.
 *
 * @package Collectibles
 */

use Collectibles\Books;
use Collectibles\Collection;
use Collectibles\Item;
use Collectibles\Schema;
use Collectibles\Series;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! current_user_can( 'edit_posts' ) ) {
	throw new RuntimeException( 'Run as an editor in the CI WordPress instance.' );
}
$coll_posts  = array();
$coll_caches = array();
$coll_user   = get_current_user_id();
$coll_checks = 0;
$coll_assert = static function ( $condition, $message ) use ( &$coll_checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( $message ) );
	}
	++$coll_checks;
};
$coll_seed   = static function ( $path, $value ) use ( &$coll_caches ) {
	$key           = 'coll_books_' . md5( $path );
	$coll_caches[] = $key;
	set_transient( $key, $value, HOUR_IN_SECONDS );
};
$coll_make   = static function ( $type, $parent_id, $title ) use ( &$coll_posts, $coll_user ) {
	$id           = wp_insert_post(
		array(
			'post_type'   => $type,
			'post_status' => 'publish',
			'post_author' => $coll_user,
			'post_parent' => $parent_id,
			'post_title'  => $title,
		)
	);
	$coll_posts[] = $id;
	return $id;
};
// Keep the API envelope in one fixture builder; individual cases stay readable.
$coll_search_doc = static function ( $work, $title, $isbn, $language = 'ger', $extra = array() ) {
	$edition = $extra + array(
		'title'    => $title,
		'language' => array( $language ),
		'isbn'     => array( $isbn ),
	);
	return array(
		'key'      => '/works/' . $work,
		'editions' => array( 'docs' => array( $edition ) ),
	);
};

try {
	$coll_collection = $coll_make( Collection::POST_TYPE, 0, 'Temporary series checks' );
	$coll_foreign    = $coll_make( Collection::POST_TYPE, 0, 'Another collection' );
	update_post_meta( $coll_collection, 'kind', Schema::KIND_BOOKS );
	update_post_meta( $coll_foreign, 'kind', Schema::KIND_BOOKS );
	$coll_source        = $coll_make( Item::POST_TYPE, $coll_collection, 'My first German book' );
	$coll_other_edition = $coll_make( Item::POST_TYPE, $coll_collection, 'Another edition of the first title' );
	$coll_wishlist      = $coll_make( Item::POST_TYPE, $coll_collection, 'My wishlist book' );
	$coll_elsewhere     = $coll_make( Item::POST_TYPE, $coll_foreign, 'Owned elsewhere' );
	foreach ( array(
		$coll_source        => '9783551554376',
		$coll_other_edition => '9780306406157',
		$coll_wishlist      => '9783551311139',
		$coll_elsewhere     => '9780140328721',
	) as $coll_id => $coll_isbn ) {
		update_post_meta( $coll_id, 'isbn', $coll_isbn );
		update_post_meta( $coll_id, 'status', $coll_id === $coll_wishlist ? 'wanted' : 'owned' );
		update_post_meta( $coll_id, 'language', 'German' );
	}
	$coll_seed(
		'isbn/9783551554376.json',
		array(
			'title' => 'Start',
			'works' => array( array( 'key' => '/works/OL111W' ) ),
		)
	);
	$coll_seed(
		'works/OL111W.json',
		array(
			'series' => array(
				array(
					'series'   => array( 'key' => '/series/OL123L' ),
					'position' => '1',
				),
			),
		)
	);
	$coll_seed( 'series/OL123L.json', array( 'name' => 'Example series' ) );
	$coll_seed(
		'series/OL123L/seeds.json?limit=100',
		array(
			'size'    => 4,
			'entries' => array(
				array(
					'url'   => '/works/OL111W',
					'title' => 'First work',
				),
				array(
					'url'   => '/works/OL222W',
					'title' => 'Second work',
				),
				array(
					'url'   => '/works/OL333W',
					'title' => 'English original title',
				),
				array(
					'url'   => '/works/OL444W',
					'title' => 'No German edition',
				),
				array(
					'url'   => 'https://evil.invalid/works/OL555W',
					'title' => 'Invalid reference',
				),
			),
		)
	);
	$coll_search = 'search.json?' . http_build_query(
		array(
			'q'      => 'key:(/works/OL111W OR /works/OL222W OR /works/OL333W OR /works/OL444W) language:ger',
			'fields' => 'key,title,editions,editions.key,editions.title,editions.subtitle,editions.language,editions.isbn,editions.cover_i',
			'limit'  => 300,
		),
		'',
		'&',
		PHP_QUERY_RFC3986
	);
	$coll_seed(
		$coll_search,
		array(
			'docs' => array(
				$coll_search_doc( 'OL111W', 'Erstes Buch', '9783551554376' ),
				$coll_search_doc( 'OL222W', 'Zweites Buch', '9783551311139' ),
				$coll_search_doc(
					'OL333W',
					'Reihe',
					'9780140328721',
					'ger',
					array(
						'subtitle' => 'Das dritte Buch',
						'cover_i'  => 12345,
					)
				),
				$coll_search_doc( 'OL444W', 'Wrong English edition', '080442957X', 'eng' ),
			),
		)
	);

	$coll_seed(
		'search.json?' . http_build_query(
			array(
				'q'      => 'isbn:(9780306406157)',
				'fields' => 'key,isbn',
				'limit'  => 100,
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		),
		array(
			'docs' => array(
				array(
					'key'  => '/works/OL111W',
					'isbn' => array( '9780306406157' ),
				),
			),
		)
	);
	$coll_caches[] = 'coll_book_work_9780306406157';

	$coll_data = Series::get_for_item( $coll_source );
	$coll_assert( ! is_wp_error( $coll_data ) && 'ger' === $coll_data['language'], 'Stored German language must guide suggestions even when the source edition omits its language.' );
	$coll_section = $coll_data['sections'][0];
	$coll_card    = $coll_section['entries']['/works/OL111W'];
	$coll_assert( 'My first German book' === $coll_card['title'] && 'coll-series-card is-owned is-current' === $coll_card['class'], 'Prepared cards must prefer the current book over another owned edition.' );
	$coll_assert( 1 === $coll_section['owned'] && 1 === $coll_section['wishlist'], 'Count works once across editions and keep wishlist entries separate from owned books.' );
	$coll_assert( array( '/works/OL111W', '/works/OL222W', '/works/OL333W', '/works/OL444W' ) === array_keys( $coll_section['entries'] ), 'Preserve provider series order and reject external work references.' );
	$coll_assert( 2 === count( $coll_section['entries']['/works/OL111W']['matches'] ) && $coll_section['entries']['/works/OL111W']['current'], 'Resolve older ISBNs without cached edition links and recognize the current book.' );
	$coll_assert( $coll_section['entries']['/works/OL222W']['wishlist'], 'An exact ISBN must match a legacy wishlist book without a work cache.' );
	$coll_missing = $coll_section['entries']['/works/OL333W'];
	$coll_assert( ! $coll_missing['owned'] && ! $coll_missing['matches'], 'A title in a different collection must not be marked owned here.' );
	$coll_assert( 'Reihe: Das dritte Buch' === $coll_missing['title'] && 'https://covers.openlibrary.org/b/id/12345-M.jpg?default=false' === $coll_missing['cover'], 'Use the German edition subtitle and cover, not the English work title or image.' );
	$coll_assert( '' === $coll_section['entries']['/works/OL444W']['isbn'], 'An English-only result must not be offered as a German edition.' );
	$coll_html = ( static function ( $coll_series_data, $coll_collection_id ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Parameters are consumed by the included template.
		ob_start();
		require dirname( __DIR__ ) . '/templates/_book-series-results.php';
		return ob_get_clean();
	} )( $coll_data, $coll_collection );
	$coll_dom  = new DOMDocument();
	@$coll_dom->loadHTML( $coll_html ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- libxml's HTML parser does not understand HTML5 elements.
	$coll_xpath = new DOMXPath( $coll_dom );
	$coll_assert( 1 === (int) $coll_xpath->evaluate( 'count(//input[@name="coll_books_ref" and @value="9780140328721"])' ), 'Offer an add draft only for the missing title with a verified-language edition.' );
	$coll_assert( 'ger' === $coll_xpath->evaluate( 'string(//input[@name="coll_books_language"]/@value)' ), 'Carry the required language to the add-book form.' );
	$coll_assert( 1 === (int) $coll_xpath->evaluate( 'count(//button[@name="coll_field_status" and @value="owned"])' ) && 1 === (int) $coll_xpath->evaluate( 'count(//button[@name="coll_field_status" and @value="wanted"])' ), 'Missing books need owned and wishlist draft actions, without duplicate actions for existing titles.' );
	$coll_assert( false === strpos( $coll_html, 'Wrong English edition' ), 'Never display an English search result as a suggested German edition.' );

	Books::remember_work( $coll_other_edition );
	delete_transient( 'coll_book_work_9780306406157' );
	$coll_assert( '/works/OL111W' === Books::get_cached_work_key( $coll_other_edition ), 'A remembered work must survive catalogue cache expiry.' );
	update_post_meta( $coll_other_edition, 'isbn', '080442957X' );
	Books::remember_work( $coll_other_edition );
	$coll_assert( '' === Books::get_cached_work_key( $coll_other_edition ), 'Changing the ISBN must invalidate the old work identity.' );
	$coll_seed(
		'isbn/9780140328721.json',
		array(
			'title'     => 'Reihe',
			'subtitle'  => 'Das dritte Buch',
			'languages' => array( array( 'key' => '/languages/ger' ) ),
		)
	);
	$coll_draft = Books::lookup( '9780140328721', 'ger' );
	$coll_assert( ! is_wp_error( $coll_draft ) && 'Reihe: Das dritte Buch' === $coll_draft['title'], 'The add draft must retain the translated edition subtitle.' );
	$coll_assert( ! is_wp_error( Books::lookup( '9780140328721', 'deu' ) ), 'Equivalent provider language codes must accept the same verified German edition.' );
	$coll_seed(
		'isbn/9780140328721.json',
		array(
			'title'     => 'Wrong edition',
			'languages' => array( array( 'key' => '/languages/eng' ) ),
		)
	);
	$coll_error = Books::lookup( '9780140328721', 'ger' );
	$coll_assert( is_wp_error( $coll_error ) && 'coll_book_language' === $coll_error->get_error_code(), 'Reject the suggested ISBN if the authoritative edition record cannot verify German.' );
	$coll_assert( 3 === count( Item::query( array( 'collection' => $coll_collection ) ) ), 'Series loading and preparing a draft must not create books.' );
	wp_set_current_user( 0 );
	$coll_error = Series::get_for_item( $coll_source );
	$coll_assert( is_wp_error( $coll_error ) && 'coll_series_forbidden' === $coll_error->get_error_code(), 'Guests must not receive private collection membership.' );
	WP_CLI::success( $coll_checks . ' series checks passed.' );
} finally {
	wp_set_current_user( $coll_user );
	foreach ( array_reverse( $coll_posts ) as $coll_id ) {
		wp_delete_post( $coll_id, true );
	}
	foreach ( $coll_caches as $coll_key ) {
		delete_transient( $coll_key );
	}
}
