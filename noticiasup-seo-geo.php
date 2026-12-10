<?php
/**
 * Plugin Name: Notícias U.Porto SEO + GEO
 * Description: Search metadata, editorial SEO and GEO analysis, structured data and OpenSEO research for Notícias U.Porto.
 * Version: 1.6.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Pedro Candeias
 * Author URI: https://pedrocandeias.net
 * License: GPL-2.0-or-later
 * Text Domain: noticiasup-seo-geo
 * Domain Path: /languages
 */
defined( 'ABSPATH' ) || exit;

define( 'NUPSG_VERSION', '1.6.0' );
define( 'NUPSG_DIR', plugin_dir_path( __FILE__ ) );
define( 'NUPSG_URL', plugin_dir_url( __FILE__ ) );

add_action( 'init', static function () {
    load_plugin_textdomain( 'noticiasup-seo-geo', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}, 0 );

foreach ( array( 'geo-analysis', 'settings', 'meta', 'analysis', 'frontend', 'social', 'sitemaps', 'openseo', 'importer', 'help', 'previews', 'admin' ) as $module ) {
    require_once NUPSG_DIR . 'includes/' . $module . '.php';
}

add_action( 'plugins_loaded', static function () {
    NUPSG_Settings::boot();
    NUPSG_Meta::boot();
    NUPSG_Frontend::boot();
    NUPSG_Social::boot();
    NUPSG_Sitemaps::boot();
    NUPSG_Admin::boot();
    NUPSG_Importer::boot();
} );

// The theme's functions remain available, but this plugin owns the editor UI
// and score persistence. No theme files or existing metadata are modified.
add_action( 'after_setup_theme', static function () {
    foreach ( array(
        'admin_enqueue_scripts' => 'noticiasup_geo_admin_assets',
        'add_meta_boxes'        => 'noticiasup_geo_register_meta_box',
        'admin_init'            => 'noticiasup_geo_register_columns',
        'pre_get_posts'         => 'noticiasup_geo_sort_query',
    ) as $hook => $callback ) {
        remove_action( $hook, $callback );
    }
    remove_action( 'save_post', 'noticiasup_geo_save_score', 20 );
    remove_action( 'admin_menu', 'noticiasup_geo_add_menu', 20 );
}, 100 );
