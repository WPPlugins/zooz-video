<?php
/**
 * Builds the product payload that is sent to ZooZ.
 *
 * @package Zooz_Video
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns one WooCommerce product into the JSON structure ZooZ expects.
 */
class Zooz_Video_Payload {

	const MAX_IMAGES      = 12;
	const MAX_DESCRIPTION = 20000;

	/**
	 * Build the payload for one product.
	 *
	 * @param WC_Product $product The product.
	 * @return array|WP_Error Payload array, or an error with a translated message.
	 */
	public static function from_product( $product ) {
		$site_url = rtrim( (string) home_url(), '/' );
		if ( 0 !== stripos( $site_url, 'https://' ) ) {
			return new WP_Error(
				'zooz_video_site_not_https',
				__( 'Your site address does not start with https://. ZooZ accepts products only from sites served over https.', 'zooz-video' )
			);
		}

		$name = self::plain( $product->get_name() );
		if ( '' === $name ) {
			return new WP_Error( 'zooz_video_no_name', __( 'The product has no name yet. Give it a name and try again.', 'zooz-video' ) );
		}

		$images = self::images( $product );
		if ( ! $images ) {
			return new WP_Error( 'zooz_video_no_image', __( 'The product has no image. Add a product image and try again.', 'zooz-video' ) );
		}

		list( $price, $price_from ) = self::price( $product );

		$permalink = (string) $product->get_permalink();
		$sku       = trim( (string) $product->get_sku() );
		$stock     = (string) $product->get_stock_status();

		return array(
			'platform'      => 'woocommerce',
			'pluginVersion' => defined( 'ZOOZ_VIDEO_VERSION' ) ? ZOOZ_VIDEO_VERSION : '',
			// The language of the person who clicked, for ZooZ's interface; site.locale stays the shop's language.
			'uiLocale'      => (string) get_user_locale(),
			'site'          => array(
				'url'      => $site_url,
				'name'     => self::plain( get_bloginfo( 'name' ) ),
				'locale'   => (string) get_locale(),
				'currency' => (string) get_woocommerce_currency(),
			),
			'product'       => array(
				'id'               => (string) $product->get_id(),
				'name'             => $name,
				'shortDescription' => self::clean_text( $product->get_short_description() ),
				'description'      => self::clean_text( $product->get_description() ),
				'price'            => $price,
				'priceFrom'        => $price_from,
				'permalink'        => 0 === stripos( $permalink, 'https://' ) ? $permalink : null,
				'published'        => 'publish' === $product->get_status(),
				'sku'              => '' !== $sku ? $sku : null,
				'category'         => self::category( $product ),
				'stockStatus'      => '' !== $stock ? $stock : null,
				'images'           => $images,
			),
		);
	}

	/**
	 * Text without tags and with HTML entities decoded (names are stored encoded).
	 *
	 * @param string $text Text that may contain markup or entities.
	 * @return string
	 */
	private static function plain( $text ) {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * Plain text without tags and shortcodes, cut to the size ZooZ accepts.
	 *
	 * @param string $html Description markup.
	 * @return string
	 */
	private static function clean_text( $html ) {
		$text = strip_shortcodes( (string) $html );
		// strip_shortcodes() removes only registered shortcodes; drop the tags of the others too, keeping their content.
		$text = preg_replace( '/\[\/?[a-zA-Z][\w-]*(?:\s[^\]]*)?\/?\]/', '', $text );
		$text = null === $text ? '' : $text;
		// A line break where a block ends, so paragraphs and list items do not run together once the tags are gone.
		$text = (string) preg_replace( '~<br\s*/?>|</(?:p|li|div|h[1-6]|tr|blockquote|dt|dd)\s*>~i', "\n", $text );
		$text = self::plain( $text );
		$text = (string) preg_replace( '~[ \t]*\R\s*~u', "\n", $text );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::MAX_DESCRIPTION ) : substr( $text, 0, self::MAX_DESCRIPTION );
	}

	/**
	 * The price shoppers see (with tax when the shop shows prices with tax) and whether it is a "from" price.
	 *
	 * @param WC_Product $product The product.
	 * @return array Two items: price string or null, and the priceFrom flag.
	 */
	private static function price( $product ) {
		$from = false;
		if ( $product->is_type( 'variable' ) ) {
			$min   = self::decimal( $product->get_variation_price( 'min', true ) );
			$max   = self::decimal( $product->get_variation_price( 'max', true ) );
			$price = $min;
			$from  = '' !== $min && '' !== $max && (float) $min !== (float) $max;
		} else {
			$price = '' === (string) $product->get_price() ? '' : self::decimal( wc_get_price_to_display( $product ) );
		}
		if ( ! preg_match( '/^\d+(\.\d+)?$/', $price ) ) {
			return array( null, false );
		}
		return array( $price, $from );
	}

	/**
	 * A price rounded to the shop's decimals, without trailing zeros; no price (false, '' or null) stays empty.
	 *
	 * @param mixed $price Price as WooCommerce returns it.
	 * @return string
	 */
	private static function decimal( $price ) {
		if ( ! is_numeric( $price ) ) {
			return '';
		}
		return (string) wc_format_decimal( $price, wc_get_price_decimals(), true );
	}

	/**
	 * Name of the first product category.
	 *
	 * @param WC_Product $product The product.
	 * @return string|null
	 */
	private static function category( $product ) {
		$terms = get_the_terms( $product->get_id(), 'product_cat' );
		if ( ! is_array( $terms ) || ! $terms ) {
			return null;
		}
		$first = reset( $terms );
		$name  = isset( $first->name ) ? trim( wp_strip_all_tags( (string) $first->name ) ) : '';
		return '' !== $name ? $name : null;
	}

	/**
	 * Image URLs: featured image first, then the gallery. Only https addresses
	 * that resolve, without the WooCommerce placeholder and duplicates.
	 *
	 * @param WC_Product $product The product.
	 * @return string[]
	 */
	private static function images( $product ) {
		$ids = array_merge( array( $product->get_image_id() ), (array) $product->get_gallery_image_ids() );

		$placeholder = function_exists( 'wc_placeholder_img_src' ) ? (string) wc_placeholder_img_src( 'full' ) : '';
		$urls        = array();
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( $id <= 0 ) {
				continue;
			}
			$url = wp_get_attachment_image_url( $id, 'full' );
			if ( ! is_string( $url ) || 0 !== stripos( $url, 'https://' ) || $url === $placeholder ) {
				continue;
			}
			$urls[ $url ] = true;
		}
		return array_slice( array_keys( $urls ), 0, self::MAX_IMAGES );
	}
}
