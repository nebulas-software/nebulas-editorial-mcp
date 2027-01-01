<?php
namespace Nebulas\EditorialMCP;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', static function () {
    if ( current_user_can( 'edit_posts' ) ) {
        add_posts_page( 'Nebulas Editorial MCP', 'Nebulas Editorial MCP', 'edit_posts', 'nebulas-editorial-mcp-inbox', __NAMESPACE__ . '\inbox' );
    }
} );

function grant_key() {
    global $wpdb;
    return $wpdb->get_blog_prefix() . 'nem_grant';
}

function inbox() {
    $uid = get_current_user_id();
    if ( ! current_user_can( 'edit_posts' ) ) {
        return;
    }
    echo '<div class="wrap"><h1>Nebulas Editorial MCP</h1>';
    $id = $_GET['preview'] ?? '';
    $op = $_POST['ar_action'] ?? '';
    if ( ! $id && isset( $_POST['nem_setup'] ) ) {
        $ok = configure( wp_unslash( $_POST ) );
        echo '<p role="status">' . ( $ok ? esc_html__( 'Preferences saved.', 'nebulas-editorial-mcp' ) : esc_html__( 'Unable to save.', 'nebulas-editorial-mcp' ) ) . '</p>';
    }
    if ( ! $id || ! available( $uid ) ) {
        setup_panel();
    }
    if ( ! available( $uid ) ) {
        echo '</div>';
        return;
    }
    if ( ! $id ) {
        if ( in_array( $op, array( 'rotate', 'revoke' ), true ) ) {
            check_admin_referer( 'ar_key_' . get_current_blog_id() );
            delete_user_meta( $uid, grant_key() );
            if ( 'rotate' === $op ) {
                $token = $uid . '.' . bin2hex( random_bytes( 32 ) );
                if ( add_user_meta( $uid, grant_key(), array( hash( 'sha256', $token ), time() + 30 * DAY_IN_SECONDS ), true ) ) {
                    echo '<p>' . esc_html__( 'Copy this private token now. It expires in 30 days.', 'nebulas-editorial-mcp' ) . '</p><code>' . esc_html( $token ) . '</code>';
                }
            }
        }
        dashboard( $uid );
        echo '<details><summary>' . esc_html__( 'Advanced token settings', 'nebulas-editorial-mcp' ) . '</summary>';
        echo '<p><code>' . esc_html( rest_url( 'nebulas-editorial-mcp/v1/mcp' ) ) . '</code></p><form method="post">';
        wp_nonce_field( 'ar_key_' . get_current_blog_id() );
        echo '<button class="button" name="ar_action" value="rotate">' . esc_html__( 'Create or replace MCP token', 'nebulas-editorial-mcp' ) . '</button> ';
        echo '<button class="button" name="ar_action" value="revoke">' . esc_html__( 'Revoke MCP token', 'nebulas-editorial-mcp' ) . '</button></form></details></div>';
        return;
    }
    if ( ! is_string( $id ) || ! wp_is_uuid( $id, 4 ) ) {
        wp_die( 'Invalid ID' );
    }
    if ( $op && ! decide( $id, $op, $_POST['_wpnonce'] ?? '' ) ) {
        echo '<p role="alert">' . esc_html__( 'Action refused. Check permissions, date and current state.', 'nebulas-editorial-mcp' ) . '</p>';
    }
    $key = review_key( $uid, $id );
    $p = get_option( $key );
    $log = get_transient( $key . '_log' );
    $actions = array();
    if ( $p && $p['expires'] > time() ) {
        $plan = $p['plan'];
        if ( $plan !== editorial_plan( $uid, $p['input'] ) ) {
            echo '<p role="alert">' . esc_html__( 'Source changed. Request a fresh proposal.', 'nebulas-editorial-mcp' ) . '</p></div>';
            return;
        }
        if ( $plan['target'] ) {
            $source = get_post( $plan['target'] );
            echo '<h2>' . esc_html__( 'Current content', 'nebulas-editorial-mcp' ) . ' #' . (int) $source->ID . '</h2>';
            echo '<strong>' . esc_html( $source->post_title ) . '</strong><pre style="white-space:pre-wrap;overflow-wrap:anywhere">' . esc_html( $source->post_content ) . '</pre>';
        }
        echo '<h2>' . esc_html__( 'Proposal', 'nebulas-editorial-mcp' ) . ' · ' . esc_html( $plan['type'] ) . '</h2><strong>' . esc_html( $p['title'] ) . '</strong>';
        foreach ( $plan['terms'] as $tax => $terms ) {
            echo '<p>' . esc_html( $tax . ' · ' . implode( ', ', $terms ) ) . '</p>';
        }
        foreach ( $plan['meta'] as $field => $value ) {
            echo '<p>' . esc_html( 'SEO ' . substr( $field, 5 ) . ' · ' . $value ) . '</p>';
        }
        if ( $plan['image'] ) {
            echo wp_kses_post( wp_get_attachment_image( $plan['image']['id'], 'medium' ) );
            echo '<p>' . esc_html( $plan['image']['file'] ) . '</p>';
        }
        echo '<pre style="white-space:pre-wrap;overflow-wrap:anywhere">' . esc_html( $p['body'] ) . '</pre>';
        if ( $plan['target'] ) {
            $actions['update'] = 'publish' === $plan['status']
                ? __( 'Replace live content now', 'nebulas-editorial-mcp' ) : __( 'Replace draft content', 'nebulas-editorial-mcp' );
        } elseif ( $p['when'] ) {
            echo '<p>' . esc_html( wp_date( 'Y-m-d H:i:s P', $p['when'] ) . ' / ' . gmdate( 'c', $p['when'] ) ) . '</p>';
            $actions['schedule'] = __( 'Approve and schedule publication', 'nebulas-editorial-mcp' );
        } else {
            $actions['draft'] = __( 'Approve as draft', 'nebulas-editorial-mcp' );
        }
        $actions['discard'] = __( 'Discard preview', 'nebulas-editorial-mcp' );
    } elseif ( $log ) {
        foreach ( $log as $event ) {
            echo '<p>' . esc_html( wp_date( 'c', $event['at'] ) . ' ' . $event['state'] . ' #' . $event['post_id'] ) . '</p>';
        }
        $pid = $event['post_id'];
        if ( $pid && (int) get_post_field( 'post_author', $pid ) === $uid && current_user_can( 'edit_post', $pid ) ) {
            echo '<p><a href="' . esc_url( get_edit_post_link( $pid ) ) . '">' . esc_html__( 'Edit post and view revisions', 'nebulas-editorial-mcp' ) . '</a></p>';
            if ( 'scheduled' === $event['state'] && 'future' === get_post_status( $pid ) ) {
                $actions['cancel'] = __( 'Cancel schedule and return to draft', 'nebulas-editorial-mcp' );
            }
        }
    } else {
        echo '<p>' . esc_html__( 'Unknown or expired preview.', 'nebulas-editorial-mcp' ) . '</p>';
    }
    foreach ( $actions as $action => $label ) {
        echo '<form method="post">';
        wp_nonce_field( get_current_blog_id() . ":$action:$id" );
        echo '<button class="button" name="ar_action" value="' . esc_attr( $action ) . '">' . esc_html( $label ) . '</button></form>';
    }
    echo '</div>';
}

