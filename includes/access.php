<?php
/**
 * Per-video access control ("Who can watch").
 *
 * Stored on the video post as `vfhls_access`:
 *   everyone (default) | logged_in | role:<slug> | member (any level) | level:<id> | password
 * A password video keeps only a hash of the password (`vfhls_password_hash`); a visitor who enters it gets a cookie for that video.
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
    } elseif ($access === 'password') {
        $allowed = vfhls_password_unlocked($video_id);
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

/**
 * Choices for "Who can watch", keyed by stored value. The video list leaves Password out (a password needs a place to
 * type it, so it is set on the video's own page); every check that validates a stored value uses the full set.
 */
function vfhls_access_options($with_password = true) {
    $options = array(
        'everyone'  => 'Everyone',
        'logged_in' => 'Logged-in users',
    );
    foreach (wp_roles()->get_names() as $slug => $name) {
        if ($slug !== 'administrator') { // administrators can always watch
            $options['role:' . $slug] = 'Role: ' . translate_user_role($name);
        }
    }
    if ($with_password) $options['password'] = 'Password';
    if (function_exists('pmpro_getAllLevels')) {
        $options['member'] = 'Any member';
        foreach ((array) pmpro_getAllLevels(true, true) as $level) {
            $options['level:' . (int) $level->id] = 'Level: ' . $level->name;
        }
    }
    return $options;
}

/** What the visitor's cookie must equal to count as unlocked. Changing the password changes it, which locks everyone out again. */
function vfhls_password_token($video_id) {
    $hash = (string) get_post_meta($video_id, 'vfhls_password_hash', true);
    if ($hash === '') return '';
    return hash_hmac('sha256', (int) $video_id . '|' . $hash, wp_salt('auth'));
}

function vfhls_password_cookie_name($video_id) {
    return 'vfhls_pw_' . (int) $video_id;
}

function vfhls_password_unlocked($video_id) {
    $token  = vfhls_password_token($video_id);
    $name   = vfhls_password_cookie_name($video_id);
    return $token !== '' && isset($_COOKIE[$name]) && hash_equals($token, (string) $_COOKIE[$name]);
}

/**
 * Check a password guess. Returns 'ok', 'bad' or 'limited' (too many wrong guesses: 5 per 10 minutes per visitor and video).
 */
function vfhls_try_password($video_id, $password, $ip) {
    $hash = (string) get_post_meta($video_id, 'vfhls_password_hash', true);
    if ($hash === '') return 'bad';
    $key  = 'vfhls_pwtry_' . md5($video_id . '|' . $ip);
    $tries = (int) get_transient($key);
    if ($tries >= 5) return 'limited';
    if (wp_check_password((string) $password, $hash)) {
        delete_transient($key);
        return 'ok';
    }
    set_transient($key, $tries + 1, 10 * MINUTE_IN_SECONDS);
    return 'bad';
}

add_action('admin_post_nopriv_vfhls_unlock', 'vfhls_unlock');
add_action('admin_post_vfhls_unlock', 'vfhls_unlock');

function vfhls_unlock() {
    $video_id = isset($_POST['video_id']) ? intval($_POST['video_id']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
    $back     = isset($_POST['redirect']) ? wp_validate_redirect(esc_url_raw(wp_unslash($_POST['redirect'])), home_url('/')) : home_url('/'); // phpcs:ignore WordPress.Security.NonceVerification.Missing
    $back     = remove_query_arg('vfhls_pw', $back);
    $post     = $video_id ? get_post($video_id) : null;
    if (!$post || $post->post_type !== 'vfhls_video' || vfhls_get_video_access($video_id) !== 'password') {
        wp_safe_redirect($back);
        exit;
    }
    $ip       = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    $password = isset($_POST['vfhls_password']) ? wp_unslash($_POST['vfhls_password']) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    $result   = vfhls_try_password($video_id, $password, $ip);
    if ($result === 'ok') {
        setcookie(vfhls_password_cookie_name($video_id), vfhls_password_token($video_id), array(
            'expires'  => time() + 7 * DAY_IN_SECONDS,
            'path'     => '/',
            'secure'   => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ));
        wp_safe_redirect($back);
    } else {
        wp_safe_redirect(add_query_arg('vfhls_pw', $video_id . ':' . ($result === 'limited' ? 'limited' : 'bad'), $back));
    }
    exit;
}

/**
 * Shown instead of the player. Deliberately contains no stream or thumbnail
 * address: the thumbnail sits next to the stream, so it would reveal it.
 */
function vfhls_locked_markup($video_id) {
    $access = vfhls_get_video_access($video_id);
    $link = '';
    $label = '';

    if ($access === 'password') {
        vfhls_do_not_cache(); // a cached locked page would still be shown after the visitor unlocks it
        $here  = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(home_url(wp_unslash($_SERVER['REQUEST_URI']))) : '';
        $state = isset($_GET['vfhls_pw']) ? sanitize_text_field(wp_unslash($_GET['vfhls_pw'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $error = '';
        if ($state === (int) $video_id . ':bad') $error = 'That password is not right.';
        if ($state === (int) $video_id . ':limited') $error = 'Too many tries. Please wait a few minutes.';
        $html = '<div class="vfhls-locked vfhls-locked--password" style="border:1px solid #dcdcde;border-radius:8px;padding:40px 20px;text-align:center;background:#f6f7f7;">'
            . '<p style="margin:0 0 12px;">&#128274; This video is password protected.</p>'
            . '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:flex;flex-wrap:wrap;justify-content:center;align-items:center;gap:8px;margin:0;">'
            . '<input type="hidden" name="action" value="vfhls_unlock">'
            . '<input type="hidden" name="video_id" value="' . esc_attr($video_id) . '">'
            . '<input type="hidden" name="redirect" value="' . esc_url($here) . '">'
            . '<input type="password" name="vfhls_password" autocomplete="off" required aria-label="Password" placeholder="Password" style="width:240px;max-width:100%;box-sizing:border-box;margin:0;padding:9px 12px;font-size:15px;line-height:1.2;border:1px solid #8c8f94;border-radius:6px;background:#fff;"> '
            . '<button type="submit" class="vfhls-locked-link" style="margin:0;">Watch</button>'
            . '</form>';
        if ($error) {
            $html .= '<p role="alert" style="margin:12px 0 0;color:#b32d2e;">' . esc_html($error) . '</p>';
        }
        $html .= '</div>';
        return apply_filters('vfhls_locked_markup', $html, $video_id, $access);
    }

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

    if ($access === 'password') {
        $password = isset($_POST['password']) ? (string) wp_unslash($_POST['password']) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        if ($password !== '' && strlen($password) < 4) {
            wp_send_json_error('Use at least 4 characters.', 400);
        }
        if ($password === '' && get_post_meta($video_id, 'vfhls_password_hash', true) === '') {
            wp_send_json_error('Enter a password.', 400);
        }
        if ($password !== '') {
            update_post_meta($video_id, 'vfhls_password_hash', wp_hash_password($password));
        }
    } else {
        delete_post_meta($video_id, 'vfhls_password_hash');
    }

    update_post_meta($video_id, 'vfhls_access', $access);
    wp_send_json_success(array('access' => $access));
}
