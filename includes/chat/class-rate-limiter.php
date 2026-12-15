<?php
/**
 * Fixed-window rate limiting for the public chat endpoints.
 *
 * Counters live in transients (or the object cache when one is installed).
 * IP addresses are only used as hashed keys and are never stored in the
 * plugin tables.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rate limiter.
 */
final class AICXA_Rate_Limiter {

	/**
	 * Default limits: bucket => array( max requests, window seconds ).
	 *
	 * IP limits are deliberately generous because visitors behind one office
	 * network or mobile carrier can share an address.
	 *
	 * @return array<string,int[]>
	 */
	public static function limits() {
		$limits = array(
			'session_ip'      => array( 30, HOUR_IN_SECONDS ),
			'message_visitor' => array( 15, MINUTE_IN_SECONDS ),
			'message_day'     => array( 300, DAY_IN_SECONDS ),
			'message_ip'      => array( 120, 10 * MINUTE_IN_SECONDS ),
			'contact_visitor' => array( 5, HOUR_IN_SECONDS ),
			'contact_ip'      => array( 15, HOUR_IN_SECONDS ),
			'details_visitor' => array( 10, HOUR_IN_SECONDS ),
			'details_ip'      => array( 30, HOUR_IN_SECONDS ),
			'ping_visitor'    => array( 240, HOUR_IN_SECONDS ),
		);

		/**
		 * Filters chat rate limits.
		 *
		 * @param array<string,int[]> $limits bucket => array( max, window seconds ).
		 */
		return (array) apply_filters( 'aicxa_rate_limits', $limits );
	}

	/**
	 * Counts a request and reports whether it is allowed.
	 *
	 * @param string $bucket Bucket name from limits().
	 * @param string $key    Identity (visitor ID or IP).
	 * @return bool True when allowed.
	 */
	public static function hit( $bucket, $key ) {
		$limits = self::limits();
		if ( ! isset( $limits[ $bucket ] ) || '' === (string) $key ) {
			return true;
		}
		list( $max, $window ) = array_map( 'intval', $limits[ $bucket ] );
		if ( $max <= 0 ) {
			return true;
		}

		$name = 'aicxa_rl_' . substr( hash_hmac( 'sha256', $bucket . '|' . $key, wp_salt( 'nonce' ) ), 0, 32 );
		$now  = time();
		$data = get_transient( $name );
		if ( ! is_array( $data ) || empty( $data['reset'] ) || (int) $data['reset'] <= $now ) {
			$data = array(
				'count' => 0,
				'reset' => $now + $window,
			);
		}
		if ( (int) $data['count'] >= $max ) {
			return false;
		}
		++$data['count'];
		set_transient( $name, $data, max( 1, (int) $data['reset'] - $now ) );
		return true;
	}

	/**
	 * Client IP used for rate limiting only.
	 *
	 * REMOTE_ADDR is used by default because forwarding headers can be forged.
	 * Sites behind a trusted proxy or CDN can supply the real address with the
	 * "aicxa_client_ip" filter.
	 *
	 * @return string
	 */
	public static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filters the client IP used for chat rate limiting.
		 *
		 * @param string $ip IP address.
		 */
		$ip = (string) apply_filters( 'aicxa_client_ip', $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}
}
