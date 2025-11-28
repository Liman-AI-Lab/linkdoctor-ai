<?php
/**
 * Wayback Repair Service Class
 *
 * Encapsulates Wayback Machine repair logic for manual buttons and auto-fix
 *
 * @package LinkDoctorAI\Core
 */

namespace LinkDoctorAI\Core;

use LinkDoctorAI\Services\WaybackClient;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class WaybackService
 * 
 * Handles Wayback Machine snapshot repair operations
 */
class WaybackService
{
    /**
     * Repair mode: manual
     */
    const MODE_MANUAL = 'manual';

    /**
     * Repair mode: auto
     */
    const MODE_AUTO = 'auto';

    /**
     * Apply Wayback Machine snapshot to repair link
     *
     * This method will:
     * 1. Get snapshot URL from Wayback Machine API (will try to create if none exists)
     * 2. Replace link href in post
     * 3. Update link record status
     * 4. Log action (differentiate manual / auto)
     *
     * @param int    $link_id Link ID
     * @param string $mode    Repair mode ('manual' or 'auto')
     *
     * @return bool Whether successful
     */
    public static function apply_wayback(int $link_id, string $mode = self::MODE_MANUAL): bool
    {
        global $wpdb;

        // Validate mode parameter
        if (!in_array($mode, [self::MODE_MANUAL, self::MODE_AUTO], true)) {
            $mode = self::MODE_MANUAL;
        }

        $is_auto = ($mode === self::MODE_AUTO);

        // Get link record
        $link = LinkRepository::get_link_by_id($link_id);
        if (!$link) {
            return false;
        }

        $original_url = $link['url'];

        // Ensure Wayback snapshot exists (check first, try to create if none)
        $snapshot = WaybackClient::ensure_snapshot($original_url);
        if (!$snapshot) {
            return false;
        }

        $snapshot_url = $snapshot['snapshot_url'];
        $snapshot_timestamp = $snapshot['timestamp'];

        // Get post
        $post = get_post($link['post_id']);
        if (!$post || $post->post_status === 'trash') {
            return false;
        }

        // Get post content
        $content = $post->post_content;
        $original_content = $content;

        // Use WP_HTML_Tag_Processor to handle HTML
        $processor = new \WP_HTML_Tag_Processor($content);
        $modified = false;

        // Iterate all <a> tags
        while ($processor->next_tag('a')) {
            $href = $processor->get_attribute('href');
            
            // Find matching link
            if ($href === $original_url) {
                // Replace with snapshot URL
                $processor->set_attribute('href', $snapshot_url);
                $modified = true;
            }
        }

        if (!$modified) {
            return false;
        }

        // Get modified content
        $new_content = $processor->get_updated_html();

        // Update post
        $update_result = wp_update_post([
            'ID'           => $post->ID,
            'post_content' => $new_content,
        ], true);

        if (is_wp_error($update_result)) {
            return false;
        }

        // Determine action type and status by mode
        $action_type = $is_auto ? 'wayback_auto' : 'use_wayback';
        $new_status = $is_auto ? 'fixed_wayback_auto' : 'fixed_wayback';

        // Log action
        Logger::log_action(
            $link_id,
            $action_type,
            [
                'url'              => $original_url,
                'original_snippet' => self::extract_link_snippet($original_content, $original_url),
            ],
            [
                'snapshot_url'       => $snapshot_url,
                'snapshot_timestamp' => $snapshot_timestamp,
                'new_snippet'        => self::extract_link_snippet($new_content, $snapshot_url),
                'mode'               => $mode,
            ]
        );

        // Update link table record
        $table = LinkRepository::get_table_name();
        $new_url_hash = md5($snapshot_url);

        $wpdb->update(
            $table,
            [
                'url'                   => $snapshot_url,
                'url_hash'              => $new_url_hash,
                'wayback_snapshot_url'  => $snapshot_url,
                'wayback_snapshot_time' => $snapshot_timestamp,
                'status'                => $new_status,
                'last_checked_at'       => current_time('mysql'),
            ],
            ['id' => $link_id],
            ['%s', '%s', '%s', '%s', '%s', '%s'],
            ['%d']
        );

        return true;
    }

    /**
     * Check if link is suitable for Wayback repair
     *
     * Conditions:
     * - Is external link (is_internal = 0)
     * - Status is broken_404 or broken_410
     *
     * @param array $link Link record
     *
     * @return bool Whether suitable
     */
    public static function is_wayback_candidate(array $link): bool
    {
        // Only process external links
        if (!empty($link['is_internal']) && (int) $link['is_internal'] === 1) {
            return false;
        }

        // Only process 404/410 errors
        $wayback_statuses = ['broken_404', 'broken_410'];
        if (!in_array($link['status'], $wayback_statuses, true)) {
            return false;
        }

        return true;
    }

    /**
     * Extract code snippet around link from content
     *
     * @param string $content Post content
     * @param string $url     Target URL
     *
     * @return string Code snippet
     */
    private static function extract_link_snippet(string $content, string $url): string
    {
        // Find <a> tag containing the URL
        $pattern = '/<a\s[^>]*href=["\']' . preg_quote($url, '/') . '["\'][^>]*>.*?<\/a>/is';
        
        if (preg_match($pattern, $content, $matches)) {
            $snippet = $matches[0];
            // Limit length
            if (mb_strlen($snippet) > 200) {
                $snippet = mb_substr($snippet, 0, 200) . '...';
            }
            return $snippet;
        }

        return '';
    }
}
