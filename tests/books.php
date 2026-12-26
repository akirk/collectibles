<?php
/**
 * Offline book checks: wp --user=<editor> eval-file tests/books.php
 *
 * Run on the CI WordPress instance. Edition and author records are seeded in
 * expiring caches; no external API calls or credentials are needed.
 *
 * @package Collectibles
 */

use Collectibles\Abilities;
use Collectibles\Books;
use Collectibles\Collection;
use Collectibles\Item;
use Collectibles\Schema;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! current_user_can( 'edit_posts' ) ) {
	throw new RuntimeException( 'Run through WP-CLI as an editor in a test WordPress instance.' );
}

$coll_checks = 0;
$coll_posts  = array();
$coll_cache  = array();
$coll_assert = static function ( $condition, $message ) use ( &$coll_checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( $message ) );
	}
	++$coll_checks;
};
$coll_render = static function ( $collection_id, $post ) {
	global $wp_app_route;
	$previous_route = $wp_app_route;
	$previous_post  = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Preserve test request state; the template verifies its nonce.
	$wp_app_route   = array( 'params' => array( 'collection_id' => $collection_id ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WpApp routing global.
	$_POST          = wp_slash( $post );
	ob_start();
	try {
		require dirname( __DIR__ ) . '/templates/item-form.php';
		return ob_get_contents();
	} finally {
		ob_end_clean();
		$wp_app_route = $previous_route; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restore routing global.
		$_POST        = $previous_post;
	}
};

try {
	$coll_error = Books::lookup( '9780306406158' );
	$coll_assert( is_wp_error( $coll_error ) && 'collectibles_isbn_invalid' === $coll_error->get_error_code(), 'Invalid ISBNs must fail before any external request.' );
	$coll_fixture = array(
		'title'           => 'Offline book',
		'publishers'      => array( 'Example Press' ),
		'publish_date'    => 'March 12, 2004',
		'edition_name'    => 'Second edition',
		'physical_format' => 'Hardcover',
		'series'          => array( 'Example series' ),
		'authors'         => array( array( 'key' => '/authors/OL999999991A' ) ),
		'languages'       => array( array( 'key' => '/languages/eng' ), array( 'key' => '/languages/ger' ) ),
	);
	foreach ( array(
		'isbn/9780306406157.json'   => $coll_fixture,
		'authors/OL999999991A.json' => array( 'name' => 'Example Author' ),
	) as $coll_path => $coll_data ) {
		$coll_key     = 'coll_books_' . md5( $coll_path );
		$coll_cache[] = $coll_key;
		set_transient( $coll_key, $coll_data, HOUR_IN_SECONDS );
	}
	// This real edition omits authors; Open Library stores them on its work.
	$coll_reported_edition = array(
		'title'      => 'Der Fluch des Titanen',
		'publishers' => array( 'Carlsen' ),
		'works'      => array( array( 'key' => '/works/OL492647W' ) ),
		'covers'     => array( 14613721 ),
		'languages'  => array( array( 'key' => '/languages/ger' ) ),
	);
	$coll_reported_cache   = 'coll_books_' . md5( 'isbn/9783551311139.json' );
	foreach ( array(
		'isbn/9783551311139.json' => $coll_reported_edition,
		'works/OL492647W.json'    => array(
			'authors' => array(
				array(
					'author' => array( 'key' => '/authors/OL30765A' ),
					'type'   => array( 'key' => '/type/author_role' ),
				),
			),
		),
		'authors/OL30765A.json'   => array( 'name' => 'Rick Riordan' ),
	) as $coll_path => $coll_data ) {
		$coll_key     = 'coll_books_' . md5( $coll_path );
		$coll_cache[] = $coll_key;
		set_transient( $coll_key, $coll_data, HOUR_IN_SECONDS );
	}
	$coll_reported = Books::lookup( '978-3-551-31113-9' );
	$coll_assert( 'Rick Riordan' === ( $coll_reported['values']['author'] ?? '' ), 'An edition without authors must resolve author roles from its work.' );
	$coll_reported_edition['authors'] = array( array( 'key' => '/authors/OL999999991A' ) );
	set_transient( $coll_reported_cache, $coll_reported_edition, HOUR_IN_SECONDS );
	$coll_reported = Books::lookup( '9783551311139' );
	$coll_assert( 'Example Author' === $coll_reported['values']['author'], 'Edition-specific authors must take priority over work authors.' );
	unset( $coll_reported_edition['authors'] );
	set_transient( $coll_reported_cache, $coll_reported_edition, HOUR_IN_SECONDS );

	$coll_expected = array(
		'title'  => 'Offline book',
		'values' => array(
			'isbn'      => '9780306406157',
			'author'    => 'Example Author',
			'publisher' => 'Example Press',
			'edition'   => 'Second edition',
			'series'    => 'Example series',
			'language'  => 'English; German',
			'year'      => '2004',
			'binding'   => 'hardcover',
		),
		'tags'   => '',
		'notes'  => '',
	);
	$coll_assert( Books::lookup( '978-0-306-40615-7' ) === $coll_expected, 'Cached edition and author records must fill the exact edition metadata without guessing a series number.' );
	$coll_sparse = Books::map_edition(
		array(
			'title'  => 'Book 7',
			'series' => array( array( 'unexpected' => 'data' ) ),
		),
		'9780306406157'
	);
	$coll_assert( array( 'isbn' => '9780306406157' ) === $coll_sparse['values'], 'Missing or malformed metadata must leave typed draft fields untouched.' );

	$coll_structured          = $coll_fixture;
	$coll_structured['works'] = array( array( 'key' => '/works/OL999999991W' ) );
	$coll_work_path           = 'coll_books_' . md5( 'works/OL999999991W.json' );
	$coll_series_path         = 'coll_books_' . md5( 'series/OL999999991L.json' );
	$coll_edition_path        = 'coll_books_' . md5( 'isbn/9780306406157.json' );
	$coll_cache[]             = $coll_work_path;
	$coll_cache[]             = $coll_series_path;
	set_transient( $coll_edition_path, $coll_structured, HOUR_IN_SECONDS );
	set_transient( $coll_series_path, array( 'name' => 'Literary series' ), HOUR_IN_SECONDS );
	foreach ( array(
		'0.5' => '0.5',
		'1-7' => null,
	) as $coll_position => $coll_index ) {
		set_transient(
			$coll_work_path,
			array(
				'series' => array(
					array(
						'series'   => array( 'key' => '/series/OL999999991L' ),
						'position' => $coll_position,
					),
				),
			),
			HOUR_IN_SECONDS
		);
		$coll_result = Books::lookup( '9780306406157' );
		$coll_assert( 'Literary series' === $coll_result['values']['series'] && ( $coll_result['values']['series_index'] ?? null ) === $coll_index, 'Structured work series must resolve their name and import only a numeric position, never a range.' );
	}
	set_transient(
		$coll_work_path,
		array(
			'series' => array(
				array(
					'series'   => array( 'key' => '/series/OL999999991L' ),
					'position' => '1',
				),
				array(
					'series'   => array( 'key' => '/series/OL999999992L' ),
					'position' => '7',
				),
			),
		),
		HOUR_IN_SECONDS
	);
	$coll_assert( Books::lookup( '9780306406157' ) === $coll_expected, 'Several work series must not arbitrarily pick a number or overwrite the edition series.' );
	set_transient( $coll_edition_path, $coll_fixture, HOUR_IN_SECONDS );

	$coll_collection = wp_insert_post(
		array(
			'post_type'   => Collection::POST_TYPE,
			'post_status' => 'publish',
			'post_title'  => 'Temporary book checks',
			'post_author' => get_current_user_id(),
		)
	);
	$coll_posts[]    = $coll_collection;
	update_post_meta( $coll_collection, 'kind', Schema::KIND_BOOKS );
	$coll_assert(
		Abilities::lookup_catalog_entry(
			array(
				'collection' => $coll_collection,
				'reference'  => '9780306406157',
			)
		) === $coll_expected,
		'The authorized catalog ability must support ISBNs.'
	);
	$coll_html = $coll_render(
		$coll_collection,
		array(
			'coll_action'             => 'books_lookup',
			'coll_nonce'              => wp_create_nonce( 'coll_books_lookup_' . $coll_collection ),
			'coll_books_ref'          => '9780306406157',
			'coll_name'               => 'My title',
			'coll_notes'              => 'My private notes',
			'coll_field_status'       => 'wanted',
			'coll_field_series_index' => '0.5',
			'coll_lot'                => array(
				array(
					'quantity'       => '2',
					'purchase_price' => '12.5',
				),
			),
		)
	);
	foreach ( array( 'value="My title"', 'My private notes', 'value="0.5"', 'value="Example Author"', 'value="English; German"', 'value="Example series"', 'value="9780306406157"', 'value="2"', 'value="12.5"' ) as $coll_fragment ) {
		$coll_assert( false !== strpos( $coll_html, $coll_fragment ), 'Lookup must preserve typed details and lots while filling known metadata: ' . $coll_fragment );
	}
	$coll_dom = new DOMDocument();
	@$coll_dom->loadHTML( $coll_html ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- HTML5 elements are unsupported by libxml's HTML parser.
	$coll_xpath = new DOMXPath( $coll_dom );
	$coll_assert( 'wanted' === $coll_xpath->evaluate( 'string(//select[@name="coll_field_status"]/option[@selected]/@value)' ), 'Lookup must preserve the wishlist status.' );
	$coll_assert(
		array() === get_posts(
			array(
				'post_type'   => Item::POST_TYPE,
				'post_parent' => $coll_collection,
			)
		),
		'A lookup must not create a book.'
	);
	$coll_reported_html = $coll_render(
		$coll_collection,
		array(
			'coll_action'    => 'books_lookup',
			'coll_nonce'     => wp_create_nonce( 'coll_books_lookup_' . $coll_collection ),
			'coll_books_ref' => '978-3-551-31113-9',
		)
	);
	$coll_preview_dom   = new DOMDocument();
	@$coll_preview_dom->loadHTML( $coll_reported_html ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- libxml's HTML parser does not support HTML5 elements.
	$coll_preview_xpath = new DOMXPath( $coll_preview_dom );
	$coll_assert( 'Rick Riordan' === $coll_preview_xpath->evaluate( 'string(//input[@name="coll_field_author"]/@value)' ), 'Fetch must immediately fill the work author in the editable book draft.' );
	$coll_assert( 'https://covers.openlibrary.org/b/id/14613721-L.jpg?default=false' === $coll_preview_xpath->evaluate( 'string(//img[@alt="Open Library book cover"]/@src)' ), 'Fetch must show the exact edition cover before the book is saved.' );
	$coll_assert(
		array() === get_posts(
			array(
				'post_type'   => Item::POST_TYPE,
				'post_parent' => $coll_collection,
			)
		),
		'Showing an author and cover preview must not save a book or import an attachment.'
	);
	$coll_invalid = Abilities::add_item(
		array(
			'collection' => $coll_collection,
			'title'      => 'Invalid book',
			'request_id' => wp_generate_uuid4(),
			'values'     => array( 'isbn' => '9780306406158' ),
		)
	);
	$coll_assert( is_wp_error( $coll_invalid ) && 'collectibles_field_value' === $coll_invalid->get_error_code(), 'The add ability must reject a bad ISBN rather than silently save an empty field.' );
	$coll_html = $coll_render(
		$coll_collection,
		array(
			'coll_action'     => 'create_item',
			'coll_nonce'      => wp_create_nonce( 'coll_create_item_' . $coll_collection ),
			'coll_field_isbn' => '9780306406158',
		)
	);
	$coll_assert( false !== strpos( $coll_html, 'Enter a valid ISBN-10 or ISBN-13, or leave ISBN empty' ) && false !== strpos( $coll_html, 'value="9780306406158"' ), 'Form validation must explain the bad ISBN and preserve it for correction.' );
	$coll_book = Abilities::add_item(
		array(
			'collection' => $coll_collection,
			'title'      => 'Saved book',
			'request_id' => wp_generate_uuid4(),
			'values'     => array(
				'isbn'         => 'ISBN: 978-0-306-40615-7',
				'series'       => 'Example series',
				'series_index' => '0.5',
				'language'     => 'English; German',
			),
		)
	);
	$coll_assert( ! is_wp_error( $coll_book ), 'A valid book must save through the normal ability.' );
	$coll_posts[] = $coll_book['id'];
	$coll_values  = Item::get_values( $coll_book['id'], Schema::KIND_BOOKS );
	$coll_assert( '9780306406157' === $coll_values['isbn'] && '0.5' === $coll_values['series_index'] && 'Example series' === $coll_values['series'] && 'English; German' === $coll_values['language'], 'Saving must normalize ISBNs and retain fractional series numbers and book languages.' );
	WP_CLI::success( $coll_checks . ' book checks passed.' );
} finally {
	foreach ( array_reverse( $coll_posts ) as $coll_id ) {
		wp_delete_post( $coll_id, true );
	}
	foreach ( $coll_cache as $coll_key ) {
		delete_transient( $coll_key );
	}
}
