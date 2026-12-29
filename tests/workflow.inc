
wp_set_current_user(1);
$admin = get_current_user_id();
$_GET = array();
$_POST = array('ar_action'=>'rotate', '_wpnonce'=>wp_create_nonce('ar_key_' . get_current_blog_id()));
$_REQUEST = $_POST;
ob_start();
\Nebulas\EditorialMCP\inbox();
$screen = ob_get_clean();
verify_result(preg_match('/<code>(1\.[a-f0-9]{64})<\/code>/', $screen, $token), 'generate grant');
function send_rpc($method, $params = array(), $origin = '') {
    global $token;
    $req = new WP_REST_Request('POST', '/nebulas-editorial-mcp/v1/mcp');
    $req->set_header('Authorization', 'Bearer ' . $token[1]);
    $req->set_header('Content-Type', 'application/json');
    if ($origin) $req->set_header('Origin', $origin);
    $req->set_body(wp_json_encode(array('id'=>1,'jsonrpc'=>'2.0','method'=>$method,'params'=>$params)));
    return rest_do_request($req);
}
function call_tool($name, $args) {
    $reply = send_rpc('tools/call', array('name'=>$name,'arguments'=>$args))->get_data();
    return empty($reply['result']['isError']) && isset($reply['result']['content'])
        ? json_decode($reply['result']['content'][0]['text'], true) : false;
}
wp_set_current_user(0);
$_SERVER['HTTPS'] = 'off';
verify_result(send_rpc('initialize')->get_status() >= 400, 'require https');
$_SERVER['HTTPS'] = 'on';
verify_result(send_rpc('initialize')->get_status() === 200, 'initialize');
verify_result(send_rpc('initialize',array(),'https://other.invalid')->get_status() >= 400, 'origin');
verify_result(count(send_rpc('tools/list')->get_data()['result']['tools']) === 4, 'catalog');
verify_result(!call_tool('publish',array()), 'publish forbidden');
verify_result(isset(call_tool('list_categories',array())['categories'][1]), 'category');
$input = array('title'=>'Sample','text'=>'Plain [gallery] <b>','category_id'=>1);
verify_result(!call_tool('propose_post', $input + array('publish_at'=>'tomorrow')), 'invalid date');
foreach (array('draft','schedule','discard') as $action) {
    wp_set_current_user(0);
    $args = $input;
    if ('schedule' === $action) $args['publish_at'] = gmdate('Y-m-d\TH:i:s\Z',time()+7200);
    $proposal = call_tool('propose_post', $args);
    verify_result(!empty($proposal['review_url']), 'proposal');
    $preview = $proposal['preview_id'];
    $query = array('preview_id'=>$preview);
    verify_result('ready' === call_tool('review_status',$query)['state'], 'ready');
    verify_result(!\Nebulas\EditorialMCP\status_for($user->ID,$preview), 'isolated');
    wp_set_current_user($admin);
    $_GET = array('preview'=>$preview);
    $_POST = array();
    ob_start();
    \Nebulas\EditorialMCP\inbox();
    $html = ob_get_clean();
    verify_result(false !== strpos($html,'&lt;b&gt;') && preg_match('/name="_wpnonce" value="([^"]+)"/',$html,$nonce), 'review screen');
    verify_result(!\Nebulas\EditorialMCP\decide($preview,$action,'bad'), 'csrf');
    $proof = 'discard' === $action ? wp_create_nonce(get_current_blog_id().":discard:$preview") : $nonce[1];
    $_POST = array('ar_action'=>$action,'_wpnonce'=>$proof);
    ob_start();
    \Nebulas\EditorialMCP\inbox();
    $result = ob_get_clean();
    verify_result(!\Nebulas\EditorialMCP\decide($preview,$action,$proof), 'single use');
    $state = call_tool('review_status',$query)['state'];
    verify_result($state === array('draft'=>'draft','schedule'=>'future','discard'=>'discarded')[$action], $action . ' got ' . $state);
    if ('schedule' === $action) {
        verify_result(preg_match('/name="_wpnonce" value="([^"]+)"/',$result,$cancel), 'cancel screen');
        verify_result('cancelled' === \Nebulas\EditorialMCP\decide($preview,'cancel',$cancel[1]), 'cancel');
        verify_result('draft' === call_tool('review_status',$query)['state'], 'returned to draft');
    }
}
// An opted-in author cannot approve the administrator's proposal.
$other = \Nebulas\EditorialMCP\propose($user->ID, $input);
verify_result(false === $other, 'opted-out author');
$pending = call_tool('propose_post', $input);
$other_id = $pending['preview_id'];
wp_set_current_user($user->ID);
update_user_meta($user->ID,$GLOBALS['wpdb']->get_blog_prefix().'nem_review_opt_in','1');
verify_result(!\Nebulas\EditorialMCP\decide($other_id,'draft',
    wp_create_nonce(get_current_blog_id().":draft:$other_id")), 'cross-author approval');
wp_set_current_user($admin);
verify_result('ready' === call_tool('review_status',array('preview_id'=>$other_id))['state'], 'proposal intact');
$term_id = wp_insert_category(array('cat_name'=>'Synthetic test'));
$category_input = array_merge($input,array('category_id'=>$term_id));
$changed = call_tool('propose_post',$category_input)['preview_id'];
wp_update_term($term_id,'category',array('name'=>'Changed category'));
verify_result(!\Nebulas\EditorialMCP\decide($changed,'draft',
    wp_create_nonce(get_current_blog_id().":draft:$changed")), 'changed category');
$bad_draft = call_tool('propose_post',$input + array('publish_at'=>gmdate('Y-m-d\TH:i:s\Z',time()+3600)))['preview_id'];
$alter = static function($data) {
    $data['post_title'] = 'Changed by filter';
    return $data;
};
add_filter('wp_insert_post_data',$alter);
verify_result('check' === \Nebulas\EditorialMCP\decide($bad_draft,'schedule',
    wp_create_nonce(get_current_blog_id().":schedule:$bad_draft")), 'draft drift');
remove_filter('wp_insert_post_data',$alter);
$history = get_transient(\Nebulas\EditorialMCP\review_key($admin,$bad_draft).'_log');
$altered_id = end($history)['post_id'];
verify_result('draft' === get_post_status($altered_id) && !wp_next_scheduled('publish_future_post',array($altered_id)), 'drift prevented scheduling');
verify_result(!\Nebulas\EditorialMCP\decide($bad_draft,'schedule',
    wp_create_nonce(get_current_blog_id().":schedule:$bad_draft")), 'no replay after drift');
$expiry = call_tool('propose_post',$input);
$key = \Nebulas\EditorialMCP\review_key($admin,$expiry['preview_id']);
$p = get_option($key);
$p['expires'] = time()-1;
update_option($key,$p);
verify_result(!call_tool('review_status',array('preview_id'=>$expiry['preview_id'])), 'preview expired');
do_action('nem_expire_review',$key);
verify_result(false === get_option($key), 'preview deleted');
set_transient('ar_limit_' . $admin,30,60);
verify_result(!call_tool('propose_post',$input), 'rate limit');
update_user_meta($admin,\Nebulas\EditorialMCP\grant_key(),array(hash('sha256',$token[1]),time()-1));
verify_result(send_rpc('tools/list')->get_status() >= 400, 'grant expired');
delete_user_meta($admin,\Nebulas\EditorialMCP\grant_key());
verify_result(send_rpc('tools/list')->get_status() >= 400, 'grant revoked');
