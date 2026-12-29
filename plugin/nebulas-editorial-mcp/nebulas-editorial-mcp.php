<?php
/**
 * Plugin Name: Nebulas Editorial MCP
 * Description: Review private MCP proposals and approve drafts or scheduled posts.
 * Version: 0.5.2
 * Author: Nebulas Software
 * Author URI: https://nebulas-software.com/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Domain Path: /languages
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Text Domain: nebulas-editorial-mcp
 */

namespace Nebulas\EditorialMCP;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/editorial.php';
require_once __DIR__ . '/workflow.php';
require_once __DIR__ . '/review.php';
require_once __DIR__ . '/oauth.php';
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/setup.php';
require_once __DIR__ . '/mcp.php';

register_activation_hook( __FILE__, static function ( $network ) {
    if ( ! $network && is_admin() && get_current_user_id() && ! wp_doing_ajax() ) {
        set_transient( 'nem_welcome_' . get_current_user_id(), 1, 120 );
    }
} );
add_action( 'admin_init', static function () {
    global $pagenow;
    $key = 'nem_welcome_' . get_current_user_id();
    if ( 'plugins.php' === $pagenow && ! is_network_admin() && ! isset( $_GET['activate-multi'] )
        && isset( $_GET['activate'] ) && current_user_can( 'edit_posts' ) && delete_transient( $key ) ) {
        wp_safe_redirect( setup_url() );
        exit;
    }
} );

add_action( 'init', static function () {
    load_plugin_textdomain( 'nebulas-editorial-mcp', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
} );

function enabled() {
    return '1' === get_option( 'nem_review_enabled', '0' );
}

function opted_in() {
    global $wpdb;
    return '1' === get_user_meta( get_current_user_id(), $wpdb->get_blog_prefix() . 'nem_review_opt_in', true );
}

add_action( 'admin_init', static function () {
    register_setting( 'nem_review', 'nem_types', array(
        'sanitize_callback' => static function ( $types ) {
            return array_values( array_intersect( array_filter( (array) $types, 'is_string' ), get_post_types( array( 'public' => true, '_builtin' => false ) ) ) );
        },
    ) );
    register_setting( 'nem_review', 'nem_review_enabled', array(
        'sanitize_callback' => static function ( $value ) {
            return '1' === $value ? '1' : '0';
        },
    ) );
} );

add_action( 'admin_menu', static function () {
    add_options_page( 'Nebulas Editorial MCP', 'Nebulas Editorial MCP', 'manage_options', 'nebulas-editorial-mcp', __NAMESPACE__ . '\settings_page' );
} );

function settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    ?>
    <div class="wrap">
        <h1>Nebulas Editorial MCP</h1>
        <?php manual_connection_guide(); ?>
        <form action="options.php" method="post">
            <?php settings_fields( 'nem_review' ); ?>
            <label>
                <input type="checkbox" name="nem_review_enabled" value="1" <?php checked( enabled() ); ?>>
                <?php esc_html_e( 'Allow authors to enable the review and status API in their profiles.', 'nebulas-editorial-mcp' ); ?>
            </label>
            <p><?php esc_html_e( 'Disabling access preserves existing author preferences.', 'nebulas-editorial-mcp' ); ?></p>
            <?php foreach ( get_post_types( array( 'public' => true, '_builtin' => false, 'show_in_rest' => true ), 'objects' ) as $type ) : ?>
                <p><label><input type="checkbox" name="nem_types[]" value="<?php echo esc_attr( $type->name ); ?>"
                    <?php checked( in_array( $type->name, (array) get_option( 'nem_types', array() ), true ) ); ?>>
                    <?php echo esc_html( $type->label ); ?></label></p>
            <?php endforeach; ?>
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}

add_action( 'show_user_profile', static function ( $user ) {
    if ( get_current_user_id() !== $user->ID || ! current_user_can( 'edit_posts' ) || ! enabled() ) {
        return;
    }
    wp_nonce_field( 'nem_review_' . get_current_blog_id(), 'nem_review_nonce', false );
    ?>
    <h2>Nebulas Editorial MCP</h2>
    <label>
        <input type="checkbox" name="nem_review_opt_in" value="1" <?php checked( opted_in() ); ?>>
        <?php esc_html_e( 'Enable my review tools, post status API and optional MCP token on this site.', 'nebulas-editorial-mcp' ); ?>
    </label>
    <?php
} );

function save_preference( $user_id ) {
    global $wpdb;
    $nonce = $_POST['nem_review_nonce'] ?? '';
    if ( get_current_user_id() !== (int) $user_id || ! current_user_can( 'edit_posts' )
        || ! current_user_can( 'edit_user', $user_id ) || ! enabled()
        || ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, 'nem_review_' . get_current_blog_id() ) ) {
        return;
    }
    $key = $wpdb->get_blog_prefix() . 'nem_review_opt_in';
    if ( '1' === ( $_POST['nem_review_opt_in'] ?? '' ) ) {
        update_user_meta( $user_id, $key, '1' );
    } else {
        delete_user_meta( $user_id, $key );
        revoke_all( $user_id );
    }
}
add_action( 'personal_options_update', __NAMESPACE__ . '\save_preference' );

function can_read_status( $request ) {
    if ( ! current_user_can( 'edit_posts' ) || ! enabled() || ! opted_in() ) {
        return false;
    }
    $post = get_post( (int) $request->get_url_params()['id'] );
    return $post && 'post' === $post->post_type
        && (int) $post->post_author === get_current_user_id()
        && current_user_can( 'read_post', $post->ID );
}

add_action( 'rest_api_init', static function () {
    register_rest_route( 'nebulas-editorial-mcp/v1', '/posts/(?P<id>[1-9][0-9]*)', array(
        'methods'             => \WP_REST_Server::READABLE,
        'permission_callback' => __NAMESPACE__ . '\can_read_status',
        'callback'            => static function ( $request ) {
            $id = (int) $request->get_url_params()['id'];
            $response = new \WP_REST_Response( array(
                'id'     => $id,
                'status' => get_post_status( $id ),
            ) );
            $response->header( 'Cache-Control', 'private, no-store' );
            return $response;
        },
    ) );
} );
