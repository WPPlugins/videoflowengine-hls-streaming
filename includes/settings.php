<?php
defined('ABSPATH') || exit;

add_action('admin_menu', function () {
    add_submenu_page(
        'vfhls',
        'Settings',
        'Settings',
        'manage_options',
        'vfhls-settings',
        'vfhls_settings_page',
        99 // Push to bottom
    );
});

add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook !== 'videoflowengine_page_vfhls-settings') return;
    $base = plugin_dir_url(dirname(__FILE__));
    wp_enqueue_style('vfhls-admin', $base . 'assets/css/admin.css', array(), VFHLS_VERSION);
    wp_enqueue_script('vfhls-admin-settings', $base . 'assets/js/admin-settings.js', array(), VFHLS_VERSION, true);
    wp_localize_script('vfhls-admin-settings', 'VFHLS_SETTINGS', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('vfhls_upload_nonce'),
    ]);
});

add_action('admin_init', function () {
    register_setting('vfhls_settings', 'vfhls_api_key', [
        'sanitize_callback' => 'sanitize_text_field',
    ]);
    register_setting('vfhls_settings', 'vfhls_analytics_enabled', [
        'sanitize_callback' => function ($val) { return $val ? '1' : '0'; },
        'default'           => '0',
    ]);
});

/**
 * Explicit, consent-gated account provisioning. Triggered by the "Connect"
 * button on the settings page; never runs automatically on activation or save.
 */
add_action('admin_post_vfhls_connect', 'vfhls_handle_connect');

function vfhls_handle_connect() {
    if (!current_user_can('manage_options')) wp_die('Unauthorized', 403);
    check_admin_referer('vfhls_connect');

    $payload = [
        'site_url'       => get_site_url(),
        'site_name'      => get_bloginfo('name'),
        'admin_email'    => get_option('admin_email'),
        'wp_version'     => get_bloginfo('version'),
        'php_version'    => phpversion(),
        'plugin_version' => VFHLS_VERSION,
    ];

    $response = wp_remote_post(vfhls_worker_url() . '/register', [
        'body'    => wp_json_encode($payload),
        'headers' => ['Content-Type' => 'application/json'],
        'timeout' => 10,
    ]);

    $status = 'connect_failed';
    if (!is_wp_error($response)) {
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!empty($data['api_key'])) {
            update_option('vfhls_api_key', sanitize_text_field($data['api_key']));
            update_option('vfhls_analytics_enabled', !empty($_POST['vfhls_analytics_optin']) ? '1' : '0');
            $status = 'connected';
        }
    }

    wp_safe_redirect(add_query_arg('vfhls_status', $status, admin_url('admin.php?page=vfhls-settings')));
    exit;
}

