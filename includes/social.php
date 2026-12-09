<?php
defined( 'ABSPATH' ) || exit;

/** Network publishing details; public link cards use Open Graph and X tags. */
final class NUPSG_Social {
    public static function networks() {
        return array( 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'x' => 'X', 'threads' => 'Threads', 'bluesky' => 'Bluesky', 'mastodon' => 'Mastodon', 'tiktok' => 'TikTok', 'youtube' => 'YouTube' );
    }

    public static function boot() {
        add_filter( 'wpseo_frontend_presentation', array( __CLASS__, 'yoast' ), 20 );
    }

    /** Explicit plugin values only, so Yoast keeps its defaults until edited here. */
    public static function override( $id, $network, $field ) {
        foreach ( array( 'social_' . $network . '_' . $field, 'social_' . $field ) as $name ) {
            $value = get_post_meta( $id, NUPSG_Meta::PREFIX . $name, true );
            if ( is_scalar( $value ) && '' !== (string) $value ) { return NUPSG_Meta::sanitize( $name, $value ); }
        }
        return '';
    }

    /** Resolved values for editor previews and future publishing integrations. */
    public static function data( $post, $network ) {
        $post = get_post( $post );
        if ( ! $post || ! isset( self::networks()[ $network ] ) ) { return array(); }
        $base = NUPSG_Frontend::data( $post );
        $values = array(
            'title' => $base['social_title'] ?: $base['title'],
            'description' => $base['social_description'] ?: $base['description'],
            'image' => $base['image'] ?: '',
            'keywords' => NUPSG_Meta::get( $post->ID, 'social_keywords' ) ?: ( NUPSG_Meta::get( $post->ID, 'keywords' ) ?: NUPSG_Meta::get( $post->ID, 'keyword' ) ),
        );
        foreach ( $values as $field => $fallback ) {
            $values[ $field ] = NUPSG_Meta::get( $post->ID, 'social_' . $network . '_' . $field ) ?: $fallback;
        }
        return $values;
    }

    /** Let Yoast render one set of tags, including newly selected images. */
    public static function yoast( $presentation ) {
        $post = is_singular() ? get_queried_object() : null;
        if ( ! $post instanceof WP_Post || is_preview() || is_feed() || post_password_required( $post ) || ! is_post_publicly_viewable( $post ) || ! in_array( $post->post_type, NUPSG_Settings::post_types(), true ) ) { return $presentation; }
        if ( ! is_object( $presentation ) || (int) ( $presentation->model->object_id ?? 0 ) !== $post->ID ) { return $presentation; }
        // Resolve Yoast's X defaults before changing Open Graph. A Facebook-only
        // override must not become X's default through Yoast's lazy getters.
        foreach ( array( 'title', 'description', 'image', 'card' ) as $field ) {
            $property = 'twitter_' . $field;
            $presentation->$property = $presentation->$property ?? '';
        }
        foreach ( array( 'facebook' => 'open_graph', 'x' => 'twitter' ) as $network => $prefix ) {
            foreach ( array( 'title', 'description', 'image' ) as $field ) {
                $value = self::override( $post->ID, $network, $field );
                // Use the same image fallback as standalone cards and publishing
                // details, even when Yoast has cached an older image selection.
                if ( 'image' === $field ) { $value = self::data( $post, $network )['image']; }
                if ( '' === $value ) { continue; }
                if ( 'open_graph' === $prefix && 'image' === $field ) {
                    // Replacing the complete image avoids old dimensions/extra images.
                    $presentation->open_graph_images = array( array( 'url' => $value ) );
                } else {
                    $presentation->{ $prefix . '_' . $field } = $value;
                    if ( 'twitter' === $prefix && 'image' === $field ) { $presentation->twitter_card = 'summary_large_image'; }
                }
            }
        }
        return $presentation;
    }
}
