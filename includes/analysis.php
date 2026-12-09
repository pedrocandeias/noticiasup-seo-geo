<?php
defined( 'ABSPATH' ) || exit;

final class NUPSG_Analysis {
    public static function post( $post ) {
        $post = get_post( $post );
        return self::run( array(
            'post_id' => $post->ID, 'title' => $post->post_title,
            'content' => $post->post_content, 'excerpt' => $post->post_excerpt,
            'slug' => $post->post_name,
            'seo_title' => NUPSG_Meta::get( $post->ID, 'title' ),
            'description' => NUPSG_Meta::get( $post->ID, 'description' ),
            'keyword' => NUPSG_Meta::get( $post->ID, 'keyword' ),
        ) );
    }

    public static function run( $input ) {
        $a = wp_parse_args( $input, array( 'post_id' => 0, 'title' => '', 'content' => '', 'excerpt' => '', 'slug' => '', 'seo_title' => '', 'description' => '', 'keyword' => '' ) );
        $html = _nupsg_geo_prepare_html( $a['content'] );
        $text = _nupsg_geo_text( $html );
        $words = _nupsg_geo_words( $text );
        $title = NUPSG_Frontend::expand_title( $a['seo_title'] ?: NUPSG_Settings::get( 'title_template' ), $a['title'], $a['excerpt'] );
        $description = $a['description'] ?: NUPSG_Frontend::plain_description( $a['excerpt'] ?: $text );
        $keyword = trim( $a['keyword'] );
        $contains = static function ( $haystack ) use ( $keyword ) {
            $haystack = html_entity_decode( $haystack, ENT_QUOTES, 'UTF-8' );
            return '' !== $keyword && ( function_exists( 'mb_stripos' ) ? false !== mb_stripos( $haystack, $keyword, 0, 'UTF-8' ) : false !== stripos( remove_accents( $haystack ), remove_accents( $keyword ) ) );
        };
        preg_match_all( '#<h[23]\b[^>]*>(.*?)</h[23]>#is', $html, $headings );
        $internal = 0;
        if ( preg_match_all( '#<a\b[^>]*href\s*=\s*["\']([^"\']+)["\']#i', $html, $links ) ) {
            foreach ( $links[1] as $url ) {
                $host = wp_parse_url( $url, PHP_URL_HOST );
                if ( ( ! $host && ! preg_match( '#^(?:[a-z][a-z0-9+.-]*:|\#)#i', $url ) ) || ( $host && strtolower( $host ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) ) { ++$internal; }
            }
        }
        $checks = array();
        $add = static function ( $id, $label, $pass, $weight, $hint, $detail = '' ) use ( &$checks ) {
            $checks[] = array( 'id' => $id, 'label' => $label, 'status' => $pass ? 'pass' : 'fail', 'weight' => $weight, 'points' => $pass ? $weight : 0, 'hint' => $hint, 'detail' => $detail );
        };
        $length = _nupsg_geo_strlen( $title );
        $add( 'title', __( 'SEO title length', 'noticiasup-seo-geo' ), $length >= 30 && $length <= 65, 15, __( 'Aim for a descriptive title of about 30–65 characters. Search results may display it differently.', 'noticiasup-seo-geo' ), sprintf( __( '%d characters', 'noticiasup-seo-geo' ), $length ) );
        $length = _nupsg_geo_strlen( $description );
        $add( 'description', __( 'Meta description', 'noticiasup-seo-geo' ), $length >= 100 && $length <= 160, 15, __( 'Write a useful summary of about 100–160 characters.', 'noticiasup-seo-geo' ), sprintf( __( '%d characters', 'noticiasup-seo-geo' ), $length ) );
        $add( 'keyword', __( 'Focus keyphrase', 'noticiasup-seo-geo' ), '' !== $keyword, 10, __( 'Choose the main phrase that describes the reader’s search intent.', 'noticiasup-seo-geo' ) );
        $add( 'keyword_title', __( 'Keyphrase in title', 'noticiasup-seo-geo' ), $contains( $title ), 10, __( 'Use the keyphrase naturally in the SEO title.', 'noticiasup-seo-geo' ) );
        $add( 'keyword_description', __( 'Keyphrase in description', 'noticiasup-seo-geo' ), $contains( $description ), 10, __( 'Include the keyphrase naturally in the description.', 'noticiasup-seo-geo' ) );
        $add( 'keyword_intro', __( 'Keyphrase in introduction', 'noticiasup-seo-geo' ), $contains( implode( ' ', array_slice( preg_split( '/\s+/u', $text ), 0, 100 ) ) ), 10, __( 'Introduce the subject clearly in the first 100 words.', 'noticiasup-seo-geo' ) );
        $add( 'keyword_slug', __( 'Descriptive URL', 'noticiasup-seo-geo' ), '' !== $keyword && false !== strpos( sanitize_title( $a['slug'] ), sanitize_title( $keyword ) ), 5, __( 'Use a concise slug describing the subject. Changing a published URL requires a redirect.', 'noticiasup-seo-geo' ) );
        $add( 'structure', __( 'Content structure', 'noticiasup-seo-geo' ), $words >= 250 ? count( $headings[0] ) >= 2 : $words >= 20, 10, __( 'Break longer articles into useful H2/H3 sections.', 'noticiasup-seo-geo' ) );
        $add( 'links', __( 'Internal links', 'noticiasup-seo-geo' ), $internal > 0, 10, __( 'Link to relevant coverage elsewhere on this site.', 'noticiasup-seo-geo' ) );
        $images = _nupsg_geo_check_images( $html, (int) $a['post_id'] );
        $add( 'images', __( 'Image descriptions', 'noticiasup-seo-geo' ), $images[0] >= 0.99, 5, $images[1], $images[2] );
        if ( $words < 20 ) {
            foreach ( $checks as &$check ) { $check['points'] = 0; $check['status'] = 'fail'; }
            unset( $check );
        }
        $score = (int) array_sum( array_column( $checks, 'points' ) );
        return array(
            'seo' => array( 'score' => $score, 'grade' => nupsg_geo_grade( $score ), 'checks' => $checks, 'words' => $words ),
            'geo' => nupsg_geo_analyze( $a ),
            'preview' => array( 'title' => $title, 'description' => $description ),
        );
    }
}
