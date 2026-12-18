<?php
defined('ABSPATH') || exit;

add_action('admin_init', 'vfhls_handle_delete_action');
add_action('admin_init', 'vfhls_handle_retry_action');

add_action('admin_menu', function () {
    add_menu_page(
        'VideoFlowEngine',
        'VideoFlowEngine',
        'manage_options',
        'vfhls',
        'vfhls_upload_page',
        'dashicons-video-alt3'
    );
    // Same slug as the parent, so WordPress labels the first submenu item "Videos" instead of repeating the plugin name.
    add_submenu_page('vfhls', 'Videos', 'Videos', 'manage_options', 'vfhls', 'vfhls_upload_page');
});

add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook !== 'toplevel_page_vfhls') return;
    $base = plugin_dir_url(dirname(__FILE__));
    wp_enqueue_style('vfhls-admin', $base . 'assets/css/admin.css', array(), VFHLS_VERSION);
    wp_enqueue_media(); // for the Media Library button in "Import from a link"
    wp_enqueue_script('vfhls-admin-upload', $base . 'assets/js/admin-upload.js', array(), VFHLS_VERSION, true);

    // First-upload timestamp drives the 24h Hero toast delay.
    // Toast dismissed state lives as a local WP option.
    $first_upload_at = (int) get_option('vfhls_first_upload_at', 0);
    $toast_dismissed = (int) get_option('vfhls_hero_toast_dismissed', 0) === 1;
    $first_ready_dismissed = (int) get_option('vfhls_first_ready_toast_dismissed', 0) === 1;

    wp_localize_script('vfhls-admin-upload', 'VFHLS_UPLOAD', [
        'ajaxUrl'                 => admin_url('admin-ajax.php'),
        'nonce'                   => wp_create_nonce('vfhls_upload_nonce'),
        'firstUploadAt'           => $first_upload_at,
        'toastDismissed'          => $toast_dismissed,
        'firstReadyToastDismissed'=> $first_ready_dismissed,
        'toastDelaySec'           => 24 * 60 * 60, // 24h
        'settingsUrl'             => admin_url('admin.php?page=vfhls-settings'),
        'newPageUrl'              => admin_url('post-new.php?post_type=page'),
        'accessOptions'           => vfhls_access_options(false),
    ]);
});

