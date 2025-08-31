<?php

/**
 * Plugin Name: Admin Dashboard Notes (Lite)
 * Plugin URI: https://wordpress.org/plugins/wp-admin-sticky-notes/
 * Description: A simple plugin that lets WordPress admins create sticky notes on the dashboard. Notes are stored as a custom post type (admin_note). Plain text only.
 * Version: 1.0.0
 * Author: Sunny Dadi
 * Author URI: https://sunnydadi.me
 * Text Domain: wp-admin-sticky-notes
 * Domain Path: /languages
 * License: GPLv2 or later
 */

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

define('WANS_VERSION', '1.0.0');
define('WANS_PLUGIN_FILE', __FILE__);
define('WANS_PLUGIN_DIR', plugin_dir_path(__FILE__));

/* Load textdomain */
function wans_load_textdomain()
{
    load_plugin_textdomain('wp-admin-sticky-notes', false, dirname(plugin_basename(__FILE__)) . '/languages');
}
add_action('plugins_loaded', 'wans_load_textdomain');

/* Register dashboard widget */
function wans_register_dashboard_widget()
{
    wp_add_dashboard_widget(
        'wans_sticky_notes_widget',
        __('Sticky Notes', 'wp-admin-sticky-notes'),
        'wans_render_dashboard_widget'
    );
}
add_action('wp_dashboard_setup', 'wans_register_dashboard_widget');

/* Register custom post type for notes */
function wans_register_post_type()
{
    $labels = array(
        'name' => __('Admin Notes', 'wp-admin-sticky-notes'),
        'singular_name' => __('Admin Note', 'wp-admin-sticky-notes'),
    );

    $args = array(
        'labels' => $labels,
        'public' => false,
        'show_ui' => false,
        'show_in_menu' => false,
        'supports' => array('title', 'editor'),
        'capability_type' => 'post',
        'has_archive' => false,
        'exclude_from_search' => true,
    );

    register_post_type('admin_note', $args);
}
add_action('init', 'wans_register_post_type');

/* Enqueue admin assets only on dashboard */
function wans_admin_assets($hook)
{
    // Dashboard main page is index.php
    if ('index.php' !== $hook) {
        return;
    }

    wp_register_style('wans-admin', plugins_url('assets/css/admin.css', WANS_PLUGIN_FILE), array(), WANS_VERSION);
    wp_enqueue_style('wans-admin');

    wp_register_script('wans-admin', plugins_url('assets/js/admin.js', WANS_PLUGIN_FILE), array(), WANS_VERSION, true);
    wp_localize_script('wans-admin', 'wansData', array(
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce'    => wp_create_nonce('wans_notes'),
    ));
    wp_enqueue_script('wans-admin');
}
add_action('admin_enqueue_scripts', 'wans_admin_assets');

/* Render dashboard widget */
function wans_render_dashboard_widget()
{
    if (!current_user_can('edit_posts')) {
        echo '<p>' . esc_html__('You do not have permission to manage admin notes.', 'wp-admin-sticky-notes') . '</p>';
        return;
    }

?>
    <div class="wans-sticky">
        <form id="wans-note-form">
            <input type="hidden" id="wans-note-id" name="note_id" value="" />
            <p>
                <label for="wans-note-title" class="screen-reader-text"><?php esc_attr_e('Title', 'wp-admin-sticky-notes'); ?></label>
                <input type="text" id="wans-note-title" name="title" placeholder="<?php echo esc_attr__('Title (optional)', 'wp-admin-sticky-notes'); ?>" style="width:100%" />
            </p>
            <p>
                <label for="wans-note-content" class="screen-reader-text"><?php esc_attr_e('Content', 'wp-admin-sticky-notes'); ?></label>
                <textarea id="wans-note-content" name="content" rows="4" placeholder="<?php echo esc_attr__('Note content (plain text only)', 'wp-admin-sticky-notes'); ?>" style="width:100%"></textarea>
            </p>
            <p>
                <button id="wans-create" class="button button-primary" type="submit"><?php esc_html_e('Add Note', 'wp-admin-sticky-notes'); ?></button>
                <button id="wans-cancel" class="button" type="button" style="display:none"><?php esc_html_e('Cancel', 'wp-admin-sticky-notes'); ?></button>
                <span id="wans-status" aria-live="polite"></span>
            </p>
        </form>

        <div id="wans-notes-list">
            <?php
            $notes = get_posts(array(
                'post_type' => 'admin_note',
                'post_status' => 'publish',
                'posts_per_page' => 50,
                'orderby' => 'date',
                'order' => 'DESC',
            ));

            if (empty($notes)) {
                echo '<p>' . esc_html__('No notes yet.', 'wp-admin-sticky-notes') . '</p>';
            } else {
                echo '<ul class="wans-note-items">';
                foreach ($notes as $note) {
                    $title = $note->post_title ? esc_html($note->post_title) : esc_html__('(no title)', 'wp-admin-sticky-notes');
                    $content = esc_html(wp_trim_words($note->post_content, 20, '...'));
                    $date = esc_html(get_the_date('', $note));
                    printf('<li data-id="%1$d"><strong class="wans-note-title">%2$s</strong> <span class="wans-note-date">%4$s</span><div class="wans-note-content">%3$s</div><div class="wans-note-actions"><a href="#" class="wans-edit-note" data-id="%1$d">%5$s</a> | <a href="#" class="wans-delete-note" data-id="%1$d">%6$s</a></div></li>', intval($note->ID), $title, $content, $date, esc_html__('Edit', 'wp-admin-sticky-notes'), esc_html__('Delete', 'wp-admin-sticky-notes'));
                }
                echo '</ul>';
            }
            ?>
        </div>
    </div>
<?php
}

