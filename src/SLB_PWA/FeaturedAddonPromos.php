<?php

namespace SLB_PWA;

/**
 * Builds Upcoming-tab promo slides from EDD store products tagged "featured" (download category).
 */
class FeaturedAddonPromos {

    private const CORE_PLUGIN_PRODUCT_ID = 23261;

    /**
     * Parent / generic EDD category slugs (same idea as views/admin/extensions.php).
     *
     * @var string[]
     */
    private static $parent_category_slugs = array(
        'add-ons',
        'featured',
        'focus-on',
        'subscription',
        'bundles',
        'growth',
        'bundle',
    );

    /** Categories of plans and bundles: never add-ons, even when also filed under "add-ons". */
    private const PLAN_CATEGORY_SLUGS = array( 'subscription', 'bundles', 'bundle' );

    /**
     * Plugin folders by product ID. The store omits the file list for products the license
     * does not cover, so the file-name lookup alone cannot tell that these are installed.
     */
    private const PLUGIN_FOLDERS = array(
        697772 => array( 'woocommerce-checkout' ),
        802993 => array( 'soap-notes', 'salon-booking-soap-notes' ),
        804307 => array( 'communicator' ),
        805259 => array( 'salon-booking-system-packages' ),
        817097 => array( 'sbs-walkin-totem' ),
    );

    private const MAX_DESCRIPTION_LENGTH = 160;

    /** Longer unbroken strings are encoded page-builder content, not words. */
    private const MAX_WORD_LENGTH = 40;

    /**
     * @return array<int, array<string, string>>|null Null when the store catalog is unavailable,
     *                                              an empty array when there is nothing to promote.
     */
    public static function get_slides() {
        if ( ! apply_filters( 'sln_pwa_featured_addon_promos_enabled', true ) ) {
            return array();
        }

        $products = self::get_edd_products();
        if ( empty( $products ) ) {
            return null;
        }

        return self::build_slides( $products );
    }

    /**
     * @param array<int, object> $products EDD store products.
     * @return array<int, array<string, string>> title, body and href, plus category, image and image_full when available.
     */
    public static function build_slides( array $products ) {
        $slides   = array();
        $limit    = (int) apply_filters( 'sln_pwa_featured_addon_promo_limit', 20 );
        $limit    = max( 1, min( 50, $limit ) );

        foreach ( $products as $product ) {
            if ( count( $slides ) >= $limit ) {
                break;
            }
            if ( ! is_object( $product ) || ! isset( $product->info ) || ! is_object( $product->info ) ) {
                continue;
            }

            $info = $product->info;

            if ( ! isset( $info->id ) || (int) $info->id === self::CORE_PLUGIN_PRODUCT_ID ) {
                continue;
            }

            if ( ! empty( $product->is_all_access_product ) ) {
                continue;
            }

            $cats = isset( $info->category ) && is_array( $info->category ) ? $info->category : array();
            if ( ! self::categories_include_featured( $cats ) ) {
                continue;
            }
            if ( ! self::is_addon( $cats ) ) {
                continue;
            }

            if ( self::is_installed( $product ) ) {
                continue;
            }

            $title = isset( $info->title ) ? self::clean_title( $info->title ) : '';
            if ( $title === '' ) {
                continue;
            }

            $href = isset( $info->permalink ) ? esc_url_raw( (string) $info->permalink ) : '';
            if ( $href === '' ) {
                continue;
            }

            // The store's short description is written for cards; the page content is only a fallback.
            $body = isset( $info->excerpt ) ? self::clean_description( $info->excerpt ) : '';
            if ( $body === '' && isset( $info->content ) ) {
                $body = self::clean_description( $info->content );
            }

            $slide = array(
                'title' => $title,
                'body'  => $body,
                'href'  => $href,
            );
            $category_label = self::get_display_category( $cats );
            if ( $category_label !== '' ) {
                $slide['category'] = $category_label;
            }
            $slides[] = array_merge( $slide, self::get_images( $info ) );
        }

        return apply_filters( 'sln_pwa_featured_addon_promos', $slides );
    }

    /**
     * @param array<int, object> $categories EDD category objects.
     */
    private static function categories_include_featured( array $categories ) {
        foreach ( $categories as $cat ) {
            $slug = isset( $cat->slug ) ? strtolower( (string) $cat->slug ) : '';
            if ( $slug === 'featured' ) {
                return true;
            }
        }
        return false;
    }

    /**
     * True for a product with a specific (non-generic) category, or one filed under
     * "add-ons" that is not a plan or bundle (e.g. SOAP Notes).
     *
     * @param array<int, object> $categories EDD category objects.
     */
    private static function is_addon( array $categories ) {
        $slugs = array();
        foreach ( $categories as $cat ) {
            if ( ! empty( $cat->slug ) ) {
                $slugs[] = strtolower( (string) $cat->slug );
            }
        }

        if ( array_diff( $slugs, self::$parent_category_slugs ) ) {
            return true;
        }

        return in_array( 'add-ons', $slugs, true ) && ! array_intersect( $slugs, self::PLAN_CATEGORY_SLUGS );
    }

