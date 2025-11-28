<?php
/**
 * Plugin Name: Elementor REST Meta
 * Description: Expose _elementor_data meta to the WordPress REST API.
 * Version: 1.0.0
 * Author: Demo
 */

defined('ABSPATH') || exit;

// Plugin purpose: Make _elementor_data appear in REST API meta
add_action('init', function () {
    register_meta('post', '_elementor_data', [
        'show_in_rest'  => true,
        'single'        => true,
        'type'          => 'string',
        'auth_callback' => function () {
            // Permission restriction: Only allow logged-in users who can edit posts
            return current_user_can('edit_posts');
        },
    ]);
});
