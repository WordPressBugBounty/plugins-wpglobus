<?php
/**
 * File: class-tivwp-updater
 *
 * @package TIVWP_Updater
 */

/**
 * This is to avoid the PHPStorm warning about multiple Updater classes in the project.
 * Had to place it file-wide because otherwise PHPCS complains about improper class comment.
 *
 * @noinspection RedundantSuppression
 * @noinspection PhpUndefinedClassInspection
 */

/**
 * Class TIVWP_Updater
 */
class TIVWP_Updater {

	/**
	 * Array key where response errors are stored.
	 *
	 * @var string
	 */
	const KEY_ERROR = 'error';

	/**
	 * Array key where additional response info is stored.
	 *
	 * @var string
	 */
	const KEY_ADDITIONAL_INFO = 'additional info';

	/**
	 * Active status.
	 *
	 * @var string
	 */
	const STATUS_ACTIVE = 'active';

	/**
	 * Inactive status.
	 *
	 * @var string
	 */
	const STATUS_INACTIVE = 'inactive';

	/**
	 * Variables that can be passed to the Constructor via `$args`.
	 *
	 * @var string[]
	 */
	const CONSTRUCTOR_VARS = 'plugin_file,product_id,url_product';

	/**
	 * Variables that need to be saved and restored from Options.
	 *
	 * @var string[]
	 */
	const PERSISTENT_VARS = 'status,notifications,instance,licence_key,email';

	/**
	 * Current status.
	 *
	 * @var string
	 */
	protected $status = self::STATUS_INACTIVE;

	/**
	 * Array of notification messages.
	 *
	 * @var string[]
	 */
	protected $notifications = array();

	/**
	 * The loader's __FILE__ must be passed to Constructor.
	 *
	 * @var string
	 */
	protected $plugin_file = '';

	/**
	 * The Product ID - must be passed to Constructor.
	 *
	 * @var string
	 */
	protected $product_id = '';

	/**
	 * The URL of the Product - must be passed to Constructor.
	 *
	 * @var string
	 */
	protected $url_product = '';

	/**
	 * The License Key - filled in the form.
	 *
	 * @var string
	 */
	protected $licence_key = '';

	/**
	 * The Email used to purchase the License - filled in the form.
	 *
	 * @var string
	 */
	protected $email = '';

	/**
	 * The Instance - generated on activation.
	 *
	 * @var string
	 */
	protected $instance = '';

	/**
	 * Plugin name - generated from `$plugin_file`.
	 *
	 * @var string
	 */
	protected $plugin_name = '';

	/**
	 * Plugin slug - generated from `$plugin_file`.
	 *
	 * @var string
	 */
	protected $slug = '';

	/**
	 * Getter for `slug`.
	 *
	 * @return string
	 */
	public function getSlug() {
		return $this->slug;
	}

	/**
	 * The current domain name.
	 *
	 * @var string
	 */
	protected $platform = '';

	/**
	 * TIVWP_Updater constructor.
	 *
	 * @param array $args To initialize class variables.
	 */
	public function __construct( array $args = array() ) {

		$this->initialize_class_variables( $args );

		/**
		 * Safety hooks run always - also when the updater is off for a version-controlled folder,
		 * because WP's own auto-update / bulk update could still overwrite it.
		 *
		 * @since 1.1.0
		 */
		$this->set_safety_hooks();

		// Note: these settings are for a specific plugin, so cannot do it at the loader.
		$ok_to_run = true;

		// Continue only if there is no version control folder.
		if ( is_dir( dirname( $this->plugin_file ) . '/.git' ) ) {
			$ok_to_run = false;
		}

		/**
		 * Override the $ok_to_run value.
		 *
		 * @param bool          $ok_to_run The value.
		 * @param TIVWP_Updater $this      The Updater class instance.
		 *
		 * @example
		 *    <code>
		 *    add_filter( 'tivwp-updater-ok-to-run', '__return_true' );
		 *    </code>
		 */
		$ok_to_run = apply_filters( 'tivwp_updater_ok_to_run', $ok_to_run, $this );

		if ( $ok_to_run ) {
			$this->set_hooks();
		}

	}

