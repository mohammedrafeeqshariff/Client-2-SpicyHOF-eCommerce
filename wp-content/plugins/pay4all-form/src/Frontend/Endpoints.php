<?php
namespace Pay4All\Form\Frontend;

use Pay4All\Form\Domain\Product;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Public URLs that don't go through a regular post:
 *  - /?p4all_dl={token}  → virtual product download
 *
 * Ticket QR-code endpoints moved to the Pro plugin in 2.0.0.
 */
final class Endpoints {

	public static function register() : void {
		add_action( 'template_redirect', [ self::class, 'maybe_handle_download' ] );
	}

	public static function maybe_handle_download() : void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- token IS the auth for this endpoint.
		$token = isset( $_GET['p4all_dl'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['p4all_dl'] ) ) : '';
		if ( $token === '' ) { return; }
		$order_id = self::find_download_order( $token );
		if ( ! $order_id ) {
			status_header( 404 );
			wp_die( esc_html__( 'Download not found or expired.', 'pay4all-form' ), '', [ 'response' => 404 ] );
		}
		$downloads = (array) get_post_meta( $order_id, '_p4all_virtual_downloads', true );
		foreach ( $downloads as $d ) {
			if ( ! is_array( $d ) || ( $d['token'] ?? '' ) !== $token ) { continue; }
			if ( (int) ( $d['expires_at'] ?? 0 ) < time() ) {
				status_header( 410 );
				wp_die( esc_html__( 'This download link has expired.', 'pay4all-form' ), '', [ 'response' => 410 ] );
			}
			self::stream_file( (string) ( $d['filename'] ?? '' ) );
			exit;
		}
		status_header( 404 );
		wp_die( esc_html__( 'Download not found.', 'pay4all-form' ), '', [ 'response' => 404 ] );
	}

	private static function stream_file( string $filename ) : void {
		if ( $filename === '' ) { wp_die( '404', '', [ 'response' => 404 ] ); }

		// Hard boundary check : reject any `$filename` that contains path
		// separators or parent-directory tokens BEFORE touching the FS.
		// Legitimate virtual filenames are always a `[A-Za-z0-9]{16}_` prefix
		// followed by the original basename ; no directories, no traversal.
		$basename = basename( $filename );
		if ( $basename !== $filename
			|| strpos( $filename, '/' )   !== false
			|| strpos( $filename, '\\' )  !== false
			|| strpos( $filename, '..' )  !== false
			|| strpos( $filename, "\0" )  !== false ) {
			wp_die( '404', '', [ 'response' => 404 ] );
		}

		$root = realpath( Product::virtual_dir() );
		$path = $root ? realpath( $root . DIRECTORY_SEPARATOR . $filename ) : false;

		// Boundary check via realpath : the resolved path must exist AND live
		// under the virtual-uploads root. Rejects symlinks pointing elsewhere,
		// bogus meta payloads referencing wp-config.php, etc.
		if ( ! $path || ! $root
			|| strpos( $path, $root . DIRECTORY_SEPARATOR ) !== 0
			|| ! is_file( $path ) ) {
			wp_die( '404', '', [ 'response' => 404 ] );
		}

		// Strip the random prefix added at upload so the customer gets the
		// original filename in their download dialog.
		$pretty = preg_replace( '/^[A-Za-z0-9]{16}_/', '', $basename );
		nocache_headers();
		header( 'Content-Type: ' . self::mime_type( $path ) );
		header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', (string) $pretty ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming download for an authenticated token; no WP_Filesystem equivalent for streaming.
		readfile( $path );
	}

	private static function find_download_order( string $token ) : int {
		// `post_status => 'any'` silently excludes every status declared
		// with `exclude_from_search => true` - which is the case for ALL
		// Pay4All Shop custom statuses (p4all_new, p4all_processing,
		// p4all_completed, ...). That made the token lookup return 0 for
		// any real order and the customer got "Téléchargement introuvable"
		// even when the meta was correctly stored. We now pass the full
		// list of registered statuses so the search covers built-in AND
		// custom ones.
		$all_statuses = array_keys( get_post_stati() );
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- on-demand download lookup; rate is negligible and the order_id is only resolved when the customer actually clicks their unique download link.
		$q = new \WP_Query( [
			'post_type'      => \Pay4All\Form\PostTypes::ORDER,
			'post_status'    => $all_statuses,
			'posts_per_page' => 1,
			'meta_query'     => [
				[ 'key' => '_p4all_virtual_downloads', 'value' => $token, 'compare' => 'LIKE' ],
			],
			'fields'         => 'ids',
		] );
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		return $q->have_posts() ? (int) $q->posts[0] : 0;
	}

	private static function mime_type( string $path ) : string {
		$type = wp_check_filetype( basename( $path ) );
		return $type['type'] ?: 'application/octet-stream';
	}
}
