<?php
/**
 * Escaped series cards, returned only through the authorized private book page.
 *
 * @package Collectibles
 */

namespace Collectibles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( is_wp_error( $coll_series_data ) ) {
	echo '<p class="notice">' . esc_html( $coll_series_data->get_error_message() ) . '</p>';
	return;
}
if ( ! $coll_series_data['sections'] ) {
	echo '<p>' . esc_html__( 'Open Library has no linked series for this book yet. You can still add books by ISBN.', 'collectibles' ) . '</p>';
	return;
}
$coll_language_options  = array(
	'all' => __( 'Any language', 'collectibles' ),
	'eng' => __( 'English', 'collectibles' ),
	'ger' => __( 'German', 'collectibles' ),
	'fre' => __( 'French', 'collectibles' ),
	'spa' => __( 'Spanish', 'collectibles' ),
	'ita' => __( 'Italian', 'collectibles' ),
	'por' => __( 'Portuguese', 'collectibles' ),
);
$coll_selected_language = $coll_series_data['language'];
if ( ! isset( $coll_language_options[ $coll_selected_language ] ) ) {
	$coll_language_options[ $coll_selected_language ] = Books::get_language_name( $coll_selected_language );
}
?>
<div class="coll-series-toolbar">
	<label><?php echo esc_html__( 'Suggested editions', 'collectibles' ); ?>
		<select data-series-language>
			<?php foreach ( $coll_language_options as $coll_language_code => $coll_language_label ) : ?>
				<option value="<?php echo esc_attr( $coll_language_code ); ?>" <?php selected( $coll_selected_language, $coll_language_code ); ?>><?php echo esc_html( $coll_language_label ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<p class="field-hint"><?php echo esc_html__( 'Ownership is shown for the title; your ISBN and language identify your edition. Add opens a draft for review.', 'collectibles' ); ?></p>
</div>
<?php foreach ( $coll_series_data['sections'] as $coll_series_section ) : ?>
	<div class="coll-series-heading">
		<h3><a href="<?php echo esc_url( 'https://openlibrary.org' . $coll_series_section['key'] ); ?>" target="_blank" rel="noreferrer noopener"><?php echo esc_html( $coll_series_section['name'] ); ?></a></h3>
		<p>
		<?php
			echo esc_html(
				sprintf(
				/* translators: 1: owned titles, 2: displayed titles, 3: wishlisted titles */
					__( '%1$d of %2$d owned · %3$d on your wishlist', 'collectibles' ),
					$coll_series_section['owned'],
					count( $coll_series_section['entries'] ),
					$coll_series_section['wishlist']
				)
			);
		?>
		</p>
		<progress value="<?php echo esc_attr( $coll_series_section['owned'] ); ?>" max="<?php echo esc_attr( max( 1, count( $coll_series_section['entries'] ) ) ); ?>" aria-label="<?php echo esc_attr__( 'Books owned in this series', 'collectibles' ); ?>"></progress>
	</div>
	<div class="coll-series-grid">
		<?php foreach ( $coll_series_section['entries'] as $coll_series_entry ) : ?>
			<?php
			$coll_series_match = $coll_series_entry['matches'] ? reset( $coll_series_entry['matches'] ) : null;
			foreach ( $coll_series_entry['matches'] as $coll_existing_book ) {
				if ( $coll_existing_book['owned'] || $coll_existing_book['current'] ) {
					$coll_series_match = $coll_existing_book;
					if ( $coll_existing_book['current'] ) {
						break;
					}
				}
			}
			$coll_series_cover = ! empty( $coll_series_match['cover'] ) ? $coll_series_match['cover'] : $coll_series_entry['cover'];
			$coll_series_title = $coll_series_match ? $coll_series_match['title'] : $coll_series_entry['title'];
			?>
			<article class="coll-series-card <?php echo $coll_series_entry['owned'] ? 'is-owned' : ( $coll_series_entry['wishlist'] ? 'is-wishlist' : 'is-missing' ); ?> <?php echo $coll_series_entry['current'] ? 'is-current' : ''; ?>">
				<div class="coll-series-cover">
					<?php if ( $coll_series_cover ) : ?>
						<img src="<?php echo esc_url( $coll_series_cover ); ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
					<?php else : ?>
						<span aria-hidden="true">📚</span>
					<?php endif; ?>
				</div>
				<h4>
				<?php
				if ( $coll_series_match ) :
					?>
					<a href="<?php echo esc_url( $coll_series_match['url'] ); ?>"><?php echo esc_html( $coll_series_title ); ?></a>
					<?php
else :
	?>
					<?php echo esc_html( $coll_series_title ); ?><?php endif; ?></h4>

				<p class="coll-series-state">
					<?php
					if ( $coll_series_entry['owned'] ) :
						?>
						✓ <?php echo esc_html__( 'You have this title', 'collectibles' ); ?>
						<?php
					elseif ( $coll_series_entry['wishlist'] ) :
						?>
						★ <?php echo esc_html__( 'On your wishlist', 'collectibles' ); ?>
						<?php
					elseif ( $coll_series_match ) :
						?>
						<?php echo esc_html( Schema::get_status_label( $coll_series_match['status'] ) ); ?>
						<?php
					else :
						?>
						<?php echo esc_html__( 'Not matched in this collection', 'collectibles' ); ?><?php endif; ?>
				</p>
				<?php
				if ( $coll_series_entry['current'] ) :
					?>
					<p class="field-hint"><?php echo esc_html__( 'This book', 'collectibles' ); ?></p><?php endif; ?>
				<?php
				if ( $coll_series_match && $coll_series_match['language'] ) :
					?>
					<p class="field-hint"><?php echo esc_html( $coll_series_match['language'] ); ?></p><?php endif; ?>
				<?php
				if ( $coll_series_match && $coll_series_match['isbn'] ) :
					?>
					<p class="field-hint"><?php echo esc_html( $coll_series_match['isbn'] ); ?></p><?php endif; ?>
				<?php if ( ! $coll_series_entry['owned'] && ! $coll_series_entry['wishlist'] ) : ?>
					<?php if ( $coll_series_entry['isbn'] ) : ?>
						<?php
						if ( 'all' !== $coll_selected_language ) :
							?>
							<p class="field-hint"><?php echo esc_html( sprintf( /* translators: %s: language name */ __( '%s edition', 'collectibles' ), Books::get_language_name( $coll_selected_language ) ) ); ?></p><?php endif; ?>
						<p class="field-hint"><?php echo esc_html( $coll_series_entry['isbn'] ); ?></p>
						<form method="post" action="<?php echo esc_url( App::get_url( $coll_collection_id . '/item/new' ) ); ?>" class="coll-series-add">
							<input type="hidden" name="coll_action" value="books_lookup">
							<?php
							if ( 'all' !== $coll_selected_language ) :
								?>
								<input type="hidden" name="coll_books_language" value="<?php echo esc_attr( $coll_selected_language ); ?>"><?php endif; ?>
							<input type="hidden" name="coll_books_ref" value="<?php echo esc_attr( $coll_series_entry['isbn'] ); ?>">
							<?php wp_nonce_field( 'coll_books_lookup_' . $coll_collection_id, 'coll_nonce' ); ?>
							<button class="button" name="coll_field_status" value="owned" type="submit">✓ <?php echo esc_html__( 'Review owned edition', 'collectibles' ); ?></button>
							<button class="button" name="coll_field_status" value="wanted" type="submit">★ <?php echo esc_html__( 'Review wishlist edition', 'collectibles' ); ?></button>
						</form>
					<?php else : ?>
						<p class="field-hint"><?php echo esc_html__( 'No matching edition with an ISBN was found.', 'collectibles' ); ?></p>
						<a class="button" href="<?php echo esc_url( 'https://openlibrary.org' . $coll_series_entry['work'] . '#editions' ); ?>" target="_blank" rel="noreferrer noopener"><?php echo esc_html__( 'Find an edition', 'collectibles' ); ?></a>
					<?php endif; ?>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
	</div>
	<?php
	if ( $coll_series_section['total'] > count( $coll_series_section['entries'] ) ) :
		?>
		<p class="field-hint"><?php echo esc_html__( 'Only the first 100 titles are shown. Open the series link above to see the full list.', 'collectibles' ); ?></p><?php endif; ?>
<?php endforeach; ?>