	/**
	 * Set the class variables with the values passed to the Constructor.
	 *
	 * @param array $args To initialize class variables.
	 */
	protected function initialize_class_variables( array $args ) {
		foreach ( explode( ',', self::CONSTRUCTOR_VARS ) as $var_name ) {
			if ( isset( $args[ $var_name ] ) ) {
				/* @noinspection PhpVariableVariableInspection */
				$this->$var_name = $args[ $var_name ];
			}
		}

		// Slug and Name are generated from the Loader file.
		// Assuming that the loader file ends with `.php`.
		if ( $this->plugin_file ) {
			$this->slug        = str_replace( '.php', '', basename( $this->plugin_file ) );
			$this->plugin_name = basename( dirname( $this->plugin_file ) ) . '/' . $this->slug . '.php';
		}

		// Domain name where the plugin instance is installed. No scheme.
		$this->platform = str_ireplace( array( 'http://', 'https://' ), '', home_url() );

	}

	/**
	 * Setup filters and actions.
	 */
	protected function set_hooks() {

		// Tell WP where to check for plugin updates.
		add_filter(
			'pre_set_site_transient_update_plugins',
			array(
				$this,
				'filter__pre_set_site_transient_update_plugins',
			)
		);

		// Tell WP where to get the plugin information for the update details popup.
		add_filter( 'plugins_api', array( $this, 'filter__plugins_api' ), 10, 3 );

		add_action( 'init', array( $this, 'action__init' ) );

		add_action( 'shutdown', array( $this, 'action__shutdown' ) );

		// Renewal text in the "update available" row when there is no download package.
		add_action(
			'in_plugin_update_message-' . $this->plugin_name,
			array( $this, 'action__in_plugin_update_message' ),
			10,
			2
		);

	}

	/**
	 * Hooks that protect the plugin folder. Registered even when the updater does not run.
	 *
	 * @since 1.1.0
	 */
	protected function set_safety_hooks() {

		// No auto-updates: hide the "Enable auto-updates" link and refuse auto-updates.
		add_filter( 'plugin_auto_update_setting_html', array( $this, 'filter__plugin_auto_update_setting_html' ), 10, 2 );
		add_filter( 'auto_update_plugin', array( $this, 'filter__auto_update_plugin' ), PHP_INT_MAX, 2 );

		// Never install over a version-controlled working copy or a linked folder.
		add_filter( 'upgrader_pre_install', array( $this, 'filter__upgrader_pre_install' ), 10, 2 );
	}

	/**
	 * Hide the "Enable auto-updates" link for this plugin.
	 *
	 * @since 1.1.0
	 *
	 * @param string $html        The HTML of the plugin's auto-update column content.
	 * @param string $plugin_file Path to the plugin file relative to the plugins directory.
	 *
	 * @return string
	 */
	public function filter__plugin_auto_update_setting_html( $html, $plugin_file ) {
		return $plugin_file === $this->plugin_name ? '' : $html;
	}

	/**
	 * Never auto-update this plugin, even if the site turned auto-updates on before.
	 *
	 * @since 1.1.0
	 *
	 * @param bool|null $update Whether to update.
	 * @param object    $item   The update offer.
	 *
	 * @return bool|null
	 */
	public function filter__auto_update_plugin( $update, $item ) {
		if ( is_object( $item ) && isset( $item->plugin ) && $item->plugin === $this->plugin_name ) {
			return false;
		}

		return $update;
	}

	/**
	 * Refuse to install over a version-controlled working copy or a junction / symlink.
	 * WP deletes the plugin folder before unpacking the new version: that would wipe `.git`
	 * and uncommitted work, or, through a link, the files of the link's target.
	 *
	 * @since 1.1.0
	 *
	 * @param bool|WP_Error $response   Installation response.
	 * @param array         $hook_extra Extra arguments passed to hooked filters.
	 *
	 * @return bool|WP_Error
	 */
	public function filter__upgrader_pre_install( $response, $hook_extra ) {
		if ( is_wp_error( $response ) || empty( $hook_extra['plugin'] ) || $hook_extra['plugin'] !== $this->plugin_name ) {
			return $response;
		}

		$folder = WP_PLUGIN_DIR . '/' . dirname( $this->plugin_name );

		if ( is_dir( $folder . '/.git' ) ) {
			return new WP_Error(
				'tivwp_updater_vcs_folder',
				__( 'This plugin folder is a version-controlled working copy. Update it with your version control system.', 'tivwp-updater' )
			);
		}

		if ( self::is_linked_folder( $folder ) ) {
			return new WP_Error(
				'tivwp_updater_linked_folder',
				__( 'This plugin folder is a link to another location. Update it at the link target.', 'tivwp-updater' )
			);
		}

		return $response;
	}

