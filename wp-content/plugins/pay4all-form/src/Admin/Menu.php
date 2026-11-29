<?php
namespace Pay4All\Form\Admin;

use Pay4All\Form\Integrations\Pro;
use Pay4All\Form\PostTypes;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Top-level "Pay4All SHOP" menu + submenus.
 *
 * Order requested by the merchant — follows the natural setup flow:
 *   1. Tableau de bord       (landing page of the top menu)
 *   2. Commandes             (CPT list, runtime)
 *   3. Réglages
 *   4. Produits              (CPT list)
 *   5. Livraison             (CPT list)
 *   6. Formulaires de cmde   (CPT list)
 *   7. Aide
 *   8. Add-ons               (one page presenting Age / TWINT / Stripe add-ons)
 *   9. Passer à la PRO       (marketing for the future Pay4All Shop Pro plugin)
 */
final class Menu {

	// SLUG_TOP anchors the whole "Pay4All SHOP" tree and now points at the
	// dashboard so clicking the parent entry lands there. Other slugs stay
	// distinct so existing deep links into Réglages keep working.
	public const SLUG_TOP        = 'pay4all-form-dashboard';
	public const SLUG_DASHBOARD  = 'pay4all-form-dashboard';
	public const SLUG_SETTINGS   = 'pay4all-form-settings';
	public const SLUG_HELP       = 'pay4all-form-help';
	public const SLUG_ADDONS     = 'pay4all-form-addons';
	public const SLUG_GO_PRO     = 'pay4all-form-go-pro';
	public const SLUG_CATS_PRO    = 'pay4all-form-categories-pro';
	public const SLUG_BRANDS_PRO  = 'pay4all-form-brands-pro';
	public const SLUG_CARTS_PRO   = 'pay4all-form-carts-pro';
	public const SLUG_TICKETS_PRO   = 'pay4all-form-tickets-pro';
	public const SLUG_TRAININGS_PRO = 'pay4all-form-trainings-pro';
	public const SLUG_NEWSLETTERS_PRO = 'pay4all-form-newsletters-pro';
	public const SLUG_SUBSCRIPTIONS_PRO = 'pay4all-form-subscriptions-pro';
	public const SLUG_GIFTCARDS_PRO     = 'pay4all-form-giftcards-pro';
	public const SLUG_CSV         = 'pay4all-form-export';

	public static function register() : void {
		add_action( 'admin_menu', [ self::class, 'register_menu' ] );
		// Re-order the submenu globals after every contributor has registered
		// (CPTs auto-inject during admin_menu, WP-Admin pages at /10). Late
		// priority sees the final list and forces the order we want.
		add_action( 'admin_menu', [ self::class, 'reorder_submenu' ], 9999 );
		add_filter( 'parent_file',  [ self::class, 'highlight_parent' ] );
		add_filter( 'submenu_file', [ self::class, 'highlight_submenu' ], 10, 2 );
		// Lien rapide « Réglages » sous le nom du plugin dans Extensions ›
		// Extensions installées — UX standard WordPress.
		add_filter( 'plugin_action_links_' . P4ALL_FORM_BASENAME, [ self::class, 'add_settings_action_link' ] );
		// Menu-badge CSS emitted on every admin screen — Pay4All SHOP's
		// « Commandes » badge lives in the sidebar which shows on every
		// admin page, so the styling must apply everywhere (not just on
		// pay4all-form screens where admin.css is enqueue).
		add_action( 'admin_head', [ self::class, 'print_menu_badge_styles' ] );
	}

