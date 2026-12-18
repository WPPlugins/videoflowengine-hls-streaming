=== VideoFlowEngine HLS Streaming ===
Contributors: videoflowengine
Tags: video-hosting, video-player, video-analytics, learndash, hls
Requires at least: 5.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Vimeo alternative for WordPress and Tutor LMS: upload, encode to adaptive HLS and stream from a CDN. Pay per minute encoded; playback is free.

== Description ==

**Managed video hosting for WordPress: upload, encode to adaptive HLS and stream from a CDN.**

VideoFlowEngine is a managed video hosting service with a WordPress plugin. Upload a video from your dashboard; our servers encode it to adaptive HLS (360p to 1080p) and stream it from Cloudflare's CDN, so your own hosting doesn't carry the bandwidth. Built for course creators, membership sites and agencies, and for anyone replacing Vimeo or YouTube embeds. Every install includes 30 free encoding minutes, no credit card. After that, one-time credit packs: $9 for 300 minutes, $19 for 700, $49 for 2,000. Credits never expire, and playback is free (no per-view fees).

Upload from the WordPress dashboard. Videos auto-encode to adaptive HLS (360p / 720p / 1080p) and stream instantly via Cloudflare CDN. Drop into any page, post, or LMS lesson with `[vfhls_player id="123"]` (in the block editor, use the Shortcode block). Five minutes from install to live HLS stream.

🎯 **Built for:**

* **Course creators** on Tutor LMS, LifterLMS, Sensei LMS, LearnPress and other LMS plugins that accept shortcodes — replace Vimeo without rebuilding your lessons
* **Membership sites** that don't want YouTube recommendations pulling members away mid-lesson
* **Agencies** managing video for multiple client sites from a single WordPress dashboard
* **SaaS / marketing sites** that need a clean, branded, ad-free video player

🚀 **WordPress video hosting that actually works:**

* Upload videos directly from the WordPress dashboard
* Automatic multi-resolution HLS encoding — 360p, 720p, 1080p adaptive
* Fast global delivery via Cloudflare CDN — adaptive streaming instead of one large MP4 file
* Drop into any page, post, or LMS lesson with a shortcode
* Works with ACF fields and themes — a `<video>` tag pointing to your VideoFlowEngine stream URL is detected and streamed via HLS
* Built-in analytics: views, watch time, drop-off — right inside WordPress admin
* A branded player: your logo and accent color on the video, with no VideoFlowEngine branding, included for everyone
* No ads, no "watch on Vimeo" recommendations

🔥 **Features**

* Direct-to-cloud uploads (no server transcoding, no PHP upload size limits)
* Adaptive HLS streaming — quality switches automatically based on the viewer's connection
* `[vfhls_player id="123"]` shortcode for single videos
* `[vfhls_gallery columns="3"]` shortcode for video grids
* Works in the block editor through the built-in Shortcode block, and in the classic editor
* Drag & drop upload with real-time encoding progress
* Built-in analytics dashboard — views, watch time, drop-off, device breakdown
* Who can watch — limit each video to logged-in users, a WordPress user role, a password, or (with Paid Memberships Pro) a membership level
* Import from a link: paste a direct link to a video file, or pick one from your Media Library, instead of uploading it from your computer
* Shortcode options: `autoplay`, `muted`, `loop`, `start` and `end`
* Show a video on a site that is not WordPress with a copy-and-paste embed code
* Player events for developers, so a page can react to play, pause and finish
* Captions and subtitles: add a .vtt file per language and viewers get a CC button
* Chapters: a clickable list of times and titles under the video
* Resume playback (optional): returning viewers continue where they stopped
* Player settings: your logo and an accent color
* Viewer watermark (optional): show the logged-in viewer's name, email or username as a faint moving label over the video
* A page for each video: shortcode, captions, chapters and delete on one tab, and that video's own analytics on another
* Lesson completion: LearnPress lessons are marked complete when a logged-in viewer plays the video to the end, and other LMS or membership plugins can listen for the same moment
* Optional video protection — play videos through expiring links, list the sites allowed to play them, and allow or block viewers by country, with encrypted streaming for new videos
* 30 free encoding minutes on every install — no credit card required