function vfhls_upload_page() {
    $videos = get_posts(['post_type' => 'vfhls_video', 'numberposts' => -1]);
    ?>
    <div class="wrap">
        <h1 style="display:flex;align-items:center;gap:8px;">
            <span class="dashicons dashicons-video-alt3" style="font-size:28px;width:28px;height:28px;"></span>
            VideoFlowEngine
        </h1>

        <?php if (empty(get_option('vfhls_api_key', ''))) : // not connected yet: nothing below can work, so ask first ?>
            <?php vfhls_render_connect_box('Connect your site to start uploading videos.'); ?>
    </div>
    <?php return; endif; ?>

        <?php if (isset($_GET['uploaded'])) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
            <div class="notice notice-success is-dismissible vfhls-auto-dismiss">
                <p>Video uploaded and encoding started.</p>
            </div>
        <?php endif; ?>
        <?php if (isset($_GET['deleted'])) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
            <div class="notice notice-info is-dismissible vfhls-auto-dismiss">
                <p>Video deleted.</p>
            </div>
        <?php endif; ?>

        <div id="vfhls-upload-status" style="display:none;color:#721c24;background:#f8d7da;border:1px solid #f5c6cb;padding:10px 14px;border-radius:6px;margin-bottom:15px;font-size:13px;"></div>
        <div>
            <div class="vfhls-upload-zone" id="vfhls-dropzone">
                <span class="dashicons dashicons-upload"></span>
                <p>Drag &amp; drop a video file here, or click to browse</p>
                <p id="vfhls-file-size-limit" style="font-size:12px;color:#646970;margin:4px 0 8px;">
                    Max file size: 2 GB &nbsp;·&nbsp; Max duration: 60 minutes
                </p>
                <button type="button" class="button" id="vfhls-browse-btn">Choose File</button>
                <input type="file" id="vfhls-file-input" accept="video/*" />
                <p id="vfhls-file-name" style="display:none;font-weight:600;color:#1d2327;"></p>
            </div>
            <div class="vfhls-import" style="margin:14px 0 20px;padding:14px 16px;border:1px solid #dcdcde;border-radius:8px;background:#fff;">
                <p style="margin:0 0 8px;font-weight:600;">Or import from a link</p>
                <p style="margin:0 0 10px;font-size:12px;color:#646970;">A direct link to a video file (.mp4, .mov, .webm) that anyone on the internet can open, or a file from your Media Library. Page links from YouTube or Vimeo do not work. Only import videos you have the right to use.</p>
                <input type="url" id="vfhls-import-url" placeholder="https://example.com/video.mp4" style="width:min(520px,100%);" autocomplete="off">
                <button type="button" class="button" id="vfhls-import-media">Media Library</button>
                <button type="button" class="button button-primary" id="vfhls-import-btn">Import &amp; Encode</button>
            </div>
            <div id="vfhls-submit-row" style="display:none;text-align:center;margin-bottom:20px;">
                <button type="button" class="button button-primary button-hero" id="vfhls-upload-btn">Upload &amp; Encode</button>
            </div>

            <div id="vfhls-file-error" style="display:none;background:#f8d7da;border:1px solid #f5c6cb;border-radius:6px;padding:12px 16px;margin-top:12px;font-size:13px;color:#721c24;">
                <span id="vfhls-file-error-text"></span>
            </div>
        </div>

        <!-- First-ready toast: shown when any video reaches ready state, once, dismissible.
             Encourages copying the shortcode and pasting it into a page to verify playback. -->
        <div id="vfhls-first-ready-toast" style="display:none;background:linear-gradient(135deg,#ecfdf5,#f0fdf4);border:1px solid #86efac;border-radius:12px;padding:16px 18px;margin:16px 0;position:relative;">
            <button type="button" id="vfhls-first-ready-toast-dismiss" aria-label="Dismiss" style="position:absolute;top:10px;right:12px;background:none;border:none;font-size:20px;line-height:1;color:#64748b;cursor:pointer;padding:0;">&times;</button>
            <div style="display:flex;align-items:flex-start;gap:14px;">
                <div style="flex-shrink:0;width:40px;height:40px;border-radius:10px;background:linear-gradient(135deg,#10b981,#059669);display:flex;align-items:center;justify-content:center;color:#fff;font-size:20px;">&#10003;</div>
                <div style="flex:1;">
                    <p style="margin:0 0 6px;font-weight:600;color:#1d2327;font-size:14px;">Your video is ready &#127881;</p>
                    <p style="margin:0 0 12px;color:#475569;font-size:13px;line-height:1.5;">
                        Copy the shortcode below and paste it into any page or post to see your video play.
                    </p>
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                        <code id="vfhls-first-ready-shortcode" style="background:#fff;border:1px solid #d4d4d8;border-radius:6px;padding:6px 10px;font-size:13px;color:#1d2327;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;"></code>
                        <button type="button" class="button" id="vfhls-first-ready-copy">Copy shortcode</button>
                        <a href="<?php echo esc_url(admin_url('post-new.php?post_type=page')); ?>" target="_blank" class="button button-primary">Add to a new page &rarr;</a>
                    </div>
                    <p style="margin:10px 0 6px;color:#475569;font-size:13px;line-height:1.5;">
                        Or paste the HLS URL directly into any video URL field on your site.
                    </p>
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                        <code id="vfhls-first-ready-hls-url" style="background:#fff;border:1px solid #d4d4d8;border-radius:6px;padding:6px 10px;font-size:13px;color:#1d2327;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;word-break:break-all;"></code>
                        <button type="button" class="button" id="vfhls-first-ready-copy-url">Copy HLS URL</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Hero toast: shown to Free users 24h after their first upload, once, dismissible -->
        <div id="vfhls-hero-toast" style="display:none;background:linear-gradient(135deg,#eef2ff,#f5f3ff);border:1px solid #c7d2fe;border-radius:12px;padding:16px 18px;margin:16px 0;position:relative;">
            <button type="button" id="vfhls-hero-toast-dismiss" aria-label="Dismiss" style="position:absolute;top:10px;right:12px;background:none;border:none;font-size:20px;line-height:1;color:#64748b;cursor:pointer;padding:0;">&times;</button>
            <div style="display:flex;align-items:flex-start;gap:14px;">
                <div style="flex-shrink:0;width:40px;height:40px;border-radius:10px;background:linear-gradient(135deg,#2271b1,#7C3AED);display:flex;align-items:center;justify-content:center;color:#fff;font-size:20px;">&#9734;</div>
                <div style="flex:1;">
                    <p style="margin:0 0 6px;font-weight:600;color:#1d2327;font-size:14px;">Make one video look premium.</p>
                    <p style="margin:0 0 12px;color:#475569;font-size:13px;line-height:1.5;">
                        The <strong>Hero add-on</strong> upgrades any one video to Full HD with no watermark for <strong>$9/month</strong>. Perfect for your homepage or course intro.
                    </p>
                    <button type="button" class="button button-primary" id="vfhls-hero-toast-cta">Try Hero — $9/mo</button>
                    <a href="https://videoflowengine.com/hero" target="_blank" style="margin-left:12px;font-size:13px;color:#2271b1;">Learn more &rarr;</a>
                </div>
            </div>
        </div>

        <?php if (empty($videos)) : ?>
            <div class="vfhls-empty-state">
                <span class="dashicons dashicons-format-video"></span>
                <p>No videos yet. Upload your first video above.</p>
            </div>
        <?php else : ?>
            <table class="vfhls-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th style="width:64px;">Thumbnail</th>
                        <th>Title</th>
                        <th>Status</th>
                        <th>Progress</th>
                        <th>Embed</th>
                        <th>Who can watch</th>
                        <th style="min-width:80px;">Minutes</th>
                        <th style="min-width:80px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($videos as $video) :
                        $status = get_post_meta($video->ID, 'vfhls_status', true) ?: 'unknown';
                        $progress = floatval(get_post_meta($video->ID, 'vfhls_progress', true));
                        $badge_class = 'vfhls-badge-' . esc_attr($status);
                        $duration_sec = floatval(get_post_meta($video->ID, 'vfhls_duration', true));
                        $minutes_used = $duration_sec > 0 ? ceil($duration_sec / 60) : null;
                        $thumbnail_url = get_post_meta($video->ID, 'vfhls_thumbnail_url', true);
                    ?>
                        <tr data-video-id="<?php echo esc_attr($video->ID); ?>" data-hls-url="<?php echo esc_attr($status === 'ready' ? (string) get_post_meta($video->ID, 'vfhls_url', true) : ''); ?>">
                            <td><?php echo esc_html($video->ID); ?></td>
                            <td>
                                <?php if ($thumbnail_url) : ?>
                                    <img src="<?php echo esc_url($thumbnail_url); ?>" alt="" style="width:56px;height:32px;object-fit:cover;border-radius:4px;display:block;" data-field="thumbnail">
                                <?php else : ?>
                                    <span class="dashicons dashicons-format-video" style="width:56px;height:32px;line-height:32px;text-align:center;color:#c3c4c7;background:#f0f0f1;border-radius:4px;display:block;" data-field="thumbnail"></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php echo esc_html($video->post_title); ?>
                                <span class="vfhls-hero-badge" data-field="hero-badge" style="display:none;margin-left:6px;background:linear-gradient(135deg,#2271b1,#7C3AED);color:#fff;font-size:10px;font-weight:700;letter-spacing:1px;text-transform:uppercase;padding:2px 7px;border-radius:10px;vertical-align:middle;">Hero</span>
                            </td>
                            <td>
                                <span class="vfhls-badge <?php echo esc_attr($badge_class); ?>" data-field="status">
                                    <?php echo esc_html($status); ?>
                                </span>
                            </td>
                            <td class="vfhls-progress-cell">
                                <?php if ($status === 'processing' || $status === 'queued') : ?>
                                    <div class="vfhls-progress-bar-bg">
                                        <div class="vfhls-progress-bar-fill" data-field="bar" style="width:<?php echo esc_attr($progress); ?>%"></div>
                                    </div>
                                    <div class="vfhls-progress-text" data-field="pct"><?php echo esc_html(round($progress)); ?>%</div>
                                <?php elseif ($status === 'ready') : ?>
                                    <span style="color:#155724;">Complete</span>
                                <?php elseif ($status === 'failed') : ?>
                                    <span style="color:#721c24;">Failed</span>
                                    <?php $fail_reason = (string) get_post_meta($video->ID, 'vfhls_fail_reason', true); if ($fail_reason !== '') : ?>
                                        <div style="font-size:12px;color:#50575e;margin-top:4px;max-width:260px;"><?php echo esc_html($fail_reason); ?></div>
                                    <?php endif; ?>
                                <?php else : ?>
                                    &mdash;
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="vfhls-shortcode-wrap">
                                    <code class="vfhls-shortcode"><?php echo esc_html('[vfhls_player id="' . $video->ID . '"]'); ?></code>
                                    <button type="button" class="button vfhls-btn vfhls-copy-shortcode-btn" data-shortcode='[vfhls_player id="<?php echo esc_attr($video->ID); ?>"]' title="For pages and lessons. Keeps &quot;Who can watch&quot;.">Copy shortcode</button>
                                </div>
                            </td>
                            <td>
                                <?php $current_access = vfhls_get_video_access($video->ID); ?>
                                <?php if ($current_access === 'password') : ?>
                                    <strong>Password</strong>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=vfhls-video&id=' . (int) $video->ID)); ?>" style="display:block;font-size:12px;">Change on the video page</a>
                                <?php else : ?>
                                <select class="vfhls-access" data-video-id="<?php echo esc_attr($video->ID); ?>" aria-label="Who can watch">
                                    <?php
                                    foreach (vfhls_access_options(false) as $value => $text) : ?>
                                        <option value="<?php echo esc_attr($value); ?>" <?php selected($current_access, $value); ?>><?php echo esc_html($text); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="vfhls-access-msg" aria-live="polite" style="display:block;font-size:12px;color:#50575e;"></span>
                                <?php endif; ?>
                            </td>
                            <td style="color:#1d2327;font-size:13px;min-width:80px;" data-field="minutes">
                                <?php if ($minutes_used !== null) : ?>
                                    <?php echo intval($minutes_used); ?> min
                                <?php else : ?>
                                    &mdash;
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="vfhls-actions">
                                <?php if ($status === 'failed') :
                                    $retry_url = wp_nonce_url(
                                        admin_url('admin.php?page=vfhls&retry_video=' . $video->ID),
                                        'vfhls_retry_' . $video->ID,
                                        'vfhls_retry_nonce'
                                    );
                                ?>
                                    <a href="<?php echo esc_url($retry_url); ?>" class="button vfhls-btn">Retry</a>
                                <?php endif; ?>
                                <?php if ($status === 'failed') : ?>
                                    <button type="button" class="button vfhls-btn vfhls-delete-btn" data-video-id="<?php echo esc_attr($video->ID); ?>" style="color:#b32d2e;border-color:#b32d2e;" title="Remove this failed video">Delete</button>
                                <?php else : ?>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=vfhls-video&id=' . (int) $video->ID)); ?>" class="button vfhls-btn" title="Captions, chapters, copy and delete">Manage</a>
                                <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php
}

