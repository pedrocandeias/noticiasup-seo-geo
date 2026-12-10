<?php
defined( 'ABSPATH' ) || exit;

final class NUPSG_Admin {
    public static function boot() {
        add_action( 'admin_menu', static function () {
            add_menu_page( 'Notícias U.Porto SEO + GEO', 'SEO + GEO', 'manage_options', 'nupsg', array( __CLASS__, 'page' ), 'dashicons-chart-area', 80 );
        } );
        add_action( 'add_meta_boxes', static function () {
            foreach ( NUPSG_Settings::post_types() as $type ) {
                add_meta_box( 'nupsg-editor', 'Notícias U.Porto · SEO + GEO', array( __CLASS__, 'metabox' ), $type, 'normal', 'high', array( '__block_editor_compatible_meta_box' => true ) );
            }
        } );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
        add_action( 'wp_ajax_nupsg_analyze', array( __CLASS__, 'analyze' ) );
        add_action( 'wp_ajax_nupsg_scan', array( __CLASS__, 'scan' ) );
        add_action( 'wp_ajax_nupsg_openseo', array( __CLASS__, 'openseo' ) );
        add_action( 'admin_init', array( __CLASS__, 'columns' ) );
        add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
    }

    public static function assets( $hook ) {
        $screen = get_current_screen();
        $editor = in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && $screen && in_array( $screen->post_type, NUPSG_Settings::post_types(), true );
        $dashboard = 'toplevel_page_nupsg' === $hook;
        $list = 'edit.php' === $hook;
        if ( ! $editor && ! $dashboard && ! $list ) { return; }
        if ( $editor ) { wp_enqueue_media(); }
        wp_enqueue_style( 'nupsg', NUPSG_URL . 'assets/admin.css', array(), NUPSG_VERSION );
        if ( ! $editor && ! $dashboard ) { return; }
        $deps = $editor && use_block_editor_for_post_type( $screen->post_type ) ? array( 'wp-data' ) : array();
        wp_enqueue_script( 'nupsg', NUPSG_URL . 'assets/admin.js', $deps, NUPSG_VERSION, true );
        wp_localize_script( 'nupsg', 'nupsg', array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'nupsg' ),
            'postId' => $editor ? (int) get_the_ID() : 0,
            'i18n' => array(
                'working' => __( 'Working…', 'noticiasup-seo-geo' ),
                'error' => __( 'Request failed. Please try again.', 'noticiasup-seo-geo' ),
                'complete' => __( 'Scan complete. Reload to see updated scores.', 'noticiasup-seo-geo' ),
                'stopped' => __( 'Scan stopped. You can resume it.', 'noticiasup-seo-geo' ),
                'processed' => __( 'articles processed', 'noticiasup-seo-geo' ),
                'processedOne' => __( 'article processed', 'noticiasup-seo-geo' ),
                'cached' => __( 'Cached result (up to 5 minutes old).', 'noticiasup-seo-geo' ),
                'chooseImage' => __( 'Choose social image', 'noticiasup-seo-geo' ),
                'useImage' => __( 'Use this image', 'noticiasup-seo-geo' ),
                'copied' => __( 'Publishing details copied.', 'noticiasup-seo-geo' ),
                'copyFailed' => __( 'Select and copy the publishing details below.', 'noticiasup-seo-geo' ),
                'researchHeaders' => array( __( 'Keyword', 'noticiasup-seo-geo' ), __( 'Monthly volume', 'noticiasup-seo-geo' ), __( 'Difficulty', 'noticiasup-seo-geo' ), __( 'CPC (USD)', 'noticiasup-seo-geo' ), __( 'Intent', 'noticiasup-seo-geo' ) ),
            ),
        ) );
    }

    public static function notice() {
        $screen = get_current_screen();
        if ( ! $screen || ! current_user_can( 'manage_options' ) || ( 'toplevel_page_nupsg' !== $screen->id && ! in_array( $screen->base, array( 'post', 'plugins' ), true ) ) ) { return; }
        $other = NUPSG_Settings::competitor();
        if ( $other ) {
            echo '<div class="notice notice-info"><p>' . esc_html( sprintf( __( '%s currently owns search titles, metadata, schema and sitemaps. SEO + GEO analysis remains available. Saved Facebook/shared and X overrides here are also applied to Yoast social cards. Other SEO plugins retain their own social output.', 'noticiasup-seo-geo' ), $other ) ) . '</p></div>';
        }
    }

    public static function metabox( $post ) {
        wp_nonce_field( 'nupsg_save', 'nupsg_nonce' );
        $report = NUPSG_Analysis::post( $post );
        echo '<div class="nupsg-editor" data-post-id="' . (int) $post->ID . '">';
        echo '<p class="description">' . esc_html__( 'Local editorial checks. Scores are guidance, not measured rankings or AI citations.', 'noticiasup-seo-geo' ) . '</p>';
        echo '<div class="nupsg-tabs" role="tablist" aria-label="' . esc_attr__( 'SEO and GEO', 'noticiasup-seo-geo' ) . '">';
        foreach ( array( 'search' => __( 'Search', 'noticiasup-seo-geo' ), 'geo' => 'GEO', 'social' => __( 'Social', 'noticiasup-seo-geo' ), 'advanced' => __( 'Advanced', 'noticiasup-seo-geo' ) ) as $id => $label ) {
            echo '<button type="button" role="tab" id="nupsg-tab-' . esc_attr( $id ) . '" aria-controls="nupsg-panel-' . esc_attr( $id ) . '" aria-selected="' . ( 'search' === $id ? 'true' : 'false' ) . '" tabindex="' . ( 'search' === $id ? '0' : '-1' ) . '">' . esc_html( $label ) . '</button>';
        }
        echo '</div><section role="tabpanel" id="nupsg-panel-search" aria-labelledby="nupsg-tab-search">';
        self::field( $post, 'keyword', __( 'Focus keyphrase', 'noticiasup-seo-geo' ) );
        self::field( $post, 'keywords', __( 'Keywords', 'noticiasup-seo-geo' ), __( 'Comma-separated topics for article structured data and social publishing defaults. The focus keyphrase above controls SEO analysis.', 'noticiasup-seo-geo' ) );
        self::field( $post, 'title', __( 'SEO title', 'noticiasup-seo-geo' ), __( 'Leave blank for the title template. Supports %%title%%, %%sitename%% and %%sep%%.', 'noticiasup-seo-geo' ) );
        self::field( $post, 'description', __( 'Meta description', 'noticiasup-seo-geo' ), __( 'Leave blank to use the excerpt or article introduction.', 'noticiasup-seo-geo' ) );
        echo '<div class="nupsg-preview"><small>' . esc_html__( 'Search preview · approximate', 'noticiasup-seo-geo' ) . '</small><div class="nupsg-preview-url">' . esc_html( get_permalink( $post ) ) . '</div><div id="nupsg-preview-title">' . esc_html( $report['preview']['title'] ) . '</div><p id="nupsg-preview-description">' . esc_html( $report['preview']['description'] ) . '</p></div>';
        echo '<div id="nupsg-seo-report">' . self::report( $report['seo'], 'SEO' ) . '</div></section>';
        echo '<section role="tabpanel" id="nupsg-panel-geo" aria-labelledby="nupsg-tab-geo" hidden>';
        self::field( $post, 'summary', __( 'Answer summary', 'noticiasup-seo-geo' ), __( 'Optional factual summary, shown to readers above the article as “Em resumo” and included in article structured data. It is not generated automatically.', 'noticiasup-seo-geo' ) );
        echo '<p class="description">' . esc_html__( 'The 12 GEO checks use the article text, title and excerpt, following noticiasupv3’s Portuguese editorial model.', 'noticiasup-seo-geo' ) . '</p><div id="nupsg-geo-report">' . self::report( $report['geo'], 'GEO' ) . '</div></section>';
        echo '<section role="tabpanel" id="nupsg-panel-social" aria-labelledby="nupsg-tab-social" hidden>';
        echo '<h3>' . esc_html__( 'Shared defaults', 'noticiasup-seo-geo' ) . '</h3><p class="description">' . esc_html__( 'Blank network fields use these defaults, then the SEO title, description, featured image and keywords. Save or update the article to keep your changes.', 'noticiasup-seo-geo' ) . '</p>';
        self::field( $post, 'social_title', __( 'Social title', 'noticiasup-seo-geo' ) );
        self::field( $post, 'social_description', __( 'Social description', 'noticiasup-seo-geo' ) );
        self::field( $post, 'social_image', __( 'Social image URL', 'noticiasup-seo-geo' ), __( 'Leave blank to use the featured image.', 'noticiasup-seo-geo' ) );
        self::field( $post, 'social_keywords', __( 'Social keywords', 'noticiasup-seo-geo' ), __( 'Comma-separated topics or hashtags for publishing. These are not added as search-engine meta keywords.', 'noticiasup-seo-geo' ) );
        echo '<h3>' . esc_html__( 'Per-network details', 'noticiasup-seo-geo' ) . '</h3><p><label for="nupsg-network">' . esc_html__( 'Network', 'noticiasup-seo-geo' ) . '</label> <select id="nupsg-network">';
        foreach ( NUPSG_Social::networks() as $network => $label ) {
            echo '<option value="' . esc_attr( $network ) . '">' . esc_html( $label ) . '</option>';
        }
        echo '</select></p><p class="description">' . esc_html__( 'Facebook controls the shared Open Graph link preview, also read by LinkedIn and other networks. X has separate card tags. The remaining profiles are publishing details to copy into each network; they do not change that network automatically. YouTube details apply to a video only when entered during publishing.', 'noticiasup-seo-geo' ) . '</p>';
        foreach ( NUPSG_Social::networks() as $network => $label ) {
            echo '<fieldset class="nupsg-network" data-network="' . esc_attr( $network ) . '"' . ( 'facebook' === $network ? '' : ' hidden' ) . '><legend>' . esc_html( $label ) . '</legend>';
            foreach ( array( 'title' => __( 'Title', 'noticiasup-seo-geo' ), 'description' => __( 'Description', 'noticiasup-seo-geo' ), 'image' => 'youtube' === $network ? __( 'Thumbnail URL', 'noticiasup-seo-geo' ) : __( 'Image URL', 'noticiasup-seo-geo' ), 'keywords' => __( 'Keywords / tags', 'noticiasup-seo-geo' ) ) as $field => $label ) {
                self::field( $post, 'social_' . $network . '_' . $field, $label );
            }
            echo '</fieldset>';
        }
        $base = NUPSG_Frontend::data( $post );
        $fallback = array( 'title' => $base['title'], 'description' => NUPSG_Frontend::plain_description( $post->post_excerpt ?: $post->post_content ), 'image' => get_the_post_thumbnail_url( $post, 'full' ) ?: '' );
        echo '<div class="nupsg-publishing" data-fallback="' . esc_attr( wp_json_encode( $fallback ) ) . '"><label for="nupsg-publishing-details">' . esc_html__( 'Publishing details · includes defaults', 'noticiasup-seo-geo' ) . '</label><textarea id="nupsg-publishing-details" class="widefat" rows="7" readonly></textarea><p><button type="button" class="button" id="nupsg-copy-social">' . esc_html__( 'Copy publishing details', 'noticiasup-seo-geo' ) . '</button> <span id="nupsg-copy-status" role="status" aria-live="polite"></span></p></div>';
        echo '</section><section role="tabpanel" id="nupsg-panel-advanced" aria-labelledby="nupsg-tab-advanced" hidden>';
        self::field( $post, 'canonical', __( 'Canonical URL', 'noticiasup-seo-geo' ), __( 'Leave blank to use the WordPress canonical URL.', 'noticiasup-seo-geo' ) );
        foreach ( array( 'noindex' => __( 'Exclude this article from search indexing and the sitemap', 'noticiasup-seo-geo' ), 'nofollow' => __( 'Ask crawlers not to follow links on this article', 'noticiasup-seo-geo' ) ) as $name => $label ) {
            echo '<p><label><input type="checkbox" name="nupsg[' . esc_attr( $name ) . ']" value="1" ' . checked( (bool) NUPSG_Meta::get( $post->ID, $name ), true, false ) . '> ' . esc_html( $label ) . '</label></p>';
        }
        echo '<p><label for="nupsg-schema_type">' . esc_html__( 'Structured data type', 'noticiasup-seo-geo' ) . '</label><br><select id="nupsg-schema_type" name="nupsg[schema_type]">';
        foreach ( array( '' => __( 'Automatic', 'noticiasup-seo-geo' ), 'NewsArticle' => 'NewsArticle', 'Article' => 'Article', 'WebPage' => 'WebPage' ) as $value => $label ) {
            echo '<option value="' . esc_attr( $value ) . '" ' . selected( NUPSG_Meta::get( $post->ID, 'schema_type' ), $value, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select></p></section><p><button type="button" class="button" id="nupsg-refresh">' . esc_html__( 'Refresh analysis', 'noticiasup-seo-geo' ) . '</button> <span id="nupsg-analysis-status" role="status" aria-live="polite"></span></p></div>';
    }

    private static function field( $post, $name, $label, $hint = '' ) {
        $value = NUPSG_Meta::get( $post->ID, $name );
        $kind = NUPSG_Meta::fields()[ $name ];
        echo '<p class="nupsg-field"><label for="nupsg-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label>';
        if ( 'textarea' === $kind ) {
            echo '<textarea rows="3" class="widefat" id="nupsg-' . esc_attr( $name ) . '" name="nupsg[' . esc_attr( $name ) . ']">' . esc_textarea( $value ) . '</textarea>';
        } else {
            echo '<input type="' . ( 'url' === $kind ? 'url' : 'text' ) . '" class="widefat" id="nupsg-' . esc_attr( $name ) . '" name="nupsg[' . esc_attr( $name ) . ']" value="' . esc_attr( $value ) . '">';
        }
        if ( $hint ) { echo '<span class="description">' . esc_html( $hint ) . '</span>'; }
        if ( 'url' === $kind && 0 === strpos( $name, 'social_' ) && '_image' === substr( $name, -6 ) ) {
            echo '<span class="nupsg-image-actions"><button type="button" class="button nupsg-choose-image" data-field="nupsg-' . esc_attr( $name ) . '">' . esc_html__( 'Choose image', 'noticiasup-seo-geo' ) . '</button> <button type="button" class="button nupsg-clear-image" data-field="nupsg-' . esc_attr( $name ) . '">' . esc_html__( 'Clear override', 'noticiasup-seo-geo' ) . '</button></span><img class="nupsg-image-preview" alt="' . esc_attr__( 'Selected social image', 'noticiasup-seo-geo' ) . '"' . ( $value ? ' src="' . esc_url( $value ) . '"' : ' hidden' ) . '>';
        }
        echo '</p>';
    }

    public static function report( $report, $label ) {
        $html = '<div class="nupsg-score-heading">' . self::badge( $report['score'] ) . '<h3>' . esc_html( $label ) . ' <small>' . (int) $report['words'] . ' ' . esc_html__( 'words', 'noticiasup-seo-geo' ) . '</small></h3></div><ul class="nupsg-checks">';
        $checks = $report['checks'];
        $status_labels = array( 'pass' => __( 'Passed', 'noticiasup-seo-geo' ), 'warn' => __( 'Needs attention', 'noticiasup-seo-geo' ), 'fail' => __( 'Needs improvement', 'noticiasup-seo-geo' ) );
        $order = array( 'fail' => 0, 'warn' => 1, 'pass' => 2 );
        usort( $checks, static function ( $a, $b ) use ( $order ) { return $order[ $a['status'] ] <=> $order[ $b['status'] ]; } );
        foreach ( $checks as $check ) {
            $symbol = 'pass' === $check['status'] ? '✓' : ( 'warn' === $check['status'] ? '△' : '!' );
            $html .= '<li class="nupsg-check nupsg-check--' . esc_attr( $check['status'] ) . '"><span class="nupsg-check-icon" aria-label="' . esc_attr( $status_labels[ $check['status'] ] ) . '">' . $symbol . '</span><div><strong>' . esc_html( $check['label'] ) . '</strong> <small>' . esc_html( $check['detail'] ) . '</small>';
            if ( 'pass' !== $check['status'] ) { $html .= '<p>' . esc_html( $check['hint'] ) . '</p>'; }
            $html .= '</div></li>';
        }
        return $html . '</ul>';
    }

    public static function badge( $score ) {
        if ( '' === $score || null === $score ) { return '<span class="nupsg-badge nupsg-badge--none" title="' . esc_attr__( 'Not analyzed', 'noticiasup-seo-geo' ) . '">—</span>'; }
        $grade = nupsg_geo_grade( $score );
        return '<span class="nupsg-badge nupsg-badge--' . esc_attr( $grade['key'] ) . '" title="' . esc_attr( $grade['label'] ) . '">' . (int) $score . '<span class="screen-reader-text"> / 100 · ' . esc_html( $grade['label'] ) . '</span></span>';
    }

    public static function columns() {
        foreach ( NUPSG_Settings::post_types() as $type ) {
            add_filter( "manage_{$type}_posts_columns", static function ( $columns ) { $columns['nupsg_scores'] = 'SEO / GEO'; return $columns; } );
            add_action( "manage_{$type}_posts_custom_column", static function ( $column, $id ) {
                if ( 'nupsg_scores' === $column ) { echo self::badge( get_post_meta( $id, '_nupsg_seo_score', true ) ) . ' ' . self::badge( nupsg_geo_get_score( $id ) ); }
            }, 10, 2 );
        }
    }

    public static function analyze() {
        check_ajax_referer( 'nupsg', 'nonce' );
        $id = absint( $_POST['post_id'] ?? 0 );
        $post = get_post( $id );
        if ( ! $post || ! current_user_can( 'edit_post', $id ) || ! in_array( $post->post_type, NUPSG_Settings::post_types(), true ) ) { wp_send_json_error( array( 'message' => __( 'You cannot edit this article.', 'noticiasup-seo-geo' ) ), 403 ); }
        $args = array( 'post_id' => $id );
        foreach ( array( 'title', 'content', 'excerpt', 'slug', 'seo_title', 'description', 'keyword' ) as $key ) {
            if ( isset( $_POST[ $key ] ) && ! is_string( $_POST[ $key ] ) ) { wp_send_json_error( array( 'message' => __( 'Invalid input.', 'noticiasup-seo-geo' ) ), 400 ); }
            $args[ $key ] = wp_unslash( $_POST[ $key ] ?? '' );
            if ( strlen( $args[ $key ] ) > 1000000 ) { wp_send_json_error( array( 'message' => __( 'Content is too large to analyze.', 'noticiasup-seo-geo' ) ), 413 ); }
        }
        $report = NUPSG_Analysis::run( $args );
        wp_send_json_success( array( 'seo' => self::report( $report['seo'], 'SEO' ), 'geo' => self::report( $report['geo'], 'GEO' ), 'preview' => $report['preview'] ) );
    }

    public static function scan() {
        check_ajax_referer( 'nupsg', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array( 'message' => __( 'Forbidden.', 'noticiasup-seo-geo' ) ), 403 ); }
        global $wpdb;
        $types = NUPSG_Settings::post_types();
        $cursor = absint( $_POST['cursor'] ?? 0 );
        if ( ! $types ) { wp_send_json_success( array( 'cursor' => $cursor, 'count' => 0, 'more' => false ) ); }
        $placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ($placeholders) AND post_status IN ('publish','draft','pending','future','private') AND ID > %d ORDER BY ID ASC LIMIT 20", array_merge( $types, array( $cursor ) ) ) );
        $count = 0;
        foreach ( $ids as $id ) {
            if ( current_user_can( 'edit_post', $id ) ) { NUPSG_Meta::score( $id, get_post( $id ) ); ++$count; }
        }
        wp_send_json_success( array( 'cursor' => $ids ? (int) end( $ids ) : $cursor, 'count' => $count, 'more' => count( $ids ) === 20 ) );
    }

    public static function openseo() {
        check_ajax_referer( 'nupsg', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array( 'message' => __( 'Forbidden.', 'noticiasup-seo-geo' ) ), 403 ); }
        $operation = isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? sanitize_key( $_POST['operation'] ) : '';
        $seed = isset( $_POST['seed'] ) && is_string( $_POST['seed'] ) ? sanitize_text_field( wp_unslash( $_POST['seed'] ) ) : '';
        $result = NUPSG_OpenSEO::request( $operation, $seed, isset( $_POST['paid'] ) && '1' === $_POST['paid'] );
        if ( is_wp_error( $result ) ) { wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 ); }
        wp_send_json_success( $result );
    }

    public static function page() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        $tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'overview';
        echo '<div class="wrap nupsg-app"><header class="nupsg-header"><div><span class="nupsg-eyebrow">NOTÍCIAS U.PORTO</span><h1>SEO <span>+</span> GEO</h1><p>' . esc_html__( 'Clearer stories. Better discovery.', 'noticiasup-seo-geo' ) . '</p></div><span class="nupsg-version">v' . esc_html( NUPSG_VERSION ) . '</span></header><nav class="nav-tab-wrapper">';
        foreach ( array( 'overview' => __( 'Overview', 'noticiasup-seo-geo' ), 'import' => __( 'Import from Yoast', 'noticiasup-seo-geo' ), 'openseo' => 'OpenSEO', 'settings' => __( 'Settings', 'noticiasup-seo-geo' ) ) as $key => $label ) {
            echo '<a class="nav-tab ' . ( $tab === $key ? 'nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=nupsg&tab=' . $key ) ) . '">' . esc_html( $label ) . '</a>';
        }
        echo '</nav>';
        if ( 'settings' === $tab ) { self::settings_page(); }
        elseif ( 'import' === $tab ) { NUPSG_Importer::page(); }
        elseif ( 'openseo' === $tab ) { self::openseo_page(); }
        else { self::overview(); }
        echo '</div>';
    }

    private static function overview() {
        $posts = get_posts( array( 'post_type' => NUPSG_Settings::post_types(), 'post_status' => array( 'publish', 'draft', 'pending', 'future', 'private' ), 'posts_per_page' => 25, 'orderby' => 'modified', 'suppress_filters' => false ) );
        echo '<div class="nupsg-cards">';
        foreach ( array(
            array( 'SEO', __( 'Search essentials', 'noticiasup-seo-geo' ), NUPSG_Settings::competitor() ?: __( 'Managed by this plugin', 'noticiasup-seo-geo' ) ),
            array( 'GEO', __( '12 editorial checks', 'noticiasup-seo-geo' ), __( 'Portuguese model from noticiasupv3', 'noticiasup-seo-geo' ) ),
            array( 'OpenSEO', NUPSG_Settings::key() ? __( 'Credentials saved', 'noticiasup-seo-geo' ) : __( 'Optional research', 'noticiasup-seo-geo' ), __( 'SEO and GEO work without this connection', 'noticiasup-seo-geo' ) ),
        ) as $card ) { echo '<article class="nupsg-card"><span class="nupsg-eyebrow">' . esc_html( $card[0] ) . '</span><h2>' . esc_html( $card[1] ) . '</h2><p>' . esc_html( $card[2] ) . '</p></article>'; }
        echo '</div><section class="nupsg-card"><h2>' . esc_html__( 'Article health', 'noticiasup-seo-geo' ) . '</h2><p>' . esc_html__( 'The 25 most recently updated articles. Scores refresh when articles are saved. Scan to score older content; this runs locally in batches of 20.', 'noticiasup-seo-geo' ) . '</p><p><button type="button" class="button button-primary" id="nupsg-scan">' . esc_html__( 'Scan all articles', 'noticiasup-seo-geo' ) . '</button> <button type="button" class="button" id="nupsg-stop" hidden>' . esc_html__( 'Stop scan', 'noticiasup-seo-geo' ) . '</button> <span id="nupsg-scan-status" role="status" aria-live="polite"></span></p><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Article', 'noticiasup-seo-geo' ) . '</th><th>' . esc_html__( 'Status', 'noticiasup-seo-geo' ) . '</th><th>SEO</th><th>GEO</th></tr></thead><tbody>';
        foreach ( $posts as $post ) {
            if ( ! current_user_can( 'edit_post', $post->ID ) ) { continue; }
            $status = get_post_status_object( $post->post_status );
            echo '<tr><td><a href="' . esc_url( get_edit_post_link( $post->ID ) ) . '">' . esc_html( $post->post_title ?: __( '(no title)', 'noticiasup-seo-geo' ) ) . '</a></td><td>' . esc_html( $status ? $status->label : $post->post_status ) . '</td><td>' . self::badge( get_post_meta( $post->ID, '_nupsg_seo_score', true ) ) . '</td><td>' . self::badge( nupsg_geo_get_score( $post->ID ) ) . '</td></tr>';
        }
        if ( ! $posts ) { echo '<tr><td colspan="4">' . esc_html__( 'No articles yet.', 'noticiasup-seo-geo' ) . '</td></tr>'; }
        echo '</tbody></table><p class="description">' . esc_html__( '80–100: good · 55–79: needs work · 0–54: priorities to address. These are editorial heuristics, not ranking predictions.', 'noticiasup-seo-geo' ) . '</p></section><section class="nupsg-card"><h2>' . esc_html__( 'Discovery', 'noticiasup-seo-geo' ) . '</h2>';
        if ( ! get_option( 'blog_public' ) ) {
            echo '<p>' . esc_html__( 'Search indexing is disabled in WordPress Reading settings. llms.txt is also disabled.', 'noticiasup-seo-geo' ) . '</p>';
        } else {
            $sitemap = NUPSG_Settings::competitor() ? ( defined( 'WPSEO_VERSION' ) ? home_url( '/sitemap_index.xml' ) : get_sitemap_url( 'index' ) ) : NUPSG_Sitemaps::url();
            if ( $sitemap ) { echo '<p><a href="' . esc_url( $sitemap ) . '">' . esc_html__( 'View XML sitemap', 'noticiasup-seo-geo' ) . '</a></p>'; }
            if ( ! NUPSG_Settings::competitor() ) { echo '<p>' . esc_html__( 'Submit this sitemap index URL in Google Search Console. It updates automatically when content changes.', 'noticiasup-seo-geo' ) . '</p>'; }
            if ( NUPSG_Settings::get( 'llms' ) && ! NUPSG_Settings::competitor() ) { echo '<p><a href="' . esc_url( home_url( '/llms.txt' ) ) . '">llms.txt</a></p>'; }
        }
        echo '</section>';
    }

    private static function settings_page() {
        settings_errors();
        echo '<form method="post" action="options.php" class="nupsg-card">';
        settings_fields( 'nupsg' );
        echo '<h2>' . esc_html__( 'Search appearance', 'noticiasup-seo-geo' ) . '</h2><table class="form-table"><tbody>';
        $fields = array(
            'organization' => array( __( 'Publisher name', 'noticiasup-seo-geo' ), 'text' ),
            'logo' => array( __( 'Publisher logo URL', 'noticiasup-seo-geo' ), 'url' ),
            'description' => array( __( 'Site description', 'noticiasup-seo-geo' ), 'text' ),
            'title_template' => array( __( 'Title template', 'noticiasup-seo-geo' ), 'text' ),
            'separator' => array( __( 'Title separator', 'noticiasup-seo-geo' ), 'text' ),
            'schema' => array( __( 'Output structured data (JSON-LD)', 'noticiasup-seo-geo' ), 'checkbox' ),
            'llms' => array( __( 'Publish optional llms.txt article index', 'noticiasup-seo-geo' ), 'checkbox' ),
            'openseo_url' => array( __( 'OpenSEO MCP endpoint', 'noticiasup-seo-geo' ), 'url' ),
            'openseo_project' => array( __( 'OpenSEO project ID', 'noticiasup-seo-geo' ), 'text' ),
            'openseo_key' => array( __( 'OpenSEO API key', 'noticiasup-seo-geo' ), 'password' ),
        );
        foreach ( $fields as $key => $field ) {
            $value = NUPSG_Settings::get( $key );
            echo '<tr><th scope="row"><label for="setting-' . esc_attr( $key ) . '">' . esc_html( $field[0] ) . '</label></th><td><input id="setting-' . esc_attr( $key ) . '" type="' . esc_attr( $field[1] ) . '" name="nupsg_settings[' . esc_attr( $key ) . ']" ';
            if ( 'checkbox' === $field[1] ) { echo 'value="1" ' . checked( $value, 1, false ); }
            else { echo 'class="regular-text" value="' . esc_attr( 'password' === $field[1] ? '' : $value ) . '"'; }
            if ( 'password' === $field[1] ) { echo ' autocomplete="new-password"'; }
            echo '>';
            if ( 'openseo_key' === $key ) { echo '<p class="description">' . esc_html__( 'Leave blank to keep the saved key. You can instead define NUPSG_OPENSEO_API_KEY in wp-config.php. Keys are never sent to the browser. Changing the endpoint clears the stored key.', 'noticiasup-seo-geo' ) . '</p><label><input type="checkbox" name="nupsg_settings[clear_key]" value="1"> ' . esc_html__( 'Remove stored key', 'noticiasup-seo-geo' ) . '</label>'; }
            if ( 'title_template' === $key ) { echo '<p class="description">%%title%% · %%sitename%% · %%sep%% · %%tagline%% · %%excerpt%%</p>'; }
            if ( 'llms' === $key ) { echo '<p class="description">' . esc_html__( 'Lists up to 100 public, indexable articles. This experimental format does not guarantee AI indexing or citations.', 'noticiasup-seo-geo' ) . '</p>'; }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
        submit_button();
        echo '</form>';
    }

    private static function openseo_page() {
        echo '<section class="nupsg-card"><span class="nupsg-eyebrow">OPENSEO</span><h2>' . esc_html__( 'Research behind your stories', 'noticiasup-seo-geo' ) . '</h2><p>' . esc_html__( 'SEO and GEO analysis work entirely within WordPress, without an OpenSEO instance or API key. This optional research connector uses a separate hosted or self-hosted OpenSEO instance configured in Settings. Requests run only when you click a button. Article bodies are never sent. Project market and language settings apply.', 'noticiasup-seo-geo' ) . '</p><p><a href="https://github.com/every-app/open-seo" target="_blank" rel="noopener noreferrer">every-app/open-seo</a></p><div class="nupsg-actions">';
        foreach ( array( 'projects' => __( 'Test connection / list projects', 'noticiasup-seo-geo' ), 'keywords' => __( 'Saved keywords', 'noticiasup-seo-geo' ), 'visibility' => __( 'AI visibility tracker', 'noticiasup-seo-geo' ), 'results' => __( 'AI visibility results', 'noticiasup-seo-geo' ) ) as $op => $label ) {
            echo '<button type="button" class="button" data-openseo="' . esc_attr( $op ) . '">' . esc_html( $label ) . '</button> ';
        }
        echo '</div><hr><h3>' . esc_html__( 'Keyword research', 'noticiasup-seo-geo' ) . '</h3><p><label for="nupsg-seed">' . esc_html__( 'Seed keyword', 'noticiasup-seo-geo' ) . '</label><br><input type="text" id="nupsg-seed" class="regular-text" maxlength="200" placeholder="Universidade do Porto"></p><p><label><input type="checkbox" id="nupsg-paid"> ' . esc_html__( 'I understand this research uses my OpenSEO / DataForSEO credits.', 'noticiasup-seo-geo' ) . '</label></p><button type="button" class="button button-primary" data-openseo="research">' . esc_html__( 'Research keyword', 'noticiasup-seo-geo' ) . '</button><p id="nupsg-openseo-status" role="status" aria-live="polite"></p><div id="nupsg-openseo-results"></div></section>';
    }
}
