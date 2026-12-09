<?php
defined( 'ABSPATH' ) || exit;

/** Small, stateless MCP client for the published every-app/open-seo tools. */
final class NUPSG_OpenSEO {
    public static function request( $operation, $seed = '', $paid = false ) {
        $allowed = array( 'projects', 'keywords', 'research', 'visibility', 'results' );
        if ( ! in_array( $operation, $allowed, true ) ) { return new WP_Error( 'operation', __( 'Unsupported OpenSEO operation.', 'noticiasup-seo-geo' ) ); }
        if ( ! NUPSG_Settings::key() ) { return new WP_Error( 'key', __( 'Save an OpenSEO API key in Settings first.', 'noticiasup-seo-geo' ) ); }
        $project = NUPSG_Settings::get( 'openseo_project' );
        if ( 'projects' !== $operation && ! $project ) { return new WP_Error( 'project', __( 'Select a project ID in Settings first. Test the connection to list projects.', 'noticiasup-seo-geo' ) ); }
        $args = array( 'projectId' => $project );
        switch ( $operation ) {
            case 'projects': $tool = 'list_projects'; $args = new stdClass(); break;
            case 'keywords': $tool = 'list_saved_keywords'; $args['limit'] = 100; break;
            case 'visibility': $tool = 'get_ai_visibility_tracker'; break;
            case 'results': $tool = 'get_ai_visibility_results'; $args['limit'] = 25; break;
            case 'research':
                if ( ! $paid || '' === trim( $seed ) || _nupsg_geo_strlen( $seed ) > 200 ) {
                    return new WP_Error( 'research', __( 'Enter a seed of 1–200 characters and acknowledge that research uses OpenSEO credits.', 'noticiasup-seo-geo' ) );
                }
                $tool = 'research_keywords';
                // Market and language inherit the OpenSEO project's settings.
                $args['seeds'] = array( array( 'seed' => $seed ) );
                $args['resultLimit'] = 150;
                break;
        }
        $cache = 'nupsg_os_' . md5( NUPSG_Settings::get( 'openseo_url' ) . NUPSG_Settings::key() . wp_json_encode( array( $tool, $args ) ) );
        $cached = get_transient( $cache );
        if ( false !== $cached ) { $cached['cached'] = true; return $cached; }
        $client = new self();
        $init = $client->rpc( 'initialize', array( 'protocolVersion' => '2025-03-26', 'capabilities' => new stdClass(), 'clientInfo' => array( 'name' => 'noticiasup-seo-geo', 'version' => NUPSG_VERSION ) ) );
        if ( is_wp_error( $init ) ) { return $init; }
        $ready = $client->rpc( 'notifications/initialized', new stdClass(), true );
        if ( is_wp_error( $ready ) ) { return $ready; }
        $result = $client->rpc( 'tools/call', array( 'name' => $tool, 'arguments' => $args ) );
        if ( is_wp_error( $result ) ) { return $result; }
        $text = array();
        foreach ( $result['content'] ?? array() as $block ) {
            if ( 'text' === ( $block['type'] ?? '' ) ) { $text[] = (string) ( $block['text'] ?? '' ); }
        }
        if ( ! empty( $result['isError'] ) ) { return new WP_Error( 'openseo', self::redact( implode( "\n", $text ) ) ?: __( 'OpenSEO returned a tool error.', 'noticiasup-seo-geo' ) ); }
        $out = array( 'text' => self::redact( implode( "\n", $text ) ), 'data' => $result['structuredContent'] ?? null, 'cached' => false );
        // Never cache per-seed failures; the user must be able to retry.
        $failed = false;
        foreach ( $out['data']['results'] ?? array() as $row ) { if ( isset( $row['ok'] ) && ! $row['ok'] ) { $failed = true; } }
        if ( ! $failed ) { set_transient( $cache, $out, 5 * MINUTE_IN_SECONDS ); }
        return $out;
    }

    private $session = '';
    private $next_id = 0;

    private static function redact( $message ) {
        $key = NUPSG_Settings::key();
        return sanitize_textarea_field( $key ? str_replace( $key, '[redacted]', $message ) : $message );
    }

    private function rpc( $method, $params, $notification = false ) {
        $url = NUPSG_Settings::get( 'openseo_url' );
        if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) { return new WP_Error( 'url', __( 'OpenSEO requires an HTTPS endpoint.', 'noticiasup-seo-geo' ) ); }
        $body = array( 'jsonrpc' => '2.0', 'method' => $method, 'params' => $params );
        if ( ! $notification ) { $body['id'] = ++$this->next_id; }
        $headers = array( 'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream', 'Authorization' => 'Bearer ' . NUPSG_Settings::key(), 'MCP-Protocol-Version' => '2025-03-26' );
        if ( $this->session ) { $headers['Mcp-Session-Id'] = $this->session; }
        $response = wp_safe_remote_post( $url, array( 'headers' => $headers, 'body' => wp_json_encode( $body ), 'timeout' => 45, 'redirection' => 0, 'limit_response_size' => 2 * MB_IN_BYTES ) );
        if ( is_wp_error( $response ) ) { return new WP_Error( 'network', __( 'Could not reach OpenSEO. Check the endpoint and server network access.', 'noticiasup-seo-geo' ) ); }
        $status = wp_remote_retrieve_response_code( $response );
        if ( $status < 200 || $status >= 300 ) {
            return new WP_Error( 'http', sprintf( __( 'OpenSEO returned HTTP %d. Check the endpoint, API key, account access or rate limits.', 'noticiasup-seo-geo' ), $status ) );
        }
        $session = wp_remote_retrieve_header( $response, 'mcp-session-id' );
        if ( is_string( $session ) && preg_match( '/^[\x21-\x7E]{1,256}$/', $session ) ) { $this->session = $session; }
        if ( $notification ) { return array(); }
        return self::decode( wp_remote_retrieve_body( $response ), $body['id'] );
    }

    public static function decode( $body, $id ) {
        $messages = array( json_decode( $body, true ) );
        if ( null === $messages[0] ) {
            $messages = array();
            foreach ( preg_split( '/\r?\n\r?\n/', $body ) as $event ) {
                $lines = array();
                foreach ( preg_split( '/\r?\n/', $event ) as $line ) {
                    if ( 0 === strpos( $line, 'data:' ) ) { $lines[] = ltrim( substr( $line, 5 ), ' ' ); }
                }
                if ( $lines ) { $messages[] = json_decode( implode( "\n", $lines ), true ); }
            }
        }
        foreach ( $messages as $message ) {
            if ( ! is_array( $message ) || ( $message['id'] ?? null ) !== $id ) { continue; }
            if ( isset( $message['error'] ) ) {
                return new WP_Error( 'rpc', self::redact( $message['error']['message'] ?? __( 'OpenSEO protocol error.', 'noticiasup-seo-geo' ) ) );
            }
            if ( isset( $message['result'] ) && is_array( $message['result'] ) ) { return $message['result']; }
        }
        return new WP_Error( 'response', __( 'OpenSEO returned an invalid, incomplete or oversized MCP response.', 'noticiasup-seo-geo' ) );
    }
}
