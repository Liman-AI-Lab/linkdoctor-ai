<?php
/**
 * Post Columns Class
 *
 * Add "Links" column to scanned post types in admin list
 *
 * @package LinkDoctorAI\Admin
 */

namespace LinkDoctorAI\Admin;

use LinkDoctorAI\Core\LinkRepository;
use LinkDoctorAI\Services\Settings;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class PostColumns
 * 
 * Handles adding and rendering links count column in post list tables
 */
class PostColumns
{
    /**
     * Initialize post list columns
     *
     * @return void
     */
    public static function init(): void
    {
        add_action('admin_init', [__CLASS__, 'register_columns']);
    }

    /**
     * Register columns for all scanned post types
     *
     * @return void
     */
    public static function register_columns(): void
    {
        $post_types = Settings::get_scan_post_types();

        foreach ($post_types as $post_type) {
            // Add column header
            add_filter("manage_{$post_type}_posts_columns", [__CLASS__, 'add_links_column']);
            
            // Render column content
            add_action("manage_{$post_type}_posts_custom_column", [__CLASS__, 'render_links_column'], 10, 2);
            
            // Make column sortable
            add_filter("manage_edit-{$post_type}_sortable_columns", [__CLASS__, 'make_column_sortable']);
        }

        // Handle sorting
        add_action('pre_get_posts', [__CLASS__, 'handle_column_sorting']);
    }

    /**
     * Add links count column to columns array
     *
     * @param array $columns Existing columns
     *
     * @return array Modified columns
     */
    public static function add_links_column(array $columns): array
    {
        // Insert links count column before date column
        $new_columns = [];
        
        foreach ($columns as $key => $value) {
            if ($key === 'date') {
                $new_columns['linkdoctor_links'] = __('Links', 'linkdoctor-ai');
            }
            $new_columns[$key] = $value;
        }

        // If date column not found, append to end
        if (!isset($new_columns['linkdoctor_links'])) {
            $new_columns['linkdoctor_links'] = __('Links', 'linkdoctor-ai');
        }

        return $new_columns;
    }

    /**
     * Render links count column content
     *
     * @param string $column  Column name
     * @param int    $post_id Post ID
     *
     * @return void
     */
    public static function render_links_column(string $column, int $post_id): void
    {
        if ($column !== 'linkdoctor_links') {
            return;
        }

        $count = LinkRepository::count_links_by_post($post_id);

        if ($count > 0) {
            // Link to links page
            $links_url = admin_url('admin.php?page=linkdoctor-ai-links');
            printf(
                '<a href="%s" title="%s" style="font-weight: 600; color: #2271b1;">%s</a>',
                esc_url($links_url),
                esc_attr(sprintf(
                    /* translators: %d: number of links */
                    __('View %d links', 'linkdoctor-ai'),
                    $count
                )),
                esc_html(number_format_i18n($count))
            );
        } else {
            echo '<span style="color: #999;">0</span>';
        }
    }

    /**
     * Make links count column sortable
     *
     * @param array $columns Sortable columns
     *
     * @return array Modified sortable columns
     */
    public static function make_column_sortable(array $columns): array
    {
        $columns['linkdoctor_links'] = 'linkdoctor_links';
        return $columns;
    }

    /**
     * Handle sorting by links count column
     *
     * @param \WP_Query $query Query object
     *
     * @return void
     */
    public static function handle_column_sorting(\WP_Query $query): void
    {
        if (!is_admin() || !$query->is_main_query()) {
            return;
        }

        $orderby = $query->get('orderby');

        if ($orderby !== 'linkdoctor_links') {
            return;
        }

        global $wpdb;
        $links_table = LinkRepository::get_table_name();

        // Use subquery to count links per post
        $query->set('meta_key', '');
        $query->set('orderby', 'meta_value_num');

        // Add custom sorting via posts_clauses filter
        add_filter('posts_clauses', function ($clauses) use ($wpdb, $links_table, $query) {
            $order = strtoupper($query->get('order')) === 'ASC' ? 'ASC' : 'DESC';
            
            $clauses['join'] .= " LEFT JOIN (
                SELECT post_id, COUNT(*) as link_count 
                FROM {$links_table} 
                GROUP BY post_id
            ) AS linkdoctor_counts ON {$wpdb->posts}.ID = linkdoctor_counts.post_id";
            
            $clauses['orderby'] = "COALESCE(linkdoctor_counts.link_count, 0) {$order}";
            
            return $clauses;
        });
    }
}
