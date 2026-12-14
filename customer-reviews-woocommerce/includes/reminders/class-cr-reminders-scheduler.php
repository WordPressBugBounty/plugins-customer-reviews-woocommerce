<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CR_Reminders_Scheduler {
	const ACTION = 'cr_as_send_reminder';
	const GROUP = 'customer-reviews-woocommerce';

	public function __construct() {
		add_action( self::ACTION, array( __CLASS__, 'run' ), 10, 2 );
		if ( 'as' === get_option( 'ivole_scheduler_type', 'wp' ) && ! self::is_available() ) {
			self::record_error( __( 'Action Scheduler is unavailable. Automatic review reminders cannot be scheduled. Select WordPress Cron or restore Action Scheduler.', 'customer-reviews-woocommerce' ) );
		}
	}

	public static function is_available() {
		return function_exists( 'as_schedule_single_action' ) &&
			function_exists( 'as_next_scheduled_action' ) &&
			function_exists( 'as_unschedule_all_actions' ) &&
			function_exists( 'as_get_scheduled_actions' ) &&
			did_action( 'action_scheduler_init' );
	}

	public static function record_error( $message ) {
		CR_Error_Log::record(
			'reminders_scheduler',
			$message,
			array(
				'label' => __( 'Reminder settings', 'customer-reviews-woocommerce' ),
				'url' => admin_url( 'admin.php?page=cr-reviews-settings' )
			)
		);
	}

	public static function next_scheduled( $args ) {
		$wp = wp_next_scheduled( 'ivole_send_reminder', $args );
		$as = self::is_available() ? as_next_scheduled_action( self::ACTION, $args, self::GROUP ) : false;
		if ( true === $as ) {
			return true;
		}
		if ( $wp && $as ) {
			return min( $wp, $as );
		}
		return $wp ? $wp : $as;
	}

	public static function schedule( $timestamp, $args ) {
		if ( self::next_scheduled( $args ) ) {
			return true;
		}
		if ( 'as' !== get_option( 'ivole_scheduler_type', 'wp' ) ) {
			return wp_schedule_single_event( $timestamp, 'ivole_send_reminder', $args, true );
		}
		if ( ! self::is_available() ) {
			return new WP_Error( 'cr_scheduler_unavailable', __( 'Action Scheduler is unavailable.', 'customer-reviews-woocommerce' ) );
		}

		// Older versions apply uniqueness across orders, rather than matching arguments.
		$unique = class_exists( 'ActionScheduler_Versions' ) &&
			version_compare( ActionScheduler_Versions::instance()->latest_version(), '4.0.0', '>=' );
		$id = as_schedule_single_action( $timestamp, self::ACTION, $args, self::GROUP, $unique );
		if ( $id || self::next_scheduled( $args ) ) {
			return true;
		}
		return new WP_Error( 'cr_scheduler_failed', __( 'Action Scheduler could not schedule the review reminder.', 'customer-reviews-woocommerce' ) );
	}

	public static function cancel( $args ) {
		$result = wp_clear_scheduled_hook( 'ivole_send_reminder', $args, true );
		if ( 'as' === get_option( 'ivole_scheduler_type', 'wp' ) && ! self::is_available() ) {
			$result = new WP_Error( 'cr_scheduler_unavailable', __( 'Action Scheduler is unavailable. Its queued review reminders could not be cancelled.', 'customer-reviews-woocommerce' ) );
		}
		if ( self::is_available() ) {
			as_unschedule_all_actions( self::ACTION, $args, self::GROUP );
			$remaining = as_get_scheduled_actions(
				array(
					'hook' => self::ACTION,
					'group' => self::GROUP,
					'args' => $args,
					'status' => 'pending',
					'per_page' => 1
				),
				'ids'
			);
			if ( $remaining ) {
				$result = new WP_Error( 'cr_scheduler_cancel_failed', __( 'Action Scheduler could not cancel the review reminder.', 'customer-reviews-woocommerce' ) );
			} elseif ( true === as_next_scheduled_action( self::ACTION, $args, self::GROUP ) ) {
				$result = new WP_Error( 'cr_scheduler_running', __( 'The review reminder is already being processed and could not be cancelled.', 'customer-reviews-woocommerce' ) );
			}
		}
		if ( is_wp_error( $result ) || false === $result ) {
			$message = is_wp_error( $result ) ? $result->get_error_message() : __( 'A review reminder could not be cancelled.', 'customer-reviews-woocommerce' );
			self::record_error( $message );
			return new WP_Error( 'cr_scheduler_cancel_failed', $message );
		}
		return true;
	}

	public static function cancel_order( $order_id ) {
		$args = array( array( $order_id ) );
		foreach ( self::get_cron_array() as $hooks ) {
			foreach ( $hooks['ivole_send_reminder'] as $event ) {
				if ( intval( $event['args'][0] ) === intval( $order_id ) ) {
					$args[] = $event['args'];
				}
			}
		}
		$error = false;
		foreach ( array_unique( $args, SORT_REGULAR ) as $arguments ) {
			$result = self::cancel( $arguments );
			if ( is_wp_error( $result ) ) {
				$error = $result;
			}
		}
		return $error ? $error : true;
	}

	public static function cancel_all() {
		$result = wp_unschedule_hook( 'ivole_send_reminder', true );
		if ( self::is_available() ) {
			as_unschedule_all_actions( '', array(), self::GROUP );
			$remaining = as_get_scheduled_actions(
				array(
					'hook' => self::ACTION,
					'group' => self::GROUP,
					'status' => 'pending',
					'per_page' => 1
				),
				'ids'
			);
			if ( $remaining ) {
				$result = new WP_Error( 'cr_scheduler_cleanup_failed', __( 'Action Scheduler could not cancel all queued review reminders.', 'customer-reviews-woocommerce' ) );
			}
		}
		if ( is_wp_error( $result ) || false === $result ) {
			$message = is_wp_error( $result ) ? $result->get_error_message() : __( 'Queued review reminders could not be cancelled.', 'customer-reviews-woocommerce' );
			self::record_error( $message );
		}
	}

	public static function get_cron_array() {
		$crons = array();
		foreach ( (array) _get_cron_array() as $timestamp => $hooks ) {
			if ( isset( $hooks['ivole_send_reminder'] ) ) {
				$crons[$timestamp] = array( 'ivole_send_reminder' => $hooks['ivole_send_reminder'] );
			}
		}
		if ( self::is_available() ) {
			$offset = 0;
			do {
				$actions = as_get_scheduled_actions(
					array(
						'hook' => self::ACTION,
						'group' => self::GROUP,
						'status' => 'pending',
						'per_page' => 100,
						'offset' => $offset,
						'orderby' => 'date',
						'order' => 'ASC'
					)
				);
				foreach ( $actions as $id => $action ) {
					$date = $action->get_schedule()->get_date();
					$timestamp = $date ? $date->getTimestamp() : 0;
					$crons[$timestamp]['ivole_send_reminder']['as_' . $id] = array(
						'schedule' => false,
						'args' => array_values( $action->get_args() )
					);
				}
				$offset += 100;
			} while ( 100 === count( $actions ) );
		}
		ksort( $crons );
		return $crons;
	}

	public static function run( $order_id, $sequence = 1 ) {
		$order = wc_get_order( $order_id );
		if ( $order && $order->has_status( array( 'cancelled', 'refunded' ) ) ) {
			throw new RuntimeException( __( 'The review reminder was not sent because the order was cancelled or refunded.', 'customer-reviews-woocommerce' ) );
		}
		do_action( 'ivole_send_reminder', $order_id, $sequence );
	}

	public static function check_result( $result ) {
		if ( ! doing_action( self::ACTION ) ) {
			return;
		}
		if ( 0 === $result || ( is_array( $result ) && isset( $result[0] ) && 0 == $result[0] ) ) {
			return;
		}
		$message = is_array( $result ) && isset( $result[1] ) ?
			$result[1] : __( 'The review reminder could not be sent.', 'customer-reviews-woocommerce' );
		throw new RuntimeException( $message );
	}
}
