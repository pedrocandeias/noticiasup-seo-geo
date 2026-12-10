<?php
defined( 'ABSPATH' ) || exit;

/** Local illustrations of search results and social publishing details. */
final class NUPSG_Previews {
    public static function data( $post ) {
        $sample = get_sample_permalink( $post->ID );
        return array(
            'siteName' => get_bloginfo( 'name' ),
            'tagline' => get_bloginfo( 'description' ),
            'titleTemplate' => NUPSG_Settings::get( 'title_template' ),
            'separator' => NUPSG_Settings::get( 'separator' ),
            'permalink' => get_permalink( $post ),
            'permalinkTemplate' => $sample[0],
            'slug' => $sample[1],
            'featuredId' => (int) get_post_thumbnail_id( $post ),
            'featuredImage' => get_the_post_thumbnail_url( $post, 'full' ) ?: '',
            'searchVisible' => (bool) get_option( 'blog_public' ),
            'initial' => array( 'title' => $post->post_title, 'excerpt' => $post->post_excerpt, 'description' => NUPSG_Frontend::plain_description( $post->post_excerpt ?: $post->post_content ) ),
        );
    }

    public static function labels() {
        return array(
            'noImage' => __( 'No image selected', 'noticiasup-seo-geo' ),
            'imageUnavailable' => __( 'Image could not be loaded', 'noticiasup-seo-geo' ),
            'articleTitle' => __( 'Article title', 'noticiasup-seo-geo' ),
            'articleDescription' => __( 'Add a description or excerpt to preview the text.', 'noticiasup-seo-geo' ),
            'networkImage' => __( 'Network image', 'noticiasup-seo-geo' ),
            'sharedImage' => __( 'Shared social image', 'noticiasup-seo-geo' ),
            'featuredImage' => __( 'Featured image', 'noticiasup-seo-geo' ),
            'linkNote' => __( 'Approximate link preview using your saved or unsaved fields. The network may crop images or display different text.', 'noticiasup-seo-geo' ),
            'manualNote' => __( 'Manual publishing mockup. These fields must be copied to the network. Link previews on other networks may use the Facebook / Open Graph values.', 'noticiasup-seo-geo' ),
            'youtubeNote' => __( 'Video publishing mockup. Copy the title and description and upload the thumbnail in YouTube; this does not change or publish a video.', 'noticiasup-seo-geo' ),
        );
    }

    private static function devices( $id ) {
        echo '<div class="nupsg-device-switch" role="group" aria-label="' . esc_attr__( 'Preview device', 'noticiasup-seo-geo' ) . '">';
        foreach ( array( 'mobile' => __( 'Mobile', 'noticiasup-seo-geo' ), 'desktop' => __( 'Desktop', 'noticiasup-seo-geo' ) ) as $device => $label ) {
            echo '<button type="button" class="button" data-preview-device="' . esc_attr( $device ) . '" aria-controls="' . esc_attr( $id ) . '" aria-pressed="' . ( 'mobile' === $device ? 'true' : 'false' ) . '">' . esc_html( $label ) . '</button>';
        }
        echo '</div>';
    }

    private static function identity() {
        $icon = get_site_icon_url( 32 );
        echo '<div class="nupsg-preview-identity"><span class="nupsg-preview-avatar" aria-hidden="true">';
        if ( $icon ) { echo '<img src="' . esc_url( $icon ) . '" alt="">'; }
        else { echo '<span class="dashicons dashicons-admin-site-alt3"></span>'; }
        echo '</span><div><span class="nupsg-preview-site">' . esc_html( get_bloginfo( 'name' ) ) . '</span><span class="nupsg-preview-domain">' . esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '</span></div></div>';
    }

    public static function search( $post, $preview ) {
        $image = get_the_post_thumbnail_url( $post, 'full' );
        echo '<section class="nupsg-preview-panel" aria-labelledby="nupsg-google-heading"><div class="nupsg-preview-toolbar"><h3 id="nupsg-google-heading">' . esc_html__( 'Google preview', 'noticiasup-seo-geo' ) . '</h3>';
        self::devices( 'nupsg-google-preview' );
        echo '</div><div class="nupsg-preview-stage"><div id="nupsg-google-preview" class="nupsg-google-card" data-device="mobile">';
        self::identity();
        echo '<div class="nupsg-preview-url" id="nupsg-preview-url">' . esc_html( get_permalink( $post ) ) . '</div><div id="nupsg-preview-title">' . esc_html( $preview['title'] ) . '</div><div class="nupsg-google-snippet"><p><span class="nupsg-preview-date">' . esc_html( get_the_date( '', $post ) ) . ' — </span><span id="nupsg-preview-description">' . esc_html( $preview['description'] ) . '</span></p><img id="nupsg-google-image" alt="' . esc_attr__( 'Article image preview', 'noticiasup-seo-geo' ) . '"' . ( $image ? ' src="' . esc_url( $image ) . '"' : ' hidden' ) . '></div></div></div><p class="description">' . esc_html__( 'Illustration only. Google may choose a different title, description or image. Changes here appear immediately, before saving.', 'noticiasup-seo-geo' ) . '</p><p id="nupsg-preview-noindex" class="nupsg-preview-warning" hidden>' . esc_html__( 'Indexing is disabled for this article or site. This preview does not mean it will appear in search.', 'noticiasup-seo-geo' ) . '</p></section>';
    }

    public static function social() {
        echo '<section class="nupsg-preview-panel nupsg-social-preview-panel" aria-labelledby="nupsg-social-heading"><div class="nupsg-preview-toolbar"><h3 id="nupsg-social-heading">' . esc_html__( 'Social preview', 'noticiasup-seo-geo' ) . ' · <span id="nupsg-preview-network">Facebook</span></h3>';
        self::devices( 'nupsg-social-preview' );
        echo '</div><p id="nupsg-social-preview-note" class="description"></p><div class="nupsg-preview-stage"><div id="nupsg-social-preview" class="nupsg-social-card" data-network="facebook" data-device="mobile">';
        self::identity();
        echo '<div class="nupsg-social-media"><img id="nupsg-social-card-image" alt="' . esc_attr__( 'Social publication image preview', 'noticiasup-seo-geo' ) . '" hidden><span id="nupsg-social-empty-image">' . esc_html__( 'No image selected', 'noticiasup-seo-geo' ) . '</span></div><div class="nupsg-social-card-copy"><span id="nupsg-social-card-domain" class="nupsg-preview-domain">' . esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '</span><div id="nupsg-social-card-title"></div><p id="nupsg-social-card-description"></p></div></div></div><p class="nupsg-preview-source"><strong>' . esc_html__( 'Image source:', 'noticiasup-seo-geo' ) . '</strong> <span id="nupsg-social-image-source"></span></p><p class="nupsg-preview-topics" hidden><strong>' . esc_html__( 'Publishing topics:', 'noticiasup-seo-geo' ) . '</strong> <span id="nupsg-social-card-keywords"></span></p></section>';
    }
}
