<?php
/**
 * Main plugin class and bootstrap.
 *
 * @package Collectibles
 */

namespace Collectibles;

use WpApp\WpApp;
use WpApp\BaseApp;

/**
 * Main plugin class. Initializes the app, registers routes, and sets up storage.
 */
class App extends BaseApp {
	/**
	 * Set up hooks and the underlying WpApp instance.
	 */
	public function __construct() {
		// See https://github.com/akirk/wp-app for documentation.
		$this->app = new WpApp(
			$this->get_template_dir(),
			$this->get_url_path(),
			array(
				'require_login'       => true,
				'require_capability'  => 'edit_posts',
				'app_name'            => 'Collectibles',
				'reporting_id'        => 'collectibles',
				'app_name_textdomain' => 'collectibles',
				'app_icon'            => self::get_asset_url( 'icon.svg' ),
				// Owned content: REST reads are gated with the app's capability and
				// OpenStation keeps these menus out of its dock.
				'post_types'          => array( Collection::POST_TYPE, Item::POST_TYPE ),
				'taxonomies'          => array( Item::TAXONOMY ),
			)
		);

		Sharing::init();
		add_filter( 'wp_app_reporting_contributions', array( $this, 'reporting_contributions' ) );
		add_action( 'pre_post_update', array( Numista::class, 'snapshot_sources' ) );

		add_action( 'init', array( $this, 'register_post_types' ) );
		add_action( 'init', array( $this, 'register_taxonomies' ) );
		add_action( 'init', array( $this, 'register_meta' ) );
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_footer-edit.php', array( $this, 'add_admin_frontend_link' ) );

		add_action( 'template_redirect', array( $this, 'maybe_setup_assets' ) );
		add_action( 'before_delete_post', array( $this, 'delete_related_resources' ), 10, 2 );

		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_ability_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
		add_filter( 'ai_assistant_ability_domains', array( $this, 'register_ai_assistant_ability_domains' ) );
	}

	/**
	 * Offer only public collection links, with separate administrator consent.
	 *
	 * @param array $providers Framework contribution definitions.
	 * @return array
	 */
	public function reporting_contributions( array $providers ): array {
		$providers['collectibles-public-collections'] = array(
			'app'         => 'collectibles',
			'version'     => '1',
			'label'       => __( 'Contribute public collection links from Collectibles', 'collectibles' ),
			'description' => __( 'Send the titles and URLs of public collections for review and display on wpapps.kirk.at. Unlisted and private collections, owner names, items and prices are excluded. Future public collections are included while this option is enabled.', 'collectibles' ),
			'callback'    => array( Sharing::class, 'get_reporting_links' ),
		);
		return $providers;
	}

	/**
	 * Get the base URL path for the app. This is used to route requests and generate links.
	 */
	protected function get_url_path(): string {
		return 'collectibles';
	}

	/**
	 * Get the directory path for the app's templates.
	 */
	protected function get_template_dir(): string {
		return dirname( __DIR__ ) . '/templates';
	}

	/**
	 * Enqueue the shared stylesheet for every app template.
	 */
	public function maybe_setup_assets(): void {
		if ( ! $this->app->is_app_request() ) {
			return;
		}

		$asset_path = dirname( __DIR__ ) . '/assets/collectibles.css';
		$version    = file_exists( $asset_path ) ? (string) filemtime( $asset_path ) : '1.0.0';

		wp_app_enqueue_style(
			'collectibles',
			plugins_url( 'assets/collectibles.css', dirname( __DIR__ ) . '/collectibles.php' ),
			array(),
			$version,
			$this->get_url_path()
		);

		wp_app_enqueue_script(
			'collectibles-cards',
			plugins_url( 'assets/item-cards.js', dirname( __DIR__ ) . '/collectibles.php' ),
			array(),
			(string) filemtime( dirname( __DIR__ ) . '/assets/item-cards.js' ),
			true,
			$this->get_url_path()
		);

		wp_app_enqueue_script(
			'collectibles-compare',
			self::get_asset_url( 'compare.js' ),
			array(),
			(string) filemtime( dirname( __DIR__ ) . '/assets/compare.js' ),
			true,
			$this->get_url_path()
		);

		wp_app_enqueue_script(
			'collectibles-book-series',
			self::get_asset_url( 'book-series.js' ),
			array(),
			(string) filemtime( dirname( __DIR__ ) . '/assets/book-series.js' ),
			true,
			$this->get_url_path()
		);

		$script_path = dirname( __DIR__ ) . '/assets/collectibles.js';
		$script_ver  = file_exists( $script_path ) ? (string) filemtime( $script_path ) : '1.0.0';

		wp_app_enqueue_script(
			'collectibles',
			plugins_url( 'assets/collectibles.js', dirname( __DIR__ ) . '/collectibles.php' ),
			array(),
			$script_ver,
			true,
			$this->get_url_path()
		);
	}

