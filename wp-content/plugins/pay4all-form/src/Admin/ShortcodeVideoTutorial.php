<?php
namespace Pay4All\Form\Admin;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Shared « Shortcode video tutorial » popup used from three places:
 *   1. Help page (section 2, step 4).
 *   2. Forms list table (column Shortcode, next to Copier).
 *   3. Form edit screen, inside the Shortcode metabox.
 *
 * A single MP4 lives at assets/public/video/shortcode.mp4. The trigger
 * button opens a native <video> element in a lightweight modal (vanilla
 * JS, no dependency on wp.media / thickbox).
 */
final class ShortcodeVideoTutorial {

	private const VIDEO_REL = 'assets/public/video/shortcode.mp4';

	public static function register() : void {
		// Print the modal + shared CSS/JS on every plugin admin screen where
		// the trigger button might live. We use admin_footer so the markup
		// sits at the end of <body>, well below anything WP core injects.
		add_action( 'admin_footer', [ self::class, 'maybe_print_modal' ] );
	}

	public static function maybe_print_modal() : void {
		if ( ! self::is_relevant_screen() ) { return; }
		self::print_modal();
	}

	/**
	 * Returns HTML for a trigger button that opens the modal. Caller is
	 * responsible for placing it wherever it makes sense in its own layout.
	 *
	 * @param string $label  Visible label. Falls back to a sensible default.
	 * @param string $variant  'link' (default) or 'button' — controls styling.
	 */
	public static function trigger( string $label = '', string $variant = 'link' ) : string {
		if ( $label === '' ) {
			$label = __( 'Watch help tutorial', 'pay4all-form' );
		}
		// Variant 'button' now emits the standard WP `.button` size (no
		// `button-small`) so it visually matches other neighbour buttons
		// like Preview. The `.p4all-shortcode-video-open` class only
		// carries flex + icon alignment ; a `.button.p4all-shortcode-
		// video-open` override in print_assets() restores the WP button
		// font-size so the tutorial button reads at the same weight as
		// its siblings.
		$class = $variant === 'button'
			? 'button p4all-shortcode-video-open'
			: 'p4all-shortcode-video-open';
		return sprintf(
			'<a href="#" class="%1$s" role="button">'
			. '<span class="dashicons dashicons-video-alt3" aria-hidden="true"></span> %2$s</a>',
			esc_attr( $class ),
			esc_html( $label )
		);
	}

	/**
	 * Prints the modal markup once per page. Uses a static "printed" flag
	 * so multiple callers on the same screen don't emit duplicate copies.
	 */
	private static function print_modal() : void {
		static $printed = false;
		if ( $printed ) { return; }
		$printed = true;

		$video_url = P4ALL_FORM_URL . self::VIDEO_REL;

		echo '<div id="p4all-shortcode-video-modal" class="p4all-shortcode-video-modal" hidden aria-hidden="true" role="dialog" aria-modal="true" aria-label="' . esc_attr__( 'Video tutorial — Shortcode', 'pay4all-form' ) . '">';
		echo '<div class="p4all-shortcode-video-modal__backdrop" data-p4all-video-close="1"></div>';
		echo '<div class="p4all-shortcode-video-modal__dialog">';
		echo '<button type="button" class="p4all-shortcode-video-modal__close" aria-label="' . esc_attr__( 'Close', 'pay4all-form' ) . '" data-p4all-video-close="1">×</button>';
		echo '<video controls preload="metadata" playsinline>';
		echo '<source src="' . esc_url( $video_url ) . '" type="video/mp4">';
		echo esc_html__( 'Your browser does not support video playback.', 'pay4all-form' );
		echo '</video>';
		echo '</div></div>';

		self::print_assets();
	}

