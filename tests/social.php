<?php
/** Run with --skip-plugins --skip-themes against a disposable InnoDB database. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( 1 ); }
require_once dirname( __DIR__ ) . '/noticiasup-seo-geo.php';
NUPSG_Meta::register();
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
$wpdb->query( 'START TRANSACTION' );
try {
    wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );
    $id = wp_insert_post( array( 'post_title' => 'Social fixture', 'post_status' => 'publish', 'post_excerpt' => 'Article excerpt', 'post_author' => get_current_user_id() ) );
    $post = get_post( $id );
    $values = array( 'keywords' => 'ciência, Porto', 'social_title' => 'Shared title', 'social_description' => 'Shared description', 'social_image' => 'https://example.test/shared.jpg', 'social_keywords' => 'shared, keywords' );
    foreach ( NUPSG_Social::networks() as $network => $label ) {
        foreach ( array( 'title' => 'Título "' . $label . '"', 'description' => "Descrição $label\nSegunda linha.", 'image' => 'https://example.test/' . $network . '.jpg', 'keywords' => 'Porto, ciência, #' . $network ) as $field => $value ) {
            $values[ 'social_' . $network . '_' . $field ] = $value;
        }
    }
    $_POST = array( 'nupsg_nonce' => 'invalid', 'nupsg' => wp_slash( $values ) );
    NUPSG_Meta::save( $id, $post );
    $assert( ! metadata_exists( 'post', $id, '_nupsg_social_youtube_title' ), 'Social fields reject invalid save nonces' );
    $_POST['nupsg_nonce'] = wp_create_nonce( 'nupsg_save' );
    NUPSG_Meta::save( $id, $post );
    foreach ( NUPSG_Social::networks() as $network => $label ) {
        $data = NUPSG_Social::data( $post, $network );
        foreach ( $data as $field => $value ) {
            $assert( $values[ 'social_' . $network . '_' . $field ] === $value, "$label $field saves independently with Unicode and quotes" );
        }
    }
    $assert( array() === NUPSG_Social::data( $post, 'unknown' ), 'Unknown networks are rejected' );
    $assert( '' === NUPSG_Meta::sanitize( 'social_youtube_image', 'javascript:alert(1)' ), 'Unsafe image protocols are rejected' );
    $assert( '' === NUPSG_Meta::sanitize( 'social_youtube_title', array( 'bad' ) ), 'Malformed network values are rejected' );
    $assert( 'Plain' === NUPSG_Meta::sanitize( 'social_youtube_title', '<b>Plain</b>' ), 'Social title HTML is removed' );
    $fields = get_registered_meta_keys( 'post', 'post' );
    $assert( ! empty( $fields['_nupsg_social_youtube_title']['show_in_rest'] ), 'Network fields are registered for REST editing' );
    wp_set_current_user( 0 );
    $auth = $fields['_nupsg_social_youtube_title']['auth_callback'];
    $assert( ! $auth( false, '_nupsg_social_youtube_title', $id ), 'REST network fields require edit permission' );
    $_POST['nupsg']['social_youtube_title'] = 'Unauthorized change';
    NUPSG_Meta::save( $id, $post );
    $assert( $values['social_youtube_title'] === NUPSG_Meta::get( $id, 'social_youtube_title' ), 'Unauthorized form edits cannot overwrite network values' );
    update_post_meta( $id, '_nupsg_social_instagram_title', '' );
    $assert( 'Shared title' === NUPSG_Social::data( $post, 'instagram' )['title'], 'Cleared network fields inherit shared defaults' );
    update_post_meta( $id, '_nupsg_social_keywords', '' );
    update_post_meta( $id, '_nupsg_social_instagram_keywords', '' );
    $assert( 'ciência, Porto' === NUPSG_Social::data( $post, 'instagram' )['keywords'], 'Social keywords fall back to article keywords' );
    $GLOBALS['wp_query'] = new WP_Query( array( 'p' => $id ) );
    $GLOBALS['post'] = $post;
    ob_start(); NUPSG_Frontend::head(); $head = ob_get_clean();
    $assert( false !== strpos( $head, 'content="https://example.test/facebook.jpg"' ) && false !== strpos( $head, 'content="https://example.test/x.jpg"' ), 'Standalone cards emit independent Facebook and X images' );
    $assert( 1 === substr_count( $head, 'property="og:image"' ) && 1 === substr_count( $head, 'name="twitter:image"' ), 'Each card contains exactly one image' );
    $assert( false === strpos( $head, 'youtube.jpg' ) && false === strpos( $head, 'name="keywords"' ), 'Publishing-only images and keyword tags do not leak into link metadata' );
    $graph = NUPSG_Frontend::schema( $post, NUPSG_Frontend::data( $post ) );
    $assert( 'ciência, Porto' === $graph['@graph'][3]['keywords'], 'Article topics appear in structured data' );
    $presentation = (object) array( 'model' => (object) array( 'object_id' => $id ), 'open_graph_images' => array( array( 'url' => 'old.jpg', 'width' => 999 ) ) );
    $result = NUPSG_Social::yoast( $presentation );
    $assert( array( array( 'url' => 'https://example.test/facebook.jpg' ) ) === $result->open_graph_images, 'Yoast replaces old image dimensions and extra images together' );
    $assert( 'https://example.test/x.jpg' === $result->twitter_image && 'summary_large_image' === $result->twitter_card, 'Yoast receives the separate X image and large card' );
    $assert( $values['social_facebook_title'] === $result->open_graph_title && $values['social_x_title'] === $result->twitter_title, 'Yoast receives independent social text' );
    update_post_meta( $id, '_nupsg_social_title', '' );
    update_post_meta( $id, '_nupsg_social_x_title', '' );
    $lazy = new class( $id ) extends stdClass {
        public $model;
        public $open_graph_title = 'Original Yoast title';
        public function __construct( $id ) { $this->model = (object) array( 'object_id' => $id ); }
        public function __isset( $name ) { return 0 === strpos( $name, 'twitter_' ); }
        public function __get( $name ) { return 'twitter_title' === $name ? $this->open_graph_title : ''; }
    };
    $assert( 'Original Yoast title' === NUPSG_Social::yoast( $lazy )->twitter_title, 'Facebook-only overrides cannot leak into lazy Yoast X defaults' );
    wp_update_post( array( 'ID' => $id, 'post_password' => 'secret' ) );
    $GLOBALS['wp_query'] = new WP_Query( array( 'p' => $id ) );
    $protected = (object) array( 'model' => (object) array( 'object_id' => $id ), 'open_graph_title' => 'Protected' );
    $assert( 'Protected' === NUPSG_Social::yoast( $protected )->open_graph_title, 'Yoast bridge does not disclose password-protected details' );
    delete_post_meta( $id, '_nupsg_social_x_title' );
    update_post_meta( $id, '_yoast_wpseo_twitter-title', 'Legacy X title' );
    $assert( 'Legacy X title' === NUPSG_Social::data( $post, 'x' )['title'], 'Legacy Yoast Twitter fields are read as X defaults' );
    $plan = array_column( NUPSG_Importer::plan( $post ), null, 'field' );
    $assert( 'eligible' === $plan['social_x_title']['status'], 'Yoast importer includes new X destinations' );
    wp_update_post( array( 'ID' => $id, 'post_password' => '' ) );
    $post = get_post( $id );
    $GLOBALS['wp_query'] = new WP_Query( array( 'p' => $id ) );
    $attachment = wp_insert_attachment( array( 'post_title' => 'Featured fixture', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ) );
    update_post_meta( $attachment, '_wp_attached_file', 'featured-fixture.jpg' );
    wp_update_attachment_metadata( $attachment, array( 'file' => 'featured-fixture.jpg', 'width' => 1200, 'height' => 630 ) );
    set_post_thumbnail( $id, $attachment );
    $featured = get_the_post_thumbnail_url( $id, 'full' );
    $assert( (bool) $featured, 'Fixture has a valid WordPress featured image' );
    update_post_meta( $id, '_nupsg_social_image', '' );
    foreach ( NUPSG_Social::networks() as $network => $label ) {
        update_post_meta( $id, '_nupsg_social_' . $network . '_image', '' );
        $assert( $featured === NUPSG_Social::data( $post, $network )['image'], "$label uses the featured image when social images are blank" );
    }
    ob_start(); NUPSG_Frontend::head(); $head = ob_get_clean();
    $assert( 2 === substr_count( $head, 'content="' . esc_attr( $featured ) . '"' ), 'Standalone Open Graph and X cards use the featured image' );
    $result = NUPSG_Social::yoast( (object) array( 'model' => (object) array( 'object_id' => $id ), 'twitter_image' => 'https://example.test/stale.jpg' ) );
    $assert( $featured === $result->open_graph_images[0]['url'] && $featured === $result->twitter_image, 'Yoast cards replace stale images with the featured-image fallback' );
    update_post_meta( $id, '_nupsg_social_image', 'https://example.test/shared.jpg' );
    $assert( 'https://example.test/shared.jpg' === NUPSG_Social::data( $post, 'youtube' )['image'], 'A defined shared image takes precedence over the featured image' );
    update_post_meta( $id, '_nupsg_social_image', '' );
    update_post_meta( $attachment, '_wp_attached_file', 'changed-featured.jpg' );
    $assert( get_the_post_thumbnail_url( $id, 'full' ) === NUPSG_Social::data( $post, 'youtube' )['image'] && '' === NUPSG_Meta::get( $id, 'social_youtube_image' ), 'The featured fallback stays dynamic and is not copied into overrides' );
    delete_post_thumbnail( $id );
    $assert( '' === NUPSG_Social::data( $post, 'youtube' )['image'], 'No featured or social image produces an empty image value' );
    WP_CLI::success( "$checks social assertions passed." );
} finally {
    $wpdb->query( 'ROLLBACK' ); wp_cache_flush(); $_POST = array();
}
