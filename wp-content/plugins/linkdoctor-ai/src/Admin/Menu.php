<?php
/**
 * Admin Menu Class
 *
 * Responsible for registering and rendering admin menus
 *
 * @package LinkDoctorAI\Admin
 */

namespace LinkDoctorAI\Admin;

use LinkDoctorAI\Admin\DashboardPage;
use LinkDoctorAI\Admin\LogsPage;
use LinkDoctorAI\Admin\SettingsPage;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Menu
 * 
 * Handles WordPress admin menu registration and rendering
 */
class Menu
{
    /**
     * Initialize menu
     * 
     * Register admin_menu hook
     *
     * @return void
     */
    public static function init(): void
    {
        add_action('admin_menu', [__CLASS__, 'register_menu']);
        
        // Initialize LinksPage (for handling scan requests)
        LinksPage::init();
        
        // Initialize SettingsPage (for handling settings save)
        SettingsPage::init();

        // Initialize PostColumns (add Links column to post lists)
        PostColumns::init();
    }

    /**
     * Register admin menu
     * 
     * Create LinkDoctor AI top-level menu and submenus
     *
     * @return void
     */
    public static function register_menu(): void
    {
        // Main menu: Dashboard
        add_menu_page(
            __('LinkDoctor AI', 'linkdoctor-ai'),           // Page title
            __('LinkDoctor AI', 'linkdoctor-ai'),           // Menu title
            'manage_options',                                // Capability
            'linkdoctor-ai-dashboard',                       // Menu slug
            [__CLASS__, 'render_dashboard'],                 // Callback function
            'dashicons-admin-links',                         // Icon
            65                                               // Menu position (below Settings)
        );

        // Submenu: Dashboard (re-add to display correct submenu name)
        add_submenu_page(
            'linkdoctor-ai-dashboard',                       // Parent menu slug
            __('Dashboard', 'linkdoctor-ai'),                // Page title
            __('Dashboard', 'linkdoctor-ai'),                // Menu title
            'manage_options',                                // Capability
            'linkdoctor-ai-dashboard',                       // Menu slug (same as parent)
            [__CLASS__, 'render_dashboard']                  // Callback function
        );

        // Submenu: Links
        add_submenu_page(
            'linkdoctor-ai-dashboard',                       // Parent menu slug
            __('Links', 'linkdoctor-ai'),                    // Page title
            __('Links', 'linkdoctor-ai'),                    // Menu title
            'manage_options',                                // Capability
            'linkdoctor-ai-links',                           // Menu slug
            [LinksPage::class, 'render_page']                // Callback function
        );

        // Submenu: Logs
        add_submenu_page(
            'linkdoctor-ai-dashboard',                       // Parent menu slug
            __('Logs', 'linkdoctor-ai'),                     // Page title
            __('Logs', 'linkdoctor-ai'),                     // Menu title
            'manage_options',                                // Capability
            'linkdoctor-ai-logs',                            // Menu slug
            [LogsPage::class, 'render_page']                 // Callback function
        );

        // Submenu: Settings
        add_submenu_page(
            'linkdoctor-ai-dashboard',                       // Parent menu slug
            __('Settings', 'linkdoctor-ai'),                 // Page title
            __('Settings', 'linkdoctor-ai'),                 // Menu title
            'manage_options',                                // Capability
            'linkdoctor-ai-settings',                        // Menu slug
            [SettingsPage::class, 'render_page']             // Callback function
        );
    }

    /**
     * Render Dashboard page
     * 
     * Call DashboardPage class to render dashboard
     *
     * @return void
     */
    public static function render_dashboard(): void
    {
        DashboardPage::render();
    }
}
