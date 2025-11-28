<?php
/**
 * Action Logger Class
 *
 * Encapsulates log writing for wp_linkdoctor_actions table
 *
 * @package LinkDoctorAI\Core
 */

namespace LinkDoctorAI\Core;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Logger
 * 
 * Records link repair action logs
 */
class Logger
{
    /**
     * Get action logs table name
     *
     * @return string Table name with prefix
     */
    public static function get_table_name(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'linkdoctor_actions';
    }

    /**
     * Record action log
     *
     * @param int         $link_id     Link ID
     * @param string      $action_type Action type (e.g., unlink, use_wayback, etc.)
     * @param mixed       $old_value   Old value (can be array or string)
     * @param mixed       $new_value   New value (can be array or string)
     * @param string|null $batch_id    Batch ID (optional)
     *
     * @return bool Whether insert was successful
     */
    public static function log_action(
        int $link_id,
        string $action_type,
        $old_value = null,
        $new_value = null,
        ?string $batch_id = null
    ): bool {
        global $wpdb;

        $table = self::get_table_name();

        // Get current user ID, store 'system' if 0
        $user_id = get_current_user_id();
        $acted_by = $user_id > 0 ? (string) $user_id : 'system';

        // Prepare data
        $data = [
            'link_id'     => $link_id,
            'action_type' => $action_type,
            'old_value'   => maybe_serialize($old_value),
            'new_value'   => maybe_serialize($new_value),
            'acted_by'    => $acted_by,
            'acted_at'    => current_time('mysql'),
            'batch_id'    => $batch_id,
        ];

        // Prepare formats
        $formats = [
            '%d', // link_id
            '%s', // action_type
            '%s', // old_value
            '%s', // new_value
            '%s', // acted_by
            '%s', // acted_at
            '%s', // batch_id
        ];

        // Execute insert
        $result = $wpdb->insert($table, $data, $formats);

        return $result !== false;
    }

    /**
     * Get action history for specified link
     *
     * @param int $link_id Link ID
     * @param int $limit   Limit count
     *
     * @return array Array of action records
     */
    public static function get_actions_by_link(int $link_id, int $limit = 50): array
    {
        global $wpdb;

        $table = self::get_table_name();

        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE link_id = %d ORDER BY acted_at DESC LIMIT %d",
                $link_id,
                $limit
            ),
            ARRAY_A
        );

        return $results ?: [];
    }

    /**
     * Get recent action logs
     *
     * @param int $limit Limit count
     *
     * @return array Array of action records
     */
    public static function get_recent_actions(int $limit = 100): array
    {
        global $wpdb;

        $table = self::get_table_name();

        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} ORDER BY acted_at DESC LIMIT %d",
                $limit
            ),
            ARRAY_A
        );

        return $results ?: [];
    }
}
