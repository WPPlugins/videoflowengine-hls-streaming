<?php
defined('ABSPATH') || exit;

// Upload now goes directly from browser to R2 via pre-signed URL.
// This file provides the AJAX handlers for the new upload flow.

add_action('wp_ajax_vfhls_delete_video', 'vfhls_delete_video_ajax');

function vfhls_delete_video_ajax() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }
    check_ajax_referer('vfhls_upload_nonce', 'nonce');

    $video_id = isset($_POST['video_id']) ? intval(wp_unslash($_POST['video_id'])) : 0;
    $post = $video_id ? get_post($video_id) : null;
    if (!$post || $post->post_type !== 'vfhls_video') {
        wp_send_json_error('Invalid video ID');
    }

    // Tell the worker to drop the R2 files + decrement usage counters.
    wp_remote_request(vfhls_worker_url() . '/api/video/' . $video_id, [
        'method'  => 'DELETE',
        'timeout' => 15,
        'headers' => ['X-API-Key' => vfhls_api_key()],
    ]);

    wp_delete_post($video_id, true);
    wp_send_json_success();
}

add_action('wp_ajax_vfhls_get_plan_info', 'vfhls_get_plan_info');

function vfhls_get_plan_info() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }
    check_ajax_referer('vfhls_upload_nonce', 'nonce');

    $response = wp_remote_get(vfhls_worker_url() . '/plan-info', [
        'headers' => ['X-API-Key' => vfhls_api_key()],
        'timeout' => 5,
    ]);

    if (is_wp_error($response)) {
        wp_send_json_error('Failed to get plan info');
    }

    $data = json_decode(wp_remote_retrieve_body($response), true);
    wp_send_json_success($data);
}

add_action('wp_ajax_vfhls_get_upload_url', 'vfhls_get_upload_url');

function vfhls_get_upload_url() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }

    check_ajax_referer('vfhls_upload_nonce', 'nonce');

    $video_id = isset($_POST['video_id']) ? intval(wp_unslash($_POST['video_id'])) : 0;
    $filename = sanitize_file_name(wp_unslash($_POST['filename'] ?? 'video.mp4'));

    $post = $video_id ? get_post($video_id) : null;
    if (!$post || $post->post_type !== 'vfhls_video') {
        wp_send_json_error('Invalid video ID');
    }

    $response = wp_remote_post(vfhls_worker_url() . '/api/upload-url', [
        'body'    => wp_json_encode([
            'video_id' => $video_id,
            'filename' => $filename,
        ]),
        'headers' => [
            'Content-Type' => 'application/json',
            'X-API-Key'    => vfhls_api_key(),
        ],
        'timeout' => 10,
    ]);

    if (is_wp_error($response)) {
        wp_send_json_error('Failed to get upload URL');
    }

    $data = json_decode(wp_remote_retrieve_body($response), true);

    if (!empty($data['upload_url'])) {
        wp_send_json_success($data);
    } else {
        wp_send_json_error($data['error'] ?? 'Failed to get upload URL');
    }
}

add_action('wp_ajax_vfhls_upload_complete', 'vfhls_upload_complete');

function vfhls_upload_complete() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }

    check_ajax_referer('vfhls_upload_nonce', 'nonce');

    $video_id = isset($_POST['video_id']) ? intval(wp_unslash($_POST['video_id'])) : 0;
    $file_key = sanitize_text_field(wp_unslash($_POST['file_key'] ?? ''));
    $file_size_mb = isset($_POST['file_size_mb']) ? floatval(wp_unslash($_POST['file_size_mb'])) : 0;

    $post = $video_id ? get_post($video_id) : null;
    if (!$post || $post->post_type !== 'vfhls_video' || empty($file_key)) {
        wp_send_json_error('Invalid video or file_key');
    }

    // Save file_key for retry
    update_post_meta($video_id, 'vfhls_file_key', $file_key);

    // Record first upload timestamp for the 24h Hero toast delay
    if (!get_option('vfhls_first_upload_at')) {
        update_option('vfhls_first_upload_at', time(), false);
    }

    $response = wp_remote_post(vfhls_worker_url() . '/api/upload-complete', [
        'body'    => wp_json_encode([
            'video_id'    => $video_id,
            'file_key'    => $file_key,
            'file_size_mb' => $file_size_mb,
            'title'       => $post->post_title,
        ]),
        'headers' => [
            'Content-Type' => 'application/json',
            'X-API-Key'    => vfhls_api_key(),
        ],
        'timeout' => 10,
    ]);

    if (is_wp_error($response)) {
        wp_send_json_error('Failed to notify server');
    }

    $data = json_decode(wp_remote_retrieve_body($response), true);
    wp_send_json_success($data);
}

