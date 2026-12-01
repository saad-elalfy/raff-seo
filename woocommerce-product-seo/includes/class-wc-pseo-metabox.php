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
		add_action( 'admin_print_footer_scripts', array( __CLASS__, 'print_scripts' ) );
	}

	/**
	 * Register the metabox on the product editor.
	 *
	 * @return void
	 */
	public static function add_meta_box() {
		if ( ! current_user_can( WC_PSEO_Capabilities::EDIT_PRODUCT ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}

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
		$keyword   = WC_PSEO_Analysis::get_focus_keyword( $post->ID );
		$analysis  = WC_PSEO_Analysis::analyze( $post->ID );
		$links     = WC_PSEO_Links::get_suggestions( $post->ID, 6 );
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
					<?php if ( WC_PSEO_AI::enabled() ) : ?>
						<p><button type="button" class="button wc-pseo-ai" data-field="title"><?php esc_html_e( 'Generate with AI', 'woocommerce-product-seo' ); ?></button></p>
						<div class="wc-pseo-ai-preview" data-field="title"></div>
					<?php endif; ?>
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
					<?php if ( WC_PSEO_AI::enabled() ) : ?>
						<p><button type="button" class="button wc-pseo-ai" data-field="description"><?php esc_html_e( 'Generate with AI', 'woocommerce-product-seo' ); ?></button></p>
						<div class="wc-pseo-ai-preview" data-field="description"></div>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="wc_pseo_focus_keyword"><?php esc_html_e( 'Focus keyword', 'woocommerce-product-seo' ); ?></label>
				</th>
				<td>
					<input type="text" class="regular-text" id="wc_pseo_focus_keyword" name="wc_pseo_focus_keyword"
						value="<?php echo esc_attr( $keyword ); ?>" />
					<p class="description"><?php esc_html_e( 'Used only for the read-only analysis below. It never changes the product.', 'woocommerce-product-seo' ); ?></p>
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

		<div class="wc-pseo-analysis" id="wc-pseo-analysis" data-post="<?php echo esc_attr( $post->ID ); ?>">
			<h3><?php echo esc_html( WC_PSEO_Analysis::t( 'score' ) ); ?>: <span class="wc-pseo-score"><?php echo esc_html( $analysis['score'] ); ?>/100</span></h3>
			<p class="description"><?php echo esc_html( WC_PSEO_Analysis::t( 'no_rewrite' ) ); ?></p>
			<?php self::render_checks( $analysis ); ?>
			<p><button type="button" class="button" id="wc-pseo-reanalyze"><?php echo esc_html( WC_PSEO_Analysis::t( 'refresh' ) ); ?></button></p>
		</div>

		<div class="wc-pseo-links" id="wc-pseo-links" data-post="<?php echo esc_attr( $post->ID ); ?>">
			<h3><?php esc_html_e( 'Internal link suggestions', 'woocommerce-product-seo' ); ?></h3>
			<p class="description"><?php esc_html_e( 'Published, indexable content that shares categories, tags or topics. Nothing is inserted until you click Insert.', 'woocommerce-product-seo' ); ?></p>
			<?php if ( empty( $links ) ) : ?>
				<p><?php esc_html_e( 'No relevant published content was found yet.', 'woocommerce-product-seo' ); ?></p>
			<?php else : ?>
				<ul class="wc-pseo-link-list">
					<?php foreach ( $links as $link ) : ?>
						<li>
							<strong><?php echo esc_html( $link['title'] ); ?></strong>
							<span class="description"> — <?php echo esc_html( $link['reason']['label'] ); ?></span>
							<button type="button" class="button button-small wc-pseo-insert-link" data-target="<?php echo esc_attr( $link['id'] ); ?>" data-type="<?php echo esc_attr( $link['type'] ); ?>"><?php esc_html_e( 'Insert link', 'woocommerce-product-seo' ); ?></button>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<div class="wc-pseo-link-notice" role="status"></div>
		</div>
		<?php
	}

	/**
	 * Render the analysis check list.
	 *
	 * @param array $analysis Analysis result.
	 * @return void
	 */
	private static function render_checks( $analysis ) {
		if ( empty( $analysis['checks'] ) ) {
			return;
		}

		echo '<ul class="wc-pseo-checks">';

		foreach ( $analysis['checks'] as $check ) {
			$sample = is_array( $check['sample'] ) ? wp_json_encode( $check['sample'] ) : (string) $check['sample'];
			echo '<li class="wc-pseo-check wc-pseo-check-' . esc_attr( $check['status'] ) . '">';
			echo '<strong>' . esc_html( $check['label'] ) . ':</strong> ' . esc_html( $check['message'] );
			if ( '' !== trim( $sample ) ) {
				echo '<br><span class="description">' . esc_html( WC_PSEO_Analysis::t( 'content_analyzed' ) ) . ': <code>' . esc_html( WC_PSEO_Analysis::excerpt( $sample, 160 ) ) . '</code></span>';
			}
			echo '</li>';
		}

		echo '</ul>';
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

		if ( ! WC_PSEO_Capabilities::can_edit_product( $post_id ) ) {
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

		if ( isset( $_POST['wc_pseo_focus_keyword'] ) ) {
			self::save_field( $post_id, WC_PSEO_Replacer::META_FOCUS_KEYWORD, $_POST['wc_pseo_focus_keyword'], 'sanitize_text_field' );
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
	 * Inline editor helpers for the analysis and link panels.
	 *
	 * The screen has no build step, so the small amount of JavaScript is
	 * shipped inline and only on the product editor.
	 *
	 * @return void
	 */
	public static function print_scripts() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || WC_PSEO_Replacer::POST_TYPE !== $screen->post_type || ! in_array( $screen->base, array( 'post', 'post-new' ), true ) ) {
			return;
		}

		if ( ! current_user_can( WC_PSEO_Capabilities::EDIT_PRODUCT ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$config = array(
			'root'  => esc_url_raw( rest_url( WC_PSEO_Analysis::REST_NAMESPACE . '/' ) ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
			'post'  => get_the_ID(),
		);
		?>
		<script>
		( function () {
			var config = <?php echo wp_json_encode( $config ); ?>;
			var panel = document.getElementById( 'wc-pseo-analysis' );
			if ( ! panel || ! window.fetch ) { return; }

			function request( path, body ) {
				return fetch( config.root + path, {
					method: 'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce },
					body: JSON.stringify( body || {} )
				} ).then( function ( response ) { return response.json(); } );
			}

			function text( value ) {
				var node = document.createElement( 'span' );
				node.textContent = value === null || value === undefined ? '' : String( value );
				return node.innerHTML;
			}

			var button = document.getElementById( 'wc-pseo-reanalyze' );
			if ( button ) {
				button.addEventListener( 'click', function () {
					var title = document.getElementById( 'wc_pseo_title' );
					var desc = document.getElementById( 'wc_pseo_description' );
					var keyword = document.getElementById( 'wc_pseo_focus_keyword' );
					request( 'analysis/' + config.post, {
						title: title ? title.value : '',
						description: desc ? desc.value : '',
						focus_keyword: keyword ? keyword.value : ''
					} ).then( function ( data ) {
						var score = panel.querySelector( '.wc-pseo-score' );
						if ( score ) { score.textContent = data.score + '/100'; }
						var list = panel.querySelector( '.wc-pseo-checks' );
						if ( ! list || ! data.checks ) { return; }
						var html = '';
						data.checks.forEach( function ( check ) {
							var sample = typeof check.sample === 'object' ? JSON.stringify( check.sample ) : check.sample;
							html += '<li class="wc-pseo-check wc-pseo-check-' + text( check.status ) + '"><strong>' + text( check.label ) + ':</strong> ' + text( check.message ) + ( sample ? '<br><span class="description"><code>' + text( sample ).slice( 0, 200 ) + '</code></span>' : '' ) + '</li>';
						} );
						list.innerHTML = html;
					} );
				} );
			}

			Array.prototype.forEach.call( document.querySelectorAll( '.wc-pseo-ai' ), function ( aiButton ) {
				aiButton.addEventListener( 'click', function () {
					var field = aiButton.getAttribute( 'data-field' );
					var target = document.querySelector( '.wc-pseo-ai-preview[data-field="' + field + '"]' );
					aiButton.disabled = true;
					request( 'ai/generate', { post_id: config.post, field: field } ).then( function ( data ) {
						aiButton.disabled = false;
						if ( ! target ) { return; }
						var input = field === 'title' ? document.getElementById( 'wc_pseo_title' ) : document.getElementById( 'wc_pseo_description' );
						target.innerHTML = '<p class="description">' + text( data.notice || '' ) + '</p><p class="wc-pseo-preview-text"><code>' + text( data.preview || '' ) + '</code></p>';
						if ( data.preview && input ) {
							var use = document.createElement( 'button' );
							use.type = 'button';
							use.className = 'button button-small';
							use.textContent = 'Use this text';
							use.addEventListener( 'click', function () { input.value = data.preview; target.innerHTML = ''; } );
							target.appendChild( use );
						}
					} );
				} );
			} );

			Array.prototype.forEach.call( document.querySelectorAll( '.wc-pseo-insert-link' ), function ( linkButton ) {
				linkButton.addEventListener( 'click', function () {
					var notice = document.querySelector( '.wc-pseo-link-notice' );
					request( 'links/insert', { post_id: config.post, target_id: linkButton.getAttribute( 'data-target' ), target_type: linkButton.getAttribute( 'data-type' ) } ).then( function ( data ) {
						if ( ! notice ) { return; }
						if ( data.code ) {
							notice.textContent = data.message || 'The link could not be inserted.';
							return;
						}
						var editor = document.getElementById( 'content' );
						if ( editor && data.content ) { editor.value = data.content; }
						notice.textContent = 'Link inserted into the product description. ' + ( editor ? 'Save the product to keep it.' : 'Reload the editor to see the updated content.' );
						linkButton.disabled = true;
					} );
				} );
			} );
		} )();
		</script>
		<?php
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
