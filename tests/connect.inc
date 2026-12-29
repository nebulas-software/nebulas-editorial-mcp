
$setup = array('nem_setup'=>'save','site'=>'on','author'=>'on','native'=>'on','rights'=>array('draft'));
verify_result(!\Nebulas\EditorialMCP\configure($setup), 'setup nonce');
$setup['nem_nonce'] = wp_create_nonce('nem_setup_'.get_current_blog_id());
verify_result(\Nebulas\EditorialMCP\configure($setup), 'one screen');
verify_result(\Nebulas\EditorialMCP\native_enabled(), 'native enabled');
function local_oauth($path,$args) {
    $request = new WP_REST_Request('POST','/nebulas-editorial-mcp/v1/'.$path);
    if ('register' === $path) {
        $request->set_header('Content-Type','application/json');
        $request->set_body(wp_json_encode($args));
    } else {
        $request->set_body_params($args);
    }
    return rest_do_request($request);
}
$loopback = static function() {
    return array('response'=>array('code'=>200),'body'=>wp_json_encode(\Nebulas\EditorialMCP\metadata()));
};
add_filter('pre_http_request',$loopback);
verify_result('ok' === \Nebulas\EditorialMCP\diagnostic(),'discovery health');
remove_filter('pre_http_request',$loopback);
$original = $token;
$aud = \Nebulas\EditorialMCP\resource_url();
$auth_meta = \Nebulas\EditorialMCP\metadata();
verify_result($auth_meta['authorization_response_iss_parameter_supported'] && 'https' === wp_parse_url($auth_meta['issuer'],PHP_URL_SCHEME),'issuer');
verify_result(local_oauth('register',array('redirect_uris'=>array('https://other.invalid')))->get_status()===400,'fixed callbacks');
verify_result('https://grok.com/connectors-oauth-exchange-code/' === \Nebulas\EditorialMCP\clients()['grok'], 'Grok callback');
verify_result(400===local_oauth('register',array('redirect_uris'=>array('https://grok.com/connectors-oauth-exchange-code')))->get_status(),'Grok exact redirect');
foreach (\Nebulas\EditorialMCP\clients() as $client=>$uri) {
    $registered = local_oauth('register',array('redirect_uris'=>array($uri)));
    verify_result(201 === $registered->get_status() && $client===$registered->get_data()['client_id'],'registration');
    $proof = bin2hex(random_bytes(32));
    $q = array('response_type'=>'code','client_id'=>$client,'redirect_uri'=>$uri,'state'=>'opaque-state',
        'resource'=>$aud,'code_challenge_method'=>'S256','code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$proof,true)),'+/','-_'),'='));
    foreach (array('resource'=>'wrong','redirect_uri'=>'https://other.invalid','code_challenge_method'=>'plain','scope'=>'publish') as $field=>$value) {
        verify_result(!\Nebulas\EditorialMCP\valid_authorization(array_merge($q,array($field=>$value))), 'invalid '.$field);
    }
    $code = \Nebulas\EditorialMCP\make_code($q,$admin);
    verify_result($code && !\Nebulas\EditorialMCP\make_code($q,$user->ID),'consent');
    $exchange = array('grant_type'=>'authorization_code','code'=>$code,'client_id'=>$client,'redirect_uri'=>$uri,
        'resource'=>$aud,'code_verifier'=>$proof);
    verify_result(400===local_oauth('token',array_merge($exchange,array('code_verifier'=>str_repeat('a',64))))->get_status(),'PKCE');
    $response = local_oauth('token',$exchange);
    verify_result(200===$response->get_status() && 400===local_oauth('token',$exchange)->get_status(),'single use code');
    $pair = $response->get_data();
    $token[1] = $pair['access_token'];
    wp_set_current_user(0);
    verify_result(200===send_rpc('tools/list')->get_status(),'native access');
    verify_result(false===call_tool('propose_post',$input+array('publish_at'=>gmdate('Y-m-d\TH:i:s\Z',time()+7200))),'schedule disabled');
    verify_result(false===call_tool('propose_post',$replace),'update disabled');
    $refresh = array('grant_type'=>'refresh_token','client_id'=>$client,'resource'=>$aud,'refresh_token'=>$pair['refresh_token']);
    if ('grok' === $client) {
        verify_result(400===local_oauth('token',array_merge($refresh,array('client_id'=>'claude')))->get_status(),'Grok refresh client binding');
        verify_result(isset(call_tool('list_categories',array())['categories'][1]),'Grok categories');
    }
    $renew = local_oauth('token',$refresh);
    verify_result(200===$renew->get_status() && 400===local_oauth('token',$refresh)->get_status(),'refresh rotation');
    verify_result(401===send_rpc('tools/list')->get_status(),'old access invalid');
    $token[1]=$renew->get_data()['access_token'];
    verify_result(200===send_rpc('tools/list')->get_status(),'renewed token');
    wp_set_current_user($admin);
    ob_start();
    \Nebulas\EditorialMCP\setup_panel();
    $panel = ob_get_clean();
    foreach (array('Add custom MCP server','Add custom connector','New Connector','list_categories',esc_html(\Nebulas\EditorialMCP\resource_url())) as $hint) {
        verify_result(false !== strpos($panel,$hint),'manual connection guide');
    }
    verify_result(false!==strpos($panel,'value="'.$client.'"'),'connection dashboard');
    verify_result(\Nebulas\EditorialMCP\configure(array('nem_setup'=>$client,'nem_nonce'=>$setup['nem_nonce'])),'disconnect');
    verify_result(401===send_rpc('tools/list')->get_status(),'disconnected');
}
$token=$original;
$setup['rights']=array('draft','schedule','update');
\Nebulas\EditorialMCP\configure($setup);
