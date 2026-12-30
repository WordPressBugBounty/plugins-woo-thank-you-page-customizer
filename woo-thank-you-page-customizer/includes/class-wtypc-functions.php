<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WTYPC_Functions {
	public static $params;

	/**
	 * Order IDs currently issuing a coupon in this request.
	 *
	 * @var array
	 */
	protected static $issuing_orders = array();

	/**
	 * WTYPC_Functions constructor.
	 * Init setting
	 */
	public function __construct() {
		self::$params = new WTYPC_DATA();
	}

	public static function email_style( $css ) {
		$css .= '.woo-thank-you-page-customizer-coupon-input{line-height:46px;display:block;text-align: center;font-size: 24px;width: 100%;height: 46px;vertical-align: middle;margin: 0;color:' . self::$params->get_params( 'coupon_code_color' ) . ';background-color:' . self::$params->get_params( 'coupon_code_bg_color' ) . ';border-width:' . self::$params->get_params( 'coupon_code_border_width' ) . 'px;border-style:' . self::$params->get_params( 'coupon_code_border_style' ) . ';border-color:' . self::$params->get_params( 'coupon_code_border_color' ) . ';}';

		return $css;
	}

	public static function send_email( $user_email, $coupon_code, $coupon_date_expires = '', $last_valid_date = '', $coupon_amount = '', $shortcodes = array(), $return = false ) {
		$headers             = "Content-Type: text/html\r\n";
		$content             = stripslashes( self::$params->get_params( 'coupon_email_content' ) );
		$subject             = stripslashes( self::$params->get_params( 'coupon_email_subject' ) );
		$heading             = stripslashes( self::$params->get_params( 'coupon_email_heading' ) );
		$coupon_code_style_1 = '<div class="woo-thank-you-page-customizer-coupon-input">' . $coupon_code . '</div>';
		$content             = str_replace( '{coupon_code_style_1}', $coupon_code_style_1, $content );
		$content             = str_replace( array(
			'{coupon_code}',
			'{coupon_date_expires}',
			'{last_valid_date}',
			'{coupon_amount}',
		), array(
			$coupon_code,
			$coupon_date_expires,
			$last_valid_date,
			$coupon_amount,
		), $content );
		$subject             = str_replace( array(
			'{coupon_code}',
			'{coupon_date_expires}',
			'{last_valid_date}',
			'{coupon_amount}'
		), array( $coupon_code, $coupon_date_expires, $last_valid_date, $coupon_amount ), $subject );
		$heading             = str_replace( array(
			'{coupon_code}',
			'{coupon_date_expires}',
			'{last_valid_date}',
			'{coupon_amount}'
		), array( $coupon_code, $coupon_date_expires, $last_valid_date, $coupon_amount ), $heading );
		if ( is_array( $shortcodes ) && count( $shortcodes ) ) {
			foreach ( $shortcodes as $key => $value ) {
				$content = str_replace( '{' . $key . '}', $value, $content );
				$subject = str_replace( '{' . $key . '}', $value, $subject );
				$heading = str_replace( '{' . $key . '}', $value, $heading );
			}
		}
		add_filter( 'woocommerce_email_styles', array( __CLASS__, 'email_style' ) );
		$mailer  = WC()->mailer();
		$email   = new WC_Email();
		$content = $email->style_inline( $mailer->wrap_message( $heading, $content ) );

		add_filter( 'viwec_disable_woocommerce_email_inline_style', '__return_false' );
		$send    = $email->send( $user_email, $subject, $content, $headers, array() );
		remove_filter( 'woocommerce_email_styles', array( __CLASS__, 'email_style' ) );
		if ( $return ) {
			return $send;
		}
	}
	public static function woocommerce_valid_order_statuses_for_order_again( $order_status ) {
		self::$params = new WTYPC_DATA();
		$status = self::$params->get_params( 'order_status' );
		if ( is_array( $status ) && count( $status ) ) {
			$order_status = array();
			foreach ( $status as $key => $value ) {
				$order_status[] = str_replace( 'wc-', '', $value );
			}
		}

		return $order_status;
	}

	/**
	 * Render Order again button on thank you page.
	 *
	 * WooCommerce's woocommerce_order_again_button() returns early on
	 * is_order_received_page(), so it never outputs there.
	 *
	 * @param WC_Order|false $order Order object.
	 */
	public static function render_order_again_button( $order ) {
		$statuses_for_reordering = apply_filters( 'woocommerce_valid_order_statuses_for_order_again', array( 'completed' ) );
		if ( ! $order || ! $order->has_status( $statuses_for_reordering ) || ! is_user_logged_in() ) {
			return;
		}

		$wp_button_class = '';
		if ( function_exists( 'wc_wp_theme_get_element_class_name' ) && wc_wp_theme_get_element_class_name( 'button' ) ) {
			$wp_button_class = ' ' . wc_wp_theme_get_element_class_name( 'button' );
		}

		wc_get_template(
			'order/order-again.php',
			array(
				'order'           => $order,
				'wp_button_class' => $wp_button_class,
				'order_again_url' => wp_nonce_url( add_query_arg( 'order_again', $order->get_id(), wc_get_cart_url() ), 'woocommerce-order_again' ),
			)
		);
	}

	/**
	 * Acquire the per-order coupon issuance lock.
	 *
	 * @param int $order_id Order ID.
	 * @return array|false Lock handle, or false when the lock could not be acquired.
	 */
	public static function acquire_coupon_lock( $order_id ) {
		global $wpdb;

		$order_id = absint( $order_id );
		$timeout  = max( 0, min( 30, (int) apply_filters( 'wtypc_coupon_lock_timeout', 5, $order_id ) ) );
		$backend  = apply_filters( 'wtypc_coupon_lock_backend', 'mysql', $order_id );
		$lock     = false;

		if ( 'options' !== $backend ) {
			$name       = 'wtypc_coupon_' . md5( $wpdb->dbname . '|' . $wpdb->prefix . '|' . $order_id );
			$suppressed = $wpdb->suppress_errors( true );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Named lock for coupon issuance.
			$result = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, $timeout ) );
			$wpdb->suppress_errors( $suppressed );

			if ( null !== $result && '1' === (string) $result ) {
				$lock = array(
					'backend' => 'mysql',
					'name'    => $name,
				);
			} elseif ( null === $result || '' === (string) $result ) {
				$backend = 'options';
			}
		}

		if ( 'options' === $backend ) {
			$lock = self::acquire_coupon_options_lock( $order_id, $timeout );
		}

		try {
			do_action( 'wtypc_coupon_lock_attempted', $order_id, (bool) $lock, $backend );
		} catch ( Throwable $e ) {
			self::release_coupon_lock( $lock );
			throw $e;
		}

		return $lock;
	}

	/**
	 * Acquire the fallback per-order lock stored in the options table.
	 *
	 * @param int $order_id Order ID.
	 * @param int $timeout  Seconds to wait.
	 * @return array|false Lock handle or false.
	 */
	protected static function acquire_coupon_options_lock( $order_id, $timeout ) {
		global $wpdb;

		$name     = 'wtypc_coupon_lock_' . absint( $order_id );
		$ttl      = max( 30, (int) apply_filters( 'wtypc_coupon_options_lock_ttl', 60, $order_id ) );
		$deadline = microtime( true ) + $timeout;
		$lock     = false;

		do {
			$value = time() . '|' . wp_generate_password( 20, false, false );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic lock insert.
			$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, $value ) );

			$acquired = 1 === (int) $inserted;
			if ( ! $acquired ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current lock owner.
				$current = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
				if ( null !== $current && (int) $current < time() - $ttl ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Conditional stale lock takeover.
					$acquired = 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $value, $name, $current ) );
				}
			}

			if ( $acquired ) {
				$lock = array(
					'backend' => 'options',
					'name'    => $name,
					'value'   => $value,
				);
				break;
			}

			if ( microtime( true ) >= $deadline ) {
				break;
			}
			usleep( 100000 );
		} while ( true );

		try {
			do_action( 'wtypc_coupon_options_lock_attempted', $order_id, (bool) $lock );
		} catch ( Throwable $e ) {
			self::release_coupon_lock( $lock );
			throw $e;
		}

		return $lock;
	}

	/**
	 * Release a coupon issuance lock.
	 *
	 * @param array|false $lock Lock handle from acquire_coupon_lock().
	 * @return bool Whether the lock was released.
	 */
	public static function release_coupon_lock( $lock ) {
		global $wpdb;

		$released = false;
		if ( is_array( $lock ) && ! empty( $lock['name'] ) ) {
			if ( 'options' === $lock['backend'] ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Owner-only lock release.
				$released = 1 === (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $lock['name'], $lock['value'] ) );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release named lock.
				$released = '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock['name'] ) );
			}
		}

		$released = (bool) apply_filters( 'wtypc_coupon_lock_released', $released, $lock );
		do_action( 'wtypc_released_coupon_lock', $lock, $released );

		return $released;
	}

	/**
	 * Re-read order meta from the database while keeping unrelated unsaved changes.
	 *
	 * @param WC_Order $order Order object.
	 * @return string Stored coupon code.
	 */
	public static function refresh_order_coupon_meta( $order ) {
		$pending = array();
		foreach ( $order->get_meta_data() as $meta ) {
			if ( 'woo_thank_you_page_coupon_code' === $meta->key ) {
				continue;
			}
			if ( empty( $meta->id ) || $meta->get_changes() ) {
				$pending[] = array(
					'id'    => (int) $meta->id,
					'key'   => $meta->key,
					'value' => $meta->value,
				);
			}
		}

		$order_util   = '\Automattic\WooCommerce\Utilities\OrderUtil';
		$cache_engine = '\Automattic\WooCommerce\Caching\WPCacheEngine';
		if ( is_callable( array( $order_util, 'custom_orders_table_datastore_cache_enabled' ) )
			&& $order_util::custom_orders_table_datastore_cache_enabled()
			&& is_callable( array( $cache_engine, 'get_prefixed_key' ) ) ) {
			wp_cache_delete( $cache_engine::get_prefixed_key( $order->get_id(), 'orders_meta' ), 'orders_meta' );
		}

		$order->read_meta_data( true );

		$fresh_ids = array();
		foreach ( $order->get_meta_data() as $meta ) {
			$fresh_ids[ (int) $meta->id ] = true;
		}
		foreach ( $pending as $change ) {
			if ( $change['id'] && isset( $fresh_ids[ $change['id'] ] ) ) {
				$order->update_meta_data( $change['key'], $change['value'], $change['id'] );
			} elseif ( ! $change['id'] ) {
				$order->add_meta_data( $change['key'], $change['value'], false );
			}
		}

		$code = (string) apply_filters( 'wtypc_refreshed_order_coupon_code', $order->get_meta( 'woo_thank_you_page_coupon_code', true ), $order );
		do_action( 'wtypc_refreshed_order_coupon_meta', $order, $code );

		return $code;
	}

	/**
	 * Apply the disable rules to a unique coupon without saving it.
	 *
	 * @param WC_Coupon $coupon Coupon object.
	 * @return WC_Coupon
	 */
	public static function disable_unique_coupon( $coupon ) {
		$usage_count = absint( $coupon->get_usage_count() );
		if ( 0 === $usage_count ) {
			// WC treats usage_limit 0 as unlimited; expire unused coupons instead.
			$coupon->set_date_expires( time() - DAY_IN_SECONDS );
		} else {
			$coupon->set_usage_limit( $usage_count );
		}

		$coupon = apply_filters( 'wtypc_disable_unique_coupon', $coupon, $usage_count );
		do_action( 'wtypc_disabled_unique_coupon', $coupon, $usage_count );

		return $coupon;
	}

	/**
	 * Return the order's coupon code, issuing one under a per-order lock when missing.
	 *
	 * @param WC_Order   $order Order object.
	 * @param WTYPC_DATA $data  Plugin settings.
	 * @return array{code: string, issued: bool}
	 */
	public static function get_or_issue_coupon( $order, $data ) {
		$result = array(
			'code'   => '',
			'issued' => false,
		);

		$stored = $order->get_meta( 'woo_thank_you_page_coupon_code', true );
		if ( $stored ) {
			$result['code'] = $stored;
		} elseif ( ! isset( self::$issuing_orders[ $order->get_id() ] ) ) {
			$order_id                          = $order->get_id();
			self::$issuing_orders[ $order_id ] = true;
			$lock                              = false;
			$created                           = null;

			try {
				$lock   = self::acquire_coupon_lock( $order_id );
				$stored = self::refresh_order_coupon_meta( $order );

				if ( $stored ) {
					$result['code'] = $stored;
				} elseif ( $lock ) {
					$code = self::create_order_coupon( $order, $data, $created );

					$order->update_meta_data( 'woo_thank_you_page_coupon_code', $code );
					$order->save_meta_data();

					if ( (string) $code !== self::refresh_order_coupon_meta( $order ) ) {
						throw new RuntimeException( 'Coupon code was not stored on the order.' );
					}

					$result['code']   = $code;
					$result['issued'] = true;
					$created          = null;
				}
			} catch ( Throwable $e ) {
				$result = array(
					'code'   => '',
					'issued' => false,
				);
				self::rollback_order_coupon( $order, $created, $e );
			} finally {
				unset( self::$issuing_orders[ $order_id ] );
				if ( $lock ) {
					self::release_coupon_lock( $lock );
				}
			}
		}

		$result = apply_filters( 'wtypc_order_coupon_result', $result, $order );
		do_action( 'wtypc_order_coupon_resolved', $order, $result );

		return $result;
	}

	/**
	 * Create or assign the configured coupon for an order.
	 *
	 * @param WC_Order       $order   Order object.
	 * @param WTYPC_DATA     $data    Plugin settings.
	 * @param WC_Coupon|null $created Receives a newly created unique coupon.
	 * @return string Coupon code.
	 */
	protected static function create_order_coupon( $order, $data, &$created ) {
		$coupon_code = '';
		$email       = $order->get_billing_email();

		switch ( $data->get_params( 'coupon_type' )[0] ) {
			case 'existing':
				$coupon_code = $data->get_params( 'existing_coupon' )[0];
				$coupon      = new WC_Coupon( $coupon_code );
				if ( $data->get_params( 'coupon_unique_email_restrictions' )[0] ) {
					$er = $coupon->get_email_restrictions();
					if ( ! in_array( $email, $er ) ) {
						$er[] = $email;
						$coupon->set_email_restrictions( $er );
						$coupon->save();
					}
				}
				$coupon_code = $coupon->get_code();
				break;
			case 'unique':
				$coupon_prefix    = $data->get_params( 'coupon_unique_prefix' )[0];
				$characters_array = array_merge( range( 0, 9 ), range( 'a', 'z' ) );
				$attempt = 0;
				do {
					$coupon_code = $coupon_prefix;
					for ( $i = 0; $i < 6; $i ++ ) {
						$rand         = wp_rand( 0, count( $characters_array ) - 1 );
						$coupon_code .= $characters_array[ $rand ];
					}
					if ( 0 === $attempt ++ ) {
						$filtered    = apply_filters( 'wtypc_generated_unique_coupon_code', $coupon_code, $order );
						$coupon_code = is_scalar( $filtered ) && '' !== (string) $filtered ? (string) $filtered : $coupon_code;
					}
					$coupon_exists = function_exists( 'wc_get_coupon_id_by_code' )
						? (int) wc_get_coupon_id_by_code( $coupon_code )
						: 0;
				} while ( $coupon_exists );
				$coupon = new WC_Coupon();
				$coupon->set_code( $coupon_code );
				$today        = (int) current_time( 'timestamp' );
				$date_expires = ( $data->get_params( 'coupon_unique_date_expires' )[0] ) ? ( ( $data->get_params( 'coupon_unique_date_expires' )[0] + 1 ) * 86400 + $today ) : '';
				$coupon->set_amount( $data->get_params( 'coupon_unique_amount' )[0] );
				$coupon->set_date_expires( $date_expires );
				$coupon->set_discount_type( $data->get_params( 'coupon_unique_discount_type' )[0] );
				$coupon->set_individual_use( $data->get_params( 'coupon_unique_individual_use' )[0] );
				if ( $data->get_params( 'coupon_unique_product_ids' )[0] ) {
					$coupon->set_product_ids( $data->get_params( 'coupon_unique_product_ids' )[0] );
				}
				if ( $data->get_params( 'coupon_unique_excluded_product_ids' )[0] ) {
					$coupon->set_excluded_product_ids( $data->get_params( 'coupon_unique_excluded_product_ids' )[0] );
				}
				$coupon->set_usage_limit( $data->get_params( 'coupon_unique_usage_limit' )[0] );
				$coupon->set_usage_limit_per_user( $data->get_params( 'coupon_unique_usage_limit_per_user' )[0] );
				$coupon->set_limit_usage_to_x_items( $data->get_params( 'coupon_unique_limit_usage_to_x_items' )[0] );
				$coupon->set_free_shipping( $data->get_params( 'coupon_unique_free_shipping' )[0] );
				$coupon->set_product_categories( $data->get_params( 'coupon_unique_product_categories' )[0] );
				$coupon->set_excluded_product_categories( $data->get_params( 'coupon_unique_excluded_product_categories' )[0] );
				$coupon->set_exclude_sale_items( $data->get_params( 'coupon_unique_exclude_sale_items' )[0] );
				$coupon->set_minimum_amount( $data->get_params( 'coupon_unique_minimum_amount' )[0] );
				$coupon->set_maximum_amount( $data->get_params( 'coupon_unique_maximum_amount' )[0] );
				if ( $data->get_params( 'coupon_unique_email_restrictions' )[0] ) {
					$coupon->set_email_restrictions( array( $email ) );
				}
				$coupon->update_meta_data( 'wtypc_unique_coupon', $order->get_id() );
				$created = $coupon;
				$coupon->save();
				if ( ! $coupon->get_id() ) {
					throw new RuntimeException( 'Unique coupon could not be created.' );
				}
				$coupon_code = $coupon->get_code();
				break;
			default:
				break;
		}

		do_action( 'wtypc_created_order_coupon', $coupon_code, $order, $created );

		return $coupon_code;
	}

	/**
	 * Disable a unique coupon that could not be recorded on its order.
	 *
	 * @param WC_Order       $order   Order object.
	 * @param WC_Coupon|null $created Newly created unique coupon.
	 * @param Throwable      $error   Failure cause.
	 */
	protected static function rollback_order_coupon( $order, $created, $error ) {
		try {
			if ( $created instanceof WC_Coupon && $created->get_id() ) {
				$coupon = self::disable_unique_coupon( $created );
				$coupon->save();

				$stored = self::refresh_order_coupon_meta( $order );
				if ( $stored && wc_format_coupon_code( $stored ) === $created->get_code() ) {
					$order->update_meta_data( 'woo_thank_you_page_coupon_code', '' );
					$order->save_meta_data();
				}
			} elseif ( $order->get_id() ) {
				self::refresh_order_coupon_meta( $order );
			}
		} catch ( Throwable $rollback_error ) {
			wc_get_logger()->error( $rollback_error->getMessage(), array( 'source' => 'wtypc' ) );
		}

		$message = apply_filters( 'wtypc_coupon_issue_error_message', $error->getMessage(), $order, $error );
		wc_get_logger()->error( sprintf( 'Order #%d coupon issuance failed: %s', $order->get_id(), $message ), array( 'source' => 'wtypc' ) );
		do_action( 'wtypc_rolled_back_order_coupon', $order, $created, $error );
	}
}

if ( ! class_exists( 'WTYPC_F_FUNCTIONS', false ) ) {
	class_alias( 'WTYPC_Functions', 'WTYPC_F_FUNCTIONS' );
}
