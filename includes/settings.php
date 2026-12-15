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
        'ajaxUrl'         => admin_url('admin-ajax.php'),
        'nonce'           => wp_create_nonce('vfhls_upload_nonce'),
        // The current balance is rendered into #vfhls-credits-balance by the page; admin-settings.js reads it from there.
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

    $consent_opt_in = !empty($_POST['vfhls_analytics_optin']);
    $email_opt_in = !empty($_POST['vfhls_email_optin']);

    $payload = [
        'site_url'          => get_site_url(),
        'site_name'         => get_bloginfo('name'),
        'admin_email'       => get_option('admin_email'),
        'wp_version'        => get_bloginfo('version'),
        'php_version'       => phpversion(),
        'plugin_version'    => VFHLS_VERSION,
        'analytics_consent' => $consent_opt_in ? 1 : 0,
        'marketing_consent' => $email_opt_in ? 1 : 0,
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
            update_option('vfhls_analytics_enabled', $consent_opt_in ? '1' : '0');
            $status = 'connected';
        } elseif (!empty($data['recovery'])) {
            // The site already has an account: the service emails the key to its admin address.
            $status = 'key_emailed';
        }
    }

    wp_safe_redirect(add_query_arg('vfhls_status', $status, admin_url('admin.php?page=vfhls-settings')));
    exit;
}

/**
 * Sync the analytics-consent toggle to the api-server whenever the user
 * saves the Settings form with a changed value. Server-side tracks an
 * append-only consent_log for GDPR audit trail; api-server's /api/preferences
 * is idempotent (diff-check before writing a log row) so spurious saves
 * don't pollute the log.
 *
 * Fires on both `added_option_*` (first save) and `updated_option_*` (later
 * changes). Does nothing if the plugin isn't connected yet.
 */
add_action('add_option_vfhls_analytics_enabled',    'vfhls_sync_consent_added',   10, 2);
add_action('update_option_vfhls_analytics_enabled', 'vfhls_sync_consent_updated', 10, 2);

function vfhls_sync_consent_added($option, $value) {
    vfhls_send_consent_to_server($value);
}
function vfhls_sync_consent_updated($old_value, $value) {
    if ($old_value === $value) return; // WP sometimes fires this on no-op saves — skip
    vfhls_send_consent_to_server($value);
}
function vfhls_send_consent_to_server($value) {
    $api_key = get_option('vfhls_api_key', '');
    if (empty($api_key)) return;

    $consent_val = ($value === '1' || $value === 1 || $value === true) ? 1 : 0;

    wp_remote_post(VFHLS_WORKER_URL . '/api/preferences', [
        'body'    => wp_json_encode([
            'analytics_consent' => $consent_val,
            'source'            => 'settings_toggle',
        ]),
        'headers' => [
            'Content-Type' => 'application/json',
            'X-API-Key'    => $api_key,
        ],
        'timeout' => 5,
    ]);
}

