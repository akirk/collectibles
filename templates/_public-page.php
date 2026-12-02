<?php
/**
 * Minimal public document: only the explicitly projected data is rendered.
 * No private app navigation, WP head integrations or attachment captions.
 *
 * @package Collectibles
 */

namespace Collectibles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
wp_enqueue_script( 'collectibles-compare', App::get_asset_url( 'compare.js' ), array(), (string) filemtime( dirname( __DIR__ ) . '/assets/compare.js' ), true );
wp_enqueue_script( 'collectibles-shared-add', App::get_asset_url( 'shared-add.js' ), array(), (string) filemtime( dirname( __DIR__ ) . '/assets/shared-add.js' ), true );
wp_enqueue_script( 'collectibles-cards', App::get_asset_url( 'item-cards.js' ), array(), (string) filemtime( dirname( __DIR__ ) . '/assets/item-cards.js' ), true );
wp_enqueue_style( 'collectibles-public', App::get_asset_url( 'collectibles.css' ), array(), (string) filemtime( dirname( __DIR__ ) . '/assets/collectibles.css' ) );
$coll_public_title = $coll_public_data ? $coll_public_data['title'] : __( 'Collection not available', 'collectibles' );
if ( $coll_public_data && ! empty( $coll_public_data['owner'] ) ) {
	$coll_public_title = sprintf(
		/* translators: 1: collection title, 2: collection owner's display name. */
		__( '%1$s by %2$s', 'collectibles' ),
		$coll_public_title,
		$coll_public_data['owner']
	);
}
if ( $coll_public_data && $coll_public_data['detail'] ) {
	$coll_public_title = $coll_public_data['items'][0]['title'] . ' — ' . $coll_public_title;
}
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<link rel="icon" type="image/svg+xml" href="<?php echo esc_url( App::get_asset_url( 'icon.svg' ) ); ?>">
	<meta name="robots" content="<?php echo ! $coll_public_preview && ! empty( $coll_public_data['indexable'] ) ? 'index,follow' : 'noindex,nofollow'; ?>">
	<?php if ( $coll_public_data && ! $coll_public_preview ) : ?>
		<link rel="alternate" type="application/json" href="<?php echo esc_url( add_query_arg( 'format', 'json', $coll_public_data['detail'] ? $coll_public_data['items'][0]['url'] : $coll_public_data['url'] ) ); ?>">
	<?php endif; ?>
	<title><?php echo esc_html( $coll_public_title ); ?></title>
	<?php wp_styles()->do_items( array( 'collectibles-public' ) ); ?>
</head>
<body class="coll-public">
<main class="shell">
<?php if ( ! $coll_public_preview && $coll_public_data ) : ?>
	<section id="coll-shared-add" hidden>
		<?php if ( ! empty( $coll_add_collection_id ) ) : ?>
			<form method="post" action="<?php echo esc_url( App::get_url( $coll_add_collection_id . '/item/new' ) ); ?>">
				<input type="hidden" name="coll_action" value="shared_prefill">
				<input type="hidden" name="coll_nonce" value="<?php echo esc_attr( wp_create_nonce( 'coll_shared_prefill_' . $coll_add_collection_id ) ); ?>">
				<input type="hidden" name="coll_shared_item">
				<input type="hidden" name="coll_shared_status">
				<button class="button" type="submit"><?php echo esc_html__( 'Review item to add', 'collectibles' ); ?></button>
			</form>
		<?php elseif ( ! is_user_logged_in() ) : ?>
			<a class="button" data-coll-add-login href="<?php echo esc_url( wp_login_url() ); ?>"><?php echo esc_html__( 'Sign in to add to your collection', 'collectibles' ); ?></a>
		<?php else : ?>
			<p class="notice"><?php echo esc_html__( 'Sign in as the owner of this collection to add an item.', 'collectibles' ); ?></p>
		<?php endif; ?>
	</section>
<?php endif; ?>
<?php if ( $coll_public_preview ) : ?>
	<section class="notice coll-public-preview">
		<p><strong><?php echo esc_html__( 'Public preview', 'collectibles' ); ?></strong> — <?php echo esc_html__( 'Only you can see this preview. No sharing settings have been changed.', 'collectibles' ); ?></p>
		<form method="post" action="<?php echo esc_url( App::get_url( $coll_share_id . '/sharing' ) ); ?>">
			<?php wp_nonce_field( 'coll_sharing_' . $coll_share_id ); ?>
			<input type="hidden" name="coll_new_items" value="<?php echo esc_attr( $coll_share_values['new_items'] ); ?>">
			<input type="hidden" name="coll_mode" value="<?php echo esc_attr( $coll_share_values['mode'] ); ?>">
			<input type="hidden" name="coll_slug" value="<?php echo esc_attr( $coll_share_values['slug'] ); ?>">
			<input type="hidden" name="coll_description" value="<?php echo esc_attr( $coll_share_values['description'] ); ?>">

			<div class="actions">
				<button class="button button-primary" name="coll_action" value="save"><?php echo esc_html__( 'Apply sharing settings', 'collectibles' ); ?></button>
				<a class="button" href="<?php echo esc_url( App::get_url( $coll_share_id . '/sharing' ) ); ?>"><?php echo esc_html__( 'Back to sharing', 'collectibles' ); ?></a>
			</div>
		</form>
	</section>
<?php endif; ?>
<?php if ( ! $coll_public_data ) : ?>
	<section class="empty-state"><h1><?php echo esc_html__( 'Collection not available', 'collectibles' ); ?></h1><p><?php echo esc_html__( 'This shared page is not available.', 'collectibles' ); ?></p></section>
