<?php
/**
 * Links List Page Class
 *
 * Admin links list display and scanning functionality
 *
 * @package LinkDoctorAI\Admin
 */

namespace LinkDoctorAI\Admin;

use LinkDoctorAI\Core\LinkRepository;
use LinkDoctorAI\Core\LinkExtractor;
use LinkDoctorAI\Core\Scanner;
use LinkDoctorAI\Core\Fixer;
use LinkDoctorAI\Core\AutoFixer;
use LinkDoctorAI\Core\WaybackService;
use LinkDoctorAI\Services\Settings;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class LinksPage
 * 
 * Handles links list page rendering and scan operations
 */
class LinksPage
{
    /**
     * Items per page
     */
    const PER_PAGE = 50;

    /**
     * Statuses that should show repair buttons
     */
    const BROKEN_STATUSES = [
        'broken_404',
        'broken_410',
        'broken_4xx',
        'dns_failed',
        'ssl_error',
        'connection_failed',
        'network_error',
    ];

    /**
     * View group definitions
     */
    const VIEW_GROUPS = [
        'all'        => 'All',
        'broken'     => 'Broken',
        'suspicious' => 'Suspicious',
        'probation'  => 'Probation',
        'auto_fixed' => 'Auto-Fixed',
    ];

    /**
     * Initialize
     *
     * @return void
     */
    public static function init(): void
    {
        add_action('admin_init', [__CLASS__, 'handle_manual_actions']);
    }

    /**
     * Handle manual action requests
     *
     * Includes: Scan posts to extract links, run Level 1 check, Smart Re-check, Full Check, Unlink, Use Wayback, Auto-Fix
     *
     * @return void
     */
    public static function handle_manual_actions(): void
    {
        // Check if on correct page
        if (!isset($_GET['page']) || $_GET['page'] !== 'linkdoctor-ai-links') {
            return;
        }

        // Check permissions
        if (!current_user_can('manage_options')) {
            return;
        }

        // Handle scan posts request
        if (isset($_GET['linkdoctor_scan_all']) && $_GET['linkdoctor_scan_all'] === '1') {
            self::handle_scan_all_posts();
            return;
        }

        // Handle Full Check (one-click health check)
        if (isset($_GET['linkdoctor_full_check']) && $_GET['linkdoctor_full_check'] === '1') {
            self::handle_full_check();
            return;
        }

        // Handle Auto-Fix request
        if (isset($_GET['linkdoctor_auto_fix']) && $_GET['linkdoctor_auto_fix'] === '1') {
            self::handle_auto_fix();
            return;
        }

        // Handle Unlink action
        if (isset($_GET['linkdoctor_action']) && $_GET['linkdoctor_action'] === 'unlink' && isset($_GET['link_id'])) {
            self::handle_unlink_action();
            return;
        }

        // Handle Use Wayback action
        if (isset($_GET['linkdoctor_action']) && $_GET['linkdoctor_action'] === 'use_wayback' && isset($_GET['link_id'])) {
            self::handle_use_wayback_action();
            return;
        }

        // Handle Fix Redirect action
        if (isset($_GET['linkdoctor_action']) && $_GET['linkdoctor_action'] === 'fix_redirect' && isset($_GET['link_id'])) {
            self::handle_fix_redirect_action();
            return;
        }

        // Handle reset and rescan request
        if (isset($_GET['linkdoctor_reset_rescan']) && $_GET['linkdoctor_reset_rescan'] === '1') {
            self::handle_reset_and_rescan();
            return;
        }
    }

    /**
     * Handle scan all posts request
     *
     * @return void
     */
    private static function handle_scan_all_posts(): void
    {
        // Verify nonce
        if (!isset($_GET['_wpnonce']) || !wp_verify_nonce($_GET['_wpnonce'], 'linkdoctor_scan_all')) {
            wp_die(
                __('Security check failed.', 'linkdoctor-ai'),
                __('Error', 'linkdoctor-ai'),
                ['response' => 403]
            );
        }

        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_die(
                __('You do not have sufficient permissions to perform this action.', 'linkdoctor-ai'),
                __('Permission Denied', 'linkdoctor-ai'),
                ['response' => 403]
            );
        }

        // Get scan scope from settings
        $post_types = Settings::get_scan_post_types();
        $post_statuses = Settings::get_scan_post_statuses();

        // Execute scan
        $result = LinkExtractor::scan_all_by_scope($post_types, $post_statuses);

        // Set notice message
        set_transient(
            'linkdoctor_scan_notice',
            [
                'type'        => 'scan',
                'posts_count' => $result['posts_count'],
                'links_count' => $result['links_count'],
            ],
            60
        );