// ==============================
// Import from a link: the service downloads a direct video link (or a Media Library file) and encodes it,
// so nothing has to be downloaded and uploaded again from this computer.
// ==============================

add_action('wp_ajax_vfhls_import_link', 'vfhls_import_link');

/** A message when the link is a video page (YouTube, Vimeo...) rather than a file, otherwise ''. */
function vfhls_page_link_message($url) {
    $sites = array(
        'youtube.com' => 'YouTube', 'youtu.be' => 'YouTube', 'vimeo.com' => 'Vimeo', 'dailymotion.com' => 'Dailymotion',
        'facebook.com' => 'Facebook', 'fb.watch' => 'Facebook', 'instagram.com' => 'Instagram', 'tiktok.com' => 'TikTok',
        'twitch.tv' => 'Twitch', 'loom.com' => 'Loom', 'wistia.com' => 'Wistia', 'wi.st' => 'Wistia',
    );
    $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
    $host = preg_replace('/^www\./', '', $host);
    foreach ($sites as $domain => $name) {
        if ($host === $domain || substr($host, -strlen('.' . $domain)) === '.' . $domain) {
            return 'That is a link to a ' . $name . ' page, not to a video file. Page links from ' . $name . ' do not work. Use a direct link to the file (.mp4, .mov or .webm).';
        }
    }
    return '';
}

function vfhls_import_link() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }
    check_ajax_referer('vfhls_upload_nonce', 'nonce');

    $url = isset($_POST['url']) ? esc_url_raw(trim(wp_unslash($_POST['url'])), array('http', 'https')) : '';
    if ($url === '') {
        wp_send_json_error('Paste a link that starts with http:// or https://');
    }

    $page_message = vfhls_page_link_message($url);
    if ($page_message !== '') {
        wp_send_json_error($page_message);
    }

    $path  = (string) wp_parse_url($url, PHP_URL_PATH);
    $title = sanitize_text_field(urldecode(basename($path)));
    $video_id = wp_insert_post(array(
        'post_title'  => $title !== '' ? $title : 'Imported video',
        'post_type'   => 'vfhls_video',
        'post_status' => 'publish',
    ));
    if (!$video_id || is_wp_error($video_id)) {
        wp_send_json_error('Could not create the video.');
    }

    $response = wp_remote_post(vfhls_worker_url() . '/api/import-url', array(
        'body'    => wp_json_encode(array('video_id' => $video_id, 'url' => $url, 'title' => $title !== '' ? $title : 'Imported video')),
        'headers' => array('Content-Type' => 'application/json', 'X-API-Key' => vfhls_api_key()),
        'timeout' => 15,
    ));
    $data = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);

    if (empty($data['success'])) {
        wp_delete_post($video_id, true);
        $message = is_array($data) ? ($data['message'] ?? $data['error'] ?? '') : '';
        $code = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
        wp_send_json_error($message !== '' ? (string) $message : 'Could not start the import' . ($code ? ' (the server answered ' . $code . ')' : '') . '. Please try again.');
    }

    update_post_meta($video_id, 'vfhls_status', 'queued');
    update_post_meta($video_id, 'vfhls_progress', 0);
    if (!get_option('vfhls_first_upload_at')) {
        update_option('vfhls_first_upload_at', time(), false);
    }
    wp_send_json_success(array('video_id' => $video_id, 'title' => get_the_title($video_id)));
}

// ==============================
// Plan upgrade (Starter / Pro) — proxies to api-server's signed-token flow
// ==============================

add_action('wp_ajax_vfhls_plan_start_checkout', 'vfhls_plan_start_checkout');