	/**
	 * Get the current user's preferred landing view.
	 */
	public static function get_default_view(): string {
		return 'items' === get_user_meta( get_current_user_id(), 'coll_default_view', true ) ? 'items' : 'collections';
	}

	/**
	 * Declare the app's routes. BaseApp calls this during init().
	 */
	protected function setup_routes(): void {
		$this->app->route( '', 'home.php' );
		$this->app->route( 'collection', 'index.php' );
		$this->app->route( 'search', 'search.php' );
		$this->app->route( 'items', 'items.php' );
		$this->app->route( 'origins', 'origins.php' );
		$this->app->route( 'settings', 'settings.php' );

		$collection_routes = array(
			'new'                            => 'collection-form.php',
			'{id}'                           => 'collection.php',
			'{id}/edit'                      => 'collection-form.php',
			'{id}/import'                    => 'collection-import.php',
			'{id}/export'                    => 'collection-export.php',
			'{id}/photos'                    => 'collection-photos.php',
			'{id}/origins'                   => 'origins.php',
			'{id}/sharing'                   => 'collection-sharing.php',
			'{collection_id}/item/new'       => 'item-form.php',
			'{collection_id}/item/{id}'      => 'item.php',
			'{collection_id}/item/{id}/edit' => 'item-form.php',
		);
		foreach ( $collection_routes as $path => $template ) {
			$this->app->route( $path, $template );
		}
	}

	/**
	 * Add the app's menu items.
	 */
	protected function setup_menu(): void {
		$this->app->add_menu_item( 'collections', __( 'Collections', 'collectibles' ), self::get_url( 'collection' ) );
		if ( is_user_logged_in() ) {
			foreach ( Collection::get_for_current_user() as $collection ) {
				if ( current_user_can( 'edit_post', $collection->ID ) ) {
					$this->app->add_menu_item( 'collection-' . $collection->ID, $collection->post_title, self::get_url( $collection->ID ), array( 'parent' => 'collections' ) );
				}
			}
		}
		$this->app->add_menu_item( 'items', __( 'All items', 'collectibles' ), self::get_url( 'items' ) );
		$this->app->add_menu_item( 'search', __( 'Search', 'collectibles' ), self::get_url( 'search' ) );
		$this->app->add_menu_item( 'settings', __( 'Settings', 'collectibles' ), self::get_url( 'settings' ) );
	}

	/**
	 * No custom tables: everything is posts, post meta and terms.
	 */
	protected function setup_database(): void {
	}

