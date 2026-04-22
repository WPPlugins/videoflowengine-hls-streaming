<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
/*
Plugin Name: VideoFlowEngine HLS Streaming
Description: Upload and stream videos using VideoFlowEngine cloud services for encoding, storage, streaming, and analytics. Uses external infrastructure for video processing and CDN delivery.
Version: 1.0.0
Author: VideoFlowEngine
Author URI: https://videoflowengine.com
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: videoflowengine-hls-streaming
*/

define('VFHLS_WORKER_URL', 'https://api.videoflowengine.com');
define('VFHLS_VERSION', '1.0.0');

require_once plugin_dir_path(__FILE__) . 'includes/post-type.php';
require_once plugin_dir_path(__FILE__) . 'includes/upload.php';
require_once plugin_dir_path(__FILE__) . 'includes/encoder.php';
require_once plugin_dir_path(__FILE__) . 'includes/api.php';
require_once plugin_dir_path(__FILE__) . 'includes/shortcode.php';
require_once plugin_dir_path(__FILE__) . 'includes/analytics.php';
require_once plugin_dir_path(__FILE__) . 'includes/settings.php';

register_uninstall_hook(__FILE__, 'vfhls_uninstall');

// Note: activation no longer phones home. Account provisioning is opt-in via
// Settings → "Connect to VideoFlowEngine", where the admin reviews and consents
// to the data sent to api.videoflowengine.com. See includes/settings.php.

/**
 * Persistent "not connected" warning on plugin admin pages until the user
 * provisions an API key via Settings → Connect.
 */
add_action('admin_notices', 'vfhls_not_connected_notice');

function vfhls_not_connected_notice() {
    if (!current_user_can('manage_options')) return;
    if (!empty(get_option('vfhls_api_key'))) return;

    $screen = get_current_screen();
    if (!$screen || strpos($screen->id, 'vfhls') === false) return;

    // On the settings page itself the inline Connect card is enough; no banner.
    if ($screen->id === 'videoflowengine_page_vfhls-settings') return;

    $settings_url = admin_url('admin.php?page=vfhls-settings');
    ?>
    <div class="notice notice-warning">
        <p>
            <strong>VideoFlowEngine HLS Streaming is not connected.</strong>
            Uploads and playback will not work until you provision an API key.
            <a href="<?php echo esc_url($settings_url); ?>" class="button button-primary" style="margin-left:8px;">Connect now</a>
        </p>
    </div>
    <?php
}

/**
 * Review prompt after 3 successful uploads.
 */
add_action('admin_notices', 'vfhls_review_notice');
add_action('wp_ajax_vfhls_dismiss_review', 'vfhls_dismiss_review');

function vfhls_review_notice() {
    if (get_option('vfhls_review_dismissed')) return;

    $upload_count = wp_count_posts('vfhls_video');
    $total = isset($upload_count->publish) ? $upload_count->publish : 0;

    if ($total < 3) return;

    $screen = get_current_screen();
    if (!$screen || strpos($screen->id, 'vfhls') === false) return;

    $base = plugin_dir_url(__FILE__);
    wp_enqueue_script('vfhls-admin-notice', $base . 'assets/js/admin-notice.js', array(), VFHLS_VERSION, true);
    wp_localize_script('vfhls-admin-notice', 'VFHLS_NOTICE', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('vfhls_dismiss_review'),
    ]);
    ?>
    <div class="notice notice-info is-dismissible" id="vfhls-review-notice" style="padding:12px 16px;">
        <p style="font-size:14px;">
            <strong>Enjoying VideoFlowEngine?</strong> You've uploaded <?php echo intval($total); ?> videos!
            If you find the plugin useful, please consider leaving a review. It helps us grow and improve.
        </p>
        <p>
            <a href="https://wordpress.org/support/plugin/videoflowengine-hls-streaming/reviews/#new-post" target="_blank" class="button button-primary" style="margin-right:8px;">Leave a Review</a>
            <a href="#" id="vfhls-dismiss-review" class="button">Maybe Later</a>
        </p>
    </div>
    <?php
}

function vfhls_dismiss_review() {
    check_ajax_referer('vfhls_dismiss_review');
    update_option('vfhls_review_dismissed', true);
    wp_send_json_success();
}

function vfhls_uninstall() {
    $api_key = get_option('vfhls_api_key', '');
    if (!empty($api_key)) {
        wp_remote_post(VFHLS_WORKER_URL . '/deregister', [
            'headers' => ['X-API-Key' => $api_key],
            'timeout' => 5,
        ]);
    }

    delete_option('vfhls_api_key');
    delete_option('vfhls_analytics_enabled');
    delete_option('vfhls_review_dismissed');

    $videos = get_posts(['post_type' => 'vfhls_video', 'numberposts' => -1, 'fields' => 'ids']);
    foreach ($videos as $id) {
        wp_delete_post($id, true);
    }
}
