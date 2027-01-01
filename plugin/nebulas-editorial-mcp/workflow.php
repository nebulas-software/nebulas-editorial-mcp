<?php
namespace Nebulas\EditorialMCP;

defined( 'ABSPATH' ) || exit;

function available( $uid ) {
    global $wpdb;
    return $uid && enabled() && user_can( $uid, 'edit_posts' )
        && '1' === get_user_meta( $uid, $wpdb->get_blog_prefix() . 'nem_review_opt_in', true );
}

function review_key( $uid, $id ) {
    return 'nem_proposal_' . $uid . '_' . $id;
}

function safe_time( $when ) {
    if ( $when < time() + 300 || $when > time() + 366 * DAY_IN_SECONDS ) {
        return false;
    }
    $utc = gmdate( 'Y-m-d H:i:s', $when );
    return get_gmt_from_date( get_date_from_gmt( $utc ) ) === $utc;
}

function propose( $uid, $input ) {
    $title = $input['title'] ?? null;
    $body  = $input['text'] ?? null;
    if ( ! available( $uid ) ) {
        return false;
    }
    $plan = editorial_plan( $uid, $input );
    $date  = $input['publish_at'] ?? '';
    if ( ! is_string( $title ) || ! is_string( $body )
        || ! trim( $title ) || ! trim( $body ) || strlen( $title ) > 180 || strlen( $body ) > 24000
        || ! $plan
        || ! is_string( $date ) || array_diff( array_keys( $input ), array( 'title', 'text', 'category_id', 'publish_at', 'post_type', 'post_id', 'terms', 'image_id', 'seo_title', 'description' ) ) ) {
        return false;
    }
    $when = 0;
    if ( '' !== $date ) {
        $parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i:s\Z', $date, new \DateTimeZone( 'UTC' ) );
        if ( ! $parsed || $parsed->format( 'Y-m-d\TH:i:s\Z' ) !== $date || ! safe_time( $parsed->getTimestamp() ) ) {
            return false;
        }
        $when = $parsed->getTimestamp();
    }
    $id = wp_generate_uuid4();
    $key = review_key( $uid, $id );
    $expires = time() + 2 * DAY_IN_SECONDS;
    unset( $input['title'], $input['text'] );
    if ( ! wp_schedule_single_event( $expires, 'nem_expire_review', array( $key ) )
        || ! add_option( $key, compact( 'title', 'body', 'input', 'plan', 'when', 'expires' ), '', false ) ) {
        return false;
    }
    $index = 'nem_inbox_' . $uid;
    $recent = get_option( $index, array() );
    $recent[ $id ] = time();
    update_option( $index, array_slice( $recent, -50, null, true ), false );
    return array(
        'preview_id' => $id,
        'review_url' => admin_url( 'edit.php?page=nebulas-editorial-mcp-inbox&preview=' . $id ),
        'expires_at' => $expires,
    );
}

add_action( 'nem_expire_review', static function ( $key ) {
    if ( preg_match( '/^nem_proposal_[0-9]+_[a-f0-9-]{36}(?:_cancel)?$/D', $key ) ) {
        delete_option( $key );
    }
} );

function record_event( $key, $state, $post_id = 0, $when = 0 ) {
    $log = get_transient( $key . '_log' ) ?: array();
    $log[] = array( 'state' => $state, 'post_id' => $post_id, 'at' => time(), 'when' => $when );
    $ttl = max( 0, $when - time() ) + 30 * DAY_IN_SECONDS;
    set_transient( $key . '_log', $log, $ttl );
    return $state;
}

function literal_text( $value ) {
    return str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), htmlspecialchars( $value, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8' ) );
}

/** Serialize approved plain text as independently editable paragraphs. */
function paragraph_blocks( $text ) {
    $text = str_replace( array( "\r\n", "\r" ), "\n", $text );
    $blocks = array();
    foreach ( preg_split( '/\n(?:[ \t]*\n)+/', trim( $text, "\n" ) ) as $paragraph ) {
        if ( '' === trim( $paragraph ) ) {
            continue;
        }
        $html = str_replace( "\n", '<br>', literal_text( $paragraph ) );
        $blocks[] = "<!-- wp:paragraph -->\n<p>" . $html . "</p>\n<!-- /wp:paragraph -->";
    }
    return implode( "\n\n", $blocks );
}

