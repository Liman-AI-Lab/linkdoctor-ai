<?php
/**
 * Logs Page Class
 *
 * Admin action logs list display
 *
 * @package LinkDoctorAI\Admin
 */

namespace LinkDoctorAI\Admin;

use LinkDoctorAI\Core\Logger;
use LinkDoctorAI\Core\LinkRepository;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class LogsPage
 * 
 * Handles logs page rendering
 */
class LogsPage
{
    /**
     * Items per page
     */
    const PER_PAGE = 50;

    /**
     * Render logs page
     *
     * @return void
     */
    public static function render_page(): void
    {
        // Permission check
        if (!current_user_can('manage_options')) {
            wp_die(
                __('You do not have sufficient permissions to access this page.', 'linkdoctor-ai'),
                __('Permission Denied', 'linkdoctor-ai'),
                ['response' => 403]
            );
        }

        // Get pagination parameters
        $paged = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $offset = ($paged - 1) * self::PER_PAGE;

        // Get logs data (with associated link info)
        $logs = self::get_logs_with_link_info(self::PER_PAGE, $offset);
        $total_logs = self::count_all_logs();
        $total_pages = ceil($total_logs / self::PER_PAGE);

        ?>
        <div class="wrap linkdoctor-ai-logs">
            <h1 class="wp-heading-inline">
                <span class="dashicons dashicons-list-view" style="font-size: 26px; width: 26px; height: 26px; margin-right: 8px;"></span>
                <?php esc_html_e('LinkDoctor AI - Logs', 'linkdoctor-ai'); ?>
            </h1>

            <hr class="wp-header-end">

            <!-- Statistics info -->
            <div class="linkdoctor-stats" style="background: #fff; padding: 15px 20px; margin: 20px 0; border-radius: 6px; box-shadow: 0 1px 3px rgba(0,0,0,0.08);">
                <span style="margin-right: 20px;">
                    <strong><?php esc_html_e('Total Actions:', 'linkdoctor-ai'); ?></strong>
                    <?php echo esc_html(number_format_i18n($total_logs)); ?>
                </span>
                <?php
                // Get action type statistics
                $action_counts = self::get_action_type_counts();
                foreach ($action_counts as $type => $count) :
                ?>
                    <span style="margin-right: 20px;">
                        <strong><?php echo esc_html(ucfirst(str_replace('_', ' ', $type))); ?>:</strong>
                        <span style="color: #0073aa;"><?php echo esc_html(number_format_i18n($count)); ?></span>
                    </span>
                <?php endforeach; ?>
            </div>

            <?php if (empty($logs)) : ?>
                <div class="notice notice-info" style="margin-top: 20px;">
                    <p>
                        <?php esc_html_e('No action logs found. Actions will be recorded when you fix broken links.', 'linkdoctor-ai'); ?>
                    </p>
                </div>
            <?php else : ?>
                <!-- Logs table -->
                <table class="wp-list-table widefat fixed striped" style="margin-top: 20px;">
                    <thead>
                        <tr>
                            <th scope="col" style="width: 5%;"><?php esc_html_e('ID', 'linkdoctor-ai'); ?></th>
                            <th scope="col" style="width: 12%;"><?php esc_html_e('Action', 'linkdoctor-ai'); ?></th>
                            <th scope="col" style="width: 15%;"><?php esc_html_e('Post', 'linkdoctor-ai'); ?></th>
                            <th scope="col" style="width: 20%;"><?php esc_html_e('URL', 'linkdoctor-ai'); ?></th>
                            <th scope="col" style="width: 15%;"><?php esc_html_e('Old Value', 'linkdoctor-ai'); ?></th>
                            <th scope="col" style="width: 15%;"><?php esc_html_e('New Value', 'linkdoctor-ai'); ?></th>
                            <th scope="col" style="width: 8%;"><?php esc_html_e('User', 'linkdoctor-ai'); ?></th>
                            <th scope="col" style="width: 10%;"><?php esc_html_e('Time', 'linkdoctor-ai'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log) : ?>
                            <tr>
                                <td><?php echo esc_html($log['id']); ?></td>
                                <td>
                                    <?php echo self::render_action_badge($log['action_type']); ?>
                                    <?php if (!empty($log['batch_id'])) : ?>
                                        <br>
                                        <small style="color: #666;">
                                            <?php esc_html_e('Batch:', 'linkdoctor-ai'); ?>
                                            <?php echo esc_html(substr($log['batch_id'], 0, 8)); ?>...
                                        </small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                    if (!empty($log['post_title'])) {
                                        $edit_link = get_edit_post_link($log['post_id']);
                                        if ($edit_link) {
                                            echo '<a href="' . esc_url($edit_link) . '" target="_blank">' . esc_html(self::truncate_text($log['post_title'], 25)) . '</a>';
                                        } else {
                                            echo esc_html(self::truncate_text($log['post_title'], 25));
                                        }
                                        echo '<br><small style="color: #666;">#' . esc_html($log['post_id']) . '</small>';
                                    } else {
                                        echo '<span style="color: #999;">' . esc_html__('(Link deleted)', 'linkdoctor-ai') . '</span>';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php if (!empty($log['url'])) : ?>
                                        <a href="<?php echo esc_url($log['url']); ?>" target="_blank" rel="noopener noreferrer" title="<?php echo esc_attr($log['url']); ?>">
                                            <?php echo esc_html(self::truncate_url($log['url'], 30)); ?>
                                        </a>
                                    <?php else : ?>
                                        <span style="color: #999;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php echo self::render_value($log['old_value']); ?>
                                </td>
                                <td>
                                    <?php echo self::render_value($log['new_value']); ?>
                                </td>
                                <td>
                                    <?php echo esc_html(self::get_user_display_name($log['acted_by'])); ?>
                                </td>
                                <td>
                                    <?php
                                    if (!empty($log['acted_at']) && $log['acted_at'] !== '0000-00-00 00:00:00') {
                                        echo esc_html(self::get_time_ago_english(strtotime($log['acted_at'])));
                                        echo '<br><small style="color: #666;">' . esc_html($log['acted_at']) . '</small>';
                                    } else {
                                        echo '<span style="color: #999;">—</span>';
                                    }
                                    ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <!-- Pagination -->
                <?php if ($total_pages > 1) : ?>
                    <div class="tablenav bottom" style="margin-top: 15px;">
                        <div class="tablenav-pages">
                            <span class="displaying-num">
                                <?php
                                printf(
                                    /* translators: %s: number of items */
                                    _n('%s item', '%s items', $total_logs, 'linkdoctor-ai'),
                                    number_format_i18n($total_logs)
                                );
                                ?>
                            </span>
                            <span class="pagination-links">
                                <?php
                                $base_url = add_query_arg(['paged' => '%#%']);
                                echo paginate_links([
                                    'base'      => $base_url,
                                    'format'    => '',
                                    'prev_text' => '&laquo;',
                                    'next_text' => '&raquo;',
                                    'total'     => $total_pages,
                                    'current'   => $paged,
                                ]);
                                ?>
                            </span>
                        </div>
                    </div>
                <?php endif; ?>

            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Get logs with associated link info
     *
     * @param int $limit  Limit
     * @param int $offset Offset
     *
     * @return array Array of log records (with link info)
     */
    private static function get_logs_with_link_info(int $limit = 50, int $offset = 0): array
    {
        global $wpdb;

        $actions_table = Logger::get_table_name();
        $links_table = LinkRepository::get_table_name();

        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT 
                    a.id,
                    a.link_id,
                    a.action_type,
                    a.old_value,
                    a.new_value,
                    a.acted_by,
                    a.acted_at,
                    a.batch_id,
                    l.post_id,
                    l.post_title,
                    l.url,
                    l.anchor_text
                FROM {$actions_table} a
                LEFT JOIN {$links_table} l ON a.link_id = l.id
                ORDER BY a.acted_at DESC
                LIMIT %d OFFSET %d",
                $limit,
                $offset
            ),
            ARRAY_A
        );

        return $results ?: [];
    }

