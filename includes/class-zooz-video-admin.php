<?php
/**
 * Admin screens and the click handler.
 *
 * @package Zooz_Video
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Meta box, row action, settings page and the handler that sends one product.
 */
class Zooz_Video_Admin {

	const ACTION = 'zooz_video_create';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
		add_filter( 'get_user_option_meta-box-order_product', array( __CLASS__, 'box_after_gallery' ), 20 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_create' ) );
		add_action( 'admin_menu', array( __CLASS__, 'add_settings_page' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ZOOZ_VIDEO_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Link that creates the video for one product.
	 *
	 * @param int $product_id Product id.
	 * @return string Unescaped URL; escape on output.
	 */
	private static function create_url( $product_id ) {
		return add_query_arg(
			array(
				'action'   => self::ACTION,
				'product'  => (int) $product_id,
				'_wpnonce' => wp_create_nonce( self::ACTION . '_' . (int) $product_id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Puts the box right under the product gallery, unless the user has already arranged it themselves.
	 *
	 * WooCommerce keeps its own order of the side boxes on the product screen, and a box missing from
	 * that order lands at the very bottom of the column.
	 *
	 * @param mixed $order Saved box order of the product screen: column => comma-separated box ids.
	 * @return mixed
	 */
	public static function box_after_gallery( $order ) {
		if ( ! is_array( $order ) || empty( $order['side'] ) || ! is_string( $order['side'] ) ) {
			return $order;
		}
		foreach ( $order as $column ) {
			if ( is_string( $column ) && in_array( 'zooz-video', explode( ',', $column ), true ) ) {
				return $order;
			}
		}
		$side = explode( ',', $order['side'] );
		$at   = array_search( 'woocommerce-product-images', $side, true );
		if ( false === $at ) {
			return $order;
		}
		array_splice( $side, $at + 1, 0, 'zooz-video' );
		$order['side'] = implode( ',', $side );
		return $order;
	}

	/**
	 * Add the meta box under the product gallery.
	 */
	public static function add_meta_box() {
		add_meta_box(
			'zooz-video',
			esc_html__( 'ZooZ video', 'zooz-video' ),
			array( __CLASS__, 'render_meta_box' ),
			'product',
			'side',
			'high'
		);
	}

	/**
	 * Meta box body.
	 *
	 * @param WP_Post $post The product post.
	 */
	public static function render_meta_box( $post ) {
		$hint = '';
		if ( 'auto-draft' === $post->post_status ) {
			$hint = __( 'Save the product first, then create the video.', 'zooz-video' );
		} elseif ( 0 !== stripos( (string) home_url(), 'https://' ) ) {
			$hint = __( 'Your site address does not start with https://. ZooZ accepts products only from sites served over https.', 'zooz-video' );
		} else {
			$product = wc_get_product( $post->ID );
			if ( ! $product || ( ! $product->get_image_id() && ! $product->get_gallery_image_ids() ) ) {
				$hint = __( 'Add a product image to create a video.', 'zooz-video' );
			}
		}

		echo '<p>' . esc_html__( 'Make a short video ad from this product\'s photos and description.', 'zooz-video' ) . '</p>';
		if ( '' !== $hint ) {
			echo '<p><span class="button disabled" aria-disabled="true">' . esc_html__( 'Create video', 'zooz-video' ) . '</span></p>';
			echo '<p class="description">' . esc_html( $hint ) . '</p>';
			return;
		}
		echo '<p><a class="button button-primary" href="' . esc_url( self::create_url( $post->ID ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Create video', 'zooz-video' ) . '</a></p>';
		echo '<p class="description">' . esc_html__( 'Opens ZooZ in a new tab. The product is sent to zooz.cz only when you click.', 'zooz-video' ) . '</p>';
	}

	/**
	 * Add "Create video" to the row actions of the product list.
	 *
	 * @param array   $actions Row actions.
	 * @param WP_Post $post    The post of the row.
	 * @return array
	 */
	public static function row_action( $actions, $post ) {
		if ( 'product' === $post->post_type && 'auto-draft' !== $post->post_status && current_user_can( 'edit_product', $post->ID ) ) {
			$actions['zooz_video'] = '<a href="' . esc_url( self::create_url( $post->ID ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Create video', 'zooz-video' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * Handler for admin-post.php?action=zooz_video_create.
	 */
	public static function handle_create() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified below, the id is needed to build the nonce action.
		$product_id = isset( $_GET['product'] ) ? absint( $_GET['product'] ) : 0;
		$nonce      = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( ! $product_id || ! wp_verify_nonce( $nonce, self::ACTION . '_' . $product_id ) ) {
			self::fail( __( 'This link has expired. Open the product and click Create video again.', 'zooz-video' ), 403 );
		}
		if ( ! current_user_can( 'edit_product', $product_id ) ) {
			self::fail( __( 'You are not allowed to do this.', 'zooz-video' ), 403 );
		}
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			self::fail( __( 'The product was not found.', 'zooz-video' ), 404 );
		}
		$known_id = $product_id;

		$payload = Zooz_Video_Payload::from_product( $product );
		if ( is_wp_error( $payload ) ) {
			self::fail( $payload->get_error_message(), 400, $known_id );
		}
		if ( null === $payload['product']['price'] ) {
			self::fail( __( 'Set a price for this product in WooCommerce first.', 'zooz-video' ), 400, $known_id );
		}

		$response = wp_remote_post(
			ZOOZ_VIDEO_ENDPOINT,
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			)
		);
		if ( is_wp_error( $response ) ) {
			self::fail( __( 'Could not connect to ZooZ. Check your internet connection and try again in a moment.', 'zooz-video' ), 502, $known_id );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 === $code && is_array( $body ) && isset( $body['url'] ) && is_string( $body['url'] ) && self::is_zooz_url( $body['url'] ) ) {
			// The host is external and was checked above, so wp_safe_redirect() is not usable.
			wp_redirect( esc_url_raw( $body['url'] ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
			exit;
		}

		if ( 429 === $code ) {
			self::fail( __( 'ZooZ received too many requests from your site. Wait a while and try again.', 'zooz-video' ), 429, $known_id );
		}
		if ( 413 === $code ) {
			self::fail( __( 'The product is too large to send. Shorten its description or remove some images and try again.', 'zooz-video' ), 413, $known_id );
		}
		if ( 400 === $code ) {
			$detail = is_array( $body ) && isset( $body['error'] ) && is_string( $body['error'] ) ? sanitize_text_field( $body['error'] ) : '';
			$text   = __( 'ZooZ could not accept this product.', 'zooz-video' );
			if ( '' !== $detail ) {
				/* translators: %s: the reason reported by ZooZ */
				$text .= ' ' . sprintf( __( 'Reason: %s', 'zooz-video' ), $detail );
			}
			self::fail( $text, 400, $known_id );
		}
		self::fail( __( 'ZooZ is not available right now. Try again in a moment.', 'zooz-video' ), 502, $known_id );
	}

	/**
	 * Whether a returned address is a plain https address on the ZooZ host:
	 * no credentials, no backslash and no "@" anywhere in the raw string.
	 *
	 * @param string $url Address from the response.
	 * @return bool
	 */
	private static function is_zooz_url( $url ) {
		if ( false !== strpos( $url, '\\' ) || false !== strpos( $url, '@' ) ) {
			return false;
		}
		$target = wp_parse_url( $url );
		$known  = wp_parse_url( ZOOZ_VIDEO_ENDPOINT );
		return is_array( $target ) && is_array( $known )
			&& ! isset( $target['user'] ) && ! isset( $target['pass'] )
			&& isset( $target['scheme'], $target['host'], $known['host'] )
			&& 'https' === strtolower( $target['scheme'] )
			&& strtolower( $target['host'] ) === strtolower( $known['host'] );
	}

	/**
	 * Stop with a message and a link to the product (or the product list).
	 * The page is open in a new tab, so a browser "back" link would be dead.
	 *
	 * @param string $message    Translated message.
	 * @param int    $status     HTTP status.
	 * @param int    $product_id Product id when known, else 0.
	 */
	private static function fail( $message, $status, $product_id = 0 ) {
		$link = $product_id ? get_edit_post_link( (int) $product_id, 'raw' ) : '';
		if ( $link ) {
			$label = __( 'Back to the product', 'zooz-video' );
		} else {
			$link  = admin_url( 'edit.php?post_type=product' );
			$label = __( 'Back to the products', 'zooz-video' );
		}
		wp_die(
			'<p>' . esc_html( $message ) . '</p><p><a href="' . esc_url( $link ) . '">' . esc_html( $label ) . '</a></p><p>' . esc_html__( 'You can also close this tab.', 'zooz-video' ) . '</p>',
			esc_html__( 'ZooZ video', 'zooz-video' ),
			array( 'response' => (int) $status )
		);
	}

	/**
	 * Top-level menu item with the tutorial page.
	 */
	public static function add_settings_page() {
		add_menu_page(
			esc_html__( 'ZooZ video', 'zooz-video' ),
			esc_html__( 'ZooZ video', 'zooz-video' ),
			'edit_products',
			'zooz-video',
			array( __CLASS__, 'render_settings_page' ),
			'dashicons-video-alt3',
			56
		);
	}

	/**
	 * "How it works" link on the Plugins screen.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=zooz-video' ) ) . '">' . esc_html__( 'How it works', 'zooz-video' ) . '</a>' );
		return $links;
	}

	/**
	 * Tutorial page: how to make a video, what is sent and when. There are no options.
	 */
	public static function render_settings_page() {
		$fields = array(
			__( 'Site: address, name, language and currency.', 'zooz-video' ),
			__( 'The language of your WordPress account, so ZooZ opens in the same language.', 'zooz-video' ),
			__( 'Product: id, name, short description and description (plain text), price, whether the price is a "from" price, SKU, first category, stock status, whether it is published, and its address.', 'zooz-video' ),
			__( 'Images: addresses of the featured image and gallery (up to 12). ZooZ downloads them from your site.', 'zooz-video' ),
			__( 'Plugin version.', 'zooz-video' ),
		);
		$steps  = array(
			__( 'Open Products and choose a product.', 'zooz-video' ),
			__( 'Click Create video: in the "ZooZ video" box under the product gallery, or with the Create video link under the product name in the product list.', 'zooz-video' ),
			__( 'ZooZ opens in a new tab. Sign in or create an account; your product is already loaded. The first time, ZooZ asks you to confirm adding your shop.', 'zooz-video' ),
			__( 'Choose the style of the video and let ZooZ make it. Then download it or publish it to your social networks.', 'zooz-video' ),
		);
		$before = array(
			__( 'The product is saved, has at least one image and a price.', 'zooz-video' ),
			__( 'Your shop runs on https.', 'zooz-video' ),
			__( 'Prices are in CZK, EUR or USD.', 'zooz-video' ),
			__( 'ZooZ uses at most 5 photos: the main image first, then the gallery in order.', 'zooz-video' ),
			__( 'Unpublished products work too.', 'zooz-video' ),
		);
		$links  = array(
			'https://zooz.cz'         => __( 'ZooZ website', 'zooz-video' ),
			'https://zooz.cz/terms'   => __( 'Terms of service', 'zooz-video' ),
			'https://zooz.cz/privacy' => __( 'Privacy policy', 'zooz-video' ),
			'https://zooz.cz/help/woocommerce'    => __( 'Help', 'zooz-video' ),
		);

		echo '<div class="wrap"><h1>' . esc_html__( 'ZooZ video', 'zooz-video' ) . '</h1>';
		echo '<p>' . esc_html__( 'ZooZ makes short video ads from a product\'s photos and description.', 'zooz-video' ) . '</p>';

		echo '<div class="card"><h2 class="title">' . esc_html__( 'How to make a video', 'zooz-video' ) . '</h2><ol>';
		foreach ( $steps as $step ) {
			echo '<li>' . esc_html( $step ) . '</li>';
		}
		echo '</ol><p><a class="button button-primary" href="' . esc_url( admin_url( 'edit.php?post_type=product' ) ) . '">' . esc_html__( 'Go to products', 'zooz-video' ) . '</a></p></div>';

		echo '<div class="card"><h2 class="title">' . esc_html__( 'Before you start', 'zooz-video' ) . '</h2><ul class="ul-disc">';
		foreach ( $before as $item ) {
			echo '<li>' . esc_html( $item ) . '</li>';
		}
		echo '</ul></div>';

		echo '<div class="card"><h2 class="title">' . esc_html__( 'Sending a product again', 'zooz-video' ) . '</h2>';
		echo '<p>' . esc_html__( 'ZooZ updates the price, availability and link of the product. It replaces the name, description and photos only if you have not edited the product in ZooZ and have no video of it. ZooZ asks before updating.', 'zooz-video' ) . '</p></div>';

		echo '<div class="card"><h2 class="title">' . esc_html__( 'What is sent, and when', 'zooz-video' ) . '</h2>';
		echo '<p>' . esc_html__( 'Nothing is sent until you click Create video. Then one product is sent to zooz.cz and your browser opens ZooZ, where you sign in or sign up to continue. The plugin has no telemetry, loads no remote files and stores nothing in WordPress. It sends:', 'zooz-video' ) . '</p><ul class="ul-disc">';
		foreach ( $fields as $field ) {
			echo '<li>' . esc_html( $field ) . '</li>';
		}
		echo '</ul></div>';

		echo '<div class="card"><h2 class="title">' . esc_html__( 'Price', 'zooz-video' ) . '</h2>';
		echo '<p>' . esc_html__( 'The plugin is free. Videos are paid for with credits in your ZooZ account.', 'zooz-video' ) . '</p></div>';

		echo '<div class="card"><h2 class="title">' . esc_html__( 'Links', 'zooz-video' ) . '</h2><ul class="ul-disc">';
		foreach ( $links as $url => $label ) {
			echo '<li><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $label ) . '</a></li>';
		}
		echo '</ul></div></div>';
	}
}
