<?php
/** Run: wp --skip-plugins --skip-themes eval-file wp-content/plugins/noticiasup-seo-geo/tests/integration.php */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( 1 ); }

require_once dirname( __DIR__ ) . '/noticiasup-seo-geo.php';
NUPSG_Settings::boot();
NUPSG_Meta::boot();
NUPSG_Frontend::boot();
NUPSG_Admin::boot();
NUPSG_Meta::register();

global $wpdb;
foreach ( array( $wpdb->posts, $wpdb->postmeta, $wpdb->options ) as $table ) {
    $engine = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ) );
    if ( ! $engine || 'InnoDB' !== $engine->Engine ) {
        WP_CLI::error( 'Use an isolated test database with InnoDB tables; transactional rollback is required.' );
    }
}
$wpdb->query( 'START TRANSACTION' );
$checks = 0;
$assert = static function ( $ok, $message ) use ( &$checks ) {
    if ( ! $ok ) { throw new RuntimeException( $message ); }
    ++$checks;
    WP_CLI::log( 'PASS ' . $message );
};
$original_user = get_current_user_id();
$original_post = $GLOBALS['post'] ?? null;
$original_query = $GLOBALS['wp_query'];
$original_main_query = $GLOBALS['wp_the_query'];
try {
    $users = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
    if ( ! $users ) { throw new RuntimeException( 'Tests require an existing administrator.' ); }
    wp_set_current_user( $users[0] );
    update_option( NUPSG_Settings::OPTION, NUPSG_Settings::defaults() );
    $empty = NUPSG_Analysis::run( array() );
    $assert( 0 === $empty['seo']['score'] && 0 === $empty['geo']['score'], 'Empty drafts score zero in both analyzers' );
    $assert( count( $empty['geo']['checks'] ) === 12, 'All 12 noticiasupv3 GEO checks are retained' );
    $content = '<p>A Universidade do Porto apresenta um novo programa de investigação em 2026 para apoiar estudantes e investigadores. A iniciativa reúne 30 equipas e disponibiliza recursos para desenvolver projetos em colaboração com a comunidade.</p>'
        . '<h2>Quem pode participar?</h2><p>Segundo Maria Silva, professora da Universidade do Porto, “O programa aproxima a investigação da comunidade e cria oportunidades para todos os estudantes”. As candidaturas abrem em janeiro.</p>'
        . '<h2>Como funciona o programa?</h2><p>O investimento de 200 euros por participante permite organizar 12 sessões. Os resultados serão apresentados em dezembro de 2026.</p>'
        . '<ul><li>Candidaturas em janeiro</li><li>Resultados em dezembro</li></ul><p><a href="https://www.up.pt/">Fonte institucional</a> e <a href="https://www.fct.pt/">dados oficiais</a>. <a href="/arquivo/">Notícias relacionadas</a>.</p>';
    $id = wp_insert_post( array( 'post_title' => 'Universidade do Porto lança programa de investigação', 'post_content' => $content, 'post_excerpt' => 'A Universidade do Porto apresenta um programa de investigação que reúne estudantes e equipas para desenvolver novos projetos.', 'post_status' => 'publish', 'post_name' => 'universidade-do-porto-programa', 'post_author' => $users[0] ), true );
    if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
    update_post_meta( $id, '_nupsg_keyword', 'Universidade do Porto' );
    $post = get_post( $id );
    $report = NUPSG_Analysis::post( $post );
    $assert( $report['geo']['score'] >= 80, 'Structured Portuguese article earns a strong GEO score' );
    $assert( $report['seo']['score'] >= 70 && $report['seo']['score'] <= 100, 'SEO scoring handles Portuguese text and internal links' );
    NUPSG_Meta::score( $id, $post );
    $assert( (int) get_post_meta( $id, '_noticiasup_geo_score', true ) === $report['geo']['score'], 'GEO uses the theme’s historical storage key' );
    $assert( count( get_post_meta( $id, '_noticiasup_geo_report', true ) ) === 12, 'Compact GEO report persists all checks' );

    update_post_meta( $id, '_yoast_wpseo_metadesc', 'Legacy Yoast description' );
    $assert( 'Legacy Yoast description' === NUPSG_Meta::get( $id, 'description' ), 'Existing Yoast metadata is read without a migration' );
    update_post_meta( $id, '_nupsg_description', '' );
    $assert( '' === NUPSG_Meta::get( $id, 'description' ), 'An explicitly cleared field does not restore legacy metadata' );
    $assert( '' === NUPSG_Meta::sanitize( 'canonical', 'javascript:alert(1)' ), 'Unsafe canonical protocols are rejected' );
    $assert( '' === NUPSG_Meta::sanitize( 'schema_type', 'BogusType' ), 'Schema types are allowlisted' );
    $assert( false === NUPSG_Meta::sanitize( 'noindex', 'false' ), 'False strings do not enable noindex' );
    $assert( '' === NUPSG_Meta::sanitize( 'title', array( 'bad' ) ), 'Malformed metadata arrays cannot cause type errors' );

    $_POST = array( 'nupsg_nonce' => 'invalid', 'nupsg' => array( 'title' => 'Should not save' ) );
    NUPSG_Meta::save( $id, $post );
    $assert( '' === get_post_meta( $id, '_nupsg_title', true ), 'Editor metadata rejects an invalid nonce' );
    $_POST['nupsg_nonce'] = wp_create_nonce( 'nupsg_save' );
    $_POST['nupsg']['title'] = wp_slash( 'University "research" <script>alert(1)</script>' );
    NUPSG_Meta::save( $id, $post );
    $assert( 'University "research"' === get_post_meta( $id, '_nupsg_title', true ), 'Editor metadata is sanitized and preserves quotes' );
    wp_set_current_user( 0 );
    $_POST['nupsg_nonce'] = wp_create_nonce( 'nupsg_save' );
    $_POST['nupsg']['title'] = 'Unauthorized change';
    NUPSG_Meta::save( $id, $post );
    $assert( 'University "research"' === get_post_meta( $id, '_nupsg_title', true ), 'Metadata save enforces edit_post capability' );
    wp_set_current_user( $users[0] );
    $_POST = array();
    delete_post_meta( $id, '_nupsg_title' );

    $GLOBALS['wp_query'] = new WP_Query( array( 'p' => $id ) );
    $GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
    $GLOBALS['post'] = $post;
    update_option( 'blog_public', '1' );
    update_post_meta( $id, '_nupsg_noindex', true );
    $robots = NUPSG_Frontend::robots( array( 'index' => true ) );
    $assert( ! empty( $robots['noindex'] ) && ! isset( $robots['index'] ), 'Per-article noindex overrides index directives' );
    $args = NUPSG_Frontend::sitemap_query( array( 'post_type' => 'post', 'fields' => 'ids', 'post__in' => array( $id ) ) );
    $assert( ! in_array( $id, get_posts( $args ), true ), 'Noindex articles are excluded from WordPress sitemaps' );
    delete_post_meta( $id, '_nupsg_noindex' );
    update_post_meta( $id, '_yoast_wpseo_meta-robots-noindex', '1' );
    $assert( ! in_array( $id, get_posts( $args ), true ), 'Legacy Yoast noindex also excludes sitemap entries' );
    update_post_meta( $id, '_nupsg_noindex', false );
    $assert( in_array( $id, get_posts( $args ), true ), 'Explicit plugin index setting overrides legacy noindex' );
    $settings = NUPSG_Settings::get(); $settings['llms'] = 1;
    update_option( NUPSG_Settings::OPTION, $settings );
    $assert( false !== strpos( NUPSG_Frontend::llms_text(), get_permalink( $id ) ), 'llms.txt includes public indexable articles' );
    update_post_meta( $id, '_nupsg_noindex', true );
    $assert( false === strpos( NUPSG_Frontend::llms_text(), get_permalink( $id ) ), 'llms.txt excludes noindex content' );
    update_post_meta( $id, '_nupsg_noindex', false );
    wp_update_post( array( 'ID' => $id, 'post_password' => 'test-only-password' ) );
    $assert( ! in_array( $id, get_posts( $args ), true ), 'Password-protected articles are excluded from sitemaps' );
    $assert( false === strpos( NUPSG_Frontend::llms_text(), get_permalink( $id ) ), 'Password-protected articles are excluded from llms.txt' );
    $GLOBALS['wp_query'] = new WP_Query( array( 'p' => $id ) );
    ob_start(); NUPSG_Frontend::head(); $head = ob_get_clean();
    $assert( '' === $head, 'Protected article contents never leak through head metadata' );
    wp_update_post( array( 'ID' => $id, 'post_password' => '' ) );
    update_option( 'blog_public', '0' );
    $assert( '' === NUPSG_Frontend::llms_text(), 'Site-wide indexing privacy disables llms.txt' );
    update_option( 'blog_public', '1' );

    $post = get_post( $id );
    $GLOBALS['post'] = $post;
    $GLOBALS['wp_query'] = new WP_Query( array( 'p' => $id ) );
    update_post_meta( $id, '_nupsg_description', 'A "quoted" description <script>alert(1)</script>' );
    update_post_meta( $id, '_nupsg_summary', 'A factual summary of the programme.' );
    ob_start(); NUPSG_Frontend::head(); $head = ob_get_clean();
    $assert( 1 === substr_count( $head, 'rel="canonical"' ), 'Exactly one plugin canonical is emitted' );
    $assert( false !== strpos( $head, 'property="og:title"' ) && false !== strpos( $head, 'name="twitter:card"' ), 'Open Graph and Twitter cards are emitted' );
    $assert( false === strpos( $head, '<script>alert(1)</script>' ), 'Metadata output escapes HTML injection' );
    preg_match( '#<script type="application/ld\+json">(.*?)</script>#s', $head, $json );
    $schema = json_decode( $json[1] ?? '', true );
    $assert( is_array( $schema ) && 5 === count( $schema['@graph'] ), 'JSON-LD contains valid publisher, website, page, article and breadcrumb nodes' );
    $article = $schema['@graph'][3];
    $assert( 'NewsArticle' === $article['@type'] && 'A factual summary of the programme.' === $article['abstract'], 'NewsArticle includes the editor-provided summary' );
    $assert( false === strpos( NUPSG_Frontend::expand_title( '%%title%% %%unknown%%', 'Example' ), '%%' ), 'Unknown Yoast title variables do not leak to output' );

    $settings['openseo_key'] = 'oseo_test_secret_not_real';
    $settings['openseo_project'] = '00000000-0000-4000-8000-000000000001';
    update_option( NUPSG_Settings::OPTION, $settings );
    $changed = $settings; $changed['openseo_url'] = 'https://other.example/mcp'; $changed['openseo_key'] = '';
    $assert( '' === NUPSG_Settings::sanitize( $changed )['openseo_key'], 'Changing the endpoint clears the saved credential' );
    $changed = $settings; $changed['openseo_key'] = '';
    $assert( $settings['openseo_key'] === NUPSG_Settings::sanitize( $changed )['openseo_key'], 'Blank key input preserves the saved credential' );
    $changed['logo'] = array( 'invalid' ); $changed['openseo_url'] = array( 'invalid' );
    $assert( is_string( NUPSG_Settings::sanitize( $changed )['openseo_url'] ), 'Malformed settings arrays cannot cause URL sanitization errors' );
    $assert( is_wp_error( NUPSG_OpenSEO::request( 'research', 'universidade', false ) ), 'Paid research requires explicit cost acknowledgement' );
    $assert( is_wp_error( NUPSG_OpenSEO::request( 'delete_project' ) ), 'Arbitrary OpenSEO tool calls are rejected' );
    $decoded = NUPSG_OpenSEO::decode( '{"jsonrpc":"2.0","id":2,"result":{"ok":true}}', 2 );
    $assert( ! empty( $decoded['ok'] ), 'MCP JSON responses decode correctly' );
    $decoded = NUPSG_OpenSEO::decode( "event: message\r\ndata: {\"jsonrpc\":\"2.0\",\"id\":2,\r\ndata: \"result\":{\"ok\":true}}\r\n\r\n", 2 );
    $assert( ! empty( $decoded['ok'] ), 'MCP multi-line SSE responses decode correctly' );
    $assert( is_wp_error( NUPSG_OpenSEO::decode( '{"id":99,"result":{}}', 2 ) ), 'MCP rejects mismatched response IDs' );
    $assert( is_wp_error( NUPSG_OpenSEO::decode( 'not json', 1 ) ), 'MCP rejects malformed responses' );
    $error = NUPSG_OpenSEO::decode( '{"id":1,"error":{"message":"oseo_test_secret_not_real rejected"}}', 1 );
    $assert( false === strpos( $error->get_error_message(), 'oseo_test_secret_not_real' ), 'MCP errors redact credentials' );
    $calls = array();
    $mock = static function ( $preempt, $args, $url ) use ( &$calls, $assert ) {
        if ( 'https://openseo.so/mcp' !== $url ) { return $preempt; }
        $body = json_decode( $args['body'], true );
        $calls[] = $body;
        $assert( 0 === $args['redirection'] && true === $args['reject_unsafe_urls'], 'MCP uses safe HTTP requests with redirects disabled' );
        $assert( false === strpos( $args['body'], 'post_content' ), 'No article body is sent to OpenSEO' );
        if ( 'notifications/initialized' === $body['method'] ) { return array( 'response' => array( 'code' => 202 ), 'headers' => array(), 'body' => '' ); }
        $result = 'initialize' === $body['method'] ? array( 'protocolVersion' => '2025-03-26', 'capabilities' => new stdClass(), 'serverInfo' => array( 'name' => 'test', 'version' => '1' ) ) : array( 'content' => array( array( 'type' => 'text', 'text' => 'Saved keywords' ) ), 'structuredContent' => array( 'rows' => array( array( 'keyword' => 'universidade', 'searchVolume' => 100 ) ) ) );
        return array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => wp_json_encode( array( 'jsonrpc' => '2.0', 'id' => $body['id'], 'result' => $result ) ) );
    };
    add_filter( 'pre_http_request', $mock, 10, 3 );
    $result = NUPSG_OpenSEO::request( 'keywords' );
    remove_filter( 'pre_http_request', $mock );
    $assert( ! is_wp_error( $result ) && 3 === count( $calls ), 'OpenSEO client completes initialize, initialized and tools/call' );
    $assert( 'list_saved_keywords' === $calls[2]['params']['name'], 'Saved-keyword requests use the verified upstream tool name' );
    $assert( ! empty( NUPSG_OpenSEO::request( 'keywords' )['cached'] ), 'OpenSEO results are cached without a second network request' );

    // Load the original theme analyzer too: both must coexist without a fatal.
    $legacy = WP_CONTENT_DIR . '/themes/noticiasupv3/includes/core/geo-analysis.php';
    if ( ! file_exists( $legacy ) ) { $legacy = dirname( __DIR__, 3 ) . '/themes/noticiasupv3/includes/core/geo-analysis.php'; }
    if ( file_exists( $legacy ) && ! function_exists( 'noticiasup_geo_analyze' ) ) {
        require_once $legacy;
        $legacy_report = noticiasup_geo_analyze( array( 'content' => $content, 'title' => $post->post_title, 'excerpt' => $post->post_excerpt, 'post_id' => $id ) );
        $assert( $legacy_report['score'] === $report['geo']['score'], 'Bundled GEO produces the same score as noticiasupv3' );
    }
    define( 'WPSEO_VERSION', 'test' );
    ob_start(); NUPSG_Frontend::head(); $head = ob_get_clean();
    $assert( '' === $head && 'Yoast title' === NUPSG_Frontend::title( 'Yoast title' ), 'Yoast coexistence disables duplicate metadata and title output' );
    $assert( '' === NUPSG_Frontend::llms_text(), 'llms.txt defers to the active SEO owner' );
    WP_CLI::success( "$checks integration assertions passed." );
} finally {
    $wpdb->query( 'ROLLBACK' );
    wp_cache_flush();
    wp_set_current_user( $original_user );
    $GLOBALS['post'] = $original_post;
    $GLOBALS['wp_query'] = $original_query;
    $GLOBALS['wp_the_query'] = $original_main_query;
    $_POST = array();
}
