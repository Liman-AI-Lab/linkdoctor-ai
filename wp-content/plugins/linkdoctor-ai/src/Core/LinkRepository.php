<?php
/**
 * Link Repository Class
 *
 * Encapsulates CRUD operations for wp_linkdoctor_links table
 *
 * @package LinkDoctorAI\Core
 */

namespace LinkDoctorAI\Core;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class LinkRepository
 * 
 * Handles link data CRUD operations
 */
class LinkRepository
{
    /**
     * Problem link status list (for Smart Re-check)
     */
    const PROBLEM_STATUSES = [
        'broken_404',
        'broken_410',
        'broken_4xx',
        'dns_failed',
        'probation_5xx',
        'probation_timeout',
        'ssl_error',
        'network_error',
        'connection_failed',
    ];

    /**
     * Status group mapping
     */
    const STATUS_GROUPS = [
        'broken' => [
            'broken_404',
            'broken_410',
            'broken_4xx',
            'dns_failed',
        ],
        'suspicious' => [
            'suspicious_redirect',
            'suspicious_soft_404',
            'suspicious_content_mismatch',
        ],
        'probation' => [
            'probation_5xx',
            'probation_timeout',
            'probation_dns',
        ],
        'auto_fixed' => [
            'fixed_redirect',
            'fixed_wayback',
            'fixed_wayback_auto',
            'fixed_unlinked',
            'fixed_unlinked_auto',
            'unlinked',
        ],
    ];

    /**
     * Get links table name
     *
     * @return string Table name with prefix
     */
    public static function get_table_name(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'linkdoctor_links';
    }

    /**
     * Create or update link record (upsert)
     *
     * Determine if exists by post_id + url_hash:
     * - Exists: Update record (keep first_seen_at unchanged)
     * - Not exists: Insert new record
     *
     * @param array $data Link data containing:
     *   - post_id (int, required)
     *   - post_type (string, optional)
     *   - post_title (string, optional)
     *   - url (string, required)
     *   - anchor_text (string, optional)
     *   - context_snippet (string, optional)
     *   - domain (string, optional, auto-calculated)
     *   - is_internal (bool/int, optional)
     *
     * @return int ID of new or updated record
     */
    public static function upsert_link(array $data): int
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        // Required field check
        if (empty($data['post_id']) || empty($data['url'])) {
            return 0;
        }
        
        // Generate url_hash
        $url_hash = md5($data['url']);
        
        // Calculate domain (if not provided)
        if (empty($data['domain'])) {
            $data['domain'] = parse_url($data['url'], PHP_URL_HOST) ?: '';
        }
        
        // Determine if internal link (if not provided)
        if (!isset($data['is_internal'])) {
            $site_host = parse_url(home_url(), PHP_URL_HOST);
            $data['is_internal'] = ($data['domain'] === $site_host) ? 1 : 0;
        }
        
