<?php
require '/wordpress/wp-load.php';
list($due,$posts,$start) = json_decode(file_get_contents('/tmp/delivery.json'),true);
$event = json_decode(file_get_contents('/tmp/published.json'),true);
wp_set_current_user(0);
if (!$event || $event[0] !== $posts['deliver'] || !$event[2] || $event[1] <= $due
    || $start >= $due || 'publish' !== get_post_status($posts['deliver'])
    || 200 !== rest_do_request('/wp/v2/posts/'.$posts['deliver'])->get_status()
    || 'draft' !== get_post_status($posts['cancel'])
    || rest_do_request('/wp/v2/posts/'.$posts['cancel'])->get_status() < 400
    || wp_next_scheduled('publish_future_post',array($posts['cancel']))) {
    echo 'Failed assertion delivery ' . json_encode(array($start,$due,$event,get_post_status($posts['deliver']),get_post_status($posts['cancel'])));
    exit(1);
}
file_put_contents('/acceptance/delivery.json', json_encode(array(
    'private_at' => gmdate('c',$start),
    'due_utc' => gmdate('c',$due),
    'published_utc' => gmdate('c',$event[1]),
    'delay_seconds' => $event[1]-$due,
    'wp_doing_cron' => $event[2],
    'cancelled_status' => get_post_status($posts['cancel']),
)));
