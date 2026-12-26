<?php
/**
 * Public contribution checks on the disposable WordPress CI installation.
 *
 * @package Collectibles
 */

use Collectibles\App;
use Collectibles\Collection;
use Collectibles\Sharing;

if ( '1' !== getenv( 'WPAPPS_ISOLATED_TESTS' ) ) {
	throw new RuntimeException( 'Requires WPAPPS_ISOLATED_TESTS=1 and a disposable WordPress database.' );
}
$coll_posts    = array();
$coll_previous = get_option( 'coll_public_directory', false );
$coll_checks   = 0;
$coll_assert   = static function ( $condition, $message ) use ( &$coll_checks ) {
	++$coll_checks;
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( $message ) );
	}
};
try {
	foreach ( array( 'selected', 'unlisted', 'private' ) as $coll_mode ) {
		$coll_id      = wp_insert_post(
			array(
				'post_type'    => Collection::POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => 'Reporting ' . $coll_mode,
				'post_content' => 'PRIVATE NOTES',
			)
		);
		$coll_posts[] = $coll_id;
		update_post_meta(
			$coll_id,
			Sharing::META_KEY,
			array(
				'mode'     => $coll_mode,
				'item_ids' => array(),
			)
		);
	}
	update_option( 'coll_public_directory', false );
	$coll_expected = array(
		array(
			'title'      => 'Reporting selected',
			'url'        => Sharing::get_url( get_post( $coll_posts[0] ) ),
			'item_count' => 0,
		),
	);
	$coll_assert( Sharing::get_reporting_links() === $coll_expected, 'Public collection links must be offered even with the directory disabled, excluding unlisted links and owner data.' );
	update_option( 'coll_public_directory', true );
	$coll_assert( Sharing::get_reporting_links() === $coll_expected, 'Enabling the directory must not change the offered public links.' );
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Exercise the framework's public extension hook.
	$coll_providers = apply_filters( 'wp_app_reporting_contributions', array() );
	$coll_assert( call_user_func( $coll_providers['collectibles-public-collections']['callback'] ) === $coll_expected, 'The registered provider must use the public-only projection.' );
	update_post_meta(
		$coll_posts[0],
		Sharing::META_KEY,
		array(
			'mode'     => 'private',
			'item_ids' => array(),
		)
	);
	$coll_assert( array() === Sharing::get_reporting_links(), 'Revoking public sharing must remove the link from the next report.' );
	WP_CLI::success( $coll_checks . ' public contribution checks passed.' );
} finally {
	update_option( 'coll_public_directory', $coll_previous );
	foreach ( $coll_posts as $coll_id ) {
		wp_delete_post( $coll_id, true );
	}
}
