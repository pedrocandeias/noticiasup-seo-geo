<?php
/** Run with --skip-plugins --skip-themes on a disposable InnoDB WordPress site. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( 1 ); }
require_once dirname( __DIR__ ) . '/noticiasup-seo-geo.php';
NUPSG_Sitemaps::boot();
global $wpdb;
foreach ( array( $wpdb->posts, $wpdb->postmeta, $wpdb->options ) as $table ) {
    $info = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ) );
    if ( ! $info || 'InnoDB' !== $info->Engine ) { WP_CLI::error( 'Use a disposable InnoDB database.' ); }
}
$checks = 0;
$assert = static function ( $ok, $message ) use ( &$checks ) {
    if ( ! $ok ) { throw new RuntimeException( $message ); }
    ++$checks; WP_CLI::log( 'PASS ' . $message );
};
$parse = static function ( $xml ) {
    if ( is_wp_error( $xml ) ) { throw new RuntimeException( $xml->get_error_message() ); }
    $document = simplexml_load_string( $xml );
    if ( ! $document ) { throw new RuntimeException( 'Invalid XML.' ); }
    $document->registerXPathNamespace( 's', 'http://www.sitemaps.org/schemas/sitemap/0.9' );
    return $document;
};
$wpdb->query( 'START TRANSACTION' );
try {
    update_option( 'blog_public', 1 );
    update_option( 'permalink_structure', '/%postname%/' );
    register_post_type( 'nupsg_test', array( 'public' => true, 'rewrite' => false ) );
    register_post_type( 'nupsg_hidden', array( 'public' => true, 'publicly_queryable' => false ) );
    $small = static function () { return 2; };
    add_filter( 'nupsg_sitemap_entries_per_page', $small );
    $create = static function ( $name, $status = 'publish', $password = '' ) {
        return wp_insert_post( array( 'post_type' => 'nupsg_test', 'post_title' => $name, 'post_name' => sanitize_title( $name ), 'post_status' => $status, 'post_password' => $password, 'post_date' => '2025-01-02 12:00:00', 'post_date_gmt' => '2025-01-02 12:00:00' ) );
    };
    $a = $create( 'Public one' ); $b = $create( 'Public two' ); $c = $create( 'Public three' );
    $draft = $create( 'Draft', 'draft' ); $private = $create( 'Private', 'private' );
    $password = $create( 'Protected', 'publish', 'secret' );
    $blocked = $create( 'Noindex' ); update_post_meta( $blocked, '_nupsg_noindex', '1' );
    $legacy = $create( 'Legacy noindex' ); update_post_meta( $legacy, '_yoast_wpseo_meta-robots-noindex', '1' );
    $override = $create( 'Explicit index' ); update_post_meta( $override, '_yoast_wpseo_meta-robots-noindex', '1' ); update_post_meta( $override, '_nupsg_noindex', false );
    $canonical = $create( 'Other canonical' ); update_post_meta( $canonical, '_nupsg_canonical', 'https://example.test/other/' );
    $same = $create( 'Self canonical' ); update_post_meta( $same, '_nupsg_canonical', get_permalink( $same ) );
    $yoast_canonical = $create( 'Legacy canonical' ); update_post_meta( $yoast_canonical, '_yoast_wpseo_canonical', 'https://example.test/legacy/' );
    $attachment = wp_insert_attachment( array( 'post_title' => 'Featured', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ) );
    update_post_meta( $attachment, '_wp_attached_file', 'sitemap-featured.jpg' );
    wp_update_attachment_metadata( $attachment, array( 'file' => 'sitemap-featured.jpg', 'width' => 1200, 'height' => 630 ) );
    set_post_thumbnail( $a, $attachment );
    $assert( NUPSG_Sitemaps::enabled(), 'Sitemaps enabled on a public site without an SEO competitor' );
    $assert( false === apply_filters( 'wp_sitemaps_enabled', true ), 'Core sitemap output is replaced without duplicate generators' );
    $assert( ! in_array( 'attachment', NUPSG_Sitemaps::types(), true ) && ! in_array( 'nupsg_hidden', NUPSG_Sitemaps::types(), true ), 'Attachments and non-viewable types are excluded' );
    $manifest = NUPSG_Sitemaps::manifest();
    $assert( count( $manifest['nupsg_test'] ) === 3, 'Five eligible articles create three pages with a two-URL test limit' );
    $index = $parse( NUPSG_Sitemaps::document() );
    $assert( (bool) $index->xpath( '//s:sitemap/s:loc' ), 'Index contains valid sitemap links' );
    $all = array();
    foreach ( $manifest['nupsg_test'] as $page => $entry ) {
        $xml = $parse( NUPSG_Sitemaps::document( 'nupsg_test', $page ) );
        $urls = array_map( 'strval', $xml->xpath( '//s:url/s:loc' ) );
        $assert( count( $urls ) <= 2 && count( $urls ) > 0, 'Child page respects the URL limit and is not empty' );
        $all = array_merge( $all, $urls );
    }
    $assert( count( $all ) === count( array_unique( $all ) ), 'Paginated children have no duplicate URLs' );
    foreach ( array( $a, $b, $c, $override, $same ) as $id ) { $assert( in_array( get_permalink( $id ), $all, true ), 'Eligible URL included: ' . $id ); }
    foreach ( array( $draft, $private, $password, $blocked, $legacy, $canonical, $yoast_canonical ) as $id ) { $assert( ! in_array( get_permalink( $id ), $all, true ), 'Excluded URL absent: ' . $id ); }
    $first = $parse( NUPSG_Sitemaps::document( 'nupsg_test', 1 ) );
    $first->registerXPathNamespace( 'image', 'http://www.google.com/schemas/sitemap-image/1.1' );
    $assert( get_the_post_thumbnail_url( $a, 'full' ) === (string) $first->xpath( '//image:loc' )[0], 'Featured image included in the image sitemap namespace' );
    $assert( count( $first->xpath( '//s:lastmod' ) ) === 2, 'Article modification dates are included' );
    $image_query = static function ( $image ) { if ( $image ) { $image[0] = add_query_arg( array( 'width' => 1200, 'height' => 630 ), $image[0] ); } return $image; };
    add_filter( 'wp_get_attachment_image_src', $image_query );
    $assert( false !== strpos( NUPSG_Sitemaps::document( 'nupsg_test', 1 ), '&amp;' ), 'Query-string image URLs are XML escaped' );
    remove_filter( 'wp_get_attachment_image_src', $image_query );
    $assert( is_wp_error( NUPSG_Sitemaps::document( 'nupsg_test', 4 ) ) && is_wp_error( NUPSG_Sitemaps::document( 'unknown', 1 ) ), 'Unknown types and out-of-range pages return not found' );
    $assert( NUPSG_Sitemaps::route( '/sitemap.xml' )['redirect'] === NUPSG_Sitemaps::url(), 'sitemap.xml redirects to the index' );
    $assert( NUPSG_Sitemaps::route( '/wp-sitemap.xml' )['redirect'] === NUPSG_Sitemaps::url(), 'WordPress index URL redirects to the new index' );
    $assert( NUPSG_Sitemaps::route( '/nupsg_test-sitemap3.xml' ) === array( 'type' => 'nupsg_test', 'page' => 3 ), 'Yoast-style page naming is parsed' );
    $assert( null === NUPSG_Sitemaps::route( '/not-a-sitemap.xml/extra' ), 'Unrelated paths are not intercepted' );
    $robots = NUPSG_Sitemaps::robots( "User-agent: *\nDisallow: /wp-admin/\n", 1 );
    $assert( 1 === substr_count( NUPSG_Sitemaps::robots( $robots, 1 ), 'Sitemap:' ), 'robots.txt advertises the index once' );
    $before = get_option( NUPSG_Sitemaps::GENERATION );
    update_post_meta( $a, '_nupsg_noindex', 1 );
    $assert( $before !== get_option( NUPSG_Sitemaps::GENERATION ), 'Indexing metadata changes invalidate the cache' );
    $new = NUPSG_Sitemaps::manifest();
    $assert( count( $new['nupsg_test'] ) === 2, 'Pagination updates immediately after exclusions change' );
    $remaining = NUPSG_Sitemaps::document( 'nupsg_test', 1 );
    $assert( false === strpos( $remaining, '<loc>' . htmlspecialchars( get_permalink( $a ), ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . '</loc>' ), 'Newly noindex article disappears from the generated child' );
    delete_transient( $new['nupsg_test'][1]['cache'] );
    $assert( ! is_wp_error( NUPSG_Sitemaps::document( 'nupsg_test', 1 ) ), 'An evicted child cache is rebuilt automatically' );
    update_option( 'permalink_structure', '' );
    $assert( false !== strpos( NUPSG_Sitemaps::url(), 'nupsg_sitemap=index' ), 'Plain permalink installations have a query URL fallback' );
    update_option( 'home', 'https://example.test/news' );
    $assert( NUPSG_Sitemaps::route( '/news/post-sitemap2.xml' )['page'] === 2 && null === NUPSG_Sitemaps::route( '/post-sitemap2.xml' ), 'Routes respect subdirectory and multisite home paths' );
    update_option( 'blog_public', 0 );
    $assert( ! NUPSG_Sitemaps::enabled() && is_wp_error( NUPSG_Sitemaps::document() ), 'Site-wide search privacy disables XML output' );
    $assert( 'original' === NUPSG_Sitemaps::robots( 'original', 1 ), 'Private sites do not advertise a sitemap' );
    update_option( 'blog_public', 1 );
    define( 'WPSEO_VERSION', 'test' );
    $assert( ! NUPSG_Sitemaps::enabled() && is_wp_error( NUPSG_Sitemaps::document() ), 'Active Yoast retains sitemap ownership' );
    $assert( 'original' === NUPSG_Sitemaps::robots( 'original', 1 ), 'Yoast robots output remains untouched' );
    $assert( true === apply_filters( 'wp_sitemaps_enabled', true ), 'Competitor controls whether core sitemaps are enabled' );
    WP_CLI::success( "$checks sitemap assertions passed." );
} finally {
    $wpdb->query( 'ROLLBACK' ); wp_cache_flush();
}