function vfhls_plan_start_checkout() {
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized', 403);
    check_ajax_referer('vfhls_upload_nonce', 'nonce');

    $target = strtolower(sanitize_text_field(wp_unslash($_POST['plan'] ?? '')));
    if (!in_array($target, ['starter', 'pro'], true)) {
        wp_send_json_error('Invalid plan.');
    }
    if (empty(vfhls_api_key())) wp_send_json_error('Not connected.');

    $response = wp_remote_post(vfhls_worker_url() . '/api/plan/checkout', [
        'body'    => wp_json_encode(['plan' => $target]),
        'headers' => [
            'Content-Type' => 'application/json',
            'X-API-Key'    => vfhls_api_key(),
        ],
        'timeout' => 15,
    ]);
    if (is_wp_error($response)) wp_send_json_error('Failed to reach VideoFlowEngine.');
    $code = wp_remote_retrieve_response_code($response);
    $data = json_decode(wp_remote_retrieve_body($response), true) ?: [];
    if ($code >= 400 || empty($data['website_url'])) {
        wp_send_json_error($data['error'] ?? 'Upgrade checkout failed.');
    }
    wp_send_json_success(['website_url' => $data['website_url']]);
}

// ==============================
// Hero add-on — proxies to api-server endpoints
// ==============================

add_action('wp_ajax_vfhls_hero_start_checkout', 'vfhls_hero_start_checkout');
add_action('wp_ajax_vfhls_hero_assign',         'vfhls_hero_assign');
add_action('wp_ajax_vfhls_hero_cancel',         'vfhls_hero_cancel');
add_action('wp_ajax_vfhls_hero_dismiss_toast',  'vfhls_hero_dismiss_toast');

function vfhls_hero_start_checkout() {
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized', 403);
    check_ajax_referer('vfhls_upload_nonce', 'nonce');

    if (empty(vfhls_api_key())) wp_send_json_error('Not connected.');

    $response = wp_remote_post(vfhls_worker_url() . '/api/hero/checkout', [
        'headers' => ['X-API-Key' => vfhls_api_key()],
        'timeout' => 15,
    ]);
    if (is_wp_error($response)) wp_send_json_error('Failed to reach VideoFlowEngine.');
    $code = wp_remote_retrieve_response_code($response);
    $data = json_decode(wp_remote_retrieve_body($response), true) ?: [];
    if ($code >= 400 || empty($data['website_url'])) {
        wp_send_json_error($data['error'] ?? 'Hero checkout failed.');
    }
    wp_send_json_success(['website_url' => $data['website_url']]);
}

function vfhls_hero_assign() {
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized', 403);
    check_ajax_referer('vfhls_upload_nonce', 'nonce');

    $video_id = isset($_POST['video_id']) ? intval(wp_unslash($_POST['video_id'])) : 0;
    $post = $video_id ? get_post($video_id) : null;
    if (!$post || $post->post_type !== 'vfhls_video') {
        wp_send_json_error('Invalid video.');
    }
    if (empty(vfhls_api_key())) wp_send_json_error('Not connected.');

    $response = wp_remote_post(vfhls_worker_url() . '/api/hero/assign/' . $video_id, [
        'headers' => ['X-API-Key' => vfhls_api_key()],
        'timeout' => 15,
    ]);
    if (is_wp_error($response)) wp_send_json_error('Failed to reach VideoFlowEngine.');
    $code = wp_remote_retrieve_response_code($response);
    $data = json_decode(wp_remote_retrieve_body($response), true) ?: [];
    if ($code >= 400) {
        wp_send_json_error($data['error'] ?? 'Assign failed.');
    }
    wp_send_json_success($data);
}

function vfhls_hero_cancel() {
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized', 403);
    check_ajax_referer('vfhls_upload_nonce', 'nonce');

    if (empty(vfhls_api_key())) wp_send_json_error('Not connected.');

    $response = wp_remote_post(vfhls_worker_url() . '/api/hero/cancel', [
        'headers' => ['X-API-Key' => vfhls_api_key()],
        'timeout' => 15,
    ]);
    if (is_wp_error($response)) wp_send_json_error('Failed to reach VideoFlowEngine.');
    $code = wp_remote_retrieve_response_code($response);
    $data = json_decode(wp_remote_retrieve_body($response), true) ?: [];
    if ($code >= 400) {
        wp_send_json_error($data['error'] ?? 'Cancel failed.');
    }
    wp_send_json_success($data);
}

add_action('wp_ajax_vfhls_plan_cancel', 'vfhls_plan_cancel');

