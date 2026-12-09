<?php
/** Run with WP-CLI against a disposable, transactional WordPress database. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( 1 ); }
require_once dirname( __DIR__ ) . '/noticiasup-seo-geo.php';
NUPSG_Meta::register();
global $wpdb;
foreach ( array( $wpdb->posts, $wpdb->postmeta, $wpdb->options, $wpdb->users, $wpdb->usermeta ) as $table ) {
    $info = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ) );
    if ( ! $info || 'InnoDB' !== $info->Engine ) { WP_CLI::error( 'Use a disposable test database with InnoDB tables.' ); }
}
$wpdb->query( 'START TRANSACTION' );
$checks = 0;
$assert = static function ( $ok, $message ) use ( &$checks ) {
    if ( ! $ok ) { throw new RuntimeException( $message ); }
    ++$checks; WP_CLI::log( 'PASS ' . $message );
};
$finish = static function ( $job ) {
    for ( $i = 0; $i < 20 && in_array( $job['phase'], array( 'preview', 'import' ), true ); ++$i ) {
        $job = NUPSG_Importer::handle( 'step', $job['id'] );
        if ( is_wp_error( $job ) ) { throw new RuntimeException( $job->get_error_message() ); }
    }
    return $job;
};
$original_user = get_current_user_id();
try {
    $admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0];
    wp_set_current_user( $admin );
    delete_option( NUPSG_Importer::OPTION ); delete_option( NUPSG_Importer::LOCK );
    $ids = array();
    for ( $i = 0; $i < 25; ++$i ) {
        $id = wp_insert_post( array( 'post_title' => 'Importer fixture ' . $i, 'post_status' => 'draft', 'post_author' => $admin, 'post_content' => str_repeat( 'Palavra de teste. ', 15 ) ) );
        $ids[] = $id;
        update_post_meta( $id, '_yoast_wpseo_focuskw', 'Universidade do Porto ' . $i );
    }
    $id = $ids[0];
    $source = array(
        'title' => '%%title%% %%sep%% %%sitename%%', 'metadesc' => 'Resumo com "aspas" e ação portuguesa.',
        'canonical' => 'https://example.test/noticia/', 'meta-robots-noindex' => '1', 'meta-robots-nofollow' => '0',
        'opengraph-title' => 'Título social', 'opengraph-description' => 'Descrição social', 'opengraph-image' => 'https://example.test/photo.jpg',
        'schema_article_type' => 'NewsArticle',
    );
    foreach ( $source as $key => $value ) { update_post_meta( $id, '_yoast_wpseo_' . $key, wp_slash( $value ) ); }
    update_post_meta( $ids[1], '_yoast_wpseo_metadesc', 'Keep the cleared destination' );
    update_post_meta( $ids[1], '_nupsg_description', '' );
    update_post_meta( $ids[1], '_nupsg_keyword', 'Existing custom keyword' );
    update_post_meta( $ids[1], '_yoast_wpseo_meta-robots-noindex', '1' );
    update_post_meta( $ids[1], '_nupsg_noindex', false );
    update_post_meta( $ids[2], '_yoast_wpseo_meta-robots-noindex', '0' );
    update_post_meta( $ids[2], '_yoast_wpseo_schema_article_type', 'BlogPosting' );
    update_post_meta( $ids[3], '_yoast_wpseo_canonical', 'javascript:alert(1)' );
    update_post_meta( $ids[3], '_yoast_wpseo_opengraph-title', '%%unknown%%' );
    update_post_meta( $ids[4], '_yoast_wpseo_meta-robots-noindex', '2' );
    update_post_meta( $ids[4], '_yoast_wpseo_schema_article_type', 'None' );
    update_post_meta( $ids[5], '_yoast_wpseo_title', array( 'invalid' ) );
    $assert( '' === NUPSG_Meta::get( $ids[5], 'title' ), 'Malformed legacy values cannot break score refreshes' );
    $source_before = get_post_meta( $id );

    wp_set_current_user( 0 );
    $assert( is_wp_error( NUPSG_Importer::handle( 'preview' ) ), 'Anonymous users cannot start an import' );
    $assert( is_wp_error( NUPSG_Importer::handle( 'status' ) ), 'Anonymous users cannot read import reports' );
    wp_set_current_user( $admin );
    $assert( is_wp_error( NUPSG_Importer::handle( 'import', 'missing' ) ), 'Import requires an existing preview' );
    $assert( is_wp_error( NUPSG_Importer::handle( 'delete_yoast' ) ), 'Unknown import operations are rejected' );
    add_option( NUPSG_Importer::LOCK, array( 'time' => time(), 'token' => 'other-request' ), '', false );
    $assert( 'busy' === NUPSG_Importer::handle( 'preview' )->get_error_code(), 'Concurrent import requests are serialized' );
    update_option( NUPSG_Importer::LOCK, array( 'time' => time() - 301, 'token' => 'expired-request' ), false );
    $job = NUPSG_Importer::handle( 'preview' );
    $assert( is_array( $job ) && 'preview' === $job['phase'], 'Expired locks can be recovered' );
    $assert( is_wp_error( NUPSG_Importer::handle( 'step', 'stale-job' ) ), 'Stale browser tabs cannot advance a different job' );
    $assert( is_wp_error( NUPSG_Importer::handle( 'import', $job['id'] ) ), 'Incomplete previews cannot be imported' );
    $new = wp_insert_post( array( 'post_title' => 'Created after preview started', 'post_status' => 'draft', 'post_author' => $admin ) );
    update_post_meta( $new, '_yoast_wpseo_focuskw', 'Later article' );
    $job = NUPSG_Importer::handle( 'step', $job['id'] );
    $assert( 20 === $job['counts']['posts'] && 'preview' === $job['phase'], 'The first request processes exactly one bounded batch' );
    $assert( $job['cursor'] === NUPSG_Importer::handle( 'status' )['cursor'], 'Progress survives between requests' );
    $job = $finish( $job );
    $assert( 25 === $job['counts']['posts'] && 'ready' === $job['phase'], 'Preview resumes to completion and excludes later articles' );
    $assert( ! metadata_exists( 'post', $id, '_nupsg_title' ), 'Preview never copies article metadata' );
    $assert( 3 === $job['counts']['preserved'], 'Preview identifies existing text, empty and false destinations' );
    $assert( isset( $job['reasons']['inherited_indexing'], $job['reasons']['unsupported_schema'], $job['reasons']['unresolved_template'], $job['reasons']['invalid_value'] ), 'Skipped indexing defaults, schema, templates and invalid values are reported' );

    // Simulate an editorial change after preview: import must re-check it.
    update_post_meta( $ids[6], '_nupsg_keyword', 'Edited after preview' );
    $job = $finish( NUPSG_Importer::handle( 'import', $job['id'] ) );
    $assert( 'complete' === $job['phase'] && $job['counts']['imported'] > 25, 'Import completes and reports copied fields' );
    $assert( $source['title'] === get_post_meta( $id, '_nupsg_title', true ), 'Supported title variables remain dynamic' );
    $assert( $source['metadesc'] === get_post_meta( $id, '_nupsg_description', true ), 'Descriptions preserve quotes and Unicode' );
    $assert( '1' === get_post_meta( $id, '_nupsg_noindex', true ), 'Explicit Yoast noindex is copied' );
    $assert( metadata_exists( 'post', $id, '_nupsg_nofollow' ) && ! get_post_meta( $id, '_nupsg_nofollow', true ), 'Explicit follow is copied as false' );
    $assert( metadata_exists( 'post', $ids[4], '_nupsg_noindex' ) && ! get_post_meta( $ids[4], '_nupsg_noindex', true ), 'Yoast index value 2 becomes false, not true' );
    $assert( ! metadata_exists( 'post', $ids[2], '_nupsg_noindex' ), 'Inherited indexing is not frozen as an explicit setting' );
    $assert( 'WebPage' === get_post_meta( $ids[4], '_nupsg_schema_type', true ), 'Yoast no-article schema maps to WebPage' );
    $assert( $source['opengraph-image'] === get_post_meta( $id, '_nupsg_social_image', true ), 'Social image URLs are copied' );
    $assert( '' === get_post_meta( $ids[1], '_nupsg_description', true ) && 'Existing custom keyword' === get_post_meta( $ids[1], '_nupsg_keyword', true ) && ! get_post_meta( $ids[1], '_nupsg_noindex', true ), 'Existing values, including cleared and false fields, stay unchanged' );
    $assert( 'Edited after preview' === get_post_meta( $ids[6], '_nupsg_keyword', true ), 'Changes made after preview are protected at import time' );
    $assert( ! metadata_exists( 'post', $new, '_nupsg_keyword' ), 'The import respects the preview ID boundary' );
    $assert( metadata_exists( 'post', $id, '_nupsg_seo_score' ), 'Imported articles receive fresh analysis scores' );
    foreach ( $source_before as $key => $value ) {
        if ( 0 === strpos( $key, '_yoast_' ) ) { $assert( $value === get_post_meta( $id, $key ), 'Source is preserved: ' . $key ); }
    }
    $job = $finish( NUPSG_Importer::handle( 'preview' ) );
    $job = $finish( NUPSG_Importer::handle( 'import', $job['id'] ) );
    $assert( 1 === $job['counts']['imported'], 'A repeat run copies only the later article' );
    $job = $finish( NUPSG_Importer::handle( 'preview' ) );
    $job = $finish( NUPSG_Importer::handle( 'import', $job['id'] ) );
    $assert( 0 === $job['counts']['imported'], 'Repeating an import is idempotent' );

    // Controlled failure: retries must not overwrite previously completed fields.
    delete_post_meta( $ids[0], '_nupsg_keyword' );
    $block = static function ( $check, $object_id, $key ) use ( $ids ) { return $object_id === $ids[0] && '_nupsg_keyword' === $key ? false : $check; };
    $job = $finish( NUPSG_Importer::handle( 'preview' ) );
    $job = NUPSG_Importer::handle( 'import', $job['id'] );
    add_filter( 'add_post_metadata', $block, 10, 3 );
    $failed = NUPSG_Importer::handle( 'step', $job['id'] );
    remove_filter( 'add_post_metadata', $block );
    $assert( is_wp_error( $failed ) && 0 === NUPSG_Importer::handle( 'status' )['cursor'], 'Failed writes do not advance past the affected article' );
    $job = $finish( NUPSG_Importer::handle( 'status' ) );
    $assert( 'complete' === $job['phase'] && 1 === $job['counts']['imported'], 'An interrupted import resumes safely' );

    delete_post_meta( $ids[0], '_nupsg_keyword' );
    $deny = static function ( $caps, $cap, $user_id, $args ) use ( $ids ) { return 'edit_post' === $cap && (int) ( $args[0] ?? 0 ) === $ids[0] ? array( 'do_not_allow' ) : $caps; };
    add_filter( 'map_meta_cap', $deny, 10, 4 );
    $job = $finish( NUPSG_Importer::handle( 'preview' ) );
    $job = $finish( NUPSG_Importer::handle( 'import', $job['id'] ) );
    remove_filter( 'map_meta_cap', $deny );
    $assert( 1 === $job['counts']['denied'] && ! metadata_exists( 'post', $ids[0], '_nupsg_keyword' ), 'Per-article edit permissions are enforced' );

    // Stub only the optional Yoast renderer to test the adapter independently.
    if ( ! function_exists( 'wpseo_replace_vars' ) ) {
        function wpseo_replace_vars( $text, $post ) { return str_replace( '%%category%%', 'Ciência', $text ); }
    }
    update_post_meta( $ids[7], '_yoast_wpseo_metadesc', 'Notícias de %%category%%' );
    $plan = array_column( NUPSG_Importer::plan( get_post( $ids[7] ) ), null, 'field' );
    $assert( 'Notícias de Ciência' === $plan['description']['value'] && $plan['description']['resolved'], 'Unsupported templates can be resolved to a reported text snapshot' );

    add_filter( 'wp_doing_ajax', '__return_true' );
    $die = static function () { return static function () { throw new RuntimeException( 'nonce_rejected' ); }; };
    add_filter( 'wp_die_ajax_handler', $die );
    $_REQUEST['nonce'] = 'invalid'; $_POST['operation'] = 'preview';
    $rejected = false;
    try { NUPSG_Importer::ajax(); } catch ( RuntimeException $error ) { $rejected = 'nonce_rejected' === $error->getMessage(); }
    remove_filter( 'wp_die_ajax_handler', $die ); remove_filter( 'wp_doing_ajax', '__return_true' );
    $assert( $rejected, 'AJAX importer rejects invalid nonces' );
    WP_CLI::success( "$checks importer assertions passed." );
} finally {
    $wpdb->query( 'ROLLBACK' ); wp_cache_flush(); wp_set_current_user( $original_user );
    $_POST = array(); $_REQUEST = array();
}