🔒 **Choose who can watch each video**

Offer free preview lessons and keep the rest for paying students. Set "Who can watch" on any video:

* **Everyone** (the default)
* **Logged-in users**
* **A user role** — for example a "Pro Student" role. Tested with the Members plugin; membership plugins that give paying members a WordPress role should work the same way.
* **Any member, or one membership level** — shown when Paid Memberships Pro is active. Tested with Paid Memberships Pro 3.2.2: a member can watch while their level matches, and loses access as soon as the membership is cancelled or expires.

Visitors without access see a locked message instead of the player. This controls who your site shows the video to; it is not DRM or piracy protection.

🛡️ **Optional video protection (off by default)**

Under VideoFlowEngine → Settings → Video protection you can make your videos harder to copy:

* **Domain protection** — list the sites allowed to play your videos. Your pages receive short-lived signed links, and other sites are refused.
* **Test first mode** — records what would be blocked without blocking anything, so you can check your pages before switching it on.
* **Encrypted streaming** — newly uploaded videos are encrypted (AES-128 HLS). Videos uploaded before you turn it on stay as they are.

This makes copying harder, not impossible. It is not DRM: a person who can watch a video can still record the screen or find a way to copy it. Turn it on for your own domain, test your lessons, then keep it on.

🎬 **Hero & Background Video — Fast Start**

Homepage hero videos, course intros, and background loops should start *quickly* — no buffer wheel, no long wait for the first frame. Add the `hero` attribute to the shortcode and the player starts at the lowest quality, then steps up automatically as your visitor's bandwidth is confirmed, instead of forcing the highest quality first.

Use `[vfhls_player id="123" hero]` to embed it.

* **Fast start** — begins at low quality and upgrades itself, even on slow mobile connections
* **Adaptive HLS** — no full-file pre-download before playback starts
* **Muted autoplay** handled for browser autoplay policies
* **Automatic thumbnail** used as the poster frame

Perfect for: homepage hero sections, course intro lessons, sales-page videos, product demo reels.

🎓 **Works with your LMS:**

Upload and manage your lesson videos from the WordPress dashboard, then add the shortcode to any LMS lesson editor that accepts WordPress shortcodes. In **Tutor LMS**, set the lesson video source to Shortcode and paste your video's shortcode. It also works with **LearnDash**, **LifterLMS**, **Sensei LMS**, **LearnPress** and similar plugins.

Free starter courses with a live demo you can try in your browser: Tutor LMS, LifterLMS, Sensei LMS and LearnPress. See https://videoflowengine.com/course-starter

Step-by-step guides for each LMS are on https://videoflowengine.com

❓ **Why VideoFlowEngine instead of Vimeo?**

If you host videos on Vimeo today and want a Vimeo alternative that lives inside WordPress, you can host the same videos here without a monthly video plan. Download your files from Vimeo, upload them once, and swap each embed for a shortcode. There is a step-by-step guide at https://videoflowengine.com/migrate-from-vimeo-to-wordpress

* **No per-view charges** — pay once per minute encoded; playback is free and never metered
* **No ads or platform branding** — your player, your domain, your look
* **No YouTube-style recommendations** pulling viewers out of your paid course
* **Analytics inside WordPress** — views, watch time, drop-off without a separate dashboard
* **Your videos stay off public video platforms** — no VideoFlowEngine directory or recommendations. By default stream links are not secret: use "Who can watch" to control who your site shows a video to, and the optional video protection to make copying harder (this is not DRM)

🔐 **Security & Privacy**

* WordPress capability checks on every admin action
* Pre-signed upload URLs — video files never publicly exposed during upload
* No data leaves your site until the admin explicitly clicks "Connect"
* Visitor analytics are opt-in — disabled by default, toggled from Settings
* Viewer IP used only for 1-hour view deduplication, not stored long-term

