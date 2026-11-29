=== Pay4All Shop ===
Contributors: pay4all
Tags: order form, products, payments, twint, woocommerce twint
Requires at least: 5.9
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 3.2.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sell products, services, events, courses and meals with a complete order form, Stripe, myPOS & TWINT payments, delivery, pickup and more.

== Description ==

Pay4All Shop is a simple and lightweight order form plugin designed for small shops, wineries, caterers, takeaway restaurants, and associations.

It was intentionally created as a simpler alternative to WooCommerce: create an order form, add your products and delivery methods, assign payment methods to each delivery option, and embed the form anywhere on your website using a shortcode.

Available in French, German, Italian, and English.


== Main Features ==

* Create as many order forms as you need and add your products to each form.
* Default fields such as first name, last name, email address, phone number, and address are automatically translated into every enabled language.
* Add, edit, remove, and organize form fields according to your needs. Forms are fully customizable.
* Products can include an image, regular price, sale price, minimum and maximum quantities, and a short description.
* Product image size can be configured separately for each form.
* Multiple product types are supported:

  * Physical products, enabled by default.
  * Virtual products, with a downloadable file delivered after purchase.
  * Event tickets with QR code validation, available with Pay4All Pro.
* Out-of-stock management: products remain visible, but their quantity selector is disabled.
* Optional stock management for each product, with email notifications when stock becomes low.
* Available delivery methods:

  * Local pickup.
  * Flat-rate delivery.
  * Free delivery.
  * Free delivery above a configurable order amount.
  * Rate table (tiered pricing based on cart weight, order amount or number of items).
  * No delivery required.
* Payment methods can be assigned individually to each delivery method.
* Secure delivery of downloadable virtual products.
* Optional "Remember my information" feature:

  * Customer details are stored only in the customer's browser.
  * No saved information is sent to the server.
  * Customers can prefill the form with one click during a future visit.
  * Disabling the option immediately removes the saved information.
* Complete order management:

  * Custom order statuses.
  * Payment statuses.
  * Internal notes.
* Customizable emails sent to customers and merchants.
* The email subject, title, introduction, and closing text can be customized separately in each supported language.
* Export orders in XLS or CSV format, with filters for date, form, and order status.
* Compatible with the WordPress Privacy API for GDPR data export and erasure requests.
* Anti-spam protection using a honeypot field, WordPress nonces, and server-side validation.

== Included Payment Methods ==

* Payment on pickup.
* Cash on delivery.
* Bank transfer.
* Install Pay4All for TWINT to accept TWINT payments.
* Install Pay4All for Stripe to accept credit and debit card payments.

== Age Verification ==

Install Pay4All Age Verification to add age verification to your products.

Features include:

* Age verification can be enabled individually for each product with a simple checkbox.
* Identity document or selfie verification.
* QR code capture from another device.

== Pay4All Pro — Optional ==

=== Events and Ticketing ===

Sell tickets for events, parties, shows, concerts, and other activities.

A unique QR code is generated for every ticket purchased and sent to the customer by email. Tickets can be scanned and validated at the entrance using any smartphone, with no application to install.

The QR ticketing system also includes:

* A public ticket validation page.
* A self-service check-in screen.
* Ticket and participant search.
* Participant export.

QR ticketing is included with Pay4All Pro, with a free 30-day trial.

=== Quantity Rules ===

Define quantity rules by product category or brand:

* Minimum quantity.
* Maximum quantity.
* Quantity multiples.
* Minimum quantity combined with a required multiple.

Rules are validated both in the customer's browser and on the server to prevent invalid orders.

=== Themes and Customization ===

Quickly customize the appearance of your forms using the Light, Dark, Red, Orange, Yellow, Green, Blue, Purple, and Brown predefined themes, or create a fully customized design using the advanced customization options.

A live preview displays your changes immediately.

=== Abandoned Carts ===

Automatically capture incomplete orders and send a follow-up email after a configurable delay.

Each recovery email contains a unique, single-use link that allows the customer to restore the abandoned cart and continue the order where they left off.

== Usage Examples ==

