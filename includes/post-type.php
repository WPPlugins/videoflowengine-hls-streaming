<?php
defined('ABSPATH') || exit;

add_action('init', function () {
    register_post_type('vfhls_video', [
        'label' => 'Videos',
        'public' => false,
        'show_ui' => false,
        'supports' => ['title']
    ]);
});