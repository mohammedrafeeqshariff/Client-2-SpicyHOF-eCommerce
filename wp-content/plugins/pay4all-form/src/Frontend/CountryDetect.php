<?php
namespace Pay4All\Form\Frontend;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Lightweight AJAX endpoint : maps the visitor IP to an ISO-3166 country
 * code, used by form.js to pre-select the country picker on multi-country
 * order forms.
 *
 * Detection chain (fastest / most reliable first) :
 *   1. Cloudflare header `HTTP_CF_IPCOUNTRY` - free, zero extra latency
 *      when the site is behind Cloudflare.
 *   2. Legacy PHP GeoIP extension (if the host still ships it).
 *   3. Public ip-api.com endpoint - free, no key, 45 req / min per
 *      SERVER IP. Wrapped in a 24 h WP transient keyed by client IP so
 *      the API is only hit once per (visitor, day).
 *
 * Endpoint is called AFTER the page is rendered, from form.js, so full-page
 * caches (WP Rocket, LiteSpeed, Cloudflare APO...) keep working : the HTML
 * is identical for every visitor, only the tiny AJAX response varies.
 */
final class CountryDetect {

	public const ACTION       = 'p4all_form_detect_country';
	private const CACHE_PFX   = 'p4all_form_ipcc_';
	private const CACHE_TTL   = DAY_IN_SECONDS;
	// ip-api.com hard timeout : the caller (form.js) treats a timeout as
	// "unknown country" and leaves the picker empty, so a slow response
	// must never hold the browser hostage.
	private const HTTP_TIMEOUT = 2;

	public static function register() : void {
		add_action( 'wp_ajax_'        . self::ACTION, [ self::class, 'handle' ] );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, [ self::class, 'handle' ] );
	}

	public static function handle() : void {
		// No nonce check : this endpoint returns non-secret geodata that
		// the visitor could obtain themselves by hitting any public GeoIP
		// service. Keeping it nonce-free means it works on cached pages
		// where the nonce might be stale.
		$ip = self::client_ip();
		if ( $ip === '' || self::is_private_ip( $ip ) ) {
			wp_send_json_success( [ 'country' => '' ] );
		}

		// 1) Cloudflare header - trusted when the request actually comes
		//    from Cloudflare (checked via reverse-proxy IP whitelist would
		//    be nicer, but the header is set BY Cloudflare regardless, so
		//    a spoofed value would need direct access to the origin - if
		//    the origin isn't hidden, this feature isn't the biggest issue).
		$cf = isset( $_SERVER['HTTP_CF_IPCOUNTRY'] )
			? strtoupper( sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) )
			: '';
		if ( self::is_valid_iso2( $cf ) ) {
			wp_send_json_success( [ 'country' => $cf ] );
		}

		// 2) Per-IP transient cache. Even a "no result" is cached to avoid
		//    hammering the API for IPs it can't resolve.
		$cache_key = self::CACHE_PFX . md5( $ip );
		$cached    = get_transient( $cache_key );
		if ( is_string( $cached ) ) {
			wp_send_json_success( [ 'country' => $cached ] );
		}

		// 3) Legacy geoip_country_code_by_name() when the extension is
		//    installed (rare on modern PHP, but zero-latency when present).
		if ( function_exists( 'geoip_country_code_by_name' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- extension throws a warning on unknown IPs, we treat that as "no result".
			$iso = @geoip_country_code_by_name( $ip );
			if ( is_string( $iso ) && self::is_valid_iso2( strtoupper( $iso ) ) ) {
				$iso = strtoupper( $iso );
				set_transient( $cache_key, $iso, self::CACHE_TTL );
				wp_send_json_success( [ 'country' => $iso ] );
			}
		}

		// 4) ip-api.com fallback. Response shape :
		//    { "status":"success", "countryCode":"CH" }  on success
		//    { "status":"fail",    "message":"private range" }  on failure
		$url = 'http://ip-api.com/json/' . rawurlencode( $ip ) . '?fields=status,countryCode';
		$res = wp_remote_get( $url, [
			'timeout' => self::HTTP_TIMEOUT,
			'headers' => [ 'Accept' => 'application/json' ],
		] );
		$iso = '';
		if ( ! is_wp_error( $res ) && (int) wp_remote_retrieve_response_code( $res ) === 200 ) {
			$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( is_array( $body ) && ( $body['status'] ?? '' ) === 'success' ) {
				$cc = strtoupper( (string) ( $body['countryCode'] ?? '' ) );
				if ( self::is_valid_iso2( $cc ) ) { $iso = $cc; }
			}
		}
		// Cache the result (empty string included) so a failing IP won't
		// re-hit the API for the next 24 hours from the same visitor.
		set_transient( $cache_key, $iso, self::CACHE_TTL );
		wp_send_json_success( [ 'country' => $iso ] );
	}

	/**
	 * Best-effort client IP resolution. Trusts Cloudflare / X-Forwarded-For
	 * headers only in the standard reverse-proxy order ; the last hop
	 * ($_SERVER['REMOTE_ADDR']) is authoritative if no proxy header is set.
	 */
	private static function client_ip() : string {
		// Each $_SERVER read is wrapped in wp_unslash + sanitize_text_field
		// on the SAME line as the access itself, so Plugin Check (wp.org
		// §7) sees the sanitization in the same expression that reads the
		// raw input.
		$candidates = [];
		if ( isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$candidates[] = sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
		}
		if ( isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			// XFF can carry a chain "client, proxy1, proxy2" - take the
			// first (real client) entry.
			$xff   = sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
			$parts = explode( ',', $xff );
			$candidates[] = trim( (string) $parts[0] );
		}
		if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$candidates[] = sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) );
		}
		foreach ( $candidates as $ip ) {
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) { return $ip; }
		}
		return '';
	}

	/** Skip lookups on private / reserved ranges - loopback, RFC1918, etc. */
	private static function is_private_ip( string $ip ) : bool {
		return ! filter_var(
			$ip,
			FILTER_VALIDATE_IP,
			FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
		);
	}

	/** ISO-3166-1 alpha-2 = exactly two uppercase A-Z letters. */
	private static function is_valid_iso2( string $s ) : bool {
		return (bool) preg_match( '/^[A-Z]{2}$/', $s );
	}
}