add_action('wp_ajax_vfhls_register_video', 'vfhls_register_video');

function vfhls_register_video() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }

    check_ajax_referer('vfhls_upload_nonce', 'nonce');

    $title = sanitize_text_field(wp_unslash($_POST['title'] ?? 'Untitled'));

    $video_id = wp_insert_post([
        'post_title'  => $title,
        'post_type'   => 'vfhls_video',
        'post_status' => 'publish',
    ]);

    update_post_meta($video_id, 'vfhls_status', 'queued');
    update_post_meta($video_id, 'vfhls_progress', 0);

    wp_send_json_success(['video_id' => $video_id]);
}

function vfhls_handle_delete_action() {
    if (!isset($_GET['delete_video'])) return;
    if (!current_user_can('manage_options')) return;
    if (!isset($_GET['page']) || $_GET['page'] !== 'vfhls') return;

    $video_id = intval(wp_unslash($_GET['delete_video']));
    if (!wp_verify_nonce(sanitize_key(wp_unslash($_GET['vfhls_delete_nonce'] ?? '')), 'vfhls_delete_' . $video_id)) {
        wp_die('Security check failed.');
    }

    $post = $video_id ? get_post($video_id) : null;
    if (!$post || $post->post_type !== 'vfhls_video') {
        wp_die('Invalid video.');
    }

    wp_remote_request(vfhls_worker_url() . '/api/video/' . $video_id, [
        'method'  => 'DELETE',
        'timeout' => 15,
        'headers' => ['X-API-Key' => vfhls_api_key()],
    ]);

    wp_delete_post($video_id, true);

    wp_safe_redirect(admin_url('admin.php?page=vfhls&deleted=1'));
    exit;
}

