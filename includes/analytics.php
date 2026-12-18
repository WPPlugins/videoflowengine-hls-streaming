<?php
defined('ABSPATH') || exit;

/**
 * Server-side proxies so the worker API key never reaches the browser.
 */
add_action('wp_ajax_vfhls_analytics_overview', 'vfhls_analytics_overview_ajax');
add_action('wp_ajax_vfhls_analytics_video', 'vfhls_analytics_video_ajax');

function vfhls_analytics_overview_ajax() {
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized', 403);
    check_ajax_referer('vfhls_upload_nonce', 'nonce');

    $days = isset($_GET['days']) ? max(1, min(365, intval($_GET['days']))) : 30;
    $response = wp_remote_get(vfhls_worker_url() . '/api/analytics/overview?days=' . $days, [
        'headers' => ['X-API-Key' => vfhls_api_key()],
        'timeout' => 10,
    ]);
    if (is_wp_error($response)) wp_send_json_error('Failed to fetch analytics');
    wp_send_json_success(json_decode(wp_remote_retrieve_body($response), true));
}

function vfhls_analytics_video_ajax() {
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized', 403);
    check_ajax_referer('vfhls_upload_nonce', 'nonce');

    $video_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
    $post = get_post($video_id);
    if (!$post || $post->post_type !== 'vfhls_video') wp_send_json_error('Invalid video', 400);

    $response = wp_remote_get(vfhls_worker_url() . '/api/analytics/video/' . $video_id, [
        'headers' => ['X-API-Key' => vfhls_api_key()],
        'timeout' => 10,
    ]);
    if (is_wp_error($response)) wp_send_json_error('Failed to fetch analytics');
    wp_send_json_success(json_decode(wp_remote_retrieve_body($response), true));
}

add_action('admin_menu', function () {
    add_submenu_page(
        'vfhls',
        'Analytics',
        'Analytics',
        'manage_options',
        'vfhls-analytics',
        'vfhls_analytics_page',
        10 // Before Settings
    );
});

add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook !== 'videoflowengine_page_vfhls-analytics') return;
    $base = plugin_dir_url(dirname(__FILE__));
    wp_enqueue_style('vfhls-admin', $base . 'assets/css/admin.css', array(), VFHLS_VERSION);
    wp_enqueue_script('vfhls-admin-analytics', $base . 'assets/js/admin-analytics.js', array(), VFHLS_VERSION, true);

    wp_localize_script('vfhls-admin-analytics', 'VFHLS_ANALYTICS', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('vfhls_upload_nonce'),
    ]);
});

