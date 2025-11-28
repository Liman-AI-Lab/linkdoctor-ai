<?php
/**
 * Scanner Class
 *
 * Batch HTTP detection for links
 *
 * @package LinkDoctorAI\Core
 */

namespace LinkDoctorAI\Core;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Scanner
 * 
 * Batch link detection scanner
 */
class Scanner
{
    /**
     * Default batch size (increased to 100 for efficiency)
     */
    const DEFAULT_BATCH_SIZE = 100;

    /**
     * Concurrent request count
     */
    const CONCURRENCY = 10;

    /**
     * Execute Level 1 batch scan (concurrent version)
     *
     * Uses cURL multi for concurrent requests, significantly improving detection speed
     *
     * @param int $batch_size Number of links to process per batch, default 100
     *
     * @return array Scan result array containing:
     *   - total (int): Total number of links processed
     *   - by_status (array): Count by status
     */
    public static function run_level1_scan(int $batch_size = self::DEFAULT_BATCH_SIZE): array
    {
        // Get links pending detection
        $links = LinkRepository::get_links_for_scan($batch_size, 0);
        
        if (empty($links)) {
            return [
                'total'     => 0,
                'by_status' => [],
            ];
        }
        
        // Build URL array [id => url]
        $urls = [];
        $links_by_id = [];
        foreach ($links as $link) {
            $urls[$link['id']] = $link['url'];
            $links_by_id[$link['id']] = $link;
        }
        
        // Batch concurrent detection
        $check_results = HttpChecker::check_level1_batch($urls, self::CONCURRENCY);
        
        // Statistics
        $total = 0;
        $by_status = [];
        
        // Process results
        foreach ($check_results as $link_id => $check_result) {
            $total++;
            
            // Classify detection result
            $classified_data = Classifier::classify($check_result);
            
            // Update database
            LinkRepository::update_check_result((int) $link_id, $classified_data);
            
            // Count by status
            $status = $classified_data['status'];
            if (!isset($by_status[$status])) {
                $by_status[$status] = 0;
            }
            $by_status[$status]++;
        }
        
        return [
            'total'     => $total,
            'by_status' => $by_status,
        ];
    }

    /**
     * Execute Level 1 batch scan (sequential version, for backward compatibility)
     *
     * @param int $batch_size Number of links to process per batch
     *
     * @return array Scan result array
     */
    public static function run_level1_scan_sequential(int $batch_size = 30): array
    {
        // Get links pending detection
        $links = LinkRepository::get_links_for_scan($batch_size, 0);
        
        // Statistics
        $total = 0;
        $by_status = [];
        
        // Check links one by one
        foreach ($links as $link) {
            $total++;
            
            // Execute HTTP detection
            $check_result = HttpChecker::check_level1($link['url']);
            
            // Classify detection result
            $classified_data = Classifier::classify($check_result);
            
            // Update database
            LinkRepository::update_check_result((int) $link['id'], $classified_data);
            
            // Count by status
            $status = $classified_data['status'];
            if (!isset($by_status[$status])) {
                $by_status[$status] = 0;
            }
            $by_status[$status]++;
        }
        
        return [
            'total'     => $total,
            'by_status' => $by_status,
        ];
    }

    /**
     * Execute Level 2 smart re-check
     *
     * Re-check problematic links using browser-like requests
     *
     * @param int $batch_size Number of links to process per batch
     *
     * @return array Scan result array containing:
     *   - total (int): Total number of links processed
     *   - by_status (array): Count by status
     */
    public static function run_smart_recheck(int $batch_size = 30): array
    {
        // Get links needing smart re-check
        $links = LinkRepository::get_links_for_smart_recheck($batch_size, 0);
        
        // Statistics
        $total = 0;
        $by_status = [];
        
        // Check links one by one
        foreach ($links as $link) {
            $total++;
            
            // Execute Level 2 HTTP detection (browser mode)
            $check_result = HttpChecker::check_level2($link['url']);
            
            // Classify detection result
            $classified_data = Classifier::classify($check_result);
            
            // Update database
            LinkRepository::update_check_result((int) $link['id'], $classified_data);
            
            // Count by status
            $status = $classified_data['status'];
            if (!isset($by_status[$status])) {
                $by_status[$status] = 0;
            }
            $by_status[$status]++;
        }
        
        return [
            'total'     => $total,
            'by_status' => $by_status,
        ];
    }