	/**
	 * Emits a tiny always-on CSS block that forces the WordPress admin
	 * menu badges (.awaiting-mod) used by Pay4All SHOP to keep a red
	 * background across every state — idle, hover, current-page (opensub),
	 * submenu items. Matches the visual weight of WP core's own « update
	 * available » pill so it stays discoverable regardless of the admin
	 * color scheme.
	 */
	public static function print_menu_badge_styles() : void {
		// Scope the pill styling to badges we own via the `.p4all-shop-badge`
		// class emitted by self::badge(). The previous rule targeted every
		// `.awaiting-mod` under `#adminmenu`, which forced WP core's own
		// Comments badge to render even when the moderation count was 0 —
		// WP hides those via `.count-0 { display:none }` and our
		// `display:inline-block !important` was winning specificity.
		echo '<style id="p4all-form-menu-badge">'
			. 'body.wp-admin #adminmenu .p4all-shop-badge,'
			. 'body.wp-admin #adminmenu li .p4all-shop-badge,'
			. 'body.wp-admin #adminmenu li a .p4all-shop-badge,'
			. 'body.wp-admin #adminmenu li:hover .p4all-shop-badge,'
			. 'body.wp-admin #adminmenu li:hover a .p4all-shop-badge,'
			. 'body.wp-admin #adminmenu li a:hover .p4all-shop-badge,'
			. 'body.wp-admin #adminmenu li a:focus .p4all-shop-badge,'
			. 'body.wp-admin #adminmenu li.opensub .p4all-shop-badge,'
			. 'body.wp-admin #adminmenu li.opensub a .p4all-shop-badge,'
			. 'body.wp-admin #adminmenu li.current .p4all-shop-badge,'
			. 'body.wp-admin #adminmenu li.current a .p4all-shop-badge,'
			. 'body.wp-admin #adminmenu li.wp-has-current-submenu .p4all-shop-badge,'
			. 'body.wp-admin #adminmenu li.wp-has-current-submenu a .p4all-shop-badge,'
			. 'body.wp-admin #adminmenu .wp-submenu li .p4all-shop-badge,'
			. 'body.wp-admin #adminmenu .wp-submenu li a .p4all-shop-badge,'
			. 'body.wp-admin #adminmenu .wp-submenu li:hover .p4all-shop-badge,'
			. 'body.wp-admin #adminmenu .wp-submenu li:hover a .p4all-shop-badge,'
			. 'body.wp-admin #adminmenu .wp-submenu li a:hover .p4all-shop-badge,'
			. 'body.wp-admin #adminmenu .wp-submenu li a:focus .p4all-shop-badge,'
			. 'body.wp-admin #adminmenu .wp-submenu li.current .p4all-shop-badge,'
			. 'body.wp-admin #adminmenu .wp-submenu li.current a .p4all-shop-badge{'
				. 'background:#d63638 !important;'
				. 'background-color:#d63638 !important;'
				. 'color:#fff !important;'
				. 'border-radius:10px;'
				. 'padding:0 6px;'
				. 'min-width:8px;'
				. 'height:17px;'
				. 'font-size:10px;'
				. 'line-height:17px;'
				. 'font-weight:600;'
				. 'display:inline-block;'
				. 'margin-left:6px;'
				. 'vertical-align:top;'
				. 'text-align:center;'
			. '}'
			. 'body.wp-admin #adminmenu .p4all-shop-badge .pending-count,'
			. 'body.wp-admin #adminmenu li .p4all-shop-badge .pending-count,'
			. 'body.wp-admin #adminmenu li a .p4all-shop-badge .pending-count,'
			. 'body.wp-admin #adminmenu .wp-submenu li a .p4all-shop-badge .pending-count{'
				. 'background:transparent !important;'
				. 'background-color:transparent !important;'
				. 'color:#fff !important;'
			. '}'
			. '</style>';
	}

	/**
	 * Préfixe la ligne du plugin avec un lien rapide « Réglages » qui pointe
	 * directement sur l'écran des réglages Pay4All Shop.
	 */
	public static function add_settings_action_link( array $links ) : array {
		$url = admin_url( 'admin.php?page=' . self::SLUG_SETTINGS );
		$settings_link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'pay4all-form' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}

