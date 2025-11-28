<?php
/**
 * Dashboard Page Class
 *
 * Admin dashboard page showing link statistics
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
 * Class DashboardPage
 * 
 * Handles Dashboard page rendering
 */
class DashboardPage
{
    /**
     * Render Dashboard page
     *
     * @return void
     */
    public static function render(): void
    {
        // Permission check
        if (!current_user_can('manage_options')) {
            wp_die(
                __('You do not have sufficient permissions to access this page.', 'linkdoctor-ai'),
                __('Permission Denied', 'linkdoctor-ai'),
                ['response' => 403]
            );
        }

        // Get plugin version
        $version = defined('LINKDOCTOR_AI_VERSION') ? LINKDOCTOR_AI_VERSION : '1.0.0';

        // Get link counts by status
        $total = LinkRepository::count_all();
        $ok_count = LinkRepository::count_by_status('ok');
        $redirect_count = LinkRepository::count_by_status('redirect');
        $pending_count = LinkRepository::count_by_status('pending');

        // Hard broken (unrecoverable)
        $broken_404 = LinkRepository::count_by_status('broken_404');
        $broken_410 = LinkRepository::count_by_status('broken_410');
        $broken_4xx = LinkRepository::count_by_status('broken_4xx');
        $dns_failed = LinkRepository::count_by_status('dns_failed');
        $broken_total = $broken_404 + $broken_410 + $broken_4xx + $dns_failed;

        // Probation (may be temporary issue)
        $probation_5xx = LinkRepository::count_by_status('probation_5xx');
        $probation_timeout = LinkRepository::count_by_status('probation_timeout');
        $probation_total = $probation_5xx + $probation_timeout;

        // Network/SSL errors
        $ssl_error = LinkRepository::count_by_status('ssl_error');
        $network_error = LinkRepository::count_by_status('network_error');
        $connection_failed = LinkRepository::count_by_status('connection_failed');
        $network_total = $ssl_error + $network_error + $connection_failed;

        // Fixed
        $unlinked = LinkRepository::count_by_status('unlinked');
        $fixed_wayback = LinkRepository::count_by_status('fixed_wayback');
        $fixed_total = $unlinked + $fixed_wayback;

        // Unknown
        $unknown = LinkRepository::count_by_status('unknown');

        // Get scan scope settings for post stats
        $scan_post_types = Settings::get_scan_post_types();
        $scan_post_statuses = Settings::get_scan_post_statuses();

        // Calculate total posts in scope
        $total_posts_in_scope = 0;
        foreach ($scan_post_types as $post_type) {
            $counts = wp_count_posts($post_type);
            foreach ($scan_post_statuses as $status) {
                if (isset($counts->$status)) {
                    $total_posts_in_scope += (int) $counts->$status;
                }
            }
        }

        // Count posts with links in scope
        $posts_with_links = LinkRepository::count_posts_with_links_in_scope($scan_post_types, $scan_post_statuses);
        $no_link_posts = max(0, $total_posts_in_scope - $posts_with_links);

        // Format scope labels for display (English)
        $post_type_labels_en = [
            'post'              => 'Post',
            'page'              => 'Page',
            'e-floating-buttons'=> 'Floating Element',
            'elementor_library' => 'Template',
        ];
        $type_labels = [];
        foreach ($scan_post_types as $type) {
            $type_labels[] = $post_type_labels_en[$type] ?? ucwords(str_replace(['_', '-'], ' ', $type));
        }
        $scope_types_label = implode(', ', $type_labels);
        $scope_statuses_label = implode(', ', $scan_post_statuses);

        ?>
        <div class="wrap linkdoctor-ai-dashboard">
            <h1>
                <span class="dashicons dashicons-admin-links" style="font-size: 30px; width: 30px; height: 30px; margin-right: 10px;"></span>
                <?php esc_html_e('LinkDoctor AI - Dashboard', 'linkdoctor-ai'); ?>
                <span style="font-size: 12px; color: #666; font-weight: normal; margin-left: 10px;">
                    v<?php echo esc_html($version); ?>
                </span>
            </h1>

            <!-- Overview cards -->
            <div class="linkdoctor-overview-cards" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 20px; margin-top: 20px;">
                
                <!-- Total links -->
                <div class="linkdoctor-card" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); padding: 25px; border-radius: 12px; color: #fff; box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);">
                    <div style="font-size: 42px; font-weight: bold; line-height: 1;"><?php echo esc_html(number_format_i18n($total)); ?></div>
                    <div style="margin-top: 8px; font-size: 14px; opacity: 0.9;"><?php esc_html_e('Total Links', 'linkdoctor-ai'); ?></div>
                </div>