/* AJAX save handler */
function wans_ajax_save_note()
{
    // Check nonce
    if (! isset($_REQUEST['_wpnonce']) || ! wp_verify_nonce(wp_unslash($_REQUEST['_wpnonce']), 'wans_save_notes')) {
        wp_send_json_error(array('message' => __('Invalid nonce', 'wp-admin-sticky-notes')), 403);
    }

    if (! is_user_logged_in()) {
        wp_send_json_error(array('message' => __('Not authenticated', 'wp-admin-sticky-notes')), 401);
    }

    $user_id = get_current_user_id();

    $note = isset($_REQUEST['note']) ? wp_unslash($_REQUEST['note']) : '';
    // Enforce plain text only
    $note = sanitize_textarea_field($note);

    // If empty, remove meta
    if ('' === $note) {
        delete_user_meta($user_id, 'wans_sticky_notes');
        wp_send_json_success(array('message' => __('Note cleared', 'wp-admin-sticky-notes')));
    }

    // If the value is identical to what's stored, consider it a success (no-op)
    $existing = get_user_meta($user_id, 'wans_sticky_notes', true);
    if (is_string($existing) && $existing === $note) {
        wp_send_json_success(array('message' => __('Saved', 'wp-admin-sticky-notes')));
    }

    $saved = update_user_meta($user_id, 'wans_sticky_notes', $note);

    if (false !== $saved) {
        // update_user_meta returns meta_id (int) when added, true when updated, false on failure
        wp_send_json_success(array('message' => __('Saved', 'wp-admin-sticky-notes')));
    }

    wp_send_json_error(array('message' => __('Could not save', 'wp-admin-sticky-notes')));
}
add_action('wp_ajax_wans_save_note', 'wans_ajax_save_note');

/* AJAX: create note */
function wans_ajax_create_note()
{
    if (! current_user_can('edit_posts')) {
        wp_send_json_error(array('message' => __('Forbidden', 'wp-admin-sticky-notes')), 403);
    }

    if (! isset($_REQUEST['_wpnonce']) || ! wp_verify_nonce(wp_unslash($_REQUEST['_wpnonce']), 'wans_notes')) {
        wp_send_json_error(array('message' => __('Invalid nonce', 'wp-admin-sticky-notes')), 403);
    }

    $title = isset($_REQUEST['title']) ? sanitize_text_field(wp_unslash($_REQUEST['title'])) : '';
    $content = isset($_REQUEST['content']) ? sanitize_textarea_field(wp_unslash($_REQUEST['content'])) : '';

    $postarr = array(
        'post_type'    => 'admin_note',
        'post_title'   => $title,
        'post_content' => $content,
        'post_status'  => 'publish',
    );

    $id = wp_insert_post($postarr);

    if ($id && ! is_wp_error($id)) {
        wp_send_json_success(array('message' => __('Created', 'wp-admin-sticky-notes'), 'id' => intval($id)));
    }

    wp_send_json_error(array('message' => __('Could not create note', 'wp-admin-sticky-notes')));
}
add_action('wp_ajax_wans_create_note', 'wans_ajax_create_note');

