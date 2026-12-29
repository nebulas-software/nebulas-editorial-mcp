
// Use an unmodified plugin and a real UTC deadline, including its five minute guard.
$due = time() + 312;
$posts = array();
foreach (array('deliver','cancel') as $case) {
    $q = call_tool('propose_post',array('title'=>'Synthetic ' . $case,'text'=>'Fixture',
        'category_id'=>1,'publish_at'=>gmdate('Y-m-d\TH:i:s\Z',$due)));
    $ref = $q['preview_id'];
    $nonce = wp_create_nonce(get_current_blog_id().":schedule:$ref");
    verify_result('scheduled' === \Nebulas\EditorialMCP\decide($ref,'schedule',$nonce), 'accept schedule');
    $history = get_transient(\Nebulas\EditorialMCP\review_key($admin,$ref).'_log');
    $posts[$case] = end($history)['post_id'];
    verify_result($due === wp_next_scheduled('publish_future_post',array($posts[$case])), 'exact due');
    if ('cancel' === $case) {
        $nonce = wp_create_nonce(get_current_blog_id().":cancel:$ref");
        verify_result('cancelled' === \Nebulas\EditorialMCP\decide($ref,'cancel',$nonce), 'accept cancel');
    }
}
wp_set_current_user(0);
foreach ($posts as $pid) {
    verify_result(rest_do_request('/wp/v2/posts/'.$pid)->get_status() >= 400, 'not publicly readable');
}
wp_set_current_user($admin);
file_put_contents('/tmp/delivery.json', wp_json_encode(array($due,$posts,time())));
wp_mkdir_p(WPMU_PLUGIN_DIR);
file_put_contents(WPMU_PLUGIN_DIR . '/observe.php', <<<'PHP'
<?php
add_action('transition_post_status', static function($new,$old,$post) {
    if ('publish' === $new && 'future' === $old) {
        file_put_contents('/tmp/published.json', json_encode(array($post->ID,time(),wp_doing_cron())));
    }
}, 10, 3);
PHP
);
