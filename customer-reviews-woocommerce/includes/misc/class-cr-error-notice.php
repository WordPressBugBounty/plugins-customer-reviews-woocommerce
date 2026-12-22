<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

if ( ! class_exists( 'CR_Error_Notice' ) ) :

	class CR_Error_Notice {

		const NONCE = 'cr-dismiss-error';
		const LICENSE_ERROR = 'license_expired';
		const LICENSE_CHECK_TRANSIENT = 'cr_license_notice_check';

		public function __construct() {
			if ( current_user_can( apply_filters( 'cr_settings_permissions', 'manage_options' ) ) ) {
				add_action( 'wp_ajax_cr_dismiss_error', array( $this, 'dismiss_error' ) );
				add_action( 'wp_ajax_cr_check_license_notice', array( $this, 'check_license_notice' ) );
			}
		}

		public static function output_notice() {
			if ( ! current_user_can( apply_filters( 'cr_settings_permissions', 'manage_options' ) ) ) {
				return;
			}

			$errors = CR_Error_Log::get_active_errors();
			if ( self::has_stale_license_notice() ) {
				unset( $errors[self::LICENSE_ERROR] );
			}
			if ( ! $errors ) {
				return;
			}
			?>
			<div class="cr-errors-notice">
				<div class="cr-errors-notice-accent"></div>
				<div class="cr-errors-notice-inner">
					<div class="cr-errors-notice-header">
						<span class="dashicons dashicons-warning"></span>
						<span><?php esc_html_e( 'Issues Detected', 'customer-reviews-woocommerce' ); ?></span>
					</div>
					<div class="cr-errors-notice-list">
						<?php foreach ( $errors as $type => $error ) : ?>
							<div class="cr-errors-notice-item" data-error-type="<?php echo esc_attr( $type ); ?>">
								<span class="cr-errors-notice-bullet"></span>
								<span class="cr-errors-notice-message"><?php echo esc_html( $error['message'] ); ?></span>
								<?php if ( ! empty( $error['action'] ) ) : ?>
									<a class="cr-errors-notice-action" href="<?php echo esc_url( $error['action']['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $error['action']['label'] ); ?><span class="dashicons dashicons-external"></span></a>
								<?php endif; ?>
								<a class="cr-errors-notice-never" href="#"><?php esc_html_e( 'Don\'t show again', 'customer-reviews-woocommerce' ); ?></a>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
				<a class="cr-errors-notice-close" href="#" aria-label="<?php esc_attr_e( 'Dismiss', 'customer-reviews-woocommerce' ); ?>">
					<span class="dashicons dashicons-no-alt"></span>
				</a>
			</div>
			<?php
		}

		private static function license_key_hash( $key ) {
			return wp_hash( $key );
		}

		private static function has_stale_license_notice() {
			$errors = get_option( CR_Error_Log::OPTION, array() );
			if ( ! is_array( $errors ) || ! isset( $errors[self::LICENSE_ERROR] ) ) {
				return false;
			}
			$recorded_key = isset( $errors[self::LICENSE_ERROR]['context']['license_key_hash'] )
				? $errors[self::LICENSE_ERROR]['context']['license_key_hash']
				: '';
			$key = get_option( 'ivole_license_key', '' );
			return ! is_string( $key ) || ! is_string( $recorded_key ) || '' === $recorded_key || $recorded_key !== self::license_key_hash( $key );
		}

		private static function reconcile_license_key() {
			if ( self::has_stale_license_notice() ) {
				CR_Error_Log::clear( self::LICENSE_ERROR );
			}
		}

		public static function should_check_license() {
			if ( ! current_user_can( apply_filters( 'cr_settings_permissions', 'manage_options' ) ) ) {
				return false;
			}

			if ( self::has_stale_license_notice() ) {
				return true;
			}
			$key = get_option( 'ivole_license_key', '' );
			if ( ! is_string( $key ) || '' === trim( $key ) ) {
				return false;
			}
			$last_check = get_transient( self::LICENSE_CHECK_TRANSIENT );
			return ! is_array( $last_check ) ||
				! isset( $last_check['key'] ) ||
				self::license_key_hash( $key ) !== $last_check['key'];
		}

		public static function get_current_license_check() {
			if ( wp_using_ext_object_cache() ) {
				return wp_cache_get( self::LICENSE_CHECK_TRANSIENT, 'transient', true );
			}
			wp_cache_delete( '_transient_' . self::LICENSE_CHECK_TRANSIENT, 'options' );
			return get_transient( self::LICENSE_CHECK_TRANSIENT );
		}

		public static function update_license_notice( $key, $result, $notice_check ) {
			if ( ! is_string( $key ) || '' === trim( $key ) || $notice_check !== self::get_current_license_check() ) {
				return false;
			}

			if ( ! isset( $result['code'] ) || ! in_array( $result['code'], array( -5, 0, 1 ), true ) ) {
				return false;
			}

			$key_hash = self::license_key_hash( $key );
			self::reconcile_license_key();
			if ( -5 === $result['code'] ) {
				$errors = get_option( CR_Error_Log::OPTION, array() );
				if ( ! is_array( $errors ) || ! isset( $errors[self::LICENSE_ERROR] ) ) {
					CR_Error_Log::record(
						self::LICENSE_ERROR,
						__( 'Your Pro license has expired. Renew your license to restore Pro features.', 'customer-reviews-woocommerce' ),
						array(
							'label' => __( 'License settings', 'customer-reviews-woocommerce' ),
							'url' => admin_url( 'admin.php?page=cr-reviews-settings&tab=license-key' )
						),
						array( 'license_key_hash' => $key_hash )
					);
				}
			} else {
				CR_Error_Log::clear( self::LICENSE_ERROR );
			}

			set_transient( self::LICENSE_CHECK_TRANSIENT, array(
				'key' => $key_hash,
				'completed_id' => is_array( $notice_check ) && isset( $notice_check['id'] ) ? $notice_check['id'] : uniqid( '', true )
			), DAY_IN_SECONDS );
			return true;
		}

		public function check_license_notice() {
			check_ajax_referer( self::NONCE, 'nonce' );
			if ( ! current_user_can( apply_filters( 'cr_settings_permissions', 'manage_options' ) ) ) {
				wp_send_json_error( array( 'message' => __( 'Permission denied', 'customer-reviews-woocommerce' ) ), 403 );
			}

			if ( ! self::should_check_license() ) {
				wp_send_json_success( array( 'checked' => false ) );
			}

			self::reconcile_license_key();
			$key = get_option( 'ivole_license_key', '' );
			if ( ! is_string( $key ) || '' === trim( $key ) ) {
				wp_send_json_success( array( 'checked' => true, 'expired' => false, 'notice' => '' ) );
			}
			$attempt = array(
				'key' => self::license_key_hash( $key ),
				'id' => uniqid( '', true )
			);
			set_transient( self::LICENSE_CHECK_TRANSIENT, $attempt, 15 * MINUTE_IN_SECONDS );
			$license = new CR_License();
			$result = $license->check_license();
			$current_check = self::get_current_license_check();
			if ( ! in_array( $result['code'], array( -5, 0, 1 ), true ) ) {
				if ( $attempt !== $current_check ) {
					wp_send_json_success( array( 'checked' => false ) );
				}
				if ( $key !== get_option( 'ivole_license_key', '' ) ) {
					wp_send_json_success( array( 'checked' => false ) );
				}
				wp_send_json_error( array( 'message' => __( 'Could not confirm the license status. The check will be retried later.', 'customer-reviews-woocommerce' ) ) );
			}
			if ( ! is_array( $current_check ) || ! isset( $current_check['completed_id'] ) || $attempt['id'] !== $current_check['completed_id'] ) {
				wp_send_json_success( array( 'checked' => false ) );
			}
			ob_start();
			self::output_notice();
			$notice = ob_get_clean();
			wp_send_json_success( array(
				'checked' => true,
				'expired' => -5 === $result['code'],
				'notice' => $notice
			) );
		}

		public function dismiss_error() {
			check_ajax_referer( self::NONCE, 'nonce' );

			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error();
			}

			$types = isset( $_POST['types'] ) ? (array) wp_unslash( $_POST['types'] ) : array();
			$never = ! empty( $_POST['never'] );

			foreach ( $types as $type ) {
				CR_Error_Log::dismiss( sanitize_key( $type ), $never );
			}

			wp_send_json_success();
		}

	}

endif;
