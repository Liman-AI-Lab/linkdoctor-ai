<?php
/**
 * Auto-Fix Engine Class
 *
 * Centralized auto-fix logic handling
 *
 * @package LinkDoctorAI\Core
 */

namespace LinkDoctorAI\Core;

use LinkDoctorAI\Services\Settings;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AutoFixer
 * 
 * Auto-fix engine
 * 
 * Fix priority:
 * 1. Stable 301/308 → fix_redirect
 * 2. All non-OK status links (internal/external) → Wayback repair (will try to create snapshot if none exists)
 *
 * When Wayback fails, keep link in original state for manual review; can manually unlink on Links page
 */
class AutoFixer
{
    /**
     * Manual auto-fix entry point
     *
     * Fix priority:
     * 1. Stable 301/308 → fix_redirect
     * 2. All non-OK status (including internal) → Wayback repair (will try to create snapshot if none exists)
     *
     * When Wayback fails, keep link in original state for manual review
     *
     * @return array Fix result statistics
     */
    public static function run_manual_auto_fix(): array
    {
        $batch_size = Settings::get_auto_fix_batch_size();
        
        $result = [
            'total'           => 0,
            'fixed_redirect'  => 0,
            'fixed_wayback'   => 0,
        ];
        
        // Priority 1: Auto-fix redirects (301/308)
        if (Settings::is_auto_fix_redirect_enabled()) {
            $fixed = self::auto_fix_redirects($batch_size);
            $result['fixed_redirect'] = $fixed;
            $result['total'] += $fixed;
        }
        
        // Priority 2: Auto Wayback repair for all non-OK status links (internal/external)
        // If no existing snapshot, will try to create via SavePageNow
        // When Wayback fails, no longer auto-unlink, keep link in original state
        if (Settings::is_auto_fix_wayback_enabled()) {
            $wayback_result = self::auto_fix_wayback_links($batch_size);
            $result['fixed_wayback'] = $wayback_result['fixed_wayback'];
            $result['total'] += $wayback_result['fixed_wayback'];
        }
        
        // Log action
        if ($result['total'] > 0) {
            Logger::log_action(
                0,
                'auto_fix_batch',
                [],
                $result
            );
        }
        
        return $result;
    }

    /**
     * Scheduled task auto-fix entry point
     *
     * @return void
     */
    public static function run_scheduled_auto_fix(): void
    {
        // Return early if no auto-fix feature is enabled
        if (!Settings::is_any_auto_fix_enabled()) {
            return;
        }
        
        // Call manual fix entry, silently handle result
        self::run_manual_auto_fix();
    }

    /**
     * Auto-fix redirect links
     *
     * @param int $limit Limit count
     *
     * @return int Number of fixes
     */
    private static function auto_fix_redirects(int $limit): int
    {
        $links = LinkRepository::get_links_for_auto_fix_redirect($limit);
        $fixed_count = 0;
        
        foreach ($links as $link) {
            $success = Fixer::fix_redirect((int) $link['id'], true);
            if ($success) {
                $fixed_count++;
            }
        }
        
        return $fixed_count;
    }

    /**
     * Auto Wayback repair for broken links (including internal/external)
     *
     * Processing logic:
     * 1. Get all non-OK/non-fixed status links
     * 2. Try Wayback repair (check for snapshot first, create if none exists)
     * 3. If Wayback fails, keep link in original state for manual review
     *
     * @param int $limit Limit count
     *
     * @return array Fix result ['fixed_wayback' => int]
     */
    private static function auto_fix_wayback_links(int $limit): array
    {
        $result = [
            'fixed_wayback' => 0,
        ];

        // Get all broken links that need processing (not limited to internal/external, status)
        $links = LinkRepository::get_links_for_auto_fix_wayback_all($limit);
        
        foreach ($links as $link) {
            $link_id = (int) $link['id'];

            $wayback_success = WaybackService::apply_wayback($link_id, WaybackService::MODE_AUTO);
            if ($wayback_success) {
                $result['fixed_wayback']++;
            }
            // On Wayback failure, do nothing, keep link in original state
        }

        return $result;
    }
}
