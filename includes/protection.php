<?php
defined('ABSPATH') || exit;

/**
 * Video protection: playback links that expire, allowed sites, optional encryption of new videos.
 * Everything is OFF until the site owner turns it on in Settings. The rules themselves are kept on
 * the VideoFlowEngine server (and enforced at cdn.videoflowengine.com); this file only edits them
 * and asks for a playback link when a visitor who is allowed to watch opens a video.
 */

function vfhls_protect_mode() {
    $mode = get_option('vfhls_protect_mode', 'off');
    return in_array($mode, array('log', 'enforce'), true) ? $mode : 'off';
}

/** @return array|null  {mode, domains[], encrypt} from the server, or null if it could not be reached. */
function vfhls_fetch_protection() {
    $api_key = vfhls_api_key();
    if (empty($api_key)) return null;
    $response = wp_remote_get(vfhls_worker_url() . '/api/protection', array(
        'headers' => array('X-API-Key' => $api_key),
        'timeout' => 8,
    ));
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) return null;
    $data = json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($data) || empty($data['success'])) return null;
    vfhls_store_protection($data);
    return array(
        'mode'    => $data['mode'],
        'domains' => isset($data['domains']) && is_array($data['domains']) ? $data['domains'] : array(),
        'encrypt' => !empty($data['encrypt']),
        'country_mode' => in_array($data['country_mode'] ?? '', array('allow', 'deny'), true) ? $data['country_mode'] : 'off',
        'countries'    => isset($data['countries']) && is_array($data['countries']) ? $data['countries'] : array(),
    );
}

function vfhls_store_protection($data) {
    update_option('vfhls_protect_mode', in_array($data['mode'] ?? '', array('log', 'enforce'), true) ? $data['mode'] : 'off');
    update_option('vfhls_protect_domains', implode("\n", isset($data['domains']) && is_array($data['domains']) ? array_map('sanitize_text_field', $data['domains']) : array()));
    update_option('vfhls_protect_encrypt', !empty($data['encrypt']) ? '1' : '0');
    update_option('vfhls_protect_country_mode', in_array($data['country_mode'] ?? '', array('allow', 'deny'), true) ? $data['country_mode'] : 'off');
    update_option('vfhls_protect_countries', implode(' ', isset($data['countries']) && is_array($data['countries']) ? array_map('sanitize_text_field', $data['countries']) : array()));
}

add_action('admin_post_vfhls_save_protection', 'vfhls_handle_save_protection');

function vfhls_handle_save_protection() {
    if (!current_user_can('manage_options')) wp_die('Unauthorized', 403);
    check_admin_referer('vfhls_save_protection');

    $mode = isset($_POST['vfhls_protect_mode']) ? sanitize_key(wp_unslash($_POST['vfhls_protect_mode'])) : 'off';
    $domains = isset($_POST['vfhls_protect_domains']) ? sanitize_textarea_field(wp_unslash($_POST['vfhls_protect_domains'])) : '';
    $encrypt = !empty($_POST['vfhls_protect_encrypt']);
    $country_mode = isset($_POST['vfhls_country_mode']) ? sanitize_key(wp_unslash($_POST['vfhls_country_mode'])) : 'off';
    $countries = isset($_POST['vfhls_countries']) ? sanitize_text_field(wp_unslash($_POST['vfhls_countries'])) : '';

    // The viewer watermark is a setting of this site only, so it is saved even if the server cannot be reached.
    $wm = isset($_POST['vfhls_watermark']) ? sanitize_key(wp_unslash($_POST['vfhls_watermark'])) : 'off';
    update_option('vfhls_watermark', array_key_exists($wm, vfhls_watermark_modes()) ? $wm : 'off');

    $result = 'error';
    $message = 'Could not reach the VideoFlowEngine server. Nothing was changed.';
    $response = wp_remote_post(vfhls_worker_url() . '/api/protection', array(
        'headers' => array('Content-Type' => 'application/json', 'X-API-Key' => vfhls_api_key()),
        'body'    => wp_json_encode(array('mode' => $mode, 'domains' => $domains, 'encrypt' => $encrypt, 'country_mode' => $country_mode, 'countries' => $countries)),
        'timeout' => 15,
    ));
    if (!is_wp_error($response)) {
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (wp_remote_retrieve_response_code($response) === 200 && !empty($data['success'])) {
            vfhls_store_protection($data);
            // Playback links handed out earlier stay valid, but forget them so the new rules apply to the next visitor.
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_vfhls\_pt\_%' OR option_name LIKE '\_transient\_timeout\_vfhls\_pt\_%'");
            $result = 'saved';
            $message = '';
        } elseif (is_array($data) && !empty($data['error'])) {
            $message = is_string($data['error']) && strpos($data['error'], '_') === false ? $data['error'] : (!empty($data['message']) ? $data['message'] : 'The server could not save these settings.');
        }
    }
    set_transient('vfhls_protect_msg_' . get_current_user_id(), $message, 60);
    wp_safe_redirect(add_query_arg('vfhls_protect', $result, admin_url('admin.php?page=vfhls-settings')) . '#vfhls-protection');
    exit;
}

