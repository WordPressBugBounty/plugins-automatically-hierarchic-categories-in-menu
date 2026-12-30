<?php
/**
 * Handles admin side interactions of the plugin with WordPress.
 *
 * @package Auto_Hie_Category_Menu
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Auto_Hie_Category_Menu_Admin' ) && class_exists( 'Auto_Hie_Category_Menu' ) ) {

	/**
	 * Handles admin side interactions of Automatically Hierarchic Categories in Menu plugin with WordPress.
	 *
	 * @since 1.0
	 */
	class Auto_Hie_Category_Menu_Admin extends Auto_Hie_Category_Menu {

		/**
		 * Current instance of the class object.
		 *
		 * @since 1.0
		 * @access protected
		 * @static
		 *
		 * @var Auto_Hie_Category_Menu_Admin
		 */
		protected static $instance = null;

		/**
		 * Paid Pro value.
		 *
		 * @since 2.0.1
		 * @access protected
		 * @static
		 *
		 * @var Auto_Hie_Category_Menu_Admin
		 */
		protected $pro = false;

		/**
		 * Admin side hooks, filters and registers everything appropriately.
		 *
		 * @since 1.0
		 * @access public
		 */
		public function __construct() {

			// Calling parent class' constructor.
			parent::__construct();

			// Hook to display the Lite Extension admin notice.
			add_action( 'admin_notices', array( $this, 'aau_ahcm_display_lite_extension_notice' ) );
			// Hook to handle the dismissal of the Lite Extension admin notice.
			add_action( 'wp_ajax_aau_ahcm_dismiss_lite_notice', array( $this, 'aau_ahcm_dismiss_lite_notice' ) );

			global $wp_version;
			if (version_compare($wp_version, implode('.', [7, 4]), '>')) {
				add_action('admin_notices', [$this, 'unsupported_v_notice']);
				return;
			}

			// Setup the meta box.
			add_action( 'admin_init', array( $this, 'setup_meta_box' ) );

			// Enqueue custom JS.
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );

			// Add an ajax hack to save the html content.
			add_action( 'wp_ajax_aau_ahcm_description_hack', array( $this, 'description_hack' ) );

			// Hook to allow saving of shortcode in custom link metabox for legacy support.
			add_action( 'wp_loaded', array( $this, 'security_check' ) );

			// Hijack the ajax_add_menu_item function in order to save Shortcode menu item properly.
			add_action( 'wp_ajax_add-menu-item', array( $this, 'ajax_add_menu_item' ), 0 );

			// Include Paid Pro features if exists
			if ( class_exists( 'Auto_Hierarchic_Category_Menu_Pro' ) ) {
				$this->pro = true;
			}
		}

		/**
		 * Returns the current instance of the class Auto_Hie_Category_Menu_Admin.
		 *
		 * @since 1.0
		 * @access public
		 * @static
		 *
		 * @return Auto_Hie_Category_Menu_Admin Returns the current instance of the
		 *                                  class object.
		 */
		public static function get_instance() {

			// If the single instance hasn't been set, set it now.
			if ( null === self::$instance ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		/**
		 * Register our custom meta box.
		 *
		 * @since 1.0
		 * @access public
		 *
		 * @return void
		 */
		public function setup_meta_box() {
			add_meta_box( 'add-shortcode-section', __( 'Auto Category Shortcode', 'automatically-hierarchic-categories-in-menu' ), array( $this, 'meta_box' ), 'nav-menus', 'side', 'default' );
		}

		/**
		 * Enqueue our custom JS.
		 *
		 * @since 1.0
		 * @access public
		 *
		 * @param string $hook The current screen.
		 *
		 * @return void
		 */
		public function enqueue( $hook ) {

			// Don't enqueue if it isn't the menu editor.
			if ( 'nav-menus.php' !== $hook ) {
				return;
			}

			wp_enqueue_script( 'aau-ahcm-admin', AUTO_H_CATEGORY_MENU_URL . 'admin/js/auto-hierarchic-category-menu.min.js', array( 'nav-menu' ), AUTO_H_CATEGORY_MENU_RES, true );
		}

		/**
		 * An AJAX based workaround to save descriptions without using the
		 * custom object type.
		 *
		 * @since 1.0
		 * @access public
		 *
		 * @return void
		 */
		public function description_hack() {
			// Verify the nonce.
			$nonce = filter_input( INPUT_POST, 'description-nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
			if ( ! wp_verify_nonce( $nonce, 'aau-ahcm-description-nonce' ) ) {
				wp_die();
			}

			// Verify the user can manage nav menu items.
			if ( ! current_user_can( 'edit_theme_options' ) ) {
				wp_die();
			}

			// Get the menu item. We need this unfiltered, so using FILTER_UNSAFE_RAW.
			// phpcs:ignore WordPressVIPMinimum.Security.PHPFilterFunctions.RestrictedFilter
			$item = filter_input( INPUT_POST, 'menu-item', FILTER_UNSAFE_RAW, FILTER_REQUIRE_ARRAY );

			if (
				! is_array( $item ) ||
				! isset( $item['menu-item-object-id'], $item['menu-item-description'] ) ||
				! is_scalar( $item['menu-item-object-id'] ) ||
				! is_scalar( $item['menu-item-description'] )
			) {
				wp_die();
			}

			$object_id = absint( $item['menu-item-object-id'] );

			if ( 0 === $object_id ) {
				wp_die();
			}

			// Save the description in a transient. This is what we'll use in setup_item().
			set_transient( 'aau_ahcm_description_hack_' . $object_id, $item['menu-item-description'] );

			// Increment the object id, so it can be used by JS.
			$object_id = $this->new_object_id( $object_id );

			echo esc_js( $object_id );

			wp_die();
		}

		/**
		 * Allows shortcodes into the custom link URL field.
		 *
		 * @since 1.0
		 *
		 * @return void
		 */
		public function security_check() {
			if ( current_user_can( 'activate_plugins' ) ) {
				// Conditionally adding the function for database context for.
				add_filter( 'clean_url', array( $this, 'save_shortcode' ), 99, 3 );
				add_filter('plugin_row_meta', array($this, 'plugin_meta_links'), 10, 2);
			}
		}

		/**
		 * Ajax handler for add menu item request.
		 *
		 * This method is hijacked from WordPress default ajax_add_menu_item
		 * so need to be updated accordingly.
		 *
		 * @since 1.0
		 *
		 * @return void
		 */
		public function ajax_add_menu_item() {

			check_ajax_referer( 'add-menu_item', 'menu-settings-column-nonce' );

			if ( ! current_user_can( 'edit_theme_options' ) ) {
				wp_die( -1 );
			}

			require_once ABSPATH . 'wp-admin/includes/nav-menu.php';

			// For performance reasons, we omit some object properties from the checklist.
			// The following is a hacky way to restore them when adding non-custom items.
			$menu_items_data = array();
			// Get the menu item. We need this unfiltered, so using FILTER_UNSAFE_RAW.
			// phpcs:ignore WordPressVIPMinimum.Security.PHPFilterFunctions.RestrictedFilter
			$menu_item = filter_input( INPUT_POST, 'menu-item', FILTER_UNSAFE_RAW, FILTER_REQUIRE_ARRAY );
			if ( ! is_array( $menu_item ) ) {
				wp_die( 0 );
			}
			foreach ( $menu_item as $menu_item_data ) {
				if (
				! empty( $menu_item_data['menu-item-type'] ) &&
				'custom' !== $menu_item_data['menu-item-type'] &&
				'aau_ahcm' !== $menu_item_data['menu-item-type'] &&
				! empty( $menu_item_data['menu-item-object-id'] )
				) {
					$_object = null;
					switch ( $menu_item_data['menu-item-type'] ) {
						case 'post_type':
							$_object = get_post( $menu_item_data['menu-item-object-id'] );
							break;

						case 'taxonomy':
							$_object = get_term( $menu_item_data['menu-item-object-id'], $menu_item_data['menu-item-object'] );
							break;
					}

					if ( $_object && ! is_wp_error( $_object ) ) {
						$_menu_item = wp_setup_nav_menu_item( $_object );

						if ( $_menu_item ) {
							$menu_item_data['menu-item-description'] = $_menu_item->description;
						}
					}
				}

				$menu_items_data[] = $menu_item_data;
			}

			$item_ids = wp_save_nav_menu_items( 0, $menu_items_data );
			if ( is_wp_error( $item_ids ) ) {
				wp_die( 0 );
			}

			$menu_items = array();

			foreach ( (array) $item_ids as $menu_item_id ) {
				$menu_obj = get_post( $menu_item_id );
				if ( ! empty( $menu_obj->ID ) ) {
					$menu_obj        = wp_setup_nav_menu_item( $menu_obj );
					$menu_obj->label = $menu_obj->title; // don't show "(pending)" in ajax-added items.
					$menu_items[]    = $menu_obj;
				}
			}

			$menu = filter_input( INPUT_POST, 'menu', FILTER_SANITIZE_NUMBER_INT );
			/** This filter is documented in wp-admin/includes/nav-menu.php */
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			$walker_class_name = apply_filters( 'wp_edit_nav_menu_walker', 'Walker_Nav_Menu_Edit', $menu );

			if ( ! class_exists( $walker_class_name ) ) {
				wp_die( 0 );
			}

			if ( ! empty( $menu_items ) ) {
				$args = array(
					'after'       => '',
					'before'      => '',
					'link_after'  => '',
					'link_before' => '',
					'walker'      => new $walker_class_name(),
				);
				echo walk_nav_menu_tree( $menu_items, 0, (object) $args );
			}
			wp_die();
		}

		/**
		 * Method to allow saving of shortcodes in custom_link URL.
		 *
		 * @since 1.0
		 *
		 * @param string $url The processed URL for displaying/saving.
		 * @param string $orig_url The URL that was submitted, retreived.
		 * @param string $context Whether saving or displaying.
		 *
		 * @return string String containing the shortcode.
		 */
		public function save_shortcode( $url, $orig_url, $context ) {

			if ( 'db' === $context && $this->has_shortcode( $orig_url ) ) {
				return $orig_url;
			}
			return $url;
		}

		public function plugin_meta_links($links, $file){
			if ( $file === AUTO_H_CATEGORY_MENU_BASENAME ) {
				$support_link = '<a target="_blank" href="' . esc_url( $this->get_utm_link( AUTO_H_CATEGORY_MENU_SUPPORT_LINK . '#comments', 'plugins-list', 'ahcim', 'support-link' ) ) . '">' . __( 'Support', 'automatically-hierarchic-categories-in-menu' ) . '</a>';
				$rate_link = '<a target="_blank" href="https://wordpress.org/support/plugin/automatically-hierarchic-categories-in-menu/reviews/?filter=5#new-post">' . __('Rate','automatically-hierarchic-categories-in-menu').' &#9733;&#9733;&#9733;&#9733;&#9733;' . '</a>';
				$donate_link = '<a target="_blank" href="https://buymeacoffee.com/atakanau">&#10084; ' . __('Donate','automatically-hierarchic-categories-in-menu').'</a>';
				$links[] = $support_link;
				$links[] = $rate_link;
				$links[] = $donate_link;
			}
			return $links;
		}

		/**
		 * Gets a new object ID, given the current one
		 *
		 * @since 1.0
		 * @access public
		 *
		 * @param int $last_object_id The current/last object id.
		 *
		 * @return int Returns new object ID.
		 */
		public function new_object_id( $last_object_id ) {

			// make sure it's an integer.
			$object_id = (int) $last_object_id;

			// increment it.
			$object_id ++;

			// if object_id was 0 to start off with, make it 1.
			$object_id = ( $object_id < 1 ) ? 1 : $object_id;

			// save into the options table.
			update_option( 'aau_ahcm_last_object_id', $object_id );

			return $object_id;
		}

		/**
		 * Display our custom meta box.
		 *
		 * @since 1.0
		 * @access public
		 *
		 * @global int $_nav_menu_placeholder        A placeholder index for the menu item.
		 * @global int|string $nav_menu_selected_id  (id, name or slug) of the currently-selected menu.
		 *
		 * @return void
		 */
		public function meta_box() {
			global $_nav_menu_placeholder, $nav_menu_selected_id;

			$nav_menu_placeholder = 0 > $_nav_menu_placeholder ? $_nav_menu_placeholder - 1 : -1;

			$last_object_id = get_option( 'aau_ahcm_last_object_id', 0 );
			$object_id      = $this->new_object_id( $last_object_id );
			?>
			<div class="aau-ahcm-div" id="aau-ahcm-div">
				<input type="hidden" class="menu-item-db-id" name="menu-item[<?php echo esc_attr( $nav_menu_placeholder ); ?>][menu-item-db-id]" value="0" />
				<input type="hidden" class="menu-item-object-id" name="menu-item[<?php echo esc_attr( $nav_menu_placeholder ); ?>][menu-item-object-id]" value="<?php echo esc_attr( $object_id ); ?>" />
				<input type="hidden" class="menu-item-object" name="menu-item[<?php echo esc_attr( $nav_menu_placeholder ); ?>][menu-item-object]" value="aau_ahcm" />
				<input type="hidden" class="menu-item-type" name="menu-item[<?php echo esc_attr( $nav_menu_placeholder ); ?>][menu-item-type]" value="aau_ahcm" />
				<input type="hidden" id="aau-ahcm-description-nonce" value="<?php echo esc_attr( wp_create_nonce( 'aau-ahcm-description-nonce' ) ); ?>" />
				<p id="menu-item-title-wrap">
					<label for="aau-ahcm-title"><?php esc_html_e( 'Title', 'automatically-hierarchic-categories-in-menu' ); ?></label>
					<input id="aau-ahcm-title" name="menu-item[<?php echo esc_attr( $nav_menu_placeholder ); ?>][menu-item-title]" type="text" class="regular-text menu-item-textbox" title="<?php esc_attr_e( 'Title', 'automatically-hierarchic-categories-in-menu' ); ?>" style="width:100%" />
				</p>

				<label for="aau-ahcm-shortcode" class="category-tabs wp-tab-bar"><?php esc_html_e( 'Shortcode', 'automatically-hierarchic-categories-in-menu' ); ?> <a href="<?php echo esc_url( $this->get_utm_link( AUTO_H_CATEGORY_MENU_SUPPORT_LINK, 'nav-menus', 'ahcim', 'shortcode-help-icon' ) ); ?>"><small title="<?php esc_html_e( 'Read more on blog', 'automatically-hierarchic-categories-in-menu' ); ?>" class="dashicons dashicons-editor-help"></small></a></label>
				<p id="menu-item-shortcode-wrap">
					<textarea style="width:100%;" rows="9" id="aau-ahcm-shortcode" name="menu-item[<?php echo esc_attr( $nav_menu_placeholder ); ?>][menu-item-description]" class="code menu-item-textbox" title="<?php esc_attr_e( 'Shortcode here!', 'automatically-hierarchic-categories-in-menu' ); ?>"></textarea>
				</p>

				<p class="field-description description description-wide add-edit-menu-action">
					<span class="description">
						&bull; <?php esc_html_e( 'Type your shortcode with parameters, e.g.', 'automatically-hierarchic-categories-in-menu' ); ?>
						<br>
						<code>[autocategorymenu hide_empty="0"]</code>
						<br>
<?php $taxonomies = get_taxonomies();
if ( ! empty($taxonomies) ) : sort($taxonomies) ?>
						&bull; <?php esc_html_e( 'List of taxonomy registered in database: ', 'automatically-hierarchic-categories-in-menu' ); ?>
	<div id="taxonomy-list" class="taxonomylistdiv">
	<ul id="taxonomy-list-tabs" class="add-menu-item-tabs">
		<li>
			<a class="nav-tab-link" data-type="tabs-panel-taxonomy-list-show" href="#tabs-panel-taxonomy-list-show"><?php esc_html_e('Show','automatically-hierarchic-categories-in-menu');?></a>
		</li>
		<li class="tabs">
			<a class="nav-tab-link" data-type="tabs-panel-taxonomy-list-hide" href="#tabs-panel-taxonomy-list-hide"><?php esc_html_e('Hide','automatically-hierarchic-categories-in-menu');?></a>
		</li>
	</ul><!-- .taxonomy-list -->
	<div id="tabs-panel-taxonomy-list-show" class="tabs-panel tabs-panel-inactive tabs-panel-taxonomy-list-show" role="region" aria-label="<?php esc_attr_e('Show','automatically-hierarchic-categories-in-menu');?>" tabindex="0">
		<small>
		<p>
		<?php
		$lite_url = $this->get_utm_link( 'https://buymeacoffee.com/atakanau/ahc-lite-extension-v1-0-0', 'settings', 'ahcim', 'taxonomy-lite' );
		$pro_url = $this->get_utm_link( AUTO_H_CATEGORY_MENU_SUPPORT_LINK, 'settings', 'ahcim', 'taxonomy-pro' );
		foreach ( $taxonomies as $taxonomy ) {
			echo $taxonomy === 'category'
				? esc_html( $taxonomy . ' — ' . __( 'Default Data', 'automatically-hierarchic-categories-in-menu' ) )
				: sprintf(
					'%s — <a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
					esc_html( $taxonomy ),
					esc_url( $taxonomy === 'product_cat' ? $lite_url : $pro_url ),
					$taxonomy === 'product_cat' ? __( 'Lite', 'automatically-hierarchic-categories-in-menu' ) : __( 'Pro', 'automatically-hierarchic-categories-in-menu' )
				);
			echo '<br>';
		}
		?>
		</p>
		</small>
	</div><!-- /.tabs-panel -->
	<div id="tabs-panel-taxonomy-list-hide" class="tabs-panel-active tabs-panel-taxonomy-list-hide" role="region" aria-label="<?php esc_attr_e('Hide','automatically-hierarchic-categories-in-menu');?>" tabindex="0">
	</div><!-- /.tabs-panel -->
</div>
<?php endif; ?>

						<a href="<?php echo esc_url( $this->get_utm_link( AUTO_H_CATEGORY_MENU_SUPPORT_LINK, 'nav-menus', 'ahcim', 'read-more-link' ) ); ?>"><?php esc_html_e( 'Read more on blog', 'automatically-hierarchic-categories-in-menu' ); ?></a>
<?php if ( !$this->pro ) $this->get_box_qrcode(); ?>
					</span>
				</p>

				<p class="button-controls" style="display:block;">
					<span class="add-to-menu">
						<input type="submit" <?php wp_nav_menu_disabled_check( $nav_menu_selected_id ); ?> class="button-secondary submit-add-to-menu right" value="<?php esc_attr_e( 'Add to Menu', 'automatically-hierarchic-categories-in-menu' ); ?>" name="add-aau-ahcm-menu-item" id="submit-aau-ahcm" />
						<span class="spinner"></span>
					</span>
				</p>

<?php if ( $this->pro ): ?>
<?php  $this->get_box_qrcode() ?>
<?php endif; ?>

			</div>
			<?php
		}

		/**
		 * Displays a notice advising users to install the Lite Extension.
		 *
		 * @since 2.0.11
		 */
		public function aau_ahcm_display_lite_extension_notice() {
			// Only show to admins
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			// Check if the user has already dismissed it for the current version.
			$user_id           = get_current_user_id();
			$dismissed_version = get_user_meta( $user_id, 'aau_ahcm_dismissed_lite_notice', true );
			$current_version   = AUTO_H_CATEGORY_MENU_RES;

			if ( $dismissed_version && version_compare( $dismissed_version, $current_version, '>=' ) ) {
				return;
			}

			// Check if the helper plugin is already active
			if ( ! function_exists( 'is_plugin_active' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			if ( is_plugin_active( 'automatically-hierarchic-categories-lite/automatically-hierarchic-categories-lite.php' ) ||
				is_plugin_active( 'auto-hierarchic-category-menu-pro/auto-hierarchic-category-menu-pro.php' )
			) {
				return;
			}

			$download_url = $this->get_utm_link( 'https://buymeacoffee.com/atakanau/ahc-lite-extension-v1-0-0', 'admin-notice', 'ahcim', 'lite-extension-notice' );
			$nonce = wp_create_nonce( 'aau_ahcm_dismiss_lite_notice_nonce' );

			?>
			<div class="notice notice-info is-dismissible aau-ahcm-lite-notice" data-nonce="<?php echo esc_attr( $nonce ); ?>">
				<p>
					<?php
					printf(
						/* translators: %s: URL to download the Lite Extension */
						wp_kses_post( __( '<strong>Optional extension available:</strong> WooCommerce Product Category support is now available through the <a href="%s" target="_blank" rel="noopener noreferrer">Automatically Hierarchic Categories – Lite Extension</a>. Install it if you want to automatically include WooCommerce product categories in your menus.', 'automatically-hierarchic-categories-in-menu' ) ),
						esc_url( $download_url )
					);
					?>
				</p>
			</div>
			<script>
				document.addEventListener('DOMContentLoaded', function() {
					var notices = document.querySelectorAll('.aau-ahcm-lite-notice');
					notices.forEach(function(notice) {
						notice.addEventListener('click', function(event) {
							if (event.target.classList.contains('notice-dismiss')) {
								var nonce = notice.getAttribute('data-nonce');
								var data = new URLSearchParams();
								data.append('action', 'aau_ahcm_dismiss_lite_notice');
								data.append('_ajax_nonce', nonce);

								fetch(ajaxurl, {
									method: 'POST',
									body: data,
									headers: {
										'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
									}
								});
							}
						});
					});
				});
			</script>
			<?php
		}

		public function unsupported_v_notice() {
			$plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . AUTO_H_CATEGORY_MENU_BASENAME );
			$plugin_name = $plugin_data['Name'];
			?>
			<div class="notice notice-error">
				<p>
					<?php esc_html_e('This plugin is not compatible with your WordPress version, please update the plugin:', 'automatically-hierarchic-categories-in-menu'); ?>
					<b>"<?php echo esc_html( $plugin_name ); ?>"</b>
				</p>
			</div>
			<?php
		}

		/**
		 * AJAX handler for dismissing the Lite Extension notice.
		 *
		 * @since 2.0.11
		 */
		public function aau_ahcm_dismiss_lite_notice() {
			check_ajax_referer( 'aau_ahcm_dismiss_lite_notice_nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( 'Forbidden', 403 );
			}

			$user_id = get_current_user_id();
			update_user_meta( $user_id, 'aau_ahcm_dismissed_lite_notice', AUTO_H_CATEGORY_MENU_RES );

			wp_send_json_success();
		}

		private function get_utm_link( $base_url = '', $medium = '', $campaign = 'ahcim', $content = '' ) {
			if ( empty( $base_url ) ) {
				$base_url = get_site_url();
			}
			$source = preg_replace( '/^(https?:\/\/)/', '', get_site_url() );
			$query_args = array(
				'utm_source'   => $source,
				'utm_medium'   => $medium,
				'utm_campaign' => $campaign,
				'utm_content'  => $content,
			);
			return add_query_arg( $query_args, $base_url );
		}
		public function get_box_qrcode(){?><br/>
<!-- If you like the plugin, please make a donation, no cracking! -->
<a target="_blank" href="https://buymeacoffee.com/atakanau">
<img src="<?php echo esc_url( plugin_dir_url(__FILE__) . 'img/bmc_qr.svg' ); ?>" alt="buymeacoffee donate qr" style="width: 100%;">
<img src="https://media.giphy.com/media/o7RZbs4KAA6tvM4H6j/giphy.gif" alt="buymeacoffee donate link" style="width: 100%;background-color: black;">
</a>
<?php
		}

	}

}