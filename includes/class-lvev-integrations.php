<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks into WordPress core and popular form plugins.
 */
class LVEV_Integrations {

	public static function init() {
		$on = (array) LVEV_Core::get( 'integrations' );

		if ( in_array( 'registration', $on, true ) ) {
			add_filter( 'registration_errors', array( __CLASS__, 'registration' ), 20, 3 );
		}
		if ( in_array( 'comments', $on, true ) ) {
			add_filter( 'preprocess_comment', array( __CLASS__, 'comment' ), 5 );
		}
		if ( in_array( 'woocommerce', $on, true ) ) {
			add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'wc_checkout' ), 20, 2 );
			add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'wc_block_checkout' ), 20, 2 );
			add_filter( 'woocommerce_process_registration_errors', array( __CLASS__, 'wc_register' ), 20, 4 );
		}
		if ( in_array( 'cf7', $on, true ) ) {
			add_filter( 'wpcf7_validate_email', array( __CLASS__, 'cf7' ), 20, 2 );
			add_filter( 'wpcf7_validate_email*', array( __CLASS__, 'cf7' ), 20, 2 );
		}
		if ( in_array( 'wpforms', $on, true ) ) {
			add_action( 'wpforms_process_validate_email', array( __CLASS__, 'wpforms' ), 20, 3 );
		}
	}

	public static function registration( $errors, $login, $email ) {
		$r = LVEV_Core::verify( $email, 'registration' );
		if ( ! $r['allow'] ) {
			$errors->add( 'lvev_email', esc_html( $r['message'] ) );
		}
		return $errors;
	}

	public static function comment( $data ) {
		if ( ! empty( $data['comment_author_email'] ) ) {
			$r = LVEV_Core::verify( $data['comment_author_email'], 'comments' );
			if ( ! $r['allow'] ) {
				wp_die( esc_html( $r['message'] ), esc_html__( 'Comment blocked', 'listvetted-email-verification' ), array( 'response' => 200, 'back_link' => true ) );
			}
		}
		return $data;
	}

	public static function wc_checkout( $data, $errors ) {
		if ( ! empty( $data['billing_email'] ) ) {
			$r = LVEV_Core::verify( $data['billing_email'], 'woocommerce' );
			if ( ! $r['allow'] ) {
				$errors->add( 'lvev_email', esc_html( $r['message'] ) );
			}
		}
	}

	/** Block-based checkout (Store API), the WooCommerce default. */
	public static function wc_block_checkout( $order, $request = null ) {
		$email = is_object( $order ) && method_exists( $order, 'get_billing_email' ) ? $order->get_billing_email() : '';
		if ( '' === $email ) {
			return;
		}
		$r = LVEV_Core::verify( $email, 'woocommerce' );
		if ( ! $r['allow'] && class_exists( '\\Automattic\\WooCommerce\\StoreApi\\Exceptions\\RouteException' ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'lvev_email', esc_html( $r['message'] ), 400 );
		}
	}

	public static function wc_register( $error, $username, $password, $email ) {
		$r = LVEV_Core::verify( $email, 'woocommerce' );
		if ( ! $r['allow'] ) {
			return new WP_Error( 'lvev_email', esc_html( $r['message'] ) );
		}
		return $error;
	}

	public static function cf7( $result, $tag ) {
		$name  = is_object( $tag ) ? $tag->name : '';
		// phpcs:ignore WordPress.Security.NonceVerification
		$value = isset( $_POST[ $name ] ) ? sanitize_email( wp_unslash( $_POST[ $name ] ) ) : '';
		if ( '' !== $value && $result->is_valid( $name ) ) {
			$r = LVEV_Core::verify( $value, 'cf7' );
			if ( ! $r['allow'] ) {
				$result->invalidate( $tag, $r['message'] );
			}
		}
		return $result;
	}

	public static function wpforms( $field_id, $field_submit, $form_data ) {
		$value = is_array( $field_submit ) ? ( isset( $field_submit['primary'] ) ? $field_submit['primary'] : '' ) : $field_submit;
		$value = sanitize_email( (string) $value );
		if ( '' === $value || ! function_exists( 'wpforms' ) ) {
			return;
		}
		$r = LVEV_Core::verify( $value, 'wpforms' );
		if ( ! $r['allow'] ) {
			wpforms()->process->errors[ $form_data['id'] ][ $field_id ] = $r['message'];
		}
	}
}
