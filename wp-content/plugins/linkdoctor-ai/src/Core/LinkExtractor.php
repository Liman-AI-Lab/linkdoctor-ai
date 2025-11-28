<?php
/**
 * Link Extractor Class
 *
 * Parse and extract links from post content
 *
 * @package LinkDoctorAI\Core
 */

namespace LinkDoctorAI\Core;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class LinkExtractor
 * 
 * Use WP_HTML_Tag_Processor to parse links in post_content
 */
class LinkExtractor
{
    /**
     * Scan links from a single post
     *
     * @param int $post_id Post ID
     *
     * @return int Number of links successfully upserted
     */
    public static function scan_post(int $post_id): int
    {
        // Get post object
        $post = get_post($post_id);
        
        if (!$post || empty($post->post_content)) {
            return 0;
        }
        
        $post_type    = $post->post_type;
        $post_title   = $post->post_title;
        $post_content = $post->post_content;
        
        // Get site domain (for identifying internal links)
        $site_host = parse_url(home_url(), PHP_URL_HOST);
        
        // Use WP_HTML_Tag_Processor to parse links
        $processor = new \WP_HTML_Tag_Processor($post_content);
        
        $count = 0;
        
        while ($processor->next_tag('a')) {
            $href = $processor->get_attribute('href');
            
            // Validate href
            if (!self::is_valid_href($href)) {
                continue;
            }
            
            // Get anchor text
            // Note: WP_HTML_Tag_Processor doesn't directly provide method to get tag content
            // We need to use alternative methods to get anchor text
            $anchor_text = self::extract_anchor_text($processor, $post_content);
            
            // Calculate domain
            $domain = parse_url($href, PHP_URL_HOST) ?: '';
            
            // Check if internal link
            $is_internal = ($domain === $site_host) ? 1 : 0;
            
            // For relative paths, consider as internal link
            if (empty($domain) && (strpos($href, '/') === 0 || strpos($href, './') === 0)) {
                $is_internal = 1;
                $domain = $site_host;
                // Convert relative path to absolute path
                $href = home_url($href);
            }
            
            // Build context snippet
            $context_snippet = self::build_context_snippet($anchor_text, $post_content);
            
            // Build data array
            $data = [
                'post_id'         => $post_id,
                'post_type'       => $post_type,
                'post_title'      => $post_title,
                'url'             => $href,
                'anchor_text'     => $anchor_text,
                'context_snippet' => $context_snippet,
                'domain'          => $domain,
                'is_internal'     => $is_internal,
            ];
            
            // Call LinkRepository to upsert
            $link_id = LinkRepository::upsert_link($data);
            
            if ($link_id > 0) {
                $count++;
            }
        }
        
        return $count;
    }

    /**
     * Scan a batch of posts
     *
     * @param array $post_ids Array of post IDs
     *
     * @return int Total number of links processed
     */
    public static function scan_posts(array $post_ids): int
    {
        $total = 0;
        
        foreach ($post_ids as $post_id) {
            $total += self::scan_post((int) $post_id);
        }
        
        return $total;
    }

    /**
     * Validate if href is valid
     *
     * Exclude the following:
     * - Empty values
     * - Pure anchors (starting with #)
     * - mailto: links
     * - tel: links
     * - javascript: links
     *
     * @param mixed $href href attribute value
     *
     * @return bool Whether valid
     */
    private static function is_valid_href($href): bool
    {
        if (empty($href) || !is_string($href)) {
            return false;
        }
        
        $href = trim($href);
        
        // Exclude empty string
        if ($href === '') {
            return false;
        }
        
        // Exclude pure anchors
        if (strpos($href, '#') === 0) {
            return false;
        }
        
        // Exclude mailto:
        if (stripos($href, 'mailto:') === 0) {
            return false;
        }
        
        // Exclude tel:
        if (stripos($href, 'tel:') === 0) {
            return false;
        }
        
        // Exclude javascript:
        if (stripos($href, 'javascript:') === 0) {
            return false;
        }
        
        return true;
    }

