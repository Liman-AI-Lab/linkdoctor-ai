<?php
/**
 * Settings Management Class
 *
 * Unified management of plugin settings read/write
 *
 * @package LinkDoctorAI\Services
 */

namespace LinkDoctorAI\Services;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Settings
 * 
 * Handles plugin settings storage and retrieval
 */
class Settings
{
    /**
     * Option key: whether to auto-fix redirects
     */
    const KEY_AUTO_FIX_REDIRECT = 'linkdoctor_auto_fix_redirect';

    /**
     * Option key: whether to auto-fix with Wayback
     */
    const KEY_AUTO_FIX_WAYBACK = 'linkdoctor_auto_fix_wayback';

    /**
     * Option key: auto-fix batch size per run
     */
    const KEY_AUTO_FIX_BATCH_SIZE = 'linkdoctor_auto_fix_batch_size';

    /**
     * Default batch size
     */
    const DEFAULT_BATCH_SIZE = 20;

    /**
     * Option key: post types to scan
     */
    const KEY_SCAN_POST_TYPES = 'linkdoctor_scan_post_types';

    /**
     * Option key: post statuses to scan
     */
    const KEY_SCAN_POST_STATUSES = 'linkdoctor_scan_post_statuses';

    /**
     * Default post types to scan
     */
    const DEFAULT_SCAN_POST_TYPES = ['post', 'page'];

    /**
     * Default post statuses to scan
     */
    const DEFAULT_SCAN_POST_STATUSES = ['publish'];

    /**
     * Get option value
     *
     * @param string $key     Option key
     * @param mixed  $default Default value
     *
     * @return mixed Option value
     */
    public static function get_option(string $key, $default = null)
    {
        return get_option($key, $default);
    }

    /**
     * Update option value
     *
     * @param string $key   Option key
     * @param mixed  $value Option value
     *
     * @return void
     */
    public static function update_option(string $key, $value): void
    {
        update_option($key, $value);
    }

    /**
     * Check if auto-fix redirect is enabled
     *
     * @return bool
     */
    public static function is_auto_fix_redirect_enabled(): bool
    {
        return (bool) self::get_option(self::KEY_AUTO_FIX_REDIRECT, false);
    }

    /**
     * Check if auto-fix with Wayback is enabled
     *
     * @return bool
     */
    public static function is_auto_fix_wayback_enabled(): bool
    {
        return (bool) self::get_option(self::KEY_AUTO_FIX_WAYBACK, false);
    }

    /**
     * Get auto-fix batch size
     *
     * @return int
     */
    public static function get_auto_fix_batch_size(): int
    {
        $batch_size = (int) self::get_option(self::KEY_AUTO_FIX_BATCH_SIZE, self::DEFAULT_BATCH_SIZE);
        
        // Ensure batch size is within reasonable range
        if ($batch_size < 1) {
            $batch_size = 1;
        } elseif ($batch_size > 100) {
            $batch_size = 100;
        }
        
        return $batch_size;
    }

    /**
     * Check if any auto-fix feature is enabled
     *
     * @return bool
     */
    public static function is_any_auto_fix_enabled(): bool
    {
        return self::is_auto_fix_redirect_enabled()
            || self::is_auto_fix_wayback_enabled();
    }

    /**
     * Get all auto-fix settings
     *
     * @return array
     */
    public static function get_all_auto_fix_settings(): array
    {
        return [
            'auto_fix_redirect'   => self::is_auto_fix_redirect_enabled(),
            'auto_fix_wayback'    => self::is_auto_fix_wayback_enabled(),
            'auto_fix_batch_size' => self::get_auto_fix_batch_size(),
        ];
    }

    /**
     * Get post types to scan
     *
     * @return array Array of post type slugs
     */
    public static function get_scan_post_types(): array
    {
        $types = self::get_option(self::KEY_SCAN_POST_TYPES, self::DEFAULT_SCAN_POST_TYPES);
        
        if (!is_array($types) || empty($types)) {
            return self::DEFAULT_SCAN_POST_TYPES;
        }
        
        return array_values(array_filter($types, function ($type) {
            return is_string($type) && !empty($type);
        }));
    }

    /**
     * Get post statuses to scan
     *
     * @return array Array of post status slugs
     */
    public static function get_scan_post_statuses(): array
    {
        $statuses = self::get_option(self::KEY_SCAN_POST_STATUSES, self::DEFAULT_SCAN_POST_STATUSES);
        
        if (!is_array($statuses) || empty($statuses)) {
            return self::DEFAULT_SCAN_POST_STATUSES;
        }
        
        return array_values(array_filter($statuses, function ($status) {
            return is_string($status) && !empty($status);
        }));
    }

    /**
     * Get all scan scope settings
     *
     * @return array
     */
    public static function get_scan_scope_settings(): array
    {
        return [
            'post_types'    => self::get_scan_post_types(),
            'post_statuses' => self::get_scan_post_statuses(),
        ];
    }

    /**
     * Get allowed post statuses for scanning
     *
     * @return array
     */
    public static function get_allowed_post_statuses(): array
    {
        return ['publish', 'private', 'draft', 'pending', 'future'];
    }
}