        // Check if exists
        $existing = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id, first_seen_at FROM {$table} WHERE post_id = %d AND url_hash = %s",
                $data['post_id'],
                $url_hash
            )
        );
        
        if ($existing) {
            // Update existing record
            $update_data = [
                'post_type'       => $data['post_type'] ?? '',
                'post_title'      => $data['post_title'] ?? '',
                'url'             => $data['url'],
                'anchor_text'     => $data['anchor_text'] ?? '',
                'context_snippet' => $data['context_snippet'] ?? '',
                'domain'          => $data['domain'],
                'is_internal'     => (int) $data['is_internal'],
                'last_checked_at' => null, // Reset check time, wait for re-check
            ];
            
            $wpdb->update(
                $table,
                $update_data,
                ['id' => $existing->id],
                ['%s', '%s', '%s', '%s', '%s', '%s', '%d', null],
                ['%d']
            );
            
            return (int) $existing->id;
        } else {
            // Insert new record
            $insert_data = [
                'post_id'         => (int) $data['post_id'],
                'post_type'       => $data['post_type'] ?? '',
                'post_title'      => $data['post_title'] ?? '',
                'url'             => $data['url'],
                'url_hash'        => $url_hash,
                'anchor_text'     => $data['anchor_text'] ?? '',
                'context_snippet' => $data['context_snippet'] ?? '',
                'domain'          => $data['domain'],
                'is_internal'     => (int) $data['is_internal'],
                'first_seen_at'   => current_time('mysql'),
                'last_checked_at' => null,
                'status'          => 'pending',
            ];
            
            $wpdb->insert(
                $table,
                $insert_data,
                ['%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', null, '%s']
            );
            
            return (int) $wpdb->insert_id;
        }
    }

    /**
     * Get links by post
     *
     * @param int $post_id Post ID
     * @param int $limit   Limit count
     * @param int $offset  Offset
     *
     * @return array Array of link records
     */
    public static function get_links_by_post(int $post_id, int $limit = 100, int $offset = 0): array
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE post_id = %d ORDER BY id ASC LIMIT %d OFFSET %d",
                $post_id,
                $limit,
                $offset
            ),
            ARRAY_A
        );
        
        return $results ?: [];
    }

    /**
     * Get links by status
     *
     * @param string $status Status (pending, ok, broken, redirect, etc.)
     * @param int    $limit  Limit count
     * @param int    $offset Offset
     *
     * @return array Array of link records
     */
    public static function get_links_by_status(string $status, int $limit = 100, int $offset = 0): array
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE status = %s ORDER BY id ASC LIMIT %d OFFSET %d",
                $status,
                $limit,
                $offset
            ),
            ARRAY_A
        );
        
        return $results ?: [];
    }

    /**
     * Get all links (paginated)
     *
     * @param int    $limit   Limit count
     * @param int    $offset  Offset
     * @param string $orderby Sort field (default id)
     * @param string $order   Sort direction (ASC or DESC, default DESC)
     *
     * @return array Array of link records
     */
    public static function get_all_links(int $limit = 100, int $offset = 0, string $orderby = 'id', string $order = 'DESC'): array
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        // Whitelist validate sort field to prevent SQL injection
        $allowed_orderby = ['id', 'post_id', 'url', 'domain', 'status', 'http_code', 'last_checked_at', 'first_seen_at'];
        if (!in_array($orderby, $allowed_orderby, true)) {
            $orderby = 'id';
        }
        
        // Validate sort direction
        $order = strtoupper($order) === 'ASC' ? 'ASC' : 'DESC';
        
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d",
                $limit,
                $offset
            ),
            ARRAY_A
        );
        
        return $results ?: [];
    }

    /**
     * Count all links
     *
     * @return int Total link count
     */
    public static function count_all(): int
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
    }

    /**
     * Count links by status
     *
     * @param string $status Status
     *
     * @return int Count of links with specified status
     */
    public static function count_by_status(string $status): int
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE status = %s",
                $status
            )
        );
    }

    /**
     * Get single link by ID
     *
     * @param int $id Link ID
     *
     * @return array|null Link record or null
     */
    public static function get_link_by_id(int $id): ?array
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        $result = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE id = %d",
                $id
            ),
            ARRAY_A
        );
        
        return $result ?: null;
    }

    /**
     * Delete all links for specified post
     *
     * @param int $post_id Post ID
     *
     * @return int Number of deleted rows
     */
    public static function delete_links_by_post(int $post_id): int
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        return (int) $wpdb->delete(
            $table,
            ['post_id' => $post_id],
            ['%d']
        );
    }

    /**
     * Update link status
     *
     * @param int    $id     Link ID
     * @param string $status New status
     * @param array  $extra  Additional fields to update
     *
     * @return bool Whether update was successful
     */
    public static function update_status(int $id, string $status, array $extra = []): bool
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        $update_data = array_merge(['status' => $status], $extra);
        
        $result = $wpdb->update(
            $table,
            $update_data,
            ['id' => $id]
        );
        
        return $result !== false;
    }

    /**
     * Get list of links pending detection
     *
     * Returns links needing Level 1 detection:
     * - status = 'pending'
     * - or last_checked_at IS NULL
     *
     * @param int $limit  Limit count
     * @param int $offset Offset
     *
     * @return array Array of link records
     */
    public static function get_links_for_scan(int $limit = 50, int $offset = 0): array
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} 
                WHERE status = 'pending' OR last_checked_at IS NULL 
                ORDER BY id ASC 
                LIMIT %d OFFSET %d",
                $limit,
                $offset
            ),
            ARRAY_A
        );
        
        return $results ?: [];
    }

    /**
     * Count links pending detection
     *
     * @return int Count of links pending detection
     */
    public static function count_links_for_scan(): int
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        return (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$table} 
            WHERE status = 'pending' OR last_checked_at IS NULL"
        );
    }

    /**
     * Update detection result
     *
     * @param int   $id   Link ID
     * @param array $data Detection result data containing:
     *   - status (string)
     *   - http_code (int|null)
     *   - error_type (string|null)
     *   - redirect_final_url (string|null)
     *   - redirect_hops (int|null)
     *
     * @return bool Whether update was successful
     */
    public static function update_check_result(int $id, array $data): bool
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        // Prepare update data
        $update_data = [
            'status'             => $data['status'] ?? 'unknown',
            'http_code'          => $data['http_code'] ?? null,
            'error_type'         => $data['error_type'] ?? null,
            'redirect_final_url' => $data['redirect_final_url'] ?? null,
            'redirect_hops'      => $data['redirect_hops'] ?? null,
            'last_checked_at'    => current_time('mysql'),
        ];
        
        // Build format array
        $formats = [];
        foreach ($update_data as $key => $value) {
            if ($value === null) {
                $formats[] = null;
            } elseif (is_int($value)) {
                $formats[] = '%d';
            } else {
                $formats[] = '%s';
            }
        }
        
        // Execute update
        $result = $wpdb->update(
            $table,
            $update_data,
            ['id' => $id],
            $formats,
            ['%d']
        );
        
        return $result !== false;
    }

    /**
     * Get count of each status in batch
     *
     * @return array Status => count associative array
     */
    public static function get_status_counts(): array
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        $results = $wpdb->get_results(
            "SELECT status, COUNT(*) as count FROM {$table} GROUP BY status",
            ARRAY_A
        );
        
        $counts = [];
        if ($results) {
            foreach ($results as $row) {
                $counts[$row['status']] = (int) $row['count'];
            }
        }
        
        return $counts;
    }

    /**
     * Get links needing re-check (not checked for specified days)
     *
     * @param int $days   Days since last check to require re-check
     * @param int $limit  Limit count
     * @param int $offset Offset
     *
     * @return array Array of link records
     */
    public static function get_links_need_recheck(int $days = 7, int $limit = 50, int $offset = 0): array
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} 
                WHERE last_checked_at IS NOT NULL 
                AND last_checked_at < DATE_SUB(NOW(), INTERVAL %d DAY)
                ORDER BY last_checked_at ASC 
                LIMIT %d OFFSET %d",
                $days,
                $limit,
                $offset
            ),
            ARRAY_A
        );
        
        return $results ?: [];
    }

    /**
     * Get links needing smart re-check
     *
     * Returns links in "problem status" for Level 2 smart re-check:
     * - broken_404, broken_410, broken_4xx
     * - dns_failed, probation_5xx, probation_timeout
     * - ssl_error, network_error, connection_failed
     *
     * @param int $limit  Limit count
     * @param int $offset Offset
     *
     * @return array Array of link records
     */
    public static function get_links_for_smart_recheck(int $limit = 50, int $offset = 0): array
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        // Build IN clause placeholders
        $placeholders = implode(', ', array_fill(0, count(self::PROBLEM_STATUSES), '%s'));
        
        // Build query parameter array
        $query_args = array_merge(self::PROBLEM_STATUSES, [$limit, $offset]);
        
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} 
                WHERE status IN ({$placeholders})
                ORDER BY 
                    CASE WHEN last_checked_at IS NULL THEN 0 ELSE 1 END,
                    last_checked_at ASC
                LIMIT %d OFFSET %d",
                ...$query_args
            ),
            ARRAY_A
        );
        
        return $results ?: [];
    }

    /**
     * Count links needing smart re-check
     *
     * @return int Count of links needing smart re-check
     */
    public static function count_links_for_smart_recheck(): int
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        // Build IN clause placeholders
        $placeholders = implode(', ', array_fill(0, count(self::PROBLEM_STATUSES), '%s'));
        
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE status IN ({$placeholders})",
                ...self::PROBLEM_STATUSES
            )
        );
    }

    /**
     * Get links by status group
     *
     * @param string $group   Group name (all, broken, suspicious, probation, auto_fixed)
     * @param int    $limit   Limit count
     * @param int    $offset  Offset
     * @param string $orderby Sort field (default id)
     * @param string $order   Sort direction (ASC or DESC, default DESC)
     *
     * @return array Array of link records
     */
    public static function get_links_by_group(string $group, int $limit = 50, int $offset = 0, string $orderby = 'id', string $order = 'DESC'): array
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        // Whitelist validate sort field to prevent SQL injection
        $allowed_orderby = ['id', 'post_id', 'url', 'domain', 'status', 'http_code', 'last_checked_at', 'first_seen_at'];
        if (!in_array($orderby, $allowed_orderby, true)) {
            $orderby = 'id';
        }
        
        // Validate sort direction
        $order = strtoupper($order) === 'ASC' ? 'ASC' : 'DESC';
        
        // If all group, return all links
        if ($group === 'all') {
            return self::get_all_links($limit, $offset, $orderby, $order);
        }
        
        // Get status list for group
        $statuses = self::STATUS_GROUPS[$group] ?? [];
        
        if (empty($statuses)) {
            return [];
        }
        
        // Build IN clause placeholders
        $placeholders = implode(', ', array_fill(0, count($statuses), '%s'));
        
        // Build query parameter array
        $query_args = array_merge($statuses, [$limit, $offset]);
        
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} 
                WHERE status IN ({$placeholders})
                ORDER BY {$orderby} {$order}
                LIMIT %d OFFSET %d",
                ...$query_args
            ),
            ARRAY_A
        );
        
        return $results ?: [];
    }

    /**
     * Count links in group
     *
     * @param string $group Group name
     *
     * @return int Link count
     */
    public static function count_links_by_group(string $group): int
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        // If all group, return all link count
        if ($group === 'all') {
            return self::count_all();
        }
        
        // Get status list for group
        $statuses = self::STATUS_GROUPS[$group] ?? [];
        
        if (empty($statuses)) {
            return 0;
        }
        
        // Build IN clause placeholders
        $placeholders = implode(', ', array_fill(0, count($statuses), '%s'));
        
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE status IN ({$placeholders})",
                ...$statuses
            )
        );
    }

    /**
     * Get links eligible for auto-fix redirect
     *
     * Conditions:
     * - status = 'redirect'
     * - http_code IN (301, 308)
     * - redirect_final_url is not empty
     *
     * @param int $limit Limit count
     *
     * @return array Array of link records
     */
    public static function get_links_for_auto_fix_redirect(int $limit = 50): array
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} 
                WHERE status = 'redirect'
                AND http_code IN (301, 308)
                AND redirect_final_url IS NOT NULL 
                AND redirect_final_url != ''
                ORDER BY last_checked_at ASC
                LIMIT %d",
                $limit
            ),
            ARRAY_A
        );
        
        return $results ?: [];
    }

    /**
     * Get links eligible for auto Wayback fix (only with existing snapshot)
     *
     * Conditions:
     * - status IN ('broken_404', 'broken_410')
     * - is_internal = 0 (external)
     * - wayback_snapshot_url is not empty (snapshot exists from previous check)
     *
     * @param int $limit Limit count
     *
     * @return array Array of link records
     * 
     * @deprecated Use get_links_for_auto_fix_wayback_all instead
     */
    public static function get_links_for_auto_fix_wayback(int $limit = 50): array
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} 
                WHERE status IN ('broken_404', 'broken_410')
                AND is_internal = 0
                AND wayback_snapshot_url IS NOT NULL 
                AND wayback_snapshot_url != ''
                ORDER BY last_checked_at ASC
                LIMIT %d",
                $limit
            ),
            ARRAY_A
        );
        
        return $results ?: [];
    }

    /**
     * Get all links eligible for Wayback fix attempt (including internal/external)
     *
     * Conditions:
     * - Status not in OK/fixed (pending, ok, redirect, fixed_*, unlinked)
     *   All other statuses (4xx, 5xx, DNS, SSL, suspicious, etc.) will try Wayback
     * - No longer limited to is_internal, internal links will also try Wayback if needed
     *
     * Difference from get_links_for_auto_fix_wayback:
     * Doesn't require wayback_snapshot_url to exist, because new logic will try to create snapshot
     *
     * @param int $limit Limit count
     *
     * @return array Array of link records
     */
    public static function get_links_for_auto_fix_wayback_all(int $limit = 50): array
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        $excluded_statuses = [
            'pending',
            'ok',
            'redirect',
            'fixed_redirect',
            'fixed_wayback',
            'fixed_wayback_auto',
            'fixed_unlinked',
            'fixed_unlinked_auto',
            'unlinked',
        ];
        
        $placeholders = implode(', ', array_fill(0, count($excluded_statuses), '%s'));
        $query = "
            SELECT * FROM {$table}
            WHERE status NOT IN ({$placeholders})
            ORDER BY 
                CASE WHEN wayback_snapshot_url IS NOT NULL AND wayback_snapshot_url != '' THEN 0 ELSE 1 END,
                last_checked_at ASC
            LIMIT %d
        ";
        
        $results = $wpdb->get_results(
            $wpdb->prepare(
                $query,
                ...array_merge($excluded_statuses, [$limit])
            ),
            ARRAY_A
        );
        
        return $results ?: [];
    }

    /**
     * Truncate all link records (TRUNCATE table)
     *
     * @return bool Whether successful
     */
    public static function truncate_all(): bool
    {
        global $wpdb;
        
        $table = self::get_table_name();
        
        // Use TRUNCATE to quickly clear table and reset auto-increment ID
        $result = $wpdb->query("TRUNCATE TABLE {$table}");
        
        return $result !== false;
    }

    /**
     * Count distinct posts that have at least one link, filtered by post types and statuses
     *
     * @param array $post_types    Post types to include
     * @param array $post_statuses Post statuses to include
     *
     * @return int Number of posts with links
     */
    public static function count_posts_with_links_in_scope(array $post_types, array $post_statuses): int
    {
        global $wpdb;

        if (empty($post_types) || empty($post_statuses)) {
            return 0;
        }

        $table = self::get_table_name();

        // Build placeholders for post types
        $type_placeholders = implode(', ', array_fill(0, count($post_types), '%s'));
        // Build placeholders for post statuses
        $status_placeholders = implode(', ', array_fill(0, count($post_statuses), '%s'));

        // Merge parameters: types first, then statuses
        $params = array_merge($post_types, $post_statuses);

        $sql = $wpdb->prepare(
            "SELECT COUNT(DISTINCT l.post_id) 
             FROM {$table} l
             INNER JOIN {$wpdb->posts} p ON p.ID = l.post_id
             WHERE p.post_type IN ({$type_placeholders})
               AND p.post_status IN ({$status_placeholders})",
            ...$params
        );

        return (int) $wpdb->get_var($sql);
    }

    /**
     * Count links for a specific post
     *
     * @param int $post_id Post ID
     *
     * @return int Number of links in the post
     */
    public static function count_links_by_post(int $post_id): int
    {
        global $wpdb;

        $table = self::get_table_name();

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE post_id = %d",
                $post_id
            )
        );
    }
}
