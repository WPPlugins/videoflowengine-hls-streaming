<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
/*
Plugin Name: VideoFlowEngine HLS Streaming
Description: Upload and stream videos using VideoFlowEngine cloud services for encoding, storage, streaming, and analytics. Uses external infrastructure for video processing and CDN delivery.
Version: 1.3.0
Author: VideoFlowEngine
Author URI: https://videoflowengine.com
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: video-streaming-hls-player-videoflowengine
*/

define('VFHLS_WORKER_URL', 'https://api.videoflowengine.com');
define('VFHLS_VERSION', '1.3.0');

require_once plugin_dir_path(__FILE__) . 'includes/post-type.php';
require_once plugin_dir_path(__FILE__) . 'includes/access.php';
require_once plugin_dir_path(__FILE__) . 'includes/protection.php';
require_once plugin_dir_path(__FILE__) . 'includes/watermark.php';
require_once plugin_dir_path(__FILE__) . 'includes/player-options.php';
require_once plugin_dir_path(__FILE__) . 'includes/lms-complete.php';
require_once plugin_dir_path(__FILE__) . 'includes/upload.php';
require_once plugin_dir_path(__FILE__) . 'includes/encoder.php';
require_once plugin_dir_path(__FILE__) . 'includes/api.php';
require_once plugin_dir_path(__FILE__) . 'includes/shortcode.php';
require_once plugin_dir_path(__FILE__) . 'includes/embed.php';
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

    // Count real uploads only (they have a source file), not imported or sample videos.
    $total = count(get_posts([
        'post_type'   => 'vfhls_video',
        'numberposts' => 3,
        'fields'      => 'ids',
        'meta_key'    => 'vfhls_file_key',
    ]));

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
            <strong>Enjoying VideoFlowEngine?</strong> You've uploaded a few videos!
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
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized', 403);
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
    delete_option('vfhls_urls_last_refreshed');
    delete_option('vfhls_first_upload_at');
    delete_option('vfhls_hero_toast_dismissed');

    $videos = get_posts(['post_type' => 'vfhls_video', 'numberposts' => -1, 'fields' => 'ids']);
    foreach ($videos as $id) {
        wp_delete_post($id, true);
    }
}

/**
 * Refresh cached vfhls_url (and vfhls_thumbnail_url) post_meta from the server.
 * When R2_PUBLIC_URL changes on the server (the r2.dev address to
 * cdn.videoflowengine.com) the server returns the new addresses and this
 * quietly rewrites the cached ones so embedded videos keep working.
 *
 * Runs on: plugin activation, plugin auto-update completion, and as a
 * fallback from the public player if playback hits a 403/404.
 *
 * Fails silently (URL changes are background; broken-URL edge case is
 * handled by the player's own retry-on-error path).
 */
function vfhls_refresh_video_urls() {
    $api_key = get_option('vfhls_api_key', '');
    if (empty($api_key)) return;

    $response = wp_remote_get(VFHLS_WORKER_URL . '/api/videos/refresh-urls', [
        'headers' => ['X-API-Key' => $api_key],
        'timeout' => 15,
    ]);
    if (is_wp_error($response)) return;
    if (wp_remote_retrieve_response_code($response) !== 200) return;

    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (empty($body['urls']) || !is_array($body['urls'])) return;

    foreach ($body['urls'] as $video_id => $fresh_url) {
        $video_id = intval($video_id);
        $fresh_url = is_string($fresh_url) ? esc_url_raw($fresh_url) : '';
        if (!$video_id || !$fresh_url) continue;

        $post = get_post($video_id);
        if (!$post || $post->post_type !== 'vfhls_video') continue;

        $current = get_post_meta($video_id, 'vfhls_url', true);
        if ($current !== $fresh_url) {
            update_post_meta($video_id, 'vfhls_url', $fresh_url);
        }

        // Thumbnails live on the same host, so they move with the video.
        if (!empty($body['thumbnails'][$video_id]) && is_string($body['thumbnails'][$video_id])) {
            $fresh_thumb = esc_url_raw($body['thumbnails'][$video_id]);
            if ($fresh_thumb && get_post_meta($video_id, 'vfhls_thumbnail_url', true) !== $fresh_thumb) {
                update_post_meta($video_id, 'vfhls_thumbnail_url', $fresh_thumb);
            }
        }
    }

    update_option('vfhls_urls_last_refreshed', time(), false);
}

/**
 * Plugin lifecycle: activation. Runs when user clicks "Activate" in WP Admin.
 * Refreshes cached video URLs + tells the server the plugin is back online
 * (so a previously deactivated / uninstalled account can be reactivated
 * with all its data intact).
 */
register_activation_hook(__FILE__, 'vfhls_on_plugin_activated');

function vfhls_on_plugin_activated() {
    vfhls_refresh_video_urls();

    $api_key = get_option('vfhls_api_key', '');
    if (empty($api_key)) return;

    wp_remote_post(VFHLS_WORKER_URL . '/plugin-activated', [
        'headers' => ['X-API-Key' => $api_key],
        'timeout' => 5,
    ]);
}

/**
 * Plugin lifecycle: deactivation. Runs when user clicks "Deactivate" in WP
 * Admin (plugin files remain, account + videos preserved server-side, but
 * API access is revoked and any active Hero Stripe subscription is cancelled
 * so the user isn't charged while the plugin is off).
 *
 * Re-activating the plugin later will reactivate the account automatically
 * via /plugin-activated above.
 */
register_deactivation_hook(__FILE__, 'vfhls_on_plugin_deactivated');

function vfhls_on_plugin_deactivated() {
    $api_key = get_option('vfhls_api_key', '');
    if (empty($api_key)) return;

    wp_remote_post(VFHLS_WORKER_URL . '/plugin-deactivated', [
        'headers' => ['X-API-Key' => $api_key],
        'timeout' => 5,
    ]);
}

/**
 * Run the refresh after WP finishes auto-updating or manually updating
 * this plugin. Guards against firing for other plugins' updates.
 */
add_action('upgrader_process_complete', 'vfhls_maybe_refresh_after_upgrade', 10, 2);

function vfhls_maybe_refresh_after_upgrade($upgrader, $options) {
    if (empty($options['type']) || $options['type'] !== 'plugin') return;
    if (empty($options['action']) || $options['action'] !== 'update') return;

    $plugin_basename = plugin_basename(__FILE__);

    if (!empty($options['plugins']) && is_array($options['plugins'])) {
        if (!in_array($plugin_basename, $options['plugins'], true)) return;
    } elseif (!empty($options['plugin'])) {
        if ($options['plugin'] !== $plugin_basename) return;
    } else {
        return;
    }

    vfhls_refresh_video_urls();
}

/**
 * Server-triggered refresh endpoint for the public player's 403/404 retry
 * path. Rate-limited via a transient so bursts of failures don't hammer
 * api-server. No nonce/auth — non-privileged visitors can trigger it, but
 * all it does is sync post_meta from the same API key that's already in use.
 */
add_action('wp_ajax_nopriv_vfhls_refresh_urls', 'vfhls_ajax_refresh_urls');
add_action('wp_ajax_vfhls_refresh_urls', 'vfhls_ajax_refresh_urls');

function vfhls_ajax_refresh_urls() {
    if (get_transient('vfhls_refresh_urls_lock')) {
        wp_send_json_success(['throttled' => true]);
    }
    set_transient('vfhls_refresh_urls_lock', 1, 60);

    vfhls_refresh_video_urls();
    wp_send_json_success(['refreshed' => true]);
}
