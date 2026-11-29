<?php
namespace Pay4All\Form\Frontend;

use Pay4All\Form\Domain\Form;
use Pay4All\Form\PostTypes;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Admin-only preview of an order form. The Builder metabox emits a
 * "Preview" button that opens ?p4all_form_preview=<id>&_wpnonce=... in a
 * new tab ; this class intercepts that URL early in template_redirect and
 * renders a minimal page containing just the form's shortcode inside the
 * active theme's head/footer so all p4all-form assets (CSS + JS) load
 * exactly like they will for a real customer. Restricted to users who
 * can edit forms and gated with a nonce.
 */
final class FormPreview {

	const QUERY_VAR = 'p4all_form_preview';
	const NONCE_ACTION = 'p4all_form_preview_';

	public static function register() : void {
		add_action( 'template_redirect', [ self::class, 'maybe_render' ], 0 );
	}

	/**
	 * Admin-side URL builder. Nonce-signed so a stray share of the URL
	 * doesn't accidentally leak the merchant's draft form.
	 */
	public static function url( int $form_id ) : string {
		return add_query_arg(
			[
				self::QUERY_VAR => (int) $form_id,
				'_wpnonce'      => wp_create_nonce( self::NONCE_ACTION . $form_id ),
			],
			home_url( '/' )
		);
	}

	public static function maybe_render() : void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below.
		if ( ! isset( $_GET[ self::QUERY_VAR ] ) ) { return; }
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below.
		$form_id = (int) $_GET[ self::QUERY_VAR ];
		if ( $form_id <= 0 ) { return; }

		if ( ! current_user_can( 'edit_post', $form_id ) ) {
			wp_die( esc_html__( 'You do not have permission to preview this form.', 'pay4all-form' ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION . $form_id ) ) {
			wp_die( esc_html__( 'Invalid or expired preview link.', 'pay4all-form' ), 403 );
		}

		$post = get_post( $form_id );
		if ( ! $post || $post->post_type !== PostTypes::FORM ) {
			wp_die( esc_html__( 'Form not found.', 'pay4all-form' ), 404 );
		}

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width,initial-scale=1">
	<meta name="robots" content="noindex,nofollow">
	<title><?php
	/* translators: %s: form title. */
	printf( esc_html__( 'Preview - %s', 'pay4all-form' ), esc_html( get_the_title( $post ) ) );
	?></title>
	<?php wp_head(); ?>
	<style>
		body.p4all-preview { margin:0; background:#f6f7f7; }
		.p4all-preview-bar {
			position:sticky; top:0; z-index:10;
			background:#1d2327; color:#fff; padding:10px 20px;
			font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;
			font-size:13px; display:flex; align-items:center; gap:12px;
		}
		.p4all-preview-bar strong { color:#f0c33c; }
		.p4all-preview-wrap { max-width:900px; margin:24px auto; padding:0 16px; }
	</style>
</head>
<body class="p4all-preview">
	<div class="p4all-preview-bar">
		<strong><?php esc_html_e( 'Preview', 'pay4all-form' ); ?></strong>
		<span><?php esc_html_e( 'Private view - not visible to visitors.', 'pay4all-form' ); ?></span>
	</div>
	<div class="p4all-preview-wrap">
		<?php echo do_shortcode( Form::shortcode( (int) $form_id ) ); ?>
	</div>
	<?php wp_footer(); ?>
</body>
</html>
		<?php
		exit;
	}
}
