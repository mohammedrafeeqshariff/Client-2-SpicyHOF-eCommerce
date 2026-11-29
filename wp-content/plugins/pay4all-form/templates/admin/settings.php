<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template file included from an admin render method. Variables are scoped to the rendering call, not true globals.

use Pay4All\Form\Admin\Orders\Statuses;
use Pay4All\Form\Admin\Settings\Schema;
use Pay4All\Form\Admin\AddOns\Page as AddOnsPage;
use Pay4All\Form\Integrations\Pro;
use Pay4All\Form\Integrations\Stripe;
use Pay4All\Form\Integrations\MyPos;

/** @var array<string,string> $tabs */
/** @var string $tab */
/** @var array<string,mixed> $s */
/** @var string $url */
?>
<div class="wrap p4all-settings">
	<h1><?php esc_html_e( 'Settings', 'pay4all-form' ); ?></h1>

	<h2 class="nav-tab-wrapper">
		<?php foreach ( $tabs as $key => $label ) :
			$href  = add_query_arg( 'tab', $key, $url );
			$class = 'nav-tab' . ( $tab === $key ? ' nav-tab-active' : '' ); ?>
			<a class="<?php echo esc_attr( $class ); ?>" href="<?php echo esc_url( $href ); ?>"><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
	</h2>

	<?php if ( $tab === 'kyc' ) : ?>
		<?php
		// Age verification lives in the standalone pay4all-age plugin. Here we
		// keep the historical URL `?page=pay4all-form-settings&tab=kyc` as an
		// entry point : nudge merchants to install/activate the plugin when
		// missing, or mirror its settings form here when active.
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$p4a_active = is_plugin_active( 'pay4all-age-verification/pay4all-age-verification.php' );

		// Route the external landing-page link to the correct locale on
		// pay4all.net. `determine_locale()` picks up the WPML/Polylang admin
		// language when available, otherwise falls back to the WP core
		// locale. Supported segments : fr / de / it / en, fr by default.
		$p4a_admin_lang = strtolower( substr( determine_locale(), 0, 2 ) );
		if ( ! in_array( $p4a_admin_lang, [ 'fr', 'de', 'it', 'en' ], true ) ) {
			$p4a_admin_lang = 'fr';
		}
		$p4a_landing_url = add_query_arg( 'lang', $p4a_admin_lang, 'https://pay4all.net/p/shop-age-verification' );

		if ( ! $p4a_active ) : ?>
			<div class="p4all-color-sections">
				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Age verification', 'pay4all-form' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'Age verification is now handled by the dedicated « Pay4All Age » plugin. It handles ID front/back photos, selfies, the cross-device QR flow, AES-256-GCM encryption and the decrypted-photo view from the WooCommerce order screen.', 'pay4all-form' ); ?>
					</p>
					<p style="margin:20px 0 0;">
						<a href="<?php echo esc_url( $p4a_landing_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary button-hero">
							<?php esc_html_e( 'Discover Pay4All Age on pay4all.net', 'pay4all-form' ); ?> ↗
						</a>
					</p>
					<p class="description" style="margin-top:14px;">
						<?php esc_html_e( 'A single active Pay4All licence on your domain unlocks every Pay4All plugin (Shop, Age, Stripe, TWINT).', 'pay4all-form' ); ?>
					</p>
				</section>
			</div>
		<?php elseif ( class_exists( '\\Pay4All\\Age\\Admin\\Settings' ) ) : ?>
			<div class="notice notice-info inline" style="margin:0 0 18px;background:#eaf5ff;border-left-color:#2271b1;">
				<p style="margin:.5em 0;">
					<?php
					printf(
						/* translators: %s = link to Pay4All Age settings page */
						esc_html__( 'These settings are shared with the dedicated « Pay4All Age » plugin — you can also edit them from %s.', 'pay4all-form' ),
						'<a href="' . esc_url( admin_url( 'admin.php?page=p4all-age-settings' ) ) . '">'
							. esc_html__( 'Pay4All AGE › Settings', 'pay4all-form' )
							. '</a>'
					);
					?>
				</p>
			</div>
			<?php
			// Delegate the render to pay4all-age : the class writes to the
			// `pay4all_age_settings` option and posts to options.php with its
			// own group, so submitting from here goes straight to the same row
			// the plugin's dedicated page uses. render_form() (not render_page())
			// skips the outer wrap+h1 — we're already inside pay4all-form's
			// <div class="wrap p4all-settings">. render_form() emits its own
			// <div class="p4all-color-sections"> with each section as a card,
			// so we do NOT wrap it again here (avoids nested cards).
			\Pay4All\Age\Admin\Settings::render_form();
			?>
		<?php else : ?>
			<div class="p4all-color-sections">
				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Age verification', 'pay4all-form' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'The « Pay4All Age » plugin seems installed but inactive. Activate it from the Plugins page to configure age verification.', 'pay4all-form' ); ?>
					</p>
					<p>
						<a href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>" class="button button-primary">
							<?php esc_html_e( 'Open the Plugins page', 'pay4all-form' ); ?>
						</a>
					</p>
				</section>
			</div>
		<?php endif; ?>
	<?php else :
		// The Emails tab renders its own <form> pair inside sections and
		// tells us so via this flag; other tabs leave it false and use the
		// outer form + shared submit button rendered at the bottom.
		$emails_owns_forms = false;
		?>
	<form action="options.php" method="post">
		<?php settings_fields( 'p4all_form_settings_group' ); ?>
		<?php if ( $tab === 'general' ) : ?>
			<div class="p4all-color-sections">
				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Merchant', 'pay4all-form' ); ?></h2>
					<table class="form-table">
						<tr>
							<th><label for="p4all_merchant_name"><?php esc_html_e( 'Merchant name', 'pay4all-form' ); ?> <span style="color:#d63638;">*</span></label></th>
							<td>
								<?php
								// If the merchant hasn't entered a name yet, pre-fill the
								// input with the WordPress site name so the required field
								// is never rendered blank (matches the server-side fallback
								// in Schema::sanitize — see the merchant_name block there).
								$p4all_merchant_name_value = trim( (string) $s['merchant_name'] ) !== ''
									? (string) $s['merchant_name']
									: (string) get_bloginfo( 'name' );
								?>
								<input type="text" id="p4all_merchant_name" name="p4all_form_settings[merchant_name]"
								       value="<?php echo esc_attr( $p4all_merchant_name_value ); ?>"
								       class="regular-text" required
								       placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
								<p class="description" style="margin-top:4px;">
									<?php
									printf(
										/* translators: %s = current WordPress site name that will be used as fallback */
										esc_html__( 'Required. Used in customer + admin e-mails, PDF invoices, and the QR-code signup page. Defaults to the WordPress site name (%s) if left empty.', 'pay4all-form' ),
										'<strong>' . esc_html( get_bloginfo( 'name' ) ) . '</strong>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- inner content already esc_html'd.
									);
									?>
								</p>
							</td>
						</tr>
						<tr>
							<th><label><?php esc_html_e( 'Notification email', 'pay4all-form' ); ?></label></th>
							<td><input type="email" name="p4all_form_settings[notify_email]" value="<?php echo esc_attr( $s['notify_email'] ); ?>" class="regular-text"></td>
						</tr>
						<tr>
							<th><label><?php esc_html_e( 'Phone', 'pay4all-form' ); ?></label></th>
							<td><input type="text" name="p4all_form_settings[merchant_phone]" value="<?php echo esc_attr( $s['merchant_phone'] ); ?>" class="regular-text"></td>
						</tr>
						<tr>
							<th><label><?php esc_html_e( 'Address', 'pay4all-form' ); ?></label></th>
							<td><textarea name="p4all_form_settings[merchant_address]" rows="3" class="large-text"><?php echo esc_textarea( $s['merchant_address'] ); ?></textarea></td>
						</tr>
					</table>
				</section>

				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Low stock alerts', 'pay4all-form' ); ?></h2>
					<table class="form-table">
						<tr>
							<th><label for="p4all_low_stock_threshold"><?php esc_html_e( 'Notify me when stock reaches', 'pay4all-form' ); ?></label></th>
							<td>
								<input id="p4all_low_stock_threshold" type="number" min="0" step="1"
								       name="p4all_form_settings[low_stock_threshold]"
								       value="<?php echo esc_attr( (string) (int) ( $s['low_stock_threshold'] ?? 0 ) ); ?>"
								       style="width:90px;">
								<p class="description">
									<?php esc_html_e( 'Global threshold applied to all products with stock management enabled. When a product reaches this number or below after an order, an alert e-mail is sent to the notification address. Leave 0 to disable.', 'pay4all-form' ); ?>
								</p>
							</td>
						</tr>
					</table>
				</section>

				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Time zone', 'pay4all-form' ); ?></h2>
					<table class="form-table">
						<tr>
							<th><label for="p4all_wp_timezone_string"><?php esc_html_e( 'Time zone', 'pay4all-form' ); ?></label></th>
							<td>
								<?php
								// Reflète l'option WP globale `timezone_string`. Si elle n'a
								// jamais été définie, on propose Europe/Paris par défaut.
								$current_tz = (string) get_option( 'timezone_string', '' );
								if ( $current_tz === '' ) { $current_tz = 'Europe/Paris'; }
								?>
								<select id="p4all_wp_timezone_string" name="p4all_form_settings[wp_timezone_string]">
									<?php echo wp_timezone_choice( $current_tz, get_user_locale() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_timezone_choice() returns escaped HTML. ?>
								</select>
								<p class="description">
									<?php
									$tz_link = '<a href="' . esc_url( admin_url( 'options-general.php#timezone_string' ) ) . '">'
										. esc_html__( 'Settings › General › Timezone', 'pay4all-form' )
										. '</a>';
									echo wp_kses(
										sprintf(
											/* translators: %s = clickable link to "Settings › General › Timezone" */
											__( 'Controls when emails are sent and how dates display in the admin. Changes the WordPress global setting (%s).', 'pay4all-form' ),
											$tz_link
										),
										[ 'a' => [ 'href' => true ] ]
									);
									?>
								</p>
							</td>
						</tr>
					</table>
				</section>

				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Legal pages', 'pay4all-form' ); ?></h2>
					<table class="form-table">
						<tr>
							<th><label><?php esc_html_e( 'Page "Terms and Conditions of Sale"', 'pay4all-form' ); ?></label></th>
							<td><?php
								// Append " (#123)" after each page title in the
								// dropdown so the merchant can pick the right
								// one even when two pages share a name. Filter
								// scoped narrowly : added just before the
								// dropdown, removed right after.
								$p4a_append_page_id = static function ( $title, $page ) {
									return $title . ' (#' . (int) $page->ID . ')';
								};
								add_filter( 'list_pages', $p4a_append_page_id, 10, 2 );
								wp_dropdown_pages( [
									'name'             => 'p4all_form_settings[terms_page_id]',
									'show_option_none' => esc_html__( '— None —', 'pay4all-form' ),
									'option_none_value'=> '0',
									'selected'         => (int) $s['terms_page_id'],
								] );
								remove_filter( 'list_pages', $p4a_append_page_id, 10 );
							?>
							<p class="description"><?php esc_html_e( 'A template page was created automatically when the plugin was activated, in the language of the site. You can edit it or choose another one.', 'pay4all-form' ); ?></p></td>
						</tr>
					</table>
				</section>
			</div>

		<?php elseif ( $tab === 'language' ) :
			// Stricter check than Pro::is_active() : the multi-language feature
			// is shipped ONLY by pay4all-pro, so we must not trust the shared
			// P4ALL_PRO_VERSION define which sibling plugins (e.g. pay4all-for-
			// twint) also set. Otherwise, on a site with pay4all-for-twint but
			// without pay4all-pro, every language stays enabled instead of
			// being greyed out with the PRO tag.
			$p4a_pro_active = Pro::is_pay4all_pro_installed();
			// Free version: force the one-and-only allowed language to the
			// site's own locale (English fallback when the site runs in a lang
			// we don't ship). Pro merchants keep whatever they had saved.
			if ( $p4a_pro_active ) {
				$languages = isset( $s['languages'] ) && is_array( $s['languages'] ) && ! empty( $s['languages'] )
					? array_values( array_intersect( $s['languages'], Schema::SUPPORTED_LANGUAGES ) )
					: Schema::default_languages();
				if ( empty( $languages ) ) { $languages = Schema::default_languages(); }
			} else {
				$languages = [ Schema::free_language() ];
			}
			$lang_labels = [
				'fr' => __( 'French', 'pay4all-form' ),
				'de' => __( 'German', 'pay4all-form' ),
				'it' => __( 'Italian',  'pay4all-form' ),
				'en' => __( 'English',  'pay4all-form' ),
			];
			$p4a_go_pro_url = admin_url( 'admin.php?page=' . \Pay4All\Form\Admin\Menu::SLUG_GO_PRO );
			?>
			<input type="hidden" name="p4all_form_settings[languages_submitted]" value="1">

			<?php if ( ! $p4a_pro_active ) : ?>
				<div class="notice notice-warning inline" style="margin:12px 0 18px;padding:14px 18px;border-left-width:4px;background:#fff8e5;">
					<p style="margin:0 0 6px;font-size:14px;">
						<span style="display:inline-block;background:#ffba00;color:#1d2327;font-weight:700;font-size:11px;padding:2px 8px;border-radius:10px;letter-spacing:.02em;text-transform:uppercase;margin-right:8px;">PRO</span>
						<strong><?php esc_html_e( 'Multilingual support (FR/DE/IT/EN) requires Pay4All Shop Pro.', 'pay4all-form' ); ?></strong>
					</p>
					<p style="margin:0;">
						<?php
						printf(
							/* translators: %s = language name of the site */
							esc_html__( 'The free version uses only your site\'s language: %s.', 'pay4all-form' ),
							'<strong>' . esc_html( (string) ( $lang_labels[ $languages[0] ] ?? $languages[0] ) ) . '</strong>'
						);
						?>
					</p>
					<p style="margin:10px 0 0;">
						<a class="button button-primary" href="<?php echo esc_url( $p4a_go_pro_url ); ?>">
							<?php esc_html_e( 'Upgrade to PRO', 'pay4all-form' ); ?>
						</a>
					</p>
				</div>
			<?php endif; ?>

			<div class="p4all-color-sections">
				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Active languages', 'pay4all-form' ); ?></h2>
					<p class="description">
						<?php if ( $p4a_pro_active ) : ?>
							<?php esc_html_e( 'Select the languages in which your forms and emails will be offered. At least one language must remain active.', 'pay4all-form' ); ?>
						<?php else : ?>
							<?php esc_html_e( 'The free version uses only the site language. Upgrade to Pay4All Shop Pro to activate more languages.', 'pay4all-form' ); ?>
						<?php endif; ?>
					</p>
					<table class="form-table">
						<tr>
							<th><?php esc_html_e( 'Languages', 'pay4all-form' ); ?></th>
							<td>
								<fieldset id="p4all-languages">
									<?php foreach ( $lang_labels as $code => $label ) :
										$checked  = in_array( $code, $languages, true );
										// Free version: only the site's single language is checkable
										// AND kept — every other row is a grey teaser with a PRO tag.
										$disabled = ! $p4a_pro_active && ! $checked;
										?>
										<label style="display:block;margin-bottom:6px;<?php echo $disabled ? 'opacity:.55;' : ''; ?>">
											<input type="checkbox"
											       name="p4all_form_settings[languages][]"
											       value="<?php echo esc_attr( $code ); ?>"
											       <?php checked( $checked ); ?>
											       <?php disabled( $disabled ); ?>>
											<?php echo esc_html( $label ); ?>
											<small style="color:#888;">(<?php echo esc_html( $code ); ?>)</small>
											<?php if ( $disabled ) : ?>
												<span style="display:inline-block;background:#ffba00;color:#1d2327;font-weight:700;font-size:10px;padding:1px 6px;border-radius:8px;margin-left:6px;text-transform:uppercase;letter-spacing:.02em;">PRO</span>
											<?php endif; ?>
										</label>
									<?php endforeach; ?>
									<?php if ( ! $p4a_pro_active ) : ?>
										<?php
										// Preserve the enforced site-lang selection even if the
										// merchant somehow lifts the disabled attribute in DevTools
										// (belt + braces with Schema::sanitize()'s Pro guard).
										?>
										<input type="hidden" name="p4all_form_settings[languages][]" value="<?php echo esc_attr( $languages[0] ); ?>">
									<?php endif; ?>
									<p class="description p4all-languages-error" style="color:#a00;display:none;margin-top:8px;">
										<?php esc_html_e( 'At least one language must be enabled.', 'pay4all-form' ); ?>
									</p>
								</fieldset>
							</td>
						</tr>
					</table>
				</section>
				<section class="p4all-color-section" style="margin-top:24px;">
					<h2><?php esc_html_e( 'Countries enabled', 'pay4all-form' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'Tick the countries in which you commercialize. The country picker on your forms will only show ticked countries. Leave everything unticked to offer all 249 countries.', 'pay4all-form' ); ?>
					</p>
					<?php
					$saved_countries   = (array) ( $s['commerce_countries'] ?? [] );
					$saved_countries   = array_map( 'strtoupper', array_map( 'strval', $saved_countries ) );
					$saved_countries   = array_flip( $saved_countries );
					// Fully qualified so the template stays namespace-agnostic
					// even before the Countries class autoloader has warmed up.
					$countries_all_lang = \Pay4All\Form\Domain\Language::current();
					$all_countries_map  = class_exists( '\\Pay4All\\Form\\Domain\\Countries' )
						? \Pay4All\Form\Domain\Countries::all( $countries_all_lang )
						: [];
					$count_selected     = count( $saved_countries );
					$count_total        = count( $all_countries_map );
					?>
					<p style="margin:6px 0 12px;">
						<button type="button" class="button button-small" id="p4all-countries-all"><?php esc_html_e( 'Select all', 'pay4all-form' ); ?></button>
						<button type="button" class="button button-small" id="p4all-countries-none"><?php esc_html_e( 'Clear', 'pay4all-form' ); ?></button>
						<span class="description" style="margin-left:10px;">
							<span id="p4all-countries-count"><?php echo (int) $count_selected; ?></span> / <?php echo (int) $count_total; ?>
						</span>
					</p>
					<?php if ( empty( $all_countries_map ) ) : ?>
						<p class="description" style="color:#a00;"><?php esc_html_e( 'Country list unavailable - please redeploy the plugin.', 'pay4all-form' ); ?></p>
					<?php else :
						// Split the alphabetically-sorted list in two groups
						// so ticked countries surface first (easier to
						// review + uncheck without scrolling through 249
						// entries). Each group keeps the locale-aware
						// alphabetical order Countries::all() produced.
						$checked_group   = [];
						$unchecked_group = [];
						foreach ( $all_countries_map as $iso2 => $country_label ) {
							if ( isset( $saved_countries[ $iso2 ] ) ) {
								$checked_group[ $iso2 ] = $country_label;
							} else {
								$unchecked_group[ $iso2 ] = $country_label;
							}
						}
						$render_country_checkbox = static function ( string $iso2, string $country_label, bool $checked ) : void {
							?>
							<label style="display:block;margin-bottom:4px;break-inside:avoid;">
								<input type="checkbox"
								       name="p4all_form_settings[commerce_countries][]"
								       value="<?php echo esc_attr( $iso2 ); ?>"
								       <?php checked( $checked ); ?>>
								<?php echo esc_html( $country_label ); ?>
								<small style="color:#888;">(<?php echo esc_html( $iso2 ); ?>)</small>
							</label>
							<?php
						};
						?>
						<fieldset id="p4all-countries" style="max-height:360px;overflow-y:auto;border:1px solid #dcdcde;border-radius:4px;padding:12px 14px;column-count:3;column-gap:22px;background:#fff;">
							<?php if ( ! empty( $checked_group ) ) : ?>
								<?php foreach ( $checked_group as $iso2 => $country_label ) :
									$render_country_checkbox( (string) $iso2, (string) $country_label, true );
								endforeach; ?>
								<hr style="column-span:all;border:0;border-top:1px solid #dcdcde;margin:8px 0 10px;">
							<?php endif; ?>
							<?php foreach ( $unchecked_group as $iso2 => $country_label ) :
								$render_country_checkbox( (string) $iso2, (string) $country_label, false );
							endforeach; ?>
						</fieldset>
					<?php endif; ?>
				</section>
			</div>
			<?php
			wp_add_inline_script( \Pay4All\Form\Admin\Assets::HANDLE_JS,
				"(function(){"
				. "var box = document.getElementById('p4all-languages'); if (!box) return;"
				. "var form = box.closest('form'); var msg = box.querySelector('.p4all-languages-error');"
				. "form.addEventListener('submit', function(e){"
				. "var any = box.querySelectorAll('input[type=checkbox]:checked').length > 0;"
				. "if (!any) { e.preventDefault(); if (msg) msg.style.display = 'block'; }"
				. "});"
				. "box.addEventListener('change', function(){ if (msg) msg.style.display = 'none'; });"
				. "var cbox = document.getElementById('p4all-countries');"
				. "if (cbox) {"
				. "var counter = document.getElementById('p4all-countries-count');"
				. "var refresh = function(){ if (counter) counter.textContent = cbox.querySelectorAll('input[type=checkbox]:checked').length; };"
				. "cbox.addEventListener('change', refresh);"
				. "var btnAll = document.getElementById('p4all-countries-all');"
				. "if (btnAll) btnAll.addEventListener('click', function(){"
				. "Array.prototype.forEach.call(cbox.querySelectorAll('input[type=checkbox]'), function(cb){ cb.checked = true; });"
				. "refresh();"
				. "});"
				. "var btnNone = document.getElementById('p4all-countries-none');"
				. "if (btnNone) btnNone.addEventListener('click', function(){"
				. "Array.prototype.forEach.call(cbox.querySelectorAll('input[type=checkbox]'), function(cb){ cb.checked = false; });"
				. "refresh();"
				. "});"
				. "}"
				. "})();"
			);
			?>

		<?php elseif ( $tab === 'vat' ) :
			$vat_enabled = ! empty( $s['vat_enabled'] );
			$vat_default = (float) ( $s['vat_default_rate'] ?? 8.1 );
			$vat_usage   = \Pay4All\Form\Services\Tax::rate_usage();
			// Flash notice from admin-post.php?action=p4all_replace_vat_rate.
			$vat_flash   = get_transient( 'p4all_vat_replace_result_' . get_current_user_id() );
			if ( $vat_flash ) { delete_transient( 'p4all_vat_replace_result_' . get_current_user_id() ); }
			?>
			<input type="hidden" name="p4all_form_settings[vat_submitted]" value="1">
			<div class="p4all-color-sections">
				<?php if ( is_array( $vat_flash ) ) :
					$vat_flash_err = (string) ( $vat_flash['error'] ?? '' );
					$vat_flash_res = (array)  ( $vat_flash['result'] ?? [] );
					$vat_flash_total = (int) ( $vat_flash_res['total'] ?? 0 );
					?>
					<?php if ( $vat_flash_err !== '' ) : ?>
						<div class="notice notice-error inline" style="margin:0 0 16px;">
							<p><?php echo esc_html( $vat_flash_err ); ?></p>
						</div>
					<?php elseif ( $vat_flash_total > 0 ) : ?>
						<div class="notice notice-success inline" style="margin:0 0 16px;">
							<p><?php
							$from_fmt = rtrim( rtrim( number_format( (float) $vat_flash['from'], 2, '.', '' ), '0' ), '.' );
							$to_fmt   = rtrim( rtrim( number_format( (float) $vat_flash['to'],   2, '.', '' ), '0' ), '.' );
							printf(
								/* translators: 1: old VAT rate, 2: new VAT rate, 3: number of items rewritten. */
								esc_html__( 'Rate %1$s%% replaced with %2$s%% - %3$d item(s) updated.', 'pay4all-form' ),
								esc_html( $from_fmt ),
								esc_html( $to_fmt ),
								(int) $vat_flash_total
							);
							?></p>
						</div>
					<?php else : ?>
						<div class="notice notice-info inline" style="margin:0 0 16px;">
							<p><?php esc_html_e( 'No item to update for this rate.', 'pay4all-form' ); ?></p>
						</div>
					<?php endif; ?>
				<?php endif; ?>

				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'VAT', 'pay4all-form' ); ?></h2>
					<p class="description"><?php esc_html_e( 'When VAT is enabled, all prices shown in the order form are treated as VAT-inclusive. The customer summary, the invoice and the e-mails display a « incl. VAT X% » breakdown per rate. Each product and each delivery mode can set its own rate ; otherwise the default rate below applies.', 'pay4all-form' ); ?></p>
					<table class="form-table">
						<tr>
							<th><?php esc_html_e( 'Enable VAT', 'pay4all-form' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="p4all_form_settings[vat_enabled]" value="1" <?php checked( $vat_enabled ); ?>>
									<?php esc_html_e( 'Show the VAT breakdown in the summary, invoice and e-mails.', 'pay4all-form' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th><label for="p4all_vat_default_rate"><?php esc_html_e( 'Default VAT rate (%)', 'pay4all-form' ); ?></label></th>
							<td>
								<input type="number" id="p4all_vat_default_rate" name="p4all_form_settings[vat_default_rate]" value="<?php echo esc_attr( $vat_default ); ?>" min="0" max="100" step="0.01" style="width:100px;">
								<span style="margin-left:6px;font-weight:600;">%</span>
								<?php submit_button( __( 'Edit', 'pay4all-form' ), 'primary', 'submit', false, [ 'style' => 'margin-left:12px;' ] ); ?>
							</td>
						</tr>
					</table>
				</section>

				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Custom rates', 'pay4all-form' ); ?></h2>
					<p class="description"><?php esc_html_e( 'List of every custom VAT rate defined on your products, variations, options and delivery modes.', 'pay4all-form' ); ?></p>
					<?php if ( empty( $vat_usage ) ) : ?>
						<p class="description" style="padding:12px;background:#f6f7f7;border-left:4px solid #dcdcde;margin:0;">
							<?php esc_html_e( 'No custom rate defined. Every item uses the default rate above.', 'pay4all-form' ); ?>
						</p>
					<?php else : ?>
						<table class="wp-list-table widefat striped" style="max-width:900px;">
							<thead>
								<tr>
									<th style="width:90px;"><?php esc_html_e( 'Taux', 'pay4all-form' ); ?></th>
									<th><?php esc_html_e( 'Used by', 'pay4all-form' ); ?></th>
									<th style="width:120px;"><?php esc_html_e( 'New rate', 'pay4all-form' ); ?></th>
									<th style="width:130px;"><?php esc_html_e( 'Action', 'pay4all-form' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $vat_usage as $key => $row ) :
									$rate_val = (float) $row['rate'];
									$rate_lbl = rtrim( rtrim( number_format( $rate_val, 2, '.', '' ), '0' ), '.' );
									$usage_bits = [];
									// Explicit singular / plural via two __() strings each,
									// rather than _n(). The standalone .po -> .mo compiler
									// in this plugin doesn't emit plural tables, so _n()
									// would return the untranslated FR source on DE / IT / EN.
									// This way each form gets its own translatable msgid.
									$pn = (int) $row['products'];
									if ( $pn > 0 ) {
										$usage_bits[] = $pn === 1
											? __( '1 product', 'pay4all-form' )
											/* translators: %d: number of products carrying this VAT rate. */
											: sprintf( __( '%d products', 'pay4all-form' ), $pn );
									}
									$vn = (int) $row['variations'];
									if ( $vn > 0 ) {
										$usage_bits[] = $vn === 1
											? __( '1 variation', 'pay4all-form' )
											/* translators: %d: number of variation options carrying this VAT rate. */
											: sprintf( __( '%d variations', 'pay4all-form' ), $vn );
									}
									$an = (int) $row['addons'];
									if ( $an > 0 ) {
										$usage_bits[] = $an === 1
											? __( '1 option', 'pay4all-form' )
											/* translators: %d: number of addon options carrying this VAT rate. */
											: sprintf( __( '%d options', 'pay4all-form' ), $an );
									}
									$dn = (int) $row['deliveries'];
									if ( $dn > 0 ) {
										$usage_bits[] = $dn === 1
											? __( '1 delivery', 'pay4all-form' )
											/* translators: %d: number of delivery modes carrying this VAT rate. */
											: sprintf( __( '%d deliveries', 'pay4all-form' ), $dn );
									}
									$input_id = 'p4all_vat_new_' . preg_replace( '/[^a-z0-9]/i', '', (string) $key );
									?>
									<tr>
										<td><strong><?php echo esc_html( $rate_lbl ); ?>%</strong></td>
										<td><?php echo esc_html( implode( ', ', $usage_bits ) ); ?></td>
										<td>
											<input type="number"
											       id="<?php echo esc_attr( $input_id ); ?>"
											       class="p4all-vat-new-rate"
											       min="0" max="100" step="0.01"
											       style="width:90px;"
											       data-from="<?php echo esc_attr( (string) $rate_val ); ?>"
											       placeholder="<?php echo esc_attr( $rate_lbl ); ?>">
											<span style="margin-left:6px;font-weight:600;">%</span>
										</td>
										<td>
											<button type="button" class="button p4all-vat-replace-btn"
											        data-from="<?php echo esc_attr( (string) $rate_val ); ?>"
											        data-input="<?php echo esc_attr( $input_id ); ?>">
												<?php esc_html_e( 'Replace', 'pay4all-form' ); ?>
											</button>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</section>
			</div>

			<?php
			// Emit the JS handler + a hidden reusable form (submitted by JS).
			// Using a hidden form + form= override on the submit lets us POST
			// to admin-post.php while the visible UI stays inside the outer
			// options.php settings form (no nested-form HTML violation).
			$vat_replace_url   = admin_url( 'admin-post.php' );
			$vat_replace_nonce = wp_create_nonce( 'p4all_replace_vat_rate' );
			// Placeholders {from} / {to} are JS-side substitutions, NOT
			// sprintf tokens - we want translators to see them intact and
			// PHP not to mangle them, which is why we don't use %s here.
			$vat_confirm_msg   = __( 'Replace every occurrence of rate {from}% with {to}% ?', 'pay4all-form' );
			$vat_invalid_msg   = __( 'Enter a valid rate (0-100) different from the current one.', 'pay4all-form' );
			wp_add_inline_script(
				\Pay4All\Form\Admin\Assets::HANDLE_JS,
				sprintf(
					'(function(){var btns=document.querySelectorAll(".p4all-vat-replace-btn");if(!btns.length)return;'
					. 'btns.forEach(function(btn){btn.addEventListener("click",function(){'
					. 'var from=parseFloat(btn.getAttribute("data-from"));'
					. 'var input=document.getElementById(btn.getAttribute("data-input"));'
					. 'var to=input?parseFloat(input.value):NaN;'
					. 'if(isNaN(to)||to<0||to>100||Math.abs(from-to)<0.001){alert(%s);return;}'
					. 'var msg=(%s).replace("{from}",String(from)).replace("{to}",String(to));'
					. 'if(!confirm(msg))return;'
					. 'var f=document.createElement("form");f.method="post";f.action=%s;'
					. 'function add(n,v){var i=document.createElement("input");i.type="hidden";i.name=n;i.value=v;f.appendChild(i);}'
					. 'add("action","p4all_replace_vat_rate");add("_p4all_vat_replace_nonce",%s);'
					. 'add("from_rate",String(from));add("to_rate",String(to));'
					. 'document.body.appendChild(f);f.submit();});});})();',
					wp_json_encode( $vat_invalid_msg ),
					wp_json_encode( $vat_confirm_msg ),
					wp_json_encode( $vat_replace_url ),
					wp_json_encode( $vat_replace_nonce )
				)
			);
			?>

		<?php elseif ( $tab === 'orders' ) : ?>
			<input type="hidden" name="p4all_form_settings[orders_submitted]" value="1">
			<div class="p4all-color-sections">
				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Numbering & status', 'pay4all-form' ); ?></h2>
					<table class="form-table">
						<tr>
							<th><label><?php esc_html_e( 'Prefix', 'pay4all-form' ); ?></label></th>
							<td><input type="text" name="p4all_form_settings[order_prefix]" value="<?php echo esc_attr( $s['order_prefix'] ); ?>" class="regular-text" style="width:160px;">
							<p class="description"><?php esc_html_e( 'Example: P4ALL-2026-000001', 'pay4all-form' ); ?></p></td>
						</tr>
						<tr>
							<th><label><?php esc_html_e( 'Include year', 'pay4all-form' ); ?></label></th>
							<td><label><input type="checkbox" name="p4all_form_settings[order_use_year]" value="1" <?php checked( $s['order_use_year'], 1 ); ?>> <?php esc_html_e( 'Enabled', 'pay4all-form' ); ?></label></td>
						</tr>
						<tr>
							<th><label><?php esc_html_e( 'Starting number', 'pay4all-form' ); ?></label></th>
							<td><input type="number" name="p4all_form_settings[order_start_number]" value="<?php echo esc_attr( $s['order_start_number'] ); ?>" min="1" style="width:120px;"></td>
						</tr>
						<tr>
							<th><label><?php esc_html_e( 'Default status', 'pay4all-form' ); ?></label></th>
							<td>
								<select name="p4all_form_settings[order_default_status]">
									<?php foreach ( Statuses::all() as $slug => $data ) : ?>
										<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $s['order_default_status'], $slug ); ?>><?php echo esc_html( $data['label'] ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th><label><?php esc_html_e( 'Allow deletion', 'pay4all-form' ); ?></label></th>
							<td><label><input type="checkbox" name="p4all_form_settings[allow_delete_orders]" value="1" <?php checked( $s['allow_delete_orders'], 1 ); ?>> <?php esc_html_e( 'Allow manual deletion of orders', 'pay4all-form' ); ?></label></td>
						</tr>
					</table>
				</section>

			</div>

		<?php elseif ( $tab === 'delivery_hours' ) :
			$delivery_day_labels = Schema::delivery_day_labels();
			$delivery_days_saved = is_array( $s['delivery_days'] ?? null ) ? $s['delivery_days'] : Schema::default_delivery_days();
			$delivery_holidays   = (string) ( $s['delivery_holidays'] ?? '' );
			$delivery_slot_iv    = (int) ( $s['delivery_slot_interval'] ?? 30 );
			if ( ! in_array( $delivery_slot_iv, [ 15, 30, 60 ], true ) ) { $delivery_slot_iv = 30; }
			// Notice period in minutes. Schema handles the conversion for
			// installs that still hold the pre-minutes `delivery_lead_hours`.
			$delivery_lead_min   = Schema::delivery_lead_minutes();
			?>
			<input type="hidden" name="p4all_form_settings[delivery_hours_submitted]" value="1">
			<div class="p4all-color-sections">
				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Daily opening hours', 'pay4all-form' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'For each day of the week, tick « Closed » or add one or more time slots (e.g. 07:00 - 10:00, 14:00 - 17:00). Empty slots or slots whose end time is ≤ start time are ignored on save.', 'pay4all-form' ); ?>
					</p>
					<div class="p4all-delivery-days">
						<?php foreach ( $delivery_day_labels as $day_code => $day_label ) :
							$day_data = isset( $delivery_days_saved[ $day_code ] ) && is_array( $delivery_days_saved[ $day_code ] )
								? $delivery_days_saved[ $day_code ]
								: [ 'closed' => 0, 'slots' => [] ];
							$day_closed = ! empty( $day_data['closed'] );
							$day_slots  = isset( $day_data['slots'] ) && is_array( $day_data['slots'] ) ? $day_data['slots'] : [];
							if ( empty( $day_slots ) && ! $day_closed ) { $day_slots = [ [ 'start' => '', 'end' => '' ] ]; }
							$name_prefix = 'p4all_form_settings[delivery_days][' . $day_code . ']';
							?>
							<div class="p4all-delivery-day<?php echo $day_closed ? ' is-closed' : ''; ?>" data-day="<?php echo esc_attr( $day_code ); ?>">
								<div class="p4all-delivery-day-head">
									<strong class="p4all-delivery-day-label"><?php echo esc_html( $day_label ); ?></strong>
									<label class="p4all-delivery-day-closed">
										<input type="hidden" name="<?php echo esc_attr( $name_prefix ); ?>[closed]" value="0">
										<input type="checkbox" class="p4all-delivery-day-closed-input" value="1"
										       name="<?php echo esc_attr( $name_prefix ); ?>[closed]"
										       <?php checked( $day_closed ); ?>>
										<?php esc_html_e( 'Closed', 'pay4all-form' ); ?>
									</label>
								</div>
								<ul class="p4all-delivery-slots" data-name-prefix="<?php echo esc_attr( $name_prefix ); ?>[slots]"<?php echo $day_closed ? ' hidden' : ''; ?>>
									<?php foreach ( array_values( $day_slots ) as $i => $slot ) :
										$s_start = (string) ( $slot['start'] ?? '' );
										$s_end   = (string) ( $slot['end']   ?? '' );
										?>
										<li class="p4all-delivery-slot">
											<input type="time"
											       name="<?php echo esc_attr( $name_prefix ); ?>[slots][<?php echo (int) $i; ?>][start]"
											       value="<?php echo esc_attr( $s_start ); ?>">
											<span class="p4all-delivery-slot-sep">-</span>
											<input type="time"
											       name="<?php echo esc_attr( $name_prefix ); ?>[slots][<?php echo (int) $i; ?>][end]"
											       value="<?php echo esc_attr( $s_end ); ?>">
											<button type="button"
											        class="p4all-delivery-slot-remove"
											        title="<?php esc_attr_e( 'Supprimer la tranche', 'pay4all-form' ); ?>"
											        aria-label="<?php esc_attr_e( 'Supprimer la tranche', 'pay4all-form' ); ?>">
												<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path><path d="M10 11v6"></path><path d="M14 11v6"></path><path d="M9 6V4a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"></path></svg>
											</button>
										</li>
									<?php endforeach; ?>
								</ul>
								<p class="p4all-delivery-slot-addrow"<?php echo $day_closed ? ' hidden' : ''; ?>>
									<button type="button" class="button p4all-delivery-slot-add">
										+ <?php esc_html_e( 'Add a time slot', 'pay4all-form' ); ?>
									</button>
								</p>
							</div>
						<?php endforeach; ?>
					</div>
				</section>

				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Slots and lead time', 'pay4all-form' ); ?></h2>
					<table class="form-table">
						<tr>
							<th scope="row">
								<label for="p4all_delivery_slot_interval"><?php esc_html_e( 'Deliverable every', 'pay4all-form' ); ?></label>
							</th>
							<td>
								<select id="p4all_delivery_slot_interval" name="p4all_form_settings[delivery_slot_interval]">
									<?php foreach ( [ 15, 30, 60 ] as $iv_choice ) : ?>
										<option value="<?php echo esc_attr( (string) $iv_choice ); ?>" <?php selected( $delivery_slot_iv, $iv_choice ); ?>>
											<?php
											/* translators: %d = minutes */
											echo esc_html( sprintf( __( '%d minutes', 'pay4all-form' ), $iv_choice ) );
											?>
										</option>
									<?php endforeach; ?>
								</select>
								<p class="description">
									<?php esc_html_e( 'Interval offered to the customer in the slot list, within each configured time range.', 'pay4all-form' ); ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="p4all_delivery_lead_minutes"><?php esc_html_e( 'Order lead time', 'pay4all-form' ); ?></label>
							</th>
							<td>
								<input type="number"
								       id="p4all_delivery_lead_minutes"
								       name="p4all_form_settings[delivery_lead_minutes]"
								       value="<?php echo esc_attr( (string) $delivery_lead_min ); ?>"
								       min="0" max="10080" step="1"
								       style="width:90px;">
								<span style="margin-left:4px;"><?php esc_html_e( 'minutes', 'pay4all-form' ); ?></span>
								<p class="description">
									<?php esc_html_e( 'Minimum number of minutes between the order and the picked slot. Prevents the customer from ordering for a slot too close. Set 0 for no lead time; the maximum is 10080 minutes (7 days).', 'pay4all-form' ); ?>
								</p>
							</td>
						</tr>
					</table>
				</section>

				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Holidays and vacations', 'pay4all-form' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'Choose a single date or a date range, then click Add. Each entry appears below as a tag with a delete button.', 'pay4all-form' ); ?>
					</p>
					<div class="p4all-delivery-holidays-picker">
						<label>
							<span><?php esc_html_e( 'From', 'pay4all-form' ); ?></span>
							<input type="date" id="p4all-holiday-start">
						</label>
						<label>
							<span><?php esc_html_e( 'To (optional)', 'pay4all-form' ); ?></span>
							<input type="date" id="p4all-holiday-end">
						</label>
						<button type="button" class="button" id="p4all-holiday-add">
							+ <?php esc_html_e( 'Add', 'pay4all-form' ); ?>
						</button>
					</div>
					<div id="p4all-holiday-tags" class="p4all-holiday-tags" aria-live="polite"></div>
					<?php
					// Hidden textarea keeps the same storage shape (one entry
					// per line) so the sanitizer + all downstream readers keep
					// working unchanged. The tags UI + date picker above are
					// pure JS enhancements that read/write this field.
					?>
					<textarea name="p4all_form_settings[delivery_holidays]"
					          id="p4all-delivery-holidays"
					          hidden><?php echo esc_textarea( $delivery_holidays ); ?></textarea>
				</section>

				<?php
				// Since 2.7 : NPA restriction is per-delivery, edited on each
				// delivery mode via the « Livraison à certains lieux » toggle.
				// The former « Lieux de livraison (NPA) » section here is gone.
				?>
			</div>

			<template id="p4all-delivery-slot-tpl">
				<li class="p4all-delivery-slot">
					<input type="time" data-name="[__I__][start]" value="">
					<span class="p4all-delivery-slot-sep">-</span>
					<input type="time" data-name="[__I__][end]" value="">
					<button type="button"
					        class="p4all-delivery-slot-remove"
					        title="<?php esc_attr_e( 'Supprimer la tranche', 'pay4all-form' ); ?>"
					        aria-label="<?php esc_attr_e( 'Supprimer la tranche', 'pay4all-form' ); ?>">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path><path d="M10 11v6"></path><path d="M14 11v6"></path><path d="M9 6V4a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"></path></svg>
					</button>
				</li>
			</template>

			<style>
				.p4all-delivery-days{display:flex;flex-direction:column;gap:8px;margin-top:8px}
				.p4all-delivery-day{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:10px 12px}
				.p4all-delivery-day.is-closed{background:#f6f7f7}
				.p4all-delivery-day-head{display:flex;align-items:center;gap:16px;margin-bottom:6px}
				.p4all-delivery-day-label{min-width:100px}
				.p4all-delivery-day-closed{display:inline-flex;align-items:center;gap:6px;font-size:12px;color:#50575e}
				.p4all-delivery-slots{list-style:none;margin:0 0 4px;padding:0;display:flex;flex-direction:column;gap:4px}
				.p4all-delivery-slot{display:flex;align-items:center;gap:8px}
				.p4all-delivery-slot input[type=time]{width:120px}
				.p4all-delivery-slot-sep{color:#8c8f94;font-weight:600}
				.p4all-delivery-slot-remove{background:transparent;border:0;color:#b32d2e;cursor:pointer;padding:4px 6px;line-height:0;display:inline-flex;align-items:center;justify-content:center;border-radius:4px}
				.p4all-delivery-slot-remove:hover{color:#7a1e1f;background:#fdecec}
				.p4all-delivery-holidays-picker{display:flex;flex-wrap:wrap;align-items:flex-end;gap:12px;margin:8px 0 10px}
				.p4all-delivery-holidays-picker label{display:flex;flex-direction:column;font-size:12px;color:#50575e;gap:2px}
				.p4all-delivery-holidays-picker input[type=date]{padding:4px 6px;font-family:inherit}
				.p4all-holiday-tags{display:flex;flex-wrap:wrap;gap:6px;min-height:32px;padding:6px;background:#fff;border:1px solid #dcdcde;border-radius:6px}
				.p4all-holiday-tag{display:inline-flex;align-items:center;gap:4px;padding:4px 4px 4px 10px;background:#eef4fb;color:#1d5a91;border:1px solid #c3d9ee;border-radius:14px;font-size:12px;font-family:inherit}
				.p4all-holiday-tag-remove{background:transparent;border:0;color:#1d5a91;cursor:pointer;font-size:16px;line-height:1;padding:0 6px;border-radius:50%}
				.p4all-holiday-tag-remove:hover{background:#c3d9ee;color:#0a3d70}
				.p4all-holiday-empty{color:#8c8f94;font-style:italic;font-size:12px;padding:2px 4px}
				.p4all-delivery-npas-picker{display:flex;flex-wrap:wrap;align-items:flex-end;gap:12px;margin:8px 0 10px}
				.p4all-delivery-npas-picker label{display:flex;flex-direction:column;font-size:12px;color:#50575e;gap:2px}
				.p4all-npa-tags{display:flex;flex-wrap:wrap;gap:6px;min-height:32px;padding:6px;background:#fff;border:1px solid #dcdcde;border-radius:6px}
				.p4all-npa-tag{display:inline-flex;align-items:center;gap:4px;padding:4px 4px 4px 10px;background:#eef4fb;color:#1d5a91;border:1px solid #c3d9ee;border-radius:14px;font-size:12px;font-family:inherit}
				.p4all-npa-tag-remove{background:transparent;border:0;color:#1d5a91;cursor:pointer;font-size:16px;line-height:1;padding:0 6px;border-radius:50%}
				.p4all-npa-tag-remove:hover{background:#c3d9ee;color:#0a3d70}
				.p4all-npa-empty{color:#8c8f94;font-style:italic;font-size:12px;padding:2px 4px}
				.p4all-delivery-slot-addrow{margin:4px 0 0}
			</style>

			<script>
			(function () {
				var tplNode = document.getElementById('p4all-delivery-slot-tpl');
				if (!tplNode) { return; }
				// Rebuild every name from the row's position + input role (first
				// input = start, second = end). Called after any add / remove
				// so PHP receives a tight 0..N array with no gaps.
				function reindexSlots (list) {
					var prefix = list.getAttribute('data-name-prefix') || '';
					list.querySelectorAll(':scope > .p4all-delivery-slot').forEach(function (li, i) {
						var inputs = li.querySelectorAll('input[type=time]');
						if (inputs[0]) { inputs[0].setAttribute('name', prefix + '[' + i + '][start]'); inputs[0].removeAttribute('data-name'); }
						if (inputs[1]) { inputs[1].setAttribute('name', prefix + '[' + i + '][end]');   inputs[1].removeAttribute('data-name'); }
					});
				}
				// Holidays picker + tag list. The hidden textarea keeps holding
				// one entry per line (unchanged storage shape). Each existing
				// line is rendered as a removable tag on load ; the date
				// picker adds new lines + refreshes the tag view. Duplicates
				// are silently ignored on add.
				(function () {
					var addBtn  = document.getElementById('p4all-holiday-add');
					var startEl = document.getElementById('p4all-holiday-start');
					var endEl   = document.getElementById('p4all-holiday-end');
					var textEl  = document.getElementById('p4all-delivery-holidays');
					var tagsEl  = document.getElementById('p4all-holiday-tags');
					if (!addBtn || !startEl || !endEl || !textEl || !tagsEl) { return; }

					var i18nEmpty  = <?php echo wp_json_encode( __( 'Aucune date. Utilisez le formulaire ci-dessus pour en ajouter.', 'pay4all-form' ) ); ?>;
					var i18nRemove = <?php echo wp_json_encode( __( 'Delete', 'pay4all-form' ) ); ?>;

					function toDMY (iso) {
						// iso = « YYYY-MM-DD » from <input type=date>
						var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || '');
						return m ? (m[3] + '.' + m[2] + '.' + m[1]) : '';
					}
					// Sort key = the entry's earliest DD.MM.YYYY converted to
					// YYYYMMDD so string comparison matches chronological
					// order. Ranges sort by their start date. Anything the
					// regex can't parse falls at the end (« 99999999 ») so
					// legacy free-text lines don't crash the sort.
					function sortKey (line) {
						var m = /(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{2,4})/.exec(line);
						if (!m) { return '99999999'; }
						var y = m[3].length === 2 ? ('20' + m[3]) : m[3];
						return y + ('0' + m[2]).slice(-2) + ('0' + m[1]).slice(-2);
					}
					function currentLines () {
						return textEl.value.split(/\r?\n/)
							.map(function (l) { return l.trim(); })
							.filter(Boolean)
							.sort(function (a, b) {
								var ka = sortKey(a), kb = sortKey(b);
								if (ka < kb) { return -1; }
								if (ka > kb) { return 1; }
								return 0;
							});
					}
					function writeLines (lines) {
						textEl.value = lines.join('\n');
					}
					function renderTags () {
						tagsEl.innerHTML = '';
						var lines = currentLines();
						if (lines.length === 0) {
							var empty = document.createElement('em');
							empty.className = 'p4all-holiday-empty';
							empty.textContent = i18nEmpty;
							tagsEl.appendChild(empty);
							return;
						}
						lines.forEach(function (line, idx) {
							var tag = document.createElement('span');
							tag.className = 'p4all-holiday-tag';
							var lbl = document.createElement('span');
							lbl.className = 'p4all-holiday-tag-label';
							lbl.textContent = line;
							var btn = document.createElement('button');
							btn.type = 'button';
							btn.className = 'p4all-holiday-tag-remove';
							btn.setAttribute('aria-label', i18nRemove + ' : ' + line);
							btn.title = i18nRemove;
							btn.textContent = '×';
							btn.addEventListener('click', function () {
								var next = currentLines();
								next.splice(idx, 1);
								writeLines(next);
								renderTags();
							});
							tag.appendChild(lbl);
							tag.appendChild(btn);
							tagsEl.appendChild(tag);
						});
					}

					addBtn.addEventListener('click', function () {
						var s = startEl.value;
						var e = endEl.value;
						if (!s) { startEl.focus(); return; }
						if (e && e < s) { var swap = e; e = s; s = swap; }
						var entry = (e && e !== s) ? (toDMY(s) + ' - ' + toDMY(e)) : toDMY(s);
						if (!entry) { return; }
						var lines = currentLines();
						if (lines.indexOf(entry) === -1) {
							lines.push(entry);
							writeLines(lines);
							renderTags();
						}
						startEl.value = '';
						endEl.value   = '';
						startEl.focus();
					});

					renderTags();
				})();

				// NPA picker + tags. Same UX as the holidays picker : merchant
				// types one NPA at a time, hits Enter or clicks Add, tag pops
				// up with a delete button. Sorted numerically-first (natural
				// sort) so « 2000, 200, 10 » becomes « 10, 200, 2000 ». Stores
				// the flat comma-separated list back into the hidden input so
				// the server-side sanitize doesn't need to change.
				(function () {
					var addBtn   = document.getElementById('p4all-npa-add');
					var inputEl  = document.getElementById('p4all-npa-input');
					var storeEl  = document.getElementById('p4all-delivery-npas');
					var tagsEl   = document.getElementById('p4all-npa-tags');
					if (!addBtn || !inputEl || !storeEl || !tagsEl) { return; }

					var i18nEmpty  = <?php echo wp_json_encode( __( 'No postal code. Delivery everywhere.', 'pay4all-form' ) ); ?>;
					var i18nRemove = <?php echo wp_json_encode( __( 'Delete', 'pay4all-form' ) ); ?>;

					function currentList () {
						return storeEl.value.split(/[,;\s]+/)
							.map(function (s) { return s.trim().toUpperCase(); })
							.filter(Boolean)
							.sort(function (a, b) {
								// « Natural sort » : numeric-first for pure
								// digits, alphabetic otherwise. Options object
								// with numeric:true handles mixed alnum too.
								return a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' });
							});
					}
					function writeList (list) {
						storeEl.value = list.join(', ');
					}
					function renderTags () {
						tagsEl.innerHTML = '';
						var list = currentList();
						if (list.length === 0) {
							var empty = document.createElement('em');
							empty.className = 'p4all-npa-empty';
							empty.textContent = i18nEmpty;
							tagsEl.appendChild(empty);
							return;
						}
						list.forEach(function (npa, idx) {
							var tag = document.createElement('span');
							tag.className = 'p4all-npa-tag';
							var lbl = document.createElement('span');
							lbl.textContent = npa;
							var btn = document.createElement('button');
							btn.type = 'button';
							btn.className = 'p4all-npa-tag-remove';
							btn.setAttribute('aria-label', i18nRemove + ' : ' + npa);
							btn.title = i18nRemove;
							btn.textContent = '×';
							btn.addEventListener('click', function () {
								var next = currentList();
								next.splice(idx, 1);
								writeList(next);
								renderTags();
							});
							tag.appendChild(lbl);
							tag.appendChild(btn);
							tagsEl.appendChild(tag);
						});
					}
					function addNpa () {
						var raw = String(inputEl.value || '').trim().toUpperCase().replace(/[^A-Z0-9-]/g, '');
						if (raw.length < 2 || raw.length > 10) { inputEl.focus(); return; }
						var list = currentList();
						if (list.indexOf(raw) === -1) {
							list.push(raw);
							writeList(list);
							renderTags();
						}
						inputEl.value = '';
						inputEl.focus();
					}
					addBtn.addEventListener('click', addNpa);
					inputEl.addEventListener('keydown', function (e) {
						if (e.key === 'Enter') { e.preventDefault(); addNpa(); }
					});
					renderTags();
				})();

				document.querySelectorAll('.p4all-delivery-day').forEach(function (dayEl) {
					var closedCb = dayEl.querySelector('.p4all-delivery-day-closed-input');
					var slotsUl  = dayEl.querySelector('.p4all-delivery-slots');
					var addRow   = dayEl.querySelector('.p4all-delivery-slot-addrow');
					var addBtn   = dayEl.querySelector('.p4all-delivery-slot-add');
					if (closedCb) {
						closedCb.addEventListener('change', function () {
							var isClosed = closedCb.checked;
							dayEl.classList.toggle('is-closed', isClosed);
							if (slotsUl) { slotsUl.hidden = isClosed; }
							if (addRow)  { addRow.hidden  = isClosed; }
						});
					}
					if (addBtn && slotsUl) {
						addBtn.addEventListener('click', function () {
							var clone = tplNode.content.cloneNode(true).querySelector('li.p4all-delivery-slot');
							if (!clone) { return; }
							slotsUl.appendChild(clone);
							reindexSlots(slotsUl);
							var first = clone.querySelector('input[type=time]');
							if (first) { first.focus(); }
						});
					}
					if (slotsUl) {
						slotsUl.addEventListener('click', function (ev) {
							var btn = ev.target.closest ? ev.target.closest('.p4all-delivery-slot-remove') : null;
							if (!btn) { return; }
							var li = btn.closest('li.p4all-delivery-slot');
							if (!li) { return; }
							if (!window.confirm(<?php echo wp_json_encode( __( 'Delete this time slot?', 'pay4all-form' ) ); ?>)) { return; }
							li.parentNode.removeChild(li);
							reindexSlots(slotsUl);
						});
						reindexSlots(slotsUl);
					}
				});
			})();
			</script>

		<?php elseif ( $tab === 'payments' ) :
			$pay_languages = (array) ( $s['languages'] ?? [] );
			$pay_languages = array_values( array_intersect( $pay_languages, Schema::SUPPORTED_LANGUAGES ) );
			if ( empty( $pay_languages ) ) { $pay_languages = Schema::default_languages(); }
			// Landing-page URLs on pay4all.net, localised via ?lang= like the
			// Add-ons page cards. Reuses the same admin_lang() resolver so
			// the three panels below stay consistent when the merchant switches
			// their WP admin language.
			$pay_landing_lang = AddOnsPage::admin_lang();
			$pay_landing_twint  = add_query_arg( 'lang', $pay_landing_lang, 'https://pay4all.net/p/twint-woocommerce' );
			$pay_landing_stripe = add_query_arg( 'lang', $pay_landing_lang, 'https://pay4all.net/p/stripe-form-order' );
			$pay_landing_mypos  = add_query_arg( 'lang', $pay_landing_lang, 'https://pay4all.net/p/mypos-form-order' );
			$pay_lang_labels = [
				'fr' => __( 'French', 'pay4all-form' ),
				'de' => __( 'German', 'pay4all-form' ),
				'it' => __( 'Italian',  'pay4all-form' ),
				'en' => __( 'English',  'pay4all-form' ),
			];
			$pay_methods = [
				'pickup'        => __( 'Pay at pickup',            'pay4all-form' ),
				'on_delivery'   => __( 'Pay on delivery',          'pay4all-form' ),
				'bank_transfer' => __( 'Bank transfer',            'pay4all-form' ),
				'twint_auto'    => __( 'TWINT payment',            'pay4all-form' ),
				'stripe'        => __( 'Credit card payment with Stripe', 'pay4all-form' ),
				'mypos'         => __( 'Credit card payment with MyPos', 'pay4all-form' ),
			];
			$saved_desc = (array) ( $s['payment_descriptions'] ?? [] );
			?>
			<input type="hidden" name="p4all_form_settings[payment_descriptions_submitted]" value="1">
			<div class="p4all-color-sections">
				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Payment methods', 'pay4all-form' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'All methods are available globally. The selection of methods to offer is made per form, in its edit screen. The description shown to the customer follows the site language (WPML / Polylang compatible).', 'pay4all-form' ); ?>
					</p>

					<?php
					// One accordion per activated language. The first language listed
					// in Réglages › Langue stays open by default; the rest collapse.
					$pay_first_lang = $pay_languages[0] ?? '';
					foreach ( $pay_languages as $code ) :
						$lang_lbl = $pay_lang_labels[ $code ] ?? strtoupper( $code );
						?>
						<details class="p4all-pay-accordion" <?php echo $code === $pay_first_lang ? 'open' : ''; ?>>
							<summary>
								<?php echo esc_html( $lang_lbl ); ?>
								<span class="p4all-pay-langbadge"><?php echo esc_html( $code ); ?></span>
							</summary>
							<?php foreach ( $pay_methods as $method_key => $method_label ) :
								// Localised default: switch to $code's WP locale
								// so the shipped .mo file resolves the payment
								// description in the accordion's own language
								// (preserves the empty-field-shows-placeholder
								// UX).
								$default = Schema::payment_default_for( $method_key, $code );
								$saved   = (string) ( $saved_desc[ $method_key ][ $code ] ?? '' );
								$value   = $saved !== '' ? $saved : $default;
								$name    = 'p4all_form_settings[payment_descriptions][' . esc_attr( $method_key ) . '][' . esc_attr( $code ) . ']';
								?>
								<div class="p4all-pay-method">
									<h4><?php echo esc_html( $method_label ); ?></h4>
									<div class="p4all-pay-field">
										<?php if ( $method_key === 'bank_transfer' ) : ?>
											<?php // Bank details are always multi-line (IBAN + BIC +
											// beneficiary), so a textarea gives the merchant a proper
											// place to type them. Rendered with white-space:pre-wrap at
											// checkout + in the customer email so the newlines survive. ?>
											<textarea name="<?php echo esc_attr( $name ); ?>"
											          rows="5"
											          placeholder="<?php echo esc_attr( $default ); ?>"
											          class="large-text"><?php echo esc_textarea( $value ); ?></textarea>
										<?php else : ?>
											<input type="text"
											       name="<?php echo esc_attr( $name ); ?>"
											       value="<?php echo esc_attr( $value ); ?>"
											       placeholder="<?php echo esc_attr( $default ); ?>"
											       class="large-text">
										<?php endif; ?>
									</div>

									<?php if ( $method_key === 'twint_auto' ) : ?>
										<div class="p4all-pay-note">
											<?php if ( Pro::is_twint_active() ) : ?>
												✅ <?php esc_html_e( 'Pay4All Twint is active. TWINT payments will be confirmed automatically.', 'pay4all-form' ); ?>
											<?php else : ?>
												<strong><?php esc_html_e( 'How to enable TWINT payments', 'pay4all-form' ); ?></strong>
												<ol style="margin:6px 0 6px 20px;">
													<li><?php esc_html_e( 'Open a TWINT merchant account (Switzerland only).', 'pay4all-form' ); ?></li>
													<li><?php esc_html_e( 'Install the Pay4All for TWINT extension.', 'pay4all-form' ); ?></li>
													<li><?php esc_html_e( 'Configure your TWINT credentials in the extension settings.', 'pay4all-form' ); ?></li>
												</ol>
												<strong><?php esc_html_e( 'Advantages', 'pay4all-form' ); ?></strong>
												<ul style="margin:6px 0 10px 20px;list-style:disc;">
													<li><?php esc_html_e( 'Payment method used by most Swiss consumers.', 'pay4all-form' ); ?></li>
													<li><?php esc_html_e( 'Automatic confirmation of the order once the customer approves the payment on their phone.', 'pay4all-form' ); ?></li>
													<li><?php esc_html_e( 'CHF only - dedicated to the Swiss market.', 'pay4all-form' ); ?></li>
												</ul>
												<a href="<?php echo esc_url( $pay_landing_twint ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Discover Pay4All Twint', 'pay4all-form' ); ?> ↗</a>
											<?php endif; ?>
										</div>
									<?php endif; ?>

									<?php if ( $method_key === 'stripe' ) : ?>
										<div class="p4all-pay-note">
											<?php if ( Stripe::is_active() ) : ?>
												✅ <?php esc_html_e( 'Pay4All Stripe is active. Credit card payments will be processed automatically via Stripe Checkout.', 'pay4all-form' ); ?>
											<?php else : ?>
												<strong><?php esc_html_e( 'How to enable credit card payments with Stripe', 'pay4all-form' ); ?></strong>
												<ol style="margin:6px 0 6px 20px;">
													<li><?php esc_html_e( 'Create a Stripe account.', 'pay4all-form' ); ?></li>
													<li><?php esc_html_e( 'Install the Pay4All Stripe extension.', 'pay4all-form' ); ?></li>
													<li><?php esc_html_e( 'Paste your Stripe API keys and create the webhook.', 'pay4all-form' ); ?></li>
												</ol>
												<strong><?php esc_html_e( 'Advantages', 'pay4all-form' ); ?></strong>
												<ul style="margin:6px 0 10px 20px;list-style:disc;">
													<li><?php esc_html_e( 'Different cards accepted depending on the country (Visa, Mastercard, Amex, Apple Pay, Google Pay, Link…).', 'pay4all-form' ); ?></li>
													<li><?php esc_html_e( 'Supports recurring payments for subscriptions.', 'pay4all-form' ); ?></li>
												</ul>
												<a href="<?php echo esc_url( $pay_landing_stripe ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Discover Pay4All Stripe', 'pay4all-form' ); ?> ↗</a>
											<?php endif; ?>
										</div>
									<?php endif; ?>

									<?php if ( $method_key === 'mypos' ) : ?>
										<div class="p4all-pay-note">
											<?php if ( MyPos::is_active() ) : ?>
												✅ <?php esc_html_e( 'Pay4All for myPOS is active. Card payments will be processed automatically via the myPOS Checkout page.', 'pay4all-form' ); ?>
											<?php else : ?>
												<strong><?php esc_html_e( 'How to enable credit card payments with myPOS', 'pay4all-form' ); ?></strong>
												<ol style="margin:6px 0 6px 20px;">
													<li><?php esc_html_e( 'Create a myPOS account.', 'pay4all-form' ); ?></li>
													<li><?php esc_html_e( 'Install the Pay4All for myPOS extension.', 'pay4all-form' ); ?></li>
													<li><?php esc_html_e( 'Paste your myPOS Configuration Pack in the extension settings.', 'pay4all-form' ); ?></li>
												</ol>
												<strong><?php esc_html_e( 'Advantages', 'pay4all-form' ); ?></strong>
												<ul style="margin:6px 0 10px 20px;list-style:disc;">
													<li><?php esc_html_e( 'Different cards accepted depending on the country.', 'pay4all-form' ); ?></li>
													<li><?php esc_html_e( 'Physical POS terminals and payment tools for brick-and-mortar shops.', 'pay4all-form' ); ?></li>
													<li><?php esc_html_e( 'Virtual credit card that lets you spend the money collected on your myPOS account without transferring it to a bank first.', 'pay4all-form' ); ?></li>
												</ul>
												<a href="<?php echo esc_url( $pay_landing_mypos ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Discover Pay4All for myPOS', 'pay4all-form' ); ?> ↗</a>
											<?php endif; ?>
										</div>
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
						</details>
					<?php endforeach; ?>
				</section>
			</div>

		<?php elseif ( $tab === 'currency' ) :
			// Strict pay4all-for-twint check ; the loose Pro::is_active()
			// used to include pay4all-pro alone which triggered the CHF
			// lock even when TWINT charging wasn't installed.
			$twint_active = class_exists( '\\Pay4All\\Form\\Integrations\\Pro' )
				&& \Pay4All\Form\Integrations\Pro::is_twint_active();
			?>
			<div class="p4all-color-sections">
				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Currency', 'pay4all-form' ); ?></h2>
					<?php if ( $twint_active ) : ?>
						<p class="description">
							<?php esc_html_e( 'Pay4All Twint is enabled: the currency is locked to CHF (TWINT settles in Swiss francs only). You can still configure the display format (position, decimals, separators).', 'pay4all-form' ); ?>
						</p>
					<?php else : ?>
						<p class="description">
							<?php esc_html_e( 'Choose the currency used for price display and billing. All the listed currencies are accepted by Stripe Checkout. If you enable Pay4All Twint later, the currency will be automatically re-locked to CHF.', 'pay4all-form' ); ?>
						</p>
					<?php endif; ?>
					<table class="form-table">
						<?php if ( $twint_active ) : ?>
							<tr><th><label><?php esc_html_e( 'Currency code', 'pay4all-form' ); ?></label></th>
								<td><input type="text" value="CHF" maxlength="6" style="width:80px;background:#f0f0f1;color:#665665;" disabled readonly></td></tr>
							<tr><th><label><?php esc_html_e( 'Symbol', 'pay4all-form' ); ?></label></th>
								<td><input type="text" value="CHF" maxlength="6" style="width:80px;background:#f0f0f1;color:#665665;" disabled readonly></td></tr>
						<?php else : ?>
							<tr>
								<th><label for="p4all_currency_code"><?php esc_html_e( 'Currency code', 'pay4all-form' ); ?></label></th>
								<td>
									<select id="p4all_currency_code" name="p4all_form_settings[currency_code]" style="min-width:280px;">
										<?php
										$current_code    = strtoupper( (string) ( $s['currency_code'] ?? 'CHF' ) );
										$currency_options = \Pay4All\Form\Admin\Settings\Schema::available_currencies();
										foreach ( $currency_options as $code => $label ) :
											$default_symbol   = \Pay4All\Form\Admin\Settings\Schema::currency_symbol_default( $code );
											$default_position = \Pay4All\Form\Admin\Settings\Schema::currency_position_default( $code );
											?>
											<option value="<?php echo esc_attr( $code ); ?>"
													data-symbol="<?php echo esc_attr( $default_symbol ); ?>"
													data-position="<?php echo esc_attr( $default_position ); ?>"
													<?php selected( $current_code, $code ); ?>>
												<?php echo esc_html( $code . ' - ' . $label ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
							<tr>
								<th><label for="p4all_currency_symbol"><?php esc_html_e( 'Symbol', 'pay4all-form' ); ?></label></th>
								<td>
									<input type="text" id="p4all_currency_symbol" name="p4all_form_settings[currency_symbol]"
										   value="<?php echo esc_attr( $s['currency_symbol'] ); ?>"
										   maxlength="6" style="width:80px;">
									<p class="description"><?php esc_html_e( "Automatically pre-filled when you change the currency. You can customize it.", 'pay4all-form' ); ?></p>
								</td>
							</tr>
						<?php endif; ?>
						<tr><th><label for="p4all_currency_position"><?php esc_html_e( 'Position', 'pay4all-form' ); ?></label></th>
							<td>
								<?php
								$position_current_symbol = (string) ( $s['currency_symbol'] ?? 'CHF' );
								/* translators: %s = currency symbol (e.g. €, CHF, $) */
								$position_before_tpl = __( 'Before: %s 12.00', 'pay4all-form' );
								/* translators: %s = currency symbol (e.g. €, CHF, $) */
								$position_after_tpl  = __( 'After: 12.00 %s', 'pay4all-form' );
								?>
								<select id="p4all_currency_position" name="p4all_form_settings[currency_position]">
									<option value="before" data-tpl="<?php echo esc_attr( $position_before_tpl ); ?>" <?php selected( $s['currency_position'], 'before' ); ?>>
										<?php echo esc_html( sprintf( $position_before_tpl, $position_current_symbol ) ); ?>
									</option>
									<option value="after" data-tpl="<?php echo esc_attr( $position_after_tpl ); ?>" <?php selected( $s['currency_position'], 'after' ); ?>>
										<?php echo esc_html( sprintf( $position_after_tpl, $position_current_symbol ) ); ?>
									</option>
								</select>
							</td></tr>
						<tr><th><label><?php esc_html_e( 'Decimals', 'pay4all-form' ); ?></label></th>
							<td><input type="number" min="0" max="4" name="p4all_form_settings[currency_decimals]" value="<?php echo esc_attr( $s['currency_decimals'] ); ?>" style="width:60px;"></td></tr>
						<tr><th><label for="p4all_dec_sep"><?php esc_html_e( 'Decimal separator (cents)', 'pay4all-form' ); ?></label></th>
							<td>
								<select id="p4all_dec_sep" name="p4all_form_settings[currency_dec_sep]">
									<option value="." <?php selected( $s['currency_dec_sep'], '.' ); ?>>.</option>
									<option value="," <?php selected( $s['currency_dec_sep'], ',' ); ?>>,</option>
								</select>
								<p class="description"><?php esc_html_e( 'Default: . (12.50)', 'pay4all-form' ); ?></p>
							</td></tr>
						<tr><th><label for="p4all_thou_sep"><?php esc_html_e( 'Thousands separator', 'pay4all-form' ); ?></label></th>
							<td>
								<select id="p4all_thou_sep" name="p4all_form_settings[currency_thou_sep]">
									<option value="'" <?php selected( $s['currency_thou_sep'], "'" ); ?>>'</option>
									<option value=" " <?php selected( $s['currency_thou_sep'], ' ' ); ?>><?php esc_html_e( 'space', 'pay4all-form' ); ?></option>
									<option value="." <?php selected( $s['currency_thou_sep'], '.' ); ?>>.</option>
									<option value="," <?php selected( $s['currency_thou_sep'], ',' ); ?>>,</option>
									<option value=""  <?php selected( $s['currency_thou_sep'], '' );  ?>><?php esc_html_e( 'none', 'pay4all-form' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( "Default: ' (1'200.50)", 'pay4all-form' ); ?></p>
							</td></tr>
					</table>
				</section>

				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Weight', 'pay4all-form' ); ?></h2>
					<p class="description" style="margin-bottom:12px;">
						<?php esc_html_e( 'Unit used to display product weights on the order form, invoice and delivery note. Merchants who ship internationally should keep kg (metric); pick lb only for US-based shops.', 'pay4all-form' ); ?>
					</p>
					<table class="form-table">
						<tr>
							<th><label><?php esc_html_e( 'Weight unit', 'pay4all-form' ); ?></label></th>
							<td>
								<?php $p4a_weight_unit = (string) ( $s['weight_unit'] ?? 'kg' ); ?>
								<label style="margin-right:16px;">
									<input type="radio" name="p4all_form_settings[weight_unit]" value="kg" <?php checked( $p4a_weight_unit, 'kg' ); ?>>
									<?php esc_html_e( 'Kilograms (kg)', 'pay4all-form' ); ?>
								</label>
								<label>
									<input type="radio" name="p4all_form_settings[weight_unit]" value="lb" <?php checked( $p4a_weight_unit, 'lb' ); ?>>
									<?php esc_html_e( 'Pounds (lb)', 'pay4all-form' ); ?>
								</label>
							</td>
						</tr>
					</table>
				</section>
			</div>

			<?php
			// Inline currency picker JS placed AFTER the whole Devise table
			// so `document.getElementById('p4all_currency_position')` resolves
			// (the Position row is rendered later in the markup). Skipped
			// entirely when TWINT is active because the currency inputs are
			// disabled in that case.
			?>
			<script>
			(function(){
				var codeSelect     = document.getElementById('p4all_currency_code');
				var symbolInput    = document.getElementById('p4all_currency_symbol');
				var positionSelect = document.getElementById('p4all_currency_position');
				if (!codeSelect || !symbolInput) { return; }

				var prevDefaultSymbol   = codeSelect.options[codeSelect.selectedIndex].getAttribute('data-symbol')   || '';
				var prevDefaultPosition = codeSelect.options[codeSelect.selectedIndex].getAttribute('data-position') || '';

				function repaintPositionLabels(symbol){
					if (!positionSelect) { return; }
					Array.prototype.forEach.call(positionSelect.options, function(opt){
						var tpl = opt.getAttribute('data-tpl');
						if (tpl) { opt.textContent = tpl.replace('%s', symbol); }
					});
				}

				codeSelect.addEventListener('change', function(){
					var opt = codeSelect.options[codeSelect.selectedIndex];
					var newDefaultSymbol   = opt.getAttribute('data-symbol')   || '';
					var newDefaultPosition = opt.getAttribute('data-position') || '';

					if (symbolInput.value === '' || symbolInput.value === prevDefaultSymbol) {
						symbolInput.value = newDefaultSymbol;
					}
					if (positionSelect && (positionSelect.value === '' || positionSelect.value === prevDefaultPosition)) {
						positionSelect.value = newDefaultPosition;
					}
					repaintPositionLabels(symbolInput.value || newDefaultSymbol);

					prevDefaultSymbol   = newDefaultSymbol;
					prevDefaultPosition = newDefaultPosition;
				});

				symbolInput.addEventListener('input', function(){
					repaintPositionLabels(symbolInput.value || prevDefaultSymbol);
				});
			})();
			</script>

		<?php elseif ( $tab === 'emails' ) :
			$test_templates = \Pay4All\Form\Services\Mailer::test_templates();
			$default_to     = (string) get_option( 'admin_email' );
			$flash_key      = 'p4all_test_email_result_' . get_current_user_id();
			$flash          = get_transient( $flash_key );
			if ( $flash ) { delete_transient( $flash_key ); }
			// The Emails tab renders TWO independent forms (test-email admin-post
			// + reopened options.php for content) each wrapped in its own section
			// card. We close the outer options.php form (opened line ~90) here
			// and set this flag so the outer submit_button + </form> block at the
			// bottom of the template is skipped.
			$emails_owns_forms = true;
			?>
			</form>

			<div class="p4all-color-sections">
				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Test sending', 'pay4all-form' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'Emails are sent from the WordPress account. For better deliverability, use an SMTP service.', 'pay4all-form' ); ?>
					</p>
					<p class="description">
						<?php esc_html_e( 'A dummy email is generated with a demo order ("TEST" prefix). No real order is created and the customer recipient is not notified.', 'pay4all-form' ); ?>
					</p>

					<?php if ( is_array( $flash ) ) :
						$type_lbl = $flash['type'] !== '' && isset( $test_templates[ $flash['type'] ] ) ? $test_templates[ $flash['type'] ] : $flash['type'];
						if ( ! empty( $flash['ok'] ) ) : ?>
							<div class="notice notice-success is-dismissible" style="margin:14px 0;">
								<p><?php echo esc_html( sprintf(
									/* translators: 1: template name 2: recipient email */
									__( 'Test email "%1$s" sent to %2$s.', 'pay4all-form' ),
									$type_lbl, $flash['to']
								) ); ?></p>
							</div>
						<?php else : ?>
							<div class="notice notice-error is-dismissible" style="margin:14px 0;">
								<p>
									<?php echo esc_html( __( 'Failed to send the test email.', 'pay4all-form' ) ); ?>
									<?php if ( ! empty( $flash['reason'] ) ) : ?>
										— <?php echo esc_html( $flash['reason'] ); ?>
									<?php endif; ?>
								</p>
							</div>
						<?php endif; ?>
					<?php endif; ?>

					<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="p4all-test-email-form">
						<?php wp_nonce_field( 'p4all_send_test_email', '_p4all_test_email_nonce' ); ?>
						<input type="hidden" name="action" value="p4all_send_test_email">

						<table class="form-table" style="margin-top:0;">
							<tr>
								<th>
									<label for="p4all_test_recipient"><?php esc_html_e( 'Recipient', 'pay4all-form' ); ?></label>
								</th>
								<td>
									<input type="email" id="p4all_test_recipient" name="recipient"
									       value="<?php echo esc_attr( $default_to ); ?>"
									       class="regular-text" required>
									<p class="description"><?php esc_html_e( 'Address to which each test email is sent.', 'pay4all-form' ); ?></p>
								</td>
							</tr>
						</table>

						<table class="widefat striped" style="margin-top:8px;">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Email', 'pay4all-form' ); ?></th>
									<th style="width:200px;text-align:right;"><?php esc_html_e( 'Action', 'pay4all-form' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $test_templates as $key => $label ) : ?>
									<tr>
										<td><?php echo esc_html( $label ); ?></td>
										<td style="text-align:right;">
											<button type="submit" name="type" value="<?php echo esc_attr( $key ); ?>"
											        class="button button-secondary">
												<?php esc_html_e( 'Send a test', 'pay4all-form' ); ?>
											</button>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</form>
				</section>

				<?php
				// The Mailing section is only actionable when Pay4All Pro
				// is installed (Pro owns the spooler that consumes these
				// values). Free-plugin admins see the fields greyed out
				// with a « PRO » pill so they understand what unlocks
				// them, but no save flow.
				$p4a_mailing_pro = \Pay4All\Form\Integrations\Pro::is_pay4all_pro_installed();
				?>
				<section class="p4all-color-section<?php echo $p4a_mailing_pro ? '' : ' p4all-section-locked'; ?>" style="<?php echo $p4a_mailing_pro ? '' : 'opacity:.65;'; ?>">
					<h2>
						<?php esc_html_e( 'Mailing', 'pay4all-form' ); ?>
						<?php if ( ! $p4a_mailing_pro ) : ?>
							<span style="display:inline-block;background:#ffba00;color:#1d2327;font-weight:700;font-size:10px;padding:2px 8px;border-radius:10px;margin-left:8px;text-transform:uppercase;letter-spacing:.02em;vertical-align:middle;">PRO</span>
						<?php endif; ?>
					</h2>
					<p class="description">
						<?php esc_html_e( 'Throttle the newsletter spooler (Pro feature). Recipients are sent in batches at a fixed interval so shared hosts and SMTP quotas stay happy. Default 20 emails every 15 minutes ~ 1900 / 24h.', 'pay4all-form' ); ?>
						<?php if ( ! $p4a_mailing_pro ) : ?>
							<br><em><?php esc_html_e( 'Install Pay4All Pro to enable this section and the multilingual newsletter editor.', 'pay4all-form' ); ?></em>
						<?php endif; ?>
					</p>
					<form action="options.php" method="post" class="p4all-mailing-form">
						<?php settings_fields( 'p4all_form_settings_group' ); ?>
						<?php
						$p4a_bs = (int) ( $s['newsletter_batch_size']  ?? 20 );
						$p4a_bd = (int) ( $s['newsletter_batch_delay'] ?? 15 );
						?>
						<table class="form-table">
							<tr>
								<th><label for="p4all_newsletter_batch_size"><?php esc_html_e( 'Emails per batch', 'pay4all-form' ); ?></label></th>
								<td>
									<input id="p4all_newsletter_batch_size" type="number" min="1" max="200"
									       name="p4all_form_settings[newsletter_batch_size]"
									       value="<?php echo esc_attr( (string) $p4a_bs ); ?>"
									       class="small-text"
									       <?php disabled( ! $p4a_mailing_pro ); ?>>
								</td>
							</tr>
							<tr>
								<th><label for="p4all_newsletter_batch_delay"><?php esc_html_e( 'Minutes between batches', 'pay4all-form' ); ?></label></th>
								<td>
									<input id="p4all_newsletter_batch_delay" type="number" min="1" max="1440"
									       name="p4all_form_settings[newsletter_batch_delay]"
									       value="<?php echo esc_attr( (string) $p4a_bd ); ?>"
									       class="small-text"
									       <?php disabled( ! $p4a_mailing_pro ); ?>>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Estimated 24h throughput', 'pay4all-form' ); ?></th>
								<td>
									<strong id="p4all_newsletter_batch_projection" style="font-size:1.1em;"></strong>
									<div id="p4all_newsletter_batch_quota_warning"
									     style="display:none;margin-top:8px;padding:8px 12px;background:#fff8e5;border-left:4px solid #f0b849;color:#8a5a00;font-size:13px;line-height:1.4;max-width:640px;">
										<?php esc_html_e( 'This volume exceeds 500 e-mails per 24h. Most shared hosts and free SMTP relays cap outgoing mail at 500/day.', 'pay4all-form' ); ?>
									</div>
								</td>
							</tr>
						</table>
						<script>
						(function () {
							var size  = document.getElementById('p4all_newsletter_batch_size');
							var delay = document.getElementById('p4all_newsletter_batch_delay');
							var out   = document.getElementById('p4all_newsletter_batch_projection');
							var warn  = document.getElementById('p4all_newsletter_batch_quota_warning');
							if (!size || !delay || !out) { return; }
							var tpl = <?php
								/* translators: %s = formatted number of e-mails sent in 24 hours (e.g. "1920"). */
								echo wp_json_encode( __( '%s e-mails / 24h', 'pay4all-form' ) );
							?>;
							function fmt(n) { return (n | 0).toLocaleString(); }
							function recompute() {
								var s = parseInt(size.value, 10);
								var d = parseInt(delay.value, 10);
								if (isNaN(s) || s < 1 || isNaN(d) || d < 1) {
									out.textContent = '-';
									if (warn) { warn.style.display = 'none'; }
									return;
								}
								var per24h = Math.floor((s / d) * 60 * 24);
								out.textContent = tpl.replace('%s', fmt(per24h));
								if (warn) { warn.style.display = per24h > 500 ? 'block' : 'none'; }
							}
							size.addEventListener('input',  recompute);
							delay.addEventListener('input', recompute);
							recompute();
						})();
						</script>
						<?php if ( $p4a_mailing_pro ) : ?>
							<?php submit_button( __( 'Save mailing settings', 'pay4all-form' ) ); ?>
						<?php endif; ?>
					</form>
				</section>

				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Email content', 'pay4all-form' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'Customize the subject, title and intro / closing paragraphs for each template, in each enabled language. Dynamic parts (product table, totals) are handled automatically.', 'pay4all-form' ); ?>
						<br>
						<strong><?php esc_html_e( 'Available variables:', 'pay4all-form' ); ?></strong>
						<code>{site_name}</code> <code>{order_number}</code> <code>{customer_firstname}</code> <code>{customer_lastname}</code> <code>{customer_email}</code> <code>{customer_phone}</code> <code>{total}</code> <code>{payment_label}</code> <code>{delivery_label}</code> <code>{merchant_name}</code> <code>{admin_order_url}</code>
					</p>

					<form action="options.php" method="post" class="p4all-emails-content-form">
						<?php settings_fields( 'p4all_form_settings_group' ); ?>

						<?php
						// ---- Email content editor (per template / per language) ----
						$languages   = (array) ( $s['languages'] ?? [] );
						$languages   = array_values( array_intersect( $languages, Schema::SUPPORTED_LANGUAGES ) );
						if ( empty( $languages ) ) { $languages = Schema::default_languages(); }
						$lang_labels = [
							'fr' => __( 'French', 'pay4all-form' ),
							'de' => __( 'German', 'pay4all-form' ),
							'it' => __( 'Italian',  'pay4all-form' ),
							'en' => __( 'English',  'pay4all-form' ),
						];
						$email_field_labels = [
							'subject' => __( 'Subject',         'pay4all-form' ),
							'heading' => __( 'Title (H1)',    'pay4all-form' ),
							'intro'   => __( 'Intro text', 'pay4all-form' ),
							'outro'   => __( 'Closing text',  'pay4all-form' ),
						];
						$saved_emails = (array) ( $s['emails'] ?? [] );
						// Per-language defaults are now fetched via Mailer::
						// email_defaults_for() (English source routed through
						// gettext with switch_to_locale). Keeps the empty-
						// field-shows-placeholder UX after the i18n refactor.
						?>
						<input type="hidden" name="p4all_form_settings[emails_submitted]" value="1">

						<?php
						// One accordion per activated language. The first language
						// listed in Réglages › Langue stays open by default.
						$first_lang = $languages[0] ?? '';
						foreach ( $languages as $code ) :
							$lang_lbl = $lang_labels[ $code ] ?? strtoupper( $code );
							?>
							<details class="p4all-mail-accordion" <?php echo $code === $first_lang ? 'open' : ''; ?>>
								<summary>
									<?php echo esc_html( $lang_lbl ); ?>
									<span class="p4all-mail-langbadge"><?php echo esc_html( $code ); ?></span>
								</summary>
								<?php foreach ( $test_templates as $tpl_key => $tpl_label ) :
									$saved   = $saved_emails[ $tpl_key ][ $code ] ?? [];
									// Per-language default: switch_to_locale to
									// $code, gettext lookup of the EN source,
									// restore. Same UX as before the i18n
									// refactor (accordion always shows defaults
									// in its own language).
									$default = \Pay4All\Form\Services\Mailer::email_defaults_for( $tpl_key, $code );
									?>
									<div class="p4all-mail-tplblock">
										<h4><?php echo esc_html( $tpl_label ); ?></h4>
										<?php foreach ( \Pay4All\Form\Services\Mailer::EDITABLE_FIELDS as $field ) :
									$default_val = (string) ( $default[ $field ] ?? '' );
									// Prefill the input with the per-language
									// default when the merchant hasn't saved an
									// override yet — they see exactly what will
									// be sent and can edit in place.
									$value = (string) ( $saved[ $field ] ?? $default_val );
									$name  = 'p4all_form_settings[emails][' . esc_attr( $tpl_key ) . '][' . esc_attr( $code ) . '][' . esc_attr( $field ) . ']';
									?>
									<div class="p4all-mail-field">
										<label><?php echo esc_html( $email_field_labels[ $field ] ?? $field ); ?></label>
										<?php if ( $field === 'subject' ) : ?>
											<input type="text" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( $default_val ); ?>" class="regular-text">
										<?php else : ?>
											<textarea name="<?php echo esc_attr( $name ); ?>" class="large-text" rows="3" placeholder="<?php echo esc_attr( $default_val ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
										<?php endif; ?>
									</div>
								<?php endforeach; ?>
							</div>
						<?php endforeach; ?>
					</details>
				<?php endforeach; ?>

					<?php submit_button(); ?>
				</form>
				</section>

				<?php
				// Post-order messages : the copy shown on the form page after the
				// customer confirms or cancels an order. Lives in the Emails tab
				// alongside the transactional e-mail templates so every merchant-
				// facing copy is in one place. Uses the same per-language
				// accordion UX as « Email content » above and shares the same
				// options group, but has its own <form> + submitted marker so it
				// saves independently of the emails content section.
				$conf_languages = (array) ( $s['languages'] ?? [] );
				$conf_languages = array_values( array_intersect( $conf_languages, Schema::SUPPORTED_LANGUAGES ) );
				if ( empty( $conf_languages ) ) { $conf_languages = Schema::default_languages(); }
				$conf_lang_labels = [
					'fr' => __( 'French', 'pay4all-form' ),
					'de' => __( 'German', 'pay4all-form' ),
					'it' => __( 'Italian',  'pay4all-form' ),
					'en' => __( 'English',  'pay4all-form' ),
				];
				$conf_slug_labels = [
					'thankyou'  => __( 'Confirmation — Order registered', 'pay4all-form' ),
					'cancelled' => __( 'Cancellation — Order cancelled', 'pay4all-form' ),
				];
				$conf_field_labels = [
					'heading' => __( 'Title',                 'pay4all-form' ),
					'body'    => __( 'Text', 'pay4all-form' ),
				];
				$saved_conf = (array) ( $s['confirmation_messages'] ?? [] );
				?>
				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Post-order messages', 'pay4all-form' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'Customize the title and text displayed on the form page after a confirmed or cancelled order, in each enabled language.', 'pay4all-form' ); ?>
						<br>
						<strong><?php esc_html_e( 'Available variable:', 'pay4all-form' ); ?></strong>
						<code>{order_number}</code> — <?php esc_html_e( 'replaced by the order number in bold.', 'pay4all-form' ); ?>
					</p>

					<form action="options.php" method="post" class="p4all-post-order-messages-form">
						<?php settings_fields( 'p4all_form_settings_group' ); ?>
						<input type="hidden" name="p4all_form_settings[confirmation_messages_submitted]" value="1">

						<?php
						$conf_first_lang = $conf_languages[0] ?? '';
						foreach ( $conf_languages as $code ) :
							$lang_lbl = $conf_lang_labels[ $code ] ?? strtoupper( $code );
							?>
							<details class="p4all-conf-accordion" <?php echo $code === $conf_first_lang ? 'open' : ''; ?>>
								<summary>
									<?php echo esc_html( $lang_lbl ); ?>
									<span class="p4all-conf-langbadge"><?php echo esc_html( $code ); ?></span>
								</summary>
								<?php foreach ( $conf_slug_labels as $slug => $slug_lbl ) :
									$saved   = $saved_conf[ $slug ][ $code ] ?? [];
									$default = Schema::confirmation_defaults_for( $slug, $code );
									?>
									<div class="p4all-conf-slugblock">
										<h4><?php echo esc_html( $slug_lbl ); ?></h4>
										<?php foreach ( Schema::CONFIRMATION_FIELDS as $field ) :
											$default_val = (string) ( $default[ $field ] ?? '' );
											$value = (string) ( $saved[ $field ] ?? $default_val );
											$name  = 'p4all_form_settings[confirmation_messages][' . esc_attr( $slug ) . '][' . esc_attr( $code ) . '][' . esc_attr( $field ) . ']';
											?>
											<div class="p4all-conf-field">
												<label><?php echo esc_html( $conf_field_labels[ $field ] ?? $field ); ?></label>
												<?php if ( $field === 'heading' ) : ?>
													<input type="text"
													       name="<?php echo esc_attr( $name ); ?>"
													       value="<?php echo esc_attr( $value ); ?>"
													       placeholder="<?php echo esc_attr( $default_val ); ?>"
													       class="regular-text">
												<?php else : ?>
													<textarea name="<?php echo esc_attr( $name ); ?>"
													          class="large-text"
													          rows="3"
													          placeholder="<?php echo esc_attr( $default_val ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
												<?php endif; ?>
											</div>
										<?php endforeach; ?>
									</div>
								<?php endforeach; ?>
							</details>
						<?php endforeach; ?>

						<?php submit_button(); ?>
					</form>
				</section>
			</div>

		<?php elseif ( $tab === 'invoicing' ) :
			$inv_enabled    = ! empty( $s['invoice_enabled'] );
			$dn_enabled     = ! empty( $s['delivery_note_enabled'] );
			$logo_id        = (int) ( $s['invoice_logo_id'] ?? 0 );
			$logo_url       = $logo_id ? (string) wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
			$logo_h         = (float) ( $s['invoice_logo_height_cm'] ?? 1.2 );
			$win_x          = (int)   ( $s['invoice_window_x_mm']      ?? 120 );
			$win_y          = (int)   ( $s['invoice_window_y_mm']      ?? 50 );
			$win_w          = (int)   ( $s['invoice_window_width_mm']  ?? 75 );
			$win_h          = (int)   ( $s['invoice_window_height_mm'] ?? 45 );
			$win_side       = (string) ( $s['invoice_window_side']     ?? 'right' );
			if ( ! in_array( $win_side, [ 'right', 'left' ], true ) ) { $win_side = 'right'; }
			// Pro gate : the actual PDF generation ships with Pay4All Shop
			// Pro (which bundles the Dompdf library). On the free plugin
			// the merchant sees the config UI but every input is disabled
			// AND a Pro upsell banner sits above them, matching the pattern
			// used by the display / language / abandoned-carts tabs.
			$p4a_invoice_pro = \Pay4All\Form\Services\PdfGenerator::is_pro_active();
			$p4a_disabled_attr = $p4a_invoice_pro ? '' : ' disabled';
			// Route the Pro upsell button to the internal Go Pro admin page
			// so the merchant stays inside their WordPress dashboard.
			$p4a_invoice_pro_url = admin_url( 'admin.php?page=pay4all-form-go-pro' );
			// The WP media library needed by the logo picker is enqueued in
			// Admin\Assets::enqueue() at admin_enqueue_scripts time so that
			// `wp.media` is defined before the inline picker script runs.
			?>
			<div class="p4all-color-sections">
				<input type="hidden" name="p4all_form_settings[invoicing_submitted]" value="1">
				<?php if ( ! $p4a_invoice_pro ) : ?>
					<div class="notice notice-warning inline" style="border-left-color:#7531E3;margin:0 0 16px;padding:12px 14px;">
						<p style="margin:0 0 4px;font-weight:600;">
							<?php esc_html_e( 'Pay4All Shop Pro feature', 'pay4all-form' ); ?>
						</p>
						<p class="description" style="margin:0 0 6px;">
							<?php echo esc_html( \Pay4All\Form\Services\PdfGenerator::requires_pro_notice() ); ?>
						</p>
						<p style="margin:6px 0 0;">
							<a class="button" href="<?php echo esc_url( $p4a_invoice_pro_url ); ?>">
								<?php esc_html_e( 'Upgrade to Pay4All Shop Pro', 'pay4all-form' ); ?>
							</a>
						</p>
					</div>
				<?php endif; ?>

				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'PDF documents', 'pay4all-form' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Enable automatic PDF generation for the invoice and/or the delivery note. The invoice is attached to the confirmation e-mails ; the delivery note stays admin-only for order preparation.', 'pay4all-form' ); ?></p>
					<table class="form-table">
						<tr>
							<th><?php esc_html_e( 'Invoice', 'pay4all-form' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="p4all_form_settings[invoice_enabled]" value="1" <?php checked( $inv_enabled ); ?><?php echo esc_attr( $p4a_disabled_attr ); ?>>
									<?php esc_html_e( 'Generate an invoice PDF and attach it to the confirmation e-mails (customer + admin).', 'pay4all-form' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Delivery note', 'pay4all-form' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="p4all_form_settings[delivery_note_enabled]" value="1" <?php checked( $dn_enabled ); ?><?php echo esc_attr( $p4a_disabled_attr ); ?>>
									<?php esc_html_e( 'Generate a delivery-note PDF (no prices), downloadable from the order detail screen.', 'pay4all-form' ); ?>
								</label>
							</td>
						</tr>
					</table>
				</section>

				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Logo & layout', 'pay4all-form' ); ?></h2>
					<p class="description"><?php esc_html_e( 'The logo appears at the top of both the invoice and the delivery note. Width is in centimeters ; height auto-adjusts to preserve the aspect ratio.', 'pay4all-form' ); ?></p>
					<table class="form-table">
						<tr>
							<th><label><?php esc_html_e( 'Logo', 'pay4all-form' ); ?></label></th>
							<td>
								<input type="hidden" id="p4all_invoice_logo_id" name="p4all_form_settings[invoice_logo_id]" value="<?php echo esc_attr( $logo_id ); ?>">
								<div id="p4all-invoice-logo-preview" style="margin-bottom:8px;">
									<?php if ( $logo_url ) : ?>
										<img src="<?php echo esc_url( $logo_url ); ?>" alt="" style="max-height:80px;max-width:240px;">
									<?php endif; ?>
								</div>
								<button type="button" class="button" id="p4all-invoice-logo-pick"<?php echo esc_attr( $p4a_disabled_attr ); ?>><?php esc_html_e( 'Pick a logo', 'pay4all-form' ); ?></button>
								<button type="button" class="button-link" id="p4all-invoice-logo-clear" style="margin-left:8px;<?php echo $logo_id ? '' : 'display:none;'; ?>"<?php echo esc_attr( $p4a_disabled_attr ); ?>><?php esc_html_e( 'Remove', 'pay4all-form' ); ?></button>
							</td>
						</tr>
						<tr>
							<th><label for="p4all_invoice_logo_height_cm"><?php esc_html_e( 'Logo height (cm)', 'pay4all-form' ); ?></label></th>
							<td>
								<input type="number" id="p4all_invoice_logo_height_cm" name="p4all_form_settings[invoice_logo_height_cm]" value="<?php echo esc_attr( $logo_h ); ?>" min="1" max="4" step="0.1" style="width:100px;"<?php echo esc_attr( $p4a_disabled_attr ); ?>>
								<span class="description" style="margin-left:8px;"><?php esc_html_e( 'Between 1 and 4 cm - width auto-adjusts', 'pay4all-form' ); ?></span>
							</td>
						</tr>
					</table>
					<h3 style="margin-top:24px;"><?php esc_html_e( 'C5 envelope window', 'pay4all-form' ); ?></h3>
					<p class="description"><?php esc_html_e( 'Position and size (in millimetres) of your C5/6 window envelope\'s transparent window. These values determine where the customer\'s address is printed on the folded document.', 'pay4all-form' ); ?></p>
					<table class="form-table">
						<tr>
							<th><label for="p4all_invoice_window_side"><?php esc_html_e( 'Window side', 'pay4all-form' ); ?></label></th>
							<td>
								<select id="p4all_invoice_window_side" name="p4all_form_settings[invoice_window_side]" style="min-width:200px;"<?php echo esc_attr( $p4a_disabled_attr ); ?>>
									<option value="right" <?php selected( $win_side, 'right' ); ?>><?php esc_html_e( 'Right', 'pay4all-form' ); ?></option>
									<option value="left"  <?php selected( $win_side, 'left' );  ?>><?php esc_html_e( 'Left', 'pay4all-form' ); ?></option>
								</select>
								<p class="description p4all-side-hint" data-side="right" style="margin-top:6px;<?php echo $win_side === 'right' ? '' : 'display:none;'; ?>"><?php esc_html_e( 'Customer address on the right, logo and contact details on the left.', 'pay4all-form' ); ?></p>
								<p class="description p4all-side-hint" data-side="left"  style="margin-top:6px;<?php echo $win_side === 'left'  ? '' : 'display:none;'; ?>"><?php esc_html_e( 'Customer address on the left, logo and contact details on the right.', 'pay4all-form' ); ?></p>
							</td>
						</tr>
					</table>
					<?php // Position + size fields on the left, envelope preview
					// on the right. The <img> src is swapped by the toggle JS
					// (see the invoice-side handler further down). ?>
					<div class="p4all-envelope-layout" style="display:flex;gap:24px;align-items:flex-start;flex-wrap:wrap;">
						<table class="form-table" style="flex:1;min-width:360px;margin:0;">
							<tr>
								<th><label for="p4all_invoice_window_x_mm"><?php esc_html_e( 'Distance from the left edge (mm)', 'pay4all-form' ); ?></label></th>
								<td>
									<input type="number" id="p4all_invoice_window_x_mm" name="p4all_form_settings[invoice_window_x_mm]" value="<?php echo esc_attr( $win_x ); ?>" min="0" max="200" step="1" style="width:100px;"<?php echo esc_attr( $p4a_disabled_attr ); ?>>
									<span class="p4all-env-badge">A</span>
								</td>
							</tr>
							<tr>
								<th><label for="p4all_invoice_window_y_mm"><?php esc_html_e( 'Distance from the top (mm)', 'pay4all-form' ); ?></label></th>
								<td>
									<input type="number" id="p4all_invoice_window_y_mm" name="p4all_form_settings[invoice_window_y_mm]" value="<?php echo esc_attr( $win_y ); ?>" min="0" max="200" step="1" style="width:100px;"<?php echo esc_attr( $p4a_disabled_attr ); ?>>
									<span class="p4all-env-badge">B</span>
								</td>
							</tr>
							<tr>
								<th><label for="p4all_invoice_window_width_mm"><?php esc_html_e( 'Window width (mm)', 'pay4all-form' ); ?></label></th>
								<td>
									<input type="number" id="p4all_invoice_window_width_mm" name="p4all_form_settings[invoice_window_width_mm]" value="<?php echo esc_attr( $win_w ); ?>" min="10" max="200" step="1" style="width:100px;"<?php echo esc_attr( $p4a_disabled_attr ); ?>>
									<span class="p4all-env-badge">C</span>
								</td>
							</tr>
							<tr>
								<th><label for="p4all_invoice_window_height_mm"><?php esc_html_e( 'Window height (mm)', 'pay4all-form' ); ?></label></th>
								<td>
									<input type="number" id="p4all_invoice_window_height_mm" name="p4all_form_settings[invoice_window_height_mm]" value="<?php echo esc_attr( $win_h ); ?>" min="10" max="200" step="1" style="width:100px;"<?php echo esc_attr( $p4a_disabled_attr ); ?>>
									<span class="p4all-env-badge">D</span>
								</td>
							</tr>
						</table>
						<style>
							.p4all-env-badge {
								display: inline-block;
								margin-left: 10px;
								min-width: 22px;
								height: 22px;
								line-height: 22px;
								padding: 0 6px;
								font-weight: 700;
								text-align: center;
								background: #f0f0f1;
								border: 1px solid #c3c4c7;
								border-radius: 4px;
								color: #2c3338;
								vertical-align: middle;
							}
						</style>
						<div style="flex:0 0 auto;padding-top:12px;">
							<?php
							$p4a_env_img_url = P4ALL_FORM_URL . 'assets/public/img/env_c5_' . ( $win_side === 'left' ? 'gauche' : 'droite' ) . '.png';
							?>
							<img
								id="p4all-envelope-preview"
								src="<?php echo esc_url( $p4a_env_img_url ); ?>"
								data-src-right="<?php echo esc_url( P4ALL_FORM_URL . 'assets/public/img/env_c5_droite.png' ); ?>"
								data-src-left="<?php echo esc_url( P4ALL_FORM_URL . 'assets/public/img/env_c5_gauche.png' ); ?>"
								alt="<?php esc_attr_e( 'Preview of the window position on the C5/6 envelope', 'pay4all-form' ); ?>"
								style="max-width:280px;height:auto;border:1px solid #dcdcde;border-radius:4px;">
						</div>
					</div>
				</section>

			</div>

			<script>
			(function () {
				// Defer until DOM + all footer scripts (wp.media, its l10n,
				// its template partials) have parsed. Binding at parse time
				// used to fail silently when wp.media wasn't ready yet.
				function init() {
					var pick   = document.getElementById('p4all-invoice-logo-pick');
					var clear  = document.getElementById('p4all-invoice-logo-clear');
					var idFld  = document.getElementById('p4all_invoice_logo_id');
					var prev   = document.getElementById('p4all-invoice-logo-preview');
					if (!pick || !idFld || !prev) { return; }
					if (typeof wp === 'undefined' || !wp.media) {
						console.warn('[Pay4All] wp.media not loaded; check admin_enqueue_scripts.');
						return;
					}
					var frame;
					pick.addEventListener('click', function (e) {
						e.preventDefault();
						if (frame) { frame.open(); return; }
						frame = wp.media({
							title: <?php echo wp_json_encode( __( 'Pick a logo', 'pay4all-form' ) ); ?>,
							library: { type: 'image' },
							multiple: false,
							button: { text: <?php echo wp_json_encode( __( 'Use this image', 'pay4all-form' ) ); ?> }
						});
						frame.on('select', function () {
							var att = frame.state().get('selection').first().toJSON();
							idFld.value = att.id;
							var url = (att.sizes && att.sizes.medium && att.sizes.medium.url) || att.url;
							prev.innerHTML = '<img src="' + url + '" alt="" style="max-height:80px;max-width:240px;">';
							if (clear) { clear.style.display = ''; }
						});
						frame.open();
					});
					if (clear) {
						clear.addEventListener('click', function (e) {
							e.preventDefault();
							idFld.value = '0';
							prev.innerHTML = '';
							clear.style.display = 'none';
						});
					}

					// Auto-adjust « Distance du bord gauche » when the merchant
					// flips the window-side toggle : 25 mm for a left window
					// (address sits near the left edge), 120 mm for the default
					// right window (Swiss C5/6 standard). Both are the
					// sensible defaults for that side, so switching sides
					// without also tweaking x_mm still produces a valid layout.
					var side   = document.getElementById('p4all_invoice_window_side');
					var xFld   = document.getElementById('p4all_invoice_window_x_mm');
					var envImg = document.getElementById('p4all-envelope-preview');
					var hints  = document.querySelectorAll('.p4all-side-hint');
					if (side) {
						side.addEventListener('change', function () {
							if (xFld)   { xFld.value = side.value === 'left' ? 25 : 120; }
							if (envImg) {
								envImg.src = side.value === 'left'
									? envImg.getAttribute('data-src-left')
									: envImg.getAttribute('data-src-right');
							}
							hints.forEach(function (h) {
								h.style.display = (h.getAttribute('data-side') === side.value) ? '' : 'none';
							});
						});
					}
				}
				if (document.readyState === 'loading') {
					document.addEventListener('DOMContentLoaded', init);
				} else {
					init();
				}
			})();
			</script>

		<?php elseif ( $tab === 'display' ) :
			// Colour customisation is a Pro feature. When Pro isn't loaded,
			// every input renders with the `disabled` attribute so the merchant
			// sees the palette (great for preview) but can't push changes; the
			// Save button is replaced with a Pro upsell CTA. Schema::sanitize()
			// enforces the same guard server-side, so a savvy user lifting the
			// `disabled` in DevTools still can't persist a color.
			// Strict check : pay4all-pro is the plugin that actually ships the
			// colour theming. Sibling PRO plugins (pay4all-for-twint) also set
			// P4ALL_PRO_VERSION, so the loose Pro::is_active() lets colour
			// changes through on sites that don't have pay4all-pro installed.
			$p4a_pro_active = \Pay4All\Form\Integrations\Pro::is_pay4all_pro_installed();
			// Colour inputs, the theme picker and the Reset button stay INTERACTIVE
			// even without Pro : the merchant can freely explore themes and
			// tweak colours to preview the result. Only the Save button is
			// replaced with a Pro upsell CTA below, and Schema::sanitize()
			// blocks persistence server-side as defense-in-depth.
			$p4a_disabled   = '';
			$p4a_go_pro_url = admin_url( 'admin.php?page=' . \Pay4All\Form\Admin\Menu::SLUG_GO_PRO );

			// Pull defaults from the schema so the "Reset" button always
			// restores the exact same values shipped with the plugin — no
			// risk of drift between the schema and a hard-coded JS map.
			$color_defaults = [];
			$schema_defaults = \Pay4All\Form\Admin\Settings\Schema::defaults();
			foreach ( $schema_defaults as $k => $v ) {
				if ( strpos( $k, 'color_' ) === 0 && is_string( $v ) ) {
					$color_defaults[ $k ] = $v;
				}
			}

			// Predefined themes — each one fills every color picker in a
			// single click. The "Light" palette mirrors the schema defaults
			// (intentional: picking "Clair" should match a fresh install).
			// Adding a new theme = adding one entry here, no other change
			// needed; the JS picks it up automatically via wp_json_encode().
			$themes = [
				// Light + Dark stay strictly neutral (only grays/white/black)
				// so the merchant can layer their own brand color on top via
				// the individual pickers if they want a custom accent.
				'light' => [
					'primary_color'          => '#1f1f1f',
					'color_form_bg'          => '#ffffff', 'color_form_text'         => '#1f1f1f',
					'color_field_bg'         => '#f5f5f5', 'color_field_text'        => '#1f1f1f',
					'color_step_bg'          => '#e5e5e5', 'color_step_text'         => '#4b4b4b',
					'color_step_active_bg'   => '#1f1f1f', 'color_step_active_text'  => '#ffffff',
					'color_step_done_bg'     => '#d4d4d4', 'color_step_done_text'    => '#1f1f1f',
					'color_btn_prev_bg'      => '#e5e5e5', 'color_btn_prev_text'     => '#1f1f1f',
					'color_btn_next_bg'      => '#1f1f1f', 'color_btn_next_text'     => '#ffffff',
					'color_alert_bg'         => '#fff4f4', 'color_alert_text'        => '#990000',
				],
				'dark' => [
					'primary_color'          => '#f3f3f3',
					'color_form_bg'          => '#1f1f1f', 'color_form_text'         => '#f3f3f3',
					'color_field_bg'         => '#2d2d2d', 'color_field_text'        => '#f3f3f3',
					'color_step_bg'          => '#3a3a3a', 'color_step_text'         => '#b3b3b3',
					'color_step_active_bg'   => '#f3f3f3', 'color_step_active_text'  => '#1f1f1f',
					'color_step_done_bg'     => '#4a4a4a', 'color_step_done_text'    => '#f3f3f3',
					'color_btn_prev_bg'      => '#3a3a3a', 'color_btn_prev_text'     => '#f3f3f3',
					'color_btn_next_bg'      => '#f3f3f3', 'color_btn_next_text'     => '#1f1f1f',
					'color_alert_bg'         => '#4a1f1f', 'color_alert_text'        => '#fecaca',
				],
				// Hue-ordered after the neutrals so the picklist reads like a
				// rainbow: red → orange → yellow → green → blue → purple → brown.
				'red' => [
					'primary_color'          => '#991b1b',
					'color_form_bg'          => '#ffffff', 'color_form_text'         => '#333333',
					'color_field_bg'         => '#fdf2f2', 'color_field_text'        => '#333333',
					'color_step_bg'          => '#fdf2f2', 'color_step_text'         => '#7f1d1d',
					'color_step_active_bg'   => '#991b1b', 'color_step_active_text'  => '#ffffff',
					'color_step_done_bg'     => '#fce7e7', 'color_step_done_text'    => '#7f1d1d',
					'color_btn_prev_bg'      => '#fdf2f2', 'color_btn_prev_text'     => '#7f1d1d',
					'color_btn_next_bg'      => '#991b1b', 'color_btn_next_text'     => '#ffffff',
					'color_alert_bg'         => '#fff4f4', 'color_alert_text'        => '#990000',
				],
				'orange' => [
					'primary_color'          => '#ea580c',
					'color_form_bg'          => '#ffffff', 'color_form_text'         => '#333333',
					'color_field_bg'         => '#fff7ed', 'color_field_text'        => '#333333',
					'color_step_bg'          => '#fff7ed', 'color_step_text'         => '#9a3412',
					'color_step_active_bg'   => '#ea580c', 'color_step_active_text'  => '#ffffff',
					'color_step_done_bg'     => '#ffedd5', 'color_step_done_text'    => '#9a3412',
					'color_btn_prev_bg'      => '#fff7ed', 'color_btn_prev_text'     => '#9a3412',
					'color_btn_next_bg'      => '#ea580c', 'color_btn_next_text'     => '#ffffff',
					'color_alert_bg'         => '#fff4f4', 'color_alert_text'        => '#990000',
				],
				// Dark amber (#a16207) chosen so white-on-yellow buttons stay
				// AA-readable (contrast ratio ≈ 5.05:1). Pure #eab308 fails AA.
				'yellow' => [
					'primary_color'          => '#a16207',
					'color_form_bg'          => '#ffffff', 'color_form_text'         => '#333333',
					'color_field_bg'         => '#fefce8', 'color_field_text'        => '#333333',
					'color_step_bg'          => '#fefce8', 'color_step_text'         => '#713f12',
					'color_step_active_bg'   => '#a16207', 'color_step_active_text'  => '#ffffff',
					'color_step_done_bg'     => '#fef9c3', 'color_step_done_text'    => '#713f12',
					'color_btn_prev_bg'      => '#fefce8', 'color_btn_prev_text'     => '#713f12',
					'color_btn_next_bg'      => '#a16207', 'color_btn_next_text'     => '#ffffff',
					'color_alert_bg'         => '#fff4f4', 'color_alert_text'        => '#990000',
				],
				'green' => [
					'primary_color'          => '#16a34a',
					'color_form_bg'          => '#ffffff', 'color_form_text'         => '#333333',
					'color_field_bg'         => '#f0fdf4', 'color_field_text'        => '#333333',
					'color_step_bg'          => '#f0fdf4', 'color_step_text'         => '#166534',
					'color_step_active_bg'   => '#16a34a', 'color_step_active_text'  => '#ffffff',
					'color_step_done_bg'     => '#dcfce7', 'color_step_done_text'    => '#14532d',
					'color_btn_prev_bg'      => '#f0fdf4', 'color_btn_prev_text'     => '#166534',
					'color_btn_next_bg'      => '#16a34a', 'color_btn_next_text'     => '#ffffff',
					'color_alert_bg'         => '#fff4f4', 'color_alert_text'        => '#990000',
				],
				'blue' => [
					'primary_color'          => '#2563eb',
					'color_form_bg'          => '#ffffff', 'color_form_text'         => '#333333',
					'color_field_bg'         => '#eff6ff', 'color_field_text'        => '#333333',
					'color_step_bg'          => '#eff6ff', 'color_step_text'         => '#1e40af',
					'color_step_active_bg'   => '#2563eb', 'color_step_active_text'  => '#ffffff',
					'color_step_done_bg'     => '#dbeafe', 'color_step_done_text'    => '#1e3a8a',
					'color_btn_prev_bg'      => '#eff6ff', 'color_btn_prev_text'     => '#1e40af',
					'color_btn_next_bg'      => '#2563eb', 'color_btn_next_text'     => '#ffffff',
					'color_alert_bg'         => '#fff4f4', 'color_alert_text'        => '#990000',
				],
				'purple' => [
					'primary_color'          => '#7c3aed',
					'color_form_bg'          => '#ffffff', 'color_form_text'         => '#333333',
					'color_field_bg'         => '#faf5ff', 'color_field_text'        => '#333333',
					'color_step_bg'          => '#faf5ff', 'color_step_text'         => '#6b21a8',
					'color_step_active_bg'   => '#7c3aed', 'color_step_active_text'  => '#ffffff',
					'color_step_done_bg'     => '#f3e8ff', 'color_step_done_text'    => '#581c87',
					'color_btn_prev_bg'      => '#faf5ff', 'color_btn_prev_text'     => '#6b21a8',
					'color_btn_next_bg'      => '#7c3aed', 'color_btn_next_text'     => '#ffffff',
					'color_alert_bg'         => '#fff4f4', 'color_alert_text'        => '#990000',
				],
				'brown' => [
					'primary_color'          => '#78350f',
					'color_form_bg'          => '#ffffff', 'color_form_text'         => '#333333',
					'color_field_bg'         => '#fef3e2', 'color_field_text'        => '#333333',
					'color_step_bg'          => '#fef3e2', 'color_step_text'         => '#78350f',
					'color_step_active_bg'   => '#78350f', 'color_step_active_text'  => '#ffffff',
					'color_step_done_bg'     => '#fde6c4', 'color_step_done_text'    => '#4d2008',
					'color_btn_prev_bg'      => '#fef3e2', 'color_btn_prev_text'     => '#78350f',
					'color_btn_next_bg'      => '#78350f', 'color_btn_next_text'     => '#ffffff',
					'color_alert_bg'         => '#fff4f4', 'color_alert_text'        => '#990000',
				],
			];
			// Helper: render a paired bg/text color picker row.
			$color_row = static function ( $label, $bg_key, $text_key ) use ( $s, $p4a_disabled ) {
				?>
				<tr>
					<th><?php echo esc_html( $label ); ?></th>
					<td>
						<label style="display:inline-block;margin-right:18px;">
							<input type="color" name="p4all_form_settings[<?php echo esc_attr( $bg_key ); ?>]"
							       value="<?php echo esc_attr( $s[ $bg_key ] ); ?>"
							       data-p4all-color="<?php echo esc_attr( $bg_key ); ?>"
							       style="vertical-align:middle;height:34px;width:48px;padding:2px;border:1px solid #ccc;border-radius:4px;"<?php
							       // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $p4a_disabled is a literal " disabled" or '', not user input.
							       echo $p4a_disabled; ?>>
							<?php esc_html_e( 'Background', 'pay4all-form' ); ?>
						</label>
						<label style="display:inline-block;">
							<input type="color" name="p4all_form_settings[<?php echo esc_attr( $text_key ); ?>]"
							       value="<?php echo esc_attr( $s[ $text_key ] ); ?>"
							       data-p4all-color="<?php echo esc_attr( $text_key ); ?>"
							       style="vertical-align:middle;height:34px;width:48px;padding:2px;border:1px solid #ccc;border-radius:4px;"<?php
							       // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $p4a_disabled is a literal " disabled" or '', not user input.
							       echo $p4a_disabled; ?>>
							<?php esc_html_e( 'Text', 'pay4all-form' ); ?>
						</label>
					</td>
				</tr>
				<?php
			};
			?>

			<?php if ( ! $p4a_pro_active ) : ?>
				<div class="notice notice-warning inline" style="margin:12px 0 18px;padding:14px 18px;border-left-width:4px;background:#fff8e5;">
					<p style="margin:0 0 6px;font-size:14px;">
						<span style="display:inline-block;background:#ffba00;color:#1d2327;font-weight:700;font-size:11px;padding:2px 8px;border-radius:10px;letter-spacing:.02em;text-transform:uppercase;margin-right:8px;">PRO</span>
						<strong><?php esc_html_e( 'Colour customisation requires Pay4All Shop Pro.', 'pay4all-form' ); ?></strong>
					</p>
					<p style="margin:0;">
						<?php esc_html_e( 'You can explore the palettes below, but saving the colours is reserved for the Pro version.', 'pay4all-form' ); ?>
					</p>
					<p style="margin:10px 0 0;">
						<a class="button button-primary" href="<?php echo esc_url( $p4a_go_pro_url ); ?>">
							<?php esc_html_e( 'Upgrade to PRO', 'pay4all-form' ); ?>
						</a>
					</p>
				</div>
			<?php endif; ?>

			<?php // Two-column shell for this tab : from 1400px up, the live
			// preview docks to the right of the colour cards and follows the
			// scroll (see .p4all-display-layout in admin.css). Below that
			// width it stays where it is in the flow — under the cards. ?>
			<div class="p4all-display-layout">
			<div class="p4all-color-sections">

				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Theme', 'pay4all-form' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Pick a preset theme to fill in every color below with one click. You can then tweak each color individually.', 'pay4all-form' ); ?></p>
					<p>
						<select id="p4all-theme-picker" style="min-width:240px;"<?php
						       // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $p4a_disabled is a literal " disabled" or '', not user input.
						       echo $p4a_disabled; ?>>
							<option value=""><?php esc_html_e( 'Custom (current colors)', 'pay4all-form' ); ?></option>
							<option value="light"><?php esc_html_e( 'Light (default)', 'pay4all-form' ); ?></option>
							<option value="dark"><?php esc_html_e( 'Dark', 'pay4all-form' ); ?></option>
							<option value="red"><?php esc_html_e( 'Red', 'pay4all-form' ); ?></option>
							<option value="orange"><?php esc_html_e( 'Orange', 'pay4all-form' ); ?></option>
							<option value="yellow"><?php esc_html_e( 'Yellow', 'pay4all-form' ); ?></option>
							<option value="green"><?php esc_html_e( 'Green', 'pay4all-form' ); ?></option>
							<option value="blue"><?php esc_html_e( 'Blue', 'pay4all-form' ); ?></option>
							<option value="purple"><?php esc_html_e( 'Purple', 'pay4all-form' ); ?></option>
							<option value="brown"><?php esc_html_e( 'Brown', 'pay4all-form' ); ?></option>
						</select>
					</p>
				</section>

				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Form', 'pay4all-form' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Background color of the frame surrounding the form and text color (including labels).', 'pay4all-form' ); ?></p>
					<table class="form-table">
						<?php $color_row( __( 'Form frame', 'pay4all-form' ), 'color_form_bg', 'color_form_text' ); ?>
						<?php $color_row( __( 'Form color', 'pay4all-form' ), 'color_field_bg', 'color_field_text' ); ?>
					</table>
					<p class="description" style="margin-top:-6px;"><em><?php esc_html_e( '"Form color" applies to fields (text, email, dropdowns, textareas, placeholders), delivery and payment methods, product display and cart summary.', 'pay4all-form' ); ?></em></p>
				</section>

				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Steps', 'pay4all-form' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Pills at the top of the form (Products, Contact details, Delivery, Payment, Confirmation).', 'pay4all-form' ); ?></p>
					<table class="form-table">
						<?php $color_row( __( 'Upcoming step',   'pay4all-form' ), 'color_step_bg',        'color_step_text' ); ?>
						<?php $color_row( __( 'Current step',  'pay4all-form' ), 'color_step_active_bg', 'color_step_active_text' ); ?>
						<?php $color_row( __( 'Completed step',  'pay4all-form' ), 'color_step_done_bg',   'color_step_done_text' ); ?>
					</table>
				</section>

				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Buttons', 'pay4all-form' ); ?></h2>
					<table class="form-table">
						<?php $color_row( __( '"Previous" button', 'pay4all-form' ), 'color_btn_prev_bg', 'color_btn_prev_text' ); ?>
						<?php $color_row( __( '"Continue" / "Confirm" button', 'pay4all-form' ), 'color_btn_next_bg', 'color_btn_next_text' ); ?>
					</table>
				</section>

				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Error message', 'pay4all-form' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Banner shown when category quantity rules aren\'t met (e.g. "wine by multiples of 6") or when a delivery/payment method is missing.', 'pay4all-form' ); ?></p>
					<table class="form-table">
						<?php $color_row( __( 'Error message', 'pay4all-form' ), 'color_alert_bg', 'color_alert_text' ); ?>
					</table>
				</section>

			</div>

			<div class="p4all-preview-dock">
			<?php // Spacing moved to admin.css : an inline style would beat the
			// stylesheet and keep the 24px gap once the panel is docked. ?>
			<h2><?php esc_html_e( 'Live preview', 'pay4all-form' ); ?></h2>
			<div id="p4all-color-preview" style="border:1px solid #ddd;border-radius:8px;padding:22px;max-width:780px;">
				<?php // #p4all-color-preview styles live in assets/admin/css/admin.css now. ?>
				<ol class="pv-steps">
					<li class="pv-done"><?php esc_html_e( 'Products', 'pay4all-form' ); ?></li>
					<li class="pv-active"><?php esc_html_e( 'Contact details', 'pay4all-form' ); ?></li>
					<li class="pv-todo"><?php esc_html_e( 'Delivery', 'pay4all-form' ); ?></li>
					<li class="pv-todo"><?php esc_html_e( 'Payment', 'pay4all-form' ); ?></li>
					<li class="pv-todo"><?php esc_html_e( 'Confirmation', 'pay4all-form' ); ?></li>
				</ol>
				<label class="pv-label" for="pv-preview-firstname"><?php esc_html_e( 'First name', 'pay4all-form' ); ?></label>
				<input class="pv-input" id="pv-preview-firstname" type="text" value="Marie" disabled>
				<label class="pv-label" for="pv-preview-email"><?php esc_html_e( 'Email address', 'pay4all-form' ); ?></label>
				<input class="pv-input" id="pv-preview-email" type="email" value="marie@example.ch" disabled>
				<div class="pv-alert" role="alert">
					<?php esc_html_e( 'Wine must be ordered in multiples of 6.', 'pay4all-form' ); ?>
				</div>
				<div class="pv-buttons">
					<button type="button" class="pv-btn-prev"><?php esc_html_e( 'Previous', 'pay4all-form' ); ?></button>
					<button type="button" class="pv-btn-next"><?php esc_html_e( 'Next', 'pay4all-form' ); ?></button>
				</div>
			</div>

			</div><?php // .p4all-preview-dock ?>
			</div><?php // .p4all-display-layout ?>

			<?php
			// Live color preview + Reset-Colors button — sent through
			// wp_add_inline_script() against the central admin JS handle.
			wp_add_inline_script( \Pay4All\Form\Admin\Assets::HANDLE_JS,
				"(function(){"
				. "var preview = document.getElementById('p4all-color-preview'); if (!preview) return;"
				. "var todo = preview.querySelectorAll('.pv-todo');"
				. "var active = preview.querySelector('.pv-active');"
				. "var done = preview.querySelector('.pv-done');"
				. "var prev = preview.querySelector('.pv-btn-prev');"
				. "var next = preview.querySelector('.pv-btn-next');"
				. "var alert = preview.querySelector('.pv-alert');"
				. "var labels = preview.querySelectorAll('.pv-label');"
				. "function get(name){ var el = document.querySelector('[data-p4all-color=\"'+name+'\"]'); return el ? el.value : ''; }"
				. "function apply(){"
				. "preview.style.background = get('color_form_bg');"
				. "preview.style.color = get('color_form_text');"
				. "labels.forEach(function(l){ l.style.color = get('color_form_text'); });"
				. "preview.querySelectorAll('.pv-input').forEach(function(i){ i.style.background = get('color_field_bg'); i.style.color = get('color_field_text'); i.style.borderColor = get('color_field_bg'); });"
				. "todo.forEach(function(el){ el.style.background = get('color_step_bg'); el.style.color = get('color_step_text'); });"
				. "active.style.background = get('color_step_active_bg'); active.style.color = get('color_step_active_text'); active.style.fontWeight = '600';"
				. "done.style.background = get('color_step_done_bg'); done.style.color = get('color_step_done_text');"
				. "prev.style.background = get('color_btn_prev_bg'); prev.style.color = get('color_btn_prev_text'); prev.style.borderColor = get('color_btn_prev_bg');"
				. "next.style.background = get('color_btn_next_bg'); next.style.color = get('color_btn_next_text'); next.style.borderColor = get('color_btn_next_bg');"
				. "if (alert) { alert.style.background = get('color_alert_bg'); alert.style.color = get('color_alert_text'); }"
				. "}"
				. "document.querySelectorAll('[data-p4all-color]').forEach(function(input){ input.addEventListener('input', apply); });"
				. "apply();"
				. "var defaults = " . wp_json_encode( $color_defaults ) . ";"
				. "var themes = " . wp_json_encode( $themes ) . ";"
				. "var resetConfirm = " . wp_json_encode( __( 'Restores the plugin default colors (save afterwards).', 'pay4all-form' ) ) . ";"
				. "document.addEventListener('click', function(ev){"
				. "var btn = ev.target.closest && ev.target.closest('#p4all-reset-colors'); if (!btn) return;"
				. "ev.preventDefault();"
				. "if (!window.confirm(resetConfirm)) return;"
				. "Object.keys(defaults).forEach(function(k){ var el = document.querySelector('[data-p4all-color=\"'+k+'\"]'); if (el) el.value = defaults[k]; });"
				. "apply();"
				. "});"
				// Theme picker: filling all the color inputs in one click.
				// Doesn't save anything until the merchant clicks "Save".
				. "var themePicker = document.getElementById('p4all-theme-picker');"
				. "if (themePicker) {"
				. "themePicker.addEventListener('change', function(){"
				. "var key = themePicker.value;"
				. "if (!key || !themes[key]) return;"
				. "var palette = themes[key];"
				. "Object.keys(palette).forEach(function(k){"
				. "var el = document.querySelector('[data-p4all-color=\"'+k+'\"]'); if (el) el.value = palette[k];"
				. "});"
				. "apply();"
				. "});"
				. "}"
				. "})();"
			);
			?>

		<?php elseif ( $tab === 'abandoned_carts' ) :
			$p4a_ac_pro       = \Pay4All\Form\Integrations\Pro::is_pay4all_pro_installed();
			$p4a_ac_delay     = (int) ( $s['abandoned_cart_delay_days'] ?? 10 );
			$p4a_ac_saved     = (array) ( $s['abandoned_cart_email'] ?? [] );
			// $p4a_ac_defaults is now indexed by lang; each value is fetched on
			// demand via abandoned_cart_email_defaults_for() so the built-in
			// placeholder shown to the merchant matches the language accordion
			// they have open. Kept as a closure to preserve the previous
			// $p4a_ac_defaults[ $code ] lookup shape.
			$p4a_ac_defaults_for = static function ( string $code ) : array {
				return \Pay4All\Form\Services\Mailer::abandoned_cart_email_defaults_for( $code );
			};
			$p4a_ac_choices   = [ 1 => __( '1 jour', 'pay4all-form' ), 5 => __( '5 jours', 'pay4all-form' ), 10 => __( '10 jours', 'pay4all-form' ), 0 => __( 'Jamais', 'pay4all-form' ) ];
			// Disabled attribute emitted inline via WP's `disabled()` helper on
			// every input — that helper is on the sniff's whitelist so we don't
			// need a variable containing raw HTML.
			// Active languages come from Réglages › Langue. Fallback to FR when
			// the merchant hasn't activated anything yet.
			$p4a_ac_langs     = ( isset( $s['languages'] ) && is_array( $s['languages'] ) && ! empty( $s['languages'] ) )
				? (array) $s['languages']
				: [ 'fr' ];
			$p4a_ac_lang_lbls = [ 'fr' => __( 'French', 'pay4all-form' ), 'de' => __( 'German', 'pay4all-form' ), 'it' => __( 'Italian', 'pay4all-form' ), 'en' => __( 'English', 'pay4all-form' ) ];
			$p4a_ac_field_lbl = [
				'subject' => __( 'E-mail subject',     'pay4all-form' ),
				'body'    => __( 'E-mail body',     'pay4all-form' ),
				'cta'     => __( 'Button label', 'pay4all-form' ),
			];
			?>
			<div class="p4all-color-sections">
				<section class="p4all-color-section">
					<h2>
						<?php esc_html_e( 'Automatic sending', 'pay4all-form' ); ?>
						<?php if ( ! $p4a_ac_pro ) : ?><span class="p4all-pro-badge" style="display:inline-block;margin-left:8px;padding:2px 8px;background:#7531E3;color:#fff;border-radius:10px;font-size:11px;font-weight:600;vertical-align:middle;">PRO</span><?php endif; ?>
					</h2>
					<p class="description">
						<?php esc_html_e( 'Choose the delay between cart abandonment and the recovery e-mail. "Never" disables automatic sending — you can still send reminders manually from the "Abandoned carts" page.', 'pay4all-form' ); ?>
					</p>
					<table class="form-table">
						<tr>
							<th><label for="p4all-ac-delay-days"><?php esc_html_e( 'Send the reminder e-mail', 'pay4all-form' ); ?></label></th>
							<td>
								<select id="p4all-ac-delay-days" name="p4all_form_settings[abandoned_cart_delay_days]" <?php disabled( ! $p4a_ac_pro ); ?>>
									<?php foreach ( $p4a_ac_choices as $val => $lbl ) : ?>
										<option value="<?php echo esc_attr( (string) $val ); ?>" <?php selected( $p4a_ac_delay, $val ); ?>>
											<?php echo esc_html( $lbl ); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<span style="margin-left:8px;color:#666;"><?php esc_html_e( 'after cart abandonment', 'pay4all-form' ); ?></span>
							</td>
						</tr>
					</table>
				</section>

				<section class="p4all-color-section">
					<h2>
						<?php esc_html_e( 'Recovery e-mail content', 'pay4all-form' ); ?>
						<?php if ( ! $p4a_ac_pro ) : ?><span class="p4all-pro-badge" style="display:inline-block;margin-left:8px;padding:2px 8px;background:#7531E3;color:#fff;border-radius:10px;font-size:11px;font-weight:600;vertical-align:middle;">PRO</span><?php endif; ?>
					</h2>
					<p class="description">
						<?php esc_html_e( 'One accordion per activated language. Empty fields fall back to the default translation shipped with the plugin. Available placeholders: {site_name}, {customer_firstname}, {customer_lastname}, {customer_email}, {recover_url}, {merchant_name}.', 'pay4all-form' ); ?>
					</p>

					<?php
					// Un <details> par langue activée. La première langue reste ouverte
					// par défaut (comme l'onglet E-mails).
					$p4a_ac_first = $p4a_ac_langs[0] ?? 'fr';
					foreach ( $p4a_ac_langs as $code ) :
						$lang_lbl = $p4a_ac_lang_lbls[ $code ] ?? strtoupper( $code );
						$defaults = $p4a_ac_defaults_for( $code );
						$saved    = (array) ( $p4a_ac_saved[ $code ] ?? [] );
						?>
						<details class="p4all-mail-accordion" <?php echo $code === $p4a_ac_first ? 'open' : ''; ?>>
							<summary>
								<?php echo esc_html( $lang_lbl ); ?>
								<span class="p4all-mail-langbadge"><?php echo esc_html( $code ); ?></span>
							</summary>
							<div class="p4all-mail-tplblock">
								<?php foreach ( \Pay4All\Form\Services\Mailer::AC_EDITABLE_FIELDS as $field ) :
									$default_val = (string) ( $defaults[ $field ] ?? '' );
									// Prefill with the per-language default when the merchant
									// hasn't saved an override yet — same UX as the Emails tab.
									$value = (string) ( $saved[ $field ] ?? $default_val );
									$name  = 'p4all_form_settings[abandoned_cart_email][' . esc_attr( $code ) . '][' . esc_attr( $field ) . ']';
									?>
									<div class="p4all-mail-field">
										<label><?php echo esc_html( $p4a_ac_field_lbl[ $field ] ?? $field ); ?></label>
										<?php if ( $field === 'body' ) : ?>
											<textarea name="<?php echo esc_attr( $name ); ?>" class="large-text" rows="4" placeholder="<?php echo esc_attr( $default_val ); ?>" <?php disabled( ! $p4a_ac_pro ); ?>><?php echo esc_textarea( $value ); ?></textarea>
										<?php else : ?>
											<input type="text" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( $default_val ); ?>" class="regular-text" <?php disabled( ! $p4a_ac_pro ); ?>>
										<?php endif; ?>
									</div>
								<?php endforeach; ?>
							</div>
						</details>
					<?php endforeach; ?>
				</section>
			</div>

		<?php elseif ( $tab === 'data' ) : ?>
			<?php // Marks this tab as the one being saved, so an unchecked
			// checkbox here is a real « off » and a save from another tab
			// leaves these settings alone. Same pattern as the other tabs. ?>
			<input type="hidden" name="p4all_form_settings[data_submitted]" value="1">
			<div class="p4all-color-sections">
				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Uninstallation', 'pay4all-form' ); ?></h2>
					<table class="form-table">
						<tr><th><?php esc_html_e( 'Data', 'pay4all-form' ); ?></th>
							<td><label><input type="checkbox" name="p4all_form_settings[delete_on_uninstall]" value="1" <?php checked( $s['delete_on_uninstall'], 1 ); ?>>
							<?php esc_html_e( 'Delete data (forms, products, orders…) during uninstallation.', 'pay4all-form' ); ?></label>
							<p class="description"><?php esc_html_e( 'Unchecked by default: uninstallation preserves your data.', 'pay4all-form' ); ?></p></td></tr>
					</table>
				</section>

				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Anti-spam', 'pay4all-form' ); ?></h2>
					<table class="form-table">
						<tr><th><?php esc_html_e( 'Honeypot', 'pay4all-form' ); ?></th>
							<td><label><input type="checkbox" name="p4all_form_settings[antispam_honeypot]" value="1" <?php checked( $s['antispam_honeypot'], 1 ); ?>>
							<?php esc_html_e( 'Enable the honeypot.', 'pay4all-form' ); ?></label>
							<p class="description"><?php esc_html_e( 'Adds a decoy field, invisible to customers, that bots tend to fill in. Enabled by default: it has no effect on a real visitor.', 'pay4all-form' ); ?></p></td></tr>
						<tr><th><label for="p4all_antispam_min_seconds"><?php esc_html_e( 'Minimum submission delay', 'pay4all-form' ); ?></label></th>
							<td><input type="number" min="0" max="60" id="p4all_antispam_min_seconds" name="p4all_form_settings[antispam_min_seconds]" value="<?php echo esc_attr( (string) (int) $s['antispam_min_seconds'] ); ?>" style="width:80px;">
							<span style="margin-left:4px;"><?php esc_html_e( 'seconds', 'pay4all-form' ); ?></span>
							<p class="description"><?php esc_html_e( 'Rejects a form sent faster than a human could fill it in. Independent from the honeypot: set 0 to disable this check alone. Default 2 seconds.', 'pay4all-form' ); ?></p></td></tr>
					</table>
				</section>
			</div>
		<?php endif; ?>

		<?php
		// Render the WP "Save Changes" button with our Reset-Colors button
		// inline next to it (Display tab only). The reset is a JS-only
		// action: it just rewrites the color pickers, the merchant still
		// has to click Save Changes to persist.
		if ( ! empty( $emails_owns_forms ) ) {
			// Emails tab has already rendered its own submit + closed its
			// own <form>s inside the two section cards — nothing to do here.
		} elseif ( $tab === 'display' ) {
			// Strict check — see rationale on the display-tab opening block.
			$p4a_pro_active = \Pay4All\Form\Integrations\Pro::is_pay4all_pro_installed();
			?>
			<p class="submit" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
				<button type="button" class="button" id="p4all-reset-colors">
					<?php esc_html_e( 'Reset to original colors', 'pay4all-form' ); ?>
				</button>
				<?php if ( $p4a_pro_active ) : ?>
					<?php submit_button( null, 'primary', 'submit', false ); ?>
				<?php else : ?>
					<button type="button" class="button button-primary" disabled
					        title="<?php esc_attr_e( 'Colour customisation requires Pay4All Shop Pro.', 'pay4all-form' ); ?>">
						<?php esc_html_e( 'Save Changes', 'pay4all-form' ); ?>
						<span style="display:inline-block;background:#ffba00;color:#1d2327;font-weight:700;font-size:10px;padding:1px 6px;border-radius:8px;margin-left:6px;text-transform:uppercase;letter-spacing:.02em;">PRO</span>
					</button>
				<?php endif; ?>
			</p>
			<?php
		} elseif ( $tab === 'language' ) {
			// Same PRO gate as the language checkboxes above : without pay4all-
			// pro the site is locked to its single locale, so the save button
			// is inert and carries the PRO tag as an upsell affordance.
			$p4a_lang_pro = \Pay4All\Form\Integrations\Pro::is_pay4all_pro_installed();
			?>
			<p class="submit" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
				<?php if ( $p4a_lang_pro ) : ?>
					<?php submit_button( null, 'primary', 'submit', false ); ?>
				<?php else : ?>
					<button type="button" class="button button-primary" disabled
					        title="<?php esc_attr_e( 'Multilingual support (FR/DE/IT/EN) requires Pay4All Shop Pro.', 'pay4all-form' ); ?>">
						<?php esc_html_e( 'Save Changes', 'pay4all-form' ); ?>
						<span class="p4all-pro-badge" style="display:inline-block;padding:2px 8px;background:#7531E3;color:#fff;border-radius:10px;font-size:11px;font-weight:600;margin-left:6px;">PRO</span>
					</button>
				<?php endif; ?>
			</p>
			<?php
		} elseif ( $tab === 'abandoned_carts' ) {
			$p4a_ac_pro = \Pay4All\Form\Integrations\Pro::is_pay4all_pro_installed();
			?>
			<p class="submit" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
				<?php if ( $p4a_ac_pro ) : ?>
					<?php submit_button( null, 'primary', 'submit', false ); ?>
				<?php else : ?>
					<button type="button" class="button button-primary" disabled
					        title="<?php esc_attr_e( 'Abandoned cart recovery requires Pay4All Pro.', 'pay4all-form' ); ?>">
						<?php esc_html_e( 'Save Changes', 'pay4all-form' ); ?>
						<span class="p4all-pro-badge" style="display:inline-block;padding:2px 8px;background:#7531E3;color:#fff;border-radius:10px;font-size:11px;font-weight:600;margin-left:6px;">PRO</span>
					</button>
				<?php endif; ?>
			</p>
			<?php
		} elseif ( $tab === 'vat' ) {
			// The VAT tab has its own inline « Modifier » button next to the
			// default rate field, so we suppress the generic Save button at
			// the bottom to avoid two save affordances on the same tab.
		} else {
			submit_button();
		}
		if ( empty( $emails_owns_forms ) ) : ?>
	</form>
		<?php endif; ?>
	<?php endif; // $tab === 'kyc' vs outer settings form ?>
</div>
