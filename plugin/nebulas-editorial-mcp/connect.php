<?php
namespace Nebulas\EditorialMCP;
defined( 'ABSPATH' ) || exit;

function clients() {
    return array(
        'chatgpt' => 'https://chatgpt.com/connector_platform_oauth_redirect',
        'grok'   => 'https://grok.com/connectors-oauth-exchange-code/',
        'claude'  => 'https://claude.ai/api/mcp/auth_callback',
    );
}

function native_enabled() {
    return enabled() && is_ssl() && ! oauth_config() && '1' === get_option( 'nem_native', '0' );
}

function issuer() {
    return untrailingslashit( home_url( '/', 'https' ) );
}

function metadata() {
    return array(
        'issuer' => issuer(),
        'authorization_endpoint' => admin_url( 'admin-post.php?action=nem_authorize', 'https' ),
        'token_endpoint' => set_url_scheme( rest_url( 'nebulas-editorial-mcp/v1/token' ), 'https' ),
        'registration_endpoint' => set_url_scheme( rest_url( 'nebulas-editorial-mcp/v1/register' ), 'https' ),
        'token_endpoint_auth_methods_supported' => array( 'none' ),
        'grant_types_supported' => array( 'authorization_code', 'refresh_token' ),
        'response_types_supported' => array( 'code' ),
        'scopes_supported' => array( 'editorial.review', 'offline_access' ),
        'code_challenge_methods_supported' => array( 'S256' ),
        'authorization_response_iss_parameter_supported' => true,
    );
}

function resource_info() {
    return array( 'resource' => resource_url(), 'authorization_servers' => array( oauth_config()['issuer'] ?? issuer() ),
        'scopes_supported' => array( 'editorial.review' ), 'bearer_methods_supported' => array( 'header' ) );
}

// Publish only the exact discovery paths on sites that opted in.
add_action( 'init', static function () {
    if ( ! native_enabled() || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
        return;
    }
    $path = wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
    if ( '/.well-known/oauth-authorization-server' . wp_parse_url( issuer(), PHP_URL_PATH ) === $path ) {
        wp_send_json( metadata() );
    }
    if ( '/.well-known/oauth-protected-resource' . wp_parse_url( resource_url(), PHP_URL_PATH ) === $path ) {
        wp_send_json( resource_info() );
    }
} );

function registration( $body ) {
    $uris = $body['redirect_uris'] ?? null;
    $client = is_array( $uris ) && array_keys( $uris ) === array( 0 ) ? array_search( $uris[0], clients(), true ) : false;
    if ( ! $client || 'none' !== ( $body['token_endpoint_auth_method'] ?? 'none' ) ) {
        return new \WP_REST_Response( array( 'error' => 'invalid_client_metadata' ), 400 );
    }
    // A public client is identified by its fixed callback. Registration stores no supplied URLs.
    return new \WP_REST_Response( array( 'client_id' => $client, 'redirect_uris' => $uris,
        'token_endpoint_auth_method' => 'none', 'grant_types' => array( 'authorization_code', 'refresh_token' ),
        'response_types' => array( 'code' ) ), 201 );
}

function valid_authorization( $q ) {
    $client = $q['client_id'] ?? '';
    if ( ! is_string( $client ) || ! isset( clients()[ $client ] ) ) {
        return false;
    }
    foreach ( array( 'code_challenge', 'state', 'scope' ) as $key ) {
        if ( isset( $q[ $key ] ) && ! is_string( $q[ $key ] ) ) {
            return false;
        }
    }
    return native_enabled() && clients()[ $client ] === ( $q['redirect_uri'] ?? '' )
        && 'code' === ( $q['response_type'] ?? '' ) && resource_url() === ( $q['resource'] ?? '' )
        && 'S256' === ( $q['code_challenge_method'] ?? '' )
        && preg_match( '/^[a-zA-Z0-9_-]{43}$/D', $q['code_challenge'] ?? '' )
        && preg_match( '/^[!-~]{1,2048}$/D', $q['state'] ?? '' )
        && in_array( 'editorial.review', explode( ' ', $q['scope'] ?? 'editorial.review' ), true )
        && ! array_diff( explode( ' ', $q['scope'] ?? 'editorial.review' ), metadata()['scopes_supported'] );
}

