<?php
namespace Pay4All\Form\Services;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Keeps the auto-generated "Terms and Conditions" page in sync with the
 * merchant's company details entered in Settings > General.
 *
 * Two mechanisms :
 *   1. Activator calls resolve() when it first stamps out the CGV page,
 *      turning template placeholders into concrete values.
 *   2. This class hooks `update_option_p4all_form_settings` : whenever
 *      the merchant edits their name, address or contact e-mail, the
 *      old string is search-and-replaced inside the CGV page content so
 *      subsequent visits show the up-to-date info without wiping any
 *      manual edits the merchant made elsewhere in the page.
 */
final class TermsPageSync {

	/**
	 * Option name of the snapshot storing the values that were last
	 * substituted into the CGV page. Compared against the current
	 * settings on every update so we know exactly which strings to
	 * search-and-replace in the page content - independent of the
	 * $old_value passed by the update_option hook (which may diverge
	 * from what's actually inside the HTML because of sanitize passes
	 * and slash handling).
	 */
	private const SNAPSHOT_OPTION = 'p4all_form_terms_resolved_snapshot';

	/** Fields whose value is written verbatim into the CGV page and thus tracked. */
	private const TRACKED_FIELDS = [ 'merchant_name', 'merchant_address', 'notify_email' ];

	public static function register() : void {
		add_action( 'update_option_p4all_form_settings', [ self::class, 'on_settings_updated' ], 10, 2 );
	}

	/**
	 * Placeholder -> setting mapping. Each key is an array of aliases
	 * (one per language template) that all resolve to the same setting.
	 * `null` for the setting means the placeholder is dynamic (date, URL)
	 * and computed by resolve() at call time.
	 *
	 * @return array<string, array{aliases:string[], setting:?string, dynamic:?callable}>
	 */
	private static function map() : array {
		return [
			'merchant_name' => [
				'aliases'  => [ '[NOM_DE_L_ENTREPRISE]', '[UNTERNEHMENSNAME]', '[NOME_DELL_AZIENDA]', '[COMPANY_NAME]' ],
				'setting'  => 'merchant_name',
				'dynamic'  => null,
			],
			'merchant_address' => [
				'aliases'  => [ '[ADRESSE_COMPLETE]', '[VOLLSTÄNDIGE_ADRESSE]', '[INDIRIZZO_COMPLETO]', '[FULL_ADDRESS]' ],
				'setting'  => 'merchant_address',
				'dynamic'  => null,
			],
			'notify_email' => [
				'aliases'  => [ '[EMAIL_DE_CONTACT]', '[KONTAKT_EMAIL]', '[EMAIL_DI_CONTATTO]', '[CONTACT_EMAIL]' ],
				'setting'  => 'notify_email',
				'dynamic'  => null,
			],
			'website_url' => [
				'aliases'  => [ '[URL_DU_SITE]', '[URL_DEL_SITO]', '[WEBSITE_URL]' ],
				'setting'  => null,
				'dynamic'  => static function () { return home_url( '/' ); },
			],
			'update_date' => [
				'aliases'  => [ '[DATE_DE_MISE_A_JOUR]', '[DATUM_DER_AKTUALISIERUNG]', '[DATA_DI_AGGIORNAMENTO]', '[LAST_UPDATE_DATE]' ],
				'setting'  => null,
				'dynamic'  => static function () { return date_i18n( 'd.m.Y' ); },
			],
		];
	}

	/**
	 * Replaces every known placeholder in $html with the current setting
	 * value or dynamic value. Placeholders with no known mapping (e.g.
	 * [FORME_JURIDIQUE], [NUMERO_IDE], [LIEN_POLITIQUE_CONFIDENTIALITE])
	 * are left intact so the merchant can fill them by hand.
	 *
	 * @param array<string,mixed>|null $settings Optional pre-loaded settings snapshot ; useful when
	 *                                           the settings option hasn't been updated yet (e.g. inside
	 *                                           update_option_* filters where get_option still returns
	 *                                           the old value).
	 */
	public static function resolve( string $html, ?array $settings = null ) : string {
		if ( $html === '' ) { return $html; }
		if ( $settings === null ) {
			$settings = (array) get_option( 'p4all_form_settings', [] );
		}
		$snapshot = [];
		foreach ( self::map() as $key => $entry ) {
			$value = '';
			if ( $entry['setting'] !== null && isset( $settings[ $entry['setting'] ] ) ) {
				$value = trim( (string) $settings[ $entry['setting'] ] );
			} elseif ( is_callable( $entry['dynamic'] ) ) {
				$value = trim( (string) call_user_func( $entry['dynamic'] ) );
			}
			if ( $value === '' ) { continue; }
			foreach ( $entry['aliases'] as $alias ) {
				$html = str_replace( $alias, esc_html( $value ), $html );
			}
			// Track what we actually wrote so on_settings_updated() can
			// find and replace it later - only for tracked (user-editable)
			// fields, not the dynamic date / URL ones which are
			// re-resolved at each save.
			if ( in_array( $key, self::TRACKED_FIELDS, true ) ) {
				$snapshot[ $key ] = $value;
			}
		}
		if ( ! empty( $snapshot ) ) {
			$stored = (array) get_option( self::SNAPSHOT_OPTION, [] );
			update_option( self::SNAPSHOT_OPTION, array_merge( $stored, $snapshot ), false );
		}
		return $html;
	}