    /**
     * Execute Level 1 scan with progress callback
     *
     * Suitable for scenarios requiring progress display
     *
     * @param int           $batch_size Number of links to process per batch
     * @param callable|null $callback   Progress callback function, receives: ($current, $total, $link, $result)
     *
     * @return array Scan result array
     */
    public static function run_level1_scan_with_callback(int $batch_size = 30, ?callable $callback = null): array
    {
        // Get links pending detection
        $links = LinkRepository::get_links_for_scan($batch_size, 0);
        
        $total_links = count($links);
        $current = 0;
        $by_status = [];
        
        foreach ($links as $link) {
            $current++;
            
            // Execute HTTP detection
            $check_result = HttpChecker::check_level1($link['url']);
            
            // Classify detection result
            $classified_data = Classifier::classify($check_result);
            
            // Update database
            LinkRepository::update_check_result((int) $link['id'], $classified_data);
            
            // Count by status
            $status = $classified_data['status'];
            if (!isset($by_status[$status])) {
                $by_status[$status] = 0;
            }
            $by_status[$status]++;
            
            // Call progress callback
            if ($callback !== null) {
                call_user_func($callback, $current, $total_links, $link, $classified_data);
            }
        }
        
        return [
            'total'     => $current,
            'by_status' => $by_status,
        ];
    }

    /**
     * Execute smart re-check with progress callback
     *
     * Suitable for scenarios requiring progress display
     *
     * @param int           $batch_size Number of links to process per batch
     * @param callable|null $callback   Progress callback function, receives: ($current, $total, $link, $result)
     *
     * @return array Scan result array
     */
    public static function run_smart_recheck_with_callback(int $batch_size = 30, ?callable $callback = null): array
    {
        // Get links needing smart re-check
        $links = LinkRepository::get_links_for_smart_recheck($batch_size, 0);
        
        $total_links = count($links);
        $current = 0;
        $by_status = [];
        
        foreach ($links as $link) {
            $current++;
            
            // Execute Level 2 HTTP detection
            $check_result = HttpChecker::check_level2($link['url']);
            
            // Classify detection result
            $classified_data = Classifier::classify($check_result);
            
            // Update database
            LinkRepository::update_check_result((int) $link['id'], $classified_data);
            
            // Count by status
            $status = $classified_data['status'];
            if (!isset($by_status[$status])) {
                $by_status[$status] = 0;
            }
            $by_status[$status]++;
            
            // Call progress callback
            if ($callback !== null) {
                call_user_func($callback, $current, $total_links, $link, $classified_data);
            }
        }
        
        return [
            'total'     => $current,
            'by_status' => $by_status,
        ];
    }

    /**
     * Get count of links pending scan
     *
     * @return int Number of links pending scan
     */
    public static function get_pending_count(): int
    {
        return LinkRepository::count_links_for_scan();
    }

    /**
     * Get count of links needing smart re-check
     *
     * @return int Number of links needing smart re-check
     */
    public static function get_smart_recheck_count(): int
    {
        return LinkRepository::count_links_for_smart_recheck();
    }

    /**
     * Format scan result to readable string
     *
     * @param array $result Result returned by run_level1_scan()
     *
     * @return string Formatted result string
     */
    public static function format_result(array $result): string
    {
        $parts = [];
        $parts[] = sprintf(__('Checked %d links', 'linkdoctor-ai'), $result['total']);
        
        if (!empty($result['by_status'])) {
            $status_parts = [];
            foreach ($result['by_status'] as $status => $count) {
                $status_parts[] = sprintf('%s: %d', $status, $count);
            }
            $parts[] = implode(', ', $status_parts);
        }
        
        return implode(' - ', $parts);
    }
}