function vfhls_settings_page() {
    $api_key = get_option('vfhls_api_key', '');

    $plan_name = 'Unknown';
    if (!empty($api_key)) {
        $response = wp_remote_get(vfhls_worker_url() . '/plan-info', [
            'headers' => ['X-API-Key' => $api_key],
            'timeout' => 5,
        ]);
        if (!is_wp_error($response)) {
            $data = json_decode(wp_remote_retrieve_body($response), true);
            if (!empty($data['plan_name'])) {
                $plan_name = ucfirst($data['plan_name']);
            }
        }
    }

    $vfhls_status = isset($_GET['vfhls_status']) ? sanitize_key(wp_unslash($_GET['vfhls_status'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    ?>
    <div class="wrap">
        <h1>VideoFlowEngine Settings</h1>

        <?php if (isset($_GET['settings-updated'])) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
            <div class="notice notice-success is-dismissible"><p>Settings saved.</p></div>
        <?php endif; ?>
        <?php if ($vfhls_status === 'connected') : ?>
            <div class="notice notice-success is-dismissible"><p>Connected to VideoFlowEngine. Your API key is set.</p></div>
        <?php elseif ($vfhls_status === 'connect_failed') : ?>
            <div class="notice notice-error is-dismissible"><p>Could not reach VideoFlowEngine. Try again, or paste an API key manually.</p></div>
        <?php endif; ?>

        <?php if (empty($api_key)) : ?>
            <div class="card" style="max-width:640px;padding:20px;margin-bottom:20px;">
                <h2 style="margin-top:0;">Connect to VideoFlowEngine</h2>
                <p>This plugin requires an account on api.videoflowengine.com to encode and stream your videos. Click <strong>Connect</strong> below to provision an account. The following information will be sent to api.videoflowengine.com:</p>
                <ul style="margin:8px 0 16px 18px;list-style:disc;">
                    <li>Site URL (<code><?php echo esc_html(get_site_url()); ?></code>)</li>
                    <li>Site name (<code><?php echo esc_html(get_bloginfo('name')); ?></code>)</li>
                    <li>Admin email (<code><?php echo esc_html(get_option('admin_email')); ?></code>)</li>
                    <li>WordPress version, PHP version, plugin version</li>
                </ul>
                <p style="font-size:12px;color:#646970;">By clicking Connect you agree to the <a href="https://videoflowengine.com/terms" target="_blank">Terms of Service</a> and <a href="https://videoflowengine.com/privacy" target="_blank">Privacy Policy</a>. You can also paste an existing API key manually below.</p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('vfhls_connect'); ?>
                    <input type="hidden" name="action" value="vfhls_connect" />
                    <p>
                        <label>
                            <input type="checkbox" name="vfhls_analytics_optin" value="1" />
                            Enable visitor analytics (collect playback events such as views, watch time, and quality when visitors watch videos). You can change this later in Settings.
                        </label>
                    </p>
                    <?php submit_button('Connect to VideoFlowEngine', 'primary', 'submit', false); ?>
                </form>
            </div>
        <?php endif; ?>

        <form method="post" action="options.php">
            <?php settings_fields('vfhls_settings'); ?>

            <table class="form-table">
                <tr>
                    <th scope="row"><label for="vfhls_api_key">API Key</label></th>
                    <td>
                        <input type="text" name="vfhls_api_key" id="vfhls_api_key"
                               value="<?php echo esc_attr($api_key); ?>"
                               class="regular-text" placeholder="vfhls_..." />
                        <?php if (!empty($api_key)) : ?>
                            <p class="description">Your API key for <strong><?php echo esc_html($plan_name); ?></strong> plan.</p>
                        <?php else : ?>
                            <p class="description">Connect above or paste an existing API key manually.</p>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php if (!empty($api_key)) : ?>
                <tr>
                    <th scope="row">Visitor Analytics</th>
                    <td>
                        <label>
                            <input type="checkbox" name="vfhls_analytics_enabled" value="1" <?php checked(get_option('vfhls_analytics_enabled', '0'), '1'); ?> />
                            Enable visitor playback analytics
                        </label>
                        <p class="description">When enabled, playback events (views, watch time, quality, drop-off) are sent to VideoFlowEngine for analytics. Visitor IP addresses are used for view deduplication only. No tracking occurs when disabled.</p>
                    </td>
                </tr>
                <?php endif; ?>
            </table>

            <?php submit_button(); ?>
        </form>

        <?php if (!empty($api_key)) : ?>
        <hr style="margin:24px 0;" />
        <h2>Your Plan: <span style="color:#2271b1;"><?php echo esc_html($plan_name); ?></span></h2>

        <div id="vfhls-plan-details" style="background:#f9f9f9;border:1px solid #dcdcde;border-radius:8px;padding:16px 20px;margin:12px 0;max-width:400px;">
            <table style="width:100%;font-size:13px;border-collapse:collapse;">
                <tr><td style="padding:6px 0;color:#646970;">Max file size</td><td style="padding:6px 0;text-align:right;font-weight:600;" id="vfhls-s-filesize">—</td></tr>
                <tr><td style="padding:6px 0;color:#646970;">Max duration</td><td style="padding:6px 0;text-align:right;font-weight:600;" id="vfhls-s-duration">—</td></tr>
                <tr><td style="padding:6px 0;color:#646970;">Videos</td><td style="padding:6px 0;text-align:right;font-weight:600;" id="vfhls-s-videos">—</td></tr>
                <tr><td style="padding:6px 0;color:#646970;">Storage</td><td style="padding:6px 0;text-align:right;font-weight:600;" id="vfhls-s-storage">—</td></tr>
            </table>
        </div>

        <p>Need more storage, higher limits, or no watermark?</p>
        <a href="https://videoflowengine.com/pricing" target="_blank" class="button button-primary" style="margin-top:8px;">
            Upgrade Your Plan
        </a>
        <?php endif; ?>

        <hr style="margin:24px 0;" />
        <div style="background:#f0f6fc;border:1px solid #c3c4c7;border-radius:6px;padding:16px;font-size:13px;color:#1d2327;margin-bottom:16px;">
            <strong>External Service Notice:</strong>
            This plugin connects to an external service at <a href="https://api.videoflowengine.com" target="_blank">api.videoflowengine.com</a>
            to provide video processing, streaming, and analytics features. Uploaded videos are sent to VideoFlowEngine servers for encoding
            and stored on Cloudflare CDN for streaming. By using this plugin, you agree to our
            <a href="https://videoflowengine.com/terms" target="_blank">Terms of Service</a> and
            <a href="https://videoflowengine.com/privacy" target="_blank">Privacy Policy</a>.
        </div>
        <div style="background:#f0f6fc;border:1px solid #c3c4c7;border-radius:6px;padding:16px;font-size:13px;color:#1d2327;">
            <strong>Analytics Notice:</strong>
            Video analytics are estimated based on player events (play, pause, heartbeat intervals) and IP-based deduplication.
            View counts are recorded on first play (not page load). Unique plays are estimated using IP-based tracking within a limited time window (approximately 1 hour).
            Watch time and drop-off data are approximations based on periodic player events.
            Due to caching, CDN delivery, or network conditions, analytics may not be 100% accurate but are designed to provide reliable usage insights.
            These analytics are designed to provide practical insights for content performance and user engagement.
        </div>
    </div>
    <?php
}

function vfhls_worker_url() {
    return rtrim(VFHLS_WORKER_URL, '/');
}

function vfhls_api_key() {
    return get_option('vfhls_api_key', '');
}
