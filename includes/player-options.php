<?php
defined('ABSPATH') || exit;

/**
 * Player options:
 *  - per video: captions (WebVTT files from the Media Library) and chapters
 *  - for the whole site: accent colour, logo on the video, resume playback
 *  - lesson completion: a JavaScript event plus a WordPress action other plugins can listen for
 * Everything is stored on this site; nothing is sent to the VideoFlowEngine server.
 */

/* ---------- Parsing and cleaning ---------- */

/** "1:02:30 Part 2" lines -> array of array('t' => seconds, 'title' => text), sorted, at most 50. */
function vfhls_parse_chapters($text) {
    $chapters = array();
    foreach (preg_split('/\R/', (string) $text) as $line) {
        $line = trim($line);
        if ($line === '' || !preg_match('/^(?:(\d{1,2}):)?(\d{1,3}):(\d{2})\s+(.+)$/u', $line, $m)) continue;
        $seconds = ((int) $m[1]) * 3600 + ((int) $m[2]) * 60 + (int) $m[3];
        $title = trim(wp_strip_all_tags($m[4]));
        if ($title === '') continue;
        $title = function_exists('mb_substr') ? mb_substr($title, 0, 80) : substr($title, 0, 80);
        $chapters[] = array('t' => $seconds, 'title' => $title);
        if (count($chapters) >= 50) break;
    }
    usort($chapters, function ($a, $b) { return $a['t'] <=> $b['t']; });
    return $chapters;
}

function vfhls_format_time($seconds) {
    $seconds = max(0, (int) $seconds);
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);
    $s = $seconds % 60;
    return $h ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%d:%02d', $m, $s);
}

function vfhls_chapters_to_text($chapters) {
    $lines = array();
    foreach ((array) $chapters as $c) {
        if (isset($c['t'], $c['title'])) $lines[] = vfhls_format_time($c['t']) . ' ' . $c['title'];
    }
    return implode("\n", $lines);
}

/**
 * Caption rows from the form -> clean list. A caption file must be a .vtt file on this site, because a
 * browser only loads subtitles from another address if that address allows it.
 */
function vfhls_clean_captions($rows) {
    $clean = array();
    $site_host = wp_parse_url(home_url(), PHP_URL_HOST);
    foreach ((array) $rows as $row) {
        if (!is_array($row)) continue;
        $url = isset($row['url']) ? esc_url_raw(trim((string) $row['url']), array('http', 'https')) : '';
        $lang = isset($row['lang']) ? trim((string) $row['lang']) : '';
        $label = isset($row['label']) ? trim(wp_strip_all_tags((string) $row['label'])) : '';
        if ($url === '') continue;
        if (wp_parse_url($url, PHP_URL_HOST) !== $site_host) continue;
        if (!preg_match('/\.vtt(\?.*)?$/i', $url)) continue;
        if (!preg_match('/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})?$/', $lang)) $lang = 'en';
        if ($label === '') $label = strtoupper($lang);
        $label = function_exists('mb_substr') ? mb_substr($label, 0, 40) : substr($label, 0, 40);
        $clean[] = array('label' => $label, 'lang' => $lang, 'url' => $url);
        if (count($clean) >= 6) break;
    }
    return $clean;
}

/** What the player needs for one video. */
function vfhls_video_player_data($video_id) {
    $captions = get_post_meta($video_id, 'vfhls_captions', true);
    $chapters = get_post_meta($video_id, 'vfhls_chapters', true);
    return array(
        'captions' => is_array($captions) ? array_values($captions) : array(),
        'chapters' => is_array($chapters) ? array_values($chapters) : array(),
    );
}

/* ---------- Site-wide player settings ---------- */

function vfhls_logo_positions() {
    return array('top-left' => 'Top left', 'top-right' => 'Top right', 'bottom-left' => 'Bottom left', 'bottom-right' => 'Bottom right');
}

