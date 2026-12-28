<?php
/**
 * Deferred series panel on a private book detail page.
 *
 * @package Collectibles
 */

namespace Collectibles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$coll_series_url = add_query_arg(
	array(
		'coll_book_series'   => 'json',
		'_coll_series_nonce' => wp_create_nonce( 'coll_book_series_' . $coll_item_id ),
	),
	App::get_url( $coll_collection_id . '/item/' . $coll_item_id )
);
?>
<section class="panel coll-series" data-coll-book-series
	data-url="<?php echo esc_url( $coll_series_url ); ?>"
	data-error="<?php echo esc_attr__( 'The series could not be loaded. Please try again.', 'collectibles' ); ?>"
	data-loaded="<?php echo null === $coll_series_data ? 'false' : 'true'; ?>">
	<h2><?php echo esc_html__( 'More from this series', 'collectibles' ); ?></h2>
	<p data-series-message role="status" <?php echo null === $coll_series_data ? '' : 'hidden'; ?>><?php echo esc_html__( 'Loading series…', 'collectibles' ); ?></p>
	<button class="button" type="button" data-series-retry hidden><?php echo esc_html__( 'Try again', 'collectibles' ); ?></button>
	<div data-series-results>
		<?php if ( null !== $coll_series_data ) : ?>
			<?php require __DIR__ . '/_book-series-results.php'; ?>
		<?php endif; ?>
	</div>
	<noscript><a class="button" href="<?php echo esc_url( add_query_arg( 'coll_book_series', 'show', $coll_series_url ) ); ?>"><?php echo esc_html__( 'Show books in this series', 'collectibles' ); ?></a></noscript>
</section>
