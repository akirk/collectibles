<?php
/**
 * Public browser-only comparison controls. Expects $coll_local public data.
 *
 * @package Collectibles
 */

namespace Collectibles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<section class="coll-public-comparison">
<?php if ( empty( $coll_private_compare ) ) : ?>
	<h2 class="coll-comparison-title">
		<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="4" width="12" height="15" rx="2"/><path d="M18 7h1a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2h-9M7 9h4M7 13h4"/></svg>
		<?php echo esc_html__( 'Compare collections', 'collectibles' ); ?>
	</h2>
<?php endif; ?>
<form id="coll-compare-form"<?php echo ! empty( $coll_private_compare ) ? ' data-private="1" hidden novalidate' : ''; ?>>
	<label class="screen-reader-text" for="coll-compare-url"><?php echo esc_html__( 'Shared collection URL', 'collectibles' ); ?></label>
	<input id="coll-compare-url" type="url" required<?php echo empty( $coll_private_compare ) ? ' aria-describedby="coll-compare-privacy"' : ''; ?> placeholder="<?php echo esc_attr__( 'Paste your shared collection URL', 'collectibles' ); ?>">
	<button class="button button-primary" type="submit"><?php echo esc_html__( 'Compare', 'collectibles' ); ?></button>
</form>
<?php if ( empty( $coll_private_compare ) ) : ?>
	<p id="coll-compare-privacy" class="field-hint coll-comparison-privacy"><?php echo esc_html__( 'Comparison runs in your browser. The URL you enter is not sent to this collection’s owner.', 'collectibles' ); ?></p>
	<div id="coll-comparison-legend" hidden></div>
<?php endif; ?>
<p id="coll-compare-message" role="status" aria-live="polite"></p>
<script type="application/json" id="coll-compare-data"><?php echo wp_json_encode( $coll_local, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script>
<script type="application/json" id="coll-compare-labels">
<?php
echo wp_json_encode(
	array(
		'addUrl'       => ! empty( $coll_private_compare ) ? App::get_url( $coll_collection_id . '/item/new' ) : '',
		'addNonce'     => ! empty( $coll_private_compare ) ? wp_create_nonce( 'coll_shared_prefill_' . $coll_collection_id ) : '',
		'wishlist'     => __( 'Add to wishlist', 'collectibles' ),
		'owned'        => __( 'I own this, too', 'collectibles' ),
		'legend'       => ! empty( $coll_private_compare ) ? __( 'Use these buttons below to review and save an item in your collection.', 'collectibles' ) : __( 'Use these buttons below to return to your collection to review and save the item.', 'collectibles' ),
		'contents'     => __( 'Comparison sections', 'collectibles' ),
		'both'         => __( 'In both collections', 'collectibles' ),
		/* translators: 1: collection title, 2: collection owner name. */
		'collectionOn' => __( '%1$s by %2$s', 'collectibles' ),
		/* translators: %s: collection title and owner name. */
		'onlyIn'       => __( 'Only in %s', 'collectibles' ),
		'local'        => ! empty( $coll_private_compare ) ? __( 'Only in your collection', 'collectibles' ) : __( 'Only in this collection', 'collectibles' ),
		'remote'       => ! empty( $coll_private_compare ) ? __( 'Only in the shared collection', 'collectibles' ) : __( 'Only in your collection', 'collectibles' ),
		'loading'      => __( 'Loading shared collection…', 'collectibles' ),
		'error'        => __( 'Could not load this collection. Check the URL and that the site supports public JSON sharing.', 'collectibles' ),
		'kind'         => __( 'Choose a collection of the same kind.', 'collectibles' ),
	),
	JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
?>
</script>
</section>
