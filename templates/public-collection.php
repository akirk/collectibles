<?php
/**
 * Anonymous public collection and item routes. Never use private templates.
 *
 * @package Collectibles
 */

namespace Collectibles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$coll_public_data    = Sharing::get_page( $coll_public_slug, $coll_public_item );
$coll_public_preview = false;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only representation.
$coll_public_json = isset( $_GET['format'] ) && 'json' === $_GET['format'];
Sharing::send_headers( ! $coll_public_json && ! empty( $coll_public_data['indexable'] ) );
if ( $coll_public_json ) {
	header( 'Access-Control-Allow-Origin: *' );
	header( 'X-Content-Type-Options: nosniff' );
	wp_send_json( $coll_public_data ? $coll_public_data : array( 'error' => 'Collection not available' ), $coll_public_data ? 200 : 404 );
}
// The receiving site's owner can review a client-side addition in the private form.
// This is HTML-only UI; private identifiers never enter the public JSON projection.
$coll_add_collection_id = 0;
if ( $coll_public_data && current_user_can( 'edit_posts' ) ) {
	foreach ( Collection::get_for_current_user() as $coll_add_collection ) {
		if ( $coll_add_collection->post_name === $coll_public_slug && current_user_can( 'edit_post', $coll_add_collection->ID ) ) {
			$coll_add_collection_id = $coll_add_collection->ID;
			break;
		}
	}
}
status_header( $coll_public_data ? 200 : 404 );
require __DIR__ . '/_public-page.php';
