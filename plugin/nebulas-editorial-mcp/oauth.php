<?php
namespace Nebulas\EditorialMCP;
defined( 'ABSPATH' ) || exit;

// The site operator selects one trusted authorization server per site.
// The plugin acts only as the OAuth protected resource.
function oauth_config() {
    $config = apply_filters( 'nem_oauth_config', array(), get_current_blog_id() );
    if ( ! enabled() || ! is_array( $config ) ) {
        return false;
    }
    foreach ( array( 'issuer', 'introspection', 'client_id', 'client_secret' ) as $key ) {
        if ( empty( $config[ $key ] ) || ! is_string( $config[ $key ] ) ) {
            return false;
        }
    }
    foreach ( array( 'issuer', 'introspection' ) as $key ) {
        $parts = wp_parse_url( $config[ $key ] );
        if ( 'https' !== ( $parts['scheme'] ?? '' ) || empty( $parts['host'] )
            || isset( $parts['user'] ) || isset( $parts['fragment'] ) || isset( $parts['query'] ) ) {
            return false;
        }
    }
    return $config;
}

function resource_url() {
    return set_url_scheme( rest_url( 'nebulas-editorial-mcp/v1/mcp' ), 'https' );
}

function oauth_user( $request ) {
    $config = oauth_config();
    $header = $request->get_header( 'authorization' ) ?? '';
    if ( ! $config || ! is_ssl() || ! preg_match( '/^Bearer ([A-Za-z0-9._~+\/-]{16,8192}=*)$/D', $header, $m ) ) {
        return 0;
    }
    $result = wp_safe_remote_post( $config['introspection'], array(
        'timeout' => 5, 'redirection' => 0, 'limit_response_size' => 32768,
        'headers' => array(
            'Authorization' => 'Basic ' . base64_encode( urlencode( $config['client_id'] ) . ':' . urlencode( $config['client_secret'] ) ),
            'Accept' => 'application/json',
        ),
        'body' => array( 'token' => $m[1], 'token_type_hint' => 'access_token' ),
    ) );
    if ( is_wp_error( $result ) || 200 !== wp_remote_retrieve_response_code( $result ) ) {
        return 0;
    }
    $claims = json_decode( wp_remote_retrieve_body( $result ), true );
    if ( true !== ( $claims['active'] ?? null ) || $config['issuer'] !== ( $claims['iss'] ?? null )
        || ! in_array( resource_url(), (array) ( $claims['aud'] ?? array() ), true )
        || ! is_int( $claims['exp'] ?? null ) || $claims['exp'] <= time()
        || ( isset( $claims['nbf'] ) && ( ! is_int( $claims['nbf'] ) || $claims['nbf'] > time() ) )
        || ! is_string( $claims['sub'] ?? null ) || '' === $claims['sub']
        || ! is_string( $claims['scope'] ?? null ) || ! in_array( 'editorial.review', explode( ' ', $claims['scope'] ), true ) ) {
        return 0;
    }
    $uid = apply_filters( 'nem_oauth_user_id', 0, $claims['iss'], $claims['sub'], get_current_blog_id() );
    return is_int( $uid ) && $uid > 0 && available( $uid ) ? $uid : 0;
}

add_action( 'rest_api_init', static function () {
    register_rest_route( 'nebulas-editorial-mcp/v1', '/resource', array(
        'methods' => 'GET',
        'permission_callback' => static function () {
            return is_ssl() && (bool) oauth_config();
        },
        'callback' => static function () {
            return array( 'resource' => resource_url(), 'authorization_servers' => array( oauth_config()['issuer'] ),
                'scopes_supported' => array( 'editorial.review' ), 'bearer_methods_supported' => array( 'header' ) );
        },
    ) );
} );

add_filter( 'rest_post_dispatch', static function ( $response, $server, $request ) {
    if ( '/nebulas-editorial-mcp/v1/mcp' === $request->get_route() && 401 === $response->get_status() && is_ssl() && oauth_config() ) {
        $response->header( 'WWW-Authenticate', 'Bearer resource_metadata="' . set_url_scheme( rest_url( 'nebulas-editorial-mcp/v1/resource' ), 'https' ) . '", scope="editorial.review"' );
    }
    return $response;
}, 10, 3 );