* Wineries selling products at their cellar door or during events.
* Cheese shops offering local pickup.
* Caterers accepting weekly orders.
* Local shops offering in-store pickup only.
* Associations accepting online registrations and payments.
* Businesses selling digital products such as PDF files, MP3 files, online courses, and documents.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/pay4all-form/` or install via *Plugins › Add New*.
2. Activate the plugin from the *Plugins* menu.
3. Open *Pay4All Shop* in the admin sidebar.
4. Create your products, delivery methods, then a form.
5. Copy the form shortcode into any page.

== Frequently Asked Questions ==

= Do I need WooCommerce? =

No. Pay4All Shop is standalone. It does not depend on WooCommerce in any way.

= Does it support online payments? =

The free version supports manual payments only (pickup, on delivery, bank transfer, TWINT instructions). Automated TWINT payments are available via Pay4All Pro.

= Is the plugin GDPR-friendly? =

Yes. Customer data is included in WordPress's *Tools › Export / Erase Personal Data* workflow.

= Will my data be deleted if I uninstall? =

No, unless you explicitly enable *Réglages › Données › Supprimer les données lors de la désinstallation*.

= Does the plugin use cookies? =

No HTTP cookies are set by the plugin. When the shopper ticks the *« Se souvenir de mes informations pour ma prochaine commande »* checkbox on the customer step, their contact fields are stored in the browser's own `localStorage` (client-side only, never uploaded to the server, one-year retention, scoped per form). Unticking the checkbox and clicking *Suivant* — or the browser's *Clear site data* action — wipes the entry immediately. Nothing is stored when the checkbox stays off.

= How do virtual products work? =

When you create a product of type *Virtual*, you upload one file per product. The file is stored in `wp-content/uploads/p4all-virtual/`, protected by an automatically generated `.htaccess` (deny from all). After purchase, the customer's e-mail contains a one-time download link served by the plugin endpoint (`?p4all_dl={token}`). The link is valid for 60 days.

= How does *Out of stock* work? =

Tick the *Rupture de stock* checkbox on a product. The product stays visible in the form so the customer still sees what you usually offer, but the quantity field is greyed and disabled. A red badge labels the product as out of stock. Server-side validation rejects any tampered submission that tries to order an out-of-stock item.

= What does the *Help* page send when I submit the support form? =

The Help page (*Pay4All Shop › Aide*) contains a contact form that lets you send a message to Pay4All support. Submitting the form transmits the following to `https://pay4all.net/api/v1/support-requests`:

* Your name, e-mail address, subject and message (exactly what you type in the form).
* The site domain (host of `home_url()`), so support can identify which installation is asking.
* The plugin slug (`pay4all-form`) and its current version.
* The active admin locale (fr, de, it or en) so support can reply in your language.
* Up to 3 optional attachments (jpg, png, gif, webp, pdf or zip; max 5 MB each) if you add them yourself.

Nothing else is sent. No customer data, no order data, no site secrets, no credentials, no analytics. The form is only used when you actively submit it - the plugin never contacts Pay4All support in the background.

= How does *Stock management* work? =

Tick *Manage stock* on a product and enter the quantity available. From that point on:

* Each order decrements the stock by the quantity ordered (one decrement per ticket / per unit). The decrement happens as soon as the customer validates the order, regardless of the payment status.
* The order form prevents the customer from ordering more than what is left — the quantity input's *max* attribute is capped at the stock available, and a server-side check rejects any tampered submission.
* When the stock reaches 0, the product is automatically flagged *out of stock*: it stays visible but cannot be ordered.
* When an order is deleted from the admin (definitive delete, not just trashed), the stock is restored for every product still in the order. Status changes (paid, cancelled…) do NOT restore stock; only deletion does.
* If you set a *Notify me when stock reaches* threshold in *Settings › General* (under the shop address), an e-mail alert is sent to the notification address as soon as a tracked product crosses the threshold downwards after a sale.
* A *Stock* column in the products admin list shows the current quantity (or `—` when stock management is off), highlighted in orange below the threshold and red when out of stock.

== Screenshots ==

1. Example of an order form and delivery options.
2. Payment method selection, confirmation and payment via TWINT.
3. Dashboard, order list and language selection.
4. Order form configuration.

== Changelog ==

= 3.2.7 =
* Corrections de bugs.

= 3.2.6 =
* Code promo préchargé depuis l'URL avec ?code=..., appliqué automatiquement au chargement.
* Astuce URL pédagogique ajoutée dans le builder et sur la liste des codes promo (utilise le premier code existant).
* Fenêtre de validité des codes promo lisible : « jusqu'au ... » et « dès le ... » à la place des tirets.
* Abonnements : présélection de l'intervalle par défaut choisi par le marchand sur le formulaire client.

= 3.2.5 =
* Nouveau modèle d'e-mail « Commande terminée » envoyé automatiquement quand l'admin marque une commande comme terminée.
* Le formulaire accepte des paramètres URL en préremplissage (ex. ?casier=44), visibles verrouillés ou cachés avec &hide.
* Panneau « E-mail client » revu avec un menu déroulant pour choisir le modèle à envoyer.