function vfhls_handle_retry_action() {
    if (!isset($_GET['retry_video'])) return;
    if (!current_user_can('manage_options')) return;
    if (!isset($_GET['page']) || $_GET['page'] !== 'vfhls') return;

    $video_id = intval(wp_unslash($_GET['retry_video']));
    if (!wp_verify_nonce(sanitize_key(wp_unslash($_GET['vfhls_retry_nonce'] ?? '')), 'vfhls_retry_' . $video_id)) {
        wp_die('Security check failed.');
    }

    $post = $video_id ? get_post($video_id) : null;
    if (!$post || $post->post_type !== 'vfhls_video') {
        wp_die('Invalid video.');
    }

    update_post_meta($video_id, 'vfhls_status', 'queued');
    update_post_meta($video_id, 'vfhls_progress', 0);

    $file_key = get_post_meta($video_id, 'vfhls_file_key', true);
    if ($file_key) {
        wp_remote_post(vfhls_worker_url() . '/api/upload-complete', [
            'body'    => wp_json_encode([
                'video_id' => $video_id,
                'file_key' => $file_key,
                'title'    => get_the_title($video_id),
            ]),
            'headers' => [
                'Content-Type' => 'application/json',
                'X-API-Key'    => vfhls_api_key(),
            ],
            'timeout' => 5,
        ]);
    }

    wp_safe_redirect(admin_url('admin.php?page=vfhls&uploaded=1'));
    exit;
}
