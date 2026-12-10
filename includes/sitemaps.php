<?php
defined( 'ABSPATH' ) || exit;

/** Local XML sitemaps with Yoast-compatible public URLs. */
final class NUPSG_Sitemaps {
    const GENERATION = 'nupsg_sitemap_generation';

    public static function boot() {
        add_action( 'template_redirect', array( __CLASS__, 'serve' ), -10 );
        add_filter( 'wp_sitemaps_enabled', static function ( $enabled ) { return NUPSG_Settings::competitor() ? $enabled : false; }, 20 );
        add_filter( 'robots_txt', array( __CLASS__, 'robots' ), 20, 2 );
        add_action( 'save_post', array( __CLASS__, 'invalidate' ), 40 );
        add_action( 'deleted_post', array( __CLASS__, 'invalidate' ) );
        add_action( 'set_object_terms', array( __CLASS__, 'invalidate' ) );
        add_action( 'edited_term', array( __CLASS__, 'invalidate' ) );
        add_action( 'delete_term', array( __CLASS__, 'invalidate' ) );
        foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
            add_action( $hook, static function ( $meta_id, $post_id, $key ) {
                if ( in_array( $key, array( '_nupsg_noindex', '_nupsg_canonical', '_yoast_wpseo_meta-robots-noindex', '_yoast_wpseo_canonical', '_thumbnail_id', '_wp_attached_file', '_wp_attachment_metadata' ), true ) ) { self::invalidate(); }
            }, 10, 3 );
        }
        add_action( 'updated_option', static function ( $name ) {
            if ( in_array( $name, array( 'home', 'siteurl', 'permalink_structure', 'blog_public', 'show_on_front', 'page_on_front', 'page_for_posts', 'category_base' ), true ) ) { self::invalidate(); }
        } );
    }

    public static function invalidate() {
        // Old cache generations expire naturally; they can never be reused after
        // an edit, even if a concurrent request finishes building the old one.
        update_option( self::GENERATION, wp_generate_uuid4(), false );
    }

    public static function enabled() {
        return ! NUPSG_Settings::competitor() && (bool) get_option( 'blog_public' );
    }

    public static function types() {
        return array_values( array_filter( NUPSG_Settings::post_types(), static function ( $type ) {
            $object = get_post_type_object( $type );
            return $object && is_post_type_viewable( $object ) && 'attachment' !== $type;
        } ) );
    }

    public static function limit() {
        return max( 1, min( 1000, (int) apply_filters( 'nupsg_sitemap_entries_per_page', 1000 ) ) );
    }

    public static function url( $type = 'index', $page = 1 ) {
        if ( ! get_option( 'permalink_structure' ) ) {
            return add_query_arg( array( 'nupsg_sitemap' => $type, 'nupsg_page' => $page ), home_url( '/' ) );
        }
        return home_url( 'index' === $type ? '/sitemap_index.xml' : '/' . $type . '-sitemap' . ( $page > 1 ? $page : '' ) . '.xml' );
    }

    public static function robots( $text, $public ) {
        if ( ! self::enabled() || ! $public ) { return $text; }
        $text = preg_replace( '~^Sitemap:\s*' . preg_quote( home_url( '/wp-sitemap.xml' ), '~' ) . '\s*$~mi', '', $text );
        $line = 'Sitemap: ' . self::url();
        return false === strpos( $text, $line ) ? rtrim( $text ) . "\n\n" . $line . "\n" : $text;
    }

    private static function date( $gmt ) {
        return $gmt && '0000-00-00 00:00:00' !== $gmt && false !== strtotime( $gmt . ' UTC' ) ? gmdate( 'c', strtotime( $gmt . ' UTC' ) ) : '';
    }

    /** Build compact page caches with bounded SQL reads, without article bodies. */
    public static function manifest() {
        if ( ! self::enabled() ) { return array(); }
        $types = self::types();
        $key = 'nupsg_sm_' . md5( serialize( array( get_option( self::GENERATION, '1' ), home_url(), get_locale(), $types, self::limit() ) ) );
        $cached = get_transient( $key );
        if ( is_array( $cached ) ) { return $cached; }
        global $wpdb;
        $query = new WP_Query();
        $query->set( 'nupsg_indexable', true );
        $indexable = NUPSG_Frontend::indexable_where( '', $query );
        $manifest = array();
        foreach ( $types as $type ) {
            $cursor = 0; $page = 1; $entries = array();
            if ( 'post' === $type && 'posts' === get_option( 'show_on_front' ) ) {
                $entries[] = array( 'id' => 0, 'loc' => home_url( '/' ), 'lastmod' => '' );
                if ( count( $entries ) >= self::limit() ) { self::store_page( $manifest, $key, $type, $page++, $entries ); $entries = array(); }
            }
            do {
                $rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT ID, post_author, post_date, post_date_gmt, post_modified, post_modified_gmt, post_name, post_status, post_type, post_parent,
                    COALESCE((SELECT meta_value FROM {$wpdb->postmeta} c WHERE c.post_id={$wpdb->posts}.ID AND c.meta_key='_nupsg_canonical' ORDER BY meta_id ASC LIMIT 1),
                    (SELECT meta_value FROM {$wpdb->postmeta} y WHERE y.post_id={$wpdb->posts}.ID AND y.meta_key='_yoast_wpseo_canonical' ORDER BY meta_id ASC LIMIT 1), '') AS nupsg_canonical
                    FROM {$wpdb->posts} WHERE post_type=%s AND post_status='publish' AND post_password='' AND ID>%d $indexable ORDER BY ID ASC LIMIT 500", $type, $cursor
                ) );
                if ( $wpdb->last_error ) { return new WP_Error( 'sitemap_database', 'Sitemap temporarily unavailable.' ); }
                foreach ( $rows as $row ) {
                    $cursor = (int) $row->ID;
                    $url = get_permalink( new WP_Post( $row ) );
                    $canonical = esc_url_raw( $row->nupsg_canonical );
                    if ( ! $url || ( $canonical && untrailingslashit( $canonical ) !== untrailingslashit( $url ) ) ) { continue; }
                    $entries[] = array( 'id' => $cursor, 'loc' => $url, 'lastmod' => self::date( $row->post_modified_gmt ?: $row->post_date_gmt ) );
                    if ( count( $entries ) >= self::limit() ) {
                        self::store_page( $manifest, $key, $type, $page++, $entries );
                        $entries = array();
                    }
                }
            } while ( count( $rows ) === 500 );
            if ( $entries ) { self::store_page( $manifest, $key, $type, $page, $entries ); }
        }
        set_transient( $key, $manifest, 10 * MINUTE_IN_SECONDS );
        return $manifest;
    }

    private static function store_page( &$manifest, $key, $type, $page, $entries ) {
        $cache = $key . '_' . $type . '_' . $page;
        set_transient( $cache, $entries, 15 * MINUTE_IN_SECONDS );
        $manifest[ $type ][ $page ] = array( 'cache' => $cache, 'loc' => self::url( $type, $page ), 'lastmod' => max( array_column( $entries, 'lastmod' ) ) );
    }

    private static function xml( $text ) {
        return htmlspecialchars( $text, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
    }

    public static function document( $type = 'index', $page = 1, $retry = true ) {
        if ( ! self::enabled() || $page < 1 ) { return new WP_Error( 'sitemap_missing', 'Sitemap not found.' ); }
        $manifest = self::manifest();
        if ( is_wp_error( $manifest ) ) { return $manifest; }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        if ( 'index' === $type ) {
            $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
            foreach ( $manifest as $pages ) {
                foreach ( $pages as $entry ) {
                    $xml .= '<sitemap><loc>' . self::xml( $entry['loc'] ) . '</loc>' . ( $entry['lastmod'] ? '<lastmod>' . self::xml( $entry['lastmod'] ) . '</lastmod>' : '' ) . "</sitemap>\n";
                }
            }
            return $xml . '</sitemapindex>';
        }
        if ( ! isset( $manifest[ $type ][ $page ] ) ) { return new WP_Error( 'sitemap_missing', 'Sitemap not found.' ); }
        $entries = get_transient( $manifest[ $type ][ $page ]['cache'] );
        if ( ! is_array( $entries ) ) {
            if ( ! $retry ) { return new WP_Error( 'sitemap_database', 'Sitemap temporarily unavailable.' ); }
            self::invalidate();
            return self::document( $type, $page, false );
        }
        $ids = array_filter( array_column( $entries, 'id' ) );
        _prime_post_caches( $ids, false, true );
        $images = array();
        foreach ( $ids as $id ) { $images[] = (int) get_post_thumbnail_id( $id ); }
        _prime_post_caches( array_unique( array_filter( $images ) ), false, true );
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
        foreach ( $entries as $entry ) {
            $image = '';
            if ( $entry['id'] ) {
                $post = get_post( $entry['id'] );
                // Recheck privacy at delivery time, including in-flight edits.
                if ( ! $post || $post->post_type !== $type || ! is_post_publicly_viewable( $post ) || $post->post_password || NUPSG_Meta::get( $post->ID, 'noindex' ) ) { continue; }
                $url = get_permalink( $post );
                $canonical = NUPSG_Meta::get( $post->ID, 'canonical' );
                if ( $canonical && untrailingslashit( $canonical ) !== untrailingslashit( $url ) ) { continue; }
                $entry['loc'] = $url;
                $entry['lastmod'] = self::date( $post->post_modified_gmt );
                $image = get_the_post_thumbnail_url( $post, 'full' );
            }
            $xml .= '<url><loc>' . self::xml( $entry['loc'] ) . '</loc>';
            if ( $entry['lastmod'] ) { $xml .= '<lastmod>' . self::xml( $entry['lastmod'] ) . '</lastmod>'; }
            if ( $image ) { $xml .= '<image:image><image:loc>' . self::xml( $image ) . '</image:loc></image:image>'; }
            $xml .= "</url>\n";
        }
        return $xml . '</urlset>';
    }

    /** Parse only our exact endpoints, relative to this site's home path. */
    public static function route( $uri ) {
        $path = wp_parse_url( $uri, PHP_URL_PATH );
        $base = trailingslashit( wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/' );
        if ( ! is_string( $path ) || 0 !== strpos( $path, $base ) ) { return null; }
        $path = substr( $path, strlen( $base ) );
        if ( in_array( $path, array( 'sitemap.xml', 'wp-sitemap.xml' ), true ) ) { return array( 'redirect' => self::url() ); }
        if ( 'sitemap_index.xml' === $path ) { return array( 'type' => 'index', 'page' => 1 ); }
        if ( preg_match( '/^([a-z0-9_-]+)-sitemap([1-9][0-9]{0,5})?\.xml$/D', $path, $match ) ) {
            return array( 'type' => $match[1], 'page' => isset( $match[2] ) ? (int) $match[2] : 1 );
        }
        return null;
    }

    public static function serve() {
        if ( NUPSG_Settings::competitor() ) { return; }
        $route = self::route( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) );
        if ( isset( $_GET['nupsg_sitemap'] ) && is_string( $_GET['nupsg_sitemap'] ) ) {
            $page = $_GET['nupsg_page'] ?? '1';
            $route = array( 'type' => sanitize_key( wp_unslash( $_GET['nupsg_sitemap'] ) ), 'page' => is_scalar( $page ) && preg_match( '/^[1-9][0-9]{0,5}$/D', (string) $page ) ? (int) $page : 0 );
        }
        if ( null === $route ) { return; }
        if ( self::enabled() && isset( $route['redirect'] ) ) { wp_safe_redirect( $route['redirect'], 301, 'SEO + GEO' ); exit; }
        $xml = self::document( $route['type'] ?? 'index', $route['page'] ?? 1 );
        nocache_headers();
        header( 'X-Robots-Tag: noindex, follow', true );
        if ( is_wp_error( $xml ) ) {
            status_header( 'sitemap_missing' === $xml->get_error_code() ? 404 : 503 );
            header( 'Content-Type: text/plain; charset=UTF-8' );
            echo $xml->get_error_message();
        } else {
            status_header( 200 );
            header( 'Content-Type: application/xml; charset=UTF-8' );
            echo $xml; // Escaped XML; no theme rendering or browser cookies required.
        }
        exit;
    }
}