    /**
     * Extract anchor text
     *
     * Since WP_HTML_Tag_Processor doesn't directly support getting tag content,
     * we use bookmark and string processing to extract
     *
     * @param \WP_HTML_Tag_Processor $processor Processor instance
     * @param string                 $content   Original content
     *
     * @return string Anchor text
     */
    private static function extract_anchor_text(\WP_HTML_Tag_Processor $processor, string $content): string
    {
        // Set bookmark to get current position
        $bookmark_name = 'current_link_' . uniqid();
        $processor->set_bookmark($bookmark_name);
        
        // Get current processed HTML
        $html = $processor->get_updated_html();
        
        // Get approximate start position of current tag
        // This is a simplified implementation, may not be fully accurate
        // More precise implementation requires DOM parsing
        
        // Try to reverse lookup anchor text from href attribute
        $href = $processor->get_attribute('href');
        
        if ($href) {
            // Use regex to match <a> tag containing this href
            $escaped_href = preg_quote($href, '/');
            $pattern = '/<a[^>]*href=["\']' . $escaped_href . '["\'][^>]*>([^<]*)<\/a>/is';
            
            if (preg_match($pattern, $content, $matches)) {
                $processor->release_bookmark($bookmark_name);
                return trim(strip_tags($matches[1]));
            }
            
            // If simple match fails, try looser match (allow other HTML in tag)
            $pattern2 = '/<a[^>]*href=["\']' . $escaped_href . '["\'][^>]*>(.*?)<\/a>/is';
            
            if (preg_match($pattern2, $content, $matches)) {
                $processor->release_bookmark($bookmark_name);
                return trim(strip_tags($matches[1]));
            }
        }
        
        $processor->release_bookmark($bookmark_name);
        return '';
    }

    /**
     * Build context snippet
     *
     * Get a small section of text around the anchor text as context
     *
     * @param string $anchor_text Anchor text
     * @param string $content     Original content
     * @param int    $length      Context length (per side)
     *
     * @return string Context snippet
     */
    private static function build_context_snippet(string $anchor_text, string $content, int $length = 50): string
    {
        if (empty($anchor_text)) {
            return '';
        }
        
        // Remove HTML tags
        $plain_content = wp_strip_all_tags($content);
        
        // Find anchor text position in plain text
        $pos = mb_strpos($plain_content, $anchor_text);
        
        if ($pos === false) {
            // If not found, return anchor text directly
            return $anchor_text;
        }
        
        // Calculate start and end positions
        $start = max(0, $pos - $length);
        $end = min(mb_strlen($plain_content), $pos + mb_strlen($anchor_text) + $length);
        
        // Extract snippet
        $snippet = mb_substr($plain_content, $start, $end - $start);
        
        // Add ellipsis
        if ($start > 0) {
            $snippet = '...' . $snippet;
        }
        if ($end < mb_strlen($plain_content)) {
            $snippet = $snippet . '...';
        }
        
        return trim($snippet);
    }

    /**
     * Get IDs of all published posts
     *
     * @param array $post_types Post types to scan, default ['post', 'page']
     *
     * @return array Array of post IDs
     */
    public static function get_all_published_post_ids(array $post_types = ['post', 'page']): array
    {
        $args = [
            'post_type'      => $post_types,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ];
        
        return get_posts($args);
    }

    /**
     * Scan all published posts
     *
     * @param array $post_types Post types to scan
     *
     * @return array Result array ['posts_count' => int, 'links_count' => int]
     */
    public static function scan_all_published(array $post_types = ['post', 'page']): array
    {
        $post_ids = self::get_all_published_post_ids($post_types);
        $links_count = self::scan_posts($post_ids);
        
        return [
            'posts_count' => count($post_ids),
            'links_count' => $links_count,
        ];
    }

    /**
     * Get post IDs by scope (post types and statuses)
     *
     * @param array $post_types    Post types to include
     * @param array $post_statuses Post statuses to include
     *
     * @return array Array of post IDs
     */
    public static function get_post_ids_by_scope(array $post_types, array $post_statuses): array
    {
        if (empty($post_types) || empty($post_statuses)) {
            return [];
        }

        $args = [
            'post_type'      => $post_types,
            'post_status'    => $post_statuses,
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ];

        return get_posts($args);
    }

    /**
     * Scan all posts by scope (post types and statuses)
     *
     * @param array $post_types    Post types to include
     * @param array $post_statuses Post statuses to include
     *
     * @return array ['posts_count' => int, 'links_count' => int]
     */
    public static function scan_all_by_scope(array $post_types, array $post_statuses): array
    {
        $post_ids = self::get_post_ids_by_scope($post_types, $post_statuses);
        $links_count = self::scan_posts($post_ids);

        return [
            'posts_count' => count($post_ids),
            'links_count' => $links_count,
        ];
    }
}
