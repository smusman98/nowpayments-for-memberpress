<?php
/**
 * View: admin/gateways/nowpayments/options.php
 *
 * @package NOWPayments_MemberPress
 * @var MeprNowPaymentsGateway $gateway
 * @var MeprOptions            $options
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

$mepr_options     = MeprOptions::fetch();
$integrations_str = $mepr_options->integrations_str;
$gateway_id       = $gateway->id;
?>

<div class="mepr-nowpayments-options-form">
	<table class="form-table">
		<!-- Sandbox Toggle -->
		<tr>
			<th scope="row">
				<label for="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][sandbox]" ) ); ?>">
					<?php esc_html_e( 'Sandbox Mode', 'nowpayments-memberpress' ); ?>
				</label>
			</th>
			<td>
				<input type="checkbox"
						id="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][sandbox]" ) ); ?>"
						name="<?php echo esc_attr( "{$integrations_str}[{$gateway_id}][sandbox]" ); ?>"
						value="1"
						<?php checked( $gateway->settings->sandbox ); ?> />
				<label for="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][sandbox]" ) ); ?>">
					<?php esc_html_e( 'Enable Sandbox Mode', 'nowpayments-memberpress' ); ?>
				</label>
				<p class="description">
					<?php esc_html_e( 'Enable this to use NOWPayments Sandbox for testing.', 'nowpayments-memberpress' ); ?>
				</p>
			</td>
		</tr>

		<!-- Live API Key -->
		<tr>
			<th scope="row">
				<label for="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][live_api_key]" ) ); ?>">
					<?php esc_html_e( 'Live API Key', 'nowpayments-memberpress' ); ?>
					<span class="mepr-required">*</span>
				</label>
			</th>
			<td>
				<input type="password"
						id="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][live_api_key]" ) ); ?>"
						name="<?php echo esc_attr( "{$integrations_str}[{$gateway_id}][live_api_key]" ); ?>"
						value="<?php echo esc_attr( $gateway->settings->live_api_key ); ?>"
						class="regular-text" />
				<p class="description">
					<?php
					printf(
						/* translators: %s: URL to NOWPayments account settings */
						esc_html__( 'Get your API Key from: %s', 'nowpayments-memberpress' ),
						'<a href="https://account.nowpayments.io/store-settings" target="_blank">https://account.nowpayments.io/store-settings</a>'
					);
					?>
				</p>
			</td>
		</tr>

		<!-- Live IPN Secret Key -->
		<tr>
			<th scope="row">
				<label for="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][live_ipn_key]" ) ); ?>">
					<?php esc_html_e( 'Live IPN Secret Key', 'nowpayments-memberpress' ); ?>
				</label>
			</th>
			<td>
				<input type="text"
						id="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][live_ipn_key]" ) ); ?>"
						name="<?php echo esc_attr( "{$integrations_str}[{$gateway_id}][live_ipn_key]" ); ?>"
						value="<?php echo esc_attr( $gateway->settings->live_ipn_key ); ?>"
						class="regular-text" />
				<p class="description">
					<?php
					printf(
						/* translators: %s: URL to NOWPayments account settings */
						esc_html__( 'Get your IPN Secret Key from: %s', 'nowpayments-memberpress' ),
						'<a href="https://account.nowpayments.io/store-settings" target="_blank">https://account.nowpayments.io/store-settings</a>'
					);
					?>
				</p>
			</td>
		</tr>

		<!-- Sandbox API Key -->
		<tr>
			<th scope="row">
				<label for="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][sandbox_api_key]" ) ); ?>">
					<?php esc_html_e( 'Sandbox API Key', 'nowpayments-memberpress' ); ?>
				</label>
			</th>
			<td>
				<input type="password"
						id="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][sandbox_api_key]" ) ); ?>"
						name="<?php echo esc_attr( "{$integrations_str}[{$gateway_id}][sandbox_api_key]" ); ?>"
						value="<?php echo esc_attr( $gateway->settings->sandbox_api_key ); ?>"
						class="regular-text" />
				<p class="description">
					<?php
					printf(
						/* translators: %s: URL to NOWPayments sandbox account settings */
						esc_html__( 'Get your Sandbox API Key from: %s', 'nowpayments-memberpress' ),
						'<a href="https://account-sandbox.nowpayments.io/store-settings" target="_blank">https://account-sandbox.nowpayments.io/store-settings</a>'
					);
					?>
				</p>
			</td>
		</tr>

		<!-- Sandbox IPN Secret Key -->
		<tr>
			<th scope="row">
				<label for="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][sandbox_ipn_key]" ) ); ?>">
					<?php esc_html_e( 'Sandbox IPN Secret Key', 'nowpayments-memberpress' ); ?>
				</label>
			</th>
			<td>
				<input type="text"
						id="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][sandbox_ipn_key]" ) ); ?>"
						name="<?php echo esc_attr( "{$integrations_str}[{$gateway_id}][sandbox_ipn_key]" ); ?>"
						value="<?php echo esc_attr( $gateway->settings->sandbox_ipn_key ); ?>"
						class="regular-text" />
				<p class="description">
					<?php
					printf(
						/* translators: %s: URL to NOWPayments sandbox account settings */
						esc_html__( 'Get your Sandbox IPN Secret Key from: %s', 'nowpayments-memberpress' ),
						'<a href="https://account-sandbox.nowpayments.io/store-settings" target="_blank">https://account-sandbox.nowpayments.io/store-settings</a>'
					);
					?>
				</p>
			</td>
		</tr>

		<!-- Webhook URL (Read-only) -->
		<tr>
			<th scope="row">
				<label for="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][webhook_url]" ) ); ?>">
					<?php esc_html_e( 'Webhook URL', 'nowpayments-memberpress' ); ?>
				</label>
			</th>
			<td>
				<input type="text"
						id="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][webhook_url]" ) ); ?>"
						name="<?php echo esc_attr( "{$integrations_str}[{$gateway_id}][webhook_url]" ); ?>"
						value="<?php echo esc_attr( $gateway->get_webhook_url() ); ?>"
						class="regular-text"
						readonly />
				<p class="description">
					<?php esc_html_e( 'Copy this URL and paste it in your NOWPayments account webhook settings.', 'nowpayments-memberpress' ); ?>
				</p>
			</td>
		</tr>

		<!-- Live Account Email (for subscriptions) -->
		<tr>
			<th scope="row">
				<label for="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][live_auth_email]" ) ); ?>">
					<?php esc_html_e( 'Live Account Email', 'nowpayments-memberpress' ); ?>
				</label>
			</th>
			<td>
				<input type="email"
						id="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][live_auth_email]" ) ); ?>"
						name="<?php echo esc_attr( "{$integrations_str}[{$gateway_id}][live_auth_email]" ); ?>"
						value="<?php echo esc_attr( $gateway->settings->live_auth_email ); ?>"
						class="regular-text" />
				<p class="description">
					<?php esc_html_e( 'Your NOWPayments account email (for automatic JWT token generation). Required for subscription plan creation.', 'nowpayments-memberpress' ); ?>
				</p>
			</td>
		</tr>

		<!-- Live Account Password -->
		<tr>
			<th scope="row">
				<label for="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][live_auth_password]" ) ); ?>">
					<?php esc_html_e( 'Live Account Password', 'nowpayments-memberpress' ); ?>
				</label>
			</th>
			<td>
				<input type="password"
						id="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][live_auth_password]" ) ); ?>"
						name="<?php echo esc_attr( "{$integrations_str}[{$gateway_id}][live_auth_password]" ); ?>"
						value="<?php echo esc_attr( $gateway->settings->live_auth_password ); ?>"
						class="regular-text" />
				<p class="description">
					<?php esc_html_e( 'Your NOWPayments account password (for automatic JWT token generation). Required for subscription plan creation.', 'nowpayments-memberpress' ); ?>
				</p>
			</td>
		</tr>

		<!-- Sandbox Account Email -->
		<tr>
			<th scope="row">
				<label for="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][sandbox_auth_email]" ) ); ?>">
					<?php esc_html_e( 'Sandbox Account Email', 'nowpayments-memberpress' ); ?>
				</label>
			</th>
			<td>
				<input type="email"
						id="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][sandbox_auth_email]" ) ); ?>"
						name="<?php echo esc_attr( "{$integrations_str}[{$gateway_id}][sandbox_auth_email]" ); ?>"
						value="<?php echo esc_attr( $gateway->settings->sandbox_auth_email ); ?>"
						class="regular-text" />
				<p class="description">
					<?php esc_html_e( 'Your NOWPayments sandbox account email (for automatic JWT token generation). Required for subscription plan creation.', 'nowpayments-memberpress' ); ?>
				</p>
			</td>
		</tr>

		<!-- Sandbox Account Password -->
		<tr>
			<th scope="row">
				<label for="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][sandbox_auth_password]" ) ); ?>">
					<?php esc_html_e( 'Sandbox Account Password', 'nowpayments-memberpress' ); ?>
				</label>
			</th>
			<td>
				<input type="password"
						id="<?php echo esc_attr( sanitize_key( "{$integrations_str}[{$gateway_id}][sandbox_auth_password]" ) ); ?>"
						name="<?php echo esc_attr( "{$integrations_str}[{$gateway_id}][sandbox_auth_password]" ); ?>"
						value="<?php echo esc_attr( $gateway->settings->sandbox_auth_password ); ?>"
						class="regular-text" />
				<p class="description">
					<?php esc_html_e( 'Your NOWPayments sandbox account password (for automatic JWT token generation). Required for subscription plan creation.', 'nowpayments-memberpress' ); ?>
				</p>
			</td>
		</tr>
	</table>
</div>
