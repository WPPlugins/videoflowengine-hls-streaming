<?php
defined('ABSPATH') || exit;

// public.js is small and loads everywhere so it can spot VideoFlowEngine videos in themes and page builders.
// The large hls.js library is NOT enqueued: public.js fetches it only when such a video is on the page.
add_action('wp_enqueue_scripts', 'vfhls_enqueue_public_assets');

/**
 * Convert seconds to ISO 8601 duration (e.g. 90 -> "PT1M30S"), as required by
 * schema.org VideoObject's `duration` field.
 */
function vfhls_iso8601_duration($seconds) {
    $seconds = max(0, (int) round($seconds));
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);
    $s = $seconds % 60;
    return 'PT' . ($h ? $h . 'H' : '') . ($m ? $m . 'M' : '') . ($s || (!$h && !$m) ? $s . 'S' : '');
}

/**
 * schema.org VideoObject JSON-LD for a single player instance. Lets search
 * engines index the video itself (thumbnail, duration, upload date) — not a
 * visible watermark, just accurate structured data that also happens to make
 * the embedding site's video eligible for video rich results.
 * Skipped entirely if we don't have a thumbnail yet (required field).
 */
function vfhls_video_schema_markup($id, $thumbnail, $content_url) {
    if (empty($thumbnail)) return '';

    $post = get_post($id);
    if (!$post) return '';

    $duration_sec = floatval(get_post_meta($id, 'vfhls_duration', true));
    $description  = $post->post_excerpt ? $post->post_excerpt : get_the_title($id);
    $embed_url    = get_permalink($id) ?: get_permalink();

    $schema = array(
        '@context'     => 'https://schema.org',
        '@type'        => 'VideoObject',
        'name'         => get_the_title($id),
        'description'  => $description,
        'thumbnailUrl' => array($thumbnail),
        'uploadDate'   => get_post_time('c', true, $id),
        'contentUrl'   => $content_url,
    );
    if ($duration_sec > 0) {
        $schema['duration'] = vfhls_iso8601_duration($duration_sec);
    }
    if ($embed_url) {
        $schema['embedUrl'] = $embed_url;
    }

    return '<script type="application/ld+json">' . wp_json_encode($schema) . '</script>';
}

/**
 * Enqueue the public player assets. Safe to call multiple times — wp_enqueue_script deduplicates.
 */
function vfhls_enqueue_public_assets() {
    $base = plugin_dir_url(dirname(__FILE__));
    wp_enqueue_style('vfhls-public', $base . 'assets/css/public.css', array(), VFHLS_VERSION);
    wp_enqueue_script('vfhls-public', $base . 'assets/js/public.js', array(), VFHLS_VERSION, true);

    // Shared data (same on every page). Emitted once per request.
    static $printed = false;
    if (!$printed) {
        $boot = 'window.VFHLS_DATA = ' . wp_json_encode(array(
            'workerUrl'        => vfhls_worker_url(),
            'ajaxUrl'          => admin_url('admin-ajax.php'),
            'analyticsEnabled' => get_option('vfhls_analytics_enabled', '0') === '1',
            // When true, players ask this site for a playback link before starting (see includes/protection.php).
            'protected'        => in_array(get_option('vfhls_protect_mode', 'off'), array('log', 'enforce'), true),
            'hlsUrl'           => $base . 'assets/js/hls.min.js?ver=' . VFHLS_VERSION,
            // Site-wide player look and behaviour (accent colour, logo, resume), see includes/player-options.php.
            'player'           => vfhls_player_settings(),
            // Hosts that serve VideoFlowEngine streams; used to recognise pasted URLs.
            'streamHosts'      => apply_filters('vfhls_stream_hosts', array(
                'pub-903df779eda44b0794a93cde3435f07a.r2.dev',
                'cdn.videoflowengine.com',
            )),
        )) . ';';
        wp_add_inline_script('vfhls-public', $boot, 'before');
        $printed = true;
    }
}

/**
 * Shortcode options for the normal player: [vfhls_player id="1" autoplay muted loop start="1:30" end="5:00"].
 * Bare words (autoplay) and autoplay="1" / "true" / "yes" both count as on. Times are seconds or m:ss / h:mm:ss.
 * Returns only the options that were set, so a plain [vfhls_player id="1"] sends nothing extra to the page.
 */
