<?php
/**
 * Product editor fields and save handler.
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the SEO fields to the product editor.
 */
class WC_PSEO_Metabox {

	/**
	 * Nonce action.
	 *
	 * @var string
	 */
	const NONCE_ACTION = 'wc_pseo_save_meta';

	/**
	 * Nonce field name.
	 *
	 * @var string
	 */
	const NONCE_NAME = 'wc_pseo_meta_nonce';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'add_meta_boxes_product', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post_product', array( __CLASS__, 'save' ), 10, 2 );
	}

	/**
	 * Register the metabox on the product editor.
	 *
	 * @return void
	 */
	public static function add_meta_box() {
		add_meta_box(
			'wc_pseo_metabox',
			__( 'WooCommerce Product SEO', 'woocommerce-product-seo' ),
			array( __CLASS__, 'render' ),
			WC_PSEO_Replacer::POST_TYPE,
			'normal',
			'default'
		);
	}

	/**
	 * Render the two fields.
	 *
	 * @param WP_Post $post Product being edited.
	 * @return void
	 */
	public static function render( $post ) {
		$title     = (string) get_post_meta( $post->ID, WC_PSEO_Replacer::META_TITLE, true );
		$desc      = (string) get_post_meta( $post->ID, WC_PSEO_Replacer::META_DESC, true );
		$canonical = (string) get_post_meta( $post->ID, WC_PSEO_Replacer::META_CANONICAL, true );
		$noindex   = '1' === (string) get_post_meta( $post->ID, WC_PSEO_Replacer::META_NOINDEX, true );
		$nofollow  = '1' === (string) get_post_meta( $post->ID, WC_PSEO_Replacer::META_NOFOLLOW, true );
		$opts      = WC_PSEO_Replacer::get_settings();

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="wc_pseo_title"><?php esc_html_e( 'SEO title', 'woocommerce-product-seo' ); ?></label>
				</th>
				<td>
					<input type="text" class="large-text" id="wc_pseo_title" name="wc_pseo_title"
						value="<?php echo esc_attr( $title ); ?>"
						placeholder="<?php echo esc_attr( $opts['product_title_template'] ); ?>" />
					<p class="description">
						<?php esc_html_e( 'Leave empty to use the product title template. Variables: %title%, %sep%, %sitename%, %page%.', 'woocommerce-product-seo' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="wc_pseo_description"><?php esc_html_e( 'Meta description', 'woocommerce-product-seo' ); ?></label>
				</th>
				<td>
					<textarea class="large-text" rows="3" id="wc_pseo_description" name="wc_pseo_description"
						placeholder="<?php echo esc_attr( $opts['product_description_template'] ); ?>"><?php echo esc_textarea( $desc ); ?></textarea>
					<p class="description">
						<?php esc_html_e( 'Leave empty to use the product short description or template. A custom description is never truncated. Variable: %excerpt%.', 'woocommerce-product-seo' ); ?>
					</p>
				</td>
			</tr>
			<?php if ( WC_PSEO_Replacer::is_enabled( 'canonical_enabled' ) ) : ?>
				<tr>
					<th scope="row">
						<label for="wc_pseo_canonical"><?php esc_html_e( 'Canonical URL', 'woocommerce-product-seo' ); ?></label>
					</th>
					<td>
						<p class="description">
							<?php
							printf(
								/* translators: %s: product permalink. */
								esc_html__( 'Default: %s', 'woocommerce-product-seo' ),
								'<code>' . esc_html( (string) get_permalink( $post ) ) . '</code>'
							);
							?>
						</p>
						<input type="url" class="large-text" id="wc_pseo_canonical" name="wc_pseo_canonical"
							value="<?php echo esc_attr( $canonical ); ?>"
							placeholder="<?php echo esc_attr( (string) get_permalink( $post ) ); ?>" />
						<p class="description"><?php esc_html_e( 'Leave empty to use the product permalink. Only absolute http(s) URLs are saved.', 'woocommerce-product-seo' ); ?></p>
					</td>
				</tr>
			<?php endif; ?>
			<?php if ( WC_PSEO_Replacer::is_enabled( 'robots_enabled' ) ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Robots directives', 'woocommerce-product-seo' ); ?></th>
					<td>
						<input type="hidden" name="wc_pseo_robots_present" value="1" />
						<label for="wc_pseo_noindex">
							<input type="checkbox" id="wc_pseo_noindex" name="wc_pseo_noindex" value="1" <?php checked( $noindex ); ?> />
							<?php esc_html_e( 'Noindex this product', 'woocommerce-product-seo' ); ?>
						</label>
						<br />
						<label for="wc_pseo_nofollow">
							<input type="checkbox" id="wc_pseo_nofollow" name="wc_pseo_nofollow" value="1" <?php checked( $nofollow ); ?> />
							<?php esc_html_e( 'Nofollow this product', 'woocommerce-product-seo' ); ?>
						</label>
						<p class="description">
							<?php esc_html_e( 'Out-of-stock, hidden and password-protected defaults come from Settings > WooCommerce Product SEO. Directives are printed once through WordPress.', 'woocommerce-product-seo' ); ?>
						</p>
					</td>
				</tr>
			<?php endif; ?>
		</table>
		<?php
	}

	/**
	 * Save the submitted fields.
	 *
	 * Only this plugin's own metadata is touched, and an empty value deletes
	 * that field's row so the frontend falls back to its normal source.
	 *
	 * @param int     $post_id Product ID.
	 * @param WP_Post $post    Product object.
	 * @return void
	 */
	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) );

		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		if (
			( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
			|| wp_is_post_autosave( $post_id )
			|| wp_is_post_revision( $post_id )
		) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( ! $post instanceof WP_Post || WC_PSEO_Replacer::POST_TYPE !== $post->post_type ) {
			return;
		}

		if ( isset( $_POST['wc_pseo_title'] ) ) {
			self::save_field( $post_id, WC_PSEO_Replacer::META_TITLE, $_POST['wc_pseo_title'], 'sanitize_text_field' );
		}

		if ( isset( $_POST['wc_pseo_description'] ) ) {
			self::save_field( $post_id, WC_PSEO_Replacer::META_DESC, $_POST['wc_pseo_description'], 'sanitize_textarea_field' );
		}

		if ( isset( $_POST['wc_pseo_canonical'] ) ) {
			$canonical = is_scalar( $_POST['wc_pseo_canonical'] )
				? WC_PSEO_Canonical::sanitize_url( wp_unslash( (string) $_POST['wc_pseo_canonical'] ) )
				: '';

			self::save_meta( $post_id, WC_PSEO_Replacer::META_CANONICAL, $canonical );
		}

		// The hidden marker proves the robots fields were rendered, so an
		// unchecked box clears the stored directive.
		if ( isset( $_POST['wc_pseo_robots_present'] ) ) {
			self::save_meta( $post_id, WC_PSEO_Replacer::META_NOINDEX, isset( $_POST['wc_pseo_noindex'] ) ? '1' : '' );
			self::save_meta( $post_id, WC_PSEO_Replacer::META_NOFOLLOW, isset( $_POST['wc_pseo_nofollow'] ) ? '1' : '' );
		}
	}

	/**
	 * Store or delete one already-sanitized value.
	 *
	 * @param int    $post_id  Product ID.
	 * @param string $meta_key Plugin meta key.
	 * @param string $value    Sanitized value.
	 * @return void
	 */
	private static function save_meta( $post_id, $meta_key, $value ) {
		if ( '' === $value ) {
			delete_post_meta( $post_id, $meta_key );
			return;
		}

		update_post_meta( $post_id, $meta_key, $value );
	}

	/**
	 * Store or delete one field.
	 *
	 * @param int      $post_id      Product ID.
	 * @param string   $meta_key     Plugin meta key.
	 * @param mixed    $raw_value    Raw submitted value.
	 * @param callable $sanitize_cb  Sanitizer to apply.
	 * @return void
	 */
	private static function save_field( $post_id, $meta_key, $raw_value, $sanitize_cb ) {
		$value = is_scalar( $raw_value ) ? wp_unslash( (string) $raw_value ) : '';
		$value = call_user_func( $sanitize_cb, $value );
		$value = trim( (string) $value );

		if ( '' === $value ) {
			delete_post_meta( $post_id, $meta_key );
			return;
		}

		update_post_meta( $post_id, $meta_key, $value );
	}
}