    /**
     * Count all logs
     *
     * @return int Total log count
     */
    private static function count_all_logs(): int
    {
        global $wpdb;

        $table = Logger::get_table_name();

        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
    }

    /**
     * Get action type counts
     *
     * @return array Associative array of action_type => count
     */
    private static function get_action_type_counts(): array
    {
        global $wpdb;

        $table = Logger::get_table_name();

        $results = $wpdb->get_results(
            "SELECT action_type, COUNT(*) as count FROM {$table} GROUP BY action_type ORDER BY count DESC",
            ARRAY_A
        );

        $counts = [];
        if ($results) {
            foreach ($results as $row) {
                $counts[$row['action_type']] = (int) $row['count'];
            }
        }

        return $counts;
    }

    /**
     * Render action type badge
     *
     * @param string $action_type Action type
     *
     * @return string HTML
     */
    private static function render_action_badge(string $action_type): string
    {
        $styles = [
            'unlink'       => 'background: #f8d7da; color: #721c24;',
            'use_wayback'  => 'background: #cce5ff; color: #004085;',
            'replace_url'  => 'background: #d4edda; color: #155724;',
            'update_link'  => 'background: #fff3cd; color: #856404;',
        ];

        $labels = [
            'unlink'       => 'UNLINK',
            'use_wayback'  => 'WAYBACK',
            'replace_url'  => 'REPLACE',
            'update_link'  => 'UPDATE',
        ];

        $style = $styles[$action_type] ?? 'background: #e2e3e5; color: #383d41;';
        $label = $labels[$action_type] ?? strtoupper($action_type);

        return sprintf(
            '<span style="display: inline-block; padding: 2px 8px; border-radius: 3px; font-size: 11px; font-weight: 600; %s">%s</span>',
            esc_attr($style),
            esc_html($label)
        );
    }