function vfhls_shortcode_flag($atts, $name) {
    if (!is_array($atts)) return false;
    if (isset($atts[$name])) {
        $v = strtolower(trim((string) $atts[$name]));
        return !($v === '0' || $v === 'false' || $v === 'no' || $v === 'off');
    }
    foreach ($atts as $k => $v) {
        if (is_int($k) && strtolower(trim((string) $v)) === $name) return true;
    }
    return false;
}

function vfhls_parse_time($value) {
    $value = trim((string) $value);
    if ($value === '') return 0;
    if (strpos($value, ':') === false) return is_numeric($value) ? max(0, (int) round((float) $value)) : 0;
    $parts = explode(':', $value);
    if (count($parts) > 3) return 0;
    $sec = 0;
    foreach ($parts as $p) {
        if (!ctype_digit(trim($p))) return 0;
        $sec = $sec * 60 + (int) $p;
    }
    return $sec;
}

function vfhls_player_options($atts) {
    $out = array();
    foreach (array('autoplay', 'muted', 'loop') as $flag) {
        if (vfhls_shortcode_flag($atts, $flag)) $out[$flag] = true;
    }
    // Browsers only allow autoplay when the video is muted.
    if (!empty($out['autoplay'])) $out['muted'] = true;
    $start = vfhls_parse_time(is_array($atts) && isset($atts['start']) ? $atts['start'] : '');
    $end   = vfhls_parse_time(is_array($atts) && isset($atts['end']) ? $atts['end'] : '');
    if ($start > 0) $out['start'] = $start;
    if ($end > 0 && $end > $start) $out['end'] = $end;
    return $out;
}

