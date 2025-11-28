<?php
/**
 * Settings Page Class
 *
 * Admin plugin settings interface
 *
 * @package LinkDoctorAI\Admin
 */

namespace LinkDoctorAI\Admin;

use LinkDoctorAI\Services\Settings;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class SettingsPage
 * 
 * Handles settings page rendering and saving
 */
class SettingsPage
{
    /**
     * Initialize
     *
     * @return void
     */
    public static function init(): void
    {
        add_action('admin_init', [__CLASS__, 'handle_save_settings']);
    }

    /**
     * Handle settings save
     *
     * @return void
     */
    public static function handle_save_settings(): void
    {
        // Check if on correct page
        if (!isset($_GET['page']) || $_GET['page'] !== 'linkdoctor-ai-settings') {
            return;
        }

        // Check if form submitted
        if (!isset($_POST['linkdoctor_save_settings'])) {
            return;
        }

        // Verify nonce
        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce($_POST['_wpnonce'], 'linkdoctor_save_settings')) {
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

        // Save auto-fix redirect setting
        $auto_fix_redirect = isset($_POST['linkdoctor_auto_fix_redirect']) ? 1 : 0;
        Settings::update_option(Settings::KEY_AUTO_FIX_REDIRECT, $auto_fix_redirect);

        // Save auto-fix wayback setting
        $auto_fix_wayback = isset($_POST['linkdoctor_auto_fix_wayback']) ? 1 : 0;
        Settings::update_option(Settings::KEY_AUTO_FIX_WAYBACK, $auto_fix_wayback);

        // Save batch size setting
        $batch_size = isset($_POST['linkdoctor_auto_fix_batch_size']) ? intval($_POST['linkdoctor_auto_fix_batch_size']) : Settings::DEFAULT_BATCH_SIZE;
        if ($batch_size < 1) {
            $batch_size = 1;
        } elseif ($batch_size > 100) {
            $batch_size = 100;
        }
        Settings::update_option(Settings::KEY_AUTO_FIX_BATCH_SIZE, $batch_size);

        // Save scan scope: post types
        $submitted_types = isset($_POST['linkdoctor_scan_post_types']) && is_array($_POST['linkdoctor_scan_post_types'])
            ? $_POST['linkdoctor_scan_post_types']
            : [];
        $allowed_types = array_keys(get_post_types(['public' => true], 'names'));
        $allowed_types = array_diff($allowed_types, ['attachment']);
        $clean_types = array_values(array_intersect(
            array_map('sanitize_key', $submitted_types),
            $allowed_types
        ));
        if (empty($clean_types)) {
            $clean_types = Settings::DEFAULT_SCAN_POST_TYPES;
        }
        Settings::update_option(Settings::KEY_SCAN_POST_TYPES, $clean_types);

        // Save scan scope: post statuses
        $submitted_statuses = isset($_POST['linkdoctor_scan_post_statuses']) && is_array($_POST['linkdoctor_scan_post_statuses'])
            ? $_POST['linkdoctor_scan_post_statuses']
            : [];
        $allowed_statuses = Settings::get_allowed_post_statuses();
        $clean_statuses = array_values(array_intersect(
            array_map('sanitize_key', $submitted_statuses),
            $allowed_statuses
        ));
        if (empty($clean_statuses)) {
            $clean_statuses = Settings::DEFAULT_SCAN_POST_STATUSES;
        }
        Settings::update_option(Settings::KEY_SCAN_POST_STATUSES, $clean_statuses);

        // Set success notice
        set_transient(
            'linkdoctor_settings_notice',
            [
                'type'    => 'success',
                'message' => __('Settings saved successfully.', 'linkdoctor-ai'),
            ],
            60
        );

        // Redirect back to settings page
        wp_safe_redirect(admin_url('admin.php?page=linkdoctor-ai-settings&settings_saved=1'));
        exit;
    }