/* AJAX: update note */
function wans_ajax_update_note()
{
    if (! current_user_can('edit_posts')) {
        wp_send_json_error(array('message' => __('Forbidden', 'wp-admin-sticky-notes')), 403);
    }

    if (! isset($_REQUEST['_wpnonce']) || ! wp_verify_nonce(wp_unslash($_REQUEST['_wpnonce']), 'wans_notes')) {
        wp_send_json_error(array('message' => __('Invalid nonce', 'wp-admin-sticky-notes')), 403);
    }

    $id = isset($_REQUEST['note_id']) ? intval($_REQUEST['note_id']) : 0;
    if (! $id) {
        wp_send_json_error(array('message' => __('Missing note id', 'wp-admin-sticky-notes')));
    }

    $post = get_post($id);
    if (! $post || 'admin_note' !== $post->post_type) {
        wp_send_json_error(array('message' => __('Invalid note', 'wp-admin-sticky-notes')));
    }

    $title = isset($_REQUEST['title']) ? sanitize_text_field(wp_unslash($_REQUEST['title'])) : '';
    $content = isset($_REQUEST['content']) ? sanitize_textarea_field(wp_unslash($_REQUEST['content'])) : '';

    $postarr = array(
        'ID'           => $id,
        'post_title'   => $title,
        'post_content' => $content,
    );

    $res = wp_update_post($postarr, true);
    if ($res && ! is_wp_error($res)) {
        wp_send_json_success(array('message' => __('Updated', 'wp-admin-sticky-notes')));
    }

    wp_send_json_error(array('message' => __('Could not update note', 'wp-admin-sticky-notes')));
}
add_action('wp_ajax_wans_update_note', 'wans_ajax_update_note');

/* AJAX: delete note */
function wans_ajax_delete_note()
{
    if (! current_user_can('edit_posts')) {
        wp_send_json_error(array('message' => __('Forbidden', 'wp-admin-sticky-notes')), 403);
    }

    if (! isset($_REQUEST['_wpnonce']) || ! wp_verify_nonce(wp_unslash($_REQUEST['_wpnonce']), 'wans_notes')) {
        wp_send_json_error(array('message' => __('Invalid nonce', 'wp-admin-sticky-notes')), 403);
    }

    $id = isset($_REQUEST['note_id']) ? intval($_REQUEST['note_id']) : 0;
    if (! $id) {
        wp_send_json_error(array('message' => __('Missing note id', 'wp-admin-sticky-notes')));
    }

    $res = wp_delete_post($id, true);
    if ($res) {
        wp_send_json_success(array('message' => __('Deleted', 'wp-admin-sticky-notes')));
    }

    wp_send_json_error(array('message' => __('Could not delete note', 'wp-admin-sticky-notes')));
}
add_action('wp_ajax_wans_delete_note', 'wans_ajax_delete_note');

/* AJAX: get a single note */
function wans_ajax_get_note()
{
    if (! current_user_can('edit_posts')) {
        wp_send_json_error(array('message' => __('Forbidden', 'wp-admin-sticky-notes')), 403);
    }

    if (! isset($_REQUEST['_wpnonce']) || ! wp_verify_nonce(wp_unslash($_REQUEST['_wpnonce']), 'wans_notes')) {
        wp_send_json_error(array('message' => __('Invalid nonce', 'wp-admin-sticky-notes')), 403);
    }

    $id = isset($_REQUEST['note_id']) ? intval($_REQUEST['note_id']) : 0;
    if (! $id) {
        wp_send_json_error(array('message' => __('Missing note id', 'wp-admin-sticky-notes')));
    }

    $post = get_post($id);
    if (! $post || 'admin_note' !== $post->post_type) {
        wp_send_json_error(array('message' => __('Invalid note', 'wp-admin-sticky-notes')));
    }

    wp_send_json_success(array('id' => $post->ID, 'title' => $post->post_title, 'content' => $post->post_content));
}
add_action('wp_ajax_wans_get_note', 'wans_ajax_get_note');

/* Add link to plugin action links (Settings) */
function wans_plugin_action_links($links)
{
    $settings_link = '<a href="' . esc_url(admin_url('/')) . '">' . esc_html__('Dashboard', 'wp-admin-sticky-notes') . '</a>';
    array_unshift($links, $settings_link);
    return $links;
}
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'wans_plugin_action_links');

/* Provide a small privacy export/erase support */
function wans_personal_data_exporter($email_address, $page = 1)
{
    // Not exporting here: user meta per-user is accessible via user data export tools.
    return array(array(), false);
}
add_filter('wp_privacy_personal_data_exporters', 'wans_personal_data_exporter');
