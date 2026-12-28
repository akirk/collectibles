<?php
/**
 * One collection: its totals, a filter toolbar, and the items in it.
 *
 * @package Collectibles
 */

namespace Collectibles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $wp_app_route;

$coll_route_params  = isset( $wp_app_route['params'] ) && is_array( $wp_app_route['params'] ) ? $wp_app_route['params'] : array();
$coll_collection_id = isset( $coll_route_params['id'] ) ? absint( $coll_route_params['id'] ) : absint( get_query_var( 'id' ) );
$coll_collection    = Collection::get( $coll_collection_id );
$coll_not_found     = ! $coll_collection;
$coll_forbidden     = ! $coll_not_found && ! current_user_can( 'edit_post', $coll_collection_id );

if ( $coll_not_found ) {
	status_header( 404 );
} elseif ( $coll_forbidden ) {
	status_header( 403 );
}

$coll_kind     = $coll_not_found ? Schema::KIND_OTHER : Collection::get_kind( $coll_collection_id );
$coll_currency = $coll_not_found ? 'EUR' : Collection::get_currency( $coll_collection_id );

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
$coll_search = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
$coll_status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
$coll_tag    = isset( $_GET['tag'] ) ? sanitize_title( wp_unslash( $_GET['tag'] ) ) : '';
$coll_sort   = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : 'recent';
// phpcs:enable WordPress.Security.NonceVerification.Recommended

if ( ! array_key_exists( $coll_status, Schema::get_statuses() ) ) {
	$coll_status = '';
}

if ( ! array_key_exists( $coll_sort, Item::get_sort_options() ) ) {
	$coll_sort = 'recent';
}

$coll_all_items    = array();
$coll_items        = array();
$coll_summary      = Item::summarize( array() );
$coll_field_totals = array();
$coll_tags         = array();

if ( ! $coll_not_found && ! $coll_forbidden ) {
	$coll_all_items = Item::query( array( 'collection' => $coll_collection_id ) );
	$coll_summary   = Item::summarize( $coll_all_items );
	foreach ( Item::get_fields_for_kind( $coll_kind ) as $coll_field ) {
		if ( ! empty( $coll_field['total_label'] ) ) {
			$coll_field_totals[] = array(
				'label' => $coll_field['total_label'],
				'value' => Item::sum_field( $coll_all_items, $coll_field['key'] ),
			);
		}
	}

	foreach ( $coll_all_items as $coll_item ) {
		foreach ( Item::get_tags( $coll_item->ID ) as $coll_term ) {
			$coll_tags[ $coll_term->slug ] = $coll_term->name;
		}
	}

	natcasesort( $coll_tags );

	$coll_is_filtered = '' !== $coll_search || '' !== $coll_status || '' !== $coll_tag;

	$coll_items = $coll_is_filtered || 'recent' !== $coll_sort
		? Item::query(
			array(
				'collection' => $coll_collection_id,
				'search'     => $coll_search,
				'status'     => $coll_status,
				'tag'        => $coll_tag,
				'orderby'    => $coll_sort,
			)
		)
		: $coll_all_items;

	if ( '' === $coll_status ) {
		$coll_items = array_values(
			array_filter(
				$coll_items,
				static function ( $coll_item ) {
					return Schema::STATUS_WANTED !== Item::get_status( $coll_item->ID );
				}
			)
		);
	}
}

$coll_public_enabled = ! $coll_not_found && ! $coll_forbidden && 'private' !== Sharing::get_settings( $coll_collection_id )['mode'] && 'publish' === $coll_collection->post_status && '' === $coll_collection->post_password;
$coll_public_count   = 0;
if ( $coll_public_enabled ) {
	foreach ( $coll_all_items as $coll_public_item ) {
		$coll_public_state = Sharing::get_item_state( $coll_collection_id, $coll_public_item->ID );
		if ( $coll_public_state['eligible'] && $coll_public_state['selected'] ) {
			++$coll_public_count;
		}
	}
}

$coll_page_title = $coll_collection ? get_the_title( $coll_collection ) : __( 'Collection', 'collectibles' );

