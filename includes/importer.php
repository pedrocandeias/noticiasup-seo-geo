<?php
defined( 'ABSPATH' ) || exit;

/** Copy supported Yoast post metadata without deleting or replacing any data. */
final class NUPSG_Importer {
    const OPTION = 'nupsg_yoast_import';
    const LOCK = 'nupsg_yoast_import_lock';
    const BATCH_SIZE = 20;

    public static function boot() {
        add_action( 'wp_ajax_nupsg_import', array( __CLASS__, 'ajax' ) );
    }

    public static function sources() {
        return array_merge( NUPSG_Meta::yoast_fields(), array( 'schema_type' => 'schema_article_type' ) );
    }

    private static function counts() {
        return array( 'posts' => 0, 'eligible' => 0, 'imported' => 0, 'preserved' => 0, 'skipped' => 0, 'resolved' => 0, 'denied' => 0 );
    }

    /** A field plan is shared by preview and import, so their rules cannot drift. */
    public static function plan( $post ) {
        $plan = array();
        foreach ( self::sources() as $field => $suffix ) {
            $key = '_yoast_wpseo_' . $suffix;
            if ( ! metadata_exists( 'post', $post->ID, $key ) ) { continue; }
            $raw = get_post_meta( $post->ID, $key, true );
            if ( '' === $raw || null === $raw ) { continue; }
            $item = array( 'field' => $field, 'status' => 'eligible', 'value' => '', 'reason' => '', 'resolved' => false );
            if ( metadata_exists( 'post', $post->ID, NUPSG_Meta::PREFIX . $field ) ) {
                $item['status'] = 'preserved';
            } elseif ( ! is_scalar( $raw ) ) {
                $item['status'] = 'skipped'; $item['reason'] = 'invalid_value';
            } elseif ( 'noindex' === $field ) {
                // Yoast: 0 inherits the post-type setting, 1 noindex, 2 index.
                if ( '0' === (string) $raw ) { $item['status'] = 'skipped'; $item['reason'] = 'inherited_indexing'; }
                elseif ( in_array( (string) $raw, array( '1', '2' ), true ) ) { $item['value'] = '1' === (string) $raw; }
                else { $item['status'] = 'skipped'; $item['reason'] = 'invalid_value'; }
            } elseif ( 'nofollow' === $field ) {
                if ( in_array( (string) $raw, array( '0', '1' ), true ) ) { $item['value'] = '1' === (string) $raw; }
                else { $item['status'] = 'skipped'; $item['reason'] = 'invalid_value'; }
            } elseif ( 'schema_type' === $field ) {
                if ( 'None' === $raw ) { $item['value'] = 'WebPage'; }
                elseif ( in_array( $raw, array( 'Article', 'NewsArticle' ), true ) ) { $item['value'] = $raw; }
                else { $item['status'] = 'skipped'; $item['reason'] = 'unsupported_schema'; }
            } else {
                $raw = (string) $raw;
                preg_match_all( '/%%[^%]+%%/', $raw, $matches );
                $supported = 'title' === $field ? array( '%%title%%', '%%sitename%%', '%%sep%%', '%%tagline%%', '%%excerpt%%' ) : array();
                if ( array_diff( $matches[0], $supported ) ) {
                    // Resolve unsupported templates while Yoast is available.
                    // The imported literal is a snapshot, not an ongoing dependency.
                    if ( function_exists( 'wpseo_replace_vars' ) ) {
                        $raw = wpseo_replace_vars( $raw, $post );
                        $item['resolved'] = true;
                    } else { $item['status'] = 'skipped'; $item['reason'] = 'unresolved_template'; }
                    if ( preg_match( '/%%[^%]+%%/', $raw ) ) { $item['status'] = 'skipped'; $item['reason'] = 'unresolved_template'; }
                }
                $item['value'] = NUPSG_Meta::sanitize( $field, $raw );
                if ( 'eligible' === $item['status'] && '' === $item['value'] ) {
                    $item['status'] = 'skipped'; $item['reason'] = 'invalid_value';
                }
            }
            $plan[] = $item;
        }
        return $plan;
    }

