<?php
/**
 * Status Classifier Class
 *
 * Determine link status based on HTTP detection results
 *
 * @package LinkDoctorAI\Core
 */

namespace LinkDoctorAI\Core;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Classifier
 * 
 * Maps HttpChecker detection results to database status fields
 */
class Classifier
{
    /**
     * Classify link status based on detection result
     *
     * @param array $check_result Result array returned by HttpChecker::check_level1()
     *
     * @return array Classification result containing:
     *   - status (string): Status string
     *   - http_code (int|null): HTTP status code
     *   - error_type (string|null): Error type
     *   - redirect_final_url (string|null): Final URL after redirect
     *   - redirect_hops (int|null): Number of redirects
     */
    public static function classify(array $check_result): array
    {
        $error_type = $check_result['error_type'] ?? null;
        $http_code = $check_result['http_code'] ?? null;
        $final_url = $check_result['final_url'] ?? null;
        $redirect_chain = $check_result['redirect_chain'] ?? [];
        
        // Calculate redirect hops
        $redirect_hops = null;
        if (is_array($redirect_chain) && count($redirect_chain) > 0) {
            $redirect_hops = count($redirect_chain) - 1;
        }
        
        // Classify by error type
        if (!empty($error_type)) {
            $status = self::classify_by_error($error_type);
            
            return [
                'status'             => $status,
                'http_code'          => null,
                'error_type'         => $error_type,
                'redirect_final_url' => $final_url,
                'redirect_hops'      => $redirect_hops,
            ];
        }
        
        // Classify by HTTP status code
        $status = self::classify_by_http_code($http_code);
        
        return [
            'status'             => $status,
            'http_code'          => $http_code,
            'error_type'         => null,
            'redirect_final_url' => $final_url,
            'redirect_hops'      => $redirect_hops,
        ];
    }

    /**
     * Classify status by error type
     *
     * @param string $error_type Error type
     *
     * @return string Status string
     */
    private static function classify_by_error(string $error_type): string
    {
        switch ($error_type) {
            case 'dns':
                return 'dns_failed';
            
            case 'timeout':
                return 'probation_timeout';
            
            case 'ssl':
                return 'ssl_error';
            
            case 'connection_failed':
                return 'connection_failed';
            
            default:
                return 'network_error';
        }
    }

    /**
     * Classify status by HTTP status code
     *
     * @param int|null $http_code HTTP status code
     *
     * @return string Status string
     */
    private static function classify_by_http_code(?int $http_code): string
    {
        if ($http_code === null) {
            return 'unknown';
        }
        
        // 2xx success
        if ($http_code >= 200 && $http_code < 300) {
            return 'ok';
        }
        
        // 3xx redirect
        if ($http_code >= 300 && $http_code < 400) {
            return 'redirect';
        }
        
        // 404 not found
        if ($http_code === 404) {
            return 'broken_404';
        }
        
        // 410 gone
        if ($http_code === 410) {
            return 'broken_410';
        }
        
        // 4xx other client errors
        if ($http_code >= 400 && $http_code < 500) {
            return 'broken_4xx';
        }
        
        // 5xx server errors (may be temporary, mark as probation)
        if ($http_code >= 500 && $http_code < 600) {
            return 'probation_5xx';
        }
        
        // Other unknown status codes
        return 'unknown';
    }

    /**
     * Get list of all possible statuses
     *
     * @return array Status array, key is status code, value is description
     */
    public static function get_all_statuses(): array
    {
        return [
            'pending'           => __('Pending', 'linkdoctor-ai'),
            'ok'                => __('OK', 'linkdoctor-ai'),
            'redirect'          => __('Redirect', 'linkdoctor-ai'),
            'broken_404'        => __('Broken (404)', 'linkdoctor-ai'),
            'broken_410'        => __('Broken (410)', 'linkdoctor-ai'),
            'broken_4xx'        => __('Broken (4xx)', 'linkdoctor-ai'),
            'probation_5xx'     => __('Server Error (5xx)', 'linkdoctor-ai'),
            'probation_timeout' => __('Timeout', 'linkdoctor-ai'),
            'dns_failed'        => __('DNS Failed', 'linkdoctor-ai'),
            'ssl_error'         => __('SSL Error', 'linkdoctor-ai'),
            'connection_failed' => __('Connection Failed', 'linkdoctor-ai'),
            'network_error'     => __('Network Error', 'linkdoctor-ai'),
            'unknown'           => __('Unknown', 'linkdoctor-ai'),
        ];
    }

    /**
     * Check if status is "broken" category
     *
     * @param string $status Status
     *
     * @return bool Whether it's a broken status
     */
    public static function is_broken(string $status): bool
    {
        $broken_statuses = [
            'broken_404',
            'broken_410',
            'broken_4xx',
            'dns_failed',
            'ssl_error',
            'connection_failed',
            'network_error',
        ];
        
        return in_array($status, $broken_statuses, true);
    }

    /**
     * Check if status needs observation (may be temporary issue)
     *
     * @param string $status Status
     *
     * @return bool Whether it needs observation
     */
    public static function is_probation(string $status): bool
    {
        $probation_statuses = [
            'probation_5xx',
            'probation_timeout',
        ];
        
        return in_array($status, $probation_statuses, true);
    }
}