	/**
	 * Is the last component of the path a symlink or a Windows junction?
	 * PHP's `is_link()` does not see junctions on Windows, so compare real paths:
	 * the folder's real path differs from its parent's real path + the folder name.
	 *
	 * @since 1.1.0
	 *
	 * @param string $folder The folder.
	 *
	 * @return bool
	 */
	protected static function is_linked_folder( $folder ) {
		if ( is_link( $folder ) ) {
			return true;
		}

		$real        = realpath( $folder );
		$real_parent = realpath( dirname( $folder ) );
		if ( false === $real || false === $real_parent ) {
			return false;
		}

		$normalize = array( '\\' => '/' );
		$expected  = strtr( $real_parent, $normalize ) . '/' . basename( $folder );

		return 0 !== strcasecmp( strtr( $real, $normalize ), $expected );
	}

	/**
	 * The update offer for this plugin in the `update_plugins` transient, if any.
	 *
	 * @since 1.1.0
	 *
	 * @return object|null
	 */
	protected function get_update_offer() {
		$transient = get_site_transient( 'update_plugins' );
		if ( is_object( $transient ) && isset( $transient->response[ $this->plugin_name ] ) ) {
			return (object) $transient->response[ $this->plugin_name ];
		}

		return null;
	}

	/**
	 * Is there an update WP can install with one click (licensed: the server sent a package)?
	 *
	 * @since 1.1.0
	 *
	 * @return bool
	 */
	protected function is_one_click_update_available() {
		$offer = $this->get_update_offer();

		return $offer && ! empty( $offer->package );
	}

	/**
	 * Text after WP's "There is a new version..." in the plugin row.
	 * Without a package WP says "Automatic update is unavailable for this plugin."
	 * Add why and where to renew. Also print the server's upgrade notice, if any.
	 *
	 * @since 1.1.0
	 *
	 * @param array  $plugin_data Plugin data.
	 * @param object $response    The update offer.
	 */
	public function action__in_plugin_update_message( $plugin_data, $response ) {
		$response = (object) $response;

		if ( empty( $response->package ) ) {
			echo ' <strong>' . esc_html__( 'A current subscription is required for updates.', 'tivwp-updater' ) . '</strong> ';
			echo '<a href="' . esc_url( $this->url_product ) . '">' . esc_html__( 'Purchase or renew here.', 'tivwp-updater' ) . '</a>';
		}

		if ( ! empty( $response->upgrade_notice ) ) {
			echo '<br>' . wp_kses_post( (string) $response->upgrade_notice );
		}
	}

	/**
	 * Hooked constructor.
	 */
	public function action__init() {
		foreach ( explode( ',', self::PERSISTENT_VARS ) as $key ) {
			$this->var_load( $key );
		}

		$this->maybe_generate_instance();

		$this->process_admin_requests();

		/**
		 * This action will display the License Management Form after the plugin row.
		 *
		 * @see action__after_plugin_row for when the form is hidden.
		 */
		add_action( 'after_plugin_row', array( $this, 'action__after_plugin_row' ) );

	}

	/**
	 * Hooked destructor.
	 */
	public function action__shutdown() {
		foreach ( explode( ',', self::PERSISTENT_VARS ) as $key ) {
			$this->var_save( $key );
		}
	}

	/**
	 * Save a class variable to the Options.
	 *
	 * @param string $key The variable name.
	 */
	protected function var_save( $key ) {
		/* @noinspection PhpVariableVariableInspection */
		if ( ! isset( $this->$key ) ) {
			return;
		}
		/* @noinspection PhpVariableVariableInspection */
		if ( $this->$key ) {
			/* @noinspection PhpVariableVariableInspection */
			update_option( $this->slug . '_' . $key, $this->$key, false );
		} elseif ( 'notifications' === $key ) {
			/**
			 * Cleared notifications must be saved too, or the old message is loaded again
			 * on the next page and stays forever.
			 *
			 * @since 1.1.0
			 */
			update_option( $this->slug . '_' . $key, array(), false );
		}

		/** DO NOT DO IT. This may delete options on "fatal" errors' shutdown.
		 * <code>
		 * else {
		 *  delete_option( $this->slug . '_' . $key );
		 *  }
		 * </code>
		 */
	}

