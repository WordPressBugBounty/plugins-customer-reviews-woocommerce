<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'CR_License' ) ) :

	class CR_License {
		public function __construct() {
		}

		public function check_license() {
			$licenseKey = get_option( 'ivole_license_key', '' );
			if( strlen( $licenseKey ) === 0 ) {
				return array(
					'code' => -1,
					'info' => __( 'No license key entered', 'customer-reviews-woocommerce' )
				);
			}
			if( ! Ivole::is_curl_installed() ) {
				return array(
					'code' => -2,
					'info' => __( 'Error: cURL library is missing on the server.', 'customer-reviews-woocommerce' )
				);
			}
			$notice_check = get_transient( CR_Error_Notice::LICENSE_CHECK_TRANSIENT );
			$data = array(
				'token' => '164592f60fbf658711d47b2f55a1bbba',
				'licenseKey' => $licenseKey,
				'shopDomain' => Ivole_Email::get_blogurl()
			);
			$api_url = CR_Utils::cr_api_url() . '/v1/production/check-license';
			$data_string = json_encode($data);
			$ch = curl_init();
			curl_setopt( $ch, CURLOPT_URL, $api_url );
			curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
			curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, "POST" );
			curl_setopt( $ch, CURLOPT_CONNECTTIMEOUT, 5 );
			curl_setopt( $ch, CURLOPT_TIMEOUT, 15 );
			curl_setopt($ch, CURLOPT_POSTFIELDS, $data_string);
			curl_setopt( $ch, CURLOPT_HTTPHEADER, array(
				'Content-Type: application/json',
				'Content-Length: ' . strlen( $data_string ) )
			);
			$result = curl_exec( $ch );
			if( false === $result ) {
				return array(
					'code' => -3,
					'info' => __( 'Unknown: ', 'customer-reviews-woocommerce' ) . curl_error( $ch )
				);
			}
			$http_code = curl_getinfo( $ch, CURLINFO_HTTP_CODE );
			if ( 200 !== $http_code ) {
				return array(
					'code' => -3,
					'info' => __( 'License check failed.', 'customer-reviews-woocommerce' )
				);
			}
			// Do not apply a response for a key that changed during the request.
			wp_cache_delete( 'ivole_license_key', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			if ( $licenseKey !== get_option( 'ivole_license_key', '' ) ) {
				return array(
					'code' => -3,
					'info' => __( 'License check failed.', 'customer-reviews-woocommerce' )
				);
			}
			if ( $notice_check !== CR_Error_Notice::get_current_license_check() ) {
				return array(
					'code' => -3,
					'info' => __( 'License check failed.', 'customer-reviews-woocommerce' )
				);
			}
			$result = json_decode( $result );
			if( isset( $result->error ) ) {
				$license_status = array(
					'code' => -4,
					'info' => __( 'Not Active: ', 'customer-reviews-woocommerce' ) . $result->error
				);
			} else if( isset( $result->valid ) && 1 == $result->valid ) {
				$license_status = array(
					'code' => 1,
					'info' => __( 'Active: Professional Version', 'customer-reviews-woocommerce' )
				);
			} else if( isset( $result->expired ) && 1 == $result->expired ) {
				$license_status = array(
					'code' => -5,
					'info' => __( 'Expired: Professional Version', 'customer-reviews-woocommerce' )
				);
			} else if( isset( $result->expired ) && isset( $result->valid )
			&& false === $result->expired && false === $result->valid ) {
				$license_status = array(
					'code' => 0,
					'info' => __( 'Active: Free Version', 'customer-reviews-woocommerce' )
				);
			} else {
				$license_status = array(
					'code' => -6,
					'info' => __( 'Unknown Error', 'customer-reviews-woocommerce' )
				);
			}

			if ( in_array( $license_status['code'], array( -5, 0, 1 ), true ) &&
				! CR_Error_Notice::update_license_notice( $licenseKey, $license_status, $notice_check ) ) {
				return array(
					'code' => -3,
					'info' => __( 'License check failed.', 'customer-reviews-woocommerce' )
				);
			}
			if ( 1 !== $license_status['code'] ) {
				$this->reset_pro_form_settings();
			}
			return $license_status;
		}

		private function reset_pro_form_settings() {
			update_option( 'ivole_form_rating_bar', 'smiley' );
			update_option( 'ivole_form_geolocation', 'no' );
		}

		public function register_license( $new_license ) {
			if( strlen( $new_license ) === 0 ) {
				return;
			}
			if( ! Ivole::is_curl_installed() ) {
				WC_Admin_Settings::add_error( __( 'Error: cURL library is missing on the server.', 'customer-reviews-woocommerce' ) );
				return;
			}
			$data = array(
				'token' => '164592f60fbf658711d47b2f55a1bbba',
				'licenseKey' => $new_license,
				'shopDomain' => Ivole_Email::get_blogurl()
			);
			$api_url = CR_Utils::cr_api_url() . '/v1/production/register-license';
			$data_string = json_encode($data);
			$ch = curl_init();
			curl_setopt( $ch, CURLOPT_URL, $api_url );
			curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
			curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, "POST" );
			curl_setopt($ch, CURLOPT_POSTFIELDS, $data_string);
			curl_setopt( $ch, CURLOPT_HTTPHEADER, array(
				'Content-Type: application/json',
				'Content-Length: ' . strlen( $data_string ) )
			);
			$result = curl_exec( $ch );
			if( false === $result ) {
				/* translators: %s will be replaced with a description of the error */
				WC_Admin_Settings::add_error( sprintf( __( 'License registration error: %s.', 'customer-reviews-woocommerce' ), curl_error( $ch ) ) );
				return;
			}
			$result = json_decode( $result );
			if( isset( $result->status ) ) {
				/* translators: %s will be replaced with a domain of the website */
				WC_Admin_Settings::add_message( sprintf( __( 'License has been successfully registered for \'%s\'.', 'customer-reviews-woocommerce' ), Ivole_Email::get_blogurl() ) );
				do_action( 'cr_register_license_ok', $result );
				return;
			} else if( isset( $result->error ) ) {
				/* translators: %s will be replaced with a description of the error */
				WC_Admin_Settings::add_error( sprintf( __( 'License registration error: %s.', 'customer-reviews-woocommerce' ), $result->error ) );
				return;
			} else {
				WC_Admin_Settings::add_error( __( 'License registration error #99', 'customer-reviews-woocommerce' ) );
				return;
			}
		}

	}

endif;
