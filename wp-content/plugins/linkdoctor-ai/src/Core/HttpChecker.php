<?php
/**
 * HTTP Checker Class
 *
 * Use WordPress HTTP API to perform link detection
 *
 * @package LinkDoctorAI\Core
 */

namespace LinkDoctorAI\Core;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class HttpChecker
 * 
 * HTTP link checker, supports Level 1 and Level 2 detection
 */
class HttpChecker
{
    /**
     * Common Chrome User-Agent string
     */
    const CHROME_USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

    /**
     * Level 1 default timeout (seconds)
     */
    const LEVEL1_TIMEOUT = 5;

    /**
     * Level 1 default concurrency
     */
    const LEVEL1_CONCURRENCY = 10;

    /**
     * Execute Level 1 HTTP detection
     *
     * Use wp_remote_get() to request URL, get status code and error type
     *
     * @param string $url  URL to detect
     * @param array  $args Optional request parameters, will override defaults
     *
     * @return array Detection result array containing:
     *   - ok (bool): Whether request was successful
     *   - http_code (int|null): HTTP status code
     *   - error_type (string|null): Error type (dns/ssl/timeout/http_request_failed)
     *   - final_url (string): Final URL
     *   - redirect_chain (array): Redirect chain
     */
    public static function check_level1(string $url, array $args = []): array
    {
        // Level 1 default request parameters (lightweight detection, shorter timeout)
        $default_args = [
            'timeout'     => self::LEVEL1_TIMEOUT,
            'redirection' => 5,
            'user-agent'  => 'LinkDoctorBot/1.0; +' . home_url(),
            'sslverify'   => true,
        ];
        
        return self::do_request($url, $default_args, $args);
    }

    /**
     * Batch execute Level 1 HTTP detection (concurrent)
     *
     * Use cURL multi for concurrent requests, significantly improving detection speed
     *
     * @param array $urls        URL array to detect, format: [id => url, ...]
     * @param int   $concurrency Concurrency count, default 10
     *
     * @return array Detection result array, format: [id => result, ...]
     */
    public static function check_level1_batch(array $urls, int $concurrency = self::LEVEL1_CONCURRENCY): array
    {
        if (empty($urls)) {
            return [];
        }

        // Fall back to sequential detection if cURL not available
        if (!function_exists('curl_multi_init')) {
            $results = [];
            foreach ($urls as $id => $url) {
                $results[$id] = self::check_level1($url);
            }
            return $results;
        }

        $results = [];
        $url_list = array_values($urls);
        $id_list = array_keys($urls);
        $total = count($urls);
        
        // Process in batches
        for ($offset = 0; $offset < $total; $offset += $concurrency) {
            $batch_urls = array_slice($url_list, $offset, $concurrency);
            $batch_ids = array_slice($id_list, $offset, $concurrency);
            
            $batch_results = self::do_curl_multi_request($batch_urls);
            
            foreach ($batch_results as $idx => $result) {
                $id = $batch_ids[$idx];
                $results[$id] = $result;
            }
        }
        
        return $results;
    }

    /**
     * Execute concurrent requests using cURL multi
     *
     * @param array $urls URL array
     *
     * @return array Results array
     */
    private static function do_curl_multi_request(array $urls): array
    {
        $multi_handle = curl_multi_init();
        $curl_handles = [];
        $results = [];
        
        $user_agent = 'LinkDoctorBot/1.0; +' . home_url();
        $timeout = self::LEVEL1_TIMEOUT;
        
        // Create cURL handles
        foreach ($urls as $idx => $url) {
            $ch = curl_init();
            
            curl_setopt_array($ch, [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HEADER         => true,
                CURLOPT_NOBODY         => false,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 5,
                CURLOPT_USERAGENT      => $user_agent,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_ENCODING       => '',  // Auto handle compression
            ]);
            
            curl_multi_add_handle($multi_handle, $ch);
            $curl_handles[$idx] = [
                'handle' => $ch,
                'url'    => $url,
            ];
        }
        
        // Execute concurrent requests
        $running = null;
        do {
            $status = curl_multi_exec($multi_handle, $running);
            if ($status > 0) {
                break;
            }
            // Wait for activity, avoid CPU spinning
            if ($running > 0) {
                curl_multi_select($multi_handle, 0.1);
            }
        } while ($running > 0);
        
        // Collect results
        foreach ($curl_handles as $idx => $data) {
            $ch = $data['handle'];
            $url = $data['url'];
            
            $error = curl_error($ch);
            $errno = curl_errno($ch);
            
            if ($errno !== 0 || !empty($error)) {
                // Request failed
                $results[$idx] = [
                    'ok'             => false,
                    'http_code'      => null,
                    'error_type'     => self::classify_curl_error($errno, $error),
                    'final_url'      => $url,
                    'redirect_chain' => [],
                ];
            } else {
                // Request successful
                $http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $final_url = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL) ?: $url;
                
                $redirect_chain = [];
                if ($url !== $final_url) {
                    $redirect_chain = [$url, $final_url];
                } else {
                    $redirect_chain = [$url];
                }
                
                $results[$idx] = [
                    'ok'             => true,
                    'http_code'      => $http_code,
                    'error_type'     => null,
                    'final_url'      => $final_url,
                    'redirect_chain' => $redirect_chain,
                ];
            }
            
            curl_multi_remove_handle($multi_handle, $ch);
            curl_close($ch);
        }
        