function vfhls_render_protection_section() {
    if (empty(vfhls_api_key())) return;
    $state = vfhls_fetch_protection();
    $reachable = is_array($state);
    if (!$reachable) {
        $state = array(
            'mode'    => vfhls_protect_mode(),
            'domains' => array_filter(array_map('trim', explode("\n", (string) get_option('vfhls_protect_domains', '')))),
            'encrypt' => get_option('vfhls_protect_encrypt', '0') === '1',
            'country_mode' => get_option('vfhls_protect_country_mode', 'off'),
            'countries'    => array_filter(explode(' ', (string) get_option('vfhls_protect_countries', ''))),
        );
    }
    $site_host = wp_parse_url(home_url(), PHP_URL_HOST);
    $domains_text = implode("\n", $state['domains']);
    if ($domains_text === '' && $state['mode'] === 'off' && $site_host) {
        $domains_text = preg_replace('/^www\./i', '', $site_host);
    }
    $flag = isset($_GET['vfhls_protect']) ? sanitize_key(wp_unslash($_GET['vfhls_protect'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $msg = $flag === 'error' ? get_transient('vfhls_protect_msg_' . get_current_user_id()) : '';
    ?>
    <hr style="margin:24px 0;" />
    <h2 id="vfhls-protection" style="margin-bottom:6px;">Video protection</h2>
    <p style="max-width:640px;color:#50575e;margin-top:0;">
        Keep your videos from being played on other websites, and make copying them harder. It does not make copying impossible:
        anyone who can watch a video on screen can still record it. Off by default; videos play as they do today until you turn it on.
    </p>
    <?php if ($flag === 'saved') : ?>
        <div class="notice notice-success inline"><p>Protection settings saved. If you use a caching plugin, clear its cache so visitors get the new setting.</p></div>
    <?php elseif ($flag === 'error') : ?>
        <div class="notice notice-error inline"><p><?php echo esc_html($msg ?: 'The settings could not be saved.'); ?></p></div>
    <?php endif; ?>
    <?php if (!$reachable) : ?>
        <div class="notice notice-warning inline"><p>Could not reach the VideoFlowEngine server just now, so the values below may be out of date.</p></div>
    <?php endif; ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:640px;">
        <input type="hidden" name="action" value="vfhls_save_protection" />
        <?php wp_nonce_field('vfhls_save_protection'); ?>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="vfhls_protect_mode">Protection</label></th>
                <td>
                    <select name="vfhls_protect_mode" id="vfhls_protect_mode">
                        <option value="off" <?php selected($state['mode'], 'off'); ?>>Off</option>
                        <option value="log" <?php selected($state['mode'], 'log'); ?>>Test first: record what would be blocked, block nothing</option>
                        <option value="enforce" <?php selected($state['mode'], 'enforce'); ?>>On: only the sites below can play your videos</option>
                    </select>
                    <p class="description">Start with the test setting for a week or two, then switch to On.</p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="vfhls_protect_domains">Sites that may play your videos</label></th>
                <td>
                    <textarea name="vfhls_protect_domains" id="vfhls_protect_domains" rows="4" class="large-text code" placeholder="example.com"><?php echo esc_textarea($domains_text); ?></textarea>
                    <p class="description">One per line. <code>example.com</code> also allows <code>www.example.com</code> and its subdomains. Add every site and staging copy that shows your videos.</p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="vfhls_country_mode">Countries</label></th>
                <td>
                    <select name="vfhls_country_mode" id="vfhls_country_mode">
                        <option value="off" <?php selected($state['country_mode'] ?? 'off', 'off'); ?>>Everywhere</option>
                        <option value="allow" <?php selected($state['country_mode'] ?? 'off', 'allow'); ?>>Only these countries</option>
                        <option value="deny" <?php selected($state['country_mode'] ?? 'off', 'deny'); ?>>Everywhere except these countries</option>
                    </select>
                    <input type="text" name="vfhls_countries" id="vfhls_countries" class="regular-text code" placeholder="US, GB, DE" value="<?php echo esc_attr(implode(', ', (array) ($state['countries'] ?? array()))); ?>" />
                    <p class="description">Two-letter country codes (<code>US</code>, <code>GB</code>, <code>DE</code>...), separated by commas. The country comes from the viewer's internet address, so someone using a VPN can appear to be elsewhere, and a viewer whose country cannot be told is let through. Works together with Protection above: in the test setting it only records what would be blocked.</p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="vfhls_watermark">Viewer watermark</label></th>
                <td>
                    <select name="vfhls_watermark" id="vfhls_watermark">
                        <?php foreach (vfhls_watermark_modes() as $key => $label) : ?>
                            <option value="<?php echo esc_attr($key); ?>" <?php selected(vfhls_watermark_mode(), $key); ?>><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description">Shows the logged-in viewer's name, email or username as a faint moving label over the video, so a shared screen recording points back to them. Visitors who are not logged in see no label. On iPhone, the label is hidden when the viewer uses the phone's own fullscreen button.</p>
                </td>
            </tr>
            <tr>
                <th scope="row">Encrypted streaming</th>
                <td>
                    <label><input type="checkbox" name="vfhls_protect_encrypt" value="1" <?php checked($state['encrypt']); ?> /> Encrypt videos I upload from now on</label>
                    <p class="description">The video files are scrambled and the key is only given to viewers who hold a valid playback link. Videos you already uploaded stay as they are until you upload them again. Needs protection set to Test or On.</p>
                </td>
            </tr>
        </table>
        <?php submit_button('Save protection settings'); ?>
    </form>
    <?php
}

/**
 * Hand a visitor the address to play one video. Runs only after the site's own access rules
 * (Who can watch) say this visitor may watch it.
 */
add_action('wp_ajax_vfhls_play_token', 'vfhls_play_token');
add_action('wp_ajax_nopriv_vfhls_play_token', 'vfhls_play_token');

function vfhls_play_token() {
    nocache_headers();
    $video_id = isset($_GET['id']) ? intval($_GET['id']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $post = $video_id ? get_post($video_id) : null;
    if (!$post || $post->post_type !== 'vfhls_video') {
        wp_send_json_error('Invalid video ID.', 400);
    }
    if (!vfhls_user_can_view($video_id)) {
        wp_send_json_error('Not allowed.', 403);
    }
    $url = get_post_meta($video_id, 'vfhls_url', true);
    if (get_post_meta($video_id, 'vfhls_status', true) !== 'ready' || empty($url)) {
        wp_send_json_error('Not ready.', 409);
    }
    $mode = vfhls_protect_mode();
    if ($mode === 'off') {
        wp_send_json(array('protected' => false, 'url' => $url));
    }

    $cache_key = 'vfhls_pt_' . $video_id;
    $cached = get_transient($cache_key);
    if (is_string($cached) && $cached !== '') {
        wp_send_json(array('protected' => true, 'url' => $cached));
    }

    $remote_ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    $ip_key = 'vfhls_pt_ip_' . md5($remote_ip);
    $hits = (int) get_transient($ip_key);
    if ($hits > 60) {
        wp_send_json_error('Rate limited', 429);
    }
    set_transient($ip_key, $hits + 1, 60);

    $response = wp_remote_post(vfhls_worker_url() . '/api/video/' . $video_id . '/token', array(
        'headers' => array('X-API-Key' => vfhls_api_key()),
        'timeout' => 8,
    ));
    $data = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($data) || empty($data['success']) || empty($data['url'])) {
        // In test mode nothing is blocked, so the plain address still plays. When protection is fully on, it would not.
        if ($mode === 'log') {
            wp_send_json(array('protected' => false, 'url' => $url));
        }
        wp_send_json_error('Could not get a playback link.', 502);
    }
    $signed = esc_url_raw($data['url']);
    if (!empty($data['protected'])) {
        // Reuse one link for a while to spare the server, but well before it expires.
        $ttl = isset($data['expires_in']) ? max(60, min(3600, intval($data['expires_in']) - 900)) : 1800;
        set_transient($cache_key, $signed, $ttl);
    }
    wp_send_json(array('protected' => !empty($data['protected']), 'url' => $signed));
}