	public static function register_menu() : void {
		$cap = 'manage_options';

		add_menu_page(
			__( 'Pay4All SHOP', 'pay4all-form' ),
			__( 'Pay4All SHOP', 'pay4all-form' ),
			$cap,
			self::SLUG_TOP,
			[ Dashboard\Page::class, 'render' ],
			'dashicons-cart',
			// Order across the 4 Pay4All plugins :
			//   Pay4All SHOP   → 80.1   (this menu)
			//   Pay4All AGE    → 80.3
			//   Pay4All STRIPE → 80.7
			//   Pay4All TWINT  → 81.5
			80.1
		);

		// 1. Tableau de bord — matches the top slug so it renames "Pay4All
		//    FORM" in the submenu and stays the landing page.
		add_submenu_page(
			self::SLUG_TOP,
			__( 'Dashboard', 'pay4all-form' ),
			__( 'Dashboard', 'pay4all-form' ),
			$cap,
			self::SLUG_DASHBOARD,
			[ Dashboard\Page::class, 'render' ]
		);

		// 3. Réglages
		add_submenu_page(
			self::SLUG_TOP,
			__( 'Settings', 'pay4all-form' ),
			__( 'Settings', 'pay4all-form' ),
			$cap,
			self::SLUG_SETTINGS,
			[ Settings\Page::class, 'render' ]
		);

		// 5. Produits
		add_submenu_page(
			self::SLUG_TOP,
			__( 'Products', 'pay4all-form' ),
			__( 'Products', 'pay4all-form' ),
			$cap,
			'edit.php?post_type=' . PostTypes::PRODUCT
		);

		// 5a. Catégories — Pro-only entry. Renders a teaser page that explains
		//     the feature ships in Pay4All Shop Pro and points at the Passer à
		//     la PRO submenu. The label carries a small "PRO" pill so the sale
		//     is obvious from the sidebar.
		add_submenu_page(
			self::SLUG_TOP,
			__( 'Categories', 'pay4all-form' ),
			__( 'Categories', 'pay4all-form' ) . ' <span style="background:#ffba00;color:#1d2327;font-weight:700;font-size:9px;padding:1px 5px;border-radius:8px;margin-left:6px;text-transform:uppercase;letter-spacing:.02em;">PRO</span>',
			$cap,
			self::SLUG_CATS_PRO,
			[ AddOns\Page::class, 'render_categories_pro' ]
		);

		// 5b. Marques — same teaser pattern as Catégories.
		add_submenu_page(
			self::SLUG_TOP,
			__( 'Brands', 'pay4all-form' ),
			__( 'Brands', 'pay4all-form' ) . ' <span style="background:#ffba00;color:#1d2327;font-weight:700;font-size:9px;padding:1px 5px;border-radius:8px;margin-left:6px;text-transform:uppercase;letter-spacing:.02em;">PRO</span>',
			$cap,
			self::SLUG_BRANDS_PRO,
			[ AddOns\Page::class, 'render_brands_pro' ]
		);

		// 6. Livraison
		add_submenu_page(
			self::SLUG_TOP,
			__( 'Delivery', 'pay4all-form' ),
			__( 'Delivery', 'pay4all-form' ),
			$cap,
			'edit.php?post_type=' . PostTypes::DELIVERY
		);

		// 7. Formulaires de commande
		add_submenu_page(
			self::SLUG_TOP,
			__( 'Order forms', 'pay4all-form' ),
			__( 'Order forms', 'pay4all-form' ),
			$cap,
			'edit.php?post_type=' . PostTypes::FORM
		);

		// 7c. Promo codes - CPT list. Positioned right after « Order
		//     forms » in reorder_submenu() so the merchant discovers it
		//     alongside the other order-related tools.
		add_submenu_page(
			self::SLUG_TOP,
			__( 'Promo codes', 'pay4all-form' ),
			__( 'Promo codes', 'pay4all-form' ),
			$cap,
			'edit.php?post_type=' . PostTypes::PROMO
		);

		// 7a. Abandon panier — Pro-only teaser (same pattern as Catégories /
		//     Marques). Restored in the sidebar so merchants coming from the
		//     1.4.x versions of the plugin still see where the feature lives.
		//     Skip the teaser when Pay4All Pro is installed : Pro registers
		//     its own « Abandon panier » submenu under the
		//     'pay4all-form-abandoned-carts' slug, so keeping the teaser would
		//     doublon the entry in the sidebar.
		if ( ! Pro::is_licensed() ) {
			add_submenu_page(
				self::SLUG_TOP,
				__( 'Abandoned cart', 'pay4all-form' ),
				__( 'Abandoned cart', 'pay4all-form' ) . ' <span style="background:#ffba00;color:#1d2327;font-weight:700;font-size:9px;padding:1px 5px;border-radius:8px;margin-left:6px;text-transform:uppercase;letter-spacing:.02em;">PRO</span>',
				$cap,
				self::SLUG_CARTS_PRO,
				[ AddOns\Page::class, 'render_carts_pro' ]
			);
		}

		// 7b0. Cartes cadeau — Pro teaser. Sits ABOVE Billets in the sidebar
		//      via reorder_submenu(). Same conditional pattern as Newsletters :
		//      when Pay4All Pro is installed, Pro registers the real
		//      « pay4all-form-giftcards » page and we skip the teaser to avoid
		//      a doublon.
		if ( ! Pro::is_licensed() ) {
			add_submenu_page(
				self::SLUG_TOP,
				__( 'Gift cards', 'pay4all-form' ),
				__( 'Gift cards', 'pay4all-form' ) . ' <span style="background:#ffba00;color:#1d2327;font-weight:700;font-size:9px;padding:1px 5px;border-radius:8px;margin-left:6px;text-transform:uppercase;letter-spacing:.02em;">PRO</span>',
				$cap,
				self::SLUG_GIFTCARDS_PRO,
				[ AddOns\Page::class, 'render_giftcards_pro' ]
			);
		}

		// 7b. Billets — same Pro teaser pattern. Skipped when Pro is
		//     licensed so its real « Billets » page owns the slot;
		//     re-registered when the licence expires so the merchant
		//     still sees the entry (badged PRO) explaining where the
		//     feature has gone.
		if ( ! Pro::is_licensed() ) {
			add_submenu_page(
				self::SLUG_TOP,
				__( 'Tickets', 'pay4all-form' ),
				__( 'Tickets', 'pay4all-form' ) . ' <span style="background:#ffba00;color:#1d2327;font-weight:700;font-size:9px;padding:1px 5px;border-radius:8px;margin-left:6px;text-transform:uppercase;letter-spacing:.02em;">PRO</span>',
				$cap,
				self::SLUG_TICKETS_PRO,
				[ AddOns\Page::class, 'render_tickets_pro' ]
			);
		}

		// 7c. Formations (Modular training) — Pro teaser. Same gate as
		//     Billets so an expired licence brings the teaser back
		//     instead of leaving a bare, badgeless duplicate.
		if ( ! Pro::is_licensed() ) {
			add_submenu_page(
				self::SLUG_TOP,
				__( 'Trainings', 'pay4all-form' ),
				__( 'Trainings', 'pay4all-form' ) . ' <span style="background:#ffba00;color:#1d2327;font-weight:700;font-size:9px;padding:1px 5px;border-radius:8px;margin-left:6px;text-transform:uppercase;letter-spacing:.02em;">PRO</span>',
				$cap,
				self::SLUG_TRAININGS_PRO,
				[ AddOns\Page::class, 'render_trainings_pro' ]
			);
		}

		// 7d. Newsletters — Pro teaser. When Pay4All Pro is active, it swaps
		//     this entry for the real « Newsletters » admin page via
		//     Integrations\Pay4AllForm::swap_teaser_menus().
		if ( ! Pro::is_licensed() ) {
			add_submenu_page(
				self::SLUG_TOP,
				__( 'Newsletters', 'pay4all-form' ),
				__( 'Newsletters', 'pay4all-form' ) . ' <span style="background:#ffba00;color:#1d2327;font-weight:700;font-size:9px;padding:1px 5px;border-radius:8px;margin-left:6px;text-transform:uppercase;letter-spacing:.02em;">PRO</span>',
				$cap,
				self::SLUG_NEWSLETTERS_PRO,
				[ AddOns\Page::class, 'render_newsletters_pro' ]
			);
		}

		// 7e. Abonnements — Pro teaser. Same conditional pattern as Newsletters :
		//     when Pay4All Pro is installed, Pro's Admin\Subscriptions\Page
		//     already registers the real « Abonnements » submenu under the
		//     'pay4all-form-subscriptions' slug (with the actual product list),
		//     so keeping the teaser would doublon the entry in the sidebar.
		if ( ! Pro::is_licensed() ) {
			add_submenu_page(
				self::SLUG_TOP,
				__( 'Subscriptions', 'pay4all-form' ),
				__( 'Subscriptions', 'pay4all-form' ) . ' <span style="background:#ffba00;color:#1d2327;font-weight:700;font-size:9px;padding:1px 5px;border-radius:8px;margin-left:6px;text-transform:uppercase;letter-spacing:.02em;">PRO</span>',
				$cap,
				self::SLUG_SUBSCRIPTIONS_PRO,
				[ AddOns\Page::class, 'render_subscriptions_pro' ]
			);
		}

		// 2. Commandes — auto-rendered by WordPress because the `p4all_order`
		// post type declares show_in_menu = SLUG_TOP. Reordered below.

		// Export CSV page — orphan submenu so it stays reachable by direct URL
		// (from the "Exporter CSV" button injected on the Commandes list
		// screen) but doesn't show up in the sidebar.
		add_submenu_page(
			null,
			__( 'CSV export', 'pay4all-form' ),
			__( 'CSV export', 'pay4all-form' ),
			$cap,
			self::SLUG_CSV,
			[ Csv\Exporter::class, 'render_page' ]
		);

		// 8. Aide
		add_submenu_page(
			self::SLUG_TOP,
			__( 'Help', 'pay4all-form' ),
			__( 'Help', 'pay4all-form' ),
			$cap,
			self::SLUG_HELP,
			[ Help\Page::class, 'render' ]
		);

		// 8. Add-ons — one page presenting the three free companion plugins
		//    (Pay4All Age, Pay4All for TWINT, Pay4All Stripe). Always visible,
		//    the page itself shows which add-ons are already active.
		add_submenu_page(
			self::SLUG_TOP,
			__( 'Add-ons', 'pay4all-form' ),
			__( 'Add-ons', 'pay4all-form' ),
			$cap,
			self::SLUG_ADDONS,
			[ AddOns\Page::class, 'render_addons' ]
		);

		// 9. Passer à la PRO — marketing for the future Pay4All Shop Pro plugin
		//    (categories, brands, tickets, abandoned cart, product filters).
		add_submenu_page(
			self::SLUG_TOP,
			__( 'Upgrade to PRO', 'pay4all-form' ),
			'<span style="color:#ffba00;">' . esc_html__( 'Upgrade to PRO', 'pay4all-form' ) . '</span>',
			$cap,
			self::SLUG_GO_PRO,
			[ AddOns\Page::class, 'render_go_pro' ]
		);
	}

