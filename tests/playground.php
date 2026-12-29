<?php
define('WP_DISABLE_FATAL_ERROR_HANDLER', true);
require '/wordpress/wp-load.php';

function verify_result( $ok, $label ) {
    if ( ! $ok ) {
        echo "Failed assertion " . $label;
        exit(1);
    }
}
function request_post( $path, $data ) {
    $request = new WP_REST_Request( 'POST', '/wp/v2/posts' . $path );
    $request->set_body_params( $data );
    $response = rest_do_request( $request );
    verify_result( $response->get_status() < 300, $path . wp_json_encode( $response->get_data() ) );
    return $response->get_data();
}

update_option( 'timezone_string', 'Europe/Rome' );
$user = new WP_User( wp_create_user( 'testauthor', wp_generate_password() ) );
$user->set_role( 'subscriber' );
$user->add_cap( 'edit_posts' );
$user->add_cap( 'publish_posts' );
wp_set_current_user( $user->ID );
$draft = request_post( '', array( 'status'=>'draft', 'title'=>'Sample', 'content'=>'Body', 'categories'=>array(1) ) );
$id = $draft['id'];
verify_result( 'draft' === $draft['status'] && 'Body' === $draft['content']['raw'], 'draft' );
$route = '/nebulas-editorial-mcp/v1/posts/' . $id;
verify_result( 403 === rest_do_request($route)->get_status(), 'disabled by default' );
require_once ABSPATH . 'wp-admin/includes/admin.php';
ob_start();
\Nebulas\EditorialMCP\settings_page();
verify_result( '' === ob_get_clean(), 'admin settings denied' );
wp_set_current_user(1);
ob_start();
\Nebulas\EditorialMCP\settings_page();
$settings = ob_get_clean();
verify_result( false !== strpos($settings, 'name="nem_review_enabled"')
    && false !== strpos($settings, 'name="_wpnonce"'), 'settings form' );
update_option('nem_review_enabled', '1');
wp_set_current_user($user->ID);
ob_start();
do_action('show_user_profile', wp_get_current_user());
$profile = ob_get_clean();
verify_result( false !== strpos($profile, 'name="nem_review_opt_in"')
    && preg_match('/name="nem_review_nonce" value="([^"]+)"/', $profile, $matches), 'profile form' );
verify_result( 403 === rest_do_request($route)->get_status(), 'no opt-in' );
$_POST = array('nem_review_opt_in'=>'1', 'nem_review_nonce'=>'invalid');
\Nebulas\EditorialMCP\save_preference($user->ID);
verify_result( 403 === rest_do_request($route)->get_status(), 'nonce' );
$_POST['nem_review_nonce'] = $matches[1];
do_action('personal_options_update', $user->ID);
verify_result( array('id'=>$id,'status'=>'draft') === rest_do_request($route)->get_data(), 'owner' );
foreach ( array(0,1) as $other ) {
    wp_set_current_user( $other );
    if ( $other ) {
        $_POST['nem_review_nonce'] = wp_create_nonce('nem_review_' . get_current_blog_id());
        \Nebulas\EditorialMCP\save_preference($other);
        verify_result( \Nebulas\EditorialMCP\opted_in(), 'admin opted in' );
    }
    verify_result( rest_do_request($route)->get_status() >= 400, 'cross-author' );
}
wp_set_current_user( $user->ID );
$when = time() + 86400;
$date = gmdate('Y-m-d\TH:i:s', $when);
$future = request_post( "/$id", array('status'=>'future', 'date_gmt'=>$date) );
verify_result( 'Body' === $future['content']['raw'] && 'Sample' === $future['title']['raw']
    && array(1) === $future['categories'], 'future content' );
verify_result( 'future' === $future['status'] && $date === $future['date_gmt'], 'date drift' );
verify_result( $when === wp_next_scheduled('publish_future_post', array($id)), 'cron drift' );
$view = new WP_REST_Request('GET', "/wp/v2/posts/$id");
$view->set_query_params(array('context'=>'view', '_fields'=>'id,status,date_gmt,link'));
$data = rest_do_request($view)->get_data();
verify_result( ($data['date_gmt'] ?? '') === $date && $data['status'] === 'future', 'REST view ' . wp_json_encode($data) );
verify_result( 'future' === rest_do_request($route)->get_data()['status'], 'future status' );
update_option('nem_review_enabled', '0');
verify_result( 403 === rest_do_request($route)->get_status(), 'site disabled' );
update_option('nem_review_enabled', '1');
$user->remove_cap('edit_posts');
wp_set_current_user(0);
wp_set_current_user($user->ID);
verify_result( 403 === rest_do_request($route)->get_status(), 'role revoked' );
$user->add_cap('edit_posts');
wp_set_current_user(0);
wp_set_current_user($user->ID);
verify_result( 200 === rest_do_request($route)->get_status(), 'role restored' );
$_POST = array('nem_review_nonce'=>wp_create_nonce('nem_review_' . get_current_blog_id()));
\Nebulas\EditorialMCP\save_preference($user->ID);
verify_result( 403 === rest_do_request($route)->get_status(), 'author revoked' );