        // Redirect back to list page to avoid resubmission
        $redirect_url = admin_url('admin.php?page=linkdoctor-ai-links&scan_completed=1');
        wp_safe_redirect($redirect_url);
        exit;
    }

    /**
     * Handle reset and rescan request
     * 
     * Clear links table → Rescan all posts
     *
     * @return void
     */
    private static function handle_reset_and_rescan(): void
    {
        // Verify nonce
        if (!isset($_GET['_wpnonce']) || !wp_verify_nonce($_GET['_wpnonce'], 'linkdoctor_reset_rescan')) {
            wp_die(
                __('Security check failed.', 'linkdoctor-ai'),
                __('Error', 'linkdoctor-ai'),
                ['response' => 403]
            );
        }

        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_die(
                __('You do not have sufficient permissions to perform this action.', 'linkdoctor-ai'),
                __('Permission Denied', 'linkdoctor-ai'),
                ['response' => 403]
            );
        }

        // Step 1: Clear links table
        LinkRepository::truncate_all();

        // Get scan scope from settings
        $post_types = Settings::get_scan_post_types();
        $post_statuses = Settings::get_scan_post_statuses();

        // Step 2: Rescan all published posts and pages
        $result = LinkExtractor::scan_all_by_scope($post_types, $post_statuses);

        // Set notice message
        set_transient(
            'linkdoctor_reset_rescan_notice',
            [
                'type'        => 'reset_rescan',
                'posts_count' => $result['posts_count'],
                'links_count' => $result['links_count'],
            ],
            60
        );

        // Redirect back to list page
        $redirect_url = admin_url('admin.php?page=linkdoctor-ai-links&reset_rescan_completed=1');
        wp_safe_redirect($redirect_url);
        exit;
    }

    /**
     * Handle check all links request
     *
     * @return void
     */
    private static function handle_check_all_links(): void
    {
        // Verify nonce
        if (!isset($_GET['_wpnonce']) || !wp_verify_nonce($_GET['_wpnonce'], 'linkdoctor_check_all_links')) {
            wp_die(
                __('Security check failed.', 'linkdoctor-ai'),
                __('Error', 'linkdoctor-ai'),
                ['response' => 403]
            );
        }

        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_die(
                __('You do not have sufficient permissions to perform this action.', 'linkdoctor-ai'),
                __('Permission Denied', 'linkdoctor-ai'),
                ['response' => 403]
            );
        }

        // Get pending links count, scan all pending links
        $pending_count = Scanner::get_pending_count();
        $result = Scanner::run_level1_scan($pending_count > 0 ? $pending_count : 1);

        // Set notice message
        set_transient(
            'linkdoctor_check_notice',
            [
                'type'      => 'check',
                'total'     => $result['total'],
                'by_status' => $result['by_status'],
            ],
            60
        );

        // Redirect back to list page to avoid resubmission
        $redirect_url = admin_url('admin.php?page=linkdoctor-ai-links&check_completed=1');
        wp_safe_redirect($redirect_url);
        exit;
    }

    /**
     * Handle Smart Re-check request
     *
     * @return void
     */
    private static function handle_smart_recheck(): void
    {
        // Verify nonce
        check_admin_referer('linkdoctor_smart_recheck');

        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_die(
                __('You do not have sufficient permissions to perform this action.', 'linkdoctor-ai'),
                __('Permission Denied', 'linkdoctor-ai'),
                ['response' => 403]
            );
        }

        // Execute smart re-check, process all eligible links
        $batch_size = PHP_INT_MAX;
        $result = Scanner::run_smart_recheck($batch_size);

        // Set notice message
        set_transient(
            'linkdoctor_smart_recheck_notice',
            [
                'type'      => 'smart_recheck',
                'total'     => $result['total'],
                'by_status' => $result['by_status'],
            ],
            60
        );

        // Redirect back to list page to avoid resubmission
        $redirect_url = admin_url('admin.php?page=linkdoctor-ai-links&smart_recheck_completed=1');
        wp_safe_redirect($redirect_url);
        exit;
    }

    /**
     * Handle Full Check (one-click health check) request
     *
     * Executes in order:
     * 1. Level 1 check (for all pending links)
     * 2. Smart Re-check (re-check problematic links)
     *
     * @return void
     */
    private static function handle_full_check(): void
    {
        // Verify nonce
        check_admin_referer('linkdoctor_full_check');

        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_die(
                __('You do not have sufficient permissions to perform this action.', 'linkdoctor-ai'),
                __('Permission Denied', 'linkdoctor-ai'),
                ['response' => 403]
            );
        }

        // Step 1: Execute Level 1 check (scan all pending links)
        $pending_count = Scanner::get_pending_count();
        $level1_result = Scanner::run_level1_scan($pending_count > 0 ? $pending_count : 1);

        // Step 2: Execute Smart Re-check (re-check problematic links)
        // Use PHP_INT_MAX to ensure all links needing re-check are processed
        $batch_size = PHP_INT_MAX;
        $recheck_result = Scanner::run_smart_recheck($batch_size);

        // Set notice message
        set_transient(
            'linkdoctor_full_check_notice',
            [
                'type'                => 'full_check',
                'level1_total'        => $level1_result['total'],
                'level1_by_status'    => $level1_result['by_status'],
                'recheck_total'       => $recheck_result['total'],
                'recheck_by_status'   => $recheck_result['by_status'],
            ],
            60
        );

        // Redirect back to list page to avoid repeated execution on refresh
        $redirect_url = admin_url('admin.php?page=linkdoctor-ai-links&full_check_completed=1');
        wp_safe_redirect($redirect_url);
        exit;
    }

    /**
     * Handle Auto-Fix request
     *
     * @return void
     */
    private static function handle_auto_fix(): void
    {
        // Verify nonce
        check_admin_referer('linkdoctor_auto_fix');

        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_die(
                __('You do not have sufficient permissions to perform this action.', 'linkdoctor-ai'),
                __('Permission Denied', 'linkdoctor-ai'),
                ['response' => 403]
            );
        }

        // Execute auto-fix
        $result = AutoFixer::run_manual_auto_fix();

        // Set notice message
        set_transient(
            'linkdoctor_auto_fix_notice',
            [
                'type'           => 'auto_fix',
                'total'          => $result['total'],
                'fixed_redirect' => $result['fixed_redirect'],
                'fixed_wayback'  => $result['fixed_wayback'],
                'fixed_unlink'   => $result['fixed_unlink'],
            ],
            60
        );

        // Get current view and redirect back to list page
        $current_view = isset($_GET['linkdoctor_view']) ? sanitize_key($_GET['linkdoctor_view']) : 'all';
        $redirect_url = admin_url('admin.php?page=linkdoctor-ai-links&linkdoctor_view=' . $current_view . '&auto_fix_completed=1');
        wp_safe_redirect($redirect_url);
        exit;
    }

    /**
     * Handle Unlink action
     *
     * @return void
     */
    private static function handle_unlink_action(): void
    {
        $link_id = intval($_GET['link_id']);

        // Verify nonce
        check_admin_referer('linkdoctor_unlink_' . $link_id);

        // Execute unlink
        $success = Fixer::unlink_link($link_id);

        // Set notice message
        if ($success) {
            set_transient(
                'linkdoctor_action_notice',
                [
                    'type'    => 'success',
                    'message' => __('Link has been unlinked successfully. The anchor text is preserved.', 'linkdoctor-ai'),
                ],
                60
            );
        } else {
            set_transient(
                'linkdoctor_action_notice',
                [
                    'type'    => 'error',
                    'message' => __('Failed to unlink. The link may not exist or the post content could not be updated.', 'linkdoctor-ai'),
                ],
                60
            );
        }

        // Redirect back to list page
        $redirect_url = admin_url('admin.php?page=linkdoctor-ai-links&action_completed=1');
        wp_safe_redirect($redirect_url);
        exit;
    }

    /**
     * Handle Use Wayback action
     *
     * @return void
     */
    private static function handle_use_wayback_action(): void
    {
        $link_id = intval($_GET['link_id']);

        // Verify nonce
        check_admin_referer('linkdoctor_use_wayback_' . $link_id);

        // Execute Wayback replacement (using WaybackService, mode is manual)
        $success = WaybackService::apply_wayback($link_id, WaybackService::MODE_MANUAL);

        // Set notice message
        if ($success) {
            set_transient(
                'linkdoctor_action_notice',
                [
                    'type'    => 'success',
                    'message' => __('Link has been replaced with Wayback Machine snapshot successfully.', 'linkdoctor-ai'),
                ],
                60
            );
        } else {
            set_transient(
                'linkdoctor_action_notice',
                [
                    'type'    => 'error',
                    'message' => __('Failed to apply Wayback snapshot. No snapshot available or the post could not be updated.', 'linkdoctor-ai'),
                ],
                60
            );
        }

        // Redirect back to list page
        $redirect_url = admin_url('admin.php?page=linkdoctor-ai-links&action_completed=1');
        wp_safe_redirect($redirect_url);
        exit;
    }

    /**
     * Handle Fix Redirect action
     *
     * @return void
     */
    private static function handle_fix_redirect_action(): void
    {
        $link_id = intval($_GET['link_id']);

        // Verify nonce
        check_admin_referer('linkdoctor_fix_redirect_' . $link_id);

        // Execute redirect fix
        $success = Fixer::fix_redirect($link_id);

        // Set notice message
        if ($success) {
            set_transient(
                'linkdoctor_action_notice',
                [
                    'type'    => 'success',
                    'message' => __('Link has been updated to the final redirect URL successfully.', 'linkdoctor-ai'),
                ],
                60
            );
        } else {
            set_transient(
                'linkdoctor_action_notice',
                [
                    'type'    => 'error',
                    'message' => __('Failed to fix redirect. No final URL available or the post could not be updated.', 'linkdoctor-ai'),
                ],
                60
            );
        }

        // Redirect back to list page
        $redirect_url = admin_url('admin.php?page=linkdoctor-ai-links&action_completed=1');
        wp_safe_redirect($redirect_url);
        exit;
    }

    /**
     * Render links list page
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

        // Display notices
        self::display_scan_notice();
        self::display_check_notice();
        self::display_smart_recheck_notice();
        self::display_full_check_notice();
        self::display_auto_fix_notice();
        self::display_action_notice();
        self::display_reset_rescan_notice();

        // Get current view
        $current_view = isset($_GET['linkdoctor_view']) ? sanitize_key($_GET['linkdoctor_view']) : 'all';
        if (!array_key_exists($current_view, self::VIEW_GROUPS)) {
            $current_view = 'all';
        }

        // Get pagination parameters
        $paged = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $offset = ($paged - 1) * self::PER_PAGE;

        // Get sorting parameters
        $orderby = isset($_GET['orderby']) ? sanitize_key($_GET['orderby']) : 'id';
        $order = isset($_GET['order']) ? strtoupper(sanitize_key($_GET['order'])) : 'ASC';
        $order = ($order === 'DESC') ? 'DESC' : 'ASC';

        // Get links data based on current view (with sorting support)
        $links = LinkRepository::get_links_by_group($current_view, self::PER_PAGE, $offset, $orderby, $order);
        $total_links = LinkRepository::count_links_by_group($current_view);
        $total_pages = ceil($total_links / self::PER_PAGE);

        // Get status statistics
        $status_counts = LinkRepository::get_status_counts();
        $pending_count = LinkRepository::count_links_for_scan();

        // Calculate group counts
        $group_counts = [];
        foreach (array_keys(self::VIEW_GROUPS) as $group) {
            $group_counts[$group] = LinkRepository::count_links_by_group($group);
        }

        // Generate scan button URL
        $scan_url = wp_nonce_url(
            admin_url('admin.php?page=linkdoctor-ai-links&linkdoctor_scan_all=1'),
            'linkdoctor_scan_all'
        );

        // Generate Full Check (one-click health check) button URL
        $full_check_url = wp_nonce_url(
            admin_url('admin.php?page=linkdoctor-ai-links&linkdoctor_full_check=1'),
            'linkdoctor_full_check'
        );

        // Generate Auto-Fix button URL
        $auto_fix_url = wp_nonce_url(
            admin_url('admin.php?page=linkdoctor-ai-links&linkdoctor_auto_fix=1&linkdoctor_view=' . $current_view),
            'linkdoctor_auto_fix'
        );

        // Generate reset and rescan button URL
        $reset_rescan_url = wp_nonce_url(
            admin_url('admin.php?page=linkdoctor-ai-links&linkdoctor_reset_rescan=1'),
            'linkdoctor_reset_rescan'
        );

        ?>
        <div class="wrap linkdoctor-ai-links">
            <h1 class="wp-heading-inline">
                <span class="dashicons dashicons-admin-links" style="font-size: 26px; width: 26px; height: 26px; margin-right: 8px;"></span>
                <?php esc_html_e('LinkDoctor AI - Links', 'linkdoctor-ai'); ?>
            </h1>

            <a href="<?php echo esc_url($scan_url); ?>" class="page-title-action" onclick="return confirm('<?php esc_attr_e('This will scan all published posts and pages for links. Continue?', 'linkdoctor-ai'); ?>');">
                <?php esc_html_e('Scan All Published Posts', 'linkdoctor-ai'); ?>
            </a>

            <!-- Run Full Check (one-click health check) button -->
            <a href="<?php echo esc_url($full_check_url); ?>" class="page-title-action button-primary linkdoctor-full-check-btn" style="background: #135e96; color: #fff; border-color: #135e96; font-weight: 600;" onclick="return confirm('<?php esc_attr_e('This will check all links, then Smart Re-check on problematic links. This may take a while. Continue?', 'linkdoctor-ai'); ?>');">
                <?php esc_html_e('Run Full Check', 'linkdoctor-ai'); ?>
            </a>

            <a href="<?php echo esc_url($auto_fix_url); ?>" class="page-title-action" style="background: #00a32a; color: #fff; border-color: #00a32a;" onclick="return confirm('<?php esc_attr_e('This will run auto-fix based on your settings (redirect, wayback, unlink). Continue?', 'linkdoctor-ai'); ?>');">
                <?php esc_html_e('Run Auto-Fix Now', 'linkdoctor-ai'); ?>
            </a>

            <a href="<?php echo esc_url($reset_rescan_url); ?>" class="page-title-action" style="background: #8B0000; color: #fff; border-color: #8B0000;" onclick="return confirm('<?php esc_attr_e('⚠️ WARNING: This will DELETE ALL link records and re-scan from wp_posts. This action cannot be undone! Continue?', 'linkdoctor-ai'); ?>');">
                <?php esc_html_e('Reset & Re-scan', 'linkdoctor-ai'); ?>
            </a>

            <hr class="wp-header-end">

            <!-- Tab view navigation -->
            <nav class="nav-tab-wrapper wp-clearfix" style="margin-bottom: 20px;">
                <?php foreach (self::VIEW_GROUPS as $group_key => $group_label) : ?>
                    <?php
                    $tab_url = add_query_arg([
                        'page'             => 'linkdoctor-ai-links',
                        'linkdoctor_view'  => $group_key,
                    ], admin_url('admin.php'));
                    $is_active = ($current_view === $group_key);
                    $count = $group_counts[$group_key] ?? 0;
                    ?>
                    <a href="<?php echo esc_url($tab_url); ?>" 
                       class="nav-tab <?php echo $is_active ? 'nav-tab-active' : ''; ?>">
                        <?php echo esc_html($group_label); ?>
                        <span class="count" style="margin-left: 4px; background: <?php echo $is_active ? '#fff' : '#f0f0f1'; ?>; padding: 2px 6px; border-radius: 10px; font-size: 11px;">
                            <?php echo esc_html(number_format_i18n($count)); ?>
                        </span>
                    </a>
                <?php endforeach; ?>
            </nav>

            <!-- Statistics info -->
            <div class="linkdoctor-stats" style="background: #fff; padding: 15px 20px; margin: 20px 0; border-radius: 6px; box-shadow: 0 1px 3px rgba(0,0,0,0.08);">
                <span style="margin-right: 20px;">
                    <strong><?php esc_html_e('Total Links:', 'linkdoctor-ai'); ?></strong>
                    <?php echo esc_html(number_format_i18n(LinkRepository::count_all())); ?>
                </span>
                <span style="margin-right: 20px;">
                    <strong><?php esc_html_e('Pending Check:', 'linkdoctor-ai'); ?></strong>
                    <span style="color: #666;"><?php echo esc_html(number_format_i18n($pending_count)); ?></span>
                </span>
                <span style="margin-right: 20px;">
                    <strong><?php esc_html_e('OK:', 'linkdoctor-ai'); ?></strong>
                    <span style="color: #155724;"><?php echo esc_html(number_format_i18n($status_counts['ok'] ?? 0)); ?></span>
                </span>
                <span style="margin-right: 20px;">
                    <strong><?php esc_html_e('Redirect:', 'linkdoctor-ai'); ?></strong>
                    <span style="color: #856404;"><?php echo esc_html(number_format_i18n($status_counts['redirect'] ?? 0)); ?></span>
                </span>
                <span style="margin-right: 20px;">
                    <strong><?php esc_html_e('Broken:', 'linkdoctor-ai'); ?></strong>
                    <span style="color: #721c24;">
                        <?php
                        $broken_count = ($status_counts['broken_404'] ?? 0)
                            + ($status_counts['broken_410'] ?? 0)
                            + ($status_counts['broken_4xx'] ?? 0)
                            + ($status_counts['dns_failed'] ?? 0)
                            + ($status_counts['ssl_error'] ?? 0)
                            + ($status_counts['connection_failed'] ?? 0)
                            + ($status_counts['network_error'] ?? 0);
                        echo esc_html(number_format_i18n($broken_count));
                        ?>
                    </span>
                </span>
                <span style="margin-right: 20px;">
                    <strong><?php esc_html_e('Probation:', 'linkdoctor-ai'); ?></strong>
                    <span style="color: #856404;">
                        <?php
                        $probation_count = ($status_counts['probation_5xx'] ?? 0)
                            + ($status_counts['probation_timeout'] ?? 0);
                        echo esc_html(number_format_i18n($probation_count));
                        ?>
                    </span>
                </span>
                <span style="margin-right: 20px;">
                    <strong><?php esc_html_e('Fixed:', 'linkdoctor-ai'); ?></strong>
                    <span style="color: #0073aa;">
                        <?php
                        $fixed_count = ($status_counts['unlinked'] ?? 0)
                            + ($status_counts['fixed_wayback'] ?? 0)
                            + ($status_counts['fixed_wayback_auto'] ?? 0)
                            + ($status_counts['fixed_redirect'] ?? 0)
                            + ($status_counts['fixed_unlinked'] ?? 0)
                            + ($status_counts['fixed_unlinked_auto'] ?? 0);
                        echo esc_html(number_format_i18n($fixed_count));
                        ?>
                    </span>
                </span>
            </div>

            <?php if (empty($links)) : ?>
                <div class="notice notice-info" style="margin-top: 20px;">
                    <p>
                        <?php if ($current_view === 'all') : ?>
                            <?php esc_html_e('No links found. Click "Scan All Published Posts" to extract links from your content.', 'linkdoctor-ai'); ?>
                        <?php else : ?>
                            <?php
                            printf(
                                /* translators: %s: view name */
                                esc_html__('No links found in the "%s" category.', 'linkdoctor-ai'),
                                esc_html(self::VIEW_GROUPS[$current_view])
                            );
                            ?>
                        <?php endif; ?>
                    </p>
                </div>
            <?php else : ?>
                <!-- Links table -->
                <table class="wp-list-table widefat fixed striped" style="margin-top: 20px;">
                    <thead>
                        <tr>
                            <th scope="col" style="width: 4%;" class="sortable <?php echo ($orderby === 'id') ? 'sorted' : ''; ?> <?php echo strtolower($order); ?>">
                                <?php
                                $id_sort_order = ($orderby === 'id' && $order === 'ASC') ? 'desc' : 'asc';
                                $id_sort_url = add_query_arg([
                                    'orderby'         => 'id',
                                    'order'           => $id_sort_order,
                                    'paged'           => 1,
                                    'linkdoctor_view' => $current_view,
                                ]);
                                ?>
                                <a href="<?php echo esc_url($id_sort_url); ?>">
                                    <span><?php esc_html_e('ID', 'linkdoctor-ai'); ?></span>
                                    <span class="sorting-indicators">
                                        <span class="sorting-indicator asc" aria-hidden="true"></span>
                                        <span class="sorting-indicator desc" aria-hidden="true"></span>
                                    </span>
                                </a>
                            </th>
                            <th scope="col" style="width: 14%;"><?php esc_html_e('Post', 'linkdoctor-ai'); ?></th>
                            <th scope="col" style="width: 20%;"><?php esc_html_e('URL', 'linkdoctor-ai'); ?></th>
                            <th scope="col" style="width: 10%;"><?php esc_html_e('Domain', 'linkdoctor-ai'); ?></th>
                            <th scope="col" style="width: 8%;"><?php esc_html_e('Status', 'linkdoctor-ai'); ?></th>
                            <th scope="col" style="width: 6%;"><?php esc_html_e('HTTP', 'linkdoctor-ai'); ?></th>
                            <th scope="col" style="width: 14%;"><?php esc_html_e('Last Checked', 'linkdoctor-ai'); ?></th>
                            <th scope="col" style="width: 24%;"><?php esc_html_e('Actions', 'linkdoctor-ai'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($links as $link) : ?>
                            <tr>
                                <td><?php echo esc_html($link['id']); ?></td>
                                <td>
                                    <?php
                                    $edit_link = get_edit_post_link($link['post_id']);
                                    $post_title = !empty($link['post_title']) ? $link['post_title'] : __('(No title)', 'linkdoctor-ai');

                                    if ($edit_link) {
                                        echo '<a href="' . esc_url($edit_link) . '" target="_blank">' . esc_html(self::truncate_text($post_title, 25)) . '</a>';
                                    } else {
                                        echo esc_html(self::truncate_text($post_title, 25));
                                    }
                                    ?>
                                    <br>
                                    <small style="color: #666;">
                                        <?php echo esc_html($link['post_type']); ?> #<?php echo esc_html($link['post_id']); ?>
                                    </small>
                                </td>
                                <td>
                                    <a href="<?php echo esc_url($link['url']); ?>" target="_blank" rel="noopener noreferrer" title="<?php echo esc_attr($link['url']); ?>">
                                        <?php echo esc_html(self::truncate_url($link['url'], 35)); ?>
                                    </a>
                                    <?php if (!empty($link['anchor_text'])) : ?>
                                        <br>
                                        <small style="color: #666;">
                                            <?php esc_html_e('Anchor:', 'linkdoctor-ai'); ?>
                                            <?php echo esc_html(self::truncate_text($link['anchor_text'], 25)); ?>
                                        </small>
                                    <?php endif; ?>
                                    <?php if (!empty($link['redirect_final_url']) && $link['redirect_final_url'] !== $link['url']) : ?>
                                        <br>
                                        <small style="color: #856404;">
                                            → <?php echo esc_html(self::truncate_url($link['redirect_final_url'], 30)); ?>
                                        </small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($link['is_internal']) : ?>
                                        <span class="dashicons dashicons-admin-home" title="<?php esc_attr_e('Internal', 'linkdoctor-ai'); ?>" style="color: #2271b1;"></span>
                                    <?php else : ?>
                                        <span class="dashicons dashicons-external" title="<?php esc_attr_e('External', 'linkdoctor-ai'); ?>" style="color: #666;"></span>
                                    <?php endif; ?>
                                    <?php echo esc_html(self::truncate_text($link['domain'], 12)); ?>
                                </td>
                                <td>
                                    <?php echo self::render_status_badge($link['status']); ?>
                                    <?php if (!empty($link['error_type'])) : ?>
                                        <br>
                                        <small style="color: #721c24;"><?php echo esc_html($link['error_type']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                    if (!empty($link['http_code'])) {
                                        $code_color = '#666';
                                        if ($link['http_code'] >= 200 && $link['http_code'] < 300) {
                                            $code_color = '#155724';
                                        } elseif ($link['http_code'] >= 300 && $link['http_code'] < 400) {
                                            $code_color = '#856404';
                                        } elseif ($link['http_code'] >= 400) {
                                            $code_color = '#721c24';
                                        }
                                        echo '<span style="color: ' . esc_attr($code_color) . '; font-weight: 600;">' . esc_html($link['http_code']) . '</span>';
                                    } else {
                                        echo '<span style="color: #999;">—</span>';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php
                                    if (!empty($link['last_checked_at']) && $link['last_checked_at'] !== '0000-00-00 00:00:00') {
                                        echo esc_html(self::get_time_ago_english(strtotime($link['last_checked_at'])));
                                        echo '<br><small style="color: #666;">' . esc_html($link['last_checked_at']) . '</small>';
                                    } else {
                                        echo '<span style="color: #999;">Not checked yet</span>';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php echo self::render_action_buttons($link); ?>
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
                                    _n('%s item', '%s items', $total_links, 'linkdoctor-ai'),
                                    number_format_i18n($total_links)
                                );
                                ?>
                            </span>
                            <span class="pagination-links">
                                <?php
                                // Build base URL preserving sort and view parameters
                                $base_url = add_query_arg([
                                    'orderby'         => $orderby,
                                    'order'           => strtolower($order),
                                    'linkdoctor_view' => $current_view,
                                    'paged'           => '%#%',
                                ]);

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
     * Render action buttons
     *
     * @param array $link Link record
     *
     * @return string HTML
     */
    private static function render_action_buttons(array $link): string
    {
        $buttons = [];
        $link_id = (int) $link['id'];
        $post_id = (int) $link['post_id'];
        $status = $link['status'];

        // Edit Post button
        $edit_link = get_edit_post_link($post_id);
        if ($edit_link) {
            $buttons[] = sprintf(
                '<a href="%s" class="button button-small" target="_blank" title="%s">%s</a>',
                esc_url($edit_link),
                esc_attr__('Edit Post', 'linkdoctor-ai'),
                esc_html__('Edit', 'linkdoctor-ai')
            );
        }

        // Open URL button
        $buttons[] = sprintf(
            '<a href="%s" class="button button-small" target="_blank" rel="noopener noreferrer" title="%s">%s</a>',
            esc_url($link['url']),
            esc_attr__('Open URL in new tab', 'linkdoctor-ai'),
            esc_html__('Open', 'linkdoctor-ai')
        );

        // List of fixed statuses
        $fixed_statuses = [
            'unlinked',
            'fixed_wayback',
            'fixed_wayback_auto',
            'fixed_redirect',
            'fixed_unlinked',
            'fixed_unlinked_auto',
        ];

        // If link is already fixed, don't show repair buttons
        if (!in_array($status, $fixed_statuses, true)) {
            // If redirect link, show Fix Redirect button
            if ($status === 'redirect' && !empty($link['redirect_final_url']) && in_array($link['http_code'], [301, 308], true)) {
                $fix_redirect_url = wp_nonce_url(
                    admin_url('admin.php?page=linkdoctor-ai-links&linkdoctor_action=fix_redirect&link_id=' . $link_id),
                    'linkdoctor_fix_redirect_' . $link_id
                );
                $buttons[] = sprintf(
                    '<a href="%s" class="button button-small" style="background: #00a32a; color: #fff; border-color: #00a32a;" onclick="return confirm(\'%s\');" title="%s">%s</a>',
                    esc_url($fix_redirect_url),
                    esc_attr__('This will update the URL to the final redirect destination. Continue?', 'linkdoctor-ai'),
                    esc_attr__('Update to final URL', 'linkdoctor-ai'),
                    esc_html__('Fix Redirect', 'linkdoctor-ai')
                );
            }

            // Unlink button
            $unlink_url = wp_nonce_url(
                admin_url('admin.php?page=linkdoctor-ai-links&linkdoctor_action=unlink&link_id=' . $link_id),
                'linkdoctor_unlink_' . $link_id
            );
            $buttons[] = sprintf(
                '<a href="%s" class="button button-small" style="color: #b32d2e;" onclick="return confirm(\'%s\');" title="%s">%s</a>',
                esc_url($unlink_url),
                esc_attr__('This will remove the hyperlink but keep the anchor text. Continue?', 'linkdoctor-ai'),
                esc_attr__('Remove hyperlink, keep text', 'linkdoctor-ai'),
                esc_html__('Unlink', 'linkdoctor-ai')
            );

            // Use Wayback button (highlighted only for broken links)
            $wayback_url = wp_nonce_url(
                admin_url('admin.php?page=linkdoctor-ai-links&linkdoctor_action=use_wayback&link_id=' . $link_id),
                'linkdoctor_use_wayback_' . $link_id
            );

            $is_broken = in_array($status, self::BROKEN_STATUSES, true);
            $wayback_style = $is_broken ? 'background: #0073aa; color: #fff; border-color: #0073aa;' : '';

            $buttons[] = sprintf(
                '<a href="%s" class="button button-small" style="%s" onclick="return confirm(\'%s\');" title="%s">%s</a>',
                esc_url($wayback_url),
                esc_attr($wayback_style),
                esc_attr__('This will try to replace the URL with a Wayback Machine snapshot. Continue?', 'linkdoctor-ai'),
                esc_attr__('Replace with Wayback Machine snapshot', 'linkdoctor-ai'),
                esc_html__('Wayback', 'linkdoctor-ai')
            );
        } else {
            // Show fixed indicator
            $fixed_labels = [
                'unlinked'           => __('Unlinked', 'linkdoctor-ai'),
                'fixed_wayback'      => __('Fixed (Wayback)', 'linkdoctor-ai'),
                'fixed_wayback_auto' => __('Auto-Fixed (Wayback)', 'linkdoctor-ai'),
                'fixed_redirect'     => __('Fixed (Redirect)', 'linkdoctor-ai'),
                'fixed_unlinked'     => __('Unlinked', 'linkdoctor-ai'),
                'fixed_unlinked_auto' => __('Auto-Unlinked', 'linkdoctor-ai'),
            ];

            $fixed_label = $fixed_labels[$status] ?? __('Fixed', 'linkdoctor-ai');

            $buttons[] = sprintf(
                '<span style="color: #0073aa; font-style: italic;">✓ %s</span>',
                esc_html($fixed_label)
            );
        }

        return '<div style="display: flex; gap: 4px; flex-wrap: wrap; align-items: center;">' . implode('', $buttons) . '</div>';
    }

    /**
     * Display scan completed notice
     *
     * @return void
     */
    private static function display_scan_notice(): void
    {
        $notice = get_transient('linkdoctor_scan_notice');

        if ($notice) {
            delete_transient('linkdoctor_scan_notice');
            ?>
            <div class="notice notice-success is-dismissible">
                <p>
                    <?php
                    printf(
                        /* translators: 1: number of posts, 2: number of links */
                        esc_html__('Scan completed! Scanned %1$s posts/pages, extracted %2$s links.', 'linkdoctor-ai'),
                        '<strong>' . esc_html(number_format_i18n($notice['posts_count'])) . '</strong>',
                        '<strong>' . esc_html(number_format_i18n($notice['links_count'])) . '</strong>'
                    );
                    ?>
                </p>
            </div>
            <?php
        }
    }

    /**
     * Display check completed notice
     *
     * @return void
     */
    private static function display_check_notice(): void
    {
        $notice = get_transient('linkdoctor_check_notice');

        if ($notice) {
            delete_transient('linkdoctor_check_notice');

            // Build status statistics string
            $status_parts = [];
            if (!empty($notice['by_status'])) {
                foreach ($notice['by_status'] as $status => $count) {
                    $status_parts[] = sprintf('%s: %d', $status, $count);
                }
            }
            $status_str = implode(', ', $status_parts);

            ?>
            <div class="notice notice-success is-dismissible">
                <p>
                    <strong><?php esc_html_e('Link Check:', 'linkdoctor-ai'); ?></strong>
                    <?php
                    printf(
                        /* translators: %d: number of links checked */
                        esc_html__('Checked %d links.', 'linkdoctor-ai'),
                        $notice['total']
                    );

                    if (!empty($status_str)) {
                        echo ' <span style="color: #666;">(' . esc_html($status_str) . ')</span>';
                    }
                    ?>
                </p>
            </div>
            <?php
        }
    }

    /**
     * Display Smart Re-check completed notice
     *
     * @return void
     */
    private static function display_smart_recheck_notice(): void
    {
        $notice = get_transient('linkdoctor_smart_recheck_notice');

        if ($notice) {
            delete_transient('linkdoctor_smart_recheck_notice');

            // Build status statistics string
            $status_parts = [];
            if (!empty($notice['by_status'])) {
                foreach ($notice['by_status'] as $status => $count) {
                    $status_parts[] = sprintf('%s: %d', $status, $count);
                }
            }
            $status_str = implode(', ', $status_parts);

            ?>
            <div class="notice notice-success is-dismissible">
                <p>
                    <strong><?php esc_html_e('Smart Re-check:', 'linkdoctor-ai'); ?></strong>
                    <?php
                    printf(
                        /* translators: %d: number of links checked */
                        esc_html__('Re-checked %d problematic links with browser-like settings.', 'linkdoctor-ai'),
                        $notice['total']
                    );

                    if (!empty($status_str)) {
                        echo ' <span style="color: #666;">(' . esc_html($status_str) . ')</span>';
                    }
                    ?>
                </p>
            </div>
            <?php
        }
    }

    /**
     * Display Full Check (one-click health check) completed notice
     *
     * @return void
     */
    private static function display_full_check_notice(): void
    {
        $notice = get_transient('linkdoctor_full_check_notice');

        if ($notice) {
            delete_transient('linkdoctor_full_check_notice');

            // Build Level 1 status statistics string
            $level1_status_parts = [];
            if (!empty($notice['level1_by_status'])) {
                foreach ($notice['level1_by_status'] as $status => $count) {
                    $level1_status_parts[] = sprintf('%s: %d', $status, $count);
                }
            }
            $level1_status_str = implode(', ', $level1_status_parts);

            // Build Re-check status statistics string
            $recheck_status_parts = [];
            if (!empty($notice['recheck_by_status'])) {
                foreach ($notice['recheck_by_status'] as $status => $count) {
                    $recheck_status_parts[] = sprintf('%s: %d', $status, $count);
                }
            }
            $recheck_status_str = implode(', ', $recheck_status_parts);

            ?>
            <div class="notice notice-success is-dismissible">
                <p>
                    <strong><?php esc_html_e('Full Check Finished!', 'linkdoctor-ai'); ?></strong>
                    <?php
                    printf(
                        /* translators: 1: checked count, 2: Smart Re-check count */
                        esc_html__('Checked %1$d links, Smart Re-check re-checked %2$d links.', 'linkdoctor-ai'),
                        $notice['level1_total'],
                        $notice['recheck_total']
                    );
                    ?>
                </p>
                <?php if (!empty($level1_status_str) || !empty($recheck_status_str)) : ?>
                    <p style="color: #666; margin-top: 5px;">
                        <?php if (!empty($level1_status_str)) : ?>
                            <span style="margin-right: 15px;">
                                <strong><?php esc_html_e('Check:', 'linkdoctor-ai'); ?></strong>
                                <?php echo esc_html($level1_status_str); ?>
                            </span>
                        <?php endif; ?>
                        <?php if (!empty($recheck_status_str)) : ?>
                            <span>
                                <strong><?php esc_html_e('Re-check:', 'linkdoctor-ai'); ?></strong>
                                <?php echo esc_html($recheck_status_str); ?>
                            </span>
                        <?php endif; ?>
                    </p>
                <?php endif; ?>
            </div>
            <?php
        }
    }

    /**
     * Display Auto-Fix completed notice
     *
     * @return void
     */
    private static function display_auto_fix_notice(): void
    {
        $notice = get_transient('linkdoctor_auto_fix_notice');

        if ($notice) {
            delete_transient('linkdoctor_auto_fix_notice');

            ?>
            <div class="notice notice-success is-dismissible">
                <p>
                    <strong><?php esc_html_e('Auto-Fix:', 'linkdoctor-ai'); ?></strong>
                    <?php
                    printf(
                        /* translators: %d: total number of links fixed */
                        esc_html__('Processed %d links.', 'linkdoctor-ai'),
                        $notice['total']
                    );
                    ?>
                    <span style="color: #666;">
                        (<?php
                        printf(
                            /* translators: 1: redirect fixes, 2: wayback fixes, 3: unlink fixes */
                            esc_html__('Redirect: %1$d, Wayback: %2$d, Unlinked: %3$d', 'linkdoctor-ai'),
                            $notice['fixed_redirect'],
                            $notice['fixed_wayback'],
                            $notice['fixed_unlink']
                        );
                        ?>)
                    </span>
                </p>
            </div>
            <?php
        }
    }

    /**
     * Display action result notice
     *
     * @return void
     */
    private static function display_action_notice(): void
    {
        $notice = get_transient('linkdoctor_action_notice');

        if ($notice) {
            delete_transient('linkdoctor_action_notice');

            $notice_class = ($notice['type'] === 'success') ? 'notice-success' : 'notice-error';
            ?>
            <div class="notice <?php echo esc_attr($notice_class); ?> is-dismissible">
                <p>
                    <strong><?php esc_html_e('LinkDoctor:', 'linkdoctor-ai'); ?></strong>
                    <?php echo esc_html($notice['message']); ?>
                </p>
            </div>
            <?php
        }
    }

    /**
     * Display reset and rescan completed notice
     *
     * @return void
     */
    private static function display_reset_rescan_notice(): void
    {
        $notice = get_transient('linkdoctor_reset_rescan_notice');

        if ($notice) {
            delete_transient('linkdoctor_reset_rescan_notice');
            ?>
            <div class="notice notice-success is-dismissible">
                <p>
                    <strong><?php esc_html_e('LinkDoctor AI:', 'linkdoctor-ai'); ?></strong>
                    <?php
                    printf(
                        /* translators: 1: posts count, 2: links count */
                        esc_html__('Reset complete! Scanned %1$s posts/pages and extracted %2$s links. All previous link records have been cleared.', 'linkdoctor-ai'),
                        '<strong>' . esc_html(number_format_i18n($notice['posts_count'])) . '</strong>',
                        '<strong>' . esc_html(number_format_i18n($notice['links_count'])) . '</strong>'
                    );
                    ?>
                </p>
            </div>
            <?php
        }
    }

    /**
     * Render status badge
     *
     * @param string $status Status
     *
     * @return string HTML
     */
    private static function render_status_badge(string $status): string
    {
        $styles = [
            'pending'             => 'background: #f0f0f0; color: #666;',
            'ok'                  => 'background: #d4edda; color: #155724;',
            'redirect'            => 'background: #fff3cd; color: #856404;',
            'broken_404'          => 'background: #f8d7da; color: #721c24;',
            'broken_410'          => 'background: #f8d7da; color: #721c24;',
            'broken_4xx'          => 'background: #f8d7da; color: #721c24;',
            'probation_5xx'       => 'background: #f8d7da; color: #721c24;',
            'probation_timeout'   => 'background: #fff3cd; color: #856404;',
            'probation_dns'       => 'background: #fff3cd; color: #856404;',
            'dns_failed'          => 'background: #f8d7da; color: #721c24;',
            'ssl_error'           => 'background: #f8d7da; color: #721c24;',
            'connection_failed'   => 'background: #f8d7da; color: #721c24;',
            'network_error'       => 'background: #f8d7da; color: #721c24;',
            'unknown'             => 'background: #e2e3e5; color: #383d41;',
            'unlinked'            => 'background: #cce5ff; color: #004085;',
            'fixed_wayback'       => 'background: #cce5ff; color: #004085;',
            'fixed_wayback_auto'  => 'background: #cce5ff; color: #004085;',
            'fixed_redirect'      => 'background: #cce5ff; color: #004085;',
            'fixed_unlinked'      => 'background: #cce5ff; color: #004085;',
            'fixed_unlinked_auto' => 'background: #cce5ff; color: #004085;',
            'suspicious_redirect' => 'background: #fff3cd; color: #856404;',
            'suspicious_soft_404' => 'background: #fff3cd; color: #856404;',
            'suspicious_content_mismatch' => 'background: #fff3cd; color: #856404;',
        ];

        $style = $styles[$status] ?? $styles['pending'];

        // Simplified display text
        $display_text = self::get_status_display_text($status);

        return sprintf(
            '<span style="display: inline-block; padding: 2px 8px; border-radius: 3px; font-size: 11px; %s">%s</span>',
            esc_attr($style),
            esc_html($display_text)
        );
    }

    /**
     * Get status display text
     *
     * @param string $status Status
     *
     * @return string Display text
     */
    private static function get_status_display_text(string $status): string
    {
        $texts = [
            'pending'             => 'PENDING',
            'ok'                  => 'OK',
            'redirect'            => 'REDIRECT',
            'broken_404'          => '404',
            'broken_410'          => '410',
            'broken_4xx'          => '4XX',
            'probation_5xx'       => '5XX',
            'probation_timeout'   => 'TIMEOUT',
            'probation_dns'       => 'DNS PROB',
            'dns_failed'          => 'DNS',
            'ssl_error'           => 'SSL',
            'connection_failed'   => 'CONN',
            'network_error'       => 'NET',
            'unknown'             => '???',
            'unlinked'            => 'UNLINKED',
            'fixed_wayback'       => 'WAYBACK',
            'fixed_wayback_auto'  => 'AUTO-WB',
            'fixed_redirect'      => 'FIXED-301',
            'fixed_unlinked'      => 'UNLINKED',
            'fixed_unlinked_auto' => 'AUTO-UNL',
            'suspicious_redirect' => 'SUS-REDIR',
            'suspicious_soft_404' => 'SOFT-404',
            'suspicious_content_mismatch' => 'MISMATCH',
        ];

        return $texts[$status] ?? strtoupper($status);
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