function vfhls_player_settings() {
    $accent = sanitize_hex_color((string) get_option('vfhls_accent', ''));
    $pos = get_option('vfhls_logo_pos', 'top-right');
    $opacity = (int) get_option('vfhls_logo_opacity', 80);
    return array(
        'accent'  => $accent ? $accent : '#2271b1',
        'logo'    => esc_url_raw((string) get_option('vfhls_logo_url', ''), array('http', 'https')),
        'logoPos' => array_key_exists($pos, vfhls_logo_positions()) ? $pos : 'top-right',
        'logoOpacity' => max(20, min(100, $opacity)),
        'resume'  => get_option('vfhls_resume', '0') === '1',
    );
}

add_action('admin_post_vfhls_save_player_settings', function () {
    if (!current_user_can('manage_options')) wp_die('Unauthorized', 403);
    check_admin_referer('vfhls_save_player_settings');
    $accent = isset($_POST['vfhls_accent']) ? sanitize_hex_color(wp_unslash($_POST['vfhls_accent'])) : '';
    update_option('vfhls_accent', $accent ? $accent : '');
    $logo = isset($_POST['vfhls_logo_url']) ? esc_url_raw(wp_unslash($_POST['vfhls_logo_url']), array('http', 'https')) : '';
    update_option('vfhls_logo_url', $logo);
    $pos = isset($_POST['vfhls_logo_pos']) ? sanitize_key(wp_unslash($_POST['vfhls_logo_pos'])) : 'top-right';
    update_option('vfhls_logo_pos', array_key_exists($pos, vfhls_logo_positions()) ? $pos : 'top-right');
    $opacity = isset($_POST['vfhls_logo_opacity']) ? (int) $_POST['vfhls_logo_opacity'] : 80;
    update_option('vfhls_logo_opacity', max(20, min(100, $opacity)));
    update_option('vfhls_resume', !empty($_POST['vfhls_resume']) ? '1' : '0');
    wp_safe_redirect(add_query_arg('vfhls_player', 'saved', admin_url('admin.php?page=vfhls-player')));
    exit;
});

function vfhls_render_player_settings_section() {
    $s = vfhls_player_settings();
    ?>
    <?php if (isset($_GET['vfhls_player']) && $_GET['vfhls_player'] === 'saved') : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
        <div class="notice notice-success is-dismissible"><p>Player settings saved.</p></div>
    <?php endif; ?>
    <p style="max-width:640px;">Small touches that apply to every video on this site. The control bar itself keeps your browser's own look. Captions and chapters are set per video: use the <a href="<?php echo esc_url(admin_url('admin.php?page=vfhls')); ?>">Options</a> button in your video list.</p>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:640px;">
        <input type="hidden" name="action" value="vfhls_save_player_settings" />
        <?php wp_nonce_field('vfhls_save_player_settings'); ?>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="vfhls_accent">Accent color</label></th>
                <td>
                    <input type="color" name="vfhls_accent" id="vfhls_accent" value="<?php echo esc_attr($s['accent']); ?>" />
                    <p class="description">Used for the chapter list and the buttons we add around the video.</p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="vfhls_logo_url">Logo on the video</label></th>
                <td>
                    <input type="url" name="vfhls_logo_url" id="vfhls_logo_url" class="regular-text" value="<?php echo esc_attr($s['logo']); ?>" placeholder="https://" />
                    <button type="button" class="button" data-vfhls-pick="#vfhls_logo_url" data-vfhls-type="image">Choose image</button>
                    <p class="description">A small PNG or SVG with a transparent background works best. Leave empty for no logo.</p>
                    <p>
                        <select name="vfhls_logo_pos" aria-label="Logo position">
                            <?php foreach (vfhls_logo_positions() as $key => $label) : ?>
                                <option value="<?php echo esc_attr($key); ?>" <?php selected($s['logoPos'], $key); ?>><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label>Opacity <input type="number" name="vfhls_logo_opacity" min="20" max="100" step="5" value="<?php echo esc_attr($s['logoOpacity']); ?>" style="width:70px;" /> %</label>
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">Resume playback</th>
                <td>
                    <label><input type="checkbox" name="vfhls_resume" value="1" <?php checked($s['resume']); ?> /> Continue from where the viewer stopped (in the same browser)</label>
                    <p class="description">Off by default. When on, a returning viewer sees "Resumed at 12:30" with a Start over button.</p>
                </td>
            </tr>
        </table>
        <?php submit_button('Save player settings'); ?>
    </form>
    <?php
}

