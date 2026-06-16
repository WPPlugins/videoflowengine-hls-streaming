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

    // Short list of ready videos for the Hero video-chooser modal.
    $video_posts = get_posts([
        'post_type'   => 'vfhls_video',
        'numberposts' => -1,
        'orderby'     => 'date',
        'order'       => 'DESC',
    ]);
    $videos_for_js = [];
    foreach ($video_posts as $vp) {
        $videos_for_js[] = [
            'id'     => (int) $vp->ID,
            'title'  => $vp->post_title,
            'status' => get_post_meta($vp->ID, 'vfhls_status', true) ?: 'unknown',
        ];
    }

    wp_localize_script('vfhls-admin-settings', 'VFHLS_SETTINGS', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('vfhls_upload_nonce'),
        'videos'  => $videos_for_js,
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

    $payload = [
        'site_url'          => get_site_url(),
        'site_name'         => get_bloginfo('name'),
        'admin_email'       => get_option('admin_email'),
        'wp_version'        => get_bloginfo('version'),
        'php_version'       => phpversion(),
        'plugin_version'    => VFHLS_VERSION,
        'analytics_consent' => $consent_opt_in ? 1 : 0,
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

        <?php if (!empty($api_key)) : ?>
        <hr style="margin:24px 0;" />
        <h2 style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
            <span>Your Plan: <span style="color:#2271b1;"><?php echo esc_html($plan_name); ?></span></span>
            <!-- Shown by JS only when current plan is starter/pro (paid). Hidden on Free. -->
            <button type="button" class="button" id="vfhls-plan-cancel-btn"
                    style="display:none;color:#b32d2e;font-size:13px;font-weight:400;">
                Unsubscribe
            </button>
        </h2>

        <div id="vfhls-plan-details" style="background:#f9f9f9;border:1px solid #dcdcde;border-radius:8px;padding:16px 20px;margin:12px 0;max-width:400px;">
            <table style="width:100%;font-size:13px;border-collapse:collapse;">
                <tr><td style="padding:6px 0;color:#646970;">Max file size</td><td style="padding:6px 0;text-align:right;font-weight:600;" id="vfhls-s-filesize">—</td></tr>
                <tr><td style="padding:6px 0;color:#646970;">Max duration</td><td style="padding:6px 0;text-align:right;font-weight:600;" id="vfhls-s-duration">—</td></tr>
                <tr><td style="padding:6px 0;color:#646970;">Videos</td><td style="padding:6px 0;text-align:right;font-weight:600;" id="vfhls-s-videos">—</td></tr>
                <tr><td style="padding:6px 0;color:#646970;">Storage</td><td style="padding:6px 0;text-align:right;font-weight:600;" id="vfhls-s-storage">—</td></tr>
            </table>
        </div>

        <!-- Upgrade buttons — shown conditionally based on current plan (JS) -->
        <div id="vfhls-upgrade-buttons" style="margin-top:16px;display:none;">
            <p style="margin:0 0 10px;color:#3c434a;">Need more storage, higher limits, or no watermark?</p>
            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                <button type="button" class="button button-primary vfhls-upgrade-btn" data-plan="starter">
                    Upgrade to Starter <span style="opacity:0.8;font-weight:400;">— $49/mo</span>
                </button>
                <button type="button" class="button button-primary vfhls-upgrade-btn" data-plan="pro">
                    Upgrade to Pro <span style="opacity:0.8;font-weight:400;">— $99/mo</span>
                </button>
            </div>
            <p style="margin:8px 0 0;font-size:12px;color:#646970;">Opens a secure Stripe checkout on videoflowengine.com. Cancel anytime.</p>
        </div>

        <!-- Hero card — rendered by JS. Three states:
             1. Free, no sub        → Offer (pay $9/mo)
             2. Starter/Pro, no hero → Free-feature (pick a video, included with plan)
             3. Any tier, hero set   → Active (Change / Cancel-or-Remove) -->
        <div id="vfhls-hero-card" style="display:none;margin-top:20px;max-width:640px;background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:20px 22px;">
            <!-- State 1: Free offer -->
            <div id="vfhls-hero-card-offer" style="display:none;">
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;">
                    <span style="background:linear-gradient(135deg,#2271b1,#7C3AED);color:#fff;font-size:10px;font-weight:700;letter-spacing:1px;text-transform:uppercase;padding:3px 8px;border-radius:4px;">Hero Add-on</span>
                    <span style="color:#1d2327;font-weight:600;font-size:14px;">$9/month</span>
                </div>
                <h3 style="margin:0 0 6px;font-size:16px;color:#1d2327;">Upgrade one video to Full HD, no watermark.</h3>
                <p style="margin:0 0 14px;color:#50575e;font-size:13px;line-height:1.5;">
                    Pick any video — we'll re-encode it at 1080p with no watermark.
                    Perfect for your homepage hero, a course intro, or any video you want to look premium.
                    Switch the video anytime. Cancel anytime.
                </p>
                <button type="button" class="button button-primary" id="vfhls-hero-add-btn">Add Hero — $9/mo</button>
                <a href="https://videoflowengine.com/hero" target="_blank" style="margin-left:8px;font-size:13px;color:#2271b1;">Learn more &rarr;</a>
            </div>

            <!-- State 2: Starter/Pro, included-free feature, no hero assigned yet -->
            <div id="vfhls-hero-card-free-feature" style="display:none;">
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;">
                    <span style="background:linear-gradient(135deg,#2271b1,#7C3AED);color:#fff;font-size:10px;font-weight:700;letter-spacing:1px;text-transform:uppercase;padding:3px 8px;border-radius:4px;">Hero</span>
                    <span style="background:#d1fae5;color:#065f46;font-size:11px;font-weight:600;padding:2px 8px;border-radius:10px;">Included with your plan</span>
                </div>
                <h3 style="margin:0 0 6px;font-size:16px;color:#1d2327;">Mark one video as your Hero.</h3>
                <p style="margin:0 0 14px;color:#50575e;font-size:13px;line-height:1.5;">
                    Your plan already streams every video in Full HD with no watermark.
                    Marking a video as Hero adds a semantic badge in this admin and makes it easy to embed with autoplay + no controls:
                    <code>[vfhls_player id="X" hero]</code>. Free with your plan. Switch anytime.
                </p>
                <button type="button" class="button button-primary" id="vfhls-hero-pick-btn">Mark a hero video</button>
            </div>

            <!-- State 3: Active (shared between Free-w/-sub and Starter/Pro-with-hero) -->
            <div id="vfhls-hero-card-active" style="display:none;">
                <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;">
                    <span style="background:#22c55e;color:#fff;font-size:10px;font-weight:700;letter-spacing:1px;text-transform:uppercase;padding:3px 8px;border-radius:4px;">Hero · Active</span>
                    <span id="vfhls-hero-active-subtitle" style="color:#50575e;font-size:12px;"></span>
                </div>
                <p style="margin:0 0 6px;color:#1d2327;font-size:14px;">
                    <strong>Hero is active.</strong>
                    Applied to: <strong><span id="vfhls-hero-video-label">—</span></strong>
                </p>
                <p style="margin:0 0 14px;color:#50575e;font-size:13px;" id="vfhls-hero-active-desc">That video streams at 1080p with no watermark. You can switch to another video anytime.</p>
                <button type="button" class="button" id="vfhls-hero-change-btn">Change video</button>
                <button type="button" class="button" id="vfhls-hero-cancel-btn" style="margin-left:6px;color:#b32d2e;">Cancel add-on</button>
            </div>
        </div>

        <!-- Hero video-chooser modal -->
        <div id="vfhls-hero-modal" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,0.5);z-index:160001;align-items:center;justify-content:center;padding:20px;">
            <div style="background:#fff;border-radius:12px;max-width:480px;width:100%;max-height:80vh;overflow:auto;padding:22px 24px;box-shadow:0 12px 40px rgba(0,0,0,0.25);">
                <h3 style="margin:0 0 6px;font-size:18px;color:#1d2327;">Choose your Hero video</h3>
                <p style="margin:0 0 14px;color:#50575e;font-size:13px;">Pick a ready video to upgrade. Re-encoding at 1080p no-watermark takes a few minutes.</p>
                <div id="vfhls-hero-modal-list" style="border:1px solid #e5e7eb;border-radius:8px;max-height:300px;overflow:auto;"></div>
                <div id="vfhls-hero-modal-msg" style="display:none;margin-top:12px;padding:10px 12px;border-radius:6px;font-size:13px;"></div>
                <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:16px;">
                    <button type="button" class="button" id="vfhls-hero-modal-cancel">Cancel</button>
                </div>
            </div>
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
