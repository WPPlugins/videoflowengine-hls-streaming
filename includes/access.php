<?php
/**
 * Per-video access control ("Who can watch").
 *
 * Stored on the video post as `vfhls_access`:
 *   everyone (default) | logged_in | role:<slug> | member (any level) | level:<id>
 * Roles work with any plugin that gives users a WordPress role. The member and
 * level options appear only when Paid Memberships Pro is active. Anything else
 * can decide through the `vfhls_user_can_view` filter.
 *
 * This restricts who is given the stream address by this site. It is not DRM or
 * piracy protection: someone who is allowed to watch can still copy the address.
 */
defined('ABSPATH') || exit;

function vfhls_get_video_access($video_id) {
    $access = (string) get_post_meta($video_id, 'vfhls_access', true);
    return $access === '' ? 'everyone' : $access;
}

function vfhls_is_restricted($video_id) {
    return vfhls_get_video_access($video_id) !== 'everyone';
}

function vfhls_user_can_view($video_id, $user_id = null) {
    $user_id = $user_id === null ? get_current_user_id() : (int) $user_id;
    $access  = vfhls_get_video_access($video_id);

    if ($access === 'everyone') {
        $allowed = true;
    } elseif ($user_id && (user_can($user_id, 'manage_options') || user_can($user_id, 'edit_others_posts'))) {
        $allowed = true; // Administrators and editors can always preview.
    } elseif ($access === 'logged_in') {
        $allowed = $user_id > 0;
    } elseif (preg_match('/^role:([a-z0-9_\-]+)$/i', $access, $m)) {
        $user    = $user_id ? get_userdata($user_id) : false;
        $allowed = $user && in_array($m[1], (array) $user->roles, true);
    } elseif ($access === 'member') {
        $allowed = $user_id > 0 && function_exists('pmpro_hasMembershipLevel')
            && (bool) pmpro_hasMembershipLevel(null, $user_id);
    } elseif (preg_match('/^level:(\d+)$/', $access, $m)) {
        $allowed = $user_id > 0 && function_exists('pmpro_hasMembershipLevel')
            && (bool) pmpro_hasMembershipLevel((int) $m[1], $user_id);
    } else {
        $allowed = false; // Unknown setting: stay locked.
    }

    return (bool) apply_filters('vfhls_user_can_view', $allowed, $video_id, $user_id, $access);
}

/** Choices offered in the admin list, keyed by stored value. */
function vfhls_access_options() {
    $options = array(
        'everyone'  => 'Everyone',
        'logged_in' => 'Logged-in users',
    );
    foreach (wp_roles()->get_names() as $slug => $name) {
        if ($slug !== 'administrator') { // administrators can always watch
            $options['role:' . $slug] = 'Role: ' . translate_user_role($name);
        }
    }
    if (function_exists('pmpro_getAllLevels')) {
        $options['member'] = 'Any member';
        foreach ((array) pmpro_getAllLevels(true, true) as $level) {
            $options['level:' . (int) $level->id] = 'Level: ' . $level->name;
        }
    }
    return $options;
}

/**
 * Shown instead of the player. Deliberately contains no stream or thumbnail
 * address: the thumbnail sits next to the stream, so it would reveal it.
 */
function vfhls_locked_markup($video_id) {
    $access = vfhls_get_video_access($video_id);
    $link = '';
    $label = '';

    $is_membership = $access === 'member' || strpos($access, 'level:') === 0;

    if ($is_membership && function_exists('pmpro_url')) {
        $message = 'This video is for members.';
        $link    = pmpro_url('levels');
        $label   = 'View membership options';
    } elseif (!is_user_logged_in()) {
        $message = 'Log in to watch this video.';
        // Come back to the page the visitor is on. A lesson's own permalink is not always where it is shown
        // (LearnPress, for example, serves lessons only under their course).
        $here    = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(home_url(wp_unslash($_SERVER['REQUEST_URI']))) : '';
        $link    = wp_login_url($here ? $here : get_permalink());
        $label   = 'Log in';
    } else {
        $message = 'You do not have access to this video.';
    }

    $html = '<div class="vfhls-locked" style="border:1px solid #dcdcde;border-radius:8px;padding:40px 20px;text-align:center;background:#f6f7f7;">'
        . '<p style="margin:0 0 12px;">&#128274; ' . esc_html($message) . '</p>';
    if ($link) {
        $html .= '<a class="vfhls-locked-link" href="' . esc_url($link) . '">' . esc_html($label) . '</a>';
    }
    $html .= '</div>';

    return apply_filters('vfhls_locked_markup', $html, $video_id, $access);
}

/** Stop page caches from storing a page that contains a restricted stream address. */
function vfhls_do_not_cache() {
    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }
}

add_action('wp_ajax_vfhls_set_access', 'vfhls_set_access');

function vfhls_set_access() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized', 403);
    }
    check_ajax_referer('vfhls_upload_nonce', 'nonce');

    $video_id = isset($_POST['video_id']) ? intval($_POST['video_id']) : 0;
    $access   = isset($_POST['access']) ? sanitize_text_field(wp_unslash($_POST['access'])) : '';
    $post     = $video_id ? get_post($video_id) : null;

    if (!$post || $post->post_type !== 'vfhls_video') {
        wp_send_json_error('Invalid video ID.', 400);
    }
    // Only accept a value this site actually offers.
    if (!array_key_exists($access, vfhls_access_options())) {
        wp_send_json_error('Invalid access setting.', 400);
    }

    update_post_meta($video_id, 'vfhls_access', $access);
    wp_send_json_success(array('access' => $access));
}