	/**
	 * Hook target for `update_option_p4all_form_settings`. When the
	 * merchant edits their name / address / e-mail, look up the CGV
	 * page and search-and-replace the OLD stored value with the NEW one.
	 *
	 * Preserves everything else in the page (headings, legal wording,
	 * manual edits) - we only touch strings we know the merchant just
	 * changed. Skips silently when :
	 *   - the CGV page isn't tracked in the settings,
	 *   - the old and new values are identical,
	 *   - the old value is empty (nothing to search for).
	 *
	 * @param array<string,mixed>|mixed $old_value
	 * @param array<string,mixed>|mixed $new_value
	 */
	public static function on_settings_updated( $old_value, $new_value ) : void {
		unset( $old_value ); // Read from the snapshot instead - see class docblock.
		if ( ! is_array( $new_value ) ) { return; }

		$page_id = (int) ( $new_value['terms_page_id'] ?? 0 );
		if ( $page_id <= 0 ) {
			$page_id = (int) get_option( 'p4all_form_page_for_terms', 0 );
		}
		if ( $page_id <= 0 ) { return; }

		$page = get_post( $page_id );
		if ( ! $page || $page->post_type !== 'page' ) { return; }

		$html = (string) $page->post_content;
		if ( $html === '' ) { return; }

		$snapshot   = (array) get_option( self::SNAPSHOT_OPTION, [] );
		$new_snap   = $snapshot;
		$changed    = false;

		foreach ( self::TRACKED_FIELDS as $key ) {
			$new = trim( (string) ( $new_value[ $key ] ?? '' ) );
			$old = trim( (string) ( $snapshot[ $key ] ?? '' ) );

			if ( $new === '' ) {
				// New value cleared - leave the page alone (don't wipe
				// the merchant's existing text) but drop the tracked
				// snapshot entry so a later fill re-resolves cleanly.
				if ( isset( $new_snap[ $key ] ) ) {
					unset( $new_snap[ $key ] );
					$changed = true;
				}
				continue;
			}

			if ( $old === $new ) { continue; }

			if ( $old !== '' ) {
				// We know exactly what we last wrote - str_replace it.
				// esc_html on both sides so accents / special chars
				// round-trip identically.
				$updated = str_replace( esc_html( $old ), esc_html( $new ), $html );
				if ( $updated !== $html ) {
					$html      = $updated;
					$changed   = true;
				}
			}

			// Whether or not the search-replace hit, also try to
			// resolve any surviving placeholder aliases. Belt-and-braces
			// for a page that predates the snapshot mechanism, or where
			// the merchant re-inserted a placeholder manually.
			foreach ( self::map() as $map_key => $entry ) {
				if ( $map_key !== $key ) { continue; }
				foreach ( $entry['aliases'] as $alias ) {
					if ( strpos( $html, $alias ) !== false ) {
						$html    = str_replace( $alias, esc_html( $new ), $html );
						$changed = true;
					}
				}
			}

			$new_snap[ $key ] = $new;
		}

		if ( $changed ) {
			// Persist the fresh snapshot BEFORE wp_update_post so a
			// concurrent save on the same request always sees consistent
			// state.
			update_option( self::SNAPSHOT_OPTION, $new_snap, false );
			wp_update_post( [
				'ID'           => $page_id,
				'post_content' => $html,
			] );
		} elseif ( $new_snap !== $snapshot ) {
			// Snapshot changed but content didn't (e.g. merchant cleared
			// a field) - persist the diff anyway.
			update_option( self::SNAPSHOT_OPTION, $new_snap, false );
		}
	}
}