        curl_multi_close($multi_handle);
        
        return $results;
    }

    /**
     * Classify error type by cURL error code and message
     *
     * @param int    $errno cURL error code
     * @param string $error cURL error message
     *
     * @return string Error type
     */
    private static function classify_curl_error(int $errno, string $error): string
    {
        // DNS error
        if ($errno === CURLE_COULDNT_RESOLVE_HOST || $errno === CURLE_COULDNT_RESOLVE_PROXY) {
            return 'dns';
        }
        
        // SSL error
        if (in_array($errno, [
            CURLE_SSL_CONNECT_ERROR,
            CURLE_SSL_CERTPROBLEM,
            CURLE_SSL_CIPHER,
            CURLE_SSL_CACERT,
            CURLE_SSL_CACERT_BADFILE,
            CURLE_SSL_CRL_BADFILE,
            CURLE_SSL_ISSUER_ERROR,
        ], true)) {
            return 'ssl';
        }
        
        // Timeout error
        if ($errno === CURLE_OPERATION_TIMEDOUT || $errno === CURLE_OPERATION_TIMEOUTED) {
            return 'timeout';
        }
        
        // Connection failed
        if ($errno === CURLE_COULDNT_CONNECT) {
            return 'connection_failed';
        }
        
        // Further classify by error message
        $error_lower = strtolower($error);
        
        if (strpos($error_lower, 'ssl') !== false || strpos($error_lower, 'certificate') !== false) {
            return 'ssl';
        }
        
        if (strpos($error_lower, 'timeout') !== false || strpos($error_lower, 'timed out') !== false) {
            return 'timeout';
        }
        
        if (strpos($error_lower, 'resolve') !== false || strpos($error_lower, 'dns') !== false) {
            return 'dns';
        }
        
        return 'http_request_failed';
    }

    /**
     * Execute Level 2 HTTP detection (smart re-check)
     *
     * Use browser-like requests for re-checking problematic links
     *
     * @param string $url  URL to detect
     * @param array  $args Optional request parameters, will override defaults
     *
     * @return array Detection result array, same structure as check_level1()
     */
    public static function check_level2(string $url, array $args = []): array
    {
        // Level 2 default request parameters (more like real browser)
        $default_args = [
            'timeout'     => 15,
            'redirection' => 5,
            'user-agent'  => self::CHROME_USER_AGENT,
            'sslverify'   => true,
            'headers'     => [
                'Referer'         => home_url('/'),
                'Accept'          => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8',
                'Accept-Language' => 'en-US,en;q=0.9,zh-CN;q=0.8,zh;q=0.7',
                'Accept-Encoding' => 'gzip, deflate, br',
                'Cache-Control'   => 'no-cache',
                'Pragma'          => 'no-cache',
            ],
        ];
        
        return self::do_request($url, $default_args, $args);
    }

    /**
     * Execute HTTP request (private method, shared by Level 1 and Level 2)
     *
     * @param string $url          URL to detect
     * @param array  $default_args Default parameters
     * @param array  $custom_args  Custom parameters (override defaults)
     *
     * @return array Detection result array
     */
    private static function do_request(string $url, array $default_args, array $custom_args = []): array
    {
        // Merge user parameters (user parameters take priority)
        // For headers, need recursive merge
        if (isset($custom_args['headers']) && isset($default_args['headers'])) {
            $custom_args['headers'] = array_merge($default_args['headers'], $custom_args['headers']);
        }
        $request_args = array_merge($default_args, $custom_args);
        
        // Execute HTTP request
        $response = wp_remote_get($url, $request_args);
        
        // Handle WP_Error
        if (is_wp_error($response)) {
            return self::handle_error($response, $url);
        }
        
        // Handle success response
        return self::handle_success($response, $url);
    }

    /**
     * Handle request error
     *
     * @param \WP_Error $error Error object
     * @param string    $url   Original URL
     *
     * @return array Error result array
     */
    private static function handle_error(\WP_Error $error, string $url): array
    {
        $error_code = $error->get_error_code();
        $error_message = $error->get_error_message();
        
        // Classify error type
        $error_type = self::classify_error($error_code, $error_message);
        
        return [
            'ok'             => false,
            'http_code'      => null,
            'error_type'     => $error_type,
            'final_url'      => $url,
            'redirect_chain' => [],
        ];
    }

    /**
     * Handle success response
     *
     * @param array  $response HTTP response
     * @param string $url      Original URL
     *
     * @return array Success result array
     */
    private static function handle_success(array $response, string $url): array
    {
        // Get HTTP status code
        $http_code = (int) wp_remote_retrieve_response_code($response);
        
        // Get final URL
        // Try to get from response headers (some servers may set this)
        $final_url = wp_remote_retrieve_header($response, 'x-final-url');
        
        // If no x-final-url header, try to get from response
        if (empty($final_url)) {
            // Check if there's a redirected URL (WordPress HTTP API auto-follows redirects)
            // Can get from http_response object in response array
            if (isset($response['http_response']) && is_object($response['http_response'])) {
                $http_response = $response['http_response'];
                if (method_exists($http_response, 'get_response_object')) {
                    $response_object = $http_response->get_response_object();
                    if ($response_object && isset($response_object->url)) {
                        $final_url = $response_object->url;
                    }
                }
            }
        }
        
        // If still empty, use original URL
        if (empty($final_url)) {
            $final_url = $url;
        }
        
        // Build redirect chain
        // Simple implementation: if final URL differs from original, at least one redirect occurred
        $redirect_chain = [];
        if ($url !== $final_url) {
            $redirect_chain = [$url, $final_url];
        } else {
            $redirect_chain = [$url];
        }
        
        return [
            'ok'             => true,
            'http_code'      => $http_code,
            'error_type'     => null,
            'final_url'      => $final_url,
            'redirect_chain' => $redirect_chain,
        ];
    }

    /**
     * Classify error type by error code and message
     *
     * @param string $error_code    Error code
     * @param string $error_message Error message
     *
     * @return string Error type (dns/ssl/timeout/http_request_failed)
     */
    private static function classify_error(string $error_code, string $error_message): string
    {
        $error_message_lower = strtolower($error_message);
        $error_code_lower = strtolower($error_code);
        
        // DNS error detection
        $dns_patterns = [
            'could not resolve',
            'couldn\'t resolve',
            'name or service not known',
            'no such host',
            'getaddrinfo',
            'dns',
            'name resolution',
        ];
        
        foreach ($dns_patterns as $pattern) {
            if (strpos($error_message_lower, $pattern) !== false || strpos($error_code_lower, $pattern) !== false) {
                return 'dns';
            }
        }
        
        // SSL/certificate error detection
        $ssl_patterns = [
            'ssl',
            'certificate',
            'cert',
            'tls',
            'secure connection',
            'ssl_connect',
            'ssl certificate',
            'ssl peer certificate',
            'ssl_cacert',
        ];
        
        foreach ($ssl_patterns as $pattern) {
            if (strpos($error_message_lower, $pattern) !== false || strpos($error_code_lower, $pattern) !== false) {
                return 'ssl';
            }
        }
        
        // Timeout error detection
        $timeout_patterns = [
            'timed out',
            'timeout',
            'time out',
            'connection timed',
            'operation timed',
        ];
        
        foreach ($timeout_patterns as $pattern) {
            if (strpos($error_message_lower, $pattern) !== false || strpos($error_code_lower, $pattern) !== false) {
                return 'timeout';
            }
        }
        
        // Connection refused/reset
        $connection_patterns = [
            'connection refused',
            'connection reset',
            'connection failed',
            'couldn\'t connect',
            'could not connect',
            'failed to connect',
        ];
        
        foreach ($connection_patterns as $pattern) {
            if (strpos($error_message_lower, $pattern) !== false) {
                return 'connection_failed';
            }
        }
        
        // Other errors uniformly classified
        return 'http_request_failed';
    }
}
