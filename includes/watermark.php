<?php
defined('ABSPATH') || exit;

/**
 * Viewer watermark: shows the logged-in viewer's name, email or username as a faint moving label
 * over the player. It discourages sharing screen recordings, because the recording carries the
 * viewer's identity. It is not a lock: it needs a logged-in viewer and cannot be shown in iPhone
 * native fullscreen. Everything is OFF until the site owner picks a label in Settings.
 */

function vfhls_watermark_modes() {
    return array(
        'off'      => 'Off',
        'name'     => 'Viewer\'s display name',
        'email'    => 'Viewer\'s email address',
        'username' => 'Viewer\'s username',
    );
}

function vfhls_watermark_mode() {
    $mode = get_option('vfhls_watermark', 'off');
    return array_key_exists($mode, vfhls_watermark_modes()) ? $mode : 'off';
}

/**
 * The label to show for the current visitor, or '' when there is none (feature off, or a visitor
 * who is not logged in). A page that carries a person's name must never be served to someone else,
 * so a non-empty label also tells page-caching plugins to skip the page.
 */
function vfhls_watermark_label() {
    $mode = vfhls_watermark_mode();
    if ($mode === 'off' || !is_user_logged_in()) return '';
    $user = wp_get_current_user();
    if (!$user || empty($user->ID)) return '';
    switch ($mode) {
        case 'email':    $label = (string) $user->user_email; break;
        case 'username': $label = (string) $user->user_login; break;
        default:         $label = (string) ($user->display_name !== '' ? $user->display_name : $user->user_login);
    }
    $label = trim(wp_strip_all_tags($label));
    if ($label === '') return '';
    $label = function_exists('mb_substr') ? mb_substr($label, 0, 60) : substr($label, 0, 60);
    vfhls_do_not_cache();
    return $label;
}

/** Attribute string for the player wrapper (already escaped), or ''. */
function vfhls_watermark_attr() {
    $label = vfhls_watermark_label();
    return $label === '' ? '' : ' data-vfhls-wm="' . esc_attr($label) . '"';
}
