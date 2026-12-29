<?php
namespace Nebulas\EditorialMCP;
defined( 'ABSPATH' ) || exit;

function principal( $request ) {
    $header = $request->get_header( 'authorization' ) ?? '';
    if ( 0 === strpos( $header, 'Bearer na.' ) || 0 === strpos( $header, 'Bearer nr.' ) ) {
        return native_user( $header );
    }
    if ( ! preg_match( '/^Bearer ([1-9][0-9]*)\.[a-f0-9]{64}$/D', $request->get_header( 'authorization' ) ?? '', $m ) ) {
        return oauth_user( $request );
    }
    $uid = (int) $m[1];
    $grant = get_user_meta( $uid, grant_key(), true );
    return $grant && $grant[1] > time() && hash_equals( $grant[0], hash( 'sha256', substr( $m[0], 7 ) ) )
        && available( $uid ) ? $uid : 0;
}

function status_for( $uid, $id ) {
    if ( ! is_string( $id ) || ! wp_is_uuid( $id, 4 ) ) {
        return false;
    }
    $key = review_key( $uid, $id );
    $p = get_option( $key );
    if ( $p && $p['expires'] > time() ) {
        return array( 'state' => 'ready' );
    }
    $log = get_transient( $key . '_log' );
    if ( ! $log ) {
        return false;
    }
    $last = end( $log );
    $pid = $last['post_id'];
    $state = $last['state'];
    if ( in_array( $state, array( 'creating', 'verifying', 'cancelling' ), true ) ) {
        return array( 'state' => 'check' );
    }
    if ( $pid && 'check' !== $state ) {
        $post = get_post( $pid );
        if ( ! $post || (int) $post->post_author !== $uid || ! isset( types_for( $uid )[ $post->post_type ] ) || ! user_can( $uid, 'read_post', $pid ) ) {
            return false;
        }
        $state = $post->post_status;
        if ( 'future' === $state && ( gmdate( 'Y-m-d H:i:s', $last['when'] ) !== $post->post_date_gmt
            || $last['when'] !== wp_next_scheduled( 'publish_future_post', array( $pid ) ) ) ) {
            $state = 'check';
        }
    }
    return array( 'state' => $state );
}

function catalog() {
    $string = array( 'type' => 'string' );
    $tools = array();
    foreach ( array(
        'propose_post' => array( 'Create a plain text preview. New posts require category_id. For replacement supply post_id and full text. Return review_url to the author. Optional publish_at requires explicit UTC YYYY-MM-DDTHH:MM:SSZ.',
            array( 'title' => $string, 'text' => $string, 'category_id' => array( 'type' => 'integer' ), 'publish_at' => $string,
                'post_type' => $string, 'post_id' => array( 'type' => 'integer' ), 'image_id' => array( 'type' => 'integer' ),
                'terms' => array( 'type' => 'object', 'additionalProperties' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ) ),
                'seo_title' => $string, 'description' => $string ) ),
        'editorial_options' => array( 'List types and taxonomies. Specify taxonomy for terms or images=true for your media. Pages of 30.',
            array( 'taxonomy' => $string, 'images' => array( 'type' => 'boolean' ), 'page' => array( 'type' => 'integer' ) ) ),
        'review_status' => array( 'Read the status of your proposal.', array( 'preview_id' => $string ) ),
        'list_categories' => array( 'List available category IDs and names.', array() ),
    ) as $name => $spec ) {
        $tools[] = array( 'name' => $name, 'description' => $spec[0], 'inputSchema' => array(
            'type' => 'object', 'properties' => (object) $spec[1], 'additionalProperties' => false,
            'required' => array_values( array_intersect( array_keys( $spec[1] ), array( 'title', 'text', 'preview_id' ) ) ),
        ) );
    }
    return $tools;
}

function rpc( $request ) {
    $uid = principal( $request );
    if ( ! $uid ) {
        return new \WP_Error( 'denied', 'Denied', array( 'status' => 401 ) );
    }
    $msg = $request->get_json_params();
    $method = $msg['method'] ?? '';
    $reply = array( 'jsonrpc' => '2.0', 'id' => $msg['id'] ?? null );
    $args = $msg['params']['arguments'] ?? array();
    $name = $msg['params']['name'] ?? '';
    if ( '2.0' !== ( $msg['jsonrpc'] ?? '' ) || ! is_string( $method ) || ! is_array( $args ) ) {
        $reply['error'] = array( 'code' => -32600, 'message' => 'Invalid request' );
    } elseif ( ! isset( $msg['id'] ) ) {
        return new \WP_REST_Response( null, 202 );
    } elseif ( 'initialize' === $method ) {
        $reply['result'] = array( 'protocolVersion' => '2025-06-18', 'capabilities' => array( 'tools' => new \stdClass() ),
            'serverInfo' => array( 'name' => 'nebulas-editorial-mcp', 'version' => '0.5.0' ) );
    } elseif ( 'ping' === $method ) {
        $reply['result'] = new \stdClass();
    } elseif ( 'tools/list' === $method ) {
        $reply['result'] = array( 'tools' => catalog() );
    } elseif ( 'tools/call' === $method && in_array( $name, array_column( catalog(), 'name' ), true ) ) {
        $data = false;
        if ( 'propose_post' === $name ) {
            $limit = 'ar_limit_' . $uid;
            $count = (int) get_transient( $limit );
            if ( $count < 30 && permits( $uid, $args ) ) {
                set_transient( $limit, $count + 1, MINUTE_IN_SECONDS );
                $data = propose( $uid, $args );
            }
        } elseif ( 'editorial_options' === $name ) {
            $data = discover( $uid, $args );
        } elseif ( 'review_status' === $name ) {
            $data = status_for( $uid, $args['preview_id'] ?? null );
        } else {
            $data = array( 'categories' => wp_list_pluck( get_categories( array( 'hide_empty' => false, 'number' => 100 ) ), 'name', 'term_id' ) );
        }
        $reply['result'] = array( 'isError' => false === $data, 'content' => array( array(
            'type' => 'text', 'text' => false === $data ? 'Unavailable or invalid input.' : wp_json_encode( $data ),
        ) ) );
    } else {
        $reply['error'] = array( 'code' => -32601, 'message' => 'Unknown method or tool' );
    }
    return new \WP_REST_Response( $reply, 200, array( 'Cache-Control' => 'private, no-store' ) );
}

add_action( 'rest_api_init', static function () {
    register_rest_route( 'nebulas-editorial-mcp/v1', '/mcp', array(
        'methods' => 'POST',
        'permission_callback' => static function ( $request ) {
            $origin = $request->get_header( 'origin' );
            $port = wp_parse_url( home_url(), PHP_URL_PORT );
            $site = 'https://' . wp_parse_url( home_url(), PHP_URL_HOST ) . ( $port ? ':' . $port : '' );
            // Authenticate once in rpc(), before processing any method.
            return is_ssl() && ( null === $origin || $origin === $site );
        },
        'callback' => __NAMESPACE__ . '\rpc',
    ) );
} );
