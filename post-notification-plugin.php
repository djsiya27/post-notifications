<?php
/*
Plugin Name: Post Notification Plugin
Description: Sends email notifications to users when a new post is published. Manage recipients dynamically in admin. Logs email activity.
Version: 2.0
Author: Siyabonga Majola
*/

// Default options
function post_notification_default_options() {
    return [
        'enabled' => 1,
        'recipients' => ['siya@example.co.za'],
        'exclude_categories' => '',
    ];
}

// Add default options on activation
function post_notification_activate() {
    $defaults = post_notification_default_options();
    add_option('post_notification_enabled', $defaults['enabled'], '', 'no');
    add_option('post_notification_recipients', implode(',', $defaults['recipients']), '', 'no');
    add_option('post_notification_exclude_categories', $defaults['exclude_categories'], '', 'no');
}
register_activation_hook(__FILE__, 'post_notification_activate');

// Get log file path
function post_notification_get_log_file() {
    $upload_dir = wp_upload_dir();
    return trailingslashit($upload_dir['basedir']) . 'post-notifications.log';
}

// Clear logs
function post_notification_clear_logs() {
    $log_file = post_notification_get_log_file();
    if (file_exists($log_file)) {
        file_put_contents($log_file, '');
    }
}

// Log function
function post_notification_log($message) {
    $log_file = post_notification_get_log_file();
    $date = date('Y-m-d H:i:s');
    file_put_contents($log_file, "[$date] $message\n", FILE_APPEND);
}

// Send email function
function post_notification_send_email($ID, $post) {
    $enabled = get_option('post_notification_enabled', 1);
    if (!$enabled) {
        post_notification_log("Notifications disabled, skipped post ID $ID");
        return;
    }

    if ($post->post_type !== 'post') {
        post_notification_log("Skipped non-post type for post ID $ID");
        return;
    }

    if (get_post_status($ID) !== 'publish') {
        post_notification_log("Skipped unpublished post ID $ID");
        return;
    }

    // Exclude categories
    $exclude = get_option('post_notification_exclude_categories', '');
    if ($exclude) {
        $exclude_ids = array_map('trim', explode(',', $exclude));
        $post_categories = wp_get_post_categories($ID);
        if (array_intersect($exclude_ids, $post_categories)) {
            post_notification_log("Skipped excluded category for post ID $ID");
            return;
        }
    }

    $post_title = $post->post_title;
    $post_permalink = get_permalink($ID);

    $post_excerpt = $post->post_excerpt;
    if (empty($post_excerpt)) {
        $post_excerpt = wp_trim_words(strip_tags($post->post_content), 30, '...');
    }

    $author_name = get_the_author_meta('display_name', $post->post_author);
    $featured_image_url = get_the_post_thumbnail_url($ID, 'full');

    $subject = 'New Post Published: ' . $post_title;

    $message = "A new post has been published on your site.\n\n";
    $message .= 'Title: ' . $post_title . "\n";
    $message .= 'Author: ' . $author_name . "\n";
    $message .= 'Excerpt: ' . $post_excerpt . "\n";
    if ($featured_image_url) $message .= 'Featured Image: ' . $featured_image_url . "\n";
    $message .= 'Link: ' . $post_permalink;

    $recipients = get_option('post_notification_recipients', '');
    $to = array_map('trim', explode(',', $recipients));

    $sent = wp_mail($to, $subject, $message);

    if ($sent) {
        post_notification_log("Email sent successfully for post ID $ID to: $recipients");
    } else {
        post_notification_log("Email FAILED for post ID $ID to: $recipients");
    }
}

// Trigger only on first publish (manual or scheduled)
add_action('transition_post_status', function($new_status, $old_status, $post) {
    if ($new_status === 'publish' && $old_status !== 'publish' && $post->post_type === 'post') {
        post_notification_send_email($post->ID, $post);
    }
}, 10, 3);

// Admin menu
add_action('admin_menu', function() {
    add_options_page(
        'Post Notifications',
        'Post Notifications',
        'manage_options',
        'post-notifications',
        'post_notification_options_page'
    );
});