add_shortcode('vfhls_player', function ($atts) {

    $id = intval($atts['id'] ?? 0);
    if (!$id) return '<p class="vfhls-error">VideoFlowEngine: Invalid video ID.</p>';

    // Hero embed pattern — [vfhls_player id="X" hero] or [vfhls_player id="X" hero="1"]
    // Outputs autoplay / muted / loop / no-controls so the video reads as a
    // background or featured element rather than a standard player.
    $is_hero = false;
    if (isset($atts['hero'])) {
        $v = strtolower((string) $atts['hero']);
        $is_hero = ($v === '' || $v === '1' || $v === 'true' || $v === 'yes' || $v === 'hero');
    } elseif (is_array($atts)) {
        // Numeric-indexed shortcode attributes — triggers `[vfhls_player id=X hero]`
        foreach ($atts as $k => $v) {
            if (is_int($k) && strtolower((string) $v) === 'hero') { $is_hero = true; break; }
        }
    }

    if (!vfhls_user_can_view($id)) {
        return vfhls_locked_markup($id);
    }
    $restricted = vfhls_is_restricted($id);
    if ($restricted) {
        vfhls_do_not_cache();
    }

    $status   = get_post_meta($id, 'vfhls_status', true);
    $progress = floatval(get_post_meta($id, 'vfhls_progress', true));
    $saved    = get_post_meta($id, 'vfhls_url', true);
    $thumbnail = get_post_meta($id, 'vfhls_thumbnail_url', true);

    vfhls_enqueue_public_assets();

    // Captions and chapters belong to the normal player, not to hero/background video.
    $extras = $is_hero ? array('captions' => array(), 'chapters' => array()) : vfhls_video_player_data($id);
    wp_add_inline_script(
        'vfhls-public',
        'window.VFHLS && VFHLS.initPlayer(' . wp_json_encode(array(
            'id'       => $id,
            'status'   => (string) $status,
            'savedUrl' => (string) $saved,
            'hero'     => $is_hero,
            'options'  => $is_hero ? new stdClass() : (object) vfhls_player_options($atts),
            'captions' => $extras['captions'],
            'chapters' => $extras['chapters'],
        ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');'
    );

    $wrap_class = 'vfhls-player-wrap' . ($is_hero ? ' vfhls-player-wrap--hero' : '');

    // Invisible attribution attribute (no visible text/link, nothing sent
    // offsite) — lets tech-detection tools identify sites using VideoFlowEngine.
    // On by default, but filterable so a site owner (or reviewer) can disable it.
    $powered_by_attr = apply_filters('vfhls_add_powered_by_attr', true)
        ? ' data-powered-by="videoflowengine"'
        : '';

    // Viewer watermark: only on the normal player (not hero/background video), and only for a logged-in viewer.
    // Also set while the video is still encoding, because the label is added once it is ready.
    $watermark_attr = $is_hero ? '' : vfhls_watermark_attr();

    ob_start();
    ?>
    <div class="<?php echo esc_attr($wrap_class); ?>" id="vfhls-player-<?php echo esc_attr($id); ?>"<?php echo $powered_by_attr; ?><?php echo $watermark_attr; ?>>
        <?php if ($status === 'ready' && $saved) : ?>
            <?php if ($is_hero) : ?>
                <video id="vfhls-vid-<?php echo esc_attr($id); ?>" autoplay muted loop playsinline<?php echo $thumbnail ? ' poster="' . esc_url($thumbnail) . '"' : ''; ?>></video>
            <?php else : ?>
                <video id="vfhls-vid-<?php echo esc_attr($id); ?>" controls playsinline<?php echo $thumbnail ? ' poster="' . esc_url($thumbnail) . '"' : ''; ?>></video>
            <?php endif; ?>
            <?php if (!$restricted) { echo vfhls_video_schema_markup($id, $thumbnail, $saved); } ?>
        <?php elseif ($status === 'failed') : ?>
            <div class="vfhls-error">
                <p><strong>Encoding failed.</strong></p>
                <p>This video could not be processed. Please try uploading again.</p>
            </div>
        <?php else : ?>
            <div class="vfhls-processing" id="vfhls-proc-<?php echo esc_attr($id); ?>">
                <div class="vfhls-processing-icon"></div>
                <p>Encoding your video&hellip;</p>
                <div class="vfhls-pct" id="vfhls-pct-<?php echo esc_attr($id); ?>"><?php echo esc_html(round($progress)); ?>%</div>
                <div class="vfhls-bar-bg">
                    <div class="vfhls-bar-fill" id="vfhls-bar-<?php echo esc_attr($id); ?>" style="width:<?php echo esc_attr($progress); ?>%"></div>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
});

/**
 * [vfhls_gallery] — Display all ready videos in a grid
 * Usage: [vfhls_gallery columns="2"] or [vfhls_gallery columns="3"]
 */
add_shortcode('vfhls_gallery', function ($atts) {
    $atts = shortcode_atts(['columns' => '2'], $atts);
    $columns = max(1, min(6, intval($atts['columns'])));

    $videos = get_posts([
        'post_type'   => 'vfhls_video',
        'numberposts' => -1,
        'orderby'     => 'date',
        'order'       => 'DESC',
    ]);

    $ready = [];
    foreach ($videos as $video) {
        $status = get_post_meta($video->ID, 'vfhls_status', true);
        $url    = get_post_meta($video->ID, 'vfhls_url', true);
        if ($status === 'ready' && $url) {
            $allowed = vfhls_user_can_view($video->ID);
            if ($allowed && vfhls_is_restricted($video->ID)) {
                vfhls_do_not_cache();
            }
            // Locked videos carry no URL at all.
            $ready[] = ['post' => $video, 'url' => $allowed ? $url : ''];
        }
    }

    if (empty($ready)) {
        return '<p class="vfhls-gallery-empty" style="text-align:center;color:#646970;">No videos available yet.</p>';
    }

    vfhls_enqueue_public_assets();

    ob_start();
    ?>
    <div class="vfhls-gallery" style="--vfhls-cols:<?php echo esc_attr($columns); ?>;">
        <?php foreach ($ready as $item) :
            $video  = $item['post'];
            $url    = $item['url'];
            $vid_el = 'vfhls-gal-' . $video->ID;
            if ($url === '') :
        ?>
            <div class="vfhls-gallery-item">
                <?php echo vfhls_locked_markup($video->ID); ?>
                <div class="vfhls-gallery-title"><?php echo esc_html($video->post_title); ?></div>
            </div>
        <?php
                continue;
            endif;
            wp_add_inline_script(
                'vfhls-public',
                'window.VFHLS && VFHLS.initGalleryItem(' . wp_json_encode(array(
                    'id'        => (int) $video->ID,
                    'elementId' => $vid_el,
                    'url'       => $url,
                )) . ');'
            );
        ?>
            <div class="vfhls-gallery-item">
                <div class="vfhls-gallery-video"<?php echo vfhls_watermark_attr(); ?>><video id="<?php echo esc_attr($vid_el); ?>" controls playsinline></video></div>
                <div class="vfhls-gallery-title"><?php echo esc_html($video->post_title); ?></div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
    return ob_get_clean();
});