function connection_key( $uid, $client ) {
    return 'nem_connection_' . $uid . '_' . $client;
}

function disconnect( $uid, $client ) {
    $key = connection_key( $uid, $client );
    update_option( $key . '_epoch', wp_generate_uuid4(), false );
    delete_option( $key );
    delete_transient( $key . '_seen' );
}

function make_code( $q, $uid ) {
    if ( ! valid_authorization( $q ) || ! available( $uid ) || get_current_user_id() !== $uid ) {
        return false;
    }
    $code = bin2hex( random_bytes( 32 ) );
    $key = 'nem_code_' . hash( 'sha256', $code );
    $client = $q['client_id'];
    $record = array( 'uid' => $uid, 'client' => $client, 'challenge' => $q['code_challenge'],
        'resource' => resource_url(), 'expiry' => time() + 120,
        'epoch' => get_option( connection_key( $uid, $client ) . '_epoch', '' ) );
    return set_transient( $key, $record, 120 ) ? $code : false;
}

function authorize_browser() {
    $q = wp_unslash( $_GET );
    if ( ! valid_authorization( $q ) ) {
        wp_die( 'Invalid OAuth request', '', array( 'response' => 400 ) );
    }
    if ( ! is_user_logged_in() ) {
        auth_redirect();
        exit;
    }
    $uid = get_current_user_id();
    if ( ! available( $uid ) ) {
        wp_die( esc_html__( 'Enable your account in Nebulas Editorial MCP first.', 'nebulas-editorial-mcp' ) );
    }
    nocache_headers();
    header( 'Referrer-Policy: no-referrer' );
    header( "Content-Security-Policy: frame-ancestors 'none'; form-action 'self' " . clients()[ $q['client_id'] ] );
    $action = 'nem_authorize_' . get_current_blog_id() . hash( 'sha256', wp_json_encode( $q ) );
    if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
        check_admin_referer( $action );
        $params = array( 'state' => $q['state'], 'iss' => issuer() );
        if ( 'allow' === ( $_POST['decision'] ?? '' ) ) {
            $params['code'] = make_code( $q, $uid );
            if ( ! $params['code'] ) {
                wp_die( 'Authorization unavailable' );
            }
        } else {
            $params['error'] = 'access_denied';
        }
        wp_redirect( clients()[ $q['client_id'] ] . '?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 ), 303 );
        exit;
    }
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<main style="font:1.1rem/1.6 system-ui;max-width:36rem;margin:10vh auto;padding:1rem"><h1>Nebulas Editorial MCP</h1>';
    echo '<p>' . esc_html( wp_get_current_user()->display_name . ' · ' . issuer() ) . '</p>';
    echo '<strong>' . esc_html( clients()[ $q['client_id'] ] ) . '</strong>';
    echo '<p>' . esc_html__( 'Allow this assistant to read editorial options, submit proposals and check status for 30 days? Publication still requires your approval.', 'nebulas-editorial-mcp' ) . '</p>';
    echo '<form method="post">';
    wp_nonce_field( $action, '_wpnonce', false );
    echo '<button name="decision" value="deny">' . esc_html__( 'Deny', 'nebulas-editorial-mcp' ) . '</button> ';
    echo '<button name="decision" value="allow">' . esc_html__( 'Authorize', 'nebulas-editorial-mcp' ) . '</button></form></main>';
    exit;
}
add_action( 'admin_post_nem_authorize', __NAMESPACE__ . '\authorize_browser' );
add_action( 'admin_post_nopriv_nem_authorize', __NAMESPACE__ . '\authorize_browser' );

function token_error() {
    return new \WP_REST_Response( array( 'error' => 'invalid_grant' ), 400, array( 'Cache-Control' => 'no-store' ) );
}

