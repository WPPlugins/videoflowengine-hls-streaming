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
});

add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook !== 'toplevel_page_vfhls') return;
    $base = plugin_dir_url(dirname(__FILE__));
    wp_enqueue_style('vfhls-admin', $base . 'assets/css/admin.css', array(), VFHLS_VERSION);
    wp_enqueue_script('vfhls-admin-upload', $base . 'assets/js/admin-upload.js', array(), VFHLS_VERSION, true);
    wp_localize_script('vfhls-admin-upload', 'VFHLS_UPLOAD', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('vfhls_upload_nonce'),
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
                    Max file size: <span id="vfhls-max-size">50</span> MB per video
                    <span id="vfhls-size-tooltip" class="vfhls-tooltip">&#9432;
                        <span id="vfhls-tooltip-content" class="vfhls-tooltip-content"></span>
                    </span>
                    <br>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=vfhls-settings')); ?>" style="font-size:11px;color:#2271b1;text-decoration:none;">View plan limits</a>
                </p>
                <button type="button" class="button" id="vfhls-browse-btn">Choose File</button>
                <input type="file" id="vfhls-file-input" accept="video/*" />
                <p id="vfhls-file-name" style="display:none;font-weight:600;color:#1d2327;"></p>
            </div>
            <div id="vfhls-submit-row" style="display:none;text-align:center;margin-bottom:20px;">
                <button type="button" class="button button-primary button-hero" id="vfhls-upload-btn">
                    <span class="dashicons dashicons-cloud-upload" style="vertical-align:middle;margin-right:6px;"></span>
                    <span style="vertical-align:middle;">Upload &amp; Encode</span>
                </button>
            </div>

            <div id="vfhls-file-error" style="display:none;background:#f8d7da;border:1px solid #f5c6cb;border-radius:6px;padding:12px 16px;margin-top:12px;font-size:13px;color:#721c24;">
                <span id="vfhls-file-error-text"></span>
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
                        <th>Title</th>
                        <th>Status</th>
                        <th>Progress</th>
                        <th>Shortcode</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($videos as $video) :
                        $status = get_post_meta($video->ID, 'vfhls_status', true) ?: 'unknown';
                        $progress = floatval(get_post_meta($video->ID, 'vfhls_progress', true));
                        $badge_class = 'vfhls-badge-' . esc_attr($status);
                        $delete_url = wp_nonce_url(
                            admin_url('admin.php?page=vfhls&delete_video=' . $video->ID),
                            'vfhls_delete_' . $video->ID,
                            'vfhls_delete_nonce'
                        );
                    ?>
                        <tr data-video-id="<?php echo esc_attr($video->ID); ?>">
                            <td><?php echo esc_html($video->ID); ?></td>
                            <td><?php echo esc_html($video->post_title); ?></td>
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
                                <?php else : ?>
                                    &mdash;
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="vfhls-shortcode" title="Click to copy">[vfhls_player id="<?php echo esc_attr($video->ID); ?>"]</span>
                            </td>
                            <td>
                                <?php if ($status === 'failed') :
                                    $retry_url = wp_nonce_url(
                                        admin_url('admin.php?page=vfhls&retry_video=' . $video->ID),
                                        'vfhls_retry_' . $video->ID,
                                        'vfhls_retry_nonce'
                                    );
                                ?>
                                    <a href="<?php echo esc_url($retry_url); ?>" style="color:#2271b1;text-decoration:none;margin-right:8px;">Retry</a>
                                <?php endif; ?>
                                <a href="<?php echo esc_url($delete_url); ?>"
                                   class="vfhls-delete-link"
                                   data-vfhls-confirm="Delete this video and its files?">
                                    Delete
                                </a>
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