function dashboard( $uid ) {
    echo '<h2>' . esc_html__( 'Recent proposals', 'nebulas-editorial-mcp' ) . '</h2>';
    echo '<p><a class="button" href="' . esc_url( admin_url( 'media-new.php' ) ) . '">' . esc_html__( 'Add media', 'nebulas-editorial-mcp' ) . '</a></p>';
    echo '<table class="widefat striped"><thead><tr>';
    foreach ( array( __( 'Title', 'nebulas-editorial-mcp' ), __( 'Status', 'nebulas-editorial-mcp' ), __( 'Created', 'nebulas-editorial-mcp' ) ) as $label ) {
        echo '<th scope="col">' . esc_html( $label ) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ( array_reverse( get_option( 'nem_inbox_' . $uid, array() ), true ) as $id => $created ) {
        $state = status_for( $uid, $id );
        if ( ! $state ) {
            continue;
        }
        $key = review_key( $uid, $id );
        $p = get_option( $key );
        $title = $p['title'] ?? substr( $id, 0, 8 );
        if ( ! $p ) {
            $log = get_transient( $key . '_log' );
            $pid = $log ? end( $log )['post_id'] : 0;
            if ( $pid && (int) get_post_field( 'post_author', $pid ) === $uid && current_user_can( 'read_post', $pid ) ) {
                $title = get_the_title( $pid );
            }
        }
        echo '<tr><td><a href="' . esc_url( admin_url( 'edit.php?page=nebulas-editorial-mcp-inbox&preview=' . $id ) ) . '">' . esc_html( $title ) . '</a></td>';
        echo '<td>' . esc_html( $state['state'] ) . '</td><td>' . esc_html( wp_date( 'Y-m-d H:i', $created ) ) . '</td></tr>';
    }
    echo '</tbody></table>';
}
