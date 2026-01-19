<?php
/**
 * NOWPayments API
 *
 * @package NOWPayments_MemberPress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * NPMP_API
 */
class NPMP_API {

	/**
	 * Live mode.
	 *
	 * @var bool
	 */
	private $is_live;

	/**
	 * API endpoint.
	 *
	 * @var string
	 */
	public $endpoint;

	/**
	 * Payment URL.
	 *
	 * @var string
	 */
	private $payment_url;

	/**
	 * API key.
	 *
	 * @var string
	 */
	private $api_key;

	/**
	 * Authorization token.
	 *
	 * @var string
	 */
	private $auth_token;

	/**
	 * Constructor.
	 *
	 * @param bool   $is_live    Live mode.
	 * @param string $api_key    API key.
	 * @param string $auth_token Auth token.
	 */
	public function __construct( $is_live = true, $api_key = '', $auth_token = '' ) {
		$this->is_live    = $is_live;
		$this->api_key    = $api_key;
		$this->auth_token = $auth_token;

		if ( $is_live ) {
			$this->endpoint    = 'https://api.nowpayments.io/v1';
			$this->payment_url = 'https://nowpayments.io';
		} else {
			$this->endpoint    = 'https://api-sandbox.nowpayments.io/v1';
			$this->payment_url = 'https://sandbox.nowpayments.io';
		}
	}

	/**
	 * Get request headers.
	 *
	 * @param bool $include_auth     Include auth header.
	 * @param bool $include_api_key  Include API key header.
	 * @return array
	 */
	public function header( $include_auth = false, $include_api_key = true ) {
		$headers = array();

		if ( $include_api_key ) {
			$headers['x-api-key'] = $this->api_key;
		}

		if ( $include_auth ) {
			$auth_token = trim( $this->auth_token );
			if ( ! empty( $auth_token ) && strlen( $auth_token ) > 0 ) {
				$headers['Authorization'] = 'Bearer ' . $auth_token;
			}
		}

		return $headers;
	}

	/**
	 * Make API request.
	 *
	 * @param string $method         HTTP method.
	 * @param string $path           API endpoint path.
	 * @param array  $body           Request body.
	 * @param bool   $include_auth   Include auth header.
	 * @param bool   $include_api_key Include API key header.
	 * @return array|WP_Error
	 */
	public function request( $method, $path, $body = array(), $include_auth = false, $include_api_key = true ) {
		$endpoint = ( strpos( $path, 'http://' ) === 0 || strpos( $path, 'https://' ) === 0 ) ? $path : $this->endpoint . $path;

		$headers = $this->header( $include_auth, $include_api_key );

		if ( ! empty( $body ) && is_array( $body ) ) {
			$headers['Content-Type'] = 'application/json';
			$body                    = wp_json_encode( $body );
		} elseif ( empty( $body ) ) {
			$body = null;
		}

		$args = array(
			'method'  => strtoupper( $method ),
			'headers' => $headers,
			'timeout' => 30,
		);

		if ( null !== $body ) {
			$args['body'] = $body;
		}

		$response = wp_remote_request( $endpoint, $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code          = wp_remote_retrieve_response_code( $response );
		$response_body = wp_remote_retrieve_body( $response );
		$json          = json_decode( $response_body, true );

		if ( $code >= 200 && $code < 300 ) {
			return $json;
		}

		return new WP_Error(
			'api_error',
			isset( $json['message'] ) ? $json['message'] : __( 'API request failed', 'nowpayments-memberpress' ),
			array(
				'status'   => $code,
				'response' => $json,
			)
		);
	}

	/**
	 * Create off-page checkout URL.
	 *
	 * @param array $parameters Checkout parameters.
	 * @return string
	 */
	public function off_page_checkout( $parameters = array() ) {
		$parameters['apiKey'] = $this->api_key;
		$encoded_parameters   = rawurlencode( wp_json_encode( $parameters ) );

		$final_url = $this->payment_url . '/payment/?data=' . $encoded_parameters;

		return $final_url;
	}
}