    /**
     * Render settings page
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
        self::display_settings_notice();

        // Get current settings
        $settings = Settings::get_all_auto_fix_settings();
        $scan_scope = Settings::get_scan_scope_settings();

        // Get available post types (exclude attachment)
        $available_post_types = get_post_types(['public' => true], 'objects');
        unset($available_post_types['attachment']);

        // Get allowed post statuses
        $available_statuses = Settings::get_allowed_post_statuses();

        ?>
        <div class="wrap linkdoctor-ai-settings">
            <h1 class="wp-heading-inline">
                <span class="dashicons dashicons-admin-generic" style="font-size: 26px; width: 26px; height: 26px; margin-right: 8px;"></span>
                <?php esc_html_e('LinkDoctor AI - Settings', 'linkdoctor-ai'); ?>
            </h1>

            <hr class="wp-header-end">

            <form method="post" action="">
                <?php wp_nonce_field('linkdoctor_save_settings'); ?>

                <!-- Scan Scope Settings -->
                <div class="linkdoctor-settings-section" style="background: #fff; padding: 20px 25px; margin: 20px 0; border-radius: 6px; box-shadow: 0 1px 3px rgba(0,0,0,0.08);">
                    <h2 style="margin-top: 0; padding-bottom: 10px; border-bottom: 1px solid #eee;">
                        <?php esc_html_e('Scan Scope', 'linkdoctor-ai'); ?>
                    </h2>
                    <p style="color: #666; margin-bottom: 20px;">
                        <?php esc_html_e('Choose which post types and statuses are included when scanning for links. Scope affects "Post Stats" on the dashboard but does not change "Total Links".', 'linkdoctor-ai'); ?>
                    </p>

                    <table class="form-table" role="presentation">
                        <tbody>
                            <tr>
                                <th scope="row">
                                    <?php esc_html_e('Post Types', 'linkdoctor-ai'); ?>
                                </th>
                                <td>
                                    <fieldset>
                                        <?php 
                                        // English labels for post types
                                        $post_type_labels_en = [
                                            'post'              => 'Posts',
                                            'page'              => 'Pages',
                                            'e-floating-buttons'=> 'Floating Elements',
                                            'elementor_library' => 'My Templates',
                                        ];
                                        foreach ($available_post_types as $type_slug => $type_obj) : 
                                            $display_label = $post_type_labels_en[$type_slug] ?? ucwords(str_replace(['_', '-'], ' ', $type_slug));
                                        ?>
                                            <label style="display: block; margin-bottom: 6px;">
                                                <input type="checkbox" 
                                                       name="linkdoctor_scan_post_types[]" 
                                                       value="<?php echo esc_attr($type_slug); ?>"
                                                       <?php checked(in_array($type_slug, $scan_scope['post_types'], true)); ?>>
                                                <?php echo esc_html($display_label); ?> 
                                                <code style="font-size: 11px; color: #666;">(<?php echo esc_html($type_slug); ?>)</code>
                                            </label>
                                        <?php endforeach; ?>
                                    </fieldset>
                                    <p class="description">
                                        <?php esc_html_e('Select the post types to include when scanning. At least one must be selected.', 'linkdoctor-ai'); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <?php esc_html_e('Post Statuses', 'linkdoctor-ai'); ?>
                                </th>
                                <td>
                                    <fieldset>
                                        <?php
                                        $status_labels = [
                                            'publish' => __('Published', 'linkdoctor-ai'),
                                            'private' => __('Private', 'linkdoctor-ai'),
                                            'draft'   => __('Draft', 'linkdoctor-ai'),
                                            'pending' => __('Pending Review', 'linkdoctor-ai'),
                                            'future'  => __('Scheduled', 'linkdoctor-ai'),
                                        ];
                                        foreach ($available_statuses as $status_slug) :
                                            $label = $status_labels[$status_slug] ?? ucfirst($status_slug);
                                        ?>
                                            <label style="display: inline-block; margin-right: 16px; margin-bottom: 6px;">
                                                <input type="checkbox" 
                                                       name="linkdoctor_scan_post_statuses[]" 
                                                       value="<?php echo esc_attr($status_slug); ?>"
                                                       <?php checked(in_array($status_slug, $scan_scope['post_statuses'], true)); ?>>
                                                <?php echo esc_html($label); ?>
                                            </label>
                                        <?php endforeach; ?>
                                    </fieldset>
                                    <p class="description">
                                        <?php esc_html_e('Select which post statuses to include when scanning. At least one must be selected.', 'linkdoctor-ai'); ?>
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Auto-Fix Settings -->
                <div class="linkdoctor-settings-section" style="background: #fff; padding: 20px 25px; margin: 20px 0; border-radius: 6px; box-shadow: 0 1px 3px rgba(0,0,0,0.08);">
                    <h2 style="margin-top: 0; padding-bottom: 10px; border-bottom: 1px solid #eee;">
                        <?php esc_html_e('Auto-Fix Settings', 'linkdoctor-ai'); ?>
                    </h2>
                    <p style="color: #666; margin-bottom: 20px;">
                        <?php esc_html_e('Configure automatic link repair options. When enabled, these will run hourly via WP Cron, or you can trigger them manually from the Links page.', 'linkdoctor-ai'); ?>
                    </p>

                    <table class="form-table" role="presentation">
                        <tbody>
                            <tr>
                                <th scope="row">
                                    <label for="linkdoctor_auto_fix_redirect">
                                        <?php esc_html_e('Auto-Fix Redirects (301/308)', 'linkdoctor-ai'); ?>
                                    </label>
                                </th>
                                <td>
                                    <label>
                                        <input type="checkbox" 
                                               name="linkdoctor_auto_fix_redirect" 
                                               id="linkdoctor_auto_fix_redirect" 
                                               value="1" 
                                               <?php checked($settings['auto_fix_redirect']); ?>>
                                        <?php esc_html_e('Automatically update links that have permanent redirects (301/308) to their final destination URL.', 'linkdoctor-ai'); ?>
                                    </label>
                                    <p class="description">
                                        <?php esc_html_e('This helps improve page load speed and SEO by eliminating unnecessary redirect chains.', 'linkdoctor-ai'); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="linkdoctor_auto_fix_wayback">
                                        <?php esc_html_e('Auto-Fix with Wayback Machine', 'linkdoctor-ai'); ?>
                                    </label>
                                </th>
                                <td>
                                    <label>
                                        <input type="checkbox" 
                                               name="linkdoctor_auto_fix_wayback" 
                                               id="linkdoctor_auto_fix_wayback" 
                                               value="1" 
                                               <?php checked($settings['auto_fix_wayback']); ?>>
                                        <?php esc_html_e('Automatically replace broken links (including internal ones) with Wayback Machine snapshots.', 'linkdoctor-ai'); ?>
                                    </label>
                                    <p class="description">
                                        <?php esc_html_e('Will first check for existing snapshots, and if none exist, will attempt to create a new snapshot via SavePageNow before repairing the link. Applies to all non-healthy statuses (404/410/4xx/5xx/DNS/SSL/etc.) and to both internal and external URLs. If Wayback fails, the link remains in its broken state for manual review. You can still manually unlink individual links from the Links page.', 'linkdoctor-ai'); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="linkdoctor_auto_fix_batch_size">
                                        <?php esc_html_e('Batch Size', 'linkdoctor-ai'); ?>
                                    </label>
                                </th>
                                <td>
                                    <input type="number" 
                                           name="linkdoctor_auto_fix_batch_size" 
                                           id="linkdoctor_auto_fix_batch_size" 
                                           value="<?php echo esc_attr($settings['auto_fix_batch_size']); ?>" 
                                           min="1" 
                                           max="100" 
                                           class="small-text">
                                    <p class="description">
                                        <?php esc_html_e('Maximum number of links to process per auto-fix run (1-100). Lower values are safer for shared hosting.', 'linkdoctor-ai'); ?>
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Cron Status Info -->
                <div class="linkdoctor-settings-section" style="background: #fff; padding: 20px 25px; margin: 20px 0; border-radius: 6px; box-shadow: 0 1px 3px rgba(0,0,0,0.08);">
                    <h2 style="margin-top: 0; padding-bottom: 10px; border-bottom: 1px solid #eee;">
                        <?php esc_html_e('Scheduled Task Status', 'linkdoctor-ai'); ?>
                    </h2>

                    <?php
                    $next_run = wp_next_scheduled('linkdoctor_ai_auto_fix_event');
                    if ($next_run) {
                        $next_run_local = get_date_from_gmt(gmdate('Y-m-d H:i:s', $next_run), 'Y-m-d H:i:s');
                        ?>
                        <p style="color: #155724; background: #d4edda; padding: 10px 15px; border-radius: 4px;">
                            <span class="dashicons dashicons-yes-alt" style="color: #155724;"></span>
                            <?php
                            printf(
                                /* translators: %s: next run time */
                                esc_html__('Auto-Fix is scheduled. Next run: %s', 'linkdoctor-ai'),
                                '<strong>' . esc_html($next_run_local) . '</strong>'
                            );
                            ?>
                        </p>
                        <?php
                    } else {
                        ?>
                        <p style="color: #856404; background: #fff3cd; padding: 10px 15px; border-radius: 4px;">
                            <span class="dashicons dashicons-warning" style="color: #856404;"></span>
                            <?php esc_html_e('Auto-Fix cron job is not scheduled. Try deactivating and reactivating the plugin.', 'linkdoctor-ai'); ?>
                        </p>
                        <?php
                    }
                    ?>

                    <p class="description">
                        <?php esc_html_e('The auto-fix task runs hourly via WordPress Cron. You can also run it manually from the Links page using the "Run Auto-Fix Now" button.', 'linkdoctor-ai'); ?>
                    </p>
                </div>

                <p class="submit">
                    <input type="submit" 
                           name="linkdoctor_save_settings" 
                           id="linkdoctor_save_settings" 
                           class="button button-primary" 
                           value="<?php esc_attr_e('Save Settings', 'linkdoctor-ai'); ?>">
                </p>
            </form>
        </div>
        <?php
    }

    /**
     * Display settings saved notice
     *
     * @return void
     */
    private static function display_settings_notice(): void
    {
        $notice = get_transient('linkdoctor_settings_notice');

        if ($notice) {
            delete_transient('linkdoctor_settings_notice');

            $notice_class = ($notice['type'] === 'success') ? 'notice-success' : 'notice-error';
            ?>
            <div class="notice <?php echo esc_attr($notice_class); ?> is-dismissible">
                <p>
                    <strong><?php esc_html_e('LinkDoctor AI:', 'linkdoctor-ai'); ?></strong>
                    <?php echo esc_html($notice['message']); ?>
                </p>
            </div>
            <?php
        }
    }
}