	/**
	 * Forces the submenu order: Tableau de bord → Commandes → Réglages →
	 * Catégories → Produits → Livraison → Formulaires → Aide → (Pro upsell).
	 *
	 * WordPress otherwise appends the CPT-auto-injected "Commandes" wherever
	 * the post type happened to register, which can land it last (after
	 * Aide). Rather than fight registration timing, we rebuild the ordered
	 * list from the slugs we want.
	 */
	public static function reorder_submenu() : void {
		global $submenu;
		if ( empty( $submenu[ self::SLUG_TOP ] ) || ! is_array( $submenu[ self::SLUG_TOP ] ) ) { return; }

		$desired = [
			self::SLUG_DASHBOARD,
			'edit.php?post_type=' . PostTypes::ORDER,
			// Abonnements sits directly below Commandes — one customer
			// subscription mirrors one recurring order, so they belong side
			// by side in the day-to-day workflow. Two slugs are listed so
			// the anchor stays stable in either configuration : the teaser
			// SLUG_SUBSCRIPTIONS_PRO (free plugin standalone) and the real
			// 'pay4all-form-subscriptions' registered by Pay4All Pro's
			// Admin\Subscriptions\Page. Unknown slugs are just skipped.
			self::SLUG_SUBSCRIPTIONS_PRO,
			'pay4all-form-subscriptions',
			// Formations + Cartes cadeau + Billets sit right after Abonnements.
			// Both slugs of each pair (teaser + real Pro page) are listed so
			// the position stays stable whether Pro is active or not.
			'pay4all-form-trainings',
			self::SLUG_TRAININGS_PRO,
			// Gift cards sit ABOVE Billets in the sidebar (merchant request).
			'pay4all-form-giftcards',
			self::SLUG_GIFTCARDS_PRO,
			'pay4all-form-tickets',
			self::SLUG_TICKETS_PRO,
			// Customer directory lives right under "Commandes" - the
			// two are semantically related (one order -> one customer
			// row upserted via CustomerRecorder).
			\Pay4All\Form\Admin\Customers\Page::SLUG,
			// Newsletters sits directly under « Clients » : the campaign
			// audience is the customer directory, so keeping them adjacent
			// matches the natural workflow. Both the free plugin's teaser
			// slug and the Pro plugin's real submenu slug are listed so
			// the anchor stays stable in either configuration.
			'pay4all-form-newsletters',
			self::SLUG_NEWSLETTERS_PRO,
			'edit.php?post_type=' . PostTypes::PRODUCT,
			self::SLUG_CATS_PRO,
			self::SLUG_BRANDS_PRO,
			'edit.php?post_type=' . PostTypes::DELIVERY,
			'edit.php?post_type=' . PostTypes::FORM,
			'edit.php?post_type=' . PostTypes::PROMO,
			// Pro registers its « Abandon panier » submenu under the
			// 'pay4all-form-abandoned-carts' slug ; when Pro is not installed
			// we fall back to our own teaser at SLUG_CARTS_PRO. Include both
			// so the menu order stays stable in either configuration.
			'pay4all-form-abandoned-carts',
			self::SLUG_CARTS_PRO,
			self::SLUG_TICKETS_PRO,
			// Settings sits right above Aide - merchant preference so
			// the frequently-tweaked configuration screen stays close to
			// the day-to-day entries above, while Aide / Add-ons / Go PRO
			// stay grouped as a support / marketing tail.
			self::SLUG_SETTINGS,
			self::SLUG_HELP,
			self::SLUG_ADDONS,
			self::SLUG_GO_PRO,
		];

		// Index existing entries by their slug ($item[2]).
		$by_slug = [];
		foreach ( $submenu[ self::SLUG_TOP ] as $item ) {
			if ( isset( $item[2] ) ) { $by_slug[ (string) $item[2] ] = $item; }
		}

		$ordered = [];
		foreach ( $desired as $slug ) {
			if ( isset( $by_slug[ $slug ] ) ) {
				$ordered[] = $by_slug[ $slug ];
				unset( $by_slug[ $slug ] );
			}
		}
		// Append anything we didn't explicitly list (defensive: future menus
		// added by other plugins still show up rather than vanish).
		foreach ( $by_slug as $item ) { $ordered[] = $item; }

		// Injection des badges de comptage dans le label (item[0]) :
		//  - Commandes     → orders « non finalisées » (hors completed/cancelled)
		//  - Abandon panier → carts « en attente » (Pro-only feature ; only
		//                     counted when the Pro plugin is loaded so we
		//                     don't fatal on missing classes).
		$count_orders = self::count_new_orders();
		$count_carts  = self::count_pending_carts();
		foreach ( $ordered as &$item ) {
			if ( ! isset( $item[2] ) ) { continue; }
			if ( $item[2] === 'edit.php?post_type=' . PostTypes::ORDER && $count_orders > 0 ) {
				$item[0] .= ' ' . self::badge( $count_orders );
			}
			if ( $item[2] === 'pay4all-form-abandoned-carts' && $count_carts > 0 ) {
				$item[0] .= ' ' . self::badge( $count_carts );
			}
		}
		unset( $item );

		$submenu[ self::SLUG_TOP ] = array_values( $ordered );

		// Badge global sur l'entrée parent « Pay4All SHOP » : commandes non
		// finalisées + paniers abandonnés en attente. Permet au commerçant de
		// voir d'un coup d'œil qu'il a du travail sans déplier le menu.
		$global_count = $count_orders + $count_carts;
		if ( $global_count > 0 ) {
			global $menu;
			if ( is_array( $menu ) ) {
				foreach ( $menu as $idx => $entry ) {
					if ( isset( $entry[2] ) && $entry[2] === self::SLUG_TOP ) {
						$menu[ $idx ][0] .= ' ' . self::badge( $global_count );
						break;
					}
				}
			}
		}
	}

