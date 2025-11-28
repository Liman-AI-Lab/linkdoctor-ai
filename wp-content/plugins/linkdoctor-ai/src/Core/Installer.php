<?php
/**
 * Database Installer Class
 *
 * Responsible for creating required database tables when plugin is activated
 *
 * @package LinkDoctorAI\Core
 */

namespace LinkDoctorAI\Core;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Installer
 * 
 * Handles plugin installation and database table creation
 */
class Installer
{
    /**
     * Execute installation
     * 
     * Create database tables and update version number
     *
     * @return void
     */
    public static function install(): void
    {
        self::create_tables();
        
        // Update plugin version number
        update_option('linkdoctor_ai_version', LINKDOCTOR_AI_VERSION);
    }

    /**
     * Create database tables
     *
     * Use dbDelta() to create or update the following tables:
     * - wp_linkdoctor_links: Main links table
     * - wp_linkdoctor_actions: Action logs table
     *
     * @return void
     */
    private static function create_tables(): void
    {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        // Main links table
        $table_links = $wpdb->prefix . 'linkdoctor_links';
        
        // Action logs table
        $table_actions = $wpdb->prefix . 'linkdoctor_actions';

        /**
         * Links table SQL
         * 
         * Stores all links extracted from posts and their status information
         * 
         * Field descriptions:
         * - id: Primary key
         * - post_id: Associated post ID
         * - post_type: Post type (post, page, etc.)
         * - post_title: Post title (redundant storage for easy querying)
         * - url: Link URL
         * - url_hash: MD5 hash of URL (for indexing)
         * - anchor_text: Link anchor text
         * - context_snippet: Link context snippet
         * - domain: Link domain
         * - is_internal: Whether internal link
         * - first_seen_at: First seen time
         * - last_checked_at: Last check time
         * - status: Link status (pending, ok, broken, redirect, etc.)
         * - http_code: HTTP response code
         * - error_type: Error type
         * - redirect_final_url: Final redirect URL
         * - redirect_hops: Redirect hop count
         * - wayback_snapshot_url: Wayback Machine snapshot URL
         * - wayback_snapshot_time: Wayback Machine snapshot time
         * - ai_is_soft_404: AI detected soft 404
         * - ai_is_content_mismatch: AI detected content mismatch
         * - ai_confidence: AI confidence score
         * - meta: Additional metadata (JSON format)
         */
        $sql_links = "CREATE TABLE {$table_links} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            post_id bigint(20) unsigned NOT NULL,
            post_type varchar(50) NOT NULL DEFAULT '',
            post_title varchar(255) NOT NULL DEFAULT '',
            url text NOT NULL,
            url_hash char(32) NOT NULL DEFAULT '',
            anchor_text text,
            context_snippet text,
            domain varchar(255) NOT NULL DEFAULT '',
            is_internal tinyint(1) NOT NULL DEFAULT 0,
            first_seen_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            last_checked_at datetime DEFAULT NULL,
            status varchar(50) NOT NULL DEFAULT 'pending',
            http_code int(11) DEFAULT NULL,
            error_type varchar(50) DEFAULT NULL,
            redirect_final_url text,
            redirect_hops int(11) DEFAULT NULL,
            wayback_snapshot_url text,
            wayback_snapshot_time datetime DEFAULT NULL,
            ai_is_soft_404 tinyint(1) DEFAULT NULL,
            ai_is_content_mismatch tinyint(1) DEFAULT NULL,
            ai_confidence float DEFAULT NULL,
            meta longtext,
            PRIMARY KEY  (id),
            KEY post_id_url_hash (post_id,url_hash),
            KEY status (status),
            KEY domain (domain)
        ) {$charset_collate};";

        /**
         * Action logs table SQL
         * 
         * Records all link operations, supports rollback functionality
         * 
         * Field descriptions:
         * - id: Primary key
         * - link_id: Associated link ID
         * - action_type: Action type (unlink, replace, wayback_fix, etc.)
         * - old_value: Value before operation (JSON format)
         * - new_value: Value after operation (JSON format)
         * - acted_by: Actor (user_id or 'system')
         * - acted_at: Action time
         * - batch_id: Batch operation ID (for batch rollback)
         */
        $sql_actions = "CREATE TABLE {$table_actions} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            link_id bigint(20) unsigned NOT NULL,
            action_type varchar(50) NOT NULL,
            old_value longtext,
            new_value longtext,
            acted_by varchar(50) NOT NULL DEFAULT '',
            acted_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            batch_id varchar(64) DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY link_id (link_id),
            KEY action_type (action_type),
            KEY batch_id (batch_id)
        ) {$charset_collate};";

        // Include dbDelta function
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        // Execute table creation/update
        dbDelta($sql_links);
        dbDelta($sql_actions);
    }

    /**
     * Cleanup operation when uninstalling plugin (reserved)
     * 
     * Can be called from uninstall.php in the future
     *
     * @return void
     */
    public static function uninstall(): void
    {
        global $wpdb;

        // Drop data tables
        $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}linkdoctor_links");
        $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}linkdoctor_actions");

        // Delete options
        delete_option('linkdoctor_ai_version');
    }
}
