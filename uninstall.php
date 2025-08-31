<?php
// If uninstall not called from WordPress, bail.
if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Delete all user meta keys created by this plugin
$user_query = new WP_User_Query(array('fields' => 'ID'));
if (! empty($user_query->results)) {
    foreach ($user_query->results as $user_id) {
        delete_user_meta($user_id, 'wans_sticky_notes');
    }
}