require __DIR__ . '/_head.php';
?>

		<?php if ( $coll_not_found ) : ?>
			<section class="message">
				<h1><?php echo esc_html__( 'Collection not found', 'collectibles' ); ?></h1>
				<p><?php echo esc_html__( 'The requested collection is not available.', 'collectibles' ); ?></p>
				<p><a class="button" href="<?php echo esc_url( App::get_url( 'collection' ) ); ?>"><?php echo esc_html__( 'Back to collections', 'collectibles' ); ?></a></p>
			</section>
		<?php elseif ( $coll_forbidden ) : ?>
			<section class="message">
				<h1><?php echo esc_html__( 'Access denied', 'collectibles' ); ?></h1>
				<p><?php echo esc_html__( 'You do not have permission to view this collection.', 'collectibles' ); ?></p>
				<p><a class="button" href="<?php echo esc_url( App::get_url( 'collection' ) ); ?>"><?php echo esc_html__( 'Back to collections', 'collectibles' ); ?></a></p>
			</section>
		<?php else : ?>
			<header class="topbar">
				<div>
					<a class="crumb" href="<?php echo esc_url( App::get_url( 'collection' ) ); ?>"><?php echo esc_html__( 'Collections', 'collectibles' ); ?></a>
					<h1>
						<span class="title-icon" aria-hidden="true"><?php echo esc_html( Schema::get_kind_icon( $coll_kind ) ); ?></span>
						<?php echo esc_html( get_the_title( $coll_collection ) ); ?>
					</h1>
					<p class="eyebrow"><?php echo esc_html( Schema::get_kind_label( $coll_kind ) ); ?></p>

				</div>
				<div class="actions">
					<a class="button button-primary" href="<?php echo esc_url( App::get_url( $coll_collection_id . '/item/new' ) ); ?>">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: singular item noun, e.g. "Coin" */
								__( 'Add %s', 'collectibles' ),
								Schema::get_item_noun( $coll_kind )
							)
						);
						?>
					</a>
					<details class="coll-actions-menu">
						<summary class="button"><?php echo esc_html__( 'Sharing', 'collectibles' ); ?></summary>
						<nav aria-label="<?php echo esc_attr__( 'Sharing actions', 'collectibles' ); ?>">
							<a href="#coll-compare-form" class="coll-action-link" id="coll-compare-prompt" data-prompt="<?php echo esc_attr__( 'Paste the shared collection URL to compare with your collection:', 'collectibles' ); ?>"><?php echo esc_html__( 'Compare with shared collection', 'collectibles' ); ?></a>
							<a class="coll-action-link" href="<?php echo esc_url( App::get_url( $coll_collection_id . '/sharing' ) ); ?>"><?php echo esc_html__( 'Sharing settings', 'collectibles' ); ?></a>
							<?php if ( $coll_public_enabled ) : ?>
								<a class="coll-action-link" href="<?php echo esc_url( Sharing::get_url( $coll_collection ) ); ?>"><?php echo esc_html__( 'View public page', 'collectibles' ); ?></a>
							<?php endif; ?>
							<?php if ( $coll_public_enabled ) : ?>
								<span class="coll-share-bulk" data-coll-share-collection="<?php echo esc_attr( $coll_collection_id ); ?>" data-coll-share-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-coll-share-nonce="<?php echo esc_attr( wp_create_nonce( 'coll_share_collection_' . $coll_collection_id ) ); ?>" data-coll-share-error="<?php echo esc_attr__( 'Sharing could not be saved. Reload to check the current state and try again.', 'collectibles' ); ?>">
									<button type="button" class="coll-action-link" data-coll-share-all="1" hidden><?php echo esc_html__( 'Share all', 'collectibles' ); ?></button>
									<button type="button" class="coll-action-link" data-coll-share-all="0" hidden><?php echo esc_html__( 'Make all private', 'collectibles' ); ?></button>
									<span class="coll-share-bulk-message screen-reader-text" role="status" aria-live="polite"></span>
								</span>
							<?php endif; ?>
						</nav>
					</details>
					<details class="coll-actions-menu">
						<summary class="button"><?php echo esc_html__( 'More', 'collectibles' ); ?></summary>
						<nav aria-label="<?php echo esc_attr__( 'Collection actions', 'collectibles' ); ?>">
							<?php if ( Schema::supports_origins( $coll_kind ) ) : ?>
								<a class="coll-action-link" href="<?php echo esc_url( App::get_url( $coll_collection_id . '/origins' ) ); ?>"><?php echo esc_html__( 'Origins', 'collectibles' ); ?></a>
							<?php endif; ?>
							<a class="coll-action-link" href="<?php echo esc_url( App::get_url( $coll_collection_id . '/photos' ) ); ?>">
								<?php echo esc_html__( 'Missing photos', 'collectibles' ); ?>
							</a>
							<a class="coll-action-link" href="<?php echo esc_url( App::get_url( $coll_collection_id . '/edit' ) ); ?>">
								<?php echo esc_html__( 'Edit', 'collectibles' ); ?>
							</a>
							<a class="coll-action-link" href="<?php echo esc_url( App::get_url( $coll_collection_id . '/import' ) ); ?>"><?php echo esc_html__( 'Import CSV', 'collectibles' ); ?></a>
							<a class="coll-action-link" href="<?php echo esc_url( App::get_url( $coll_collection_id . '/export' ) ); ?>">
								<?php echo esc_html__( 'Export CSV', 'collectibles' ); ?>
							</a>
						</nav>
					</details>
				</div>
			</header>

			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Post-redirect query flags used only for notices. ?>
			<?php if ( isset( $_GET['saved'] ) ) : ?>
				<div class="notice"><?php echo esc_html__( 'Collection saved.', 'collectibles' ); ?></div>
			<?php endif; ?>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Post-redirect query flags used only for notices. ?>
			<?php if ( isset( $_GET['item_deleted'] ) ) : ?>
				<div class="notice"><?php echo esc_html__( 'Item removed.', 'collectibles' ); ?></div>
			<?php endif; ?>

			<?php if ( '' !== trim( (string) $coll_collection->post_content ) ) : ?>
				<p class="collection-notes"><?php echo esc_html( $coll_collection->post_content ); ?></p>
			<?php endif; ?>

			<section class="stat-strip" aria-label="<?php echo esc_attr__( 'Collection totals', 'collectibles' ); ?>">
				<a class="stat" href="<?php echo esc_url( App::get_url( $coll_collection_id ) ); ?>">
					<span class="stat-value"><?php echo esc_html( number_format_i18n( $coll_summary['items'] ) ); ?></span>
					<span class="stat-label"><?php echo esc_html( _n( 'entry', 'entries', $coll_summary['items'], 'collectibles' ) ); ?></span>
				</a>
				<?php if ( $coll_summary['pieces'] > $coll_summary['items'] ) : ?>
					<a class="stat" href="<?php echo esc_url( App::get_url( $coll_collection_id ) ); ?>">
						<span class="stat-value"><?php echo esc_html( number_format_i18n( $coll_summary['pieces'] ) ); ?></span>
						<span class="stat-label"><?php echo esc_html( _n( 'piece held', 'pieces held', $coll_summary['pieces'], 'collectibles' ) ); ?></span>
					</a>
				<?php endif; ?>
				<?php foreach ( $coll_field_totals as $coll_field_total ) : ?>
					<div class="stat">
						<span class="stat-value"><?php echo esc_html( number_format_i18n( $coll_field_total['value'] ) ); ?></span>
						<span class="stat-label"><?php echo esc_html( $coll_field_total['label'] ); ?></span>
					</div>
				<?php endforeach; ?>
				<?php if ( $coll_summary['paid'] > 0 ) : ?>
					<a class="stat" href="<?php echo esc_url( App::get_url( $coll_collection_id ) ); ?>">
						<span class="stat-value"><?php echo esc_html( Item::format_money( $coll_summary['paid'], $coll_currency ) ); ?></span>
						<span class="stat-label"><?php echo esc_html__( 'paid in total', 'collectibles' ); ?></span>
					</a>
				<?php endif; ?>
				<?php if ( $coll_summary['value'] > 0 ) : ?>
					<a class="stat" href="<?php echo esc_url( add_query_arg( 'sort', 'value_desc', App::get_url( $coll_collection_id ) ) ); ?>">
						<span class="stat-value"><?php echo esc_html( Item::format_money( $coll_summary['value'], $coll_currency ) ); ?></span>
						<span class="stat-label"><?php echo esc_html__( 'estimated value', 'collectibles' ); ?></span>
					</a>
				<?php endif; ?>
				<?php if ( $coll_summary['wanted'] > 0 ) : ?>
					<a class="stat" href="<?php echo esc_url( add_query_arg( 'status', Schema::STATUS_WANTED, App::get_url( $coll_collection_id ) ) ); ?>">
						<span class="stat-value"><?php echo esc_html( number_format_i18n( $coll_summary['wanted'] ) ); ?></span>
						<span class="stat-label"><?php echo esc_html__( 'on the wishlist', 'collectibles' ); ?></span>
					</a>
				<?php endif; ?>
				<?php if ( $coll_public_enabled ) : ?>
					<a class="stat coll-public-status" href="<?php echo esc_url( Sharing::get_url( $coll_collection ) ); ?>" title="<?php echo esc_attr__( 'View public page', 'collectibles' ); ?>">
						<span class="stat-value" data-coll-public-count="<?php echo esc_attr( $coll_collection_id ); ?>" data-coll-count="<?php echo esc_attr( $coll_public_count ); ?>"><?php echo esc_html( number_format_i18n( $coll_public_count ) ); ?></span>
						<span class="stat-label"><?php echo esc_html__( 'Public', 'collectibles' ); ?></span>
					</a>
				<?php endif; ?>
			</section>

			<?php if ( ! empty( $coll_all_items ) ) : ?>
				<form class="toolbar" method="get" action="<?php echo esc_url( App::get_url( $coll_collection_id ) ); ?>">
					<div class="toolbar-search">
						<label class="screen-reader-text" for="coll_q"><?php echo esc_html__( 'Search this collection', 'collectibles' ); ?></label>
						<input id="coll_q" name="q" type="search" value="<?php echo esc_attr( $coll_search ); ?>" placeholder="<?php echo esc_attr__( 'Search this collection…', 'collectibles' ); ?>">
					</div>

					<div class="toolbar-field">
						<label class="screen-reader-text" for="coll_status"><?php echo esc_html__( 'Status', 'collectibles' ); ?></label>
						<select id="coll_status" name="status">
							<option value=""><?php echo esc_html__( 'All except wishlist', 'collectibles' ); ?></option>
							<?php foreach ( Schema::get_statuses() as $coll_status_slug => $coll_status_label ) : ?>
								<option value="<?php echo esc_attr( $coll_status_slug ); ?>" <?php selected( $coll_status, $coll_status_slug ); ?>>
									<?php echo esc_html( $coll_status_label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>

					<?php if ( ! empty( $coll_tags ) ) : ?>
						<div class="toolbar-field">
							<label class="screen-reader-text" for="coll_tag"><?php echo esc_html__( 'Tag', 'collectibles' ); ?></label>
							<select id="coll_tag" name="tag">
								<option value=""><?php echo esc_html__( 'Any tag', 'collectibles' ); ?></option>
								<?php foreach ( $coll_tags as $coll_tag_slug => $coll_tag_name ) : ?>
									<option value="<?php echo esc_attr( $coll_tag_slug ); ?>" <?php selected( $coll_tag, $coll_tag_slug ); ?>>
										<?php echo esc_html( $coll_tag_name ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>
					<?php endif; ?>

					<div class="toolbar-field">
						<label class="screen-reader-text" for="coll_sort"><?php echo esc_html__( 'Sort by', 'collectibles' ); ?></label>
						<select id="coll_sort" name="sort">
							<?php foreach ( Item::get_sort_options() as $coll_sort_slug => $coll_sort_label ) : ?>
								<option value="<?php echo esc_attr( $coll_sort_slug ); ?>" <?php selected( $coll_sort, $coll_sort_slug ); ?>>
									<?php echo esc_html( $coll_sort_label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>

					<button class="button" type="submit"><?php echo esc_html__( 'Apply', 'collectibles' ); ?></button>

					<?php if ( '' !== $coll_search || '' !== $coll_status || '' !== $coll_tag || 'recent' !== $coll_sort ) : ?>
						<a class="button button-quiet" href="<?php echo esc_url( App::get_url( $coll_collection_id ) ); ?>">
							<?php echo esc_html__( 'Reset', 'collectibles' ); ?>
						</a>
					<?php endif; ?>
				</form>
			<?php endif; ?>

			<?php
			$coll_private_compare = true;
			$coll_local           = Sharing::get_comparison_data( $coll_collection_id );
			require __DIR__ . '/_collection-compare.php';
			?>
			<div id="coll-public-items" class="item-grid" style="--coll-thumb-ratio: <?php echo esc_attr( Schema::get_thumb_ratio( $coll_kind ) ); ?>" hidden></div>

			<?php if ( empty( $coll_all_items ) ) : ?>
				<section class="empty-state">
					<p class="empty-icon" aria-hidden="true"><?php echo esc_html( Schema::get_kind_icon( $coll_kind ) ); ?></p>
					<h2><?php echo esc_html__( 'This collection is empty', 'collectibles' ); ?></h2>
					<p><?php echo esc_html__( 'Add the first piece and the totals will start filling in.', 'collectibles' ); ?></p>
					<?php if ( Numista::supports_kind( $coll_kind ) && ! Numista::has_api_key() ) : ?>
						<p>
							<?php echo esc_html__( 'Save time entering coins and banknotes: add your Numista API credentials in Settings to fill in details from the catalogue.', 'collectibles' ); ?>
							<a href="<?php echo esc_url( App::get_url( 'settings' ) ); ?>"><?php echo esc_html__( 'Set up Numista', 'collectibles' ); ?></a>
						</p>
					<?php elseif ( Rebrickable::supports_kind( $coll_kind ) && '' === Rebrickable::get_api_key() ) : ?>
						<p>
							<?php echo esc_html__( 'Save time entering LEGO sets: add your Rebrickable API key in Settings to fill in details from the catalogue.', 'collectibles' ); ?>
							<a href="<?php echo esc_url( App::get_url( 'settings' ) ); ?>"><?php echo esc_html__( 'Set up Rebrickable', 'collectibles' ); ?></a>
						</p>
					<?php endif; ?>
					<a class="button button-primary" href="<?php echo esc_url( App::get_url( $coll_collection_id . '/item/new' ) ); ?>">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: singular item noun, e.g. "Coin" */
								__( 'Add %s', 'collectibles' ),
								Schema::get_item_noun( $coll_kind )
							)
						);
						?>
					</a>
				</section>
			<?php elseif ( empty( $coll_items ) ) : ?>
				<section class="empty-state">
					<?php if ( ! $coll_is_filtered ) : ?>
						<h2><?php echo esc_html__( 'No items outside the wishlist yet', 'collectibles' ); ?></h2>
						<a class="button" href="<?php echo esc_url( add_query_arg( 'status', Schema::STATUS_WANTED, App::get_url( $coll_collection_id ) ) ); ?>"><?php echo esc_html__( 'View wishlist', 'collectibles' ); ?></a>
					<?php else : ?>
					<h2><?php echo esc_html__( 'Nothing matches those filters', 'collectibles' ); ?></h2>
					<a class="button" href="<?php echo esc_url( App::get_url( $coll_collection_id ) ); ?>"><?php echo esc_html__( 'Reset filters', 'collectibles' ); ?></a>
					<?php endif; ?>
				</section>
			<?php else : ?>
				<?php if ( count( $coll_items ) !== count( $coll_all_items ) ) : ?>
					<p class="result-count">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: number of matching entries, 2: total number of entries */
								__( 'Showing %1$s of %2$s entries.', 'collectibles' ),
								number_format_i18n( count( $coll_items ) ),
								number_format_i18n( count( $coll_all_items ) )
							)
						);
						?>
					</p>
				<?php endif; ?>

				<section id="coll-private-items" class="item-grid" aria-label="<?php echo esc_attr__( 'Items', 'collectibles' ); ?>">
					<?php
					foreach ( $coll_items as $coll_card_item ) {
						$coll_card_collection_id = $coll_collection_id;
						$coll_card_kind          = $coll_kind;
						$coll_card_currency      = $coll_currency;

						require __DIR__ . '/_item-card.php';
					}
					?>
				</section>
			<?php endif; ?>
		<?php endif; ?>

<?php
require __DIR__ . '/_foot.php';
