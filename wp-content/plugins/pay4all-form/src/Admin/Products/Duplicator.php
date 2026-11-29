<?php
namespace Pay4All\Form\Admin\Products;

use Pay4All\Form\PostTypes;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Adds a "Dupliquer ce produit" row action on the p4all_product list
 * screen (wp-admin/edit.php?post_type=p4all_product). The action clones
 * the post itself, every custom post_meta key (prices, per-language
 * fields, variations, addons, stock flags...), the featured image ref
 * and every taxonomy term (categories + brands) so the copy is a fully
 * usable starting point. The copy is created as a DRAFT so the merchant
 * has to open it, tweak, and publish - this way an accidental click
 * doesn't add a live duplicate to their catalogue.
 */
final class Duplicator {

	private const ACTION = 'p4all_duplicate_product';

	public static function register() : void {
		add_filter( 'post_row_actions',                 [ self::class, 'inject_action' ], 10, 2 );
		add_action( 'admin_action_' . self::ACTION,     [ self::class, 'handle' ] );
		add_action( 'admin_notices',                    [ self::class, 'maybe_notice' ] );
	}

	/**
	 * Appends the "Dupliquer ce produit" link to the row actions shown
	 * on hover in the product list table.
	 *
	 * @param array<string,string> $actions
	 * @param \WP_Post             $post
	 * @return array<string,string>
	 */
	public static function inject_action( array $actions, \WP_Post $post ) : array {
		if ( $post->post_type !== PostTypes::PRODUCT ) { return $actions; }
		if ( ! current_user_can( 'edit_post', $post->ID ) ) { return $actions; }

		$url = wp_nonce_url(
			admin_url( 'admin.php?action=' . self::ACTION . '&post=' . (int) $post->ID ),
			self::ACTION . '_' . $post->ID
		);
		$actions['p4all_duplicate'] = sprintf(
			'<a href="%s" aria-label="%s">%s</a>',
			esc_url( $url ),
			esc_attr__( 'Duplicate this product', 'pay4all-form' ),
			esc_html__( 'Duplicate this product', 'pay4all-form' )
		);
		return $actions;
	}

	/**
	 * Handles the admin.php?action=p4all_duplicate_product request :
	 * verifies nonce + capability, clones the post + meta + taxonomies,
	 * and redirects to the new draft's edit screen.
	 */
	public static function handle() : void {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		if ( $post_id <= 0 ) { wp_die( esc_html__( 'Invalid product.', 'pay4all-form' ) ); }

		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::ACTION . '_' . $post_id ) ) {
			wp_die( esc_html__( 'Session expired. Please reload the product list and try again.', 'pay4all-form' ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to duplicate this product.', 'pay4all-form' ) );
		}

		$source = get_post( $post_id );
		if ( ! $source || $source->post_type !== PostTypes::PRODUCT ) {
			wp_die( esc_html__( 'Invalid product.', 'pay4all-form' ) );
		}

		$new_id = self::duplicate( $source );
		if ( is_wp_error( $new_id ) || $new_id <= 0 ) {
			wp_die( esc_html__( 'Could not duplicate the product. Please try again.', 'pay4all-form' ) );
		}

		wp_safe_redirect( add_query_arg(
			[ 'p4all_duplicated' => 1 ],
			get_edit_post_link( $new_id, 'redirect' )
		) );
		exit;
	}

	/**
	 * Clones the given product post + all its meta + taxonomies.
	 * Returns the new post ID, or a WP_Error / 0 on failure.
	 *
	 * @return int|\WP_Error
	 */
	private static function duplicate( \WP_Post $source ) {
		/* translators: %s = original product title */
		$new_title = sprintf( __( '%s (copy)', 'pay4all-form' ), $source->post_title );

		$new_id = wp_insert_post( [
			'post_type'      => PostTypes::PRODUCT,
			// Always create as draft - safer than replicating a "publish"
			// status, and matches the WordPress core behaviour of
			// duplicated-then-tweaked posts.
			'post_status'    => 'draft',
			'post_author'    => get_current_user_id() ?: (int) $source->post_author,
			'post_title'     => $new_title,
			'post_content'   => $source->post_content,
			'post_excerpt'   => $source->post_excerpt,
			'post_parent'    => $source->post_parent,
			'menu_order'     => $source->menu_order,
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
		], true );

		if ( is_wp_error( $new_id ) || (int) $new_id <= 0 ) { return $new_id; }

		// Copy every custom post_meta key. get_post_meta( $id, '', false )
		// returns a map key -> array of raw (serialized) values. We loop
		// and re-store through add_post_meta which handles unserialization
		// + slash-safety internally.
		$all_meta = get_post_meta( $source->ID );
		if ( is_array( $all_meta ) ) {
			foreach ( $all_meta as $meta_key => $values ) {
				// Skip WordPress-owned bookkeeping meta that must NOT be
				// carried over (edit locks, autosave pointers, revisions
				// - the new post has its own history).
				if ( in_array( $meta_key, [ '_edit_lock', '_edit_last', '_wp_desired_post_slug' ], true ) ) {
					continue;
				}
				if ( ! is_array( $values ) ) { continue; }
				foreach ( $values as $raw ) {
					$value = maybe_unserialize( $raw );
					// wp_slash re-adds the slashes WP will strip inside
					// add_post_meta, so serialized arrays / JSON strings
					// survive the round-trip intact.
					add_post_meta( (int) $new_id, (string) $meta_key, wp_slash( $value ) );
				}
			}
		}

		// Copy every taxonomy the merchant may have registered against
		// the product post type (categories, brands, tags...). Using the
		// post type's registered taxonomies list keeps this generic - a
		// new taxonomy plugged in later is picked up automatically.
		$taxonomies = get_object_taxonomies( PostTypes::PRODUCT, 'names' );
		foreach ( $taxonomies as $taxonomy ) {
			$term_ids = wp_get_object_terms( $source->ID, $taxonomy, [ 'fields' => 'ids' ] );
			if ( is_wp_error( $term_ids ) || empty( $term_ids ) ) { continue; }
			wp_set_object_terms( (int) $new_id, array_map( 'intval', $term_ids ), $taxonomy );
		}

		return (int) $new_id;
	}

	/**
	 * Success flash after a duplication. Fires on every admin page but
	 * only prints when the ?p4all_duplicated=1 query arg is present on
	 * the edit-post screen we just redirected to.
	 */
	public static function maybe_notice() : void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only flash flag from our own redirect, no state change or write.
		if ( empty( $_GET['p4all_duplicated'] ) ) { return; }
		if ( (int) $_GET['p4all_duplicated'] !== 1 ) { return; }
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->post_type !== PostTypes::PRODUCT ) { return; }
		?>
		<div class="notice notice-success is-dismissible">
			<p><?php esc_html_e( 'Product duplicated. This is a draft copy - review, tweak and publish it.', 'pay4all-form' ); ?></p>
		</div>
		<?php
	}
}
