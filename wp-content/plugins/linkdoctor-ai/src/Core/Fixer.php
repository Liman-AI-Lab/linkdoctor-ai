<?php
/**
 * Link Fixer Class
 *
 * Performs unlink, redirect fix, and Wayback snapshot replacement operations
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
 * Class Fixer
 * 
 * Handles link repair operations
 */
class Fixer
{
    /**
     * Unlink a link (remove href, keep text)
     *
     * @param int  $link_id Link ID
     * @param bool $is_auto Whether this is auto-fix
     *
     * @return bool Whether successful
     */
    public static function unlink_link(int $link_id, bool $is_auto = false): bool
    {
        // Get link record
        $link = LinkRepository::get_link_by_id($link_id);
        if (!$link) {
            return false;
        }

        // Get post
        $post = get_post($link['post_id']);
        if (!$post || $post->post_status === 'trash') {
            return false;
        }

        // Get post content
        $content = $post->post_content;
        $original_content = $content;
        $target_url = $link['url'];

        // Use WP_HTML_Tag_Processor to handle HTML
        $processor = new \WP_HTML_Tag_Processor($content);
        $modified = false;

        // Iterate all <a> tags
        while ($processor->next_tag('a')) {
            $href = $processor->get_attribute('href');
            
            // Find matching link
            if ($href === $target_url) {
                // Remove href attribute
                $processor->remove_attribute('href');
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

        // Determine action type and status
        $action_type = $is_auto ? 'unlink_auto' : 'unlink';
        $new_status = $is_auto ? 'fixed_unlinked_auto' : 'fixed_unlinked';

        // Log action
        Logger::log_action(
            $link_id,
            $action_type,
            [
                'url'              => $target_url,
                'original_snippet' => self::extract_link_snippet($original_content, $target_url),
            ],
            [
                'new_snippet' => self::extract_link_snippet($new_content, $target_url, true),
                'is_auto'     => $is_auto,
            ]
        );

        // Update link status
        LinkRepository::update_status($link_id, $new_status, [
            'last_checked_at' => current_time('mysql'),
        ]);

        return true;
    }

    /**
     * Apply Wayback Machine snapshot to replace link
     *
     * Note: This method is delegated to WaybackService::apply_wayback()
     * Kept for backward compatibility
     *
     * @param int  $link_id Link ID
     * @param bool $is_auto Whether this is auto-fix
     *
     * @return bool Whether successful
     * 
     * @see WaybackService::apply_wayback()
     */
    public static function apply_wayback_snapshot(int $link_id, bool $is_auto = false): bool
    {
        // Delegate to WaybackService
        $mode = $is_auto ? WaybackService::MODE_AUTO : WaybackService::MODE_MANUAL;
        return WaybackService::apply_wayback($link_id, $mode);
    }

    /**
     * Fix redirect link (update URL to final redirect destination)
     *
     * @param int  $link_id Link ID
     * @param bool $is_auto Whether this is auto-fix
     *
     * @return bool Whether successful
     */
    public static function fix_redirect(int $link_id, bool $is_auto = false): bool
    {
        global $wpdb;

        // Get link record
        $link = LinkRepository::get_link_by_id($link_id);
        if (!$link) {
            return false;
        }

        $original_url = $link['url'];
        $final_url = $link['redirect_final_url'] ?? '';

        // Check if final URL is valid
        if (empty($final_url) || $final_url === $original_url) {
            return false;
        }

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
                // Replace with final redirect URL
                $processor->set_attribute('href', $final_url);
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

        // Determine action type
        $action_type = $is_auto ? 'fix_redirect_auto' : 'fix_redirect';

        // Log action
        Logger::log_action(
            $link_id,
            $action_type,
            [
                'url'              => $original_url,
                'original_snippet' => self::extract_link_snippet($original_content, $original_url),
            ],
            [
                'final_url'   => $final_url,
                'new_snippet' => self::extract_link_snippet($new_content, $final_url),
                'is_auto'     => $is_auto,
            ]
        );

        // Update link table record
        $table = LinkRepository::get_table_name();
        $new_url_hash = md5($final_url);

        $wpdb->update(
            $table,
            [
                'url'             => $final_url,
                'url_hash'        => $new_url_hash,
                'status'          => 'fixed_redirect',
                'last_checked_at' => current_time('mysql'),
            ],
            ['id' => $link_id],
            ['%s', '%s', '%s', '%s'],
            ['%d']
        );

        return true;
    }

    /**
     * Extract code snippet around link from content
     *
     * @param string $content    Post content
     * @param string $url        Target URL
     * @param bool   $for_unlink Whether for unlinked content (search for a tags without href)
     *
     * @return string Code snippet
     */
    private static function extract_link_snippet(string $content, string $url, bool $for_unlink = false): string
    {
        if ($for_unlink) {
            // After unlink, tag may be <a>text</a> form
            // Simply return an explanation
            return '[Link removed - text preserved]';
        }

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