	/**
	 * Load a class variable from the Options.
	 *
	 * @param string $key The variable name.
	 */
	protected function var_load( $key ) {
		/* @noinspection PhpVariableVariableInspection */
		if ( ! isset( $this->$key ) ) {
			return;
		}
		$stored_value = get_option( $this->slug . '_' . $key, null );
		if ( null !== $stored_value ) {
			/* @noinspection PhpVariableVariableInspection */
			$this->$key = $stored_value;
		} elseif ( 'email' === $key ) {
			$this->email = get_option( 'admin_email', '' );
		}
	}

	/**
	 * Show the input for the licence key - only if the update is not available.
	 *
	 * @param string $plugin_file Path to the plugin file, relative to the plugins directory.
	 */
	public function action__after_plugin_row( $plugin_file ) {
		if ( strtolower( basename( dirname( $plugin_file ) ) ) !== strtolower( $this->slug ) ) {
			return;
		}

		/**
		 * Hide the form only when WP offers a one-click update (licensed: the server sent a package).
		 * If we show the form next to WP's "Update now" row, then the AJAX and the "updating"
		 * spinning icon won't work, and the upgrade will process in the background not informing
		 * the user about the results.
		 * Without a package ("Automatic update is unavailable") the form must stay: that is
		 * where a lapsed customer re-activates after renewing.
		 *
		 * @since 1.1.0 Before, the form was hidden whenever there was any update offer.
		 */
		if ( $this->is_one_click_update_available() ) {
			return;
		}

		/**
		 * Locally "active", but the server sent an update without a package: the license has
		 * expired or was removed on the server since the last check. Ask once, so the form does not
		 * say "Active" next to "Automatic update is unavailable". The new status is saved, so this
		 * does not repeat on every page.
		 *
		 * @since 1.1.0
		 */
		if ( self::STATUS_ACTIVE === $this->status && $this->get_update_offer() ) {
			$this->try_to_get_status();
		}

		include dirname( __FILE__ ) . '/includes/license-management-form.php';
	}

	/**
	 * Get status from the Licensing server.
	 *
	 * @return array The response array.
	 */
	public function get_status() {
		return $this->get_server_response( $this->url_status() );
	}

	/**
	 * Send the "activate" request to the Licensing server.
	 *
	 * @return array The response array.
	 */
	public function activate() {
		return $this->get_server_response( $this->url_activation() );
	}

	/**
	 * Send the "deactivate" request to the Licensing server.
	 *
	 * @return array The response array.
	 */
	public function deactivate() {
		return $this->get_server_response( $this->url_deactivation() );
	}

	/**
	 * Check for updates against the Licensing server.
	 * The server will respond with a data structure matching WP's transient
	 * and tell whether an upgrade is available and how to get it.
	 *
	 * @see set_site_transient
	 *
	 * @param mixed $transient The value of site transient.
	 *
	 * @return mixed $transient Updated value of site transient.
	 */
	public function filter__pre_set_site_transient_update_plugins( $transient ) {

		/**
		 * Ask the server even without a license key: it answers with the new version and an
		 * empty package, so WP shows "update available" and our renewal text, without a download.
		 * Requires a numeric product ID (a product NAME is resolved only through the key).
		 *
		 * @since 1.1.0 Before, the check needed a license key and an email.
		 */
		if ( empty( $transient->checked[ $this->plugin_name ] ) ) {
			// Not our business.
			return $transient;
		}

		$current_version = (string) $transient->checked[ $this->plugin_name ];

		$request_parameters = array(
			'request' => 'pluginupdatecheck',
			'slug'    => $this->slug,
			'version' => $current_version,
		);

		$response = $this->get_upgrade_api_response( $request_parameters );

		if (
			isset( $response->new_version )
			&& version_compare( (string) $response->new_version, $current_version, '>' )
		) {
			$transient->response[ $this->plugin_name ] = $response;
		}

		return $transient;

	}

