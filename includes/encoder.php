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

    $response = wp_remote_post(vfhls_worker_url() . '/api/upload-complete', [
        'body'    => wp_json_encode([
            'video_id'    => $video_id,
            'file_key'    => $file_key,
            'file_size_mb' => $file_size_mb,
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