// Priority 20: this file loads before upload.php, which creates the parent 'vfhls' menu at priority 10.
// Registering earlier made WordPress build a broken link (wp-admin/vfhls-player).
add_action('admin_menu', function () {
    add_submenu_page('vfhls', 'Player setup', 'Player setup', 'manage_options', 'vfhls-player', 'vfhls_player_page', 50);
}, 20);

function vfhls_player_page() {
    if (!current_user_can('manage_options')) wp_die('Unauthorized', 403);
    echo '<div class="wrap"><h1>Player setup</h1>';
    vfhls_render_player_settings_section();
    echo '</div>';
}

/* ---------- Per-video options page (captions and chapters) ---------- */

add_action('admin_menu', function () {
    // Hidden page (no menu entry): reached from the "Options" button in the video list.
    add_submenu_page('options.php', 'Video options', 'Video options', 'manage_options', 'vfhls-video', 'vfhls_video_options_page');
});

add_action('admin_enqueue_scripts', function ($hook) {
    if (!in_array($hook, array('admin_page_vfhls-video', 'videoflowengine_page_vfhls-player'), true)) return;
    wp_enqueue_media();
    $base = plugin_dir_url(dirname(__FILE__));
    wp_enqueue_script('vfhls-admin-player-options', $base . 'assets/js/admin-player-options.js', array(), VFHLS_VERSION, true);
    if ($hook === 'admin_page_vfhls-video') {
        wp_enqueue_style('vfhls-admin', $base . 'assets/css/admin.css', array(), VFHLS_VERSION);
        wp_localize_script('vfhls-admin-player-options', 'VFHLS_VIDEO_ACCESS', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('vfhls_upload_nonce'),
        ));
        wp_enqueue_script('vfhls-admin-video-analytics', $base . 'assets/js/admin-video-analytics.js', array(), VFHLS_VERSION, true);
        wp_localize_script('vfhls-admin-video-analytics', 'VFHLS_VIDEO_ANALYTICS', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('vfhls_upload_nonce'),
        ));
    }
});

add_action('admin_post_vfhls_save_video_options', function () {
    if (!current_user_can('manage_options')) wp_die('Unauthorized', 403);
    $id = isset($_POST['video_id']) ? (int) $_POST['video_id'] : 0;
    check_admin_referer('vfhls_save_video_options_' . $id);
    $post = $id ? get_post($id) : null;
    if (!$post || $post->post_type !== 'vfhls_video') wp_die('Invalid video.', 400);

    $rows = isset($_POST['vfhls_cap']) && is_array($_POST['vfhls_cap']) ? wp_unslash($_POST['vfhls_cap']) : array();
    $captions = vfhls_clean_captions($rows);
    $given = 0;
    foreach ($rows as $r) { if (is_array($r) && !empty($r['url'])) $given++; }
    $chapters = vfhls_parse_chapters(isset($_POST['vfhls_chapters']) ? wp_unslash($_POST['vfhls_chapters']) : '');

    update_post_meta($id, 'vfhls_captions', $captions);
    update_post_meta($id, 'vfhls_chapters', $chapters);
    $skipped = $given - count($captions);
    wp_safe_redirect(add_query_arg(array('page' => 'vfhls-video', 'id' => $id, 'saved' => 1, 'skipped' => max(0, $skipped)), admin_url('admin.php')));
    exit;
});

