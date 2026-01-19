<?php
/**
 * Plugin Name: NOWPayments for MemberPress
 * Plugin URI: https://wordpress.org/plugins/nowpayments-for-memberpress/
 * Author: CoderPress
 * Description: Allow MemberPress users to checkout with 300+ cryptocurrencies via NOWPayments. Supports one-time payments and lifetime memberships. Recurring subscription support available in Pro version.
 * Version: 1.0.0
 * Author URI: https://www.coderpress.co/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: nowpayments-memberpress
 * Domain Path: /languages
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * Network: false
 *
 * @package NOWPayments_MemberPress
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants.
if ( ! defined( 'NPMP_VERSION' ) ) {
	define( 'NPMP_VERSION', '1.0.0' );
}

if ( ! defined( 'NPMP_PLUGIN_FILE' ) ) {
	define( 'NPMP_PLUGIN_FILE', __FILE__ );
}

if ( ! defined( 'NPMP_PLUGIN_DIR' ) ) {
	define( 'NPMP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}

if ( ! defined( 'NPMP_PLUGIN_URL' ) ) {
	define( 'NPMP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}

/**
 * Check if MemberPress is active.
 *
 * @return bool
 */
function npmp_check_memberpress() {
	if ( ! class_exists( 'MeprBaseRealGateway' ) ) {
		add_action( 'admin_notices', 'npmp_memberpress_missing_notice' );
		return false;
	}
	return true;
}

/**
 * Display notice if MemberPress is not active
 */
function npmp_memberpress_missing_notice() {
	?>
	<div class="notice notice-error">
		<p>
			<?php
			printf(
				/* translators: %s: Plugin name */
				esc_html__( '%s requires MemberPress to be installed and active.', 'nowpayments-memberpress' ),
				'<strong>' . esc_html__( 'NOWPayments for MemberPress', 'nowpayments-memberpress' ) . '</strong>'
			);
			?>
		</p>
	</div>
	<?php
}

/**
 * Initialize the plugin.
 */
function npmp_init() {
	if ( ! npmp_check_memberpress() ) {
		return;
	}

	require_once NPMP_PLUGIN_DIR . 'includes/class-npmp-api.php';
	require_once NPMP_PLUGIN_DIR . 'app/gateways/MeprNowPaymentsGateway.php';

	add_filter( 'mepr_gateway_paths', 'npmp_add_gateway_path' );
	add_filter( 'mepr_view_paths', 'npmp_add_view_path' );
	add_filter( 'mepr_options_helper_payment_methods', 'npmp_filter_payment_methods_for_subscriptions', 10, 3 );
}

/**
 * Add gateway path to MemberPress.
 *
 * @param array $paths Gateway paths.
 * @return array
 */
function npmp_add_gateway_path( $paths ) {
	$paths[] = NPMP_PLUGIN_DIR . 'app/gateways';
	return $paths;
}

/**
 * Add NOWPayments views path to MemberPress view paths
 *
 * @param array $paths Array of view paths.
 * @return array
 */
function npmp_add_view_path( $paths ) {
	$paths[] = NPMP_PLUGIN_DIR . 'app/views';
	return $paths;
}

/**
 * Filter payment methods for subscriptions.
 *
 * @param array            $payment_methods Payment method IDs.
 * @param string           $field_name      Field name.
 * @param MeprProduct|null $product         Product object.
 * @return array
 */
function npmp_filter_payment_methods_for_subscriptions( $payment_methods, $field_name, $product = null ) {
	if ( ! is_array( $payment_methods ) ) {
		return $payment_methods;
	}

	if ( ! $product || ! ( $product instanceof MeprProduct ) ) {
		return $payment_methods;
	}

	$is_one_time = $product->is_one_time_payment();
	$is_lifetime = ( 'lifetime' === $product->period_type );

	if ( $is_one_time || $is_lifetime ) {
		return $payment_methods;
	}

	$has_pro_support = apply_filters( 'npmp_has_subscription_support', false );

	if ( $has_pro_support ) {
		return $payment_methods;
	}

	$mepr_options = MeprOptions::fetch();
	$all_pms      = $mepr_options->payment_methods();

	$nowpayments_ids = array();
	foreach ( $all_pms as $pm_id => $pm ) {
		if ( $pm instanceof MeprNowPaymentsGateway ) {
			$nowpayments_ids[] = $pm_id;
		}
	}

	if ( ! empty( $nowpayments_ids ) ) {
		$payment_methods = array_diff( $payment_methods, $nowpayments_ids );
		$payment_methods = array_values( $payment_methods );
	}

	return $payment_methods;
}

add_action( 'plugins_loaded', 'npmp_init', 20 );

/**
 * Enqueue NOWPayments script on all pages
 */
function npmp_enqueue_scripts() {
	$script_url  = NPMP_PLUGIN_URL . 'assets/js/nowpayments-memberpress.js';
	$script_path = NPMP_PLUGIN_DIR . 'assets/js/nowpayments-memberpress.js';

	// Check if script is already enqueued.
	$already_enqueued = wp_script_is( 'nowpayments-memberpress', 'enqueued' );

	if ( file_exists( $script_path ) && ! $already_enqueued ) {
		wp_enqueue_script(
			'nowpayments-memberpress',
			$script_url,
			array( 'jquery' ),
			NPMP_VERSION,
			true
		);
	}
}
add_action( 'wp_enqueue_scripts', 'npmp_enqueue_scripts', 999 );