    /** Bounded ID pagination; no OFFSET, and no joins multiplying post rows. */
    public static function ids( $job ) {
        global $wpdb;
        if ( ! $job['types'] ) { return array(); }
        $keys = array_map( static function ( $key ) { return '_yoast_wpseo_' . $key; }, array_values( self::sources() ) );
        $types_sql = implode( ',', array_fill( 0, count( $job['types'] ), '%s' ) );
        $keys_sql = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
        $sql = "SELECT p.ID FROM {$wpdb->posts} p WHERE p.ID > %d AND p.ID <= %d
            AND p.post_type IN ($types_sql) AND p.post_status IN ('publish','draft','pending','future','private')
            AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} y WHERE y.post_id=p.ID AND y.meta_key IN ($keys_sql) AND y.meta_value <> '')
            ORDER BY p.ID ASC LIMIT %d";
        $args = array_merge( array( $job['cursor'], $job['max_id'] ), $job['types'], $keys, array( self::BATCH_SIZE ) );
        $ids = $wpdb->get_col( $wpdb->prepare( $sql, $args ) );
        return $wpdb->last_error ? new WP_Error( 'database', __( 'Could not read the next import batch. Try resuming.', 'noticiasup-seo-geo' ) ) : array_map( 'intval', $ids );
    }

    private static function save( $job ) {
        $job['updated'] = current_time( 'mysql' );
        if ( ! update_option( self::OPTION, $job, false ) && get_option( self::OPTION ) !== $job ) {
            return new WP_Error( 'state', __( 'Could not save import progress. Try resuming.', 'noticiasup-seo-geo' ) );
        }
        return $job;
    }

    private static function batch( $job ) {
        $ids = self::ids( $job );
        if ( is_wp_error( $ids ) ) { return $ids; }
        update_meta_cache( 'post', $ids );
        foreach ( $ids as $id ) {
            $post = get_post( $id );
            if ( ! $post || ! current_user_can( 'edit_post', $id ) ) {
                ++$job['counts']['denied'];
            } else {
                $wrote = false;
                foreach ( self::plan( $post ) as $item ) {
                    $status = $item['status'];
                    if ( 'eligible' === $status && 'import' === $job['phase'] ) {
                        // Unique add protects explicit empty/false values and makes
                        // retries harmless. Never call update_post_meta here.
                        $key = NUPSG_Meta::PREFIX . $item['field'];
                        if ( add_post_meta( $id, $key, wp_slash( $item['value'] ), true ) ) {
                            ++$job['counts']['imported']; $wrote = true;
                        } elseif ( metadata_exists( 'post', $id, $key ) ) {
                            $status = 'preserved';
                        } else {
                            return new WP_Error( 'write', sprintf( __( 'Could not copy metadata for article %d. Resume to retry; existing values remain protected.', 'noticiasup-seo-geo' ), $id ) );
                        }
                    }
                    ++$job['counts'][ $status ];
                    if ( 'eligible' === $status && $item['resolved'] ) { ++$job['counts']['resolved']; }
                    if ( 'skipped' === $status ) {
                        $reason = $item['reason'];
                        $job['reasons'][ $reason ] = ( $job['reasons'][ $reason ] ?? 0 ) + 1;
                        if ( count( $job['examples'] ) < 20 ) {
                            $job['examples'][] = array( 'id' => $id, 'field' => $item['field'], 'reason' => $reason );
                        }
                    }
                }
                if ( $wrote ) { NUPSG_Meta::score( $id, $post ); }
            }
            ++$job['counts']['posts'];
            $job['cursor'] = $id;
            $job = self::save( $job );
            if ( is_wp_error( $job ) ) { return $job; }
        }
        if ( count( $ids ) < self::BATCH_SIZE ) { $job['phase'] = 'preview' === $job['phase'] ? 'ready' : 'complete'; }
        return self::save( $job );
    }

    /** Compare-and-delete prevents a stale request from releasing a newer lock. */
    private static function release( $value ) {
        global $wpdb;
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s", self::LOCK, maybe_serialize( $value ) ) );
        wp_cache_delete( self::LOCK, 'options' );
    }

    public static function handle( $operation, $job_id = '' ) {
        if ( ! current_user_can( 'manage_options' ) ) { return new WP_Error( 'forbidden', __( 'Administrator permission is required.', 'noticiasup-seo-geo' ) ); }
        if ( 'status' === $operation ) { return get_option( self::OPTION, array() ); }
        if ( ! in_array( $operation, array( 'preview', 'step', 'import' ), true ) ) { return new WP_Error( 'operation', __( 'Unknown import action.', 'noticiasup-seo-geo' ) ); }
        $old_lock = get_option( self::LOCK );
        if ( is_array( $old_lock ) && ( $old_lock['time'] ?? 0 ) < time() - 300 ) { self::release( $old_lock ); }
        $lock = array( 'time' => time(), 'token' => wp_generate_uuid4() );
        if ( ! add_option( self::LOCK, $lock, '', false ) ) { return new WP_Error( 'busy', __( 'Another import request is running. Try resuming shortly.', 'noticiasup-seo-geo' ) ); }
        try {
            if ( 'preview' === $operation ) {
                global $wpdb;
                $max_id = $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" );
                if ( $wpdb->last_error ) { return new WP_Error( 'database', __( 'Could not start the preview.', 'noticiasup-seo-geo' ) ); }
                return self::save( array( 'id' => wp_generate_uuid4(), 'phase' => 'preview', 'cursor' => 0, 'max_id' => (int) $max_id,
                    'types' => NUPSG_Settings::post_types(), 'counts' => self::counts(), 'reasons' => array(), 'examples' => array() ) );
            }
            $job = get_option( self::OPTION, array() );
            if ( ! $job || ! hash_equals( $job['id'], $job_id ) ) { return new WP_Error( 'stale', __( 'The import changed in another tab. Reload this page.', 'noticiasup-seo-geo' ) ); }
            if ( 'import' === $operation ) {
                if ( 'ready' !== $job['phase'] ) { return new WP_Error( 'preview', __( 'Complete a preview before starting the import.', 'noticiasup-seo-geo' ) ); }
                $job['preview_counts'] = $job['counts'];
                $job['phase'] = 'import'; $job['cursor'] = 0;
                $job['counts'] = self::counts(); $job['reasons'] = array(); $job['examples'] = array();
                return self::save( $job );
            }
            return in_array( $job['phase'], array( 'preview', 'import' ), true ) ? self::batch( $job ) : $job;
        } finally { self::release( $lock ); }
    }

    public static function ajax() {
        check_ajax_referer( 'nupsg', 'nonce' );
        $operation = isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? sanitize_key( $_POST['operation'] ) : '';
        $id = isset( $_POST['job_id'] ) && is_string( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
        $result = self::handle( $operation, $id );
        if ( is_wp_error( $result ) ) { wp_send_json_error( array( 'message' => $result->get_error_message() ), 'forbidden' === $result->get_error_code() ? 403 : 400 ); }
        wp_send_json_success( $result );
    }

    public static function page() {
        $labels = array(
            'fields' => array(
                'title' => __( 'SEO title', 'noticiasup-seo-geo' ), 'description' => __( 'Meta description', 'noticiasup-seo-geo' ), 'keyword' => __( 'Focus keyphrase', 'noticiasup-seo-geo' ),
                'canonical' => __( 'Canonical URL', 'noticiasup-seo-geo' ), 'noindex' => __( 'Search indexing', 'noticiasup-seo-geo' ), 'nofollow' => __( 'Link following', 'noticiasup-seo-geo' ),
                'social_title' => __( 'Social title', 'noticiasup-seo-geo' ), 'social_description' => __( 'Social description', 'noticiasup-seo-geo' ), 'social_image' => __( 'Social image URL', 'noticiasup-seo-geo' ),
                'social_x_title' => __( 'X title', 'noticiasup-seo-geo' ), 'social_x_description' => __( 'X description', 'noticiasup-seo-geo' ), 'social_x_image' => __( 'X image', 'noticiasup-seo-geo' ),
                'schema_type' => __( 'Structured data type', 'noticiasup-seo-geo' ),
            ),
            'preview' => __( 'Previewing Yoast data…', 'noticiasup-seo-geo' ), 'ready' => __( 'Preview complete. Review the counts, then import when ready.', 'noticiasup-seo-geo' ),
            'import' => __( 'Copying Yoast metadata…', 'noticiasup-seo-geo' ), 'complete' => __( 'Import complete. Yoast data and existing SEO + GEO fields were preserved.', 'noticiasup-seo-geo' ),
            'paused' => __( 'Paused. You can resume here, even after reloading the page.', 'noticiasup-seo-geo' ),
            'posts' => __( 'Articles checked', 'noticiasup-seo-geo' ), 'eligible' => __( 'Fields eligible', 'noticiasup-seo-geo' ), 'imported' => __( 'Fields copied', 'noticiasup-seo-geo' ),
            'preserved' => __( 'Existing fields protected', 'noticiasup-seo-geo' ), 'skipped' => __( 'Fields needing review', 'noticiasup-seo-geo' ),
            'resolved' => __( 'Templates resolved to text', 'noticiasup-seo-geo' ), 'denied' => __( 'Articles without edit permission', 'noticiasup-seo-geo' ),
            'inherited_indexing' => __( 'Uses a Yoast post-type indexing default; review site settings.', 'noticiasup-seo-geo' ),
            'unsupported_schema' => __( 'Schema type has no matching plugin field.', 'noticiasup-seo-geo' ),
            'unresolved_template' => __( 'Template could not be resolved. Enable Yoast for a new preview or edit this field manually.', 'noticiasup-seo-geo' ),
            'invalid_value' => __( 'Value is invalid or empty after sanitization.', 'noticiasup-seo-geo' ),
        );
        echo '<section class="nupsg-card" id="nupsg-importer" data-labels="' . esc_attr( wp_json_encode( $labels ) ) . '"><h2>' . esc_html__( 'Import from Yoast SEO', 'noticiasup-seo-geo' ) . '</h2>';
        echo '<p>' . esc_html__( 'Copy saved titles, descriptions, focus keyphrases, canonical URLs, explicit indexing/follow flags, Open Graph and Twitter/X fields and supported article schema types into SEO + GEO. Works with Yoast active or inactive.', 'noticiasup-seo-geo' ) . '</p>';
        echo '<p>' . esc_html__( 'Existing SEO + GEO fields are always protected, including intentionally empty values. Yoast data is never deleted. Preview and import run locally in batches of 20 and can be paused or resumed.', 'noticiasup-seo-geo' ) . '</p>';
        echo '<p>' . esc_html__( 'Not included: global and post-type settings, taxonomy metadata, redirects, primary categories, advanced robots rules, and Yoast scores. Yoast remains active until you deactivate it yourself.', 'noticiasup-seo-geo' ) . '</p>';
        echo '<p class="description">' . esc_html__( 'Supported title variables remain dynamic. Other templates are resolved to a text snapshot when Yoast is available; unresolved fields are skipped and reported. Counts can change if articles are edited between preview and import. New articles created after preview starts need another run.', 'noticiasup-seo-geo' ) . '</p>';
        echo '<p class="nupsg-actions"><button type="button" class="button" id="nupsg-import-preview" disabled>' . esc_html__( 'Preview Yoast import', 'noticiasup-seo-geo' ) . '</button><button type="button" class="button button-primary" id="nupsg-import-start" disabled>' . esc_html__( 'Import missing fields', 'noticiasup-seo-geo' ) . '</button><button type="button" class="button" id="nupsg-import-resume" hidden>' . esc_html__( 'Resume', 'noticiasup-seo-geo' ) . '</button><button type="button" class="button" id="nupsg-import-pause" hidden>' . esc_html__( 'Pause', 'noticiasup-seo-geo' ) . '</button></p>';
        echo '<p id="nupsg-import-status" role="status" aria-live="polite"></p><div id="nupsg-import-counts"></div><ul id="nupsg-import-reasons"></ul><details id="nupsg-import-details" hidden><summary>' . esc_html__( 'First 20 fields to review (article ID, field and reason)', 'noticiasup-seo-geo' ) . '</summary><ul id="nupsg-import-examples"></ul></details></section>';
    }
}
