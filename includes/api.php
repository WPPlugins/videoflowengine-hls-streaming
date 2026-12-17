<?php
defined('ABSPATH') || exit;

/**
 * Admin-only status sync used by the upload page poller.
 * Proxies the worker (server-side API key) and mirrors terminal state into
 * post_meta so the shortcode can serve the HLS URL without hitting the worker.
 */
add_action('wp_ajax_vfhls_video_status', 'vfhls_video_status');

function vfhls_video_status() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized', 403);
    }
    check_ajax_referer('vfhls_upload_nonce', 'nonce');

    $video_id = isset($_GET['id']) ? intval($_GET['id']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $post = get_post($video_id);
    if (!$post || $post->post_type !== 'vfhls_video') {
        wp_send_json_error('Invalid video ID.', 400);
    }

    $data = vfhls_fetch_and_sync_status($video_id);
    if ($data === null) {
        wp_send_json_error('Failed to fetch status');
    }
    wp_send_json_success($data);
}

/**
 * Shortcode-side progress poller. Nopriv is required — frontend visitors have
 * no login. Kept deliberately minimal: validates post type, only returns
 * hls_url once encoding is complete, and is rate-limited per IP to avoid
 * turning this endpoint into a free worker-scraping proxy.
 */
add_action('wp_ajax_vfhls_check_status', 'vfhls_check_status');
add_action('wp_ajax_nopriv_vfhls_check_status', 'vfhls_check_status');

function vfhls_check_status() {
    // Public read-only endpoint used by the shortcode's progress poller.
    // No nonce is possible here (logged-out visitors). Validated below.
    $video_id = isset($_GET['id']) ? intval($_GET['id']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $post = $video_id ? get_post($video_id) : null;
    if (!$post || $post->post_type !== 'vfhls_video') {
        wp_send_json_error('Invalid video ID.', 400);
    }
    if (!vfhls_user_can_view($video_id)) {
        wp_send_json_error('Not allowed.', 403);
    }

    // Simple per-IP rate limit: 30 req / 60s. Prevents worker-scraping abuse.
    $remote_ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    $ip_key = 'vfhls_cs_' . md5($remote_ip);
    $hits = (int) get_transient($ip_key);
    if ($hits > 30) {
        wp_send_json_error('Rate limited', 429);
    }
    set_transient($ip_key, $hits + 1, 60);

    $status   = get_post_meta($video_id, 'vfhls_status', true);
    $progress = floatval(get_post_meta($video_id, 'vfhls_progress', true));
    $hls_url  = get_post_meta($video_id, 'vfhls_url', true);

    // If meta is stale (still processing) or ready-without-url (e.g. the meta
    // got marked ready before the URL was available), re-sync from the worker.
    $needs_sync = ($status !== 'ready' && $status !== 'failed')
        || ($status === 'ready' && empty($hls_url));
    if ($needs_sync) {
        $fresh = vfhls_fetch_and_sync_status($video_id);
        if (is_array($fresh)) {
            $status   = $fresh['status'] ?? $status;
            $progress = isset($fresh['progress']) ? floatval($fresh['progress']) : $progress;
            $hls_url  = $fresh['hls_url'] ?? $hls_url;
        }
    }

    wp_send_json([
        'status'   => $status ?: 'unknown',
        'progress' => $progress,
        // Only leak hls_url once the video has finished encoding.
        'url'      => ($status === 'ready' && !empty($hls_url)) ? $hls_url : '',
    ]);
}

/**
 * Ask the worker for current status and mirror terminal state into post_meta.
 * Returns the parsed worker payload, or null on transport error.
 */
function vfhls_fetch_and_sync_status($video_id) {
    $response = wp_remote_get(vfhls_worker_url() . '/api/video/' . $video_id, [
        'headers' => ['X-API-Key' => vfhls_api_key()],
        'timeout' => 5,
    ]);
    if (is_wp_error($response)) return null;

    $data = json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($data)) return null;

    $allowed = ['queued', 'processing', 'ready', 'failed'];
    $status  = isset($data['status']) && in_array($data['status'], $allowed, true) ? $data['status'] : null;

    if ($status !== null) {
        update_post_meta($video_id, 'vfhls_status', $status);
    }
    // Why a video failed (too long, not enough minutes, bad link), shown in the video list.
    if ($status === 'failed' && !empty($data['fail_reason'])) {
        update_post_meta($video_id, 'vfhls_fail_reason', sanitize_text_field(substr((string) $data['fail_reason'], 0, 250)));
    } elseif ($status !== null && $status !== 'failed') {
        delete_post_meta($video_id, 'vfhls_fail_reason');
    }
    if (isset($data['progress'])) {
        $p = max(0.0, min(100.0, floatval($data['progress'])));
        update_post_meta($video_id, 'vfhls_progress', $p);
    }
    if ($status === 'ready' && !empty($data['hls_url'])) {
        update_post_meta($video_id, 'vfhls_url', sanitize_url($data['hls_url']));
        update_post_meta($video_id, 'vfhls_progress', 100);
        if (!empty($data['duration_sec'])) {
            update_post_meta($video_id, 'vfhls_duration', floatval($data['duration_sec']));
        }
        if (!empty($data['thumbnail_url'])) {
            update_post_meta($video_id, 'vfhls_thumbnail_url', sanitize_url($data['thumbnail_url']));
        }
    }

    return $data;
}