                <!-- OK -->
                <div class="linkdoctor-card" style="background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%); padding: 25px; border-radius: 12px; color: #fff; box-shadow: 0 4px 15px rgba(17, 153, 142, 0.4);">
                    <div style="font-size: 42px; font-weight: bold; line-height: 1;"><?php echo esc_html(number_format_i18n($ok_count)); ?></div>
                    <div style="margin-top: 8px; font-size: 14px; opacity: 0.9;"><?php esc_html_e('OK', 'linkdoctor-ai'); ?></div>
                </div>

                <!-- Redirect -->
                <div class="linkdoctor-card" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); padding: 25px; border-radius: 12px; color: #fff; box-shadow: 0 4px 15px rgba(240, 147, 251, 0.4);">
                    <div style="font-size: 42px; font-weight: bold; line-height: 1;"><?php echo esc_html(number_format_i18n($redirect_count)); ?></div>
                    <div style="margin-top: 8px; font-size: 14px; opacity: 0.9;"><?php esc_html_e('Redirect', 'linkdoctor-ai'); ?></div>
                </div>

                <!-- Hard broken -->
                <div class="linkdoctor-card" style="background: linear-gradient(135deg, #eb3349 0%, #f45c43 100%); padding: 25px; border-radius: 12px; color: #fff; box-shadow: 0 4px 15px rgba(235, 51, 73, 0.4);">
                    <div style="font-size: 42px; font-weight: bold; line-height: 1;"><?php echo esc_html(number_format_i18n($broken_total)); ?></div>
                    <div style="margin-top: 8px; font-size: 14px; opacity: 0.9;"><?php esc_html_e('Broken', 'linkdoctor-ai'); ?></div>
                </div>

                <!-- Probation -->
                <div class="linkdoctor-card" style="background: linear-gradient(135deg, #f7971e 0%, #ffd200 100%); padding: 25px; border-radius: 12px; color: #fff; box-shadow: 0 4px 15px rgba(247, 151, 30, 0.4);">
                    <div style="font-size: 42px; font-weight: bold; line-height: 1;"><?php echo esc_html(number_format_i18n($probation_total)); ?></div>
                    <div style="margin-top: 8px; font-size: 14px; opacity: 0.9;"><?php esc_html_e('Probation', 'linkdoctor-ai'); ?></div>
                </div>

                <!-- Network errors -->
                <div class="linkdoctor-card" style="background: linear-gradient(135deg, #4568dc 0%, #b06ab3 100%); padding: 25px; border-radius: 12px; color: #fff; box-shadow: 0 4px 15px rgba(69, 104, 220, 0.4);">
                    <div style="font-size: 42px; font-weight: bold; line-height: 1;"><?php echo esc_html(number_format_i18n($network_total)); ?></div>
                    <div style="margin-top: 8px; font-size: 14px; opacity: 0.9;"><?php esc_html_e('Network/SSL', 'linkdoctor-ai'); ?></div>
                </div>

                <!-- Pending -->
                <div class="linkdoctor-card" style="background: linear-gradient(135deg, #536976 0%, #292e49 100%); padding: 25px; border-radius: 12px; color: #fff; box-shadow: 0 4px 15px rgba(83, 105, 118, 0.4);">
                    <div style="font-size: 42px; font-weight: bold; line-height: 1;"><?php echo esc_html(number_format_i18n($pending_count)); ?></div>
                    <div style="margin-top: 8px; font-size: 14px; opacity: 0.9;"><?php esc_html_e('Pending', 'linkdoctor-ai'); ?></div>
                </div>

                <!-- Fixed -->
                <div class="linkdoctor-card" style="background: linear-gradient(135deg, #0052d4 0%, #4364f7 50%, #6fb1fc 100%); padding: 25px; border-radius: 12px; color: #fff; box-shadow: 0 4px 15px rgba(0, 82, 212, 0.4);">
                    <div style="font-size: 42px; font-weight: bold; line-height: 1;"><?php echo esc_html(number_format_i18n($fixed_total)); ?></div>
                    <div style="margin-top: 8px; font-size: 14px; opacity: 0.9;"><?php esc_html_e('Fixed', 'linkdoctor-ai'); ?></div>
                </div>

            </div>

            <!-- Post Stats Cards -->
            <div style="margin-top: 30px;">
                <h3 style="margin: 0 0 15px 0; color: #1d2327; font-size: 16px;">
                    📝 <?php esc_html_e('Post Stats', 'linkdoctor-ai'); ?>
                </h3>
                <div class="linkdoctor-post-stats-cards" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 20px;">
                    
                    <!-- Total Posts -->
                    <div class="linkdoctor-card" style="background: linear-gradient(135deg, #2c3e50 0%, #4ca1af 100%); padding: 25px; border-radius: 12px; color: #fff; box-shadow: 0 4px 15px rgba(44, 62, 80, 0.4);">
                        <div style="font-size: 42px; font-weight: bold; line-height: 1;"><?php echo esc_html(number_format_i18n($total_posts_in_scope)); ?></div>
                        <div style="margin-top: 8px; font-size: 14px; opacity: 0.9;"><?php esc_html_e('Total Posts', 'linkdoctor-ai'); ?></div>
                    </div>

                    <!-- Posts with Links -->
                    <div class="linkdoctor-card" style="background: linear-gradient(135deg, #56ab2f 0%, #a8e063 100%); padding: 25px; border-radius: 12px; color: #fff; box-shadow: 0 4px 15px rgba(86, 171, 47, 0.4);">
                        <div style="font-size: 42px; font-weight: bold; line-height: 1;"><?php echo esc_html(number_format_i18n($posts_with_links)); ?></div>
                        <div style="margin-top: 8px; font-size: 14px; opacity: 0.9;"><?php esc_html_e('Posts with Links', 'linkdoctor-ai'); ?></div>
                    </div>

                    <!-- No-link Posts -->
                    <div class="linkdoctor-card" style="background: linear-gradient(135deg, #bdc3c7 0%, #2c3e50 100%); padding: 25px; border-radius: 12px; color: #fff; box-shadow: 0 4px 15px rgba(189, 195, 199, 0.4);">
                        <div style="font-size: 42px; font-weight: bold; line-height: 1;"><?php echo esc_html(number_format_i18n($no_link_posts)); ?></div>
                        <div style="margin-top: 8px; font-size: 14px; opacity: 0.9;"><?php esc_html_e('No-link Posts', 'linkdoctor-ai'); ?></div>
                    </div>

                </div>
                <p style="margin-top: 12px; color: #666; font-size: 12px; font-style: italic;">
                    <?php
                    printf(
                        /* translators: 1: post types, 2: post statuses */
                        esc_html__('Post stats are based on the selected scan scope (types: %1$s; statuses: %2$s). "No-link" means the post has no <a href> tags or hasn\'t been scanned yet. Use "Scan All Posts" to refresh stats.', 'linkdoctor-ai'),
                        '<strong>' . esc_html($scope_types_label) . '</strong>',
                        '<strong>' . esc_html($scope_statuses_label) . '</strong>'
                    );
                    ?>
                </p>
            </div>

            <!-- Status breakdown table -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap: 20px; margin-top: 30px;">
                
                <!-- Status details -->
                <div style="background: #fff; padding: 25px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                    <h3 style="margin: 0 0 20px 0; color: #1d2327; font-size: 16px;">
                        📊 <?php esc_html_e('Status Breakdown', 'linkdoctor-ai'); ?>
                    </h3>
                    <table class="widefat" style="border: 0;">
                        <thead>
                            <tr>
                                <th style="padding: 10px; background: #f8f9fa; border-bottom: 2px solid #e0e0e0;"><?php esc_html_e('Status', 'linkdoctor-ai'); ?></th>
                                <th style="padding: 10px; background: #f8f9fa; border-bottom: 2px solid #e0e0e0; text-align: right;"><?php esc_html_e('Count', 'linkdoctor-ai'); ?></th>
                                <th style="padding: 10px; background: #f8f9fa; border-bottom: 2px solid #e0e0e0; text-align: right;"><?php esc_html_e('Percentage', 'linkdoctor-ai'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $status_details = [
                                'ok'                => ['label' => __('OK', 'linkdoctor-ai'), 'count' => $ok_count, 'color' => '#155724'],
                                'redirect'          => ['label' => __('Redirect', 'linkdoctor-ai'), 'count' => $redirect_count, 'color' => '#856404'],
                                'pending'           => ['label' => __('Pending', 'linkdoctor-ai'), 'count' => $pending_count, 'color' => '#666'],
                                'broken_404'        => ['label' => __('404 Not Found', 'linkdoctor-ai'), 'count' => $broken_404, 'color' => '#721c24'],
                                'broken_410'        => ['label' => __('410 Gone', 'linkdoctor-ai'), 'count' => $broken_410, 'color' => '#721c24'],
                                'broken_4xx'        => ['label' => __('Other 4xx', 'linkdoctor-ai'), 'count' => $broken_4xx, 'color' => '#721c24'],
                                'dns_failed'        => ['label' => __('DNS Failed', 'linkdoctor-ai'), 'count' => $dns_failed, 'color' => '#721c24'],
                                'probation_5xx'     => ['label' => __('5xx (Probation)', 'linkdoctor-ai'), 'count' => $probation_5xx, 'color' => '#856404'],
                                'probation_timeout' => ['label' => __('Timeout (Probation)', 'linkdoctor-ai'), 'count' => $probation_timeout, 'color' => '#856404'],
                                'ssl_error'         => ['label' => __('SSL Error', 'linkdoctor-ai'), 'count' => $ssl_error, 'color' => '#721c24'],
                                'network_error'     => ['label' => __('Network Error', 'linkdoctor-ai'), 'count' => $network_error, 'color' => '#721c24'],
                                'connection_failed' => ['label' => __('Connection Failed', 'linkdoctor-ai'), 'count' => $connection_failed, 'color' => '#721c24'],
                                'unlinked'          => ['label' => __('Unlinked', 'linkdoctor-ai'), 'count' => $unlinked, 'color' => '#004085'],
                                'fixed_wayback'     => ['label' => __('Fixed (Wayback)', 'linkdoctor-ai'), 'count' => $fixed_wayback, 'color' => '#004085'],
                                'unknown'           => ['label' => __('Unknown', 'linkdoctor-ai'), 'count' => $unknown, 'color' => '#383d41'],
                            ];

                            foreach ($status_details as $status => $info) :
                                if ($info['count'] === 0) continue; // Skip statuses with 0 count
                                $percentage = $total > 0 ? round(($info['count'] / $total) * 100, 1) : 0;
                            ?>
                                <tr>
                                    <td style="padding: 10px; border-bottom: 1px solid #f0f0f0;">
                                        <span style="display: inline-block; width: 10px; height: 10px; border-radius: 50%; background: <?php echo esc_attr($info['color']); ?>; margin-right: 8px;"></span>
                                        <?php echo esc_html($info['label']); ?>
                                    </td>
                                    <td style="padding: 10px; border-bottom: 1px solid #f0f0f0; text-align: right; font-weight: 600; color: <?php echo esc_attr($info['color']); ?>;">
                                        <?php echo esc_html(number_format_i18n($info['count'])); ?>
                                    </td>
                                    <td style="padding: 10px; border-bottom: 1px solid #f0f0f0; text-align: right; color: #666;">
                                        <?php echo esc_html($percentage); ?>%
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <th style="padding: 10px; background: #f8f9fa; border-top: 2px solid #e0e0e0;">
                                    <strong><?php esc_html_e('Total', 'linkdoctor-ai'); ?></strong>
                                </th>
                                <th style="padding: 10px; background: #f8f9fa; border-top: 2px solid #e0e0e0; text-align: right;">
                                    <strong><?php echo esc_html(number_format_i18n($total)); ?></strong>
                                </th>
                                <th style="padding: 10px; background: #f8f9fa; border-top: 2px solid #e0e0e0; text-align: right;">
                                    <strong>100%</strong>
                                </th>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <!-- Quick actions + Health score -->
                <div>
                    <!-- Health score -->
                    <div style="background: #fff; padding: 25px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); margin-bottom: 20px;">
                        <h3 style="margin: 0 0 20px 0; color: #1d2327; font-size: 16px;">
                            💪 <?php esc_html_e('Link Health Score', 'linkdoctor-ai'); ?>
                        </h3>
                        <?php
                        // Calculate health score
                        // OK + redirect + fixed links are healthy
                        $healthy = $ok_count + $redirect_count + $fixed_total;
                        $checked = $total - $pending_count;
                        $health_score = $checked > 0 ? round(($healthy / $checked) * 100) : 0;
                        
                        // Determine color by score
                        if ($health_score >= 90) {
                            $score_color = '#11998e';
                            $score_label = __('Excellent', 'linkdoctor-ai');
                        } elseif ($health_score >= 70) {
                            $score_color = '#f7971e';
                            $score_label = __('Good', 'linkdoctor-ai');
                        } elseif ($health_score >= 50) {
                            $score_color = '#f5576c';
                            $score_label = __('Fair', 'linkdoctor-ai');
                        } else {
                            $score_color = '#eb3349';
                            $score_label = __('Poor', 'linkdoctor-ai');
                        }
                        ?>
                        <div style="text-align: center;">
                            <div style="position: relative; width: 150px; height: 150px; margin: 0 auto;">
                                <svg viewBox="0 0 36 36" style="transform: rotate(-90deg);">
                                    <path d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"
                                        fill="none" stroke="#e0e0e0" stroke-width="3" />
                                    <path d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"
                                        fill="none" stroke="<?php echo esc_attr($score_color); ?>" stroke-width="3"
                                        stroke-dasharray="<?php echo esc_attr($health_score); ?>, 100" />
                                </svg>
                                <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); text-align: center;">
                                    <div style="font-size: 32px; font-weight: bold; color: <?php echo esc_attr($score_color); ?>;">
                                        <?php echo esc_html($health_score); ?>%
                                    </div>
                                    <div style="font-size: 12px; color: #666;"><?php echo esc_html($score_label); ?></div>
                                </div>
                            </div>
                            <p style="margin-top: 15px; color: #666; font-size: 13px;">
                                <?php
                                printf(
                                    /* translators: 1: healthy links, 2: checked links */
                                    esc_html__('%1$s healthy out of %2$s checked links', 'linkdoctor-ai'),
                                    '<strong>' . esc_html(number_format_i18n($healthy)) . '</strong>',
                                    '<strong>' . esc_html(number_format_i18n($checked)) . '</strong>'
                                );
                                ?>
                            </p>
                        </div>
                    </div>

                    <!-- Quick actions -->
                    <div style="background: #fff; padding: 25px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                        <h3 style="margin: 0 0 20px 0; color: #1d2327; font-size: 16px;">
                            ⚡ <?php esc_html_e('Quick Actions', 'linkdoctor-ai'); ?>
                        </h3>
                        <div style="display: flex; flex-direction: column; gap: 10px;">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=linkdoctor-ai-links')); ?>" 
                               class="button button-primary" style="text-align: center; padding: 10px;">
                                <?php esc_html_e('View All Links', 'linkdoctor-ai'); ?>
                            </a>
                            <?php
                            $scan_url = wp_nonce_url(
                                admin_url('admin.php?page=linkdoctor-ai-links&linkdoctor_scan_all=1'),
                                'linkdoctor_scan_all'
                            );
                            $full_check_url = wp_nonce_url(
                                admin_url('admin.php?page=linkdoctor-ai-links&linkdoctor_full_check=1'),
                                'linkdoctor_full_check'
                            );
                            ?>
                            <a href="<?php echo esc_url($scan_url); ?>" 
                               class="button" style="text-align: center; padding: 10px;"
                               onclick="return confirm('<?php esc_attr_e('This will scan all published posts and pages for links. Continue?', 'linkdoctor-ai'); ?>');">
                                <?php esc_html_e('Scan All Posts', 'linkdoctor-ai'); ?>
                            </a>
                            <a href="<?php echo esc_url($full_check_url); ?>" 
                               class="button" style="text-align: center; padding: 10px; background: #135e96; color: #fff; border-color: #135e96; font-weight: 600;"
                               onclick="return confirm('<?php esc_attr_e('This will check all links, then Smart Re-check on problematic links. This may take a while. Continue?', 'linkdoctor-ai'); ?>');">
                                <?php esc_html_e('Run Full Check', 'linkdoctor-ai'); ?>
                            </a>
                        </div>
                    </div>
                </div>

            </div>

            <!-- System status -->
            <div style="background: #fff; padding: 25px; margin-top: 30px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                <h3 style="margin: 0 0 20px 0; color: #1d2327; font-size: 16px;">
                    🔧 <?php esc_html_e('System Status', 'linkdoctor-ai'); ?>
                </h3>
                <table class="widefat" style="border: 0;">
                    <tbody>
                        <tr>
                            <td style="padding: 12px; border-bottom: 1px solid #f0f0f0; width: 200px;">
                                <strong><?php esc_html_e('Plugin Version', 'linkdoctor-ai'); ?></strong>
                            </td>
                            <td style="padding: 12px; border-bottom: 1px solid #f0f0f0;">
                                <?php echo esc_html($version); ?>
                            </td>
                        </tr>
                        <tr>
                            <td style="padding: 12px; border-bottom: 1px solid #f0f0f0;">
                                <strong><?php esc_html_e('Database Tables', 'linkdoctor-ai'); ?></strong>
                            </td>
                            <td style="padding: 12px; border-bottom: 1px solid #f0f0f0;">
                                <?php
                                global $wpdb;
                                $links_table_exists = $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}linkdoctor_links'") !== null;
                                $actions_table_exists = $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}linkdoctor_actions'") !== null;
                                
                                if ($links_table_exists && $actions_table_exists) {
                                    echo '<span style="color: #00a32a;">✅ ' . esc_html__('All tables installed', 'linkdoctor-ai') . '</span>';
                                } else {
                                    echo '<span style="color: #d63638;">❌ ' . esc_html__('Tables missing - please deactivate and reactivate the plugin', 'linkdoctor-ai') . '</span>';
                                }
                                ?>
                            </td>
                        </tr>
                        <tr>
                            <td style="padding: 12px; border-bottom: 1px solid #f0f0f0;">
                                <strong><?php esc_html_e('PHP Version', 'linkdoctor-ai'); ?></strong>
                            </td>
                            <td style="padding: 12px; border-bottom: 1px solid #f0f0f0;">
                                <?php 
                                $php_version = phpversion();
                                $php_ok = version_compare($php_version, '8.0', '>=');
                                echo $php_ok 
                                    ? '<span style="color: #00a32a;">✅ ' . esc_html($php_version) . '</span>'
                                    : '<span style="color: #dba617;">⚠️ ' . esc_html($php_version) . ' (' . esc_html__('PHP 8.0+ recommended', 'linkdoctor-ai') . ')</span>';
                                ?>
                            </td>
                        </tr>
                        <tr>
                            <td style="padding: 12px;">
                                <strong><?php esc_html_e('WordPress Version', 'linkdoctor-ai'); ?></strong>
                            </td>
                            <td style="padding: 12px;">
                                <?php 
                                global $wp_version;
                                $wp_ok = version_compare($wp_version, '6.2', '>=');
                                echo $wp_ok 
                                    ? '<span style="color: #00a32a;">✅ ' . esc_html($wp_version) . '</span>'
                                    : '<span style="color: #dba617;">⚠️ ' . esc_html($wp_version) . ' (' . esc_html__('WordPress 6.2+ recommended', 'linkdoctor-ai') . ')</span>';
                                ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

        </div>
        <?php
    }
}
