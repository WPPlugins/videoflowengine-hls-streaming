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
 * Explicit, consent-gated connection. Triggered by the "Connect" button on the settings page; never runs
 * automatically on activation or save. Connecting opens app.videoflowengine.com, where the owner signs in with an
 * email address (this creates their VideoFlowEngine account) and confirms; WordPress then collects its key
 * straight from the service. The key never passes through the browser.
 */
add_action('admin_post_vfhls_connect', 'vfhls_handle_connect');
add_action('admin_init', 'vfhls_maybe_finish_connect');

/** True when $url is on the same service domain as the API (api.example.com and app.example.com share example.com). */
function vfhls_same_service_host($url) {
    $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
    $api  = strtolower((string) wp_parse_url(vfhls_worker_url(), PHP_URL_HOST));
    if ($host === '' || $api === '') return false;
    $root = function ($h) { $p = explode('.', $h); return count($p) > 2 ? implode('.', array_slice($p, -2)) : $h; };
    return $root($host) === $root($api);
}

function vfhls_handle_connect() {
    if (!current_user_can('manage_options')) wp_die('Unauthorized', 403);
    check_admin_referer('vfhls_connect');

    // Visitor analytics starts off (switch it on later in Settings); the product-emails choice is made on the sign-up page.
    $consent_opt_in = false;
    $email_hint = isset($_POST['vfhls_account_email']) ? sanitize_email(wp_unslash($_POST['vfhls_account_email'])) : ''; // only pre-fills the sign-in page; the service never trusts it

    // The verifier stays here. Only its hash goes to the service, so a code that leaks in the address bar is useless.
    $verifier = bin2hex(random_bytes(32));
    set_transient('vfhls_connect_pending', ['verifier' => $verifier, 'analytics' => $consent_opt_in ? 1 : 0], 15 * MINUTE_IN_SECONDS);

    $headers = ['Content-Type' => 'application/json'];
    $existing_key = get_option('vfhls_api_key', '');
    if (!empty($existing_key)) $headers['X-API-Key'] = $existing_key; // a site that already has a key proves it is the same site

    $response = wp_remote_post(vfhls_worker_url() . '/connect/start', [
        'body'    => wp_json_encode([
            'site_url'          => get_site_url(),
            'site_name'         => get_bloginfo('name'),
            'wp_version'        => get_bloginfo('version'),
            'php_version'       => phpversion(),
            'plugin_version'    => VFHLS_VERSION,
            'analytics_consent' => $consent_opt_in ? 1 : 0,
            'email_hint'        => is_email($email_hint) ? $email_hint : '',
            'challenge'         => hash('sha256', $verifier),
            'return_url'        => admin_url('admin.php?page=vfhls-settings'),
        ]),
        'headers' => $headers,
        'timeout' => 10,
    ]);

    $data = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);
    if (!empty($data['connect_url']) && vfhls_same_service_host($data['connect_url'])) {
        wp_redirect(esc_url_raw($data['connect_url'])); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the service's own sign-in page, host checked above
        exit;
    }

    delete_transient('vfhls_connect_pending');
    wp_safe_redirect(add_query_arg('vfhls_status', 'connect_failed', admin_url('admin.php?page=vfhls-settings')));
    exit;
}

/** vfhls_ABCD...WXYZ shown as vfhls_••••WXYZ */
function vfhls_mask_key($key) {
    $key = (string) $key;
    return strlen($key) > 10 ? substr($key, 0, 6) . '••••••••' . substr($key, -4) : '••••••••';
}

