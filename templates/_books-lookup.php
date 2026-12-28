<?php
/**
 * Open Library lookup panel for a new book.
 *
 * @package Collectibles
 */

namespace Collectibles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<form class="panel panel-lookup" data-coll-books-lookup method="post" action="<?php echo esc_url( $coll_form_url ); ?>">
	<input type="hidden" name="coll_action" value="books_lookup">
	<?php
	if ( ! empty( $coll_lookup_language ) ) :
		?>
		<input type="hidden" name="coll_books_language" value="<?php echo esc_attr( $coll_lookup_language ); ?>"><?php endif; ?>
	<?php wp_nonce_field( 'coll_books_lookup_' . $coll_collection_id, 'coll_nonce' ); ?>
	<div class="field">
		<label for="coll_books_ref"><?php echo esc_html__( 'Fill in from Open Library', 'collectibles' ); ?></label>
		<div class="lookup-row">
			<input id="coll_books_ref" name="coll_books_ref" type="text" value="<?php echo esc_attr( $coll_lookup_ref ); ?>" placeholder="<?php echo esc_attr__( 'ISBN-10 or ISBN-13', 'collectibles' ); ?>" required>
			<button class="button" type="submit"><?php echo esc_html__( 'Fetch', 'collectibles' ); ?></button>
		</div>
		<p class="field-hint"><?php echo esc_html__( 'No account or API key needed. Spaces and hyphens are welcome. Check the edition against your copy before saving; series details may be incomplete. An available cover is previewed below and imported when you save unless you upload your own photo.', 'collectibles' ); ?> <a href="https://openlibrary.org" target="_blank" rel="noreferrer noopener">Open Library</a></p>
		<?php if ( ! empty( $coll_prefill['values']['isbn'] ) ) : ?>
			<p class="field-hint"><a href="<?php echo esc_url( 'https://openlibrary.org/isbn/' . rawurlencode( $coll_prefill['values']['isbn'] ) ); ?>" target="_blank" rel="noreferrer noopener"><?php echo esc_html__( 'View this edition on Open Library', 'collectibles' ); ?></a></p>
		<?php endif; ?>
	</div>
</form>