    /**
     * Render value (handle serialized data)
     *
     * @param mixed $value Value
     *
     * @return string HTML
     */
    private static function render_value($value): string
    {
        if (empty($value)) {
            return '<span style="color: #999;">—</span>';
        }

        // Try to unserialize
        $unserialized = maybe_unserialize($value);

        if (is_array($unserialized)) {
            // Display array as JSON format
            $json = json_encode($unserialized, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $display = self::truncate_text($json, 40);
            return sprintf(
                '<code style="font-size: 11px; background: #f5f5f5; padding: 2px 4px; border-radius: 2px;" title="%s">%s</code>',
                esc_attr($json),
                esc_html($display)
            );
        }

        // Display string directly
        $display = self::truncate_text((string) $unserialized, 40);
        if (filter_var($unserialized, FILTER_VALIDATE_URL)) {
            return sprintf(
                '<a href="%s" target="_blank" rel="noopener noreferrer" title="%s">%s</a>',
                esc_url($unserialized),
                esc_attr($unserialized),
                esc_html($display)
            );
        }

        return sprintf(
            '<span title="%s">%s</span>',
            esc_attr($unserialized),
            esc_html($display)
        );
    }

    /**
     * Get user display name
     *
     * @param string $acted_by Actor ID or 'system'
     *
     * @return string User display name
     */
    private static function get_user_display_name(string $acted_by): string
    {
        if ($acted_by === 'system') {
            return __('System', 'linkdoctor-ai');
        }

        $user_id = intval($acted_by);
        if ($user_id > 0) {
            $user = get_user_by('id', $user_id);
            if ($user) {
                return $user->display_name;
            }
        }

        return $acted_by;
    }

    /**
     * Truncate URL for display
     *
     * @param string $url    URL
     * @param int    $length Maximum length
     *
     * @return string Truncated URL
     */
    private static function truncate_url(string $url, int $length = 50): string
    {
        if (mb_strlen($url) <= $length) {
            return $url;
        }

        // Remove protocol to save space
        $display_url = preg_replace('#^https?://#', '', $url);

        if (mb_strlen($display_url) <= $length) {
            return $display_url;
        }

        return mb_substr($display_url, 0, $length - 3) . '...';
    }

    /**
     * Truncate text
     *
     * @param string $text   Text
     * @param int    $length Maximum length
     *
     * @return string Truncated text
     */
    private static function truncate_text(string $text, int $length = 50): string
    {
        if (mb_strlen($text) <= $length) {
            return $text;
        }

        return mb_substr($text, 0, $length - 3) . '...';
    }

    /**
     * Get English formatted time ago string
     *
     * @param int $timestamp Unix timestamp
     *
     * @return string English formatted time ago, e.g. "5 mins ago"
     */
    private static function get_time_ago_english(int $timestamp): string
    {
        $now = current_time('timestamp');
        $diff = $now - $timestamp;

        if ($diff < 0) {
            return 'just now';
        }

        if ($diff < 60) {
            return $diff . ' sec' . ($diff !== 1 ? 's' : '') . ' ago';
        }

        $mins = floor($diff / 60);
        if ($mins < 60) {
            return $mins . ' min' . ($mins !== 1 ? 's' : '') . ' ago';
        }

        $hours = floor($diff / 3600);
        if ($hours < 24) {
            return $hours . ' hour' . ($hours !== 1 ? 's' : '') . ' ago';
        }

        $days = floor($diff / 86400);
        if ($days < 30) {
            return $days . ' day' . ($days !== 1 ? 's' : '') . ' ago';
        }

        $months = floor($days / 30);
        if ($months < 12) {
            return $months . ' month' . ($months !== 1 ? 's' : '') . ' ago';
        }

        $years = floor($days / 365);
        return $years . ' year' . ($years !== 1 ? 's' : '') . ' ago';
    }
}
