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
	);
	foreach ( array(
		'isbn/9780306406157.json'   => $coll_fixture,
		'authors/OL999999991A.json' => array( 'name' => 'Example Author' ),
	) as $coll_path => $coll_data ) {
		$coll_key     = 'coll_books_' . md5( $coll_path );
		$coll_cache[] = $coll_key;
		set_transient( $coll_key, $coll_data, HOUR_IN_SECONDS );
	}
	$coll_expected = array(
		'title'  => 'Offline book',
		'values' => array(
			'isbn'      => '9780306406157',
			'author'    => 'Example Author',
			'publisher' => 'Example Press',
			'edition'   => 'Second edition',
			'series'    => 'Example series',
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
	foreach ( array( 'value="My title"', 'My private notes', 'value="0.5"', 'value="Example Author"', 'value="Example series"', 'value="9780306406157"', 'value="wanted" selected', 'value="2"', 'value="12.5"' ) as $coll_fragment ) {
		$coll_assert( false !== strpos( $coll_html, $coll_fragment ), 'Lookup must preserve typed details and lots while filling known metadata: ' . $coll_fragment );
	}
	$coll_assert(
		array() === get_posts(
			array(
				'post_type'   => Item::POST_TYPE,
				'post_parent' => $coll_collection,
			)
		),
		'A lookup must not create a book.'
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
			),
		)
	);
	$coll_assert( ! is_wp_error( $coll_book ), 'A valid book must save through the normal ability.' );
	$coll_posts[] = $coll_book['id'];
	$coll_values  = Item::get_values( $coll_book['id'], Schema::KIND_BOOKS );
	$coll_assert( '9780306406157' === $coll_values['isbn'] && '0.5' === $coll_values['series_index'] && 'Example series' === $coll_values['series'], 'Saving must normalize ISBNs and retain fractional series numbers.' );
	WP_CLI::success( $coll_checks . ' book checks passed.' );
} finally {
	foreach ( array_reverse( $coll_posts ) as $coll_id ) {
		wp_delete_post( $coll_id, true );
	}
	foreach ( $coll_cache as $coll_key ) {
		delete_transient( $coll_key );
	}
}
