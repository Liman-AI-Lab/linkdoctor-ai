<?php
/**
 * Plugin Name: CSV Posts Importer
 * Description: Import posts or pages from a CSV export and show a success summary inside wp-admin.
 * Version: 1.0.0
 */

if (! defined('ABSPATH')) {
    exit;
}

final class WP_CSV_Posts_Importer {
    const MENU_SLUG = 'csv-posts-importer';

    private $last_result = [];

    public function __construct() {
        add_action('admin_menu', [$this, 'register_page']);
        add_action('admin_init', [$this, 'maybe_handle_import']);
        add_action('admin_notices', [$this, 'render_notices']);
    }

    public function register_page() {
        add_management_page(
            __('CSV Posts Import', 'csv-posts-importer'),
            __('CSV Posts Import', 'csv-posts-importer'),
            'manage_options',
            self::MENU_SLUG,
            [$this, 'render_page']
        );
    }

    public function maybe_handle_import() {
        if (
            empty($_POST['csv_posts_importer_nonce']) ||
            ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['csv_posts_importer_nonce'])), 'csv-posts-importer')
        ) {
            return;
        }

        if (! current_user_can('manage_options')) {
            return;
        }

        $this->last_result = $this->run_import();
    }

    private function run_import() {
        $summary = [
            'status'    => 'error',
            'message'   => '',
            'processed' => 0,
            'created'   => 0,
            'updated'   => 0,
            'skipped'   => 0,
            'failed'    => 0,
            'logs'      => [],
        ];

        if (empty($_FILES['csv_posts_file']['name'])) {
            $summary['message'] = __('Please choose a CSV file to import.', 'csv-posts-importer');
            return $summary;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';

        $overrides = [
            'test_form' => false,
            'mimes'     => [
                'csv' => 'text/csv',
            ],
        ];

        $upload = wp_handle_upload($_FILES['csv_posts_file'], $overrides);
        if (isset($upload['error'])) {
            $summary['message'] = sprintf(__('Upload failed: %s', 'csv-posts-importer'), $upload['error']);
            return $summary;
        }

        $path = $upload['file'];

        try {
            $rows = $this->parse_csv($path);
            if (empty($rows)) {
                $summary['message'] = __('No data rows were found in the CSV.', 'csv-posts-importer');
                return $summary;
            }

            foreach ($rows as $index => $row) {
                $summary['processed']++;
                try {
                    $status = $this->import_row($row);
                    $summary[$status]++;
                    $summary['logs'][] = sprintf(
                        __('Row %1$d: %2$s (%3$s)', 'csv-posts-importer'),
                        $summary['processed'],
                        ucfirst($status),
                        $row['title'] ?: $row['slug']
                    );
                } catch (Throwable $error) {
                    $summary['failed']++;
                    $summary['logs'][] = sprintf(
                        __('Row %1$d: Failed to import "%2$s" (%3$s)', 'csv-posts-importer'),
                        $summary['processed'],
                        $row['title'] ?: $row['slug'],
                        $error->getMessage()
                    );
                }
            }

            $summary['status'] = 'success';
            $summary['message'] = __('Import completed successfully.', 'csv-posts-importer');
        } catch (Throwable $error) {
            $summary['message'] = $error->getMessage();
        } finally {
            if (is_readable($path)) {
                unlink($path);
            }
        }

        return $summary;
    }

    private function parse_csv($path) {
        $handle = fopen($path, 'r');
        if (! $handle) {
            throw new RuntimeException(__('Unable to read the uploaded CSV file.', 'csv-posts-importer'));
        }

        $headers = fgetcsv($handle);
        if (! $headers) {
            fclose($handle);
            throw new RuntimeException(__('The CSV file is missing a header row.', 'csv-posts-importer'));
        }

        $normalized_headers = array_map([$this, 'normalize_header'], $headers);
        $rows = [];

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) === 1 && '' === trim($row[0])) {
                continue;
            }
            $assoc = [];
            foreach ($normalized_headers as $index => $key) {
                $assoc[$key] = isset($row[$index]) ? trim((string) $row[$index]) : '';
            }
            $rows[] = $assoc;
        }

        fclose($handle);

        return $rows;
    }

    private function normalize_header($value) {
        $normalized = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $value));
        return trim($normalized, '_');
    }

    private function import_row($row) {
        $title = $row['title'] ?? '';
        $content = $row['content'] ?? '';
        $slug = $row['slug'] ?? '';
        $post_type = $row['post_type'] ?? 'post';

        if (! $title && ! $content) {
            throw new RuntimeException(__('Missing both title and content.', 'csv-posts-importer'));
        }

        $sanitized_slug = $slug ? sanitize_title($slug) : sanitize_title($title);
        if (! $sanitized_slug) {
            throw new RuntimeException(__('Unable to determine a valid slug.', 'csv-posts-importer'));
        }

        $post_type = sanitize_key($post_type) ?: 'post';

        $existing = get_page_by_path($sanitized_slug, OBJECT, $post_type);

        $postarr = [
            'post_title'   => $title ?: $sanitized_slug,
            'post_content' => $content,
            'post_excerpt' => $row['excerpt'] ?? '',
            'post_status'  => $this->sanitize_status($row['status'] ?? ''),
            'post_name'    => $sanitized_slug,
            'post_type'    => $post_type,
            'post_author'  => $this->resolve_author_id($row),
            'comment_status' => $this->sanitize_comment_status($row['comment_status'] ?? ''),
            'ping_status'    => $this->sanitize_ping_status($row['ping_status'] ?? ''),
        ];

        if (! empty($row['date'])) {
            $timestamp = strtotime($row['date']);
            if ($timestamp) {
                $postarr['post_date'] = gmdate('Y-m-d H:i:s', $timestamp);
                $postarr['post_date_gmt'] = get_gmt_from_date($postarr['post_date']);
            }
        }

        if ($existing) {
            $postarr['ID'] = $existing->ID;
            $result_id = wp_update_post($postarr, true);
            if (is_wp_error($result_id)) {
                throw new RuntimeException($result_id->get_error_message());
            }
            $post_id = (int) $existing->ID;
            $action = 'updated';
        } else {
            $result_id = wp_insert_post($postarr, true);
            if (is_wp_error($result_id)) {
                throw new RuntimeException($result_id->get_error_message());
            }
            $post_id = (int) $result_id;
            $action = 'created';
        }

        $this->assign_terms($post_id, $post_type, 'category', $row['categories'] ?? '');
        $this->assign_terms($post_id, $post_type, 'post_tag', $row['tags'] ?? '');

        return $action;
    }

    private function sanitize_status($status) {
        $allowed = ['publish', 'future', 'draft', 'pending', 'private'];
        $normalized = strtolower($status);
        return in_array($normalized, $allowed, true) ? $normalized : 'draft';
    }

    private function sanitize_comment_status($status) {
        $normalized = strtolower($status);
        return in_array($normalized, ['open', 'closed'], true) ? $normalized : 'open';
    }

    private function sanitize_ping_status($status) {
        $normalized = strtolower($status);
        return in_array($normalized, ['open', 'closed'], true) ? $normalized : 'open';
    }

    private function resolve_author_id($row) {
        if (! empty($row['author_id'])) {
            $user = get_user_by('id', (int) $row['author_id']);
            if ($user) {
                return (int) $user->ID;
            }
        }

        if (! empty($row['author_username'])) {
            $user = get_user_by('login', sanitize_user($row['author_username']));
            if ($user) {
                return (int) $user->ID;
            }
        }

        return get_current_user_id();
    }

    private function assign_terms($post_id, $post_type, $taxonomy, $raw_terms) {
        if (! $raw_terms) {
            return;
        }

        $supported_taxonomies = get_object_taxonomies($post_type);
        if (! in_array($taxonomy, $supported_taxonomies, true)) {
            return;
        }

        $names = $this->split_terms($raw_terms);
        if (empty($names)) {
            return;
        }

        $term_ids = [];
        foreach ($names as $name) {
            $term = term_exists($name, $taxonomy);
            if ($term instanceof WP_Error) {
                continue;
            }

            if (! $term) {
                $term = wp_insert_term($name, $taxonomy);
                if ($term instanceof WP_Error) {
                    continue;
                }
            }

            if (is_array($term) && isset($term['term_id'])) {
                $term_ids[] = (int) $term['term_id'];
            } elseif (is_numeric($term)) {
                $term_ids[] = (int) $term;
            }
        }

        if ($term_ids) {
            wp_set_object_terms($post_id, $term_ids, $taxonomy, false);
        }
    }

    private function split_terms($terms) {
        $parts = preg_split('/[|,]+/', $terms);
        if (! $parts) {
            return [];
        }

        return array_values(
            array_filter(
                array_map('trim', $parts),
                static function ($value) {
                    return '' !== $value;
                }
            )
        );
    }

    public function render_page() {
        if (! current_user_can('manage_options')) {
            wp_die(__('You do not have permission to access this page.', 'csv-posts-importer'));
        }

        ?>
        <div class="wrap">
            <h1><?php esc_html_e('CSV Posts Import', 'csv-posts-importer'); ?></h1>
            <p><?php esc_html_e('Upload the Posts-Export-sample-50.csv file (or any compatible export) to import posts/pages into WordPress.', 'csv-posts-importer'); ?></p>
            <form method="post" enctype="multipart/form-data">
                <?php wp_nonce_field('csv-posts-importer', 'csv_posts_importer_nonce'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row">
                            <label for="csv_posts_file"><?php esc_html_e('CSV file', 'csv-posts-importer'); ?></label>
                        </th>
                        <td>
                            <input type="file" id="csv_posts_file" name="csv_posts_file" accept=".csv,text/csv" required />
                            <p class="description">
                                <?php esc_html_e('Use the Posts-Export-sample-50.csv file provided in the project root or export a similar CSV from another site.', 'csv-posts-importer'); ?>
                            </p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(__('Import now', 'csv-posts-importer')); ?>
            </form>

            <?php if (! empty($this->last_result['logs'])) : ?>
                <h2><?php esc_html_e('Latest run details', 'csv-posts-importer'); ?></h2>
                <ol>
                    <?php foreach ($this->last_result['logs'] as $log) : ?>
                        <li><?php echo esc_html($log); ?></li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </div>
        <?php
    }

    public function render_notices() {
        if (empty($this->last_result)) {
            return;
        }

        $class = 'notice notice-success';
        if ('success' !== $this->last_result['status']) {
            $class = 'notice notice-error';
        }

        ?>
        <div class="<?php echo esc_attr($class); ?>">
            <p>
                <?php
                echo esc_html(
                    sprintf(
                        '%s (%s %d / %s %d / %s %d / %s %d / %s %d)',
                        $this->last_result['message'],
                        __('Processed', 'csv-posts-importer'),
                        (int) $this->last_result['processed'],
                        __('Created', 'csv-posts-importer'),
                        (int) $this->last_result['created'],
                        __('Updated', 'csv-posts-importer'),
                        (int) $this->last_result['updated'],
                        __('Skipped', 'csv-posts-importer'),
                        (int) $this->last_result['skipped'],
                        __('Failed', 'csv-posts-importer'),
                        (int) $this->last_result['failed']
                    )
                );
                ?>
            </p>
        </div>
        <?php
    }
}

new WP_CSV_Posts_Importer();