/** Back from the sign-in page: exchange the one-time code (plus our secret verifier) for the API key. */
function vfhls_maybe_finish_connect() {
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- the code is single-use and useless without the verifier kept in this site's database
    if (!isset($_GET['page']) || $_GET['page'] !== 'vfhls-settings' || empty($_GET['vfhls_code'])) return;
    if (!current_user_can('manage_options')) return;
    $code = sanitize_text_field(wp_unslash($_GET['vfhls_code']));
    // phpcs:enable

    $pending = get_transient('vfhls_connect_pending');
    delete_transient('vfhls_connect_pending');
    $status = 'connect_expired';

    if (is_array($pending) && !empty($pending['verifier']) && preg_match('/^[a-f0-9]{48}$/', $code)) {
        $status = 'connect_failed';
        $response = wp_remote_post(vfhls_worker_url() . '/connect/finish', [
            'body'    => wp_json_encode(['code' => $code, 'verifier' => $pending['verifier']]),
            'headers' => ['Content-Type' => 'application/json'],
            'timeout' => 10,
        ]);
        $data = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);
        if (!empty($data['api_key'])) {
            update_option('vfhls_api_key', sanitize_text_field($data['api_key']));
            update_option('vfhls_analytics_enabled', !empty($pending['analytics']) ? '1' : '0');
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

/**
 * The Connect box. Used on Settings and wherever a screen needs a connection first.
 * $intro: an optional first line saying why the person is seeing it.
 */
function vfhls_render_connect_box($intro = '') {
    ?>
            <div class="card" style="max-width:640px;padding:20px;margin-bottom:20px;">
                <h2 style="margin-top:0;">Connect to VideoFlowEngine</h2>
                <?php if ($intro !== '') : ?><p style="font-size:14px;"><strong><?php echo esc_html($intro); ?></strong></p><?php endif; ?>
                <p>Free account, <strong>30 encoding minutes</strong> included.</p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('vfhls_connect'); ?>
                    <input type="hidden" name="action" value="vfhls_connect" />
                    <p>
                        <label for="vfhls_account_email"><strong>Your email</strong></label><br>
                        <input type="email" id="vfhls_account_email" name="vfhls_account_email" class="regular-text" value="<?php echo esc_attr(get_option('admin_email')); ?>" autocomplete="email" />
                        
                    </p>
                    <?php submit_button('Connect to VideoFlowEngine', 'primary', 'submit', false); ?>
                </form>
                <p style="font-size:12px;color:#646970;margin:14px 0 0;">By connecting you agree to the <a href="https://videoflowengine.com/terms" target="_blank">Terms</a> and <a href="https://videoflowengine.com/privacy#plugin-sends" target="_blank">Privacy Policy</a>, including the <a href="https://videoflowengine.com/privacy#plugin-sends" target="_blank">site details sent</a> to connect.</p>
            </div>
    <?php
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
    <div class="wrap" style="display:flex;flex-direction:column;min-height:calc(100vh - 150px);"><?php // a full-height column, so the notices at the bottom sit at the foot of the page, not mid-screen ?>
        <h1>VideoFlowEngine Settings</h1>

        <?php if (isset($_GET['settings-updated'])) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
            <div class="notice notice-success is-dismissible"><p>Settings saved.</p></div>
        <?php endif; ?>
        <?php if ($vfhls_status === 'connected') : ?>
            <div class="notice notice-success is-dismissible"><p>Connected to VideoFlowEngine. Your API key is set.</p></div>
        <?php elseif ($vfhls_status === 'connect_expired') : ?>
            <div class="notice notice-warning is-dismissible"><p>That connection expired. Click Connect to VideoFlowEngine to start again.</p></div>
        <?php elseif ($vfhls_status === 'connect_failed') : ?>
            <div class="notice notice-error is-dismissible"><p>Could not reach VideoFlowEngine. Please try again in a moment.</p></div>
        <?php endif; ?>

        <?php if (empty($api_key)) : vfhls_render_connect_box(); else :
            $tabs = ['account' => 'Account', 'protection' => 'Video protection', 'history' => 'Purchase history'];
            $tab  = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'account'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            if (!isset($tabs[$tab])) $tab = 'account';
        ?>
        <nav class="nav-tab-wrapper" style="margin-bottom:20px;" aria-label="Settings sections">
            <?php foreach ($tabs as $slug => $label) : ?>
                <a class="nav-tab<?php echo $slug === $tab ? ' nav-tab-active' : ''; ?>"
                   href="<?php echo esc_url(add_query_arg(['page' => 'vfhls-settings', 'tab' => $slug], admin_url('admin.php'))); ?>"
                   <?php echo $slug === $tab ? 'aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a>
            <?php endforeach; ?>
        </nav>

        <?php if ($tab === 'account') : ?>
            <form method="post" action="options.php">
                <?php settings_fields('vfhls_settings'); ?>
                <table class="form-table">
                    <tr>
                        <th scope="row">Account</th>
                        <td>
                            <input type="hidden" name="vfhls_api_key" value="<?php echo esc_attr($api_key); ?>" />
                            <span style="color:#00a32a;font-weight:600;">Connected</span>
                            <code style="margin-left:8px;"><?php echo esc_html(vfhls_mask_key($api_key)); ?></code>
                            <p class="description" style="margin-top:6px;">
                                <a href="https://app.videoflowengine.com/dashboard" target="_blank" rel="noopener">Open your dashboard</a>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Encoding minutes</th>
                        <td>
                            <?php if ($credits_minutes < 1) : ?>
                                <p style="margin:0 0 8px;color:#991b1b;font-weight:600;">No encoding minutes left. Buy more to keep uploading.</p>
                            <?php elseif ($credits_minutes < 30) : ?>
                                <p style="margin:0 0 8px;color:#92400e;font-weight:600;">Running low. Top up to keep uploading.</p>
                            <?php endif; ?>
                            <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
                                <span>
                                    <span style="font-size:28px;font-weight:700;color:#1d2327;" id="vfhls-credits-balance"><?php echo intval($credits_minutes); ?></span>
                                    <span style="color:#646970;">minutes remaining</span>
                                </span>
                                <a class="button <?php echo $credits_minutes < 30 ? 'button-primary' : ''; ?>" href="https://app.videoflowengine.com/dashboard#buy" target="_blank" rel="noopener">Buy minutes</a>
                            </div>
                            <p class="description">About 1 minute of video uses 1 encoding minute. Minutes never expire. Buying opens your VideoFlowEngine account.</p>
                        </td>
                    </tr>
                    <tr id="vfhls-analytics-toggle">
                        <th scope="row">Visitor Analytics</th>
                        <td>
                            <label>
                                <input type="checkbox" name="vfhls_analytics_enabled" value="1" <?php checked(get_option('vfhls_analytics_enabled', '0'), '1'); ?> />
                                Enable visitor playback analytics
                            </label>
                            <p class="description">When enabled, playback events (views, watch time, quality, drop-off) are sent to VideoFlowEngine for analytics. Visitor IP addresses are used for view deduplication and abuse prevention only.</p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        <?php elseif ($tab === 'protection') : ?>
            <?php vfhls_render_protection_section(); ?>
        <?php else : ?>
            <h2 style="margin-top:0;">Purchase history</h2>
            <div id="vfhls-purchase-history" style="max-width:560px;">
                <p style="color:#646970;font-size:13px;">Loading…</p>
            </div>
        <?php endif; ?>

        <?php endif; ?>

        <div style="margin-top:auto;padding-top:24px;">
        <hr style="margin:0 0 24px;" />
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
    </div>
    <?php
}

function vfhls_worker_url() {
    return rtrim(VFHLS_WORKER_URL, '/');
}

function vfhls_api_key() {
    return get_option('vfhls_api_key', '');
}