function vfhls_video_options_page() {
    if (!current_user_can('manage_options')) wp_die('Unauthorized', 403);
    $id = isset($_GET['id']) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $post = $id ? get_post($id) : null;
    if (!$post || $post->post_type !== 'vfhls_video') {
        echo '<div class="wrap"><h1>Video options</h1><p>Video not found.</p></div>';
        return;
    }
    $data = vfhls_video_player_data($id);
    $rows = $data['captions'];
    while (count($rows) < 3) $rows[] = array('label' => '', 'lang' => '', 'url' => '');
    ?>
    <div class="wrap">
        <h1>Video: <?php echo esc_html($post->post_title); ?></h1>
        <p><a href="<?php echo esc_url(admin_url('admin.php?page=vfhls')); ?>">&larr; Back to your videos</a></p>
        <?php
        $tab = isset($_GET['tab']) && $_GET['tab'] === 'analytics' ? 'analytics' : 'manage'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page_url = admin_url('admin.php?page=vfhls-video&id=' . $id);
        ?>
        <nav class="nav-tab-wrapper" style="max-width:820px;margin-bottom:14px;">
            <a href="<?php echo esc_url($page_url); ?>" class="nav-tab<?php echo $tab === 'manage' ? ' nav-tab-active' : ''; ?>">Manage</a>
            <a href="<?php echo esc_url($page_url . '&tab=analytics'); ?>" class="nav-tab<?php echo $tab === 'analytics' ? ' nav-tab-active' : ''; ?>">Analytics</a>
        </nav>
        <?php if (isset($_GET['saved'])) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
            <div class="notice notice-success is-dismissible"><p>Saved.</p></div>
            <?php if (!empty($_GET['skipped'])) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                <div class="notice notice-warning"><p><?php echo esc_html((int) $_GET['skipped']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?> caption file(s) were not saved. Each must be a <code>.vtt</code> file in this site's Media Library.</p></div>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($tab === 'analytics') : ?>
            <?php vfhls_render_video_analytics($id); ?>
        <?php else : ?>
        <?php
        $shortcode = '[vfhls_player id="' . $id . '"]';
        $hls_url = get_post_meta($id, 'vfhls_url', true);
        $ready = get_post_meta($id, 'vfhls_status', true) === 'ready' && $hls_url;
        $delete_url = wp_nonce_url(admin_url('admin.php?page=vfhls&delete_video=' . $id), 'vfhls_delete_' . $id, 'vfhls_delete_nonce');
        ?>
        <div style="max-width:820px;background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:14px 16px;margin:12px 0 18px;">
            <p style="margin:0 0 8px;"><strong>Add to a page or lesson</strong></p>
            <p style="margin:0 0 12px;display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
                <code style="background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px;padding:6px 10px;font-size:13px;"><?php echo esc_html($shortcode); ?></code>
                <button type="button" class="button" data-vfhls-copy="<?php echo esc_attr($shortcode); ?>">Copy shortcode</button>
                <?php if ($ready) : ?>
                    <button type="button" class="button" data-vfhls-copy="<?php echo esc_attr($hls_url); ?>" title="Raw stream address. Anyone with it can watch.">Copy URL</button>
                <?php endif; ?>
            </p>
            <p style="margin:0 0 8px;"><strong>Show it on another site</strong> (Wix, Squarespace, any web page)</p>
            <?php $embed = vfhls_embed_code($id); $is_open = vfhls_get_video_access($id) === 'everyone'; ?>
            <p style="margin:0 0 6px;display:flex;flex-wrap:wrap;gap:8px;align-items:flex-start;">
                <code style="background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px;padding:6px 10px;font-size:12px;word-break:break-all;flex:1 1 360px;"><?php echo esc_html($embed); ?></code>
                <button type="button" class="button" data-vfhls-copy="<?php echo esc_attr($embed); ?>">Copy embed code</button>
            </p>
            <p class="description" style="margin:0 0 14px;max-width:700px;">
                <?php if ($is_open) : ?>
                    Paste it into the other site's HTML or "embed" block. In WordPress, use a <strong>Custom HTML</strong> block (not the Embed block). The player is served by this WordPress site, so keep it running. Options go on the address: <code>&amp;autoplay=1&amp;muted=1&amp;loop=1&amp;start=90&amp;end=300</code>.
                <?php else : ?>
                    <strong>Only videos set to "Everyone" can play on another site.</strong> Visitors' logins and passwords do not carry into another site's frame, so this video would show "This video is private" there. Change "Who can watch" to Everyone to use the code, or use the shortcode on this site.
                <?php endif; ?>
            </p>
            <p style="margin:0;"><a href="<?php echo esc_url($delete_url); ?>" class="button" style="color:#b32d2e;border-color:#b32d2e;" data-vfhls-confirm="Delete this video and its files? This cannot be undone.">Delete video</a></p>
        </div>
        <?php $current_access = vfhls_get_video_access($id); $has_password = get_post_meta($id, 'vfhls_password_hash', true) !== ''; ?>
        <div id="vfhls-access-box" data-video-id="<?php echo esc_attr($id); ?>" style="max-width:820px;background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:14px 16px;margin:0 0 18px;">
            <p style="margin:0 0 8px;"><strong>Who can watch</strong></p>
            <p style="margin:0 0 8px;display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
                <select id="vfhls-access-select" aria-label="Who can watch">
                    <?php foreach (vfhls_access_options() as $value => $text) : ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php selected($current_access, $value); ?>><?php echo esc_html($text); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" class="button button-primary" id="vfhls-access-save">Save</button>
                <span id="vfhls-access-msg" aria-live="polite" style="font-size:13px;color:#50575e;"></span>
            </p>
            <p id="vfhls-access-password-row" style="margin:0 0 4px;<?php echo $current_access === 'password' ? '' : 'display:none;'; ?>">
                <label for="vfhls-access-password"><strong>Password</strong></label><br />
                <input type="text" id="vfhls-access-password" autocomplete="off" class="regular-text" placeholder="<?php echo $has_password ? 'Leave empty to keep the current password' : 'At least 4 characters'; ?>" />
            </p>
            <p class="description" style="margin:0;">Changing the password signs out everyone who had unlocked this video.</p>
        </div>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:820px;">
            <input type="hidden" name="action" value="vfhls_save_video_options" />
            <input type="hidden" name="video_id" value="<?php echo esc_attr($id); ?>" />
            <?php wp_nonce_field('vfhls_save_video_options_' . $id); ?>

            <h2>Captions and subtitles</h2>
            <p>Upload a <code>.vtt</code> file for each language to your Media Library, then choose it here. Viewers get a CC button in the player. Up to 6 languages.</p>
            <table class="widefat striped" style="max-width:820px;">
                <thead><tr><th>Name shown to viewers</th><th style="width:90px;">Language code</th><th>Caption file (.vtt)</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $i => $r) : ?>
                    <tr>
                        <td><input type="text" name="vfhls_cap[<?php echo (int) $i; ?>][label]" value="<?php echo esc_attr($r['label']); ?>" placeholder="English" class="regular-text" style="width:100%;" /></td>
                        <td><input type="text" name="vfhls_cap[<?php echo (int) $i; ?>][lang]" value="<?php echo esc_attr($r['lang']); ?>" placeholder="en" style="width:70px;" /></td>
                        <td>
                            <input type="url" id="vfhls_cap_url_<?php echo (int) $i; ?>" name="vfhls_cap[<?php echo (int) $i; ?>][url]" value="<?php echo esc_attr($r['url']); ?>" placeholder="https://" style="width:68%;" />
                            <button type="button" class="button" data-vfhls-pick="#vfhls_cap_url_<?php echo (int) $i; ?>" data-vfhls-type="text">Choose file</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="description">Use a two-letter code such as <code>en</code>, <code>es</code> or <code>fr</code>. If the Media Library refuses a .vtt file, your host or a security plugin is blocking that file type.</p>

            <h2 style="margin-top:28px;">Chapters</h2>
            <p>One per line: the time, then the title. Viewers see a clickable list under the video.</p>
            <textarea name="vfhls_chapters" rows="8" class="large-text code" placeholder="0:00 Welcome&#10;2:15 Setting up&#10;10:40 Your first lesson"><?php echo esc_textarea(vfhls_chapters_to_text($data['chapters'])); ?></textarea>
            <p class="description">Times use minutes and seconds (<code>2:15</code>) or hours too (<code>1:02:30</code>).</p>

            <?php submit_button('Save'); ?>
        </form>
        <?php endif; ?>
    </div>
    <?php
}