function exchange( $body ) {
    $client = $body['client_id'] ?? '';
    if ( ! native_enabled() || ! is_string( $client ) || ! isset( clients()[ $client ] )
        || resource_url() !== ( $body['resource'] ?? '' ) ) {
        return token_error();
    }
    $grant = $body['grant_type'] ?? '';
    if ( 'authorization_code' === $grant ) {
        $code = $body['code'] ?? '';
        $verifier = $body['code_verifier'] ?? '';
        if ( ! is_string( $code ) || ! preg_match( '/^[a-f0-9]{64}$/D', $code )
            || ! is_string( $verifier ) || ! preg_match( '/^[A-Za-z0-9._~-]{43,128}$/D', $verifier )
            || clients()[ $client ] !== ( $body['redirect_uri'] ?? '' ) ) {
            return token_error();
        }
        $code_key = 'nem_code_' . hash( 'sha256', $code );
        $record = get_transient( $code_key );
        $proof = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
        if ( ! $record || $client !== $record['client'] || $record['expiry'] <= time()
            || ! hash_equals( $record['challenge'], $proof ) || ! delete_transient( $code_key ) ) {
            return token_error();
        }
        $uid = $record['uid'];
        $key = connection_key( $uid, $client );
        $record['expiry'] = time() + 30 * DAY_IN_SECONDS;
        unset( $record['challenge'] );
    } elseif ( 'refresh_token' === $grant ) {
        $refresh = $body['refresh_token'] ?? '';
        if ( ! is_string( $refresh ) || ! preg_match( '/^nr\.([1-9][0-9]*)\.[a-f0-9]{64}$/D', $refresh, $match ) ) {
            return token_error();
        }
        $uid = (int) $match[1];
        $key = connection_key( $uid, $client );
        $record = get_option( $key );
        if ( ! $record || $record['expiry'] <= time() || ! hash_equals( $record['refresh'], hash( 'sha256', $refresh ) ) ) {
            return token_error();
        }
        $previous = $record;
    } else {
        return token_error();
    }
    if ( ! available( $uid ) || $record['resource'] !== resource_url() || get_option( $key . '_epoch', '' ) !== $record['epoch'] ) {
        return token_error();
    }
    $access = "na.$uid.$client." . bin2hex( random_bytes( 32 ) );
    $refresh = "nr.$uid." . bin2hex( random_bytes( 32 ) );
    $record['access'] = hash( 'sha256', $access );
    $record['refresh'] = hash( 'sha256', $refresh );
    $ttl = min( 3600, $record['expiry'] - time() );
    $record['until'] = time() + $ttl;
    if ( isset( $previous ) ) {
        global $wpdb;
        // Only one concurrent refresh can consume the previous grant.
        $ok = $wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $record ) ),
            array( 'option_name' => $key, 'option_value' => maybe_serialize( $previous ) ) );
        wp_cache_delete( $key, 'options' );
    } else {
        $ok = update_option( $key, $record, false );
    }
    if ( ! $ok ) {
        return token_error();
    }
    return new \WP_REST_Response( array( 'access_token' => $access, 'token_type' => 'Bearer', 'expires_in' => $ttl,
        'refresh_token' => $refresh, 'scope' => 'editorial.review' ), 200, array( 'Cache-Control' => 'no-store', 'Pragma' => 'no-cache' ) );
}

function native_user( $header ) {
    if ( ! native_enabled() || ! preg_match( '/^Bearer na\.([1-9][0-9]*)\.([a-z]+)\.[a-f0-9]{64}$/D', $header, $m ) ) {
        return 0;
    }
    if ( ! isset( clients()[ $m[2] ] ) ) {
        return 0;
    }
    $uid = (int) $m[1];
    $key = connection_key( $uid, $m[2] );
    $record = get_option( $key );
    if ( ! $record || $record['until'] <= time() || $record['resource'] !== resource_url()
        || $record['epoch'] !== get_option( $key . '_epoch', '' )
        || ! hash_equals( $record['access'], hash( 'sha256', substr( $header, 7 ) ) ) || ! available( $uid ) ) {
        return 0;
    }
    if ( time() - (int) get_transient( $key . '_seen' ) > 60 ) {
        set_transient( $key . '_seen', time(), 30 * DAY_IN_SECONDS );
    }
    return $uid;
}

add_action( 'rest_api_init', static function () {
    foreach ( array( 'register', 'token' ) as $path ) {
        register_rest_route( 'nebulas-editorial-mcp/v1', '/' . $path, array(
            'methods' => 'POST', 'permission_callback' => __NAMESPACE__ . '\native_enabled',
            'callback' => static function ( $request ) use ( $path ) {
                return 'register' === $path ? registration( $request->get_json_params() ) : exchange( $request->get_body_params() );
            },
        ) );
    }
} );
