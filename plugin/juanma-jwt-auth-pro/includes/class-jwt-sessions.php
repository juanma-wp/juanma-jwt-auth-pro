<?php
/**
 * Admin, profile, and REST controls for JWT refresh sessions.
 *
 * Revoking a session invalidates its refresh token. An access token that
 * was already issued stays valid until it expires, unless every session of
 * that user is revoked.
 *
 * @package JM_JWTAuthPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Session administration.
 */
class JuanMa_JWT_Sessions {

	/**
	 * Auth handler.
	 *
	 * @var JuanMa_JWT_Auth_Pro|null
	 */
	private static $auth = null;

	/**
	 * Register admin, profile, and password hooks.
	 *
	 * @param JuanMa_JWT_Auth_Pro $auth Auth handler.
	 */
	public static function register( JuanMa_JWT_Auth_Pro $auth ): void {
		self::$auth = $auth;
		add_action( 'admin_init', array( __CLASS__, 'handle_requests' ) );
		add_action( 'show_user_profile', array( __CLASS__, 'render_profile' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'render_profile' ) );
		add_action( 'wp_set_password', array( __CLASS__, 'revoke_on_password_change' ), 10, 2 );
	}

	/**
	 * REST routes for the current user and for administrators.
	 *
	 * @param JuanMa_JWT_Auth_Pro $auth Auth handler.
	 */
	public static function register_routes( JuanMa_JWT_Auth_Pro $auth ): void {
		self::$auth = $auth;

		register_rest_route(
			'jwt/v1',
			'/sessions',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'rest_list' ),
					'permission_callback' => array( __CLASS__, 'rest_logged_in' ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( __CLASS__, 'rest_revoke_all' ),
					'permission_callback' => array( __CLASS__, 'rest_logged_in' ),
				),
			)
		);

		register_rest_route(
			'jwt/v1',
			'/sessions/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( __CLASS__, 'rest_revoke_one' ),
				'permission_callback' => array( __CLASS__, 'rest_logged_in' ),
			)
		);
	}

	/**
	 * Settings tab.
	 */
	public static function render_screen(): void {
		if ( ! JuanMa_JWT_Session_Policy::can_open_screen() ) {
			wp_die( esc_html__( 'You do not have permission to manage JWT sessions.', 'juanma-jwt-auth-pro' ) );
		}

		self::render_help();
		$user_id = self::requested_user_filter();
		self::render_user_filter( $user_id );
		if ( null !== $user_id ) {
			self::render_revoke_all_form( $user_id );
		}
		self::render_table( $user_id );
	}

	/**
	 * Profile / user-edit section.
	 *
	 * @param WP_User $user Profile user.
	 */
	public static function render_profile( $user ): void {
		$owner_id = (int) $user->ID;
		if ( ! JuanMa_JWT_Session_Policy::can_list_user( get_current_user_id(), $owner_id ) ) {
			return;
		}

		echo '<h2>' . esc_html__( 'JWT sessions', 'juanma-jwt-auth-pro' ) . '</h2>';
		self::render_help();
		self::render_revoke_all_form( $owner_id );
		self::render_table( $owner_id );
	}

	/**
	 * Nonce-protected revoke requests from wp-admin.
	 */
	public static function handle_requests(): void {
		if ( ! is_admin() || null === self::$auth ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below.
		if ( isset( $_GET['jmjap_revoke_session'] ) ) {
			$session_id = absint( wp_unslash( $_GET['jmjap_revoke_session'] ) );
			check_admin_referer( 'jmjap_revoke_session_' . $session_id );
			self::revoke_one_for_actor( get_current_user_id(), $session_id );
			wp_safe_redirect( remove_query_arg( array( 'jmjap_revoke_session', '_wpnonce' ) ) );
			exit;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified below.
		if ( empty( $_POST['jmjap_session_action'] ) ) {
			return;
		}

		$action = sanitize_key( wp_unslash( $_POST['jmjap_session_action'] ) );
		if ( 'revoke_all' === $action ) {
			check_admin_referer( 'jmjap_revoke_all_sessions' );
			$owner_id = isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : 0;
			if ( ! JuanMa_JWT_Session_Policy::can_revoke( get_current_user_id(), $owner_id ) ) {
				wp_die( esc_html__( 'You do not have permission to revoke these sessions.', 'juanma-jwt-auth-pro' ) );
			}
			self::$auth->revoke_all_sessions( $owner_id );
		} elseif ( 'revoke' === $action ) {
			check_admin_referer( 'bulk-sessions' );
			$ids = isset( $_POST['session_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['session_ids'] ) ) : array();
			foreach ( $ids as $session_id ) {
				if ( $session_id > 0 ) {
					self::revoke_one_for_actor( get_current_user_id(), $session_id );
				}
			}
		} else {
			return;
		}

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Invalidate refresh sessions after a password change.
	 *
	 * @param string $password Unused new password.
	 * @param int    $user_id  User whose password changed.
	 */
	public static function revoke_on_password_change( $password, $user_id ): void {
		unset( $password );
		$user_id = (int) $user_id;
		$revoke  = apply_filters( 'juanma_jwt_auth_pro_revoke_sessions_on_password_change', true, $user_id );
		if ( ! $revoke || null === self::$auth || $user_id <= 0 ) {
			return;
		}
		self::$auth->revoke_all_sessions( $user_id );
	}

	/**
	 * REST routes require a logged-in user. Finer checks happen in the callback.
	 *
	 * @return bool
	 */
	public static function rest_logged_in(): bool {
		return is_user_logged_in();
	}

	/**
	 * List active sessions for the current user, or for everyone when allowed.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_list( WP_REST_Request $request ) {
		$actor_id = get_current_user_id();
		$user_arg = $request->get_param( 'user' );
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$per_page = (int) $request->get_param( 'per_page' );
		if ( $per_page <= 0 ) {
			$per_page = 20;
		}

		if ( null === $user_arg || '' === $user_arg ) {
			if ( JuanMa_JWT_Session_Policy::can_list_all( $actor_id ) ) {
				$result = self::$auth->list_active_sessions( $page, $per_page, null );
			} else {
				$result = self::$auth->list_active_sessions( $page, $per_page, $actor_id );
			}
		} else {
			$owner_id = (int) $user_arg;
			if ( ! JuanMa_JWT_Session_Policy::can_list_user( $actor_id, $owner_id ) ) {
				return new WP_Error( 'jwt_session_forbidden', 'You cannot list these sessions.', array( 'status' => 403 ) );
			}
			$result = self::$auth->list_active_sessions( $page, $per_page, $owner_id );
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Revoke one session when the caller owns it or can edit users.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_revoke_one( WP_REST_Request $request ) {
		$session_id = (int) $request->get_param( 'id' );
		$session    = self::$auth->find_session( $session_id );
		if ( ! is_array( $session ) || ! empty( $session['is_revoked'] ) ) {
			return new WP_Error( 'jwt_session_not_found', 'Session not found.', array( 'status' => 404 ) );
		}
		$owner_id = (int) $session['user_id'];
		if ( ! JuanMa_JWT_Session_Policy::can_revoke( get_current_user_id(), $owner_id ) ) {
			return new WP_Error( 'jwt_session_forbidden', 'You cannot revoke this session.', array( 'status' => 403 ) );
		}
		if ( ! self::$auth->revoke_active_session( $session_id, $owner_id ) ) {
			return new WP_Error( 'jwt_session_not_found', 'Session not found.', array( 'status' => 404 ) );
		}
		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Revoke every active session for the current user, or for another user when allowed.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_revoke_all( WP_REST_Request $request ) {
		$actor_id = get_current_user_id();
		$user_arg = $request->get_param( 'user' );
		$owner_id = ( null === $user_arg || '' === $user_arg ) ? $actor_id : (int) $user_arg;
		if ( ! JuanMa_JWT_Session_Policy::can_revoke( $actor_id, $owner_id ) ) {
			return new WP_Error( 'jwt_session_forbidden', 'You cannot revoke these sessions.', array( 'status' => 403 ) );
		}
		self::$auth->revoke_all_sessions( $owner_id );
		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Revoke one session after the capability check.
	 *
	 * @param int $actor_id   Actor.
	 * @param int $session_id Session id.
	 */
	private static function revoke_one_for_actor( int $actor_id, int $session_id ): void {
		$session = self::$auth->find_session( $session_id );
		if ( ! is_array( $session ) ) {
			wp_die( esc_html__( 'Session not found.', 'juanma-jwt-auth-pro' ) );
		}
		$owner_id = (int) $session['user_id'];
		if ( ! JuanMa_JWT_Session_Policy::can_revoke( $actor_id, $owner_id ) ) {
			wp_die( esc_html__( 'You do not have permission to revoke this session.', 'juanma-jwt-auth-pro' ) );
		}
		self::$auth->revoke_active_session( $session_id, $owner_id );
	}

	/**
	 * Help shown above every session list.
	 */
	private static function render_help(): void {
		echo '<p class="description">';
		echo esc_html__( 'Revoking a session invalidates its refresh token, so the next call to /jwt/v1/refresh returns 401. An access token that was already issued stays valid until it expires. Revoking every session of a user, or changing their password, also invalidates that user\'s access tokens at once. Last use is not recorded.', 'juanma-jwt-auth-pro' );
		echo '</p>';
	}

	/**
	 * User ID from the sessions filter, or null when the list is unfiltered.
	 *
	 * @return int|null
	 */
	private static function requested_user_filter(): ?int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter.
		if ( ! isset( $_GET['session_user'] ) || '' === $_GET['session_user'] ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$user_id = absint( wp_unslash( $_GET['session_user'] ) );
		return $user_id > 0 ? $user_id : null;
	}

	/**
	 * Filter the sessions table by user ID.
	 *
	 * @param int|null $user_id Current filter.
	 */
	private static function render_user_filter( ?int $user_id ): void {
		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="juanma-jwt-auth-pro" />';
		echo '<input type="hidden" name="tab" value="sessions" />';
		echo '<label for="jmjap-session-user">' . esc_html__( 'User ID', 'juanma-jwt-auth-pro' ) . '</label> ';
		printf(
			'<input id="jmjap-session-user" type="number" min="1" name="session_user" value="%s" /> ',
			esc_attr( null === $user_id ? '' : (string) $user_id )
		);
		submit_button( __( 'Filter', 'juanma-jwt-auth-pro' ), 'secondary', '', false );
		echo '</form>';
	}

	/**
	 * Button that revokes every session for one user.
	 *
	 * @param int $user_id Owner.
	 */
	private static function render_revoke_all_form( int $user_id ): void {
		if ( ! JuanMa_JWT_Session_Policy::can_revoke( get_current_user_id(), $user_id ) ) {
			return;
		}
		echo '<form method="post">';
		wp_nonce_field( 'jmjap_revoke_all_sessions' );
		echo '<input type="hidden" name="jmjap_session_action" value="revoke_all" />';
		echo '<input type="hidden" name="user_id" value="' . esc_attr( (string) $user_id ) . '" />';
		submit_button( __( 'Revoke all sessions for this user', 'juanma-jwt-auth-pro' ), 'delete', 'submit', false );
		echo '</form>';
	}

	/**
	 * Render the sessions list table.
	 *
	 * @param int|null $user_id Owner filter.
	 */
	private static function render_table( ?int $user_id ): void {
		require_once __DIR__ . '/class-jwt-sessions-list-table.php';
		$table = new JuanMa_JWT_Sessions_List_Table( self::$auth, $user_id );
		$table->prepare_items();
		echo '<form method="post">';
		wp_nonce_field( 'bulk-sessions' );
		echo '<input type="hidden" name="jmjap_session_action" value="revoke" />';
		$table->display();
		echo '</form>';
	}
}