/** Analytics box on a video's own page; filled by admin-video-analytics.js from the vfhls_analytics_video request. */
function vfhls_render_video_analytics($id) {
    $collecting = get_option('vfhls_analytics_enabled', '0') === '1';
    ?>
    <div id="vfhls-va" class="vfhls-card" data-video-id="<?php echo (int) $id; ?>" style="max-width:820px;box-sizing:border-box;">
        <?php if (!$collecting) : ?>
            <p style="background:#fff8e1;border-left:4px solid #dba617;padding:8px 12px;">Visitor analytics is off, so new plays are not being counted. <a href="<?php echo esc_url(admin_url('admin.php?page=vfhls-settings#vfhls-analytics-toggle')); ?>">Turn it on in Settings</a>.</p>
        <?php endif; ?>
        <p data-va="message">Loading analytics...</p>
        <div data-va="body" style="display:none;">
            <div class="vfhls-stats-grid" style="grid-template-columns:repeat(4,1fr);">
                <div class="vfhls-stat-card"><div class="number" data-va="plays">0</div><div class="label">Plays</div></div>
                <div class="vfhls-stat-card"><div class="number" data-va="avg">0s</div><div class="label">Average watch time</div></div>
                <div class="vfhls-stat-card"><div class="number" data-va="total">0s</div><div class="label">Total watch time</div></div>
                <div class="vfhls-stat-card"><div class="number" data-va="max">0s</div><div class="label">Longest watch</div></div>
            </div>
            <h3>Plays per day (last 30 days)</h3>
            <div data-va="daily" style="display:flex;align-items:flex-end;gap:3px;height:90px;border-bottom:1px solid #dcdcde;"></div>
            <h3>How far viewers get</h3>
            <div data-va="reach"></div>
            <h3>Quality watched</h3>
            <div data-va="quality"></div>
            <p class="description">Estimates based on player events sent every 30 seconds, so short plays are approximate.</p>
        </div>
    </div>
    <?php
}