	/**
	 * Call the Licensing server to get the information about plugin.
	 * The response will have all the info expected by WP to show in the "details" popup.
	 *
	 * @param bool|stdClass|array $result The result object or array. Default false.
	 * @param string              $action The type of information being requested from the Plugin Install API.
	 * @param stdClass            $args   Plugin API arguments.
	 *
	 * @return stdClass|bool $response or boolean false
	 */
	public function filter__plugins_api( $result, $action, $args ) {

		if ( empty( $action ) || 'plugin_information' !== $action ) {
			return $result;
		}

		if ( empty( $args->slug ) || $args->slug !== $this->slug ) {
			// Not our business.
			return $result;
		}

		$transient = get_site_transient( 'update_plugins' );

		if ( empty( $transient->checked[ $this->plugin_name ] ) ) {
			return $result;
		}

		$current_version = (string) $transient->checked[ $this->plugin_name ];

		$request_parameters = array(
			'request'          => 'plugininformation',
			'version'          => $current_version,
			'software_version' => $current_version,
		);

		$response = $this->get_upgrade_api_response( $request_parameters );

		// If everything is okay return the $response.
		if ( isset( $response->sections ) ) {

			foreach ( (array) $response->sections as $section_name => $section_content ) {
				if ( ! $response->sections[ $section_name ] ) {
					// Remove empty sections.
					unset( $response->sections[ $section_name ] );
				} else {
					// Filter each section. Each section is a WP page, so their content should
					// go through `the_content` filter.
					// Use case: multilingual pages made with WPGlobus.
					$response->sections[ $section_name ] =
						apply_filters( 'the_content', $section_content );
				}
			}
			/**
			 * Example of how to set banners.
			 *
			 * <code>
			 * if ( ! isset( $response->banners ) ) {
			 *  $response->banners['low'] =
			 *   $response->banners['high'] = '//woothemess3.s3.amazonaws.com/wp-updater-api/official-wc-extension-1544.png';
			 *   }
			 * </code>
			 */

			// If after the cleanup, there are no sections left, show at least something.
			if ( ! count( $response->sections ) ) {
				$response->sections['other_notes'] =
					'<p>' .
					esc_html__(
						'Please visit the plugin page for more information',
						'tivwp-updater'
					) . ':</p><p><a href="' . $this->url_product . '">' .
					$this->url_product . '</a></p>';
			}

			add_action( 'admin_footer', array( $this, 'fix_info_sections_style' ) );

			$result = $response;
		}

		return $result;

	}

	/**
	 * Fix CSS for the plugin information popup.
	 *
	 * It's displayed in IFRAME, so we cannot add the rules to our general CSS and
	 * have to hook to the `admin_footer` instead.
	 *
	 * Fix 1.
	 * In `list-tables.css`:
	 * <code>
	 * .plugin-install-php h2 {
	 *  clear: both;
	 * }
	 * </code>
	 * forces the H2 line jumping down, after the `.fyi` section at the right.
	 *
	 * Fix 2.
	 * Images must not go wider than their container.
	 */
	public function fix_info_sections_style() {
		echo '<style id="tivwp-updater-fix-info-css">';
		include __DIR__ . '/assets/css/fix-info-sections.css';
		echo '</style>';
	}