    /**
     * Same lookup as the Extensions page (product ID, then file name), plus the known folders.
     *
     * @param object $product EDD product.
     */
    private static function is_installed( $product ) {
        if ( ! function_exists( 'get_plugins' ) ) {
            // The PWA is a front-end page: WordPress does not load this file there.
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        if ( ! class_exists( '\SLN_Action_Ajax_InstallPlugin' ) ) {
            return false;
        }

        $id     = (int) $product->info->id;
        $result = \SLN_Action_Ajax_InstallPlugin::get_plugin_by_product_id( $id );
        if ( $result['success'] ) {
            return true;
        }

        $names = isset( self::PLUGIN_FOLDERS[ $id ] ) ? self::PLUGIN_FOLDERS[ $id ] : array();
        foreach ( isset( $product->files ) ? (array) $product->files : array() as $file ) {
            if ( ! empty( $file->name ) ) {
                $names[] = (string) $file->name;
            }
        }

        foreach ( $names as $name ) {
            $result = \SLN_Action_Ajax_InstallPlugin::get_plugin( $name );
            if ( $result['success'] ) {
                return true;
            }
        }

        return false;
    }

    /**
     * The store banners can weigh several MB, so cards load WordPress's 768px copy first.
     * Not every image has one: the app then tries image_full, then shows an icon.
     *
     * @param object $info EDD product info.
     * @return array<string, string>
     */
    private static function get_images( $info ) {
        $full = isset( $info->thumbnail ) && is_string( $info->thumbnail )
            ? esc_url_raw( $info->thumbnail, array( 'https' ) )
            : '';
        if ( $full === '' ) {
            return array();
        }

        return array(
            'image'      => preg_replace( '/\.(png|jpe?g|webp)$/i', '-768x432.$1', $full ),
            'image_full' => $full,
        );
    }

    /**
     * Human-readable add-on category: first EDD term that is not a generic parent (same rules as Extensions card badge).
     *
     * @param array<int, object> $categories EDD category objects.
     */
    private static function get_display_category( array $categories ) {
        if ( empty( $categories ) ) {
            return '';
        }
        foreach ( $categories as $cat ) {
            $slug = isset( $cat->slug ) ? strtolower( (string) $cat->slug ) : '';
            $name = isset( $cat->name ) ? trim( (string) $cat->name ) : '';
            if ( $name === '' || in_array( $slug, self::$parent_category_slugs, true ) ) {
                continue;
            }
            $name = (string) preg_replace_callback(
                '/\b(sms|pos|ovh|api)\b/i',
                function ( $m ) {
                    return strtoupper( $m[0] );
                },
                ucwords( strtolower( $name ) )
            );
            return sanitize_text_field( $name );
        }
        return '';
    }

    /**
     * Every product name starts with the plugin name, which says nothing inside the app.
     */
    private static function clean_title( $title ) {
        // Decode before stripping, so encoded markup is removed too.
        $title = sanitize_text_field( html_entity_decode( (string) $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
        $short = preg_replace( '/^Salon Booking System(?:\s*[-–—:]\s*|\s+)/iu', '', $title );

        return is_string( $short ) && $short !== '' ? $short : $title;
    }

    private static function clean_description( $content ) {
        $content = wp_check_invalid_utf8( (string) $content, true );
        // Raw HTML/JS blocks hold encoded code: drop what is inside them, not only the tags.
        $content = preg_replace( '/\[(vc_raw_html|vc_raw_js)\b[^\]]*\].*?\[\/\1\]/is', ' ', $content );
        $content = preg_replace( '/\[\/?[\w\-]+[^\]]*\]/', ' ', (string) $content );
        // Decode before stripping, so encoded markup is removed too.
        $content = wp_strip_all_tags( html_entity_decode( (string) $content, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
        $content = preg_replace( '/\S{' . ( self::MAX_WORD_LENGTH + 1 ) . ',}/u', ' ', $content );
        $content = trim( (string) preg_replace( '/\s+/u', ' ', (string) $content ) );

        // WordPress provides mb_strlen() and mb_substr() when the PHP extension is missing.
        if ( mb_strlen( $content ) > self::MAX_DESCRIPTION_LENGTH ) {
            $content = rtrim( mb_substr( $content, 0, self::MAX_DESCRIPTION_LENGTH ) ) . '…';
        }

        return $content;
    }

    /**
     * @return array<int, object>
     */
    private static function get_edd_products() {
        global $sln_license;

        if ( isset( $sln_license ) ) {
            $products = $sln_license->getEddProducts();
            return is_array( $products ) ? $products : array();
        }

        if ( defined( 'SLN_ITEM_SLUG' ) && defined( 'SLN_API_KEY' ) && defined( 'SLN_API_TOKEN' ) && defined( 'SLN_STORE_URL' ) ) {
            $stored_license = get_option( SLN_ITEM_SLUG . '_license_key', '' );
            $cache_suffix   = class_exists( '\SLN_Update_Manager' )
                ? \SLN_Update_Manager::edd_products_catalog_cache_suffix( $stored_license )
                : ( is_string( $stored_license ) && trim( $stored_license ) !== '' ? substr( md5( trim( $stored_license ) ), 0, 16 ) : 'none' );
            $transient_key  = SLN_ITEM_SLUG . '_products_cache_' . $cache_suffix;
            $products       = get_transient( $transient_key );
            if ( false === $products ) {
                $api_params = array(
                    'key'    => SLN_API_KEY,
                    'token'  => SLN_API_TOKEN,
                    'number' => -1,
                );
                if ( is_string( $stored_license ) && trim( $stored_license ) !== '' ) {
                    $api_params['license'] = trim( $stored_license );
                }
                $url      = add_query_arg( $api_params, SLN_STORE_URL . '/edd-api/products' );
                $response = wp_remote_get( $url, array( 'timeout' => 15, 'sslverify' => false ) );
                if ( ! is_wp_error( $response ) ) {
                    $data     = json_decode( wp_remote_retrieve_body( $response ) );
                    $products = isset( $data->products ) ? $data->products : array();
                    if ( ! empty( $products ) ) {
                        set_transient( $transient_key, $products, HOUR_IN_SECONDS );
                    }
                } else {
                    $products = array();
                }
            }
            return is_array( $products ) ? $products : array();
        }

        return array();
    }
}
