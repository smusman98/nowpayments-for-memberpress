<?php
/**
 * NOWPayments Gateway for MemberPress
 *
 * @package NOWPayments_MemberPress
 * @phpcs:ignoreFile WordPress.Files.FileName -- MemberPress gateway naming convention requirement.
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MeprNowPaymentsGateway
 */
class MeprNowPaymentsGateway extends MeprBaseRealAjaxGateway {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->key  = 'nowpayments';
		$this->name = 'NOWPayments';
		$this->icon = NPMP_PLUGIN_URL . 'assets/images/icon.png';
		$this->desc = __( 'Pay with 300+ cryptocurrencies via NOWPayments', 'nowpayments-memberpress' );
		$this->set_defaults();
		$this->has_spc_form = false;

		$this->capabilities = apply_filters(
			'npmp_gateway_capabilities',
			array(
				'process-payments',
				'process-refunds',
			)
		);

		$this->notifiers = array(
			'whk' => 'webhook_listener',
		);

		add_action( 'mepr_edit_transaction_table_after', array( __CLASS__, 'display_api_response_static' ), 10, 1 );
		
		
		do_action( 'npmp_gateway_construct', $this );
	}

	/**
	 * Check if subscription support is available.
	 *
	 * @return bool
	 */
	public function has_subscription_support() {
		return apply_filters( 'npmp_has_subscription_support', false );
	}

	/**
	 * Check if gateway supports capability.
	 *
	 * @param string $cap Capability to check.
	 * @return bool
	 */
	public function can( $cap ) {
		$subscription_caps = array(
			'create-subscriptions',
			'cancel-subscriptions',
			'update-subscriptions',
			'suspend-subscriptions',
			'resume-subscriptions',
			'subscription-trial-payment',
		);

		if ( in_array( trim( $cap ), $subscription_caps, true ) ) {
			return $this->has_subscription_support();
		}

		return parent::can( $cap );
	}

	/**
	 * Load gateway settings.
	 *
	 * @param object|array $settings Settings to load.
	 */
	public function load( $settings ) {
		$this->settings = (object) $settings;
		$this->set_defaults();

		$this->capabilities = apply_filters(
			'npmp_gateway_capabilities',
			array(
				'process-payments',
				'process-refunds',
			)
		);
	}

	/**
	 * Set default settings.
	 */
	protected function set_defaults() {
		if ( ! isset( $this->settings ) ) {
			$this->settings = array();
		}

		$this->settings = (object) array_merge(
			array(
				'gateway'               => 'MeprNowPaymentsGateway',
				'id'                    => $this->generate_id(),
				'label'                 => '',
				'use_label'             => true,
				'use_icon'              => true,
				'use_desc'              => true,
				'sandbox'               => false,
				'live_api_key'          => '',
				'live_ipn_key'          => '',
				'sandbox_api_key'       => '',
				'sandbox_ipn_key'       => '',
				'webhook_url'           => '',
				'live_auth_email'       => '',
				'live_auth_password'    => '',
				'sandbox_auth_email'    => '',
				'sandbox_auth_password' => '',
				'saved'                 => false,
			),
			(array) $this->settings
		);

		$this->id        = $this->settings->id;
		$this->label     = $this->settings->label;
		$this->use_label = $this->settings->use_label;
		$this->use_icon  = $this->settings->use_icon;
		$this->use_desc  = $this->settings->use_desc;
	}

	/**
	 * Process payment via Ajax.
	 *
	 * @param MeprProduct $prd Product.
	 * @param MeprUser $usr User.
	 * @param MeprTransaction $txn Transaction.
	 * @param MeprSubscription|null $sub Subscription.
	 * @param MeprCoupon|null $cpn Coupon.
	 */
	public function process_payment_ajax(
		MeprProduct $prd,
		MeprUser $usr,
		MeprTransaction $txn,
		$sub = null,
		$cpn = null
	) {
		try {
			// Prevent duplicate transactions
			global $wpdb;
			$mepr_db = MeprDb::fetch();
			
			$all_recent_txns = $wpdb->get_results( $wpdb->prepare(
				"SELECT id, status, trans_num, created_at FROM {$mepr_db->transactions} 
				WHERE user_id = %d AND product_id = %d AND gateway = %s 
				AND status = %s
				AND created_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
				ORDER BY created_at ASC, id ASC",
				$usr->ID,
				$prd->ID,
				$this->id,
				MeprTransaction::$pending_str
			) );
			
			// Delete duplicates, keep oldest
			if ( count( $all_recent_txns ) > 1 ) {
				$oldest_txn = $all_recent_txns[0];
				$oldest_txn_id = $oldest_txn->id;
				
				foreach ( $all_recent_txns as $check_txn ) {
					if ( $check_txn->id != $oldest_txn_id ) {
						$duplicate_txn = new MeprTransaction( $check_txn->id );
						if ( $duplicate_txn->id > 0 ) {
							$duplicate_txn->destroy();
						}
					}
				}
				
				$txn = new MeprTransaction( $oldest_txn_id );
				if ( $txn->subscription_id > 0 ) {
					$sub = $txn->subscription();
				}
				
				$existing_redirect = $txn->get_meta( 'nowpayments_redirect_url' );
				if ( ! empty( $existing_redirect ) ) {
					wp_send_json_success( $existing_redirect );
					return;
				}
			}
			
			$is_live = ! $this->is_test_mode();
			$api_key = $is_live ? $this->settings->live_api_key : $this->settings->sandbox_api_key;

			if ( empty( $api_key ) ) {
				wp_send_json_error( __( 'API key is not configured', 'nowpayments-memberpress' ) );
			}

			if ( $sub instanceof MeprSubscription ) {
				if ( ! $this->has_subscription_support() ) {
					wp_send_json_error( __( 'Recurring subscriptions require the Pro version of NOWPayments for MemberPress', 'nowpayments-memberpress' ) );
				}

				$subscription_handled = apply_filters( 'npmp_process_subscription_before_payment', false, $sub, $prd, $usr, $txn, $cpn, $this );
				if ( false === $subscription_handled ) {
					wp_send_json_error( __( 'Subscription processing failed', 'nowpayments-memberpress' ) );
				}
			}

			$parameters = $this->prepare_payment_parameters( $prd, $usr, $txn, $sub, $cpn );
			$parameters = apply_filters( 'npmp_payment_parameters_before_checkout', $parameters, $prd, $usr, $txn, $sub, $cpn, $this );

			$nowpayments = new NPMP_API( $is_live, $api_key );
			$redirect_url = $nowpayments->off_page_checkout( $parameters );

			$api_response = array(
				'redirect_url'       => $redirect_url,
				'payment_parameters' => $parameters,
				'transaction_id'     => $txn->id,
				'created_at'         => current_time( 'mysql' ),
				'is_live'            => $is_live,
				'product_id'         => $prd->ID,
				'user_id'            => $usr->ID,
			);

			if ( $sub instanceof MeprSubscription ) {
				$api_response['subscription_id'] = $sub->id;
			}

			$txn->response = wp_json_encode( $api_response );
			$txn->update_meta( 'nowpayments_payment_id', $txn->id );
			$txn->update_meta( 'nowpayments_redirect_url', $redirect_url );

			if ( $txn->id > 0 ) {
				MeprTransaction::update_partial( $txn->id, array( 'response' => $txn->response ) );
			} else {
				$txn->store();
			}

			if ( $sub instanceof MeprSubscription ) {
				$sub->update_meta( 'nowpayments_payment_id', $txn->id );
				$sub->update_meta( 'nowpayments_redirect_url', $redirect_url );
				$sub->store();
			}

			wp_send_json_success( $redirect_url );

		} catch ( Exception $e ) {
			$error_response = array(
				'error'      => true,
				'message'    => $e->getMessage(),
				'file'       => $e->getFile(),
				'line'       => $e->getLine(),
				'created_at' => current_time( 'mysql' ),
			);
			$txn->response  = wp_json_encode( $error_response );

			if ( $txn->id > 0 ) {
				MeprTransaction::update_partial( $txn->id, array( 'response' => $txn->response ) );
			}
			$txn->store();

			wp_send_json_error( $e->getMessage() );
		} catch ( Throwable $t ) {
			$error_response = array(
				'error'      => true,
				'message'    => $t->getMessage(),
				'file'       => $t->getFile(),
				'line'       => $t->getLine(),
				'created_at' => current_time( 'mysql' ),
			);
			$txn->response  = wp_json_encode( $error_response );

			if ( $txn->id > 0 ) {
				MeprTransaction::update_partial( $txn->id, array( 'response' => $txn->response ) );
			}
			$txn->store();

			wp_send_json_error( $t->getMessage() );
		}
	}

	/**
	 * Validate Ajax gateway configuration.
	 *
	 * @return bool
	 */
	public function validate_ajax_gateway(): bool {
		try {
			if ( ! isset( $this->settings ) || ! is_object( $this->settings ) ) {
				return false;
			}

			$is_live = ! $this->is_test_mode();
			$api_key = $is_live
				? ( isset( $this->settings->live_api_key ) ? $this->settings->live_api_key : '' )
				: ( isset( $this->settings->sandbox_api_key ) ? $this->settings->sandbox_api_key : '' );

			return ! empty( $api_key );
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * Prepare payment parameters.
	 *
	 * @param MeprProduct $prd Product.
	 * @param MeprUser $usr User.
	 * @param MeprTransaction $txn Transaction.
	 * @param MeprSubscription|null $sub Subscription.
	 * @param MeprCoupon|null $cpn Coupon.
	 * @return array
	 */
	protected function prepare_payment_parameters(
		MeprProduct $prd,
		MeprUser $usr,
		MeprTransaction $txn,
		$sub = null,
		$cpn = null
	) {
		$mepr_options = MeprOptions::fetch();
		$amount = (float) $txn->total;

		$parameters = array(
			'dataSource'      => 'memberpress',
			'ipnURL'          => $this->get_webhook_url(),
			'paymentCurrency' => $mepr_options->currency_code,
			'successURL'      => $this->get_success_url( $txn ),
			'cancelURL'       => $this->get_cancel_url( $txn ),
			'orderID'         => $txn->id,
			'customerName'    => trim( $usr->first_name . ' ' . $usr->last_name ),
			'customerEmail'   => $usr->user_email,
			'paymentAmount'   => number_format( $amount, 8, '.', '' ),
			'productName'     => $prd->post_title,
		);

		if ( $sub instanceof MeprSubscription && $this->has_subscription_support() ) {
			$parameters = apply_filters( 'npmp_add_subscription_parameters', $parameters, $sub, $prd, $txn );
		}

		return apply_filters( 'npmp_payment_parameters', $parameters, $txn, $sub );
	}

	/**
	 * Create subscription plan if needed.
	 *
	 * @param MeprSubscription $sub         Subscription.
	 * @param MeprProduct      $prd         Product.
	 * @param NPMP_API         $nowpayments API instance.
	 * @param bool             $is_live     Live mode.
	 * @return bool
	 */
	public function create_subscription_plan_if_needed( $sub, $prd, $nowpayments, $is_live ) {
		$result = apply_filters( 'npmp_create_subscription_plan', false, $sub, $prd, $nowpayments, $is_live, $this );
		return $result;
	}

	/**
	 * Get webhook URL.
	 *
	 * @return string
	 */
	public function get_webhook_url() {
		if ( ! empty( $this->settings->webhook_url ) ) {
			return $this->settings->webhook_url;
		}

		return add_query_arg(
			array(
				'mepr_nowpayments_webhook' => '1',
				'gateway_id'               => $this->id,
			),
			home_url( '/' )
		);
	}

	/**
	 * Get success URL.
	 *
	 * @param MeprTransaction $txn Transaction.
	 * @return string
	 */
	protected function get_success_url( $txn ) {
		$mepr_options = MeprOptions::fetch();
		return $mepr_options->thankyou_page_url() . "?trans_num={$txn->trans_num}";
	}

	/**
	 * Get cancel URL.
	 *
	 * @param MeprTransaction $txn Transaction.
	 * @return string
	 */
	protected function get_cancel_url( $txn ) {
		$mepr_options = MeprOptions::fetch();
		$product      = $txn->product();
		return $mepr_options->account_page_url() . "?action=update&pid={$product->ID}";
	}

	/**
	 * Webhook listener.
	 */
	public function webhook_listener() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Webhook endpoint, no nonce needed.
		if ( ! isset( $_GET['mepr_nowpayments_webhook'] ) || sanitize_text_field( wp_unslash( $_GET['mepr_nowpayments_webhook'] ) ) !== '1' ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Webhook endpoint, no nonce needed.
		$gateway_id = isset( $_GET['gateway_id'] ) ? sanitize_text_field( wp_unslash( $_GET['gateway_id'] ) ) : '';

		if ( empty( $gateway_id ) ) {
			status_header( 400 );
			wp_die( 'Missing gateway ID' );
		}

		$mepr_options = MeprOptions::fetch();
		$gateway      = $mepr_options->payment_method( $gateway_id );

		if ( ! $gateway || ! ( $gateway instanceof MeprNowPaymentsGateway ) ) {
			status_header( 404 );
			wp_die( 'Gateway not found' );
		}

		$request_json = file_get_contents( 'php://input' );
		$request_data = json_decode( $request_json, true );

		if ( json_last_error() !== JSON_ERROR_NONE ) {
			status_header( 400 );
			wp_die( 'Invalid JSON' );
		}

		$ipn_secret = $gateway->is_test_mode()
			? $gateway->settings->sandbox_ipn_key
			: $gateway->settings->live_ipn_key;

		if ( ! empty( $ipn_secret ) ) {
			if ( ! $gateway->verify_ipn_signature( $request_json, $request_data, $ipn_secret ) ) {
				status_header( 401 );
				wp_die( 'Invalid signature' );
			}
		}

		$gateway->process_webhook( $request_data );

		status_header( 200 );
		wp_die( 'OK' );
	}

	/**
	 * Verify IPN signature.
	 *
	 * @param string $request_json Raw JSON.
	 * @param array  $request_data Decoded data.
	 * @param string $ipn_secret   IPN secret key.
	 * @return bool
	 */
	protected function verify_ipn_signature( $request_json, $request_data, $ipn_secret ) {
		if ( ! isset( $_SERVER['HTTP_X_NOWPAYMENTS_SIG'] ) ) {
			return false;
		}

		$received_hmac   = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_NOWPAYMENTS_SIG'] ) );
		$sorted_data     = $this->sort_array_recursive( $request_data );
		$sorted_json     = wp_json_encode( $sorted_data, JSON_UNESCAPED_SLASHES );
		$calculated_hmac = hash_hmac( 'sha512', $sorted_json, trim( $ipn_secret ) );

		return hash_equals( $calculated_hmac, $received_hmac );
	}

	/**
	 * Sort array recursively.
	 *
	 * @param mixed $data Data to sort.
	 * @return mixed
	 */
	protected function sort_array_recursive( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}

		ksort( $data );
		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) ) {
				$data[ $key ] = $this->sort_array_recursive( $value );
			}
		}

		return $data;
	}

	/**
	 * Process webhook data.
	 *
	 * @param array $data Webhook data.
	 */
	protected function process_webhook( $data ) {
		$payment_status = isset( $data['payment_status'] ) ? $data['payment_status'] : '';
		$order_id       = isset( $data['order_id'] ) ? intval( $data['order_id'] ) : 0;

		if ( empty( $order_id ) ) {
			status_header( 400 );
			wp_die( 'Missing order ID' );
		}

		$txn = new MeprTransaction( $order_id );

		if ( empty( $txn->id ) ) {
			status_header( 404 );
			wp_die( 'Transaction not found' );
		}

		$_REQUEST['nowpayments_transaction'] = $txn;
		$_REQUEST['nowpayments_data']        = $data;

		switch ( strtoupper( $payment_status ) ) {
			case 'CONFIRMED':
			case 'COMPLETED':
				$this->record_payment();
				break;

			case 'FAILED':
			case 'EXPIRED':
				$this->record_payment_failure();
				break;

			case 'REFUNDED':
				$this->process_refund( $txn );
				break;
		}

		if ( isset( $data['subscription_id'] ) ) {
			do_action( 'npmp_process_subscription_webhook', $data, $this );
		}
	}

	/**
	 * Process subscription webhook.
	 *
	 * @param array $data Webhook data.
	 */
	public function process_subscription_webhook( $data ) {
		do_action( 'npmp_process_subscription_webhook_internal', $data, $this );
	}

	/**
	 * Record subscription payment.
	 */
	public function record_subscription_payment() {
		do_action( 'npmp_record_subscription_payment', $this );
	}

	/**
	 * Record successful payment.
	 *
	 * @return bool
	 */
	public function record_payment() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Internal data passed via REQUEST.
		if ( ! isset( $_REQUEST['nowpayments_transaction'] ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$txn = $_REQUEST['nowpayments_transaction'];

		if ( ! ( $txn instanceof MeprTransaction ) ) {
			return false;
		}

		if ( MeprTransaction::$complete_str === $txn->status ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Internal data, sanitized below.
		$data = isset( $_REQUEST['nowpayments_data'] ) ? wp_unslash( $_REQUEST['nowpayments_data'] ) : array();

		if ( isset( $data['payment_id'] ) && ! empty( $data['payment_id'] ) ) {
			$txn->trans_num = sanitize_text_field( $data['payment_id'] );
		}

		$txn->status   = MeprTransaction::$complete_str;
		$txn->txn_type = MeprTransaction::$payment_str;
		$txn->store();

		$sub = $txn->subscription();
		if ( $sub instanceof MeprSubscription ) {
			do_action( 'npmp_activate_subscription', $txn, $sub, $this );
		}

		$upgrade   = $txn->is_upgrade();
		$downgrade = $txn->is_downgrade();
		$event_txn = $txn->maybe_cancel_old_sub();

		$prd = $txn->product();
		if ( 'lifetime' === $prd->period_type ) {
			if ( $upgrade ) {
				$this->upgraded_sub( $txn, $event_txn );
			} elseif ( $downgrade ) {
				$this->downgraded_sub( $txn, $event_txn );
			} else {
				$this->new_sub( $txn );
			}
		}

		MeprEvent::record( 'transaction-completed', $txn );
		MeprUtils::send_transaction_receipt_notices( $txn );

		return true;
	}

	/**
	 * Record payment failure.
	 *
	 * @return bool
	 */
	public function record_payment_failure() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Internal data passed via REQUEST.
		if ( ! isset( $_REQUEST['nowpayments_transaction'] ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$txn = $_REQUEST['nowpayments_transaction'];

		if ( ! ( $txn instanceof MeprTransaction ) ) {
			return false;
		}

		$txn->status = MeprTransaction::$failed_str;
		$txn->store();

		MeprEvent::record( 'transaction-failed', $txn );

		return true;
	}

	/**
	 * Process refund.
	 *
	 * @param MeprTransaction $txn Transaction.
	 */
	public function process_refund( $txn ) {
		$txn->status = MeprTransaction::$refunded_str;
		$txn->store();
		$this->record_refund();
	}

	/**
	 * Record refund.
	 */
	public function record_refund() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		if ( isset( $_REQUEST['nowpayments_transaction'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			$txn = $_REQUEST['nowpayments_transaction'];
			if ( $txn instanceof MeprTransaction ) {
				$txn->status = MeprTransaction::$refunded_str;
				$txn->store();
				MeprEvent::record( 'transaction-refunded', $txn );
			}
		}
	}

	/**
	 * Cancel subscription.
	 *
	 * @param int $subscription_id Subscription ID.
	 */
	public function process_cancel_subscription( $subscription_id ) {
		do_action( 'npmp_process_cancel_subscription', $subscription_id, $this );
	}

	/**
	 * Record subscription cancellation.
	 */
	public function record_cancel_subscription() {
		do_action( 'npmp_record_cancel_subscription', $this );
	}

	/**
	 * Suspend subscription.
	 *
	 * @param int $subscription_id Subscription ID.
	 */
	public function process_suspend_subscription( $subscription_id ) {
		do_action( 'npmp_process_suspend_subscription', $subscription_id, $this );
	}

	/**
	 * Record subscription suspension.
	 */
	public function record_suspend_subscription() {
		do_action( 'npmp_record_suspend_subscription', $this );
	}

	/**
	 * Resume subscription.
	 *
	 * @param int $subscription_id Subscription ID.
	 */
	public function process_resume_subscription( $subscription_id ) {
		do_action( 'npmp_process_resume_subscription', $subscription_id, $this );
	}

	/**
	 * Record subscription resumption.
	 */
	public function record_resume_subscription() {
		do_action( 'npmp_record_resume_subscription', $this );
	}

	/**
	 * Update subscription.
	 *
	 * @param int $subscription_id Subscription ID.
	 */
	public function process_update_subscription( $subscription_id ) {
		do_action( 'npmp_process_update_subscription', $subscription_id, $this );
	}

	/**
	 * Record update subscription.
	 */
	public function record_update_subscription() {
		do_action( 'npmp_record_update_subscription', $this );
	}

	/**
	 * Process create subscription.
	 *
	 * @param MeprTransaction $transaction Transaction.
	 */
	public function process_create_subscription( $transaction ) {
		do_action( 'npmp_process_create_subscription', $transaction, $this );
	}

	/**
	 * Record create subscription.
	 */
	public function record_create_subscription() {
		do_action( 'npmp_record_create_subscription', $this );
	}

	/**
	 * Enqueue payment form scripts.
	 */
	public function enqueue_payment_form_scripts() {
		// Script enqueued from main plugin file.
	}

	
	/**
	 * Validate payment form.
	 *
	 * @param array $errors Errors array.
	 * @return array
	 */
	public function validate_payment_form( $errors ) {
		return $errors;
	}

	/**
	 * Display update account form.
	 *
	 * @param int $subscription_id Subscription ID.
	 * @param array $errors Errors.
	 * @param string $message Message.
	 */
	public function display_update_account_form( $subscription_id, $errors = array(), $message = '' ) {
		?>
		<div class="mepr-nowpayments-update-account-form">
			<?php if ( ! empty( $message ) ) : ?>
				<div class="mepr-message mepr-success"><?php echo esc_html( $message ); ?></div>
			<?php endif; ?>
			<?php if ( ! empty( $errors ) ) : ?>
				<div class="mepr-error"><?php echo esc_html( implode( '<br>', $errors ) ); ?></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Account updates are handled through the NOWPayments dashboard.', 'nowpayments-memberpress' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Validate update account form.
	 *
	 * @param array $errors Errors array.
	 * @return array
	 */
	public function validate_update_account_form( $errors = array() ) {
		return $errors;
	}

	/**
	 * Process update account form.
	 *
	 * @param int $subscription_id Subscription ID.
	 */
	public function process_update_account_form( $subscription_id ) {
		// Not implemented.
	}

	/**
	 * Check if test mode.
	 *
	 * @return bool
	 */
	public function is_test_mode() {
		return isset( $this->settings->sandbox ) && $this->settings->sandbox;
	}

	/**
	 * Display options form.
	 */
	public function display_options_form() {
		MeprView::render(
			'/admin/gateways/nowpayments/options',
			array(
				'gateway' => $this,
				'options' => MeprOptions::fetch(),
			)
		);
	}

	/**
	 * Validate options form.
	 *
	 * @param array $errors Errors array.
	 * @return array
	 */
	public function validate_options_form( $errors ) {
		$mepr_options = MeprOptions::fetch();

		// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- MemberPress handles nonce verification. All inputs sanitized below.
		$live_api_key = isset( $_POST[ $mepr_options->integrations_str ][ $this->id ]['live_api_key'] )
			? sanitize_text_field( wp_unslash( $_POST[ $mepr_options->integrations_str ][ $this->id ]['live_api_key'] ) )
			: '';

		if ( empty( $live_api_key ) ) {
			$errors[] = __( 'Live API Key is required', 'nowpayments-memberpress' );
		}

		if ( isset( $_POST[ $mepr_options->integrations_str ][ $this->id ]['sandbox'] ) ) {
			$sandbox_api_key = isset( $_POST[ $mepr_options->integrations_str ][ $this->id ]['sandbox_api_key'] )
				? sanitize_text_field( wp_unslash( $_POST[ $mepr_options->integrations_str ][ $this->id ]['sandbox_api_key'] ) )
				: '';

			if ( empty( $sandbox_api_key ) ) {
				$errors[] = __( 'Sandbox API Key is required when Sandbox mode is enabled', 'nowpayments-memberpress' );
			}
		}
		// phpcs:enable

		return $errors;
	}

	/**
	 * Force SSL.
	 *
	 * @return bool
	 */
	public function force_ssl() {
		return false;
	}

	/**
	 * Display API response in admin (static method).
	 *
	 * @param MeprTransaction $txn Transaction.
	 */
	public static function display_api_response_static( $txn ) {
		$mepr_options = MeprOptions::fetch();
		$gateway      = $mepr_options->payment_method( $txn->gateway );

		if ( ! $gateway || ! ( $gateway instanceof MeprNowPaymentsGateway ) ) {
			return;
		}

		$gateway->display_api_response( $txn );
	}

	/**
	 * Display API response in admin.
	 *
	 * @param MeprTransaction $txn Transaction.
	 */
	public function display_api_response( $txn ) {
		if ( empty( $txn->response ) ) {
			?>
			<tr valign="top">
				<th scope="row"><label><?php esc_html_e( 'NOWPayments API Response:', 'nowpayments-memberpress' ); ?></label></th>
				<td>
					<div style="background: #fff3cd; padding: 10px; border: 1px solid #ffc107; border-radius: 4px;">
						<em><?php esc_html_e( 'No API response data found for this transaction. This may occur if the payment was created before API response logging was enabled.', 'nowpayments-memberpress' ); ?></em>
					</div>
				</td>
			</tr>
			<?php
			return;
		}

		$response = json_decode( $txn->response, true );
		if ( ! $response || ! is_array( $response ) ) {
			?>
			<tr valign="top">
				<th scope="row"><label><?php esc_html_e( 'NOWPayments API Response:', 'nowpayments-memberpress' ); ?></label></th>
				<td>
					<div style="background: #f5f5f5; padding: 15px; border: 1px solid #ddd; border-radius: 4px;">
						<strong><?php esc_html_e( 'Raw Response (Invalid JSON):', 'nowpayments-memberpress' ); ?></strong>
						<pre style="background: #fff; padding: 10px; margin-top: 10px; border: 1px solid #ccc; border-radius: 3px; overflow-x: auto;"><?php echo esc_html( $txn->response ); ?></pre>
					</div>
				</td>
			</tr>
			<?php
			return;
		}

		$is_error = isset( $response['error'] ) && true === $response['error'];

		?>
		<tr valign="top">
			<th scope="row"><label><?php esc_html_e( 'NOWPayments Payment Details:', 'nowpayments-memberpress' ); ?></label></th>
			<td>
				<div style="background: <?php echo $is_error ? '#ffe6e6' : '#f8f9fa'; ?>; padding: 20px; border: 1px solid <?php echo $is_error ? '#ff9999' : '#dee2e6'; ?>; border-radius: 6px; max-width: 800px;">
					<?php if ( $is_error ) : ?>
						<div style="color: #d63638; font-weight: bold; margin-bottom: 15px; padding: 10px; background: #fff; border-left: 4px solid #d63638; border-radius: 3px;">
							<?php esc_html_e( '⚠ Payment Creation Error', 'nowpayments-memberpress' ); ?>
						</div>
						<?php if ( isset( $response['message'] ) ) : ?>
						<div style="margin-bottom: 15px; padding: 10px; background: #fff; border-radius: 3px;">
							<strong><?php esc_html_e( 'Error:', 'nowpayments-memberpress' ); ?></strong> <?php echo esc_html( $response['message'] ); ?>
						</div>
						<?php endif; ?>
					<?php else : ?>
						<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 20px;">
							<?php if ( isset( $response['payment_parameters']['customerName'] ) ) : ?>
							<div style="padding: 12px; background: #fff; border-radius: 4px; border: 1px solid #dee2e6;">
								<div style="font-size: 11px; color: #6c757d; text-transform: uppercase; margin-bottom: 5px;"><?php esc_html_e( 'Customer Name', 'nowpayments-memberpress' ); ?></div>
								<div style="font-weight: 600; color: #212529;"><?php echo esc_html( $response['payment_parameters']['customerName'] ); ?></div>
							</div>
							<?php endif; ?>
							
							<?php if ( isset( $response['payment_parameters']['customerEmail'] ) ) : ?>
							<div style="padding: 12px; background: #fff; border-radius: 4px; border: 1px solid #dee2e6;">
								<div style="font-size: 11px; color: #6c757d; text-transform: uppercase; margin-bottom: 5px;"><?php esc_html_e( 'Customer Email', 'nowpayments-memberpress' ); ?></div>
								<div style="font-weight: 600; color: #212529;"><?php echo esc_html( $response['payment_parameters']['customerEmail'] ); ?></div>
							</div>
							<?php endif; ?>
							
							<?php if ( isset( $response['payment_parameters']['paymentAmount'] ) ) : ?>
							<div style="padding: 12px; background: #fff; border-radius: 4px; border: 1px solid #dee2e6;">
								<div style="font-size: 11px; color: #6c757d; text-transform: uppercase; margin-bottom: 5px;"><?php esc_html_e( 'Payment Amount', 'nowpayments-memberpress' ); ?></div>
								<div style="font-weight: 600; color: #212529; font-size: 18px;">
									<?php
									$amount   = floatval( $response['payment_parameters']['paymentAmount'] );
									$currency = isset( $response['payment_parameters']['paymentCurrency'] ) ? $response['payment_parameters']['paymentCurrency'] : 'USD';
									echo esc_html( $currency . ' ' . number_format( $amount, 2 ) );
									?>
								</div>
							</div>
							<?php endif; ?>
							
							<?php if ( isset( $response['payment_parameters']['paymentCurrency'] ) ) : ?>
							<div style="padding: 12px; background: #fff; border-radius: 4px; border: 1px solid #dee2e6;">
								<div style="font-size: 11px; color: #6c757d; text-transform: uppercase; margin-bottom: 5px;"><?php esc_html_e( 'Currency', 'nowpayments-memberpress' ); ?></div>
								<div style="font-weight: 600; color: #212529;"><?php echo esc_html( $response['payment_parameters']['paymentCurrency'] ); ?></div>
							</div>
							<?php endif; ?>
							
							<?php if ( isset( $response['is_live'] ) ) : ?>
							<div style="padding: 12px; background: #fff; border-radius: 4px; border: 1px solid #dee2e6;">
								<div style="font-size: 11px; color: #6c757d; text-transform: uppercase; margin-bottom: 5px;"><?php esc_html_e( 'Environment', 'nowpayments-memberpress' ); ?></div>
								<div style="font-weight: 600;">
									<span style="display: inline-block; padding: 4px 8px; border-radius: 3px; font-size: 11px; background: <?php echo $response['is_live'] ? '#d4edda' : '#fff3cd'; ?>; color: <?php echo $response['is_live'] ? '#155724' : '#856404'; ?>;">
										<?php echo $response['is_live'] ? esc_html__( 'Live', 'nowpayments-memberpress' ) : esc_html__( 'Sandbox', 'nowpayments-memberpress' ); ?>
									</span>
								</div>
							</div>
							<?php endif; ?>
							
							<?php if ( isset( $response['created_at'] ) ) : ?>
							<div style="padding: 12px; background: #fff; border-radius: 4px; border: 1px solid #dee2e6;">
								<div style="font-size: 11px; color: #6c757d; text-transform: uppercase; margin-bottom: 5px;"><?php esc_html_e( 'Created At', 'nowpayments-memberpress' ); ?></div>
								<div style="font-weight: 600; color: #212529;"><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $response['created_at'] ) ) ); ?></div>
							</div>
							<?php endif; ?>
						</div>
						
						<?php if ( isset( $response['payment_parameters']['productName'] ) ) : ?>
						<div style="margin-bottom: 15px; padding: 12px; background: #fff; border-radius: 4px; border: 1px solid #dee2e6;">
							<div style="font-size: 11px; color: #6c757d; text-transform: uppercase; margin-bottom: 5px;"><?php esc_html_e( 'Product', 'nowpayments-memberpress' ); ?></div>
							<div style="font-weight: 600; color: #212529;"><?php echo esc_html( $response['payment_parameters']['productName'] ); ?></div>
						</div>
						<?php endif; ?>
						
						<?php
						$is_subscription = isset( $response['payment_parameters']['subscription'] ) && true === $response['payment_parameters']['subscription'];
						if ( $is_subscription || isset( $response['subscription_id'] ) ) :
							?>
						<div style="margin-top: 20px; padding: 15px; background: #e7f3ff; border-left: 4px solid #0066cc; border-radius: 4px;">
							<div style="font-size: 12px; color: #0066cc; text-transform: uppercase; font-weight: 600; margin-bottom: 12px;">
								<?php esc_html_e( '📅 Subscription Details', 'nowpayments-memberpress' ); ?>
							</div>
							<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
								<?php if ( isset( $response['subscription_id'] ) ) : ?>
								<div style="padding: 10px; background: #fff; border-radius: 3px;">
									<div style="font-size: 10px; color: #6c757d; text-transform: uppercase; margin-bottom: 4px;"><?php esc_html_e( 'Subscription ID', 'nowpayments-memberpress' ); ?></div>
									<div style="font-weight: 600; color: #212529; font-family: monospace;"><?php echo esc_html( $response['subscription_id'] ); ?></div>
								</div>
								<?php endif; ?>
								
								<?php if ( isset( $response['payment_parameters']['subscriptionPlanId'] ) ) : ?>
								<div style="padding: 10px; background: #fff; border-radius: 3px;">
									<div style="font-size: 10px; color: #6c757d; text-transform: uppercase; margin-bottom: 4px;"><?php esc_html_e( 'NOWPayments Plan ID', 'nowpayments-memberpress' ); ?></div>
									<div style="font-weight: 600; color: #212529; font-family: monospace;"><?php echo esc_html( $response['payment_parameters']['subscriptionPlanId'] ); ?></div>
								</div>
								<?php endif; ?>
								
								<?php if ( isset( $response['payment_parameters']['subscriptionPeriod'] ) && isset( $response['payment_parameters']['subscriptionPeriodType'] ) ) : ?>
								<div style="padding: 10px; background: #fff; border-radius: 3px;">
									<div style="font-size: 10px; color: #6c757d; text-transform: uppercase; margin-bottom: 4px;"><?php esc_html_e( 'Billing Interval', 'nowpayments-memberpress' ); ?></div>
									<div style="font-weight: 600; color: #212529;">
										<?php
										$period      = intval( $response['payment_parameters']['subscriptionPeriod'] );
										$period_type = strtolower( $response['payment_parameters']['subscriptionPeriodType'] );
										$interval_labels = array(
											'days'   => array(
												1         => __( 'Daily', 'nowpayments-memberpress' ),
												/* translators: %d: Number of days */
												'default' => sprintf( __( 'Every %d Days', 'nowpayments-memberpress' ), $period ),
											),
											'weeks'  => array(
												1         => __( 'Weekly', 'nowpayments-memberpress' ),
												/* translators: %d: Number of weeks */
												'default' => sprintf( __( 'Every %d Weeks', 'nowpayments-memberpress' ), $period ),
											),
											'months' => array(
												1         => __( 'Monthly', 'nowpayments-memberpress' ),
												3         => __( 'Quarterly', 'nowpayments-memberpress' ),
												6         => __( 'Semi-Annually', 'nowpayments-memberpress' ),
												/* translators: %d: Number of months */
												'default' => sprintf( __( 'Every %d Months', 'nowpayments-memberpress' ), $period ),
											),
											'years'  => array(
												1         => __( 'Yearly', 'nowpayments-memberpress' ),
												/* translators: %d: Number of years */
												'default' => sprintf( __( 'Every %d Years', 'nowpayments-memberpress' ), $period ),
											),
										);

										$display_text = '';
										if ( isset( $interval_labels[ $period_type ] ) ) {
											if ( isset( $interval_labels[ $period_type ][ $period ] ) ) {
												$display_text = $interval_labels[ $period_type ][ $period ];
											} else {
												$display_text = $interval_labels[ $period_type ]['default'];
											}
										} else {
											$display_text = $period . ' ' . ucfirst( $period_type );
										}

										echo esc_html( $display_text );
										?>
									</div>
								</div>
								<?php endif; ?>
								
								<?php if ( isset( $response['payment_parameters']['subscriptionTotal'] ) ) : ?>
								<div style="padding: 10px; background: #fff; border-radius: 3px;">
									<div style="font-size: 10px; color: #6c757d; text-transform: uppercase; margin-bottom: 4px;"><?php esc_html_e( 'Recurring Amount', 'nowpayments-memberpress' ); ?></div>
									<div style="font-weight: 600; color: #212529; font-size: 16px;">
										<?php
										$sub_amount   = floatval( $response['payment_parameters']['subscriptionTotal'] );
										$sub_currency = isset( $response['payment_parameters']['paymentCurrency'] ) ? $response['payment_parameters']['paymentCurrency'] : 'USD';
										echo esc_html( $sub_currency . ' ' . number_format( $sub_amount, 2 ) );
										?>
									</div>
								</div>
								<?php endif; ?>
							</div>
						</div>
						<?php endif; ?>
					<?php endif; ?>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Process payment.
	 *
	 * @param MeprTransaction $transaction Transaction.
	 */
	public function process_payment( $transaction ) {
		// Handled via process_payment_ajax().
	}

	/**
	 * Process trial payment.
	 *
	 * @param MeprTransaction $transaction Transaction.
	 */
	public function process_trial_payment( $transaction ) {
		// Handled via subscription flow.
	}

	/**
	 * Record trial payment.
	 *
	 * @param MeprTransaction $transaction Transaction.
	 */
	public function record_trial_payment( $transaction ) {
		// Handled via subscription flow.
	}

	/**
	 * Process signup form.
	 *
	 * @param MeprTransaction $txn Transaction.
	 */
	public function process_signup_form( $txn ) {
		// Handled via process_payment_ajax().
	}

	/**
	 * Display payment page.
	 *
	 * @param MeprTransaction $txn Transaction.
	 */
	public function display_payment_page( $txn ) {
		// Handled via payment form.
	}

	/**
	 * Display payment form.
	 *
	 * @param float $amount Amount.
	 * @param object $user User.
	 * @param integer $product_id Product ID.
	 * @param integer $transaction_id Transaction ID.
	 */
	public function display_payment_form( $amount, $user, $product_id, $transaction_id ) {
		?>
		<div class="mepr-nowpayments-payment-form">
			<p><?php esc_html_e( 'You will be redirected to NOWPayments to complete your payment.', 'nowpayments-memberpress' ); ?></p>
		</div>
		<?php
	}
}
