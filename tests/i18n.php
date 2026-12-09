<?php
/** Run with the plugin active, after init. Read-only; pt_PT core language installed. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( 1 ); }
$checks = 0;
$assert = static function ( $ok, $message ) use ( &$checks ) {
    if ( ! $ok ) { throw new RuntimeException( $message ); }
    ++$checks; WP_CLI::log( 'PASS ' . $message );
};
$switched = switch_to_locale( 'pt_PT' );
try {
    $assert( 'pt_PT' === get_locale(), 'European Portuguese locale is available' );
    $assert( 'Definições' === __( 'Settings', 'noticiasup-seo-geo' ), 'Bundled translation loads through WordPress' );
    $assert( 'Redes sociais' === __( 'Social', 'noticiasup-seo-geo' ), 'Social editor labels use Portuguese' );
    $assert( 'A processar…' === __( 'Working…', 'noticiasup-seo-geo' ), 'JavaScript status source is translated' );
    $assert( '1 palavra' === sprintf( _n( '%d palavra', '%d palavras', 1, 'noticiasup-seo-geo' ), 1 ), 'Portuguese singular is correct' );
    $assert( '0 palavras' === sprintf( _n( '%d palavra', '%d palavras', 0, 'noticiasup-seo-geo' ), 0 ), 'Portuguese zero uses the plural' );
    $assert( '2 palavras' === sprintf( _n( '%d palavra', '%d palavras', 2, 'noticiasup-seo-geo' ), 2 ), 'Portuguese plural is correct' );
    $assert( false !== strpos( __( 'Leave blank for the title template. Supports %%title%%, %%sitename%% and %%sep%%.', 'noticiasup-seo-geo' ), '%%sitename%%' ), 'SEO template tokens stay intact' );
    $assert( '120 caracteres' === sprintf( __( '%d characters', 'noticiasup-seo-geo' ), 120 ), 'Translated format placeholders work' );
    ob_start(); NUPSG_Importer::page(); $html = ob_get_clean();
    $assert( false !== strpos( $html, 'Importar do Yoast SEO' ), 'Importer heading is translated' );
    preg_match( '/data-labels="([^"]+)"/', $html, $match );
    $labels = json_decode( html_entity_decode( $match[1], ENT_QUOTES, 'UTF-8' ), true );
    $assert( 'Campos copiados' === $labels['imported'] && 'Título SEO' === $labels['fields']['title'], 'Dynamic importer counts and field names are translated' );
    $plugin = get_plugin_data( NUPSG_DIR . 'noticiasup-seo-geo.php', false );
    $assert( 'Pedro Candeias' === $plugin['AuthorName'], 'Plugin credits Pedro Candeias' );
    $assert( 0 === strpos( $plugin['Description'], 'Metadados de pesquisa' ), 'Plugin description is translated' );
    $english = switch_to_locale( 'en_US' );
    try { $assert( 'Settings' === __( 'Settings', 'noticiasup-seo-geo' ), 'English fallback works after switching locale' ); }
    finally { if ( $english ) { restore_previous_locale(); } }
    $assert( 'Definições' === __( 'Settings', 'noticiasup-seo-geo' ), 'Portuguese returns after restoring locale' );
    WP_CLI::success( "$checks translation assertions passed." );
} finally { if ( $switched ) { restore_previous_locale(); } }