function decide( $id, $op, $nonce ) {
    $uid = get_current_user_id();
    if ( ! available( $uid ) || ! is_string( $id ) || ! wp_is_uuid( $id, 4 )
        || ! in_array( $op, array( 'discard', 'draft', 'schedule', 'cancel', 'update' ), true )
        || ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, get_current_blog_id() . ":$op:$id" ) ) {
        return false;
    }
    $key = review_key( $uid, $id );
    if ( 'cancel' === $op ) {
        $log = get_transient( $key . '_log' );
        $last = $log ? end( $log ) : null;
        if ( 'scheduled' !== ( $last['state'] ?? '' ) ) {
            return false;
        }
        $pid = $last['post_id'];
        $post = get_post( $pid );
        if ( ! $post || ! isset( types_for( $uid )[ $post->post_type ] ) || (int) $post->post_author !== $uid
            || 'future' !== $post->post_status || ! current_user_can( 'edit_post', $pid )
            || ! current_user_can( get_post_type_object( $post->post_type )->cap->publish_posts ) || $last['when'] <= time() + 60
            || $post->post_date_gmt !== gmdate( 'Y-m-d H:i:s', $last['when'] )
            || ! delete_option( $key . '_cancel' ) ) {
            return false;
        }
        record_event( $key, 'cancelling', $pid );
        if ( wp_update_post( array( 'ID' => $pid, 'post_status' => 'draft' ) )
            && 'draft' === get_post_status( $pid ) && ! wp_next_scheduled( 'publish_future_post', array( $pid ) ) ) {
            return record_event( $key, 'cancelled', $pid );
        }
        return record_event( $key, 'check', $pid );
    }
    $p = get_option( $key );
    if ( ! $p || $p['expires'] <= time() ) {
        return false;
    }
    if ( 'discard' === $op ) {
        return delete_option( $key ) && record_event( $key, 'discarded' );
    }
    $when = $p['when'];
    $plan = editorial_plan( $uid, $p['input'] );
    $type = $plan ? get_post_type_object( $plan['type'] ) : null;
    if ( ! permits( $uid, $p['input'] ) || ! $plan || $plan !== $p['plan']
        || ( $plan['target'] ? 'update' : ( $when ? 'schedule' : 'draft' ) ) !== $op
        || ( $when && ( ! current_user_can( $type->cap->publish_posts ) || ! safe_time( $when ) ) )
        || ! delete_option( $key ) ) {
        return false;
    }
    // Consume the immutable proposal before any post write. Never replay a lost response.
    record_event( $key, 'creating' );
    $title = literal_text( $p['title'] );
    $body = paragraph_blocks( $p['body'] );
    $fields = array( 'post_title' => $title, 'post_content' => $body );
    if ( $plan['target'] ) {
        $pid = wp_update_post( wp_slash( $fields + array( 'ID' => $plan['target'] ) ) );
    } else {
        $fields['post_author'] = $uid;
        $fields['post_status'] = 'draft';
        $fields['post_type'] = $plan['type'];
        if ( isset( $plan['terms']['category'] ) ) {
            $fields['post_category'] = array_keys( $plan['terms']['category'] );
        }
        $pid = wp_insert_post( wp_slash( $fields ) );
    }
    if ( ! $pid ) {
        return record_event( $key, 'check' );
    }
    record_event( $key, 'verifying', $pid );
    $matches = static function ( $post, $status ) use ( $uid, $title, $body, $plan ) {
        return $post && (int) $post->post_author === $uid && $plan['type'] === $post->post_type
            && $status === $post->post_status && $title === $post->post_title && $body === $post->post_content;
    };
    if ( ! $matches( get_post( $pid ), $plan['status'] ?? 'draft' ) || ! apply_editorial( $pid, $plan ) ) {
        return record_event( $key, 'check', $pid );
    }
    if ( ! $when ) {
        return record_event( $key, $plan['target'] ? 'updated' : 'draft', $pid );
    }
    $gmt = gmdate( 'Y-m-d H:i:s', $when );
    if ( ! available( $uid ) || ! current_user_can( 'edit_post', $pid ) || ! current_user_can( $type->cap->publish_posts )
        || ! safe_time( $when ) || ! wp_update_post( array(
            'ID' => $pid, 'post_status' => 'future', 'post_date_gmt' => $gmt,
            'post_date' => get_date_from_gmt( $gmt ), 'edit_date' => true,
        ) ) ) {
        return record_event( $key, 'check', $pid );
    }
    $post = get_post( $pid );
    if ( ! $matches( $post, 'future' ) || $post->post_date_gmt !== $gmt
        || wp_next_scheduled( 'publish_future_post', array( $pid ) ) !== $when ) {
        return record_event( $key, 'check', $pid );
    }
    add_option( $key . '_cancel', 1, '', false );
    wp_schedule_single_event( $when + 30 * DAY_IN_SECONDS, 'nem_expire_review', array( $key . '_cancel' ) );
    return record_event( $key, 'scheduled', $pid, $when );
}