	private static function badge( int $count ) : string {
		// `p4all-shop-badge` scopes our CSS to badges we own — we intentionally
		// dropped the WP core `awaiting-mod` class here because it made our
		// display-forcing CSS leak onto the Comments menu's own `.awaiting-mod`
		// and turned its hidden `count-0` back on.
		return sprintf(
			'<span class="p4all-shop-badge count-%1$d"><span class="pending-count" aria-hidden="true">%2$s</span></span>',
			(int) $count,
			esc_html( number_format_i18n( $count ) )
		);
	}

	/**
	 * Compte les commandes en statut « Nouvelle » (= en attente / non
	 * payées) MOINS celles dont le statut de paiement (_p4all_payment.status)
	 * est annulé. Le post_status reste 'p4all_new' même quand le client
	 * annule un paiement TWINT — il faut donc croiser avec la méta paiement
	 * pour ne pas gonfler la pastille avec des commandes mortes-nées.
	 */
	private static function count_new_orders() : int {
		$ids = get_posts( [
			'post_type'      => PostTypes::ORDER,
			'post_status'    => \Pay4All\Form\Admin\Orders\Statuses::NEW_ORDER,
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'orderby'        => 'ID',
			'order'          => 'ASC',
		] );
		if ( ! is_array( $ids ) || empty( $ids ) ) { return 0; }

		// Statuts de paiement considérés comme « annulés » et donc à exclure
		// du compteur. On inclut aussi 'failed' et 'expired' pour couvrir
		// les variations possibles côté gateway (TWINT, etc.).
		$dead = [ 'cancelled', 'canceled', 'failed', 'expired', 'refunded' ];

		$total = 0;
		foreach ( $ids as $id ) {
			$payment = get_post_meta( (int) $id, \Pay4All\Form\Domain\Order::META_PAYMENT, true );
			$status  = is_array( $payment ) ? (string) ( $payment['status'] ?? '' ) : '';
			if ( in_array( $status, $dead, true ) ) { continue; }
			$total++;
		}
		return $total;
	}