// Admin page callback
function post_notification_options_page() {
    if (!current_user_can('manage_options')) return;

    // Save settings
    if (isset($_POST['post_notification_save'])) {
        check_admin_referer('post_notification_save_settings');

        update_option('post_notification_enabled', isset($_POST['enabled']) ? 1 : 0);

        // Process recipients from array
        $recipients_array = array_filter(array_map('sanitize_email', $_POST['recipients_array']));
        update_option('post_notification_recipients', implode(',', $recipients_array));

        update_option('post_notification_exclude_categories', sanitize_text_field($_POST['exclude_categories']));

        echo '<div class="updated"><p>Settings saved.</p></div>';
    }

    // Clear logs
    if (isset($_POST['post_notification_clear_logs'])) {
        check_admin_referer('post_notification_clear_logs_action');
        post_notification_clear_logs();
        echo '<div class="updated"><p>Logs cleared.</p></div>';
    }

    $enabled = get_option('post_notification_enabled', 1);
    $recipients = get_option('post_notification_recipients', '');
    $recipients_array = array_filter(array_map('trim', explode(',', $recipients)));
    $exclude_categories = get_option('post_notification_exclude_categories', '');
    $log_file = post_notification_get_log_file();
    $logs = '';
    if (file_exists($log_file)) {
        $lines = file($log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $lines = array_reverse($lines);
        $logs = array_slice($lines, 0, 50);
    }

    ?>
    <div class="wrap">
        <h1>Post Notification Settings</h1>
        <form method="post">
            <?php wp_nonce_field('post_notification_save_settings'); ?>
            <table class="form-table">
                <tr>
                    <th>Enable Notifications</th>
                    <td><input type="checkbox" name="enabled" value="1" <?php checked($enabled, 1); ?>></td>
                </tr>
                <tr>
                    <th>Email Recipients</th>
                    <td>
                        <div id="recipients-wrapper">
                            <?php foreach ($recipients_array as $email): ?>
                                <div class="recipient-row">
                                    <input type="email" name="recipients_array[]" value="<?php echo esc_attr($email); ?>" class="regular-text">
                                    <button class="button remove-recipient" type="button">Remove</button>
                                </div>
                            <?php endforeach; ?>
                            <div class="recipient-row">
                                <input type="email" name="recipients_array[]" value="" class="regular-text">
                                <button class="button remove-recipient" type="button">Remove</button>
                            </div>
                        </div>
                        <button class="button" type="button" id="add-recipient">Add Recipient</button>
                        <p><small>Enter valid email addresses for notification recipients.</small></p>
                    </td>
                </tr>
                <tr>
                    <th>Exclude Categories</th>
                    <td><input type="text" name="exclude_categories" value="<?php echo esc_attr($exclude_categories); ?>" class="regular-text"><br><small>Comma separated category IDs</small></td>
                </tr>
            </table>
            <p><input type="submit" name="post_notification_save" class="button button-primary" value="Save Settings"></p>
        </form>

        <h2>Email Logs</h2>
        <form method="post">
            <?php wp_nonce_field('post_notification_clear_logs_action'); ?>
            <input type="submit" name="post_notification_clear_logs" class="button" value="Clear Logs">
        </form>
        <div style="margin-top:10px; padding:10px; background:#fff; border:1px solid #ccc; max-height:400px; overflow:auto; font-family:monospace;">
            <?php
            if ($logs) {
                echo implode("<br>", array_map('esc_html', $logs));
            } else {
                echo 'No logs yet.';
            }
            ?>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const wrapper = document.getElementById('recipients-wrapper');
        const addBtn = document.getElementById('add-recipient');

        addBtn.addEventListener('click', function() {
            const div = document.createElement('div');
            div.className = 'recipient-row';
            div.innerHTML = '<input type="email" name="recipients_array[]" class="regular-text"> <button class="button remove-recipient" type="button">Remove</button>';
            wrapper.appendChild(div);
        });

        wrapper.addEventListener('click', function(e) {
            if (e.target.classList.contains('remove-recipient')) {
                e.target.parentNode.remove();
            }
        });
    });
    </script>
    <?php
}