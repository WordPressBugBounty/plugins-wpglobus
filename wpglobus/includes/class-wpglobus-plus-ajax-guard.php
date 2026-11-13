<?php
/**
 * File: class-wpglobus-plus-ajax-guard.php
 *
 * @package WPGlobus
 * @since   3.0.7
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Permission check for the WPGlobus Plus AJAX requests, done by WPGlobus itself.
 *
 * WPGlobus Plus up to 7.0.x does not check who sends its AJAX requests: any logged-in user could change Plus
 * settings, post slugs and per-language statuses. WPGlobus Plus 7.1.0 checks this itself (with a nonce);
 * this guard protects the sites that have not updated Plus yet, and stays as a second line after they have.
 *
 * Runs on `admin_init` of admin-ajax.php - before the `wp_ajax_*` handlers - and stops the request with
 * HTTP 403 unless the user has the capability the action needs. A nonce cannot be required here: old Plus
 * versions do not send one.
 *
 * @since 3.0.7
 */
class WPGlobus_Plus_Ajax_Guard {

	/**
	 * Plus AJAX action => capability. 'edit_post' is checked on the post the request names.
	 *
	 * @var string[]
	 */
	const ACTIONS = array(
		'WPGlobusPlus_process_ajax'               => 'manage_options',
		'WPGlobusPlus_Taxonomies_process_ajax'    => 'manage_options',
		'WPGlobusPlus_Menu_Settings_process_ajax' => 'edit_theme_options',
		'WPGlobusPlus_Publish_process_ajax'       => 'edit_post',
		'WPGlobusPlus_Slug_process_ajax'          => 'edit_post',
		'WPGlobusPlus_Acf_process_ajax'           => 'edit_post',
	);

	/**
	 * Hook.
	 */
	public static function init() {
		if ( wp_doing_ajax() ) {
			add_action( 'admin_init', array( __CLASS__, 'check' ), 1 );
		}
	}

	/**
	 * The AJAX action of this request.
	 *
	 * @return string
	 */
	protected static function action() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$action = isset( $_REQUEST['action'] ) ? wp_unslash( $_REQUEST['action'] ) : '';

		return is_string( $action ) ? $action : '';
	}

	/**
	 * The post ID the request is about (`order[post_id]` or `order[postID]`; `order` may be a JSON string).
	 *
	 * @return int
	 */
	protected static function post_id() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$order = isset( $_POST['order'] ) ? wp_unslash( $_POST['order'] ) : array();
		if ( is_string( $order ) ) {
			$decoded = json_decode( $order, true );
			$order   = is_array( $decoded ) ? $decoded : array();
		}
		if ( ! is_array( $order ) ) {
			return 0;
		}
		foreach ( array( 'post_id', 'postID' ) as $key ) {
			if ( isset( $order[ $key ] ) && is_scalar( $order[ $key ] ) ) {
				return absint( $order[ $key ] );
			}
		}

		return 0;
	}

	/**
	 * Stop a Plus AJAX request the user is not allowed to make.
	 */
	public static function check() {
		$action = self::action();
		if ( ! isset( self::ACTIONS[ $action ] ) ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			// Plus registers no handlers for logged-out users: WordPress already refuses these requests.
			return;
		}

		$capability = self::ACTIONS[ $action ];
		if ( 'edit_post' === $capability ) {
			$post_id = self::post_id();
			$allowed = $post_id && current_user_can( 'edit_post', $post_id );
		} else {
			$allowed = current_user_can( $capability );
		}

		if ( ! $allowed ) {
			wp_send_json(
				array(
					'result'  => 'error',
					'message' => 'Sorry, you are not allowed to change WPGlobus Plus data.',
				),
				403
			);
		}
	}
}

WPGlobus_Plus_Ajax_Guard::init();

# --- EOF