	/**
	 * Send the API Upgrade request to the Licensing server.
	 *
	 * @param array $request_parameters The request parameters.
	 *
	 * @return stdClass The response.
	 */
	protected function get_upgrade_api_response( array $request_parameters ) {
		/**
		 * Without a license pair, send no email, no key and no instance:
		 * - the email defaults to the site admin's address, which must not go to the licensing
		 *   server unless the user entered it;
		 * - with an instance but no key, the server takes the "activated" path and then fails on
		 *   the missing key, instead of answering the anonymous update check.
		 *
		 * @since 1.1.0
		 */
		$has_license = $this->is_license_pair_filled_in();

		$request_parameters = array_merge(
			array(
				'activation_email' => $has_license ? $this->email : '',
				'api_key'          => $has_license ? $this->licence_key : '',
				'domain'           => $this->platform,
				'instance'         => $has_license ? $this->instance : '',
				'plugin_name'      => $this->plugin_name,
				'product_id'       => $this->product_id,
			),
			$request_parameters
		);

		$url = add_query_arg( 'wc-api', 'upgrade-api', $this->url_product ) . '&' . http_build_query( $request_parameters, '', '&' );

		$result = wp_safe_remote_get( esc_url_raw( $url ) );

		/**
		 * If error, emulate response and show error message.
		 */
		if (
			is_wp_error( $result )
			|| ( 200 !== (int) wp_remote_retrieve_response_code( $result ) )
		) {

			$error_message = '<h3>' . esc_html( $this->connection_error_message() ) . '</h3>';

			/* @noinspection NotOptimalIfConditionsInspection */
			if ( is_wp_error( $result ) ) {
				/**
				 * We are here if there was a "hard" error
				 * (eq no connection to the server).
				 */
				$error_messages = $result->get_error_messages();
				if ( count( $error_messages ) ) {
					$error_message .= '<p>' . implode( '</p><p>', $error_messages ) . '</p>';
				}
			} elseif ( isset(
				$result['response']['code'],
				$result['response']['message']
			)
			) {
				/**
				 * This is a case of 404 or other "soft" errors.
				 */
				$error_message .= $result['response']['code'] . ' - ' . $result['response']['message'];
			}

			$response_object           = new stdClass();
			$response_object->name     = $this->product_id;
			$response_object->slug     = $this->slug;
			$response_object->homepage = $this->url_product;
			$response_object->sections = array(
				'other_notes' => $error_message,
			);

			return $response_object;
		}

		/**
		 * This is the "OK" place. Still need to make sure we've got a serialized object.
		 */

		$response_body = wp_remote_retrieve_body( $result );
		if ( is_serialized( $response_body ) ) {

			$response_object = maybe_unserialize( $response_body );

			if ( is_object( $response_object ) ) {
				/**
				 * Patches for the WC API Manager's response.
				 * ------------------------------------------
				 */

				/**
				 * WC API Manager returns empty string.
				 */
				$response_object->homepage = $this->url_product;

				/**
				 * WC API Manager returns the {folder}/{loader}.
				 * WP wants the folder only to show the `update_available` status.
				 *
				 * @see install_plugin_install_status for the algorithm.
				 */
				$response_object->slug = $this->slug;

				return $response_object;
			}
		}

		/**
		 * And this is an "impossible" case. WP will show a default error message.
		 */
		return new stdClass();
	}

	/**
	 * Helper method to build the URL for the `am-software-api` Licensing server requests.
	 *
	 * @param array $args Request parameters.
	 *
	 * @return string The response.
	 */
	protected function build_url( array $args ) {
		$args = array_merge(
			array(
				'product_id'  => $this->product_id,
				'instance'    => $this->instance,
				'email'       => $this->email,
				'licence_key' => $this->licence_key,
				'platform'    => $this->platform,
			),
			$args
		);

		$url = add_query_arg( 'wc-api', 'am-software-api', $this->url_product ) . '&' . http_build_query( $args, '', '&' );

		if ( class_exists( 'TIVWP_Debug_Bar' ) ) {
			TIVWP_Debug_Bar::print_link( $url );
		}

		return esc_url_raw( $url );
	}

	/**
	 * Helper method to build the "status" request URL.
	 *
	 * @return string The URL.
	 */
	protected function url_status() {
		return $this->build_url( array( 'request' => 'status' ) );
	}

	/**
	 * Helper method to build the "activation" request URL.
	 *
	 * @return string The URL.
	 */
	protected function url_activation() {
		return $this->build_url( array( 'request' => 'activation' ) );
	}

	/**
	 * Helper method to build the "deactivation" request URL.
	 *
	 * @return string The URL.
	 */
	protected function url_deactivation() {
		return $this->build_url( array( 'request' => 'deactivation' ) );
	}

	/**
	 * Send the `am-software-api` Licensing server requests.
	 *
	 * @param string $url Remote URL to access.
	 *
	 * @return array Response from the server.
	 */
	protected function get_server_response( $url ) {

		if ( ! $this->is_license_pair_filled_in() ) {
			$response_body = wp_json_encode(
				array(
					self::KEY_ERROR =>
						__( 'License / email is empty or invalid.', 'tivwp-updater' ),
				)
			);

		} else {
			$result = wp_safe_remote_get( $url, array( 'sslverify' => false ) );
			if ( is_wp_error( $result ) ) {

				$error_message = '';

				$error_messages = $result->get_error_messages();
				if ( count( $error_messages ) ) {
					$error_message = implode( '; ', $error_messages );
				}

				$response_body = wp_json_encode(
					array(
						self::KEY_ERROR => implode(
							' ',
							array(
								$this->connection_error_message(),
								$error_message,
							)
						),
					)
				);

			} elseif ( 200 !== (int) wp_remote_retrieve_response_code( $result ) ) {

				$response_body = wp_json_encode(
					array(
						self::KEY_ERROR => implode(
							' ',
							array(
								$this->connection_error_message(),
								$result['response']['code'] . ' - '
								. $result['response']['message'],
							)
						),
					)
				);
			} else {
				$response_body = wp_remote_retrieve_body( $result );
			}
		}

		/**
		 * The JSON_OBJECT_AS_ARRAY constant exists since PHP 5.4
		 *
		 * @noinspection PhpComposerExtensionStubsInspection
		 */
		return json_decode( $response_body, true );
	}