/* ---------- Lesson completion ---------- */

/**
 * The player calls this once when a logged-in viewer has watched (almost) to the end. It records it and
 * runs `do_action('vfhls_video_completed', $user_id, $video_id)` so a membership or LMS integration can
 * mark the lesson complete. Only a viewer who is allowed to watch the video can record anything.
 */
add_action('wp_ajax_vfhls_video_complete', 'vfhls_ajax_video_complete');
add_action('wp_ajax_nopriv_vfhls_video_complete', 'vfhls_ajax_video_complete');

function vfhls_ajax_video_complete() {
    $video_id = isset($_POST['video_id']) ? (int) $_POST['video_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
    $post = $video_id ? get_post($video_id) : null;
    if (!$post || $post->post_type !== 'vfhls_video' || !is_user_logged_in() || !vfhls_user_can_view($video_id)) {
        wp_send_json(array('success' => false));
    }
    $user_id = get_current_user_id();
    $first = !vfhls_user_completed($user_id, $video_id);
    update_user_meta($user_id, 'vfhls_completed_' . $video_id, time());
    do_action('vfhls_video_completed', $user_id, $video_id, $first);
    wp_send_json(array('success' => true, 'first' => $first));
}

function vfhls_user_completed($user_id, $video_id) {
    return (int) get_user_meta($user_id, 'vfhls_completed_' . (int) $video_id, true) > 0;
}
