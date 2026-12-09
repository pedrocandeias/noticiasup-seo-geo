<?php
defined( 'ABSPATH' ) || exit;

final class NUPSG_Meta {
    const PREFIX = '_nupsg_';

    public static function fields() {
        $fields = array(
            'title' => 'text', 'description' => 'textarea', 'keyword' => 'text',
            'keywords' => 'text', 'social_keywords' => 'text',
            'canonical' => 'url', 'noindex' => 'boolean', 'nofollow' => 'boolean',
            'social_title' => 'text', 'social_description' => 'textarea', 'social_image' => 'url',
            'summary' => 'textarea', 'schema_type' => 'schema',
        );
        foreach ( NUPSG_Social::networks() as $network => $label ) {
            foreach ( array( 'title' => 'text', 'description' => 'textarea', 'image' => 'url', 'keywords' => 'text' ) as $field => $kind ) {
                $fields[ 'social_' . $network . '_' . $field ] = $kind;
            }
        }
        return $fields;
    }

    public static function boot() {
        add_action( 'init', array( __CLASS__, 'register' ), 30 );
        add_action( 'save_post', array( __CLASS__, 'save' ), 30, 2 );
        add_action( 'wp_after_insert_post', array( __CLASS__, 'score' ), 30, 2 );
        // REST meta is saved after save_post; refresh after that final write too.
        add_action( 'init', static function () {
            foreach ( NUPSG_Settings::post_types() as $type ) {
                add_action( 'rest_after_insert_' . $type, static function ( $post ) { self::score( $post->ID, $post ); }, 30 );
            }
        }, 40 );
    }

    public static function register() {
        foreach ( NUPSG_Settings::post_types() as $type ) {
            foreach ( self::fields() as $name => $kind ) {
                register_post_meta( $type, self::PREFIX . $name, array(
                    'single' => true,
                    'type' => 'boolean' === $kind ? 'boolean' : 'string',
                    'show_in_rest' => true,
                    'sanitize_callback' => static function ( $value ) use ( $name ) { return self::sanitize( $name, $value ); },
                    'auth_callback' => static function ( $allowed, $key, $id ) { return current_user_can( 'edit_post', $id ); },
                ) );
            }
        }
    }

    public static function sanitize( $name, $value ) {
        if ( ! is_scalar( $value ) && null !== $value ) { return ''; }
        $kind = self::fields()[ $name ] ?? 'text';
        if ( 'boolean' === $kind ) { return in_array( $value, array( true, 1, '1' ), true ); }
        if ( 'url' === $kind ) { return esc_url_raw( $value, array( 'http', 'https' ) ); }
        if ( 'schema' === $kind ) { return in_array( $value, array( 'NewsArticle', 'Article', 'WebPage' ), true ) ? $value : ''; }
        return 'textarea' === $kind ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
    }

    public static function get( $id, $name ) {
        if ( metadata_exists( 'post', $id, self::PREFIX . $name ) ) {
            $value = get_post_meta( $id, self::PREFIX . $name, true );
            return is_scalar( $value ) ? $value : '';
        }
        // Read-through migration: no destructive import, and deliberate empty
        // plugin values override legacy fields.
        $yoast = self::yoast_fields();
        if ( isset( $yoast[ $name ] ) ) {
            $value = get_post_meta( $id, '_yoast_wpseo_' . $yoast[ $name ], true );
            if ( ! is_scalar( $value ) ) { return ''; }
            return in_array( $name, array( 'noindex', 'nofollow' ), true ) ? ( '1' === (string) $value ) : $value;
        }
        return '';
    }

    public static function yoast_fields() {
        return array(
            'title' => 'title', 'description' => 'metadesc', 'keyword' => 'focuskw',
            'canonical' => 'canonical', 'noindex' => 'meta-robots-noindex', 'nofollow' => 'meta-robots-nofollow',
            'social_title' => 'opengraph-title', 'social_description' => 'opengraph-description', 'social_image' => 'opengraph-image',
            'social_x_title' => 'twitter-title', 'social_x_description' => 'twitter-description', 'social_x_image' => 'twitter-image',
        );
    }

    public static function save( $id, $post ) {
        if ( wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) { return; }
        if ( ! in_array( $post->post_type, NUPSG_Settings::post_types(), true ) || ! current_user_can( 'edit_post', $id ) ) { return; }
        if ( ! isset( $_POST['nupsg_nonce'] ) || ! is_string( $_POST['nupsg_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nupsg_nonce'] ) ), 'nupsg_save' ) ) { return; }
        $input = isset( $_POST['nupsg'] ) && is_array( $_POST['nupsg'] ) ? wp_unslash( $_POST['nupsg'] ) : array();
        foreach ( self::fields() as $name => $kind ) {
            if ( array_key_exists( $name, $input ) || 'boolean' === $kind ) {
                update_post_meta( $id, self::PREFIX . $name, wp_slash( self::sanitize( $name, $input[ $name ] ?? false ) ) );
            }
        }
    }

    public static function score( $id, $post ) {
        if ( ! $post || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || in_array( $post->post_status, array( 'auto-draft', 'trash', 'inherit' ), true ) || ! in_array( $post->post_type, NUPSG_Settings::post_types(), true ) ) { return; }
        $report = NUPSG_Analysis::post( $post );
        update_post_meta( $id, '_nupsg_seo_score', $report['seo']['score'] );
        nupsg_geo_store( $id, $report['geo'] );
    }
}
