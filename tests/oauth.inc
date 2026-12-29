
$original = $token;
$token[1] = 'test-fixture-opaque-token';
verify_result(401 === send_rpc('tools/list')->get_status(), 'oauth disabled');
add_filter('nem_oauth_config',static function() {
    return array('issuer'=>'https://issuer.example','introspection'=>'https://issuer.example/check',
        'client_id'=>'fixture','client_secret'=>'fixture');
});
add_filter('nem_oauth_user_id',static function($uid,$issuer,$sub,$blog) {
    return 'author-fixture' === $sub && get_current_blog_id() === $blog ? 1 : 0;
},10,4);
$metadata = rest_do_request('/nebulas-editorial-mcp/v1/resource')->get_data();
verify_result('https://issuer.example' === $metadata['authorization_servers'][0], 'issuer discovery');
$valid = array('iss'=>'https://issuer.example','sub'=>'author-fixture','aud'=>$metadata['resource'],
    'active'=>true,'exp'=>time()+60,'scope'=>'editorial.review');
$claims = $valid;
$mock = static function($response,$args,$url) use (&$claims) {
    verify_result('https://issuer.example/check' === $url && 0 === $args['redirection']
        && 'test-fixture-opaque-token' === $args['body']['token'],'introspection target');
    return array('response'=>array('code'=>200),'body'=>wp_json_encode($claims));
};
add_filter('pre_http_request',$mock,10,3);
wp_set_current_user(0);
verify_result(200 === send_rpc('tools/list')->get_status(), 'oauth valid');
foreach (array('active'=>false,'aud'=>'wrong','iss'=>'wrong','exp'=>time()-1,'sub'=>'other','scope'=>'other','nbf'=>time()+30) as $field=>$bad) {
    $claims = array_merge($valid,array($field=>$bad));
    verify_result(401 === send_rpc('tools/list')->get_status(),'oauth denied '.$field);
}
remove_filter('pre_http_request',$mock,10);
$token = $original;
wp_set_current_user($admin);
