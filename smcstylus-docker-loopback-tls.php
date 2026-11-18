<?php
/**
 * Plugin Name: SMCstylus Docker Loopback TLS
 * Plugin URI: https://github.com/smcstylus/wp-mu-plugin-docker-loopback-tls
 * Description: A must-use plugin (mu-plugin) that lets WordPress in Docker call localhost and *.localhost sites on the Docker host, with certificate and hostname verification kept on against your mkcert development CA.
 * Version: 2.1.1
 * Requires at least: 5.0
 * Tested up to: 7.1
 * Requires PHP: 8.0
 * Author: Mihai Calin Simion
 * Author URI: https://smcstylus.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * SMCstylus Docker Loopback TLS – routes WordPress HTTP requests for localhost and
 * *.localhost to the Docker host gateway and trusts a development CA for them.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   GPL-2.0-or-later, see the LICENSE file
 * @link      https://github.com/smcstylus/wp-mu-plugin-docker-loopback-tls
 */

defined( 'ABSPATH' ) || exit;

/**
 * Read a setting: the constant SMC_LOOPBACK_TLS_<NAME> (wp-config.php), else the
 * environment variable of the same name, else null (not configured).
 * A constant defined as an empty string is returned as ''.
 */
function smc_loopback_tls_setting( string $name ): ?string {
	$key = 'SMC_LOOPBACK_TLS_' . $name;
	if ( defined( $key ) ) {
		return (string) constant( $key );
	}
	$env = getenv( $key );
	return ( false !== $env && '' !== $env ) ? $env : null;
}

/**
 * Return the normalized host when the URL is a local development URL
 * (localhost or *.localhost, extendable with the smc_loopback_tls_match_host filter).
 */
function smc_loopback_tls_host( string $url ): ?string {
	$host = wp_parse_url( $url, PHP_URL_HOST );
	if ( ! is_string( $host ) ) {
		return null;
	}
	$host  = strtolower( rtrim( $host, '.' ) );
	$match = 'localhost' === $host || str_ends_with( $host, '.localhost' );

	/**
	 * Filters whether a host is routed to the Docker host and checked against the development CA.
	 *
	 * @param bool   $match Default: true for localhost and *.localhost.
	 * @param string $host  Lowercase host without a trailing dot.
	 * @param string $url   The full request URL.
	 */
	return apply_filters( 'smc_loopback_tls_match_host', $match, $host, $url ) ? $host : null;
}

/** Return the readable development CA file, or null (then TLS settings are left alone). */
function smc_loopback_tls_ca_file(): ?string {
	$configured = smc_loopback_tls_setting( 'CA_FILE' );
	$candidates = null !== $configured
		? array( $configured )
		: array( '/etc/ssl/certs/mkcert-rootCA.pem', '/usr/local/share/ca-certificates/mkcert-rootCA.crt' );

	$file = null;
	foreach ( $candidates as $candidate ) {
		if ( '' !== $candidate && is_readable( $candidate ) ) {
			$file = $candidate;
			break;
		}
	}

	/**
	 * Filters the development CA file (PEM). Return null or '' to leave TLS settings untouched.
	 *
	 * @param string|null $file Readable CA file found, or null.
	 */
	$file = apply_filters( 'smc_loopback_tls_ca_file', $file );
	return ( is_string( $file ) && '' !== $file && is_readable( $file ) ) ? $file : null;
}

/**
 * Return the IPv4 address of the Docker host, or null (then no routing is done).
 *
 * Order: SMC_LOOPBACK_TLS_GATEWAY (host name or IPv4), else host.docker.internal,
 * else, inside a container only, the default route (/proc/net/route, the Linux bridge gateway).
 * The result can be changed with the smc_loopback_tls_gateway filter ('' disables routing).
 */
function smc_loopback_tls_gateway(): ?string {
	$configured = smc_loopback_tls_setting( 'GATEWAY' );
	$name       = $configured ?? 'host.docker.internal';

	$ip = '';
	if ( '' !== $name ) {
		$resolved = gethostbyname( $name );
		$ip       = false !== filter_var( $resolved, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ? $resolved : '';
	}

	// Auto-detection only inside a container and only when the gateway was not configured
	// (outside Docker the default route is a LAN router, never the right target).
	$in_container = file_exists( '/.dockerenv' ) || file_exists( '/run/.containerenv' );
	if ( '' === $ip && null === $configured && $in_container && is_readable( '/proc/net/route' ) ) {
		foreach ( (array) file( '/proc/net/route', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
			$cols = preg_split( '/\s+/', trim( $line ) );
			if ( is_array( $cols ) && count( $cols ) > 2 && '00000000' === $cols[1] && 8 === strlen( $cols[2] ) ) {
				$ip = long2ip( (int) hexdec( implode( '', array_reverse( str_split( $cols[2], 2 ) ) ) ) );
				break;
			}
		}
	}

	/**
	 * Filters the Docker host IPv4 address used for routing. Return '' to disable routing.
	 *
	 * @param string $ip Detected IPv4 address, or ''.
	 */
	$ip = apply_filters( 'smc_loopback_tls_gateway', $ip );
	return ( is_string( $ip ) && false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) ? $ip : null;
}

// Verification always stays ON; the development CA is only added for matching hosts.
add_filter(
	'http_request_args',
	static function ( $args, $url ) {
		if ( null === smc_loopback_tls_host( (string) $url ) ) {
			return $args;
		}

		$ca_file = smc_loopback_tls_ca_file();
		if ( null !== $ca_file ) {
			$args['sslverify']       = true;
			$args['sslcertificates'] = $ca_file;
		}
		return $args;
	},
	10,
	2
);

// Send matching hosts to the Docker host instead of the container's own loopback.
add_action(
	'http_api_curl',
	static function ( $handle, $parsed_args, $url ) {
		$host = smc_loopback_tls_host( (string) $url );
		if ( null === $host || ! defined( 'CURLOPT_RESOLVE' ) ) {
			return;
		}

		$gateway = smc_loopback_tls_gateway();
		if ( null === $gateway ) {
			return;
		}
		$port = wp_parse_url( (string) $url, PHP_URL_PORT );
		if ( ! is_int( $port ) || $port <= 0 ) {
			$port = 'https' === strtolower( (string) wp_parse_url( (string) $url, PHP_URL_SCHEME ) ) ? 443 : 80;
		}

		curl_setopt( $handle, CURLOPT_RESOLVE, array( $host . ':' . $port . ':' . $gateway ) );
	},
	10,
	3
);