function vfhls_settings_page() {
    $api_key = get_option('vfhls_api_key', '');

    $credits_minutes = 0;
    if (!empty($api_key)) {
        $response = wp_remote_get(vfhls_worker_url() . '/api/plan-info-credits', [
            'headers' => ['X-API-Key' => $api_key],
            'timeout' => 5,
        ]);
        if (!is_wp_error($response)) {
            $data = json_decode(wp_remote_retrieve_body($response), true);
            $credits_minutes = isset($data['credits_minutes']) ? intval($data['credits_minutes']) : 0;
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
        <?php elseif ($vfhls_status === 'key_emailed') : ?>
            <div class="notice notice-info is-dismissible"><p>This site already has a VideoFlowEngine account. For security, we emailed its API key to the admin address on file. Paste it into the API Key field below and save. Contact support if the email does not arrive.</p></div>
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
                    <p>
                        <label>
                            <input type="checkbox" name="vfhls_email_optin" value="1" />
                            Email me product updates and video tips at the admin email above. Optional, and you can unsubscribe at any time. Account and payment emails are sent either way.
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
                            <p class="description">Your API key for VideoFlowEngine.</p>
                        <?php else : ?>
                            <p class="description">Connect above or paste an existing API key manually.</p>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php if (!empty($api_key)) : ?>
                <tr id="vfhls-analytics-toggle">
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

        <?php vfhls_render_protection_section(); ?>

        <?php if (!empty($api_key)) : ?>
        <hr style="margin:24px 0;" />

        <!-- Credits balance -->
        <h2 style="margin-bottom:12px;">Encoding Minutes</h2>

        <?php if ($credits_minutes < 1) : ?>
            <div style="background:#fee2e2;border:1px solid #fca5a5;border-radius:8px;padding:12px 16px;margin-bottom:16px;font-size:13px;color:#991b1b;max-width:560px;">
                <strong>No encoding minutes remaining.</strong> Buy credits below to continue uploading videos.
            </div>
        <?php elseif ($credits_minutes < 30) : ?>
            <div style="background:#fff3cd;border:1px solid #fbbf24;border-radius:8px;padding:12px 16px;margin-bottom:16px;font-size:13px;color:#92400e;max-width:560px;">
                <strong>Running low</strong> — <?php echo intval($credits_minutes); ?> encoding minutes remaining. Top up below.
            </div>
        <?php endif; ?>

        <div style="background:#f0f6fc;border:1px solid #c3d8ed;border-radius:8px;padding:16px 20px;margin-bottom:20px;max-width:300px;">
            <div style="font-size:28px;font-weight:700;color:#1d2327;" id="vfhls-credits-balance"><?php echo intval($credits_minutes); ?></div>
            <div style="font-size:13px;color:#646970;margin-top:2px;">encoding minutes remaining</div>
            <div style="font-size:12px;color:#646970;margin-top:4px;">~1 minute of video = 1 encoding minute</div>
        </div>

        <!-- Buy Credits -->
        <h3 style="margin:0 0 12px;">Buy Credits</h3>
        <div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:8px;">
            <div class="vfhls-pack-card" data-pack="starter" style="border:1px solid #dcdcde;border-radius:10px;padding:16px 20px;min-width:140px;cursor:pointer;background:#fff;text-align:center;">
                <div style="font-weight:700;font-size:16px;color:#1d2327;">300 min</div>
                <div style="font-size:22px;font-weight:700;color:#2271b1;margin:4px 0;">$9</div>
                <div style="font-size:12px;color:#646970;">Starter</div>
                <button type="button" class="button button-primary vfhls-buy-btn" data-pack="starter" style="margin-top:10px;width:100%;">Buy</button>
            </div>
            <div class="vfhls-pack-card" data-pack="standard" style="border:2px solid #2271b1;border-radius:10px;padding:16px 20px;min-width:140px;cursor:pointer;background:#fff;text-align:center;position:relative;">
                <div style="position:absolute;top:-10px;left:50%;transform:translateX(-50%);background:#2271b1;color:#fff;font-size:10px;font-weight:700;padding:2px 10px;border-radius:10px;white-space:nowrap;">Most Popular</div>
                <div style="font-weight:700;font-size:16px;color:#1d2327;">700 min</div>
                <div style="font-size:22px;font-weight:700;color:#2271b1;margin:4px 0;">$19</div>
                <div style="font-size:12px;color:#646970;">Standard</div>
                <button type="button" class="button button-primary vfhls-buy-btn" data-pack="standard" style="margin-top:10px;width:100%;">Buy</button>
            </div>
            <div class="vfhls-pack-card" data-pack="large" style="border:1px solid #dcdcde;border-radius:10px;padding:16px 20px;min-width:140px;cursor:pointer;background:#fff;text-align:center;">
                <div style="font-weight:700;font-size:16px;color:#1d2327;">2,000 min</div>
                <div style="font-size:22px;font-weight:700;color:#2271b1;margin:4px 0;">$49</div>
                <div style="font-size:12px;color:#646970;">Large</div>
                <button type="button" class="button button-primary vfhls-buy-btn" data-pack="large" style="margin-top:10px;width:100%;">Buy</button>
            </div>
        </div>
        <p style="font-size:12px;color:#646970;margin:0 0 24px;">Buy opens a secure Stripe checkout in a new tab. After payment the minutes are added to this site automatically. Credits never expire. Packs stack — balances add up.</p>

        <!-- Purchase history -->
        <h3 style="margin:0 0 10px;">Purchase History</h3>
        <div id="vfhls-purchase-history" style="max-width:560px;">
            <p style="color:#646970;font-size:13px;">Loading…</p>
        </div>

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