function vfhls_plan_cancel() {
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized', 403);
    check_ajax_referer('vfhls_upload_nonce', 'nonce');

    if (empty(vfhls_api_key())) wp_send_json_error('Not connected.');

    $response = wp_remote_post(vfhls_worker_url() . '/api/plan/cancel', [
        'headers' => ['X-API-Key' => vfhls_api_key()],
        'timeout' => 15,
    ]);
    if (is_wp_error($response)) wp_send_json_error('Failed to reach VideoFlowEngine.');
    $code = wp_remote_retrieve_response_code($response);
    $data = json_decode(wp_remote_retrieve_body($response), true) ?: [];
    if ($code >= 400) {
        wp_send_json_error($data['error'] ?? 'Cancel failed.');
    }
    wp_send_json_success($data);
}

function vfhls_hero_dismiss_toast() {
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized', 403);
    check_ajax_referer('vfhls_upload_nonce', 'nonce');

    // Local flag so the WP admin stops showing the toast immediately.
    update_option('vfhls_hero_toast_dismissed', 1, false);

    // Mirror to the server so we don't re-show it if the user deactivates
    // + reactivates the plugin (server state is source of truth).
    if (!empty(vfhls_api_key())) {
        wp_remote_post(vfhls_worker_url() . '/api/hero/dismiss-toast', [
            'headers' => ['X-API-Key' => vfhls_api_key()],
            'timeout' => 5,
        ]);
    }
    wp_send_json_success();
}

// ==============================
// Credits model AJAX handlers
// ==============================

add_action('wp_ajax_vfhls_get_credits',        'vfhls_get_credits');
add_action('wp_ajax_vfhls_buy_credits',         'vfhls_buy_credits');
add_action('wp_ajax_vfhls_get_credit_history',  'vfhls_get_credit_history');

function vfhls_get_credits() {
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized', 403);
    check_ajax_referer('vfhls_upload_nonce', 'nonce');

    $response = wp_remote_get(vfhls_worker_url() . '/api/credits', [
        'headers' => ['X-API-Key' => vfhls_api_key()],
        'timeout' => 5,
    ]);
    if (is_wp_error($response)) wp_send_json_error('Failed to reach VideoFlowEngine.');
    $data = json_decode(wp_remote_retrieve_body($response), true) ?: [];
    wp_send_json_success($data);
}

function vfhls_buy_credits() {
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized', 403);
    check_ajax_referer('vfhls_upload_nonce', 'nonce');

    $pack = strtolower(sanitize_text_field(wp_unslash($_POST['pack'] ?? '')));
    if (!in_array($pack, ['starter', 'standard', 'large'], true)) {
        wp_send_json_error('Invalid pack.');
    }
    if (empty(vfhls_api_key())) wp_send_json_error('Not connected.');

    $response = wp_remote_post(vfhls_worker_url() . '/api/buy-credits', [
        'body'    => wp_json_encode(['pack' => $pack]),
        'headers' => [
            'Content-Type' => 'application/json',
            'X-API-Key'    => vfhls_api_key(),
        ],
        'timeout' => 15,
    ]);
    if (is_wp_error($response)) wp_send_json_error('Failed to reach VideoFlowEngine.');
    $code = wp_remote_retrieve_response_code($response);
    $data = json_decode(wp_remote_retrieve_body($response), true) ?: [];
    if ($code >= 400 || empty($data['url'])) {
        wp_send_json_error($data['message'] ?? 'Could not start checkout.');
    }
    wp_send_json_success(['url' => $data['url']]);
}

function vfhls_get_credit_history() {
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized', 403);
    check_ajax_referer('vfhls_upload_nonce', 'nonce');

    $response = wp_remote_get(vfhls_worker_url() . '/api/credits/history', [
        'headers' => ['X-API-Key' => vfhls_api_key()],
        'timeout' => 5,
    ]);
    if (is_wp_error($response)) wp_send_json_error('Failed to reach VideoFlowEngine.');
    $data = json_decode(wp_remote_retrieve_body($response), true) ?: [];
    wp_send_json_success($data);
}

add_action('wp_ajax_vfhls_first_ready_dismiss_toast', 'vfhls_first_ready_dismiss_toast');

function vfhls_first_ready_dismiss_toast() {
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized', 403);
    check_ajax_referer('vfhls_upload_nonce', 'nonce');
    // Local-only nudge — no server mirror. If the user reinstalls the plugin
    // and a fresh video reaches ready, they'll see the toast again. Acceptable.
    update_option('vfhls_first_ready_toast_dismissed', 1, false);
    wp_send_json_success();
}
