<?php
// Playground only. Intercept the redirect before any external request.
$_SERVER['HTTPS'] = 'on';
require '/wordpress/wp-load.php';
wp_set_current_user(1);
$decision = 'TEST_DECISION';
$callback = \Nebulas\EditorialMCP\clients()['TEST_CLIENT'];
$_GET = array(
    'action'=>'nem_authorize', 'client_id'=>'TEST_CLIENT', 'redirect_uri'=>$callback,
    'response_type'=>'code','resource'=>\Nebulas\EditorialMCP\resource_url(),
    'code_challenge'=>str_repeat('x',43),'code_challenge_method'=>'S256','state'=>'a/b+test'
);
if ('form' === $decision) {
    $_SERVER['REQUEST_METHOD'] = 'GET';
    ob_start(static function ($html) {
        if (false !== strpos($html,'value="allow"') && false !== strpos($html,'value="deny"')
            && false !== strpos($html,'name="_wpnonce"')) {
            file_put_contents('/tmp/nem-TEST_CLIENT-form-ok','1');
        }
        return '';
    });
} else {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $action = 'nem_authorize_'.get_current_blog_id().hash('sha256',wp_json_encode($_GET));
    $_POST = array('decision'=>$decision, '_wpnonce'=>wp_create_nonce($action));
    $_REQUEST = array_merge($_GET,$_POST);
    add_filter('wp_redirect',static function ($url,$status) use ($callback,$decision) {
        parse_str(wp_parse_url($url, PHP_URL_QUERY),$params);
        $ok = 303 === $status && 0 === strpos($url,$callback.'?')
            && 'a/b+test' === $params['state'] && \Nebulas\EditorialMCP\issuer() === $params['iss'];
        if ('allow' === $decision) {
            $ok = $ok && !empty($params['code']) && !isset($params['error']);
        } else {
            $ok = $ok && 'access_denied' === $params['error'] && !isset($params['code']);
        }
        if ($ok) file_put_contents('/tmp/nem-TEST_CLIENT-'.$decision.'-ok','1');
        return false;
    },10,2);
}
do_action('admin_post_nem_authorize');
