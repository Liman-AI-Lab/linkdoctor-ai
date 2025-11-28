<?php
/**
 * Wayback Machine Client
 *
 * Query Internet Archive's Wayback Machine API
 *
 * @package LinkDoctorAI\Services
 */

namespace LinkDoctorAI\Services;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class WaybackClient
 * 
 * Interact with Wayback Machine API
 */
class WaybackClient
{
    /**
     * Wayback API base URL (check available snapshot)
     */
    const API_URL = 'https://archive.org/wayback/available';

    /**
     * SavePageNow API URL (create new snapshot)
     */
    const SAVE_URL = 'https://web.archive.org/save/';

    /**
     * Request timeout in seconds
     */
    const TIMEOUT = 10;

    /**
     * SavePageNow request timeout in seconds - needs more time
     */
    const SAVE_TIMEOUT = 30;

    /**
     * Get Wayback Machine snapshot info for a URL
     *
     * @param string $url Original URL to query
     *
     * @return array|null Snapshot info array or null (if no snapshot available)
     *                    Return format:
     *                    [
     *                        'snapshot_url' => 'https://web.archive.org/web/...',
     *                        'timestamp'    => '2024-01-01 12:34:56',
     *                    ]
     */
    public static function fetch_snapshot(string $url): ?array
    {
        // Build API request URL
        $api_url = add_query_arg(
            'url',
            urlencode($url),
            self::API_URL
        );

        // Make request
        $response = wp_remote_get($api_url, [
            'timeout'     => self::TIMEOUT,
            'redirection' => 3,
            'sslverify'   => true,
            'user-agent'  => 'LinkDoctorAI WordPress Plugin',
        ]);

        // Check if request failed
        if (is_wp_error($response)) {
            return null;
        }

        // Check HTTP status code
        $status_code = wp_remote_retrieve_response_code($response);
        if ($status_code !== 200) {
            return null;
        }

        // Get response body
        $body = wp_remote_retrieve_body($response);
        if (empty($body)) {
            return null;
        }

        // Parse JSON
        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }

        // Check if snapshot is available
        if (
            empty($data['archived_snapshots']) ||
            empty($data['archived_snapshots']['closest']) ||
            empty($data['archived_snapshots']['closest']['available']) ||
            $data['archived_snapshots']['closest']['available'] !== true
        ) {
            return null;
        }

        $closest = $data['archived_snapshots']['closest'];

        // Get snapshot URL
        $snapshot_url = $closest['url'] ?? null;
        if (empty($snapshot_url)) {
            return null;
        }

        // Get and format timestamp
        $raw_timestamp = $closest['timestamp'] ?? '';
        $formatted_timestamp = self::format_timestamp($raw_timestamp);

        return [
            'snapshot_url' => $snapshot_url,
            'timestamp'    => $formatted_timestamp,
        ];
    }

    /**
     * Format Wayback Machine timestamp
     *
     * Convert Wayback format (e.g. 20240101123456) to Y-m-d H:i:s format
     *
     * @param string $timestamp Wayback timestamp
     *
     * @return string Formatted timestamp
     */
    private static function format_timestamp(string $timestamp): string
    {
        // Wayback timestamp format: YYYYMMDDHHmmss (14 digits)
        if (strlen($timestamp) < 14) {
            return $timestamp; // Cannot parse, return original value
        }

        $year   = substr($timestamp, 0, 4);
        $month  = substr($timestamp, 4, 2);
        $day    = substr($timestamp, 6, 2);
        $hour   = substr($timestamp, 8, 2);
        $minute = substr($timestamp, 10, 2);
        $second = substr($timestamp, 12, 2);

        return sprintf(
            '%s-%s-%s %s:%s:%s',
            $year,
            $month,
            $day,
            $hour,
            $minute,
            $second
        );
    }

    /**
     * Check if URL has available Wayback snapshot
     *
     * This is a simplified version of fetch_snapshot, only checks if snapshot exists
     *
     * @param string $url URL to check
     *
     * @return bool Whether snapshot is available
     */
    public static function has_snapshot(string $url): bool
    {
        return self::fetch_snapshot($url) !== null;
    }

    /**
     * Ensure URL has available Wayback snapshot
     *
     * Workflow:
     * 1. First check if snapshot already exists
     * 2. If not, try to create new snapshot via SavePageNow
     * 3. After creation, re-check if snapshot is available
     *
     * @param string $url URL to process
     *
     * @return array|null Snapshot info array or null (if unable to get/create snapshot)
     *                    Return format same as fetch_snapshot()
     */
    public static function ensure_snapshot(string $url): ?array
    {
        // Step 1: Check if snapshot already exists
        $existing = self::fetch_snapshot($url);
        if ($existing !== null) {
            return $existing;
        }

        // Step 2: Try to create new snapshot
        $save_success = self::request_save_snapshot($url);
        if (!$save_success) {
            return null;
        }

        // Step 3: Wait a short time then re-fetch snapshot
        // SavePageNow may need a few seconds to complete indexing
        sleep(2);

        // Re-query snapshot
        return self::fetch_snapshot($url);
    }

    /**
     * Request Wayback Machine to save page snapshot (SavePageNow)
     *
     * @param string $url URL to save
     *
     * @return bool Whether save request was successful
     */
    private static function request_save_snapshot(string $url): bool
    {
        // Build SavePageNow URL
        $save_url = self::SAVE_URL . rawurlencode($url);

        // Make request
        $response = wp_remote_get($save_url, [
            'timeout'     => self::SAVE_TIMEOUT,
            'redirection' => 5,
            'sslverify'   => true,
            'user-agent'  => 'LinkDoctorAI WordPress Plugin',
        ]);

        // Check if request failed
        if (is_wp_error($response)) {
            return false;
        }

        // SavePageNow typically returns 200 or 3xx redirect to new snapshot on success
        $status_code = wp_remote_retrieve_response_code($response);
        
        // 200-399 range is considered success (including redirects to snapshot page)
        return ($status_code >= 200 && $status_code < 400);
    }
}
