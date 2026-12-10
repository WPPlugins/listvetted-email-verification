<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bulk-verify existing WordPress users through the ListVetted lists API.
 * Results are stored as user meta; nothing is ever deleted automatically.
 */
class LVEV_Clean {

	const JOB    = 'lvev_clean_job';
	const META   = 'lvev_email_status';
	const MAX    = 10000;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_lvev_clean_start', array( __CLASS__, 'start' ) );
		add_action( 'admin_post_lvev_clean_import', array( __CLASS__, 'import' ) );
		add_action( 'admin_post_lvev_clean_reset', array( __CLASS__, 'reset' ) );
		add_filter( 'manage_users_columns', array( __CLASS__, 'column' ) );
		add_filter( 'manage_users_custom_column', array( __CLASS__, 'column_value' ), 10, 3 );
		add_action( 'pre_get_users', array( __CLASS__, 'filter_users' ) );
		add_filter( 'views_users', array( __CLASS__, 'views' ) );
	}

	public static function menu() {
		add_users_page( 'Verify users', 'Verify emails', 'list_users', 'listvetted-users', array( __CLASS__, 'page' ) );
	}

	private static function back( $notice = '' ) {
		$url = admin_url( 'users.php?page=listvetted-users' );
		if ( $notice ) {
			$url = add_query_arg( 'lvev_notice', $notice, $url );
		}
		wp_safe_redirect( $url );
		exit;
	}

	private static function guard( $nonce ) {
		if ( ! current_user_can( 'list_users' ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'listvetted-email-verification' ) );
		}
		check_admin_referer( $nonce );
	}

	/** Addresses of users not yet checked, de-duplicated. */
	private static function pending_emails() {
		$ids = get_users( array(
			'fields'       => array( 'user_email' ),
			'meta_key'     => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_compare' => 'NOT EXISTS',
			'number'       => self::MAX * 2,
		) );
		$seen = array();
		foreach ( $ids as $u ) {
			$e = strtolower( trim( $u->user_email ) );
			if ( is_email( $e ) ) {
				$seen[ $e ] = true;
			}
		}
		return array_slice( array_keys( $seen ), 0, self::MAX );
	}

	public static function start() {
		self::guard( 'lvev_clean_start' );
		if ( get_option( self::JOB ) ) {
			self::back( 'busy' );
		}
		$emails = self::pending_emails();
		if ( ! $emails ) {
			self::back( 'none' );
		}
		$r = LVEV_Core::api( 'POST', '/v1/lists', array(
			'name'   => 'WordPress users ' . gmdate( 'Y-m-d H:i' ),
			'emails' => $emails,
		), 60 );
		if ( ! $r['ok'] || empty( $r['data']['id'] ) ) {
			self::back( 402 === $r['code'] ? 'credits' : ( 401 === $r['code'] ? 'key' : 'fail' ) );
		}
		update_option( self::JOB, array(
			'id'      => (int) $r['data']['id'],
			'total'   => (int) $r['data']['total'],
			'charged' => (int) $r['data']['charged'],
			'started' => time(),
		), false );
		self::back( 'started' );
	}

	public static function import() {
		self::guard( 'lvev_clean_import' );
		$job = get_option( self::JOB );
		if ( ! $job ) {
			self::back();
		}
		$r = LVEV_Core::api( 'GET', '/v1/lists/' . (int) $job['id'] . '/results', null, 60 );
		if ( ! $r['ok'] || ! isset( $r['data']['results'] ) ) {
			self::back( 'notready' );
		}
		$map = array();
		foreach ( (array) $r['data']['results'] as $row ) {
			if ( ! empty( $row['email'] ) && ! empty( $row['status'] ) ) {
				$map[ strtolower( $row['email'] ) ] = sanitize_key( $row['status'] );
			}
		}
		$users = get_users( array( 'fields' => array( 'ID', 'user_email' ), 'number' => -1 ) );
		foreach ( $users as $u ) {
			$e = strtolower( trim( $u->user_email ) );
			if ( isset( $map[ $e ] ) && 'unknown' !== $map[ $e ] ) {
				update_user_meta( $u->ID, self::META, $map[ $e ] );
			}
		}
		delete_option( self::JOB );
		self::back( 'imported' );
	}

	public static function reset() {
		self::guard( 'lvev_clean_reset' );
		delete_option( self::JOB );
		self::back();
	}

	/* ---------- Users list ---------- */

	public static function column( $cols ) {
		$cols['lvev'] = __( 'Email check', 'listvetted-email-verification' );
		return $cols;
	}

	public static function column_value( $out, $col, $user_id ) {
		if ( 'lvev' !== $col ) {
			return $out;
		}
		$s = get_user_meta( $user_id, self::META, true );
		return $s ? esc_html( ucfirst( $s ) ) : '&mdash;';
	}

	public static function filter_users( $q ) {
		if ( ! is_admin() || empty( $_GET['lvev_status'] ) || ! current_user_can( 'list_users' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$st = sanitize_key( wp_unslash( $_GET['lvev_status'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( in_array( $st, array( 'valid', 'risky', 'invalid' ), true ) ) {
			$q->set( 'meta_key', self::META ); // phpcs:ignore WordPress.DB.SlowDBQuery
			$q->set( 'meta_value', $st ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
	}

	public static function views( $views ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_value AS s, COUNT(*) AS n FROM {$wpdb->usermeta} WHERE meta_key = %s GROUP BY meta_value", self::META ) ); // phpcs:ignore WordPress.DB
		foreach ( (array) $rows as $r ) {
			if ( in_array( $r->s, array( 'risky', 'invalid' ), true ) ) {
				$views[ 'lvev_' . $r->s ] = '<a href="' . esc_url( admin_url( 'users.php?lvev_status=' . $r->s ) ) . '">' . esc_html( sprintf( /* translators: %s: status */ __( 'Email %s', 'listvetted-email-verification' ), $r->s ) ) . ' <span class="count">(' . (int) $r->n . ')</span></a>';
			}
		}
		return $views;
	}

	/* ---------- Page ---------- */

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'listvetted-email-verification' ) );
		}
		$notes = array(
			'started'  => array( 'success', __( 'Bulk check started. Refresh this page to follow progress.', 'listvetted-email-verification' ) ),
			'imported' => array( 'success', __( 'Results saved. Use the Users list filters to review them.', 'listvetted-email-verification' ) ),
			'none'     => array( 'info', __( 'Every user has already been checked.', 'listvetted-email-verification' ) ),
			'busy'     => array( 'warning', __( 'A bulk check is already running.', 'listvetted-email-verification' ) ),
			'credits'  => array( 'error', __( 'Not enough credits for all users. Nothing was charged. Add credits at app.listvetted.com and try again.', 'listvetted-email-verification' ) ),
			'key'      => array( 'error', __( 'The API key was rejected. Check it in Settings > ListVetted.', 'listvetted-email-verification' ) ),
			'fail'     => array( 'error', __( 'Could not start the bulk check. Try again in a minute.', 'listvetted-email-verification' ) ),
			'notready' => array( 'warning', __( 'Results are not ready yet. Refresh in a moment.', 'listvetted-email-verification' ) ),
		);
		echo '<div class="wrap"><h1>' . esc_html__( 'Verify existing users', 'listvetted-email-verification' ) . '</h1>';
		$n = isset( $_GET['lvev_notice'] ) ? sanitize_key( wp_unslash( $_GET['lvev_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $notes[ $n ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $notes[ $n ][0] ) . '"><p>' . esc_html( $notes[ $n ][1] ) . '</p></div>';
		}
		$job = get_option( self::JOB );
		if ( $job ) {
			$st = LVEV_Core::api( 'GET', '/v1/lists/' . (int) $job['id'], null, 15 );
			$d  = $st['data'];
			$s  = isset( $d['status'] ) ? sanitize_key( $d['status'] ) : 'unknown';
			/* translators: 1: status, 2: checked so far, 3: total */
			echo '<p>' . esc_html( sprintf( __( 'Bulk check status: %1$s (%2$d of %3$d checked).', 'listvetted-email-verification' ), $s, isset( $d['done'] ) ? (int) $d['done'] : 0, (int) $job['total'] ) ) . '</p>';
			if ( 'done' === $s || 'stopped' === $s ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="lvev_clean_import">';
				wp_nonce_field( 'lvev_clean_import' );
				submit_button( __( 'Save results to users', 'listvetted-email-verification' ), 'primary', 'submit', false );
				echo '</form>';
			} elseif ( 'failed' === $s ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="lvev_clean_reset">';
				wp_nonce_field( 'lvev_clean_reset' );
				submit_button( __( 'Clear failed job', 'listvetted-email-verification' ), 'secondary', 'submit', false );
				echo '</form>';
			} else {
				echo '<p><a class="button" href="' . esc_url( admin_url( 'users.php?page=listvetted-users' ) ) . '">' . esc_html__( 'Refresh', 'listvetted-email-verification' ) . '</a></p>';
			}
			echo '</div>';
			return;
		}
		$pending = count( self::pending_emails() );
		echo '<p>' . esc_html__( 'Check every existing user address in one bulk job. Each address uses 1 credit; addresses that cannot be checked are refunded. Results appear as an "Email check" column in the Users list, with filters for risky and invalid. Nothing is deleted or changed automatically.', 'listvetted-email-verification' ) . '</p>';
		echo '<p>' . esc_html( sprintf( /* translators: %d: number of addresses */ _n( '%d address is waiting to be checked.', '%d addresses are waiting to be checked.', $pending, 'listvetted-email-verification' ), $pending ) ) . '</p>';
		if ( $pending ) {
			echo '<p class="description">' . esc_html__( 'Up to 10,000 addresses are sent per run. User email addresses are sent to ListVetted (listvetted.com) when you start the check.', 'listvetted-email-verification' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="lvev_clean_start">';
			wp_nonce_field( 'lvev_clean_start' );
			/* translators: %d: number of credits */
			submit_button( sprintf( __( 'Check %d addresses', 'listvetted-email-verification' ), $pending ), 'primary' );
			echo '</form>';
		}
		echo '</div>';
	}
}
