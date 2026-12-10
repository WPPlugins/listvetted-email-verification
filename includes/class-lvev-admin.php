<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LVEV_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_lvev_test', array( __CLASS__, 'test_connection' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_text' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LVEV_FILE ), function ( $links ) {
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=listvetted' ) ) . '">' . esc_html__( 'Settings', 'listvetted-email-verification' ) . '</a>' );
			return $links;
		} );
	}

	public static function privacy_text() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				'ListVetted Email Verification',
				wp_kses_post( '<p class="privacy-policy-tutorial">' . __( 'When a visitor enters an email address on a form you have enabled, the address is sent to the ListVetted service (listvetted.com) to check that it can receive mail. ListVetted\'s privacy policy is at https://listvetted.com/privacy-policy/. The plugin keeps a masked 30-day log and a salted hash of checked addresses on your site, and temporarily caches each verification result (without the address) to avoid repeat checks.', 'listvetted-email-verification' ) . '</p>' )
			);
		}
	}

	public static function menu() {
		add_options_page( 'ListVetted', 'ListVetted', 'manage_options', 'listvetted', array( __CLASS__, 'page' ) );
	}

	public static function register() {
		register_setting( 'lvev', LVEV_Core::OPT, array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) ) );
	}

	public static function sanitize( $in ) {
		$d   = LVEV_Core::defaults();
		$in  = (array) $in;
		$out = array();
		$out['api_key']          = isset( $in['api_key'] ) ? preg_replace( '/[^A-Za-z0-9_\-\.]/', '', (string) $in['api_key'] ) : '';
		foreach ( array( 'block_risky', 'block_unknown', 'block_disposable', 'block_role', 'block_free', 'skip_logged_in', 'log_enabled' ) as $k ) {
			$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
		}
		$out['timeout']          = min( 20, max( 2, (int) ( isset( $in['timeout'] ) ? $in['timeout'] : $d['timeout'] ) ) );
		$out['cache_days']       = min( 90, max( 1, (int) ( isset( $in['cache_days'] ) ? $in['cache_days'] : $d['cache_days'] ) ) );
		$out['rate_limit']       = min( 200, max( 1, (int) ( isset( $in['rate_limit'] ) ? $in['rate_limit'] : $d['rate_limit'] ) ) );
		$out['allow_domains']    = isset( $in['allow_domains'] ) ? sanitize_textarea_field( $in['allow_domains'] ) : '';
		$out['msg_invalid']      = isset( $in['msg_invalid'] ) ? sanitize_text_field( $in['msg_invalid'] ) : $d['msg_invalid'];
		$out['msg_blocked']      = isset( $in['msg_blocked'] ) ? sanitize_text_field( $in['msg_blocked'] ) : $d['msg_blocked'];
		$valid                   = array( 'registration', 'comments', 'woocommerce', 'cf7', 'wpforms' );
		$out['integrations']     = isset( $in['integrations'] ) ? array_values( array_intersect( $valid, (array) $in['integrations'] ) ) : array();
		delete_transient( 'lvev_no_credits' );
		delete_transient( 'lvev_bad_key' );
		return $out;
	}

	public static function test_connection() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'listvetted-email-verification' ) );
		}
		check_admin_referer( 'lvev_test' );
		$r = LVEV_Core::api( 'GET', '/v1/credits', null, 10 );
		if ( $r['ok'] && isset( $r['data']['credits'] ) ) {
			set_transient( 'lvev_test_result', array( 'ok' => true, 'credits' => (int) $r['data']['credits'] ), 60 );
		} else {
			set_transient( 'lvev_test_result', array( 'ok' => false, 'code' => $r['code'] ), 60 );
		}
		wp_safe_redirect( admin_url( 'options-general.php?page=listvetted' ) );
		exit;
	}

	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( get_transient( 'lvev_no_credits' ) ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'ListVetted: your account is out of credits. Forms keep working, but emails are not being verified. Add credits at app.listvetted.com to resume checks.', 'listvetted-email-verification' ) . '</p></div>';
		}
		if ( get_transient( 'lvev_bad_key' ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'ListVetted: the API key was rejected. Check it in Settings > ListVetted.', 'listvetted-email-verification' ) . '</p></div>';
		}
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s    = LVEV_Core::get();
		$name = LVEV_Core::OPT;
		$test = get_transient( 'lvev_test_result' );
		$ints = array(
			'registration' => __( 'WordPress registration', 'listvetted-email-verification' ),
			'comments'     => __( 'Comments', 'listvetted-email-verification' ),
			'woocommerce'  => __( 'WooCommerce checkout and registration', 'listvetted-email-verification' ),
			'cf7'          => __( 'Contact Form 7', 'listvetted-email-verification' ),
			'wpforms'      => __( 'WPForms', 'listvetted-email-verification' ),
		);
		echo '<div class="wrap"><h1>ListVetted Email Verification</h1>';
		if ( $test ) {
			if ( ! empty( $test['ok'] ) ) {
				/* translators: %d: number of credits */
				echo '<div class="notice notice-success"><p>' . esc_html( sprintf( __( 'Connected. Credits left: %d', 'listvetted-email-verification' ), $test['credits'] ) ) . '</p></div>';
			} else {
				echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Could not connect. Check your API key.', 'listvetted-email-verification' ) . '</p></div>';
			}
			delete_transient( 'lvev_test_result' );
		}
		echo '<p>' . wp_kses_post( __( 'Email addresses entered on the forms you enable below are sent to the ListVetted service (listvetted.com) for verification. See the <a href="https://listvetted.com/privacy-policy/" target="_blank" rel="noopener">privacy policy</a> and <a href="https://listvetted.com/terms/" target="_blank" rel="noopener">terms</a>. Get a free API key at <a href="https://app.listvetted.com/" target="_blank" rel="noopener">app.listvetted.com</a>.', 'listvetted-email-verification' ) ) . '</p>';
		echo '<form method="post" action="options.php">';
		settings_fields( 'lvev' );
		echo '<table class="form-table" role="presentation">';

		echo '<tr><th><label for="lvev_key">' . esc_html__( 'API key', 'listvetted-email-verification' ) . '</label></th><td><input type="password" id="lvev_key" class="regular-text" autocomplete="off" name="' . esc_attr( $name ) . '[api_key]" value="' . esc_attr( $s['api_key'] ) . '"></td></tr>';

		echo '<tr><th>' . esc_html__( 'Check emails on', 'listvetted-email-verification' ) . '</th><td>';
		foreach ( $ints as $k => $label ) {
			echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '[integrations][]" value="' . esc_attr( $k ) . '"' . checked( in_array( $k, (array) $s['integrations'], true ), true, false ) . '> ' . esc_html( $label ) . '</label><br>';
		}
		echo '</td></tr>';

		echo '<tr><th>' . esc_html__( 'Always block', 'listvetted-email-verification' ) . '</th><td>' . esc_html__( 'Invalid addresses (no such mailbox, bad domain, typos).', 'listvetted-email-verification' ) . '</td></tr>';

		$blocks = array(
			'block_disposable' => __( 'Disposable (throwaway) addresses', 'listvetted-email-verification' ),
			'block_risky'      => __( 'Risky addresses (catch-all or unconfirmed)', 'listvetted-email-verification' ),
			'block_unknown'    => __( 'Unknown results (the mail server did not answer)', 'listvetted-email-verification' ),
			'block_role'       => __( 'Role addresses such as info@ and sales@', 'listvetted-email-verification' ),
			'block_free'       => __( 'Free providers such as Gmail and Outlook', 'listvetted-email-verification' ),
		);
		echo '<tr><th>' . esc_html__( 'Also block', 'listvetted-email-verification' ) . '</th><td>';
		foreach ( $blocks as $k => $label ) {
			echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '[' . esc_attr( $k ) . ']" value="1"' . checked( ! empty( $s[ $k ] ), true, false ) . '> ' . esc_html( $label ) . '</label><br>';
		}
		echo '</td></tr>';

		echo '<tr><th>' . esc_html__( 'Allowlist', 'listvetted-email-verification' ) . '</th><td><textarea name="' . esc_attr( $name ) . '[allow_domains]" rows="3" cols="50" placeholder="example.com, boss@example.org">' . esc_textarea( $s['allow_domains'] ) . '</textarea><p class="description">' . esc_html__( 'Domains or addresses that are never checked.', 'listvetted-email-verification' ) . '</p></td></tr>';

		echo '<tr><th>' . esc_html__( 'Visitors', 'listvetted-email-verification' ) . '</th><td><label><input type="checkbox" name="' . esc_attr( $name ) . '[skip_logged_in]" value="1"' . checked( ! empty( $s['skip_logged_in'] ), true, false ) . '> ' . esc_html__( 'Skip checks for logged-in users', 'listvetted-email-verification' ) . '</label></td></tr>';

		echo '<tr><th>' . esc_html__( 'Timeout (seconds)', 'listvetted-email-verification' ) . '</th><td><input type="number" min="2" max="20" name="' . esc_attr( $name ) . '[timeout]" value="' . esc_attr( $s['timeout'] ) . '"><p class="description">' . esc_html__( 'If the service takes longer, the address is accepted so real visitors are never blocked.', 'listvetted-email-verification' ) . '</p></td></tr>';

		echo '<tr><th>' . esc_html__( 'Remember results (days)', 'listvetted-email-verification' ) . '</th><td><input type="number" min="1" max="90" name="' . esc_attr( $name ) . '[cache_days]" value="' . esc_attr( $s['cache_days'] ) . '"><p class="description">' . esc_html__( 'The same address is not checked (or charged) again within this time.', 'listvetted-email-verification' ) . '</p></td></tr>';

		echo '<tr><th>' . esc_html__( 'Bot protection', 'listvetted-email-verification' ) . '</th><td><input type="number" min="1" max="200" name="' . esc_attr( $name ) . '[rate_limit]" value="' . esc_attr( $s['rate_limit'] ) . '"> ' . esc_html__( 'checks per visitor per 10 minutes', 'listvetted-email-verification' ) . '<p class="description">' . esc_html__( 'Stops spam bots from using up your credits.', 'listvetted-email-verification' ) . '</p></td></tr>';

		echo '<tr><th>' . esc_html__( 'Messages', 'listvetted-email-verification' ) . '</th><td><input type="text" class="large-text" name="' . esc_attr( $name ) . '[msg_invalid]" value="' . esc_attr( $s['msg_invalid'] ) . '"><br><input type="text" class="large-text" name="' . esc_attr( $name ) . '[msg_blocked]" value="' . esc_attr( $s['msg_blocked'] ) . '"><p class="description">' . esc_html__( 'First: shown for invalid addresses. Second: shown for addresses blocked by the rules above.', 'listvetted-email-verification' ) . '</p></td></tr>';

		echo '<tr><th>' . esc_html__( 'Log', 'listvetted-email-verification' ) . '</th><td><label><input type="checkbox" name="' . esc_attr( $name ) . '[log_enabled]" value="1"' . checked( ! empty( $s['log_enabled'] ), true, false ) . '> ' . esc_html__( 'Keep a 30-day log (addresses are masked)', 'listvetted-email-verification' ) . '</label></td></tr>';

		echo '</table>';
		submit_button();
		echo '</form>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="lvev_test">';
		wp_nonce_field( 'lvev_test' );
		submit_button( __( 'Test connection and show credits', 'listvetted-email-verification' ), 'secondary' );
		echo '</form>';

		self::log_table();
		echo '</div>';
	}

	private static function log_table() {
		global $wpdb;
		$table = esc_sql( LVEV_Core::table() );
		$rows  = $wpdb->get_results( "SELECT created, email_mask, source, status, outcome FROM `{$table}` ORDER BY id DESC LIMIT 50" ); // phpcs:ignore WordPress.DB
		echo '<h2>' . esc_html__( 'Recent checks', 'listvetted-email-verification' ) . '</h2>';
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'Nothing yet.', 'listvetted-email-verification' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Time (UTC)', 'listvetted-email-verification' ) . '</th><th>' . esc_html__( 'Address', 'listvetted-email-verification' ) . '</th><th>' . esc_html__( 'Source', 'listvetted-email-verification' ) . '</th><th>' . esc_html__( 'Result', 'listvetted-email-verification' ) . '</th><th>' . esc_html__( 'Outcome', 'listvetted-email-verification' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr><td>' . esc_html( $r->created ) . '</td><td>' . esc_html( $r->email_mask ) . '</td><td>' . esc_html( $r->source ) . '</td><td>' . esc_html( $r->status ) . '</td><td>' . esc_html( $r->outcome ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