**How it works:**

1. Install and activate the plugin
2. Go to VideoFlowEngine → Settings → click **Connect to VideoFlowEngine** (the Connect box says which data is sent before you click)
3. Upload from the VideoFlowEngine menu — drag & drop, then wait a few minutes for HLS encoding
4. Paste `[vfhls_player id="123"]` into any page, post, or LMS lesson (in the block editor, add a Shortcode block)

== Installation ==

1. Upload the `videoflowengine-hls-streaming` folder to `/wp-content/plugins/`, or install directly via the WordPress plugin directory
2. Activate through the **Plugins** screen in WordPress
3. Go to **VideoFlowEngine → Settings** and click **Connect to VideoFlowEngine** (the Connect box says which data is sent before you click)
4. Upload your first video from the **VideoFlowEngine** menu

== Frequently Asked Questions ==

= Can I host videos on my WordPress site? =

You can upload them to the media library, but large video files use your hosting's bandwidth and slow pages down. A video host stores and streams them instead. VideoFlowEngine does that from inside WordPress: upload in the dashboard, and it encodes and streams your video through a shortcode.

= Is VideoFlowEngine free? =

Yes. Every install includes 30 free encoding minutes — no credit card required. That covers around 30 minutes of finished video. When you need more, buy a one-time credit pack from your VideoFlowEngine account (the Buy minutes link in the plugin's Settings opens it): Starter (300 min), Standard (700 min), or Large (2,000 min). Credits never expire. Every account gets full HD 1080p encoding, no watermark, and the full analytics suite.

= Can I limit a video to logged-in users or paying members? =

Yes. On the VideoFlowEngine screen, set "Who can watch" for each video: Everyone, Logged-in users, or a WordPress user role. Roles work with membership plugins that give paying members a role, or you can change a user's role by hand. With Paid Memberships Pro active you can also choose Any member or a specific level. To create a new role such as "Pro Student", use a free role plugin such as Members. Give students their own role rather than Contributor, Author or Editor, which can also edit content. Visitors without access see a locked message instead of the player. This controls who your site gives the video to. It is not DRM or piracy protection: someone who is allowed to watch can still copy the video. The optional video protection under Settings makes that harder, not impossible.

= How do I add captions or chapters? =

Go to VideoFlowEngine, click Options next to a video, choose a .vtt caption file for each language from your Media Library, and write chapters one per line, such as "2:15 Setting up". Save, and the player shows a CC button and a chapter list.

= Can I show a video on a site that is not WordPress? =

Yes. Open the video's page in VideoFlowEngine and copy the embed code from "Show it on another site", then paste it into the other site's HTML or embed block. To use the code on a WordPress site, add a Custom HTML block (not the Embed block, which only takes a plain link) and paste it there. On a site that has the plugin, the shortcode is simpler. The player is still served by your WordPress site, so keep it running. Only videos set to "Everyone" can play on another site; visitors' logins and passwords do not carry into another site's frame.

= Can my membership or LMS plugin mark a lesson complete when the video ends? =

The plugin tells your site when a logged-in viewer has played through a video: it runs the `vfhls_video_completed` action with the user ID and video ID, and the page gets a `vfhls:complete` event. LearnPress lessons are marked complete automatically when the viewer finishes the video (you can turn this off with the `vfhls_auto_complete_lesson` filter). For other LMS and membership plugins, a developer or an add-on can use the action or the event to mark the lesson done; ready-made buttons for those are not included.

= Can I stop other sites from playing my videos? =

Yes, with the optional video protection under VideoFlowEngine → Settings. List the sites allowed to play your videos and choose "Test first" to see what would be blocked, or "On" to enforce it. Encrypted streaming can also be turned on for newly uploaded videos. This makes copying harder, not impossible, and it is not DRM.

= Will video protection break my player? =

It is off by default. Use "Test first" for a week or two and check that your lessons still play, including on iPhone and Android, before you switch it on. If anything goes wrong, set it back to Off and playback returns to normal straight away.

= What happens when I run out of credits? =

New uploads pause until you buy another pack. Videos you have already encoded keep playing, and playback never uses credits. Credits never expire.

= Is this a real Vimeo replacement for WordPress? =

Yes. VideoFlowEngine covers the full Vimeo workflow — upload, encode, embed, analytics — with managed cloud hosting and WordPress-native embeds. There are no per-view fees and no external player branding. To switch: download your source files from Vimeo (Settings → Distribution → Video File Download), re-upload to VideoFlowEngine, and swap the embed code. Most sites migrate in under an hour.

= Will this work with LearnDash, Tutor LMS, LifterLMS, Sensei LMS, or LearnPress? =

Yes. Add `[vfhls_player id="123"]` to a lesson (in the block editor, add a Shortcode block). In Tutor LMS, set the lesson's video source to Shortcode and paste it there. The same shortcode works in LearnDash, LifterLMS, Sensei LMS, LearnPress and other LMS plugins that accept WordPress shortcodes. Free starter courses for Tutor LMS, LifterLMS, Sensei LMS and LearnPress are at https://videoflowengine.com/course-starter, and LMS-specific guides are at https://videoflowengine.com

= What is HLS streaming and why does it matter? =

HLS (HTTP Live Streaming) is an adaptive streaming protocol widely used for web video. Instead of downloading the entire video file before playback starts, HLS sends short segments and adjusts quality in real time based on the viewer's connection speed. The result: videos that start instantly and play without buffering on slow mobile connections — and no page-load penalty from a large MP4 file being fetched before a single frame plays.

= How is VideoFlowEngine different from Vimeo? =

The core difference is pricing model. Vimeo charges a monthly subscription — and the bill grows as your audience grows. VideoFlowEngine uses one-time credit packs: pay for encoding minutes once, they never expire, and there are no recurring charges or per-view fees. Beyond pricing: video is hosted under your domain (not Vimeo's), there are no ads or "watch on Vimeo" prompts, and analytics live inside WordPress admin rather than a separate Vimeo dashboard.

= Do I need to set up Cloudflare R2 or any CDN myself? =

No. VideoFlowEngine provides the storage, encoding servers, and Cloudflare CDN delivery as part of the managed service. There is nothing to configure. Install, connect, upload.

= Can I migrate existing videos from Vimeo or YouTube? =

Yes, by re-uploading. Download your source files from Vimeo (Settings → Distribution → Video File Download) or YouTube, then drag and drop them into VideoFlowEngine. Direct import from Vimeo/YouTube is not built in, but the upload-and-encode flow is the same as any new video. For bulk migrations, the migration guide on our website walks through the full process.

= Do I need an API key? =

No. You never copy or paste a key. After activation, click **Connect to VideoFlowEngine** in the Settings screen, sign in, and the plugin receives its key automatically.

= Do I need an account? =

Yes, a free one. Clicking Connect opens the VideoFlowEngine sign-in page, where you log in or sign up with an email and password or with Google, and you come straight back to WordPress. No credit card is needed, and every account starts with 30 free encoding minutes. The Connect box says what data is sent before you click, and nothing is sent until you do.

= What video formats are supported for upload? =

MP4, MOV, AVI, MKV, WebM, and most other common video formats. Files are transcoded to adaptive HLS regardless of source format.

= Does this work with ACF (Advanced Custom Fields) or custom theme video fields? =

Yes. If your theme outputs a `<video>` tag with your VideoFlowEngine `.m3u8` URL — for example via an ACF URL field used for a homepage hero or product video — the plugin automatically detects it and streams it via hls.js with full adaptive quality switching. No shortcode or extra configuration needed. This works with ACF, custom PHP templates, page builders, and any other mechanism that outputs a standard HTML `<video>` tag.

= Does this work in Elementor, Beaver Builder, Bricks, or other page builders? =

Yes. Any page builder or theme that renders WordPress shortcodes displays the VideoFlowEngine player, for example through the Shortcode block or an Elementor shortcode widget.

= Can my page react to the video, for example when it plays or reaches a time? =

Yes. The player sends page events: `vfhls:ready`, `vfhls:play`, `vfhls:pause`, `vfhls:ended`, `vfhls:timeupdate` (about once a second) and `vfhls:complete`. Each carries `event.detail` with `videoId`, `currentTime` and `duration`, and they bubble, so `document.addEventListener('vfhls:play', function (e) { ... })` hears every video on the page. `window.VFHLS.players[videoId]` gives you the video element, to call `play()`, `pause()` or set `currentTime`. Browsers may refuse `play()` from a script until the visitor has interacted with the page.

= Can I add a video from a link instead of uploading it? =

Yes. On the VideoFlowEngine page, use "Or import from a link". Paste a direct link to a video file (.mp4, .mov or .webm) that anyone on the internet can open, or choose a video from your Media Library. VideoFlowEngine downloads it, encodes it, and counts it against your credits like any other video, so you do not have to download and upload it again from your own computer. Page links from YouTube or Vimeo do not work, because they are web pages, not video files. The same limits apply as for uploads (2 GB and 60 minutes). A site that is only reachable on your own computer, such as a local test site, cannot be imported from, because our servers cannot reach it. Only import videos you have the right to use.

= Can I limit my videos to certain countries? =

Yes. In the Video protection section, choose "Only these countries" or "Everywhere except these countries" and list two-letter country codes such as US, GB, DE. It works together with the Protection setting: in the test setting it only records what would be blocked. The country comes from the viewer's internet address, so someone using a VPN can appear to be in another country, and a viewer whose country cannot be told is let through rather than blocked. It keeps casual viewers out; it is not a guarantee.

= Can I protect a video with a password? =

Yes. In VideoFlowEngine, open the "Who can watch" list for a video, choose Password, and enter one. Visitors see a password box instead of the video, and the video address is not sent to the page until they get it right. After a correct password the video opens for that visitor for 7 days on that browser. Five wrong tries in ten minutes pauses further tries from the same visitor. Changing the password asks everyone to enter it again. Administrators and editors can always preview. This keeps casual visitors out; it is not DRM, and someone who knows the password can still copy the video address.

= Can I make a video autoplay, loop, or start at a certain time? =

Yes. Add options to the shortcode: `[vfhls_player id="123" autoplay loop start="1:30" end="5:00"]`. `autoplay` always starts the video muted, because browsers block autoplay with sound. `muted` and `loop` work on their own. `start` and `end` take seconds (`90`) or minutes and seconds (`1:30`); the video begins at `start` and pauses at `end`. A `start` time replaces the "resume where you stopped" prompt for that embed. Viewers can still use the playback speed and picture-in-picture options their own browser adds to the video controls.

= What is the hero attribute? =

Adding `hero` to the shortcode — `[vfhls_player id="123" hero]` — switches the player to a fast-start mode meant for homepage hero sections, course intros, and sales-page videos. It begins at the lowest quality and steps up automatically as bandwidth is confirmed.

= Can my homepage hero video autoplay silently? =

Yes. The player handles browser autoplay policies — muted autoplay is supported out of the box. Use `[vfhls_player id="123" hero]` on your homepage.

= Which videos use hero mode? =

Any video you embed with the `hero` attribute. Remove the attribute to go back to the standard player.

== Screenshots ==

1. Video analytics dashboard — per-video views, watch time, and drop-off right inside WordPress admin
2. Drag & drop upload from the WordPress dashboard — files upload directly to cloud storage while the admin screen shows real-time encoding progress
3. HLS video player embedded inside a LearnDash lesson
4. Plugin Settings — three tabs: Account (connection, minutes left, visitor analytics), Video protection, and Purchase history, with a Buy minutes link on the Account tab that opens your account
5. Hero-mode player — fast-start video for homepage hero sections, no buffer wheel even on mobile

== External Services ==

This plugin connects to VideoFlowEngine API (api.videoflowengine.com) to process, store, and deliver videos. This service is required for the plugin to function. No data is sent until the site admin explicitly clicks "Connect to VideoFlowEngine" (the note under the button says what is sent).

**An account is needed.** Clicking Connect opens the VideoFlowEngine sign-in page (app.videoflowengine.com) in the same browser tab, where the site admin logs in or signs up with an email and password or with Google (this creates a free VideoFlowEngine account with 30 encoding minutes) and confirms. WordPress then receives its API key directly from the service. Without an account the plugin cannot encode videos. The account also gives a web dashboard at videoflowengine.com.

**API endpoint:** https://api.videoflowengine.com

Data sent may include:

* Video files (uploaded directly to cloud storage via pre-signed URLs)
* Site URL and site name (to create or find your project), and the email address of the account you sign in with (it becomes your account email)
* The email address typed in the Connect box (it only pre-fills the sign-in page; the account you sign in with is the one used)
* WordPress version, PHP version, plugin version
* API key (for authentication on all subsequent requests)
* Playback analytics when enabled — view counts, watch time, playback quality, viewer IP for deduplication (opt-in, disabled by default)

Service Provider: VideoFlowEngine
Website: https://videoflowengine.com
API: https://api.videoflowengine.com
Terms of Service: https://videoflowengine.com/terms
Privacy Policy: https://videoflowengine.com/privacy

== Third Party Libraries ==

* **hls.js** — HLS video playback in browsers. Included file: `assets/js/hls.min.js` (minified production build). Source code: https://github.com/video-dev/hls.js. License: Apache License 2.0 (GPL-compatible).

== Privacy ==

No data leaves your site until the admin explicitly connects via Settings. Visitor analytics are opt-in and disabled by default. The admin can enable or disable analytics at any time from VideoFlowEngine → Settings. Full details: https://videoflowengine.com/privacy.

== Changelog ==

= 1.3.0 =
* Changed: Settings now has three tabs: Account, Video protection and Purchase history. Buying minutes moved to your VideoFlowEngine account: one Buy minutes link on the Account tab opens it, so there is a single place to pay and manage your plan.
* Changed: once connected, Settings shows "Connected" with a masked key instead of the key in an editable box. The API key box is gone: your account is how a site connects. To move your project to a new site address, click Connect there and confirm the move.
* Changed: a much shorter Connect box: one sentence, your email, and a button. Visitor analytics stay off until you switch them on in Settings, and the optional product-emails choice is now on the sign-up page of videoflowengine.com. What the plugin sends is listed at https://videoflowengine.com/privacy#plugin-sends
* Changed: Connect now opens the VideoFlowEngine sign-in page in the same tab. You log in or sign up with an email and password or with Google (this creates your free VideoFlowEngine account, with 30 encoding minutes) and confirm, and you come straight back to WordPress. The API key is passed from the service to your site directly; you do not copy anything. A free account is now needed to use the plugin.
* New: a web dashboard for your account at videoflowengine.com: minutes left and buying more, your videos, analytics, and video protection settings. Sign in with the same email.
* New: the name of each video is sent with the upload so the dashboard can list your videos by name.
* Changed: a site that moves between http and https, or with and without www, is recognised as the same site when it reconnects.
* Tip: sites that already have a key keep working with no action.

= 1.2.0 =
* New: import from a link. Paste a direct link to a video file (.mp4, .mov, .webm) or choose one from your Media Library, and it is downloaded and encoded for you. Links to YouTube or Vimeo pages are refused with a clear message.
* New: video length and minutes are checked before you upload or import. A video over 60 minutes, or longer than the encoding minutes you have left, is stopped with a message instead of failing later. A failed video now shows why, and has a Delete button.
* New: password-protected videos. Set or change the password on the video's own page under Who can watch.
* New: shortcode options `autoplay` (starts muted), `muted`, `loop`, `start` and `end`, for example `[vfhls_player id="123" start="1:30" end="5:00" loop]`.
* New: embed a video on a site that is not WordPress. Copy the embed code from the video's page. Only videos set to Everyone play on another site.
* New: player events for developers (`vfhls:play`, `vfhls:pause`, `vfhls:ended`, `vfhls:timeupdate`, `vfhls:ready`), also passed to a page that holds the embed with `postMessage`.
* New: allow or block viewers by country, under Settings, Video protection. Uses the viewer's internet address, so a VPN can appear to be elsewhere. Works with the Test setting.
* New: when a protected video cannot play for a viewer (country or site not allowed), the player says so instead of showing an empty box.
* Tested: Paid Memberships Pro levels and "Any member" with cancelled and expired memberships.
* Changed: a password is set on the video's own page; the video list no longer asks for it.

= 1.1.8 =
* New: an optional, unchecked box on the connect screen to get product updates and video tips by email.
* Security: reconnecting a site that already has an account now emails the API key to the admin address on file.

= 1.1.7 =
* New: captions and subtitles. Choose a .vtt file per language for any video under VideoFlowEngine → Options; viewers get a CC button.
* New: chapters. Add a time and title per line and viewers get a clickable chapter list under the video.
* New: resume playback (optional). Returning viewers continue where they stopped, in the same browser.
* New: lesson completion. When a logged-in viewer plays through to the end, the site runs the `vfhls_video_completed` action, so membership and LMS add-ons can mark a lesson done. LearnPress lessons are marked complete automatically. The page also gets a `vfhls:complete` event.
* New: player settings for an accent color and a logo on the video.
* New: viewer watermark (optional). Show the logged-in viewer's name, email or username as a faint moving label over the video.
* New: each video has its own page, opened with Manage in your video list, with the shortcode, captions, chapters and delete on one tab and that video's analytics on another.

= 1.1.6 =
* New: optional video protection (off by default). Choose "Test first" or "On" under Settings to play videos through signed links that expire, and list the sites allowed to play them. This makes copying harder, not impossible.
* New: optional encrypted streaming for newly uploaded videos. It makes copying harder, not impossible.
* Videos and thumbnails now load from a VideoFlowEngine address, and existing videos are switched over automatically.
* Fix: a video that fails to load now recovers correctly.
* Clearer note on the Buy Credits cards.

= 1.1.5 =
* Fix: the "Log in" link on a locked video now brings you back to the page you were on. It could send LearnPress students to a page that did not exist.
* Tested with WordPress 7.2.

= 1.1.4 =
* **Faster pages:** the streaming library (hls.js) now loads only on pages that show a VideoFlowEngine video, instead of on every page.
* Detects VideoFlowEngine videos that a page builder adds after the page has loaded.
* Change: pasted `.m3u8` URLs from other hosts are no longer handled by this plugin.

= 1.1.3 =
* Video list: separate "Copy shortcode" and "Copy URL" buttons, so the two are not confused.
* Tutor LMS: the player now fills the lesson video area with even spacing.
* The review reminder now counts only videos you uploaded.

= 1.1.2 =
* **Who can watch** — limit each video to logged-in users or a WordPress user role.
* Fix: the "video is ready" banner showed an empty HLS URL after reloading the page.
* Fix: rows added right after an upload had misaligned columns. Applies to the player, the gallery and the public status request.

= 1.1.1 =
* **Hero videos: lighter, faster background playback** — hero/loop videos now encode with a dedicated lower-bitrate profile (480p/720p/1080p, ~half the bitrate of standard encodes) and shorter 3-second segments, so the first segment loads much faster on mobile/slow connections. Regular (non-hero) video encoding is unchanged.
* **Hero player starts conservative, upgrades automatically** — hero playback now starts at the lowest available quality and steps up to 720p/1080p as bandwidth is confirmed, instead of forcing the highest quality (and the slowest first load) immediately.
* **Automatic thumbnails** — every encoded video now gets a thumbnail image generated automatically. Shown in the Videos list in wp-admin, and used as the poster frame for embedded players.
* **Video SEO (structured data)** — embedded videos now include schema.org VideoObject markup (thumbnail, duration, upload date), making them eligible for video rich results in search engines.

= 1.1.0 =
* **Credits model** — replaced monthly subscription tiers with one-time encoding-minute packs (Starter 300 min / Standard 700 min / Large 2,000 min). Credits never expire. No recurring charge.
* **Credits balance in plugin** — Settings and Upload pages now show your current encoding-minute balance with a low-balance warning when under 30 minutes remaining.
* **Buy Credits from within WordPress** — purchase a credit pack without leaving the admin dashboard. Stripe checkout opens in a new tab; balance updates automatically once payment completes.
* **Minutes Used column** — the video list now shows how many encoding minutes each video consumed, calculated from its actual duration.
* **Purchase history** — a read-only table on the Settings page lists all past credit pack purchases with date, pack name, and amount.
* **Full HD for everyone** — removed the 720p cap on the free tier. All accounts (including free) encode to the highest resolution the source allows, up to 1080p.
* **No watermark on free tier** — removed the watermark that previously appeared on free-tier videos.
* **Max file size raised to 2 GB** — up from 500 MB. Client-side guard added to catch oversized files before upload starts.
* **Max video duration: 60 minutes** — hard limit shown clearly in the upload interface. Source files longer than 60 minutes are rejected before upload.

= 1.0.2 =
* **ACF & custom theme video support** — VideoFlowEngine now streams any `<video>` tag on your site that points to an HLS `.m3u8` source, including videos output via Advanced Custom Fields, custom PHP templates, or page builder fields. No shortcode required. Hero videos, product videos, and ACF-powered video fields all get adaptive HLS streaming automatically.
* **Hero videos play at full HD instantly** — eliminated the quality ramp-up that caused hero and loop videos to start at 360p before switching to 720p or 1080p. Hero videos now open at the highest available quality from the first frame, delivering a faster, sharper first impression on homepages and landing pages.
* **Copy HLS URL button** — the video list now shows a one-click Copy URL button next to each encoded video. The button appears immediately when encoding finishes — no page refresh needed. Use the URL to embed videos in ACF fields, custom templates, or any third-party player.
* **Cleaner admin interface** — streamlined the Upload & Encode button and aligned the shortcode and Copy URL controls for a more consistent WordPress admin experience.

= 1.0.1 =
* New: Hero add-on — designate one video as your site's Hero for instant-play full-HD 1080p delivery. Activates from Settings; embed with `[vfhls_player id="X" hero]`
* New: First-ready toast — after the first video finishes encoding, a prompt appears with the shortcode ready to copy
* New: In-plugin subscription cancel button for Starter and Pro plans
* Improvement: Hero shortcode column in the video list now auto-shows the `[vfhls_player id="X" hero]` variant for the assigned Hero video
* Improvement: Hero video-chooser modal now uses inline status messages instead of native browser dialogs
* Fix: Stripe checkout no longer redirects the current tab when opening the payment page in a new tab
* Fix: Plugin reactivation now correctly records the analytics consent state and writes the GDPR audit log entry
* Fix: Removed a duplicate analytics line that appeared on plan upgrade pages
* Security: Added a WordPress capability check to the review-prompt dismissal AJAX handler

= 1.0.0 =
* Initial release — WordPress video hosting with upload, HLS encoding, CDN delivery, and analytics
* Direct-to-cloud uploads via pre-signed URLs (no server-side transcoding, no PHP upload limits)
* Adaptive HLS encoding to 360p, 720p, and 1080p with automatic quality switching
* Drag & drop upload interface with real-time encoding progress in WordPress admin
* `[vfhls_player id="123"]` shortcode and `[vfhls_gallery]` shortcode
* Built-in analytics: views, watch time, drop-off, device breakdown
* Visitor analytics opt-in — disabled by default, toggled from Settings
* Free tier — no credit card required