	private static function print_assets() : void {
		echo '<style id="p4all-shortcode-video-css">'
			// "link" variant (bare anchor, no WP button styling) - small font
			// + tight gap for use inside table cells and help lists.
			. '.p4all-shortcode-video-open{display:inline-flex;align-items:center;gap:4px;text-decoration:none;font-size:12px;vertical-align:middle;}'
			// "button" variant : leave every WP .button property alone
			// (font-size 13px, line-height 2.15384615, min-height 30px,
			// padding 0 10px). We only add gap for the icon and align-items
			// so the dashicon centers on the button's baseline. NO
			// font-size / line-height override - those broke the button's
			// native height and caused visual misalignment with neighbour
			// buttons like Preview.
			. '.button.p4all-shortcode-video-open{gap:6px;vertical-align:middle;}'
			. '.p4all-shortcode-video-open .dashicons{font-size:16px;width:16px;height:16px;line-height:16px;}'
			// WordPress 6.7+ ships `[class*=branch-7].wp-core-ui .button
			// .dashicons { line-height:1.2 }` in load-styles.php which
			// pushes the play icon a couple of pixels above the text
			// baseline. Same specificity (0,4,0) as WP core rule + we
			// come later in the cascade, so this wins the tie-break and
			// re-anchors the icon on the button's own line.
			. '.wp-core-ui .button.p4all-shortcode-video-open .dashicons{line-height:0.8;}'
			. '.p4all-shortcode-video-modal{position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;}'
			. '.p4all-shortcode-video-modal[hidden]{display:none;}'
			. '.p4all-shortcode-video-modal__backdrop{position:absolute;inset:0;background:rgba(0,0,0,.72);}'
			. '.p4all-shortcode-video-modal__dialog{position:relative;background:#000;border-radius:6px;box-shadow:0 12px 40px rgba(0,0,0,.55);max-width:960px;width:min(90vw,960px);max-height:90vh;overflow:hidden;}'
			. '.p4all-shortcode-video-modal__dialog video{display:block;width:100%;height:auto;max-height:90vh;background:#000;}'
			. '.p4all-shortcode-video-modal__close{position:absolute;top:-2px;right:6px;background:transparent;border:0;color:#fff;font-size:32px;line-height:1;cursor:pointer;padding:4px 10px;text-shadow:0 1px 2px rgba(0,0,0,.6);}'
			. '.p4all-shortcode-video-modal__close:hover{color:#ffb;}'
			. '</style>';

		echo '<script id="p4all-shortcode-video-js">'
			. '(function(){'
			. 'var modal=document.getElementById("p4all-shortcode-video-modal");'
			. 'if(!modal)return;'
			. 'var video=modal.querySelector("video");'
			. 'function open(e){if(e){e.preventDefault();}modal.hidden=false;modal.setAttribute("aria-hidden","false");try{video.currentTime=0;video.play();}catch(_){}}'
			. 'function close(){modal.hidden=true;modal.setAttribute("aria-hidden","true");try{video.pause();}catch(_){}}'
			. 'document.addEventListener("click",function(e){'
			. 'var trg=e.target.closest(".p4all-shortcode-video-open");if(trg){open(e);return;}'
			. 'if(e.target.getAttribute&&e.target.getAttribute("data-p4all-video-close")){close();}'
			. '});'
			. 'document.addEventListener("keydown",function(e){if(e.key==="Escape"&&!modal.hidden){close();}});'
			. '})();'
			. '</script>';
	}

	/**
	 * Returns true when the current admin screen may host a trigger.
	 * Keeping this narrow avoids leaking the modal markup to every WP
	 * admin page.
	 */
	private static function is_relevant_screen() : bool {
		if ( ! function_exists( 'get_current_screen' ) ) { return false; }
		$screen = get_current_screen();
		if ( ! $screen instanceof \WP_Screen ) { return false; }

		// Help page — the plugin's registered top-level slug.
		if ( $screen->id === 'pay4all-shop_page_' . Menu::SLUG_HELP
			|| strpos( (string) $screen->id, Menu::SLUG_HELP ) !== false ) {
			return true;
		}
		// Forms list + form edit screens.
		if ( ( $screen->post_type ?? '' ) === \Pay4All\Form\PostTypes::FORM
			&& in_array( $screen->base, [ 'edit', 'post', 'post-new' ], true ) ) {
			return true;
		}
		return false;
	}
}