= 3.2.4 =
* Réglages › Général : le panneau « Alertes & abandon de panier » devient « Alertes stock faible ».
* Réglages › Horaires : le délai de commande se règle en minutes et non plus en heures. Les installations existantes sont converties automatiquement (1 h → 60 min).
* Réglages › Devise : « CHF — Franc suisse » devient « CHF - Franc suisse ».
* Réglages › Affichage : à partir de 1400 px de large, l'aperçu en direct s'ancre à droite des cartes de couleurs et suit le défilement. En dessous, il reste sous les cartes.
* Réglages › Données : le honeypot et le délai minimum de soumission sont désormais deux options indépendantes. Honeypot actif par défaut, délai à 2 secondes, 0 le désactive.
* Correction : enregistrer un onglet des réglages ne remet plus à zéro le honeypot et l'option de désinstallation configurés dans l'onglet Données.
* Correction : les feuilles de style et scripts d'administration sont versionnés sur la date du fichier, pour qu'une correction visuelle ne reste plus bloquée dans le cache du navigateur.
* Commande : le message « abonnement dans le panier » est désormais traduit (FR / DE / IT / EN).
* Éditeur de formulaire : l'option « Afficher le nombre de produits par filtre » passe à la ligne au lieu de suivre la case précédente.

= 3.2.3 =
* Filtres produits : sélection croisée entre catégories (union au lieu d'intersection).
* Nouvelle carte « Concours » sur le tableau de bord.

= 3.2.2 =
* Correctifs mineurs sur les menus PRO et l'espace Mon compte (affichage mobile).

= 3.2.1 =
* Correctifs mineurs de stabilité.
* Tarifs Agence disponibles sur pay4all.net (10 sites / 20 sites, licence unique multi-domaines).

= 3.1.3 =
* Export CSV des clients + XLS (nécessite Pay4All Pro) sur la page Clients ; réserve le filtre de recherche actif.
* Livraison : bandeau + « Suivant » désactivé quand aucun mode n'est disponible pour l'adresse ; premier mode auto-sélectionné dès qu'il y en a un.
* Reset des choix livraison + paiement quand le client revient sur Coordonnées et modifie son adresse (barre d'étapes verrouillée).

= 3.1.2 =
* Formulaire de commande : adresse, NPA, localité et pays deviennent supprimables (× activé) ; seuls prénom, nom, e-mail et conditions restent verrouillés.
* Nouvelle pickliste « Champs compatibles Pay4All Shop » pour réajouter en un clic les champs supprimés avec la clé pinée.

= 3.1.1 =
* Nouveau type de produit « Formation modulaire » (Pro) : modules ordonnés, sessions datées, jauge d'occupation, exports CSV/XLS chronologiques.
* Traductions FR/DE/IT complètes pour les libellés Formations.

= 3.1.0 =
* Readme trimmed to fit the WordPress.org 5000-character changelog cap; older release notes summarised.

= 3.0.2 =
* Free orders (0.-) : skip the Payment step, mark the order paid, no more "montant nul" errors on Stripe / TWINT / myPOS.
* Order emails : hide the "Delivery method" line when the form offers no delivery.
* Dashboard : new myPOS status line under the Credit card section.
* Products list : new "Duplicate this product" row action.

= 3.0.1 =
* Step bar: rename every tab (Products, Contact details, Delivery, Payment, Confirmation) per language.
* Editor UI groups the fields in a per-language accordion, primary language open by default.
* Blank fields fall back to the built-in translation.

= 3.0.0 =
* Help page: contact form to Pay4All support with up to 3 optional attachments.
* Add-ons page: Pay4All for myPOS card added next to Stripe and TWINT.
* Payment status block on the Help page now lists TWINT, Stripe and myPOS together.

= 2.14.3 =
* Admin notification e-mails now carry a Reply-To header set to the customer's e-mail.
* Signup shortcodes: labels moved into placeholders; standalone QR-code page colours and merchant name configurable from Newsletters admin.

= 2.14.2 =
* Signup shortcode: compact inline layout when only the e-mail is requested.
* Signup endpoint: cookie banner and third-party scripts kept off the standalone signup page; merchant name shown at the top.

= 2.14.1 =
* New self-signup shortcodes with a plugin-hosted QR endpoint and a merchant notification e-mail in the visitor's language.
* Customer directory: statistics screen with source breakdown and per-day chart.
* Merchant name is now required in Settings and falls back to the site name.

= 2.14.0 =
* Country-based delivery: restrict a delivery mode to a whitelist of countries.
* Promo codes: fixed amount, percentage, free shipping or free product, with validity window and per-email caps.
* Customer directory: search, edit, bulk delete, opt-out toggle and CSV import.
* Newsletters for a product or a promo code (Pro unlock).

= 2.13.0 =
* New Donation product type (Pro unlock).
* New Newsletter feature (Pro unlock): multilingual campaigns, throttled spooler, one-click unsubscribe.
* New Mailing section under Settings for batch size and delay between batches.

= 2.12.0 =
* New promo-code manager: fixed amount, percentage or free shipping, with validity window and usage caps.
* Live discount badge on the summary step before payment.
* Full usage history per code (date, order, customer email, amount granted).

= 2.11.0 =
* Fix bug.

= 2.10.1 =
* UX: "Download Pay4All Pro" primary button added on the Go Pro page.

= 2.10.0 =
* New "Rate table" delivery type: charge shipping based on weight, amount or item count.
* Weight support on products, variations and add-ons (kg / lb).
* Currency & weight settings tab.

= 2.9.0 =
* Translations validated and shipped for French, German and Italian.

= 2.8.0 =
* i18n refactor: source strings converted to English, full translation packs bundled for FR / DE / IT.

= 2.7.x =
* Pinned Total row and Suivant button on the products step.
* Variable-product fix: options render as checkboxes with mutual exclusion.
* Merchant sort of payment methods.

= 2.7.0 =
* New VAT (TVA) support with per-item rate overrides and a custom rates table.

= 2.6.x =
* New Multi-variable products and add-on options.
* New Delivery hours & locations with slot booking, holidays, per-NPA allow-list.
* Grid column count picker (1 to 4) for the product picker.

= 2.5.x =
* WordPress dashboard widget with monthly / yearly / lifetime revenue.
* Shortcode video tutorial and click-to-copy on the shortcode input.
* Age Verification companion detected under its current slug.

= 2.4.0 =
* Security: CSV formula injection blocked, submission rate-limit, mandatory anti-spam timestamp, hardened client IP detection.

= 2.3.0 =
* New Bank transfer payment method with a per-language IBAN / BIC / beneficiary block.

= 2.2.0 =
* Per-form photo size picker (Petite / Moyenne / Grande / Personnaliser).

= 2.1.0 =
* Opt-in "Remember my information" checkbox on the customer step.
* Age verification step auto-skips when the cart carries no age-restricted product.

= 2.0.0 =
* Breaking: Categories, Brands, Tickets, Abandoned Cart and filter widget move to Pay4All Pro. Legacy tables and cron cleaned up automatically. Back up first.

= Earlier releases =
* Content picker on URL fields, product Learn more link and photo lightbox, virtual-download path-traversal fix.
* Client-side product filtering, multilingual category / brand labels, per-form minimum order amount.
* Protection of minors with mobile ID + selfie capture and AES-256-GCM encryption.
* Timezone selector, abandoned cart capture with recovery e-mail.
* Hide a product, stock management with low-stock e-mail alert.
* Virtual and Ticket product types, out-of-stock flag, per-delivery payment methods.

== Upgrade Notice ==

= 3.0.2 =
Free orders (0.-) now skip the Payment step and are auto-marked paid. Order emails hide the Delivery line when the form has no delivery. Dashboard adds a myPOS status. Products list gains a Duplicate action. No manual action.

= 2.0.0 =
Breaking : Categories, Brands, Tickets, Abandoned Cart and filter widget move to Pay4All Pro. On upgrade the legacy tables `wp_p4all_tickets` + `wp_p4all_abandoned_carts` are dropped, ticket posts deleted, cron cancelled. Back up first. XLSX export replaced by CSV.

= 1.3.1 =
Adds a Timezone selector in *Settings › General*, fixes abandoned-cart date display via `get_date_from_gmt()`, and clears Plugin Check warnings. No schema change, no manual action.

= 1.3.0 =
Adds abandoned-cart capture + automatic recovery e-mail (configurable delay, default 10 days), new admin page, GDPR-aware. Please deactivate / reactivate once so the new table and hourly cron are installed.

= 1.2.0 =
Adds *Hide this product* and optional per-product stock management: auto out-of-stock at 0, restock on order delete, low-stock e-mail alert (threshold in *Settings*) and a *Stock* admin column. No schema change, no manual action.

= 1.1.2 =
Change name plugin and order menu

= 1.1.0 =
Adds ticket QR codes, virtual file downloads, out-of-stock flag, per-delivery payment methods and pre-translated default fields. Please deactivate and reactivate the plugin once after upgrading so the new `wp_p4all_tickets` table and the `/p4all-ticket/...` rewrite rule are installed.

= 1.0.0 =
First public release.
