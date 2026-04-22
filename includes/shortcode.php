<?php
defined('ABSPATH') || exit;

/**
 * Enqueue the public player assets. Called from each shortcode so the files
 * are only loaded on pages that actually use them.
 */
function vfhls_enqueue_public_assets() {
    $base = plugin_dir_url(dirname(__FILE__));
    wp_enqueue_style('vfhls-public', $base . 'assets/css/public.css', array(), VFHLS_VERSION);
    wp_enqueue_script('vfhls-hlsjs', $base . 'assets/js/hls.min.js', array(), VFHLS_VERSION, true);
    wp_enqueue_script('vfhls-public', $base . 'assets/js/public.js', array('vfhls-hlsjs'), VFHLS_VERSION, true);

    // Shared data (same on every page). Emitted once per request.
    static $printed = false;
    if (!$printed) {
        $boot = 'window.VFHLS_DATA = ' . wp_json_encode(array(
            'workerUrl'        => vfhls_worker_url(),
            'ajaxUrl'          => admin_url('admin-ajax.php'),
            'analyticsEnabled' => get_option('vfhls_analytics_enabled', '0') === '1',
        )) . ';';
        wp_add_inline_script('vfhls-public', $boot, 'before');
        $printed = true;
    }
}

add_shortcode('vfhls_player', function ($atts) {

    $id = intval($atts['id'] ?? 0);
    if (!$id) return '<p class="vfhls-error">VideoFlowEngine: Invalid video ID.</p>';

    $status   = get_post_meta($id, 'vfhls_status', true);
    $progress = floatval(get_post_meta($id, 'vfhls_progress', true));
    $saved    = get_post_meta($id, 'vfhls_url', true);

    vfhls_enqueue_public_assets();

    wp_add_inline_script(
        'vfhls-public',
        'window.VFHLS && VFHLS.initPlayer(' . wp_json_encode(array(
            'id'       => $id,
            'status'   => (string) $status,
            'savedUrl' => (string) $saved,
        )) . ');'
    );

    ob_start();
    ?>
    <div class="vfhls-player-wrap" id="vfhls-player-<?php echo esc_attr($id); ?>">
        <?php if ($status === 'ready' && $saved) : ?>
            <video id="vfhls-vid-<?php echo esc_attr($id); ?>" controls playsinline></video>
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
            $ready[] = ['post' => $video, 'url' => $url];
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
                <video id="<?php echo esc_attr($vid_el); ?>" controls playsinline></video>
                <div class="vfhls-gallery-title"><?php echo esc_html($video->post_title); ?></div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
    return ob_get_clean();
});
