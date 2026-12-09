<?php
defined( 'ABSPATH' ) || exit;

final class NUPSG_Settings {
    const OPTION = 'nupsg_settings';

    public static function defaults() {
        return array(
            'organization' => get_bloginfo( 'name' ),
            'logo' => '',
            'description' => get_bloginfo( 'description' ),
            'title_template' => '%%title%% %%sep%% %%sitename%%',
            'separator' => '–',
            'schema' => 1,
            'llms' => 0,
            'openseo_url' => 'https://openseo.so/mcp',
            'openseo_project' => '',
            'openseo_key' => '',
        );
    }

    public static function get( $key = null ) {
        $settings = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
        return null === $key ? $settings : ( $settings[ $key ] ?? '' );
    }

    public static function boot() {
        add_action( 'admin_init', static function () {
            register_setting( 'nupsg', self::OPTION, array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) ) );
        } );
    }

    public static function sanitize( $input ) {
        $input = is_array( $input ) ? $input : array();
        $input = array_filter( $input, 'is_scalar' );
        $old = self::get();
        $out = self::defaults();
        foreach ( array( 'organization', 'description', 'title_template', 'separator', 'openseo_project' ) as $key ) {
            $out[ $key ] = sanitize_text_field( $input[ $key ] ?? $out[ $key ] );
        }
        $out['logo'] = esc_url_raw( $input['logo'] ?? '', array( 'https', 'http' ) );
        foreach ( array( 'schema', 'llms' ) as $key ) {
            $out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
        }
        $url = esc_url_raw( $input['openseo_url'] ?? '', array( 'https' ) );
        $parts = wp_parse_url( $url );
        if ( $url && $parts && 'https' === ( $parts['scheme'] ?? '' ) && empty( $parts['user'] ) && empty( $parts['pass'] ) && empty( $parts['query'] ) && empty( $parts['fragment'] ) ) {
            $out['openseo_url'] = $url;
        } else {
            $out['openseo_url'] = $old['openseo_url'];
            add_settings_error( self::OPTION, 'endpoint', __( 'Use an HTTPS MCP endpoint without credentials, query parameters or fragments.', 'noticiasup-seo-geo' ) );
        }
        // Never forward an existing secret to a newly configured host.
        $same_endpoint = $out['openseo_url'] === $old['openseo_url'];
        $out['openseo_key'] = $same_endpoint ? $old['openseo_key'] : '';
        if ( ! empty( $input['clear_key'] ) ) {
            $out['openseo_key'] = '';
        } elseif ( ! empty( $input['openseo_key'] ) && is_string( $input['openseo_key'] ) ) {
            $out['openseo_key'] = sanitize_text_field( $input['openseo_key'] );
        }
        return $out;
    }

    public static function key() {
        return defined( 'NUPSG_OPENSEO_API_KEY' ) ? NUPSG_OPENSEO_API_KEY : self::get( 'openseo_key' );
    }

    public static function competitor() {
        if ( defined( 'WPSEO_VERSION' ) ) { return 'Yoast SEO'; }
        if ( defined( 'RANK_MATH_VERSION' ) ) { return 'Rank Math'; }
        if ( defined( 'AIOSEO_VERSION' ) ) { return 'All in One SEO'; }
        if ( defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) { return 'The SEO Framework'; }
        return '';
    }

    public static function post_types() {
        $types = get_post_types( array( 'public' => true ), 'names' );
        unset( $types['attachment'] );
        return array_values( apply_filters( 'nupsg_post_types', $types ) );
    }
}