	/**
	 * Link to the frontend from the collection admin menu.
	 */
	public function add_admin_menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . Collection::POST_TYPE,
			__( 'Open App', 'collectibles' ),
			__( 'Open App', 'collectibles' ),
			'edit_posts',
			self::get_url()
		);
	}

	/**
	 * Add a frontend shortcut beside the collection list's heading actions.
	 */
	public function add_admin_frontend_link(): void {
		$screen = get_current_screen();
		if ( ! $screen || Collection::POST_TYPE !== $screen->post_type || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		?>
		<script>
		(function () {
			var heading = document.querySelector( '.wrap h1.wp-heading-inline' );
			if ( ! heading ) {
				return;
			}
			var link = document.createElement( 'a' );
			link.className = 'page-title-action';
			link.href = <?php echo wp_json_encode( self::get_url() ); ?>;
			link.textContent = <?php echo wp_json_encode( __( 'Open App', 'collectibles' ) ); ?>;
			var action = heading.nextElementSibling;
			var anchor = action && action.classList.contains( 'page-title-action' ) ? action : heading;
			anchor.insertAdjacentElement( 'afterend', link );
		}());
		</script>
		<?php
	}

	/**
	 * Register the custom post types.
	 */
	public function register_post_types(): void {
		Collection::register_post_types();
		Item::register_post_types();
	}

	/**
	 * Register the item tag taxonomy.
	 */
	public function register_taxonomies(): void {
		Item::register_taxonomies();
	}

	/**
	 * Register the post meta for collections and items.
	 */
	public function register_meta(): void {
		Collection::register_meta();
		Item::register_meta();
	}

	/**
	 * Delete child resources before a parent post is permanently deleted:
	 * a collection takes its items with it, an item its photos.
	 *
	 * @param int           $post_id The post being deleted.
	 * @param \WP_Post|null $post    The post object being deleted.
	 */
	public function delete_related_resources( int $post_id, ?\WP_Post $post = null ): void {
		$post = $post instanceof \WP_Post ? $post : get_post( $post_id );

		if ( ! $post ) {
			return;
		}

		if ( Collection::POST_TYPE === $post->post_type ) {
			$item_ids = get_posts(
				array(
					'post_type'        => Item::POST_TYPE,
					'post_status'      => get_post_stati( array(), 'names' ),
					'post_parent'      => $post_id,
					'numberposts'      => -1,
					'fields'           => 'ids',
					'suppress_filters' => false,
				)
			);

			foreach ( $item_ids as $item_id ) {
				$item_id = absint( $item_id );

				if ( $item_id && $item_id !== $post_id ) {
					wp_delete_post( $item_id, true );
				}
			}
		}

		if ( Item::POST_TYPE === $post->post_type ) {
			Item::delete_photos( $post_id );
		}
	}

	/**
	 * Register an Abilities API category for this plugin.
	 */
	public function register_ability_category(): void {
		Abilities::register_category();
	}

	/**
	 * Register abilities for catalog lookups and item creation.
	 */
	public function register_abilities(): void {
		Abilities::register();
	}

	/**
	 * Tell AI Assistant which user terms belong to this plugin.
	 *
	 * @param array $domains Domain map.
	 */
	public function register_ai_assistant_ability_domains( array $domains ): array {
		$domains['collectibles'] = 'collectibles, collection, coins, stamps, banknotes, trading cards, records, books, brick sets, LEGO, catalog, inventory';

		return $domains;
	}

	/**
	 * Activation hook: register everything, then flush rewrite rules.
	 */
	public function activate(): void {
		$this->register_post_types();
		$this->register_taxonomies();
		$this->register_meta();

		flush_rewrite_rules();
	}

	/**
	 * Deactivation hook: flush rewrite rules.
	 */
	public function deactivate(): void {
		flush_rewrite_rules();
	}

	/**
	 * Build a URL inside the app.
	 *
	 * @param string $path Path relative to the app's base URL.
	 */
	public static function get_url( string $path = '' ): string {
		return trailingslashit( home_url( '/collectibles/' . ltrim( $path, '/' ) ) );
	}

	/**
	 * Build a URL to a file in the plugin's assets directory, with a filemtime
	 * cache buster when available.
	 *
	 * @param string $relative Path relative to the assets/ directory.
	 */
	public static function get_asset_url( string $relative ): string {
		$relative   = ltrim( $relative, '/' );
		$asset_path = dirname( __DIR__ ) . '/assets/' . $relative;
		$asset_url  = plugins_url( 'assets/' . $relative, dirname( __DIR__ ) . '/collectibles.php' );

		if ( file_exists( $asset_path ) ) {
			$asset_url = add_query_arg( 'ver', (string) filemtime( $asset_path ), $asset_url );
		}

		return $asset_url;
	}
}