	/**
	 * "Could not connect" message that names the server, so a site's network admin knows which
	 * connection to check (firewall, proxy, DNS). Taken from the product URL, e.g. https://wpglobus.com.
	 *
	 * @since 1.1.0 Before: "Licensing server connection error."
	 *
	 * @return string
	 */
	protected function connection_error_message() {
		$scheme = wp_parse_url( $this->url_product, PHP_URL_SCHEME );
		$host   = wp_parse_url( $this->url_product, PHP_URL_HOST );

		if ( ! $host ) {
			return __( 'Licensing server connection error.', 'tivwp-updater' );
		}

		return sprintf(
			/* translators: %s: licensing server address, e.g. https://example.com */
			__( 'Could not connect to the licensing server %s.', 'tivwp-updater' ),
			( $scheme ? $scheme : 'https' ) . '://' . $host
		);
	}

	/**
	 * Generate a new instance if not set yet.
	 */
	protected function maybe_generate_instance() {
		if ( ! $this->instance ) {
			$this->instance = substr( sha1( site_url() . (string) wp_rand( 100, 999 ) ), 0, 12 );

			/**
			 * If a new instance has been generated, we must update the state.
			 * Updating must be hooked, and not run here, when we are called from
			 * the Constructor.
			 */
			$this->reset_state();
			add_action( 'admin_init', array( $this, 'update_state' ) );
		}
	}

	/**
	 * Process the "License Form" submission.
	 *
	 * @todo nonce.
	 */
	protected function process_admin_requests() {
		// @codingStandardsIgnoreStart
		if ( empty( $_POST ) ) {
			return;
		}
		$form_data = $_POST;
		// @codingStandardsIgnoreEnd

		/**
		 * 1. Get the form input values and update the class variables.
		 */

		$key = 'licence_key';
		$_sk = $this->slug . '_' . $key;
		if ( isset( $form_data[ $_sk ] ) && is_string( $form_data[ $_sk ] ) ) {
			/* @noinspection PhpVariableVariableInspection */
			$this->$key = $form_data[ $_sk ];
		}

		$key = 'email';
		$_sk = $this->slug . '_' . $key;
		if ( isset( $form_data[ $_sk ] ) && is_email( $form_data[ $_sk ] ) ) {
			/* @noinspection PhpVariableVariableInspection */
			$this->$key = $form_data[ $_sk ];
		}

		/**
		 * 2. Do some action, depending on which button was pressed.
		 */

		$key = 'action';
		$_sk = $this->slug . '_' . $key;

		// A button was pressed, but the key or the email is missing: say so instead of staying silent.
		if ( isset( $form_data[ $_sk ] ) && ! ( $this->licence_key && $this->email ) ) {
			$this->notifications_set( __( 'License / email is empty or invalid.', 'tivwp-updater' ) );

			return;
		}

		if ( $this->licence_key && $this->email && isset( $form_data[ $_sk ] ) ) {
			if ( 'activate' === $form_data[ $_sk ] ) {
				$this->try_to_activate();
				$this->update_state();
			} elseif ( 'deactivate' === $form_data[ $_sk ] ) {
				$this->try_to_deactivate();
				$this->update_state();
			} elseif ( 'status' === $form_data[ $_sk ] ) {
				$this->try_to_get_status();
			}
		}

	}

	/**
	 * Reset the state: clear notification and the transient.
	 */
	protected function reset_state() {
		$this->notification_clear_all();
		delete_site_transient( 'update_plugins' );
	}

	/**
	 * Public wrapper to use in callbacks.
	 */
	public function update_state() {
		$this->try_to_get_status();
	}

	/**
	 * Set notifications to a new value(s), cleaning all existing.
	 *
	 * @param string|string[] $message Message or array of messages.
	 */
	protected function notifications_set( $message = '' ) {
		$this->notifications = (array) $message;
	}

	/**
	 * Add a message to the array of notifications.
	 *
	 * @param string $message The message.
	 */
	protected function notification_add( $message ) {
		$this->notifications[] = $message;
	}