	/**
	 * Nombre de paniers abandonnés « en attente » (e-mail de relance pas
	 * encore envoyé, non récupérés, non convertis). Alimente la pastille
	 * sur le sous-menu « Abandon panier ».
	 *
	 * Fonctionnalité Pro : le repository vit dans le plugin pay4all-pro. Si
	 * Pro n'est pas installé, la classe n'existe pas et on retourne 0 sans
	 * fataler.
	 */
	private static function count_pending_carts() : int {
		if ( class_exists( '\\Pay4All\\Pro\\Domain\\AbandonedCart' )
		     && method_exists( '\\Pay4All\\Pro\\Domain\\AbandonedCart', 'count_pending' ) ) {
			return (int) \Pay4All\Pro\Domain\AbandonedCart::count_pending();
		}
		if ( class_exists( '\\Pay4All\\Pro\\Domain\\AbandonedCartRepo' )
		     && method_exists( '\\Pay4All\\Pro\\Domain\\AbandonedCartRepo', 'count_pending' ) ) {
			return (int) \Pay4All\Pro\Domain\AbandonedCartRepo::count_pending();
		}
		return 0;
	}

	public static function highlight_parent( $parent_file ) {
		global $current_screen;
		if ( $current_screen instanceof \WP_Screen ) {
			$types = [ PostTypes::FORM, PostTypes::PRODUCT, PostTypes::DELIVERY, PostTypes::ORDER, PostTypes::PROMO ];
			if ( in_array( $current_screen->post_type, $types, true ) ) {
				return self::SLUG_TOP;
			}
		}
		return $parent_file;
	}

	public static function highlight_submenu( $submenu_file, $parent_file ) {
		return $submenu_file;
	}
}
