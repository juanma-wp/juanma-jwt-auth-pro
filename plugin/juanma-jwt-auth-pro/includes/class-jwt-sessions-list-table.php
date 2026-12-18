<?php
/**
 * Admin list of active JWT refresh sessions.
 *
 * @package JM_JWTAuthPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Paginated table of refresh-token sessions.
 */
class JuanMa_JWT_Sessions_List_Table extends WP_List_Table {

	/**
	 * Auth handler.
	 *
	 * @var JuanMa_JWT_Auth_Pro
	 */
	private $auth;

	/**
	 * Optional owner filter.
	 *
	 * @var int|null
	 */
	private $user_id;

	/**
	 * Store the auth handler and optional user filter.
	 *
	 * @param JuanMa_JWT_Auth_Pro $auth    Auth handler.
	 * @param int|null            $user_id Owner filter.
	 */
	public function __construct( JuanMa_JWT_Auth_Pro $auth, ?int $user_id ) {
		parent::__construct(
			array(
				'singular' => 'session',
				'plural'   => 'sessions',
				'ajax'     => false,
			)
		);
		$this->auth    = $auth;
		$this->user_id = $user_id;
	}

	/**
	 * Column headings.
	 *
	 * @return array<string, string>
	 */
	public function get_columns(): array {
		return array(
			'cb'          => '<input type="checkbox" />',
			'user'        => __( 'User', 'juanma-jwt-auth-pro' ),
			'created'     => __( 'Created', 'juanma-jwt-auth-pro' ),
			'last_used'   => __( 'Last used', 'juanma-jwt-auth-pro' ),
			'expires'     => __( 'Expires', 'juanma-jwt-auth-pro' ),
			'ip'          => __( 'IP', 'juanma-jwt-auth-pro' ),
			'user_agent'  => __( 'User agent', 'juanma-jwt-auth-pro' ),
			'auth_method' => __( 'Sign-in', 'juanma-jwt-auth-pro' ),
		);
	}

	/**
	 * Bulk revoke action.
	 *
	 * @return array<string, string>
	 */
	protected function get_bulk_actions(): array {
		return array(
			'revoke' => __( 'Revoke', 'juanma-jwt-auth-pro' ),
		);
	}

	/**
	 * Checkbox column.
	 *
	 * @param array<string, mixed> $item Row.
	 */
	protected function column_cb( $item ): string {
		return sprintf( '<input type="checkbox" name="session_ids[]" value="%d" />', (int) $item['id'] );
	}

	/**
	 * User column with a revoke link.
	 *
	 * @param array<string, mixed> $item Row.
	 */
	protected function column_user( $item ): string {
		$user = get_userdata( (int) $item['user_id'] );
		$name = $user ? $user->user_login : ( '#' . (int) $item['user_id'] );
		$url  = wp_nonce_url(
			add_query_arg(
				array(
					'page'                 => 'juanma-jwt-auth-pro',
					'tab'                  => 'sessions',
					'jmjap_revoke_session' => (int) $item['id'],
				),
				admin_url( 'options-general.php' )
			),
			'jmjap_revoke_session_' . (int) $item['id']
		);

		$actions = array(
			'revoke' => '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Revoke', 'juanma-jwt-auth-pro' ) . '</a>',
		);

		return esc_html( $name ) . $this->row_actions( $actions );
	}

	/**
	 * Default column output.
	 *
	 * @param array<string, mixed> $item        Row.
	 * @param string               $column_name Column.
	 */
	protected function column_default( $item, $column_name ): string {
		switch ( $column_name ) {
			case 'created':
				return esc_html( self::format_time( (int) ( $item['created_at'] ?? 0 ) ) );
			case 'last_used':
				return esc_html__( 'Not recorded', 'juanma-jwt-auth-pro' );
			case 'expires':
				return esc_html( self::format_time( (int) ( $item['expires_at'] ?? 0 ) ) );
			case 'ip':
				return esc_html( (string) ( $item['ip_address'] ?? '' ) );
			case 'user_agent':
				return esc_html( (string) ( $item['user_agent'] ?? '' ) );
			case 'auth_method':
				return esc_html( self::format_auth_method( $item ) );
			default:
				return '';
		}
	}

	/**
	 * Load the current page.
	 */
	public function prepare_items(): void {
		$per_page = 20;
		$page     = $this->get_pagenum();
		$result   = $this->auth->list_active_sessions( $page, $per_page, $this->user_id );
		$items    = isset( $result['items'] ) && is_array( $result['items'] ) ? $result['items'] : array();
		$total    = isset( $result['total'] ) ? (int) $result['total'] : 0;

		$this->items = $items;
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), array() );
	}

	/**
	 * Password, passkey, or email-code label for a session row.
	 *
	 * @param array<string, mixed> $item Row.
	 * @return string
	 */
	private static function format_auth_method( array $item ): string {
		$method = isset( $item['auth_method'] ) ? (string) $item['auth_method'] : '';
		if ( 'passkey' === $method ) {
			$passkey_id = isset( $item['passkey_id'] ) ? (int) $item['passkey_id'] : 0;
			return $passkey_id > 0 ? 'passkey #' . $passkey_id : 'passkey';
		}
		if ( 'password' === $method ) {
			return 'password';
		}
		if ( 'email_otp' === $method ) {
			return 'email code';
		}
		return '';
	}

	/**
	 * Format a stored unix timestamp.
	 *
	 * @param int $timestamp Unix time.
	 */
	private static function format_time( int $timestamp ): string {
		if ( $timestamp <= 0 ) {
			return '';
		}
		if ( function_exists( 'wp_date' ) ) {
			return wp_date( 'Y-m-d H:i', $timestamp );
		}
		return gmdate( 'Y-m-d H:i', $timestamp );
	}
}
