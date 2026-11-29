<?php
namespace Pay4All\Form\Admin\Help;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Page {

	/** URL du endpoint SaaS qui reçoit les demandes de support. */
	private const SUPPORT_ENDPOINT = 'https://pay4all.net/api/v1/support-requests';

	/** Extensions autorisées (miroir du SaaS). */
	private const ATTACH_ALLOWED_EXTS = [ 'jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'zip' ];

	/** Types MIME autorisés (miroir du SaaS). */
	private const ATTACH_ALLOWED_MIMES = [
		'image/jpeg', 'image/png', 'image/gif', 'image/webp',
		'application/pdf',
		'application/zip', 'application/x-zip-compressed', 'multipart/x-zip',
	];

	/** Taille max par fichier (5 Mo). */
	private const ATTACH_MAX_BYTES = 5242880;

	/** Nombre max de fichiers. */
	private const ATTACH_MAX_FILES = 3;

	public static function register() : void {
		add_action( 'wp_ajax_pay4all_form_support_request', [ self::class, 'handle_ajax' ] );
	}

	public static function render() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'pay4all-form' ) );
		}
		include P4ALL_FORM_PATH . 'templates/admin/help.php';
	}

	/**
	 * Serveur-side proxy vers l'endpoint SaaS. On garde le POST côté PHP
	 * (plutôt qu'en JS pur) pour :
	 *   - éviter d'exposer l'origine du site au navigateur (CORS déjà pris
	 *     en charge côté SaaS mais on n'a pas besoin de préflight ici) ;
	 *   - pouvoir enrichir la requête avec des infos serveur (domaine réel,
	 *     version WP, version plugin) que le JS ne peut pas fabriquer sans
	 *     bavure ;
	 *   - laisser le nonce WordPress protéger la soumission locale.
	 */
	public static function handle_ajax() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'pay4all-form' ) ], 403 );
		}
		check_ajax_referer( 'pay4all_form_support', 'nonce' );

		$email   = isset( $_POST['email'] )   ? sanitize_email( wp_unslash( (string) $_POST['email'] ) )               : '';
		$name    = isset( $_POST['name'] )    ? sanitize_text_field( wp_unslash( (string) $_POST['name'] ) )           : '';
		$subject = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['subject'] ) )        : '';
		$message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['message'] ) )    : '';
		// Honeypot : champ caché renseigné = bot. Sanitize par précaution
		// (jamais rendu côté serveur, mais Plugin Check exige un sanitize).
		$honeypot = isset( $_POST['website_url'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['website_url'] ) )
			: '';

		if ( $email === '' || ! is_email( $email ) ) {
			wp_send_json_error( [ 'message' => __( 'Please enter a valid e-mail address.', 'pay4all-form' ) ], 400 );
		}
		if ( strlen( $message ) < 5 ) {
			wp_send_json_error( [ 'message' => __( 'Your message is too short.', 'pay4all-form' ) ], 400 );
		}

		$lang = strtolower( substr( (string) determine_locale(), 0, 2 ) );
		if ( ! in_array( $lang, [ 'fr', 'de', 'it', 'en' ], true ) ) {
			$lang = 'fr';
		}

		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		$payload = [
			'plugin_slug'    => 'pay4all-form',
			'plugin_version' => defined( 'P4ALL_FORM_VERSION' ) ? (string) P4ALL_FORM_VERSION : '',
			'product_code'   => '',
			'domain'         => $host,
			'email'          => $email,
			'name'           => $name,
			'subject'        => $subject,
			'message'        => $message,
			'lang'           => $lang,
			'website_url'    => $honeypot,
		];

		// Prépare et valide les pièces jointes optionnelles avant l'envoi.
		$attachments = self::collect_attachments();

		if ( ! empty( $attachments ) ) {
			// Multipart : on construit nous-mêmes le body (boundary + parts)
			// pour rester sur wp_remote_post - les fonctions cURL directes
			// sont interdites par les WordPress coding standards.
			$boundary = wp_generate_uuid4();
			$body     = self::build_multipart_body( $payload, $attachments, $boundary );
			$response = wp_remote_post(
				self::SUPPORT_ENDPOINT,
				[
					'timeout' => 30,
					'headers' => [
						'Content-Type' => 'multipart/form-data; boundary=' . $boundary,
					],
					'body'    => $body,
				]
			);
		} else {
			$response = wp_remote_post(
				self::SUPPORT_ENDPOINT,
				[
					'timeout' => 15,
					'headers' => [ 'Content-Type' => 'application/json; charset=utf-8' ],
					'body'    => wp_json_encode( $payload ),
				]
			);
		}

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( [
				'message' => __( 'Unable to reach Pay4All. Please try again later.', 'pay4all-form' ),
				'debug'   => $response->get_error_message(),
			], 502 );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		$json = json_decode( $body, true );

		if ( $code === 429 ) {
			wp_send_json_error( [ 'message' => __( 'Too many messages sent recently. Please wait a moment before retrying.', 'pay4all-form' ) ], 429 );
		}
		if ( $code < 200 || $code >= 300 || ! is_array( $json ) || empty( $json['ok'] ) ) {
			// Remonte le message d'erreur du SaaS quand il y en a un (par
			// exemple « Migration 0083_support_requests non exécutée. »)
			// pour éviter le message générique opaque.
			$detail = '';
			if ( is_array( $json ) ) {
				if ( isset( $json['message'] ) )      { $detail = (string) $json['message']; }
				elseif ( isset( $json['error'] ) )    { $detail = (string) $json['error']; }
			}
			$base = __( 'Pay4All returned an error while sending your message.', 'pay4all-form' );
			wp_send_json_error( [
				'message' => $detail !== '' ? $base . ' (' . $detail . ')' : $base,
				'code'    => $code,
			], 502 );
		}

		wp_send_json_success( [
			'message' => __( 'Your message has been sent. We will reply to your e-mail address.', 'pay4all-form' ),
		] );
	}

	/**
	 * Normalise $_FILES['attachments'] (multi-file input) et ne garde que
	 * les fichiers valides : max 3, taille max 5 Mo, extension + MIME sûrs.
	 * Retourne un tableau [ ['path'=>..., 'name'=>..., 'type'=>...], ... ].
	 *
	 * Le nonce est déjà vérifié dans handle_ajax() via check_ajax_referer()
	 * avant cet appel ; les phpcs:ignore NonceVerification.Missing ci-dessous
	 * reflètent uniquement le fait que Plugin Check ne suit pas les appels
	 * inter-méthodes.
	 */
	private static function collect_attachments() : array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce vérifié dans handle_ajax() en amont.
		if ( ! isset( $_FILES['attachments'] ) || ! is_array( $_FILES['attachments'] ) ) {
			return [];
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce vérifié dans handle_ajax() ; $_FILES contient des méta binaires (chaque colonne est validée par extension whitelist, sniff MIME via finfo, size check et is_uploaded_file() ci-dessous).
		$attachments_super = $_FILES['attachments'];
		if ( ! isset( $attachments_super['name'], $attachments_super['tmp_name'], $attachments_super['error'], $attachments_super['size'] )
			|| ! is_array( $attachments_super['name'] ) ) {
			return [];
		}
		// $_FILES est déjà normalisé par PHP (pas de slash à retirer, pas de
		// sanitize applicable sur les champs binaires) ; on ne conserve que
		// des colonnes typées scalaires ci-dessous.
		$names  = (array) $attachments_super['name'];
		$tmps   = (array) $attachments_super['tmp_name'];
		$errs   = (array) $attachments_super['error'];
		$sizes  = (array) $attachments_super['size'];

		$out = [];
		$max = min( self::ATTACH_MAX_FILES, count( $names ) );
		for ( $i = 0; $i < $max; $i++ ) {
			$err = (int) ( $errs[ $i ] ?? UPLOAD_ERR_NO_FILE );
			if ( $err !== UPLOAD_ERR_OK ) { continue; }

			$tmp  = (string) ( $tmps[ $i ] ?? '' );
			$name = sanitize_file_name( (string) ( $names[ $i ] ?? '' ) );
			$size = (int) ( $sizes[ $i ] ?? 0 );
			if ( $tmp === '' || ! is_uploaded_file( $tmp ) ) { continue; }
			if ( $size <= 0 || $size > self::ATTACH_MAX_BYTES ) { continue; }

			$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, self::ATTACH_ALLOWED_EXTS, true ) ) { continue; }

			$mime = '';
			if ( function_exists( 'finfo_open' ) ) {
				$finfo = finfo_open( FILEINFO_MIME_TYPE );
				if ( $finfo !== false ) {
					$mime = (string) finfo_file( $finfo, $tmp );
					finfo_close( $finfo );
				}
			}
			if ( $mime === '' || ! in_array( $mime, self::ATTACH_ALLOWED_MIMES, true ) ) { continue; }

			$out[] = [ 'path' => $tmp, 'name' => $name, 'type' => $mime ];
		}
		return $out;
	}

	/**
	 * Construit un body multipart/form-data (RFC 7578) à partir des champs
	 * et fichiers. Utilisé par wp_remote_post() quand la demande transporte
	 * des pièces jointes - évite la dépendance directe à cURL.
	 *
	 * Nomme les fichiers `attachments[0]`, `attachments[1]`, ... pour que
	 * PHP reconstitue $_FILES['attachments'] côté serveur comme un input
	 * multi-file.
	 *
	 * @param array<string,string>                                        $fields
	 * @param array<int,array{path:string,name:string,type:string}>      $files
	 */
	private static function build_multipart_body( array $fields, array $files, string $boundary ) : string {
		$eol   = "\r\n";
		$dash  = '--';
		$body  = '';

		foreach ( $fields as $key => $value ) {
			$body .= $dash . $boundary . $eol;
			$body .= 'Content-Disposition: form-data; name="' . $key . '"' . $eol . $eol;
			$body .= (string) $value . $eol;
		}

		foreach ( $files as $idx => $f ) {
			// Lit le contenu du fichier temporaire (déjà validé par
			// collect_attachments()). Silencieux si la lecture échoue :
			// on skippe simplement ce fichier.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lecture d'un fichier local uploadé, wp_remote_get n'a pas de sens ici.
			$content = @file_get_contents( $f['path'] );
			if ( $content === false ) { continue; }

			$field    = 'attachments[' . $idx . ']';
			$filename = str_replace( '"', '', (string) $f['name'] );
			$type     = (string) $f['type'];

			$body .= $dash . $boundary . $eol;
			$body .= 'Content-Disposition: form-data; name="' . $field . '"; filename="' . $filename . '"' . $eol;
			$body .= 'Content-Type: ' . $type . $eol . $eol;
			$body .= $content . $eol;
		}

		$body .= $dash . $boundary . $dash . $eol;
		return $body;
	}
}
