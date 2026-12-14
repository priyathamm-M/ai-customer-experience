<?php
/**
 * TEST FIXTURE ONLY (mu-plugin on the test site): simulates the GitHub REST API and
 * release-asset downloads for repository test-owner/ai-customer-experience, because
 * the test environment cannot reach api.github.com. Responses use GitHub's JSON format.
 * Scenario is controlled by the option "aicxa_test_gh".
 */
define( 'AICXA_UPDATE_REPOSITORY', 'https://github.com/test-owner/ai-customer-experience/' );

add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) {
		$api   = 'https://api.github.com/repos/test-owner/ai-customer-experience';
		$dl    = 'https://github.com/test-owner/ai-customer-experience/releases/download/';
		if ( 0 !== strpos( $url, $api ) && 0 !== strpos( $url, $dl ) ) {
			return $pre;
		}
		$log   = get_option( 'aicxa_test_gh_log', array() );
		$log[] = array( 'url' => $url, 'ua' => isset( $args['user-agent'] ) ? $args['user-agent'] : '' );
		update_option( 'aicxa_test_gh_log', $log, false );

		$cfg  = wp_parse_args( get_option( 'aicxa_test_gh', array() ), array( 'tag' => 'v1.1.1', 'asset' => 'ai-customer-experience.zip', 'prerelease' => false, 'zip' => '/home/claude/rc11/gh/ai-customer-experience-1.1.1.zip', 'src' => '/home/claude/rc11/gh/src111/ai-customer-experience' ) );
		$json = function ( $data, $code = 200 ) {
			return array( 'headers' => array( 'content-type' => 'application/json' ), 'body' => wp_json_encode( $data ), 'response' => array( 'code' => $code, 'message' => 200 === $code ? 'OK' : 'Not Found' ), 'cookies' => array(), 'filename' => null );
		};
		$path = substr( strtok( $url, '?' ), strlen( $api ) );

		// Release asset download (WordPress streams it to a temporary file).
		if ( 0 === strpos( $url, $dl ) ) {
			$expected = $dl . $cfg['tag'] . '/' . $cfg['asset'];
			if ( $url !== $expected || ! file_exists( $cfg['zip'] ) ) {
				return $json( array( 'message' => 'Not Found' ), 404 );
			}
			if ( ! empty( $args['stream'] ) && ! empty( $args['filename'] ) ) {
				copy( $cfg['zip'], $args['filename'] );
				return array( 'headers' => array( 'content-type' => 'application/zip' ), 'body' => '', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => $args['filename'] );
			}
			return array( 'headers' => array(), 'body' => file_get_contents( $cfg['zip'] ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
		}

		$release = array(
			'tag_name'    => $cfg['tag'],
			'name'        => $cfg['tag'],
			'draft'       => false,
			'prerelease'  => (bool) $cfg['prerelease'],
			'created_at'  => '2026-12-14T10:00:00Z',
			'body'        => "### Changes\n* Test release.",
			'zipball_url' => $api . '/zipball/' . $cfg['tag'],
			'assets'      => $cfg['asset'] ? array(
				array(
					'name'                 => $cfg['asset'],
					'url'                  => $api . '/releases/assets/1',
					'browser_download_url' => $dl . $cfg['tag'] . '/' . $cfg['asset'],
					'download_count'       => 3,
				),
			) : array(),
		);
		if ( '/releases/latest' === $path ) {
			// GitHub's "latest" endpoint never returns pre-releases.
			return $cfg['prerelease'] ? $json( array( 'message' => 'Not Found' ), 404 ) : $json( $release );
		}
		if ( '/releases' === $path ) {
			return $json( array( $release ) );
		}
		if ( 0 === strpos( $path, '/contents/' ) ) {
			$file = $cfg['src'] . '/' . basename( substr( $path, 10 ) );
			if ( ! file_exists( $file ) ) {
				return $json( array( 'message' => 'Not Found' ), 404 );
			}
			// The files at a tag carry that tag's version; the main branch carries unreleased 9.9.9.
			parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
			$ver  = ( isset( $q['ref'] ) && in_array( $q['ref'], array( 'main', 'master', 'v9.9.9' ), true ) ) ? '9.9.9' : ltrim( $cfg['tag'], 'v' );
			$text = preg_replace( array( '/(\* Version:\s+)[0-9.]+/', '/(Stable tag:\s+)[0-9.]+/' ), '${1}' . $ver, file_get_contents( $file ) );
			return $json( array( 'encoding' => 'base64', 'content' => base64_encode( $text ) ) );
		}
		if ( '/commits' === $path ) {
			return $json( array( array( 'commit' => array( 'author' => array( 'date' => '2026-12-14T10:00:00Z' ) ) ) ) );
		}
		if ( '/tags' === $path ) {
			// An unreleased higher tag, as exists before a release is published.
			return $json( array( array( 'name' => 'v9.9.9', 'zipball_url' => $api . '/zipball/v9.9.9', 'commit' => array( 'sha' => 'abc' ) ) ) );
		}
		if ( 0 === strpos( $path, '/branches/' ) ) {
			return $json( array( 'name' => substr( $path, 10 ), 'commit' => array( 'sha' => 'def', 'commit' => array( 'author' => array( 'date' => '2026-12-14T10:00:00Z' ) ) ) ) );
		}
		return $json( array( 'message' => 'Not Found' ), 404 );
	},
	10,
	3
);