<?php else : ?>
	<header class="topbar">
		<div>
			<?php if ( $coll_public_data['detail'] ) : ?>
				<a class="crumb" href="<?php echo esc_url( $coll_public_data['url'] ); ?>"><?php echo esc_html( $coll_public_data['title'] ); ?></a>
			<?php else : ?>
				<?php if ( Sharing::directory_enabled() ) : ?>
					<a class="crumb" href="<?php echo esc_url( add_query_arg( 'view', 'shared', App::get_url() ) ); ?>"><?php echo esc_html__( 'Shared collections', 'collectibles' ); ?></a>
				<?php endif; ?>
				<p class="eyebrow"><?php echo esc_html( $coll_public_data['owner'] ); ?></p>
			<?php endif; ?>
			<h1><?php echo esc_html( $coll_public_data['detail'] ? $coll_public_data['items'][0]['title'] : $coll_public_data['title'] ); ?></h1>
			<?php if ( ! $coll_public_data['detail'] && '' !== $coll_public_data['description'] ) : ?>
				<p class="coll-public-description"><?php echo esc_html( $coll_public_data['description'] ); ?></p>
			<?php endif; ?>
		</div>
	</header>
	<?php if ( ! $coll_public_data['items'] ) : ?>
		<section class="empty-state"><p><?php echo esc_html__( 'No items are shared here yet.', 'collectibles' ); ?></p></section>
	<?php endif; ?>
	<div class="coll-public-browser">
	<?php if ( ! $coll_public_data['detail'] ) : ?>
		<?php
		if ( ! $coll_public_data['detail'] && ! $coll_public_preview ) {
			$coll_local = $coll_public_data;
			require __DIR__ . '/_collection-compare.php';
		}
		?>
		<input class="screen-reader-text" type="radio" name="coll_public_view" id="coll-public-gallery" checked>
		<label class="coll-public-view" for="coll-public-gallery" title="<?php echo esc_attr__( 'Gallery view', 'collectibles' ); ?>">
			<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
			<span class="screen-reader-text"><?php echo esc_html__( 'Gallery view', 'collectibles' ); ?></span>
		</label>
		<input class="screen-reader-text" type="radio" name="coll_public_view" id="coll-public-expanded">
		<label class="coll-public-view" for="coll-public-expanded" title="<?php echo esc_attr__( 'Detailed view', 'collectibles' ); ?>">
			<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="3" width="5" height="7" rx="1"/><rect x="3" y="14" width="5" height="7" rx="1"/><path d="M12 4h9M12 8h6M12 15h9M12 19h6"/></svg>
			<span class="screen-reader-text"><?php echo esc_html__( 'Detailed view', 'collectibles' ); ?></span>
		</label>

	<?php endif; ?>
	<div id="coll-public-items" style="--coll-thumb-ratio: <?php echo esc_attr( $coll_public_data['ratio'] ); ?>" class="<?php echo $coll_public_data['detail'] ? 'coll-public-detail' : 'item-grid'; ?>">
	<?php foreach ( $coll_public_data['items'] as $coll_public_entry ) : ?>
		<?php
		$coll_card_front = '';
		$coll_card_back  = '';
		$coll_card_facts = array();
		$coll_card_year  = '';
		foreach ( $coll_public_entry['fields'] as $coll_card_field ) {
			if ( Item::YEAR_META_KEY === $coll_card_field['key'] ) {
				$coll_card_year = $coll_card_field['value'];
			}
			if ( Item::COUNTRY_META_KEY === $coll_card_field['key'] ) {
				$coll_card_facts[] = $coll_card_field['value'];
			}
		}
		foreach ( $coll_public_entry['photos'] as $coll_public_photo ) {
			if ( 'front' === $coll_public_photo['side'] ) {
				$coll_card_front = $coll_public_photo['thumbnail'];
			} elseif ( 'back' === $coll_public_photo['side'] ) {
				$coll_card_back = $coll_public_photo['thumbnail'];
			}
		}
		$coll_card_display = array(
			'title'          => $coll_public_entry['title'],
			'url'            => $coll_public_preview ? '#public-item-' . $coll_public_entry['slug'] : $coll_public_entry['url'],
			'ratio'          => $coll_public_data['ratio'],
			'icon'           => $coll_public_data['icon'],
			'image'          => $coll_card_front ? $coll_card_front : ( $coll_public_entry['photos'][0]['thumbnail'] ?? '' ),
			'back'           => $coll_card_front && $coll_card_back !== $coll_card_front ? $coll_card_back : '',
			'quantity'       => 1,
			'facts'          => $coll_card_facts,
			'year'           => $coll_card_year,
			'collection'     => '',
			'collection_url' => '',
			'status'         => '',
			'status_class'   => '',
			'value'          => '',
			'sharing'        => array(),
			'fields'         => $coll_public_entry['fields'],
			'photos'         => $coll_public_entry['photos'],
		);
		?>
		<div id="public-item-<?php echo esc_attr( $coll_public_entry['slug'] ); ?>" class="coll-public-card">
			<?php require __DIR__ . '/_item-card-display.php'; ?>
		</div>
	<?php endforeach; ?>
	</div>
	</div>
<?php endif; ?>
</main>
<?php wp_scripts()->do_items( array( 'collectibles-cards', 'collectibles-compare', 'collectibles-shared-add' ) ); ?>
</body>
</html>
