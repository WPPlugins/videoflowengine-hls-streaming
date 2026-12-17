<?php
defined('ABSPATH') || exit;

/**
 * Embed page: a bare player page for one video, served by this WordPress site, so the video can be shown on a
 * site that is not WordPress (Wix, Squarespace, plain HTML, an LMS) with a copy-and-paste iframe.
 *
 *   https://your-site.com/?vfhls_embed=123            (optional: &autoplay=1&muted=1&loop=1&start=90&end=300)
 *
 * It uses the same player and the same "Who can watch" check as the shortcode. Browsers do not send a visitor's
 * login or password cookie to a page shown inside another site's iframe, so on another site only videos set to
 * "Everyone" can play. A private video shows a short message there instead of a form that could never work.
 */
add_action('template_redirect', 'vfhls_maybe_render_embed', 1);

/** The address of a video's embed page. $opts may hold autoplay, muted, loop (true) and start, end (seconds). */
function vfhls_embed_url($video_id, $opts = array()) {
    $args = array('vfhls_embed' => (int) $video_id);
    foreach (array('autoplay', 'muted', 'loop') as $flag) {
        if (!empty($opts[$flag])) $args[$flag] = 1;
    }
    foreach (array('start', 'end') as $time) {
        if (!empty($opts[$time]) && (int) $opts[$time] > 0) $args[$time] = (int) $opts[$time];
    }
    return add_query_arg($args, home_url('/'));
}

/** The iframe to paste on another site. Fills the width of its box and keeps a 16:9 shape (height:auto, or the height attribute would win over the shape). */
function vfhls_embed_code($video_id, $opts = array()) {
    return '<iframe src="' . esc_url(vfhls_embed_url($video_id, $opts)) . '" title="Video" width="640" height="360"'
        . ' style="border:0;width:100%;max-width:100%;height:auto;aspect-ratio:16/9;" loading="lazy"'
        . ' allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>';
}

/** The player options a visitor may set in the address, as a shortcode attribute string. Nothing else is passed on. */
function vfhls_embed_shortcode($video_id, $query) {
    $atts = '';
    foreach (array('autoplay', 'muted', 'loop') as $flag) {
        if (isset($query[$flag]) && (string) $query[$flag] === '1') $atts .= ' ' . $flag . '="1"';
    }
    foreach (array('start', 'end') as $time) {
        if (isset($query[$time])) {
            $seconds = vfhls_parse_time($query[$time]);
            if ($seconds > 0) $atts .= ' ' . $time . '="' . $seconds . '"';
        }
    }
    return '[vfhls_player id="' . (int) $video_id . '"' . $atts . ']';
}

/**
 * The whole page as a string, or '' when the video does not exist. A private video the visitor cannot watch gets a
 * message with no player, no stream address and no thumbnail.
 */
function vfhls_embed_page_html($video_id, $query = array()) {
    $post = $video_id ? get_post($video_id) : null;
    if (!$post || $post->post_type !== 'vfhls_video') return '';

    if (!vfhls_user_can_view($video_id)) {
        vfhls_do_not_cache();
        $body = '<div class="vfhls-embed-note"><p>This video is private.</p>'
            . '<p><a href="' . esc_url(home_url('/')) . '" target="_blank" rel="noopener">Watch it on ' . esc_html(wp_strip_all_tags(get_bloginfo('name'))) . '</a></p></div>';
        $scripts = '';
    } else {
        $body = do_shortcode(vfhls_embed_shortcode($video_id, $query));
        // Passes the player events to the page that holds the iframe, so it can react (they carry only time and length).
        $relay = "['ready','play','pause','ended','timeupdate'].forEach(function(t){document.addEventListener('vfhls:'+t,function(e){"
            . "try{parent.postMessage({source:'videoflowengine',type:'vfhls:'+t,detail:e.detail},'*');}catch(_){}});});";
        $scripts = '<script>' . $relay . '</script>';
    }

    $css = 'html,body{margin:0;height:100%;overflow:hidden;background:#000;color:#fff;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}'
        . '.vfhls-player-wrap{max-width:none;margin:0;height:100%}.vfhls-player-wrap video{width:100%;height:100%;border-radius:0;object-fit:contain}'
        . '.vfhls-embed-note{box-sizing:border-box;height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:16px}'
        . '.vfhls-embed-note a{color:#9ec5fe}'
        . '.vfhls-blocked{aspect-ratio:auto;height:100%;min-height:0;border-radius:0}';

    ob_start();
    wp_print_styles();
    $styles = ob_get_clean();
    ob_start();
    wp_print_footer_scripts();
    $footer = ob_get_clean();

    return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex,nofollow"><title>' . esc_html($post->post_title) . '</title>'
        . $styles . '<style>' . $css . '</style></head><body>' . $body . $footer . $scripts . '</body></html>';
}

function vfhls_maybe_render_embed() {
    if (!isset($_GET['vfhls_embed'])) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $id   = (int) $_GET['vfhls_embed'];       // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $page = vfhls_embed_page_html($id, $_GET); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ($page === '') {
        status_header(404);
        nocache_headers();
        echo '<!doctype html><meta charset="utf-8"><title>Not found</title><p>Video not found.</p>';
        exit;
    }
    // Made to be framed by any site: remove a frame block that a theme or host may have added.
    header_remove('X-Frame-Options');
    header('X-Robots-Tag: noindex, nofollow');
    header('Content-Type: text/html; charset=utf-8');
    // Same default as a normal page; sites that want to limit who can frame it can return a list here.
    $ancestors = apply_filters('vfhls_embed_frame_ancestors', '*');
    if ($ancestors !== '' && $ancestors !== '*') {
        header('Content-Security-Policy: frame-ancestors ' . $ancestors);
    }
    echo $page; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above
    exit;
}
