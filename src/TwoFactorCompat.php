<?php
/**
 * Compatibility with the WP 2FA plugin's API login block.
 *
 * @package gn-mcp-bridge
 * @since   1.9.0
 */

namespace GN\McpBridge;

/**
 * Lets an Application Password reach the gn-mcp endpoint for a 2FA-enrolled user.
 *
 * WP 2FA rejects every REST/XML-RPC login of a user enrolled in two-factor
 * authentication ("Error: API login for user disabled."), Application Passwords
 * included, unless `two_factor_user_api_login_enable` returns true. This class
 * returns true only when both hold for the current request:
 *
 * - an Application Password of that user was verified by core (flag set on
 *   `wp_authenticate_application_password_errors` at priority 9, before WP 2FA's
 *   own check at 10; a plain password never fires that action);
 * - the REST route being served is in the `gn-mcp` namespace.
 *
 * Every other REST route and XML-RPC keep WP 2FA's block. WP 2FA's own
 * locked-account check runs before this filter and still applies, as do the
 * endpoint's transport capability and each ability's capability.
 *
 * The official Two-Factor plugin already allows Application Passwords by
 * default (same filter, true default for app-password logins); this filter keeps
 * an existing true, so it changes nothing there.
 *
 * @since 1.9.0
 */
class TwoFactorCompat {

	/**
	 * REST namespace served by this plugin.
	 *
	 * @since 1.9.0
	 * @var string
	 */
	const REST_NAMESPACE = 'gn-mcp';

	/**
	 * ID of the user whose Application Password was verified in this request.
	 *
	 * @since 1.9.0
	 * @var int|null
	 */
	private static $app_password_user_id = null;

	/**
	 * Hooks the compatibility layer.
	 *
	 * @since 1.9.0
	 * @return void
	 */
	public static function register() {
		add_action( 'wp_authenticate_application_password_errors', array( __CLASS__, 'mark_application_password' ), 9, 2 );
		add_filter( 'two_factor_user_api_login_enable', array( __CLASS__, 'filter_api_login' ), 10, 2 );
	}

	/**
	 * Records that core verified an Application Password for this user.
	 *
	 * Core fires this action only after the password hash matched. Skipped when
	 * an earlier callback already rejected the password.
	 *
	 * @since 1.9.0
	 * @param \WP_Error $errors Errors raised so far for this application password.
	 * @param \WP_User  $user   User the application password belongs to.
	 * @return void
	 */
	public static function mark_application_password( $errors, $user ) {
		if ( $errors instanceof \WP_Error && $errors->has_errors() ) {
			return;
		}

		if ( is_object( $user ) && isset( $user->ID ) ) {
			self::$app_password_user_id = (int) $user->ID;
		}
	}

	/**
	 * Allows the API login when the request is an Application Password call to gn-mcp.
	 *
	 * @since 1.9.0
	 * @param bool $enabled Whether API login is enabled for the user.
	 * @param int  $user_id User ID.
	 * @return bool
	 */
	public static function filter_api_login( $enabled, $user_id ) {
		if ( $enabled ) {
			return true;
		}

		return self::should_allow(
			self::$app_password_user_id,
			(int) $user_id,
			self::current_rest_route()
		);
	}

	/**
	 * Decides whether to open the gate, from the request facts.
	 *
	 * @since 1.9.0
	 * @param int|null    $app_password_user_id User whose application password was verified, or null.
	 * @param int         $user_id              User WP 2FA is checking.
	 * @param string|null $rest_route           REST route being served, or null outside REST.
	 * @return bool
	 */
	public static function should_allow( $app_password_user_id, $user_id, $rest_route ) {
		if ( null === $app_password_user_id || $app_password_user_id !== $user_id ) {
			return false;
		}

		if ( ! self::is_gn_mcp_route( $rest_route ) ) {
			return false;
		}

		/**
		 * Filters whether a 2FA-enrolled user's Application Password may log in to the gn-mcp endpoint.
		 *
		 * Return false to keep WP 2FA's API login block on the gn-mcp endpoint too.
		 *
		 *     add_filter( 'gn_mcp_bridge_allow_2fa_api_login', '__return_false' );
		 *
		 * @since 1.9.0
		 * @param bool $allowed Default true.
		 * @param int  $user_id User ID.
		 */
		return (bool) apply_filters( 'gn_mcp_bridge_allow_2fa_api_login', true, $user_id );
	}

	/**
	 * Whether a REST route belongs to the gn-mcp namespace.
	 *
	 * Matches `/gn-mcp` and `/gn-mcp/...`, case-insensitively like the REST
	 * server's own route matching; never `/gn-mcp-other/...`.
	 *
	 * @since 1.9.0
	 * @param string|null $rest_route REST route, e.g. `/gn-mcp/mcp`.
	 * @return bool
	 */
	public static function is_gn_mcp_route( $rest_route ) {
		if ( ! is_string( $rest_route ) || '' === $rest_route ) {
			return false;
		}

		$route  = '/' . ltrim( strtolower( $rest_route ), '/' );
		$prefix = '/' . self::REST_NAMESPACE;

		return $route === $prefix || 0 === strpos( $route, $prefix . '/' );
	}

	/**
	 * REST route the REST server is about to serve, or null outside a REST request.
	 *
	 * Read from the parsed query vars, the exact value `rest_api_loaded()` passes
	 * to the server: a `rest_route` GET parameter overrides the pretty permalink
	 * there, so `REQUEST_URI` alone could be spoofed.
	 *
	 * @since 1.9.0
	 * @return string|null
	 */
	private static function current_rest_route() {
		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
			return null;
		}

		if ( ! isset( $GLOBALS['wp'] ) || ! is_object( $GLOBALS['wp'] ) || empty( $GLOBALS['wp']->query_vars['rest_route'] ) ) {
			return null;
		}

		// A `rest_route[]=` query string makes it an array: not a route we serve.
		$route = $GLOBALS['wp']->query_vars['rest_route'];

		return is_string( $route ) ? $route : null;
	}
}
