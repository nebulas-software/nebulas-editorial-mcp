
function approve_fixture($args,$action='draft') {
    $q = call_tool('propose_post',$args);
    verify_result(!empty($q['preview_id']), 'propose '.$args['title']);
    $ref = $q['preview_id'];
    $res = \Nebulas\EditorialMCP\decide($ref,$action,wp_create_nonce(get_current_blog_id().":$action:$ref"));
    verify_result($res === ('draft' === $action ? 'draft' : 'updated'), 'approve '.$args['title'].' '.$res);
    $history = get_transient(\Nebulas\EditorialMCP\review_key(get_current_user_id(),$ref).'_log');
    return end($history)['post_id'];
}
register_post_type('book',array('public'=>true,'show_in_rest'=>true,'supports'=>array('title','editor','revisions')));
register_taxonomy('genre','book',array('public'=>true,'show_in_rest'=>true));
$book = array('post_type'=>'book','title'=>'Book','text'=>'New text');
verify_result(!call_tool('propose_post',$book),'type denied');
update_option('nem_types',array('book'));
$genre = wp_insert_term('Essay','genre')['term_id'];
$book_id = approve_fixture($book + array('terms'=>array('genre'=>array($genre))));
verify_result(has_term($genre,'genre',$book_id),'custom taxonomy');
$tag = wp_insert_term('New tag','post_tag')['term_id'];
$upload = wp_upload_bits('fixture.png',null,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
$img = wp_insert_attachment(array('post_title'=>'Fixture','post_status'=>'inherit','post_mime_type'=>'image/png'),$upload['file']);
wp_update_attachment_metadata($img,wp_generate_attachment_metadata($img,$upload['file']));
$opts = call_tool('editorial_options',array('taxonomy'=>'post_tag','images'=>true));
verify_result(in_array($img,array_column($opts['images'],'id'),true) && in_array($tag,array_column($opts['terms'],'id'),true),'discovery');
$rich = approve_fixture($input + array('image_id'=>$img,'terms'=>array('post_tag'=>array($tag)),
    'seo_title'=>'Search title','description'=>'Search description'));
verify_result(get_post_thumbnail_id($rich)===$img && has_tag($tag,$rich) && 'Search title' === get_post_meta($rich,'_nem_title',true),'rich post');
verify_result(load_textdomain('nebulas-editorial-mcp',WP_PLUGIN_DIR.'/nebulas-editorial-mcp/languages/nebulas-editorial-mcp-it_IT.mo','it_IT'), 'load Italian');
verify_result('Proposte recenti' === __('Recent proposals','nebulas-editorial-mcp'), 'Italian UI');
unload_textdomain('nebulas-editorial-mcp',true);
wp_update_post(array('ID'=>$rich,'post_status'=>'publish'));
$previous_query = $GLOBALS['wp_query'];
$GLOBALS['wp_query'] = new WP_Query(array('p'=>$rich));
$GLOBALS['post'] = get_post($rich);
verify_result('Search title' === \Nebulas\EditorialMCP\seo_value('title')
    && 'Search description' === \Nebulas\EditorialMCP\seo_value('description'),'public seo');
$GLOBALS['wp_query'] = $previous_query;
wp_reset_postdata();
verify_result(!call_tool('propose_post',$input+array('image_id'=>$rich)), 'invalid image');
$page = array('post_type'=>'page','title'=>'About','text'=>'Initial');
$page_id = approve_fixture($page);
verify_result('page' === get_post_type($page_id),'page');
$replace = array('post_id'=>$page_id,'post_type'=>'page','title'=>'About us','text'=>'Replacement');
$stale = call_tool('propose_post',$replace)['preview_id'];
wp_update_post(array('ID'=>$page_id,'post_title'=>'Changed elsewhere'));
verify_result(!\Nebulas\EditorialMCP\decide($stale,'update',wp_create_nonce(get_current_blog_id().":update:$stale")), 'revision conflict');
verify_result(approve_fixture($replace,'update') === $page_id && get_the_title($page_id)==='About us','update existing');
verify_result(!call_tool('propose_post',$input+array('post_id'=>$id)), 'other author denied');
ob_start();
\Nebulas\EditorialMCP\dashboard($admin);
$table = ob_get_clean();
verify_result(false!==strpos($table,'About us') && false!==strpos($table,'Book'),'dashboard');