	/**
	 * Clear all notification messages.
	 */
	protected function notification_clear_all() {
		$this->notifications = array();
	}

	/**
	 * Try to activate and update status.
	 */
	protected function try_to_activate() {
		$this->reset_state();
		$result = $this->activate();
		if ( ! empty( $result[ self::KEY_ERROR ] ) ) {
			$this->notification_add( $result[ self::KEY_ERROR ] );
		} elseif ( isset( $result['activated'] ) && $result['activated'] ) {
			$this->status = self::STATUS_ACTIVE;
			$this->notification_add( $result['message'] );
		}
	}

	/**
	 * Try to deactivate and update status.
	 */
	protected function try_to_deactivate() {
		$this->reset_state();
		$result = $this->deactivate();
		if ( ! empty( $result[ self::KEY_ERROR ] ) ) {
			$this->notification_add( $result[ self::KEY_ERROR ] );
			if ( ! empty( $result[ self::KEY_ADDITIONAL_INFO ] ) ) {
				$this->notification_add( $result[ self::KEY_ADDITIONAL_INFO ] );
			}
			/**
			 * If the server returns status "inactive" then we assume that the
			 * combination "instance-key-email" is not in the database.
			 * In that case, let's set the local status as inactive.
			 * Otherwise, all fields are disabled and the user is "stuck".
			 *
			 * @since 1.0.7
			 */
			if ( isset( $result['activated'] ) && self::STATUS_INACTIVE === $result['activated'] ) {
				$this->status = self::STATUS_INACTIVE;
			}
		} elseif ( isset( $result['deactivated'] ) && $result['deactivated'] ) {
			$this->status = self::STATUS_INACTIVE;
			if ( ! empty( $result['activations_remaining'] ) ) {
				$this->notification_add( $result['activations_remaining'] );
			}
		}
	}

	/**
	 * Get status from the Licensing server and update the class variables.
	 */
	protected function try_to_get_status() {

		$result = $this->get_status();
		if ( ! empty( $result[ self::KEY_ERROR ] ) ) {
			$this->status = self::STATUS_INACTIVE;
			$this->notifications_set( $result[ self::KEY_ERROR ] );
		} elseif ( ! empty( $result['status_check'] ) ) {
			$this->status = $result['status_check'];
			// Always replace the message, so an old error never outlives a successful check.
			$this->notifications_set( self::activations_message( $result ) );
		} else {
			$this->notifications_set( __( 'Unexpected response from the licensing server.', 'tivwp-updater' ) );
		}
	}

	/**
	 * Activations text from a `status` response, old and new server formats.
	 * - API Manager < 2.0: top-level `activations_remaining` is a sentence.
	 * - API Manager 3.x: counts in `data`; top-level `remaining` is a number.
	 *
	 * @since 1.1.0
	 *
	 * @param array $result The decoded response.
	 *
	 * @return string
	 */
	protected static function activations_message( array $result ) {
		$data = ( isset( $result['data'] ) && is_array( $result['data'] ) ) ? $result['data'] : array();

		if ( ! empty( $data['unlimited_activations'] ) ) {
			return __( 'Unlimited activations.', 'tivwp-updater' );
		}

		if ( isset( $data['activations_remaining'], $data['total_activations_purchased'] ) ) {
			return sprintf(
				/* translators: 1: activations remaining, 2: activations purchased. */
				__( '%1$s out of %2$s activations remaining', 'tivwp-updater' ),
				(int) $data['activations_remaining'],
				(int) $data['total_activations_purchased']
			);
		}

		if ( ! empty( $result['activations_remaining'] ) && ! is_numeric( $result['activations_remaining'] ) ) {
			return (string) $result['activations_remaining'];
		}

		if ( isset( $result['remaining'] ) ) {
			return sprintf(
				/* translators: %s: activations remaining. */
				__( 'Activations remaining: %s', 'tivwp-updater' ),
				(int) $result['remaining']
			);
		}

		return self::STATUS_ACTIVE === $result['status_check']
			? __( 'The license is active.', 'tivwp-updater' )
			: __( 'The license is not active.', 'tivwp-updater' );
	}

	/**
	 * Check if Licence Key and Email are filled in.
	 *
	 * @return bool True if both are not empty.
	 */
	protected function is_license_pair_filled_in() {
		return ( $this->licence_key && $this->email );
	}
}