function vfhls_analytics_page() {
    $analytics_enabled = get_option('vfhls_analytics_enabled', '0') === '1';
    $settings_url = admin_url('admin.php?page=vfhls-settings#vfhls-analytics-toggle');
    ?>
    <div class="wrap">
        <h1 style="display:flex;align-items:center;gap:8px;">
            <span class="dashicons dashicons-chart-bar" style="font-size:28px;width:28px;height:28px;"></span>
            Analytics
        </h1>

        <?php if (empty(get_option('vfhls_api_key', ''))) : ?>
            <?php vfhls_render_connect_box('Connect your site to see your video analytics.'); ?>
    </div>
    <?php return; endif; ?>

        <?php if (!$analytics_enabled) : ?>
            <div style="background:#fff8e1;border-left:4px solid #dba617;border-radius:4px;padding:14px 18px;margin:12px 0 20px;display:flex;gap:14px;align-items:flex-start;">
                <span class="dashicons dashicons-warning" style="color:#dba617;font-size:22px;width:22px;height:22px;flex-shrink:0;margin-top:1px;"></span>
                <div style="flex:1;">
                    <p style="margin:0 0 6px;font-weight:600;color:#1d2327;font-size:14px;">Visitor analytics consent is currently OFF.</p>
                    <p style="margin:0 0 10px;color:#4b5563;font-size:13px;line-height:1.5;">
                        New playback events (views, watch time, quality, drop-off) are <strong>not being collected</strong> while consent is off.
                        Any data shown below is historical — from a period when consent was enabled. To resume collection, enable consent in Settings.
                    </p>
                    <a href="<?php echo esc_url($settings_url); ?>" class="button button-primary" style="font-size:13px;">
                        Enable analytics in Settings &rarr;
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <div class="vfhls-analytics">
            <div id="vfhls-analytics-loading" class="vfhls-loading">
                <span class="spinner is-active" style="float:none;"></span>
                <p>Loading analytics...</p>
            </div>

            <div id="vfhls-analytics-main" style="display:none;">
                <div class="vfhls-stats-grid">
                    <div class="vfhls-stat-card">
                        <div class="number" id="vfhls-total-views">0</div>
                        <div class="label">Total Views</div>
                    </div>
                    <div class="vfhls-stat-card">
                        <div class="number" id="vfhls-total-videos">0</div>
                        <div class="label">Total Videos</div>
                    </div>
                    <div class="vfhls-stat-card">
                        <div class="number" id="vfhls-total-storage">0</div>
                        <div class="label">Storage Used</div>
                    </div>
                    <div class="vfhls-stat-card">
                        <div class="number" id="vfhls-views-today">0</div>
                        <div class="label">Views Today</div>
                    </div>
                </div>

                <div class="vfhls-card">
                    <h2>Daily Views (last 30 days)</h2>
                    <div class="vfhls-chart-row" id="vfhls-chart"></div>
                    <div class="vfhls-chart-labels" id="vfhls-chart-labels"></div>
                </div>

                <div class="vfhls-card">
                    <h2>Top Videos</h2>
                    <table class="vfhls-top-table">
                        <thead>
                            <tr>
                                <th>Video ID</th>
                                <th>Views</th>
                                <th>Duration</th>
                                <th>Size</th>
                                <th id="vfhls-detail-th" style="display:none;">Details</th>
                            </tr>
                        </thead>
                        <tbody id="vfhls-top-videos"></tbody>
                    </table>
                </div>

                <div class="vfhls-video-detail" id="vfhls-video-detail">
                    <div class="vfhls-card">
                        <a class="vfhls-back-link" href="#">&larr; Back to overview</a>
                        <h2 style="margin-top:12px;">Video <span id="vfhls-detail-id"></span> — Detailed Analytics</h2>

                        <div class="vfhls-stats-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:20px;">
                            <div class="vfhls-stat-card">
                                <div class="number" id="vfhls-detail-viewers">0</div>
                                <div class="label">Unique Plays</div>
                            </div>
                            <div class="vfhls-stat-card">
                                <div class="number" id="vfhls-detail-avg-watch">0s</div>
                                <div class="label">Avg Watch Time</div>
                            </div>
                            <div class="vfhls-stat-card">
                                <div class="number" id="vfhls-detail-total-watch">0s</div>
                                <div class="label">Total Watch Time</div>
                            </div>
                            <div class="vfhls-stat-card">
                                <div class="number" id="vfhls-detail-max-watch">0s</div>
                                <div class="label">Max Watch Time</div>
                            </div>
                        </div>

                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;">
                            <div>
                                <h3 style="font-size:14px;margin-bottom:12px;">Quality Breakdown</h3>
                                <div id="vfhls-detail-quality"></div>
                            </div>
                            <div>
                                <h3 style="font-size:14px;margin-bottom:12px;">Drop-off</h3>
                                <div id="vfhls-detail-dropoff"></div>
                                <p id="vfhls-detail-dropoff-insight" style="font-size:12px;color:#2271b1;margin-top:8px;font-style:italic;"></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div style="background:#f0f6fc;border:1px solid #c3c4c7;border-radius:6px;padding:16px;font-size:12px;color:#646970;margin-top:24px;">
                <strong style="color:#1d2327;">Analytics Notice:</strong>
                Video analytics are estimated based on player events (play, pause, heartbeat intervals) and IP-based deduplication.
                View counts are recorded on first play (not page load). Unique plays are estimated using IP-based tracking within a limited time window (approximately 1 hour).
                Watch time and drop-off data are approximations based on periodic player events (30-second intervals).
                Due to caching, CDN delivery, or network conditions, analytics may not be 100% accurate but are designed to provide reliable usage insights.
                These analytics are designed to provide practical insights for content performance and user engagement.
            </div>
        </div>
    </div>
    <?php
}
