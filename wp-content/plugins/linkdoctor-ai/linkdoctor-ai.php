<?php
/**
 * Plugin Name: LinkDoctor AI
 * Plugin URI: https://linkdoctor.ai
 * Description: Advanced link health management for WordPress (scan, diagnose, repair, rollback).
 * Version: 0.1.0
 * Author: LinkDoctor Team
 * Author URI: https://linkdoctor.ai
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: linkdoctor-ai
 * Domain Path: /languages
 * Requires at least: 6.2
 * Requires PHP: 8.0
 *
 * @package LinkDoctorAI
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Define plugin constants
 */
define('LINKDOCTOR_AI_VERSION', '0.1.0');
define('LINKDOCTOR_AI_PATH', plugin_dir_path(__FILE__));
define('LINKDOCTOR_AI_URL', plugin_dir_url(__FILE__));
define('LINKDOCTOR_AI_BASENAME', plugin_basename(__FILE__));

/**
 * PSR-4 Autoloader
 * 
 * Namespace prefix: LinkDoctorAI\
 * Base directory: plugin_dir_path(__FILE__) . 'src/'
 */
spl_autoload_register(function ($class) {
    // Namespace prefix
    $prefix = 'LinkDoctorAI\\';
    
    // Base directory for the namespace prefix
    $base_dir = LINKDOCTOR_AI_PATH . 'src/';
    
    // Check if the class uses the namespace prefix
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        // Not our namespace, let other autoloaders handle it
        return;
    }
    
    // Get the relative class name
    $relative_class = substr($class, $len);
    
    // Replace namespace separators with directory separators and add .php suffix
    $file = $base_dir . str_replace('\\', DIRECTORY_SEPARATOR, $relative_class) . '.php';
    
    // If the file exists, require it
    if (file_exists($file)) {
        require $file;
    }
});

/**
 * Plugin activation hook
 * 
 * Calls Installer::install() to create database tables
 * Registers auto-fix scheduled task
 */
register_activation_hook(__FILE__, function () {
    // Install database tables
    \LinkDoctorAI\Core\Installer::install();
    
    // Register auto-fix scheduled task
    if (!wp_next_scheduled('linkdoctor_ai_auto_fix_event')) {
        wp_schedule_event(time(), 'hourly', 'linkdoctor_ai_auto_fix_event');
    }
});

/**
 * Plugin deactivation hook
 * 
 * Cleans up scheduled tasks
 */
register_deactivation_hook(__FILE__, function () {
    // Clear auto-fix scheduled task
    wp_clear_scheduled_hook('linkdoctor_ai_auto_fix_event');
});

/**
 * Register auto-fix scheduled task handler
 */
add_action('linkdoctor_ai_auto_fix_event', function () {
    \LinkDoctorAI\Core\AutoFixer::run_scheduled_auto_fix();
});

/**
 * Initialize after plugins are loaded
 */
add_action('plugins_loaded', function () {
    // Load text domain
    load_plugin_textdomain(
        'linkdoctor-ai',
        false,
        dirname(LINKDOCTOR_AI_BASENAME) . '/languages'
    );
    
    // Only load admin menu in backend
    if (is_admin()) {
        \LinkDoctorAI\Admin\Menu::init();
    }
    
    /**
     * Future extension points:
     * - LinkExtractor: Extract links from post_content
     * - Scanner: Schedule scan tasks
     * - HttpChecker: Level 1 & Level 2 detection
     * - Fixer: unlink / replace / Wayback repair
     * - REST API endpoints
     * - Ajax handlers
     */
});
