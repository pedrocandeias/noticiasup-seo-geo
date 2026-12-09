<?php
defined( 'ABSPATH' ) || exit;

final class NUPSG_Frontend {
    public static function boot() {
        add_filter( 'pre_get_document_title', array( __CLASS__, 'title' ), 20 );
        add_filter( 'wp_robots', array( __CLASS__, 'robots' ), 20 );
        add_action( 'wp', static function () {
            if ( ! NUPSG_Settings::competitor() && self::post() && ! is_preview() ) { remove_action( 'wp_head', 'rel_canonical' ); }
        } );
        add_action( 'wp_head', array( __CLASS__, 'head' ), 5 );
        add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'sitemap_query' ), 10, 2 );
        add_filter( 'posts_where', array( __CLASS__, 'indexable_where' ), 10, 2 );
        add_action( 'template_redirect', array( __CLASS__, 'llms' ), 0 );
        add_filter( 'the_content', array( __CLASS__, 'summary' ), 20 );
    }

    private static function post() {
        $post = is_singular() ? get_queried_object() : null;
        return $post instanceof WP_Post && in_array( $post->post_type, NUPSG_Settings::post_types(), true ) ? $post : null;
    }

    public static function expand_title( $template, $title, $excerpt = '' ) {
        $value = strtr( $template, array(
            '%%title%%' => $title, '%%sitename%%' => get_bloginfo( 'name' ),
            '%%sep%%' => NUPSG_Settings::get( 'separator' ), '%%excerpt%%' => $excerpt,
            '%%tagline%%' => get_bloginfo( 'description' ), '%%page%%' => '',
        ) );
        // Unsupported legacy Yoast variables must never leak into a title.
        return trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( preg_replace( '/%%[^%]+%%/', '', $value ) ) ) );
    }

    public static function plain_description( $text ) {
        $text = preg_replace( '/\s+/u', ' ', _nupsg_geo_text( _nupsg_geo_prepare_html( $text ) ) );
        return _nupsg_geo_strlen( $text ) > 160 ? rtrim( wp_html_excerpt( $text, 157, '' ) ) . '…' : $text;
    }

    public static function title( $existing ) {
        if ( NUPSG_Settings::competitor() || is_preview() ) { return $existing; }
        $post = self::post();
        if ( ! $post ) { return $existing; }
        $title = self::expand_title( NUPSG_Meta::get( $post->ID, 'title' ) ?: NUPSG_Settings::get( 'title_template' ), $post->post_title, post_password_required( $post ) ? '' : $post->post_excerpt );
        $page = max( (int) get_query_var( 'page' ), (int) get_query_var( 'paged' ) );
        return $page > 1 ? $title . ' ' . NUPSG_Settings::get( 'separator' ) . ' ' . $page : $title;
    }

    public static function robots( $robots ) {
        if ( NUPSG_Settings::competitor() ) { return $robots; }
        $post = self::post();
        if ( is_search() || is_404() || is_preview() || ( $post && ( NUPSG_Meta::get( $post->ID, 'noindex' ) || post_password_required( $post ) || ! is_post_publicly_viewable( $post ) ) ) ) {
            unset( $robots['index'] );
            $robots['noindex'] = true;
        }
        if ( $post && NUPSG_Meta::get( $post->ID, 'nofollow' ) ) {
            unset( $robots['follow'] );
            $robots['nofollow'] = true;
        }
        return $robots;
    }

    public static function data( $post ) {
        $id = $post->ID;
        $description = NUPSG_Meta::get( $id, 'description' ) ?: self::plain_description( $post->post_excerpt ?: $post->post_content );
        $canonical = NUPSG_Meta::get( $id, 'canonical' ) ?: wp_get_canonical_url( $id );
        return array(
            'title' => self::expand_title( NUPSG_Meta::get( $id, 'title' ) ?: NUPSG_Settings::get( 'title_template' ), $post->post_title, $post->post_excerpt ),
            'description' => $description,
            'canonical' => esc_url_raw( $canonical ),
            'social_title' => NUPSG_Meta::get( $id, 'social_title' ),
            'social_description' => NUPSG_Meta::get( $id, 'social_description' ),
            'image' => NUPSG_Meta::get( $id, 'social_image' ) ?: get_the_post_thumbnail_url( $id, 'full' ),
        );
    }

    private static function tag( $name, $value, $property = false ) {
        if ( '' !== (string) $value ) {
            printf( '<meta %s="%s" content="%s" />' . "\n", $property ? 'property' : 'name', esc_attr( $name ), esc_attr( $value ) );
        }
    }

    public static function head() {
        if ( NUPSG_Settings::competitor() || is_feed() || is_preview() || is_404() || is_search() ) { return; }
        $post = self::post();
        if ( $post && ( post_password_required( $post ) || ! is_post_publicly_viewable( $post ) ) ) { return; }
        if ( $post ) {
            $d = self::data( $post );
            printf( '<link rel="canonical" href="%s" />' . "\n", esc_url( $d['canonical'] ) );
            $d['title'] = self::title( $d['title'] );
        } elseif ( is_front_page() || is_home() ) {
            $d = array( 'title' => wp_get_document_title(), 'description' => NUPSG_Settings::get( 'description' ), 'canonical' => get_pagenum_link( max( 1, (int) get_query_var( 'paged' ) ) ), 'social_title' => '', 'social_description' => '', 'image' => NUPSG_Settings::get( 'logo' ) );
            printf( '<link rel="canonical" href="%s" />' . "\n", esc_url( $d['canonical'] ) );
        } else {
            return;
        }
        self::tag( 'description', $d['description'] );
        $og = $post ? NUPSG_Social::data( $post, 'facebook' ) : array( 'title' => $d['social_title'] ?: $d['title'], 'description' => $d['social_description'] ?: $d['description'], 'image' => $d['image'] );
        $x = $post ? NUPSG_Social::data( $post, 'x' ) : $og;
        foreach ( array(
            'og:type' => $post && 'page' !== $post->post_type ? 'article' : 'website',
            'og:title' => $og['title'],
            'og:description' => $og['description'],
            'og:url' => $d['canonical'], 'og:site_name' => get_bloginfo( 'name' ),
            'og:locale' => get_locale(), 'og:image' => $og['image'],
        ) as $name => $value ) { self::tag( $name, $value, true ); }
        self::tag( 'twitter:card', $x['image'] ? 'summary_large_image' : 'summary' );
        self::tag( 'twitter:title', $x['title'] );
        self::tag( 'twitter:description', $x['description'] );
        self::tag( 'twitter:image', $x['image'] );
        if ( $post ) {
            self::tag( 'article:published_time', get_post_time( 'c', true, $post ), true );
            self::tag( 'article:modified_time', get_post_modified_time( 'c', true, $post ), true );
        }
        if ( NUPSG_Settings::get( 'schema' ) ) {
            echo '<script type="application/ld+json">' . wp_json_encode( self::schema( $post, $d ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>' . "\n";
        }
    }

    public static function schema( $post, $d ) {
        $home = home_url( '/' );
        $organization = array( '@type' => 'Organization', '@id' => $home . '#organization', 'name' => NUPSG_Settings::get( 'organization' ), 'url' => $home );
        if ( NUPSG_Settings::get( 'logo' ) ) { $organization['logo'] = array( '@type' => 'ImageObject', 'url' => NUPSG_Settings::get( 'logo' ) ); }
        $graph = array( $organization, array( '@type' => 'WebSite', '@id' => $home . '#website', 'url' => $home, 'name' => get_bloginfo( 'name' ), 'publisher' => array( '@id' => $home . '#organization' ) ) );
        if ( $post ) {
            $type = NUPSG_Meta::get( $post->ID, 'schema_type' ) ?: ( 'page' === $post->post_type ? 'WebPage' : 'NewsArticle' );
            $page = array(
                '@type' => 'WebPage', '@id' => $d['canonical'] . '#webpage', 'url' => $d['canonical'],
                'name' => $d['title'], 'description' => $d['description'],
                'isPartOf' => array( '@id' => $home . '#website' ), 'inLanguage' => get_bloginfo( 'language' ),
                'breadcrumb' => array( '@id' => $d['canonical'] . '#breadcrumb' ),
            );
            $graph[] = $page;
            if ( 'WebPage' !== $type ) {
                $article = array(
                    '@type' => $type, '@id' => $d['canonical'] . '#article',
                    'mainEntityOfPage' => array( '@id' => $d['canonical'] . '#webpage' ),
                    'headline' => $post->post_title, 'description' => $d['description'],
                    'datePublished' => get_post_time( 'c', true, $post ), 'dateModified' => get_post_modified_time( 'c', true, $post ),
                    'author' => array( '@type' => 'Person', 'name' => get_the_author_meta( 'display_name', $post->post_author ), 'url' => get_author_posts_url( $post->post_author ) ),
                    'publisher' => array( '@id' => $home . '#organization' ),
                    'inLanguage' => get_bloginfo( 'language' ),
                );
                if ( $d['image'] ) { $article['image'] = array( $d['image'] ); }
                if ( NUPSG_Meta::get( $post->ID, 'keywords' ) ) { $article['keywords'] = NUPSG_Meta::get( $post->ID, 'keywords' ); }
                if ( NUPSG_Meta::get( $post->ID, 'summary' ) ) { $article['abstract'] = NUPSG_Meta::get( $post->ID, 'summary' ); }
                $graph[] = $article;
            }
            $graph[] = array( '@type' => 'BreadcrumbList', '@id' => $d['canonical'] . '#breadcrumb', 'itemListElement' => array(
                array( '@type' => 'ListItem', 'position' => 1, 'name' => get_bloginfo( 'name' ), 'item' => $home ),
                array( '@type' => 'ListItem', 'position' => 2, 'name' => $post->post_title, 'item' => $d['canonical'] ),
            ) );
        }
        return array( '@context' => 'https://schema.org', '@graph' => $graph );
    }

    public static function summary( $content ) {
        if ( ! is_singular() || ! in_the_loop() || ! is_main_query() || is_feed() || post_password_required() ) { return $content; }
        $summary = NUPSG_Meta::get( get_the_ID(), 'summary' );
        return $summary ? '<aside class="nupsg-summary" aria-label="' . esc_attr__( 'Article summary', 'noticiasup-seo-geo' ) . '"><h2>' . esc_html__( 'Em resumo', 'noticiasup-seo-geo' ) . '</h2><p>' . nl2br( esc_html( $summary ) ) . '</p></aside>' . $content : $content;
    }

    public static function indexable_where( $where, $query ) {
        if ( ! $query->get( 'nupsg_indexable' ) ) { return $where; }
        global $wpdb;
        // Correlated, post_id-indexed existence checks avoid WP_Meta_Query's
        // five-way OR joins and row multiplication on large news archives.
        return $where . $wpdb->prepare(
            " AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} nupsg_block WHERE nupsg_block.post_id = {$wpdb->posts}.ID AND nupsg_block.meta_key = %s AND nupsg_block.meta_value = '1')
              AND NOT (EXISTS (SELECT 1 FROM {$wpdb->postmeta} nupsg_legacy WHERE nupsg_legacy.post_id = {$wpdb->posts}.ID AND nupsg_legacy.meta_key = %s AND nupsg_legacy.meta_value = '1')
              AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} nupsg_own WHERE nupsg_own.post_id = {$wpdb->posts}.ID AND nupsg_own.meta_key = %s))",
            '_nupsg_noindex', '_yoast_wpseo_meta-robots-noindex', '_nupsg_noindex'
        );
    }

    public static function sitemap_query( $args, $post_type = '' ) {
        if ( NUPSG_Settings::competitor() ) { return $args; }
        $args['has_password'] = false;
        $args['nupsg_indexable'] = true;
        $args['suppress_filters'] = false;
        return $args;
    }

    public static function llms_text() {
        if ( ! get_option( 'blog_public' ) || NUPSG_Settings::competitor() || ! NUPSG_Settings::get( 'llms' ) ) { return ''; }
        $clean = static function ( $s ) { return trim( preg_replace( '/[\r\n\[\]<>]+/u', ' ', wp_strip_all_tags( $s ) ) ); };
        $text = '# ' . $clean( get_bloginfo( 'name' ) ) . "\n\n> " . $clean( NUPSG_Settings::get( 'description' ) ) . "\n\n## " . __( 'Recent articles', 'noticiasup-seo-geo' ) . "\n\n";
        $posts = get_posts( array( 'post_type' => NUPSG_Settings::post_types(), 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => 100, 'nupsg_indexable' => true, 'suppress_filters' => false ) );
        foreach ( $posts as $post ) {
            if ( ! is_post_publicly_viewable( $post ) ) { continue; }
            // External canonicals must not be presented as this site's articles.
            $canonical = NUPSG_Meta::get( $post->ID, 'canonical' );
            if ( $canonical && untrailingslashit( $canonical ) !== untrailingslashit( get_permalink( $post ) ) ) { continue; }
            $url = str_replace( array( '(', ')' ), array( '%28', '%29' ), esc_url_raw( get_permalink( $post ) ) );
            $text .= '- [' . $clean( $post->post_title ) . '](' . $url . '): ' . $clean( self::plain_description( $post->post_excerpt ?: $post->post_content ) ) . "\n";
        }
        return $text;
    }

    public static function llms() {
        $path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
        if ( wp_parse_url( home_url( '/llms.txt' ), PHP_URL_PATH ) !== $path ) { return; }
        $text = self::llms_text();
        if ( '' === $text ) { return; }
        status_header( 200 );
        nocache_headers();
        header( 'Content-Type: text/plain; charset=UTF-8' );
        header( 'X-Robots-Tag: noindex' );
        echo $text; // Plain text response, never HTML.
        exit;
    }
}
