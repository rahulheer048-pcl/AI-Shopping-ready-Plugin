<?php

/**
 * Handles persistence and retrieval of AI product analyses.
 *
 * @package AI_Shopping_Ready
 */

if (! defined('ABSPATH')) {
    exit;
}

class ASR_AI_Analysis_Repository
{
    private const RESPONSE_VERSION = '1.0.0';

    private const MAX_SNAPSHOT_BYTES = 65536;

    private const MAX_METADATA_BYTES = 1048576;

    private $wpdb;

    private $table_name;

    private $response_handler;

    /**
     * Initialize repository dependencies.
     */
    public function __construct()
    {
        global $wpdb;

        $this->wpdb = $wpdb;

        $tables = ASR_Database::get_table_names();

        $this->table_name = $tables['product_analysis'];

        $this->response_handler =
            new ASR_AI_Response_Handler();
    }

    /**
     * Save a validated AI analysis and its product snapshot.
     *
     * @return int|WP_Error
     */
    public function save_analysis(
        $prepared_response,
        $product_data
    ) {
        // Validate the prepared response before persistence.
        $response = $this->validate_response(
            $prepared_response
        );

        if (is_wp_error($response)) {
            return $response;
        }

        // Validate the exact product snapshot.
        $snapshot = $this->encode_snapshot(
            $product_data,
            $response['product_id']
        );

        if (is_wp_error($snapshot)) {
            return $snapshot;
        }

        // Prepare AI-specific metadata.
        $metadata = array(
            'response_version' =>
            $response['response_version'],

            'summary' =>
            $response['summary'],

            'issues' =>
            $response['issues'],

            'total_issues' =>
            $response['total_issues'],

            'missing_information' =>
            $response['missing_information'],

            'total_missing_information' =>
            $response['total_missing_information'],

            'usage' =>
            $response['usage'],

            'metadata' =>
            $response['metadata'],
        );

        $metadata_json = wp_json_encode($metadata);

        if (
            false === $metadata_json ||
            strlen($metadata_json) >
            self::MAX_METADATA_BYTES
        ) {
            return $this->error(
                'metadata_encoding_failed',
                'Unable to encode AI analysis metadata.'
            );
        }

        // Build the database record using existing columns.
        $record = array(
            'product_id' =>
            $response['product_id'],

            'analysis_version' =>
            $response['response_version'],

            'analysis_type' =>
            'ai',

            'ai_request_id' =>
            $response['request_id'],

            'status' =>
            'completed',

            'overall_score' =>
            $response['score'],

            'ai_provider' =>
            $response['provider'],

            'ai_model' =>
            $response['model'],

            'ai_status' =>
            'completed',

            'prompt_version' =>
            null,

            'analysis_metadata' =>
            $metadata_json,

            'product_data_snapshot' =>
            $snapshot,

            'analysis_started_at' =>
            $response['analysis_started_at'],

            'analysis_completed_at' =>
            $response['analysis_completed_at'],

            'created_at' =>
            current_time('mysql', true),
        );

        // Check whether this request has already been saved.
        $existing = $this->find_request_row(
            $response['request_id']
        );

        if (is_wp_error($existing)) {
            return $existing;
        }

        if (null !== $existing) {
            return $this->resolve_existing_record(
                $existing,
                $record
            );
        }

        $formats = array(
            '%d',
            '%s',
            '%s',
            '%s',
            '%s',
            '%f',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
        );

        // Suppress database output for expected duplicate races.
        $previous_suppression =
            $this->wpdb->suppress_errors(true);

        try {

            $inserted = $this->wpdb->insert(
                $this->table_name,
                $record,
                $formats
            );

            $analysis_id =
                (int) $this->wpdb->insert_id;
        } finally {

            $this->wpdb->suppress_errors(
                $previous_suppression
            );
        }

        if (
            1 === $inserted &&
            $analysis_id > 0
        ) {
            return $analysis_id;
        }

        // Another process may have inserted the same UUID.
        $existing = $this->find_request_row(
            $response['request_id']
        );

        if (is_wp_error($existing)) {
            return $existing;
        }

        if (null !== $existing) {
            return $this->resolve_existing_record(
                $existing,
                $record
            );
        }

        error_log(
            '[ASR AI Repository] Analysis insertion failed.'
        );

        return $this->error(
            'insert_failed',
            'Unable to save the AI analysis.'
        );
    }

    /**
     * Retrieve an AI analysis using its local analysis ID.
     *
     * @return array|WP_Error
     */
    public function get_analysis($analysis_id)
    {
        if (
            ! is_int($analysis_id) ||
            $analysis_id <= 0
        ) {
            return $this->error(
                'invalid_analysis_id',
                'Invalid AI analysis identifier.'
            );
        }

        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT *
                 FROM `{$this->table_name}`
                 WHERE analysis_id = %d
                 AND analysis_type = %s
                 LIMIT 1",
                $analysis_id,
                'ai'
            ),
            ARRAY_A
        );

        return $this->process_query_result($row);
    }

    /**
     * Retrieve an AI analysis using its Central Server UUID.
     *
     * @return array|WP_Error
     */
    public function get_by_request_id($request_id)
    {
        if (! $this->valid_request_id($request_id)) {
            return $this->error(
                'invalid_request_id',
                'Invalid AI request identifier.'
            );
        }

        $row = $this->find_request_row(
            strtolower($request_id)
        );

        if (is_wp_error($row)) {
            return $row;
        }

        return $this->process_query_result($row);
    }

    /**
     * Retrieve the latest completed AI analysis for a product.
     *
     * @return array|WP_Error
     */
    public function get_latest_analysis($product_id)
    {
        if (
            ! is_int($product_id) ||
            $product_id <= 0
        ) {
            return $this->error(
                'invalid_product_id',
                'Invalid WooCommerce product identifier.'
            );
        }

        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT *
                 FROM `{$this->table_name}`
                 WHERE product_id = %d
                 AND analysis_type = %s
                 AND status = %s
                 AND ai_status = %s
                 ORDER BY analysis_completed_at DESC,
                          analysis_id DESC
                 LIMIT 1",
                $product_id,
                'ai',
                'completed',
                'completed'
            ),
            ARRAY_A
        );

        return $this->process_query_result($row);
    }


    /**
     * Retrieve latest completed AI analysis summaries
     * for a batch of WooCommerce products.
     *
     * @param array $product_ids WooCommerce product IDs.
     * @return array|WP_Error
     */
    public function get_latest_analyses_for_products(
        array $product_ids
    ) {
        // Return an empty result when no products are supplied.
        if (empty($product_ids)) {
            return array();
        }

        // Limit batch size to protect database performance.
        if (count($product_ids) > 100) {
            return $this->error(
                'batch_limit_exceeded',
                'Too many products requested.'
            );
        }

        // Validate every supplied product identifier.
        foreach ($product_ids as $product_id) {

            if (
                ! is_int($product_id) ||
                $product_id <= 0
            ) {
                return $this->error(
                    'invalid_product_id',
                    'Invalid product identifier.'
                );
            }
        }

        $product_ids = array_values(
            array_unique($product_ids)
        );

        // Generate safe SQL placeholders.
        $placeholders = implode(
            ', ',
            array_fill(
                0,
                count($product_ids),
                '%d'
            )
        );

        // Select only the latest completed AI analysis per product.
        $sql = "
        SELECT
            a.analysis_id,
            a.product_id,
            a.overall_score,
            a.ai_provider,
            a.ai_model,
            a.analysis_completed_at
        FROM `{$this->table_name}` AS a
        WHERE a.product_id IN ({$placeholders})
        AND a.analysis_type = 'ai'
        AND a.status = 'completed'
        AND a.ai_status = 'completed'
        AND NOT EXISTS (
            SELECT 1
            FROM `{$this->table_name}` AS newer
            WHERE newer.product_id = a.product_id
            AND newer.analysis_type = 'ai'
            AND newer.status = 'completed'
            AND newer.ai_status = 'completed'
            AND (
                newer.analysis_completed_at >
                    a.analysis_completed_at
                OR (
                    newer.analysis_completed_at =
                        a.analysis_completed_at
                    AND newer.analysis_id > a.analysis_id
                )
            )
        )
        ORDER BY a.product_id ASC
    ";

        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                $sql,
                $product_ids
            ),
            ARRAY_A
        );

        if (
            '' !== $this->wpdb->last_error ||
            ! is_array($rows)
        ) {
            return $this->error(
                'batch_query_failed',
                'Unable to retrieve product AI scores.'
            );
        }

        $analyses = array();

        // Index results using WooCommerce product IDs.
        foreach ($rows as $row) {

            $summary = $this->prepare_analysis_summary($row);

            if (is_wp_error($summary)) {
                return $summary;
            }

            $analyses[$summary['product_id']] = $summary;
        }

        return $analyses;
    }

    /**
     * Retrieve paginated AI analysis history for a product.
     *
     * @return array|WP_Error
     */
    public function get_analysis_history(
        int $product_id,
        int $page = 1,
        int $limit = 10
    ) {
        // Validate pagination parameters.
        if (
            $product_id <= 0 ||
            $page < 1 ||
            $page > 100000 ||
            $limit < 1 ||
            $limit > 50
        ) {
            return $this->error(
                'invalid_history_parameters',
                'Invalid analysis history parameters.'
            );
        }

        // Count completed AI analyses for the product.
        $total = $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*)
             FROM `{$this->table_name}`
             WHERE product_id = %d
             AND analysis_type = 'ai'
             AND status = 'completed'
             AND ai_status = 'completed'",
                $product_id
            )
        );

        if (
            '' !== $this->wpdb->last_error ||
            null === $total
        ) {
            return $this->error(
                'history_count_failed',
                'Unable to count AI analysis records.'
            );
        }

        $total = (int) $total;

        $total_pages = (int) ceil($total / $limit);

        $offset = ($page - 1) * $limit;

        // Retrieve lightweight history records.
        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT
                analysis_id,
                product_id,
                overall_score,
                ai_provider,
                ai_model,
                analysis_completed_at
             FROM `{$this->table_name}`
             WHERE product_id = %d
             AND analysis_type = 'ai'
             AND status = 'completed'
             AND ai_status = 'completed'
             ORDER BY analysis_completed_at DESC,
                      analysis_id DESC
             LIMIT %d OFFSET %d",
                $product_id,
                $limit,
                $offset
            ),
            ARRAY_A
        );

        if (
            '' !== $this->wpdb->last_error ||
            ! is_array($rows)
        ) {
            return $this->error(
                'history_query_failed',
                'Unable to retrieve AI analysis history.'
            );
        }

        $history = array();

        foreach ($rows as $row) {

            $summary = $this->prepare_analysis_summary($row);

            if (is_wp_error($summary)) {
                return $summary;
            }

            $history[] = $summary;
        }

        return array(
            'product_id' => $product_id,
            'history' => $history,
            'pagination' => array(
                'current_page' => $page,
                'per_page' => $limit,
                'total_records' => $total,
                'total_pages' => $total_pages,
            ),
        );
    }

    /**
     * Calculate AI analysis statistics for eligible products.
     *
     * @return array|WP_Error
     */
    public function get_dashboard_statistics()
    {
        // Count current eligible WooCommerce products.
        $eligible_products = $this->wpdb->get_var(
            "SELECT COUNT(*)
         FROM `{$this->wpdb->posts}` AS p
         WHERE p.post_type = 'product'
         AND p.post_status = 'publish'
         AND p.post_password = ''
         AND NOT (
             EXISTS (
                 SELECT 1
                 FROM `{$this->wpdb->term_relationships}` AS tr
                 INNER JOIN `{$this->wpdb->term_taxonomy}` AS tt
                     ON tt.term_taxonomy_id = tr.term_taxonomy_id
                 INNER JOIN `{$this->wpdb->terms}` AS t
                     ON t.term_id = tt.term_id
                 WHERE tr.object_id = p.ID
                 AND tt.taxonomy = 'product_visibility'
                 AND t.slug = 'exclude-from-catalog'
             )
             AND EXISTS (
                 SELECT 1
                 FROM `{$this->wpdb->term_relationships}` AS tr
                 INNER JOIN `{$this->wpdb->term_taxonomy}` AS tt
                     ON tt.term_taxonomy_id = tr.term_taxonomy_id
                 INNER JOIN `{$this->wpdb->terms}` AS t
                     ON t.term_id = tt.term_id
                 WHERE tr.object_id = p.ID
                 AND tt.taxonomy = 'product_visibility'
                 AND t.slug = 'exclude-from-search'
             )
         )"
        );

        if (
            '' !== $this->wpdb->last_error ||
            null === $eligible_products
        ) {
            return $this->error(
                'eligible_count_failed',
                'Unable to count eligible products.'
            );
        }

        // Calculate statistics using the latest analysis per product.
        $statistics = $this->wpdb->get_row(
            "SELECT
            COUNT(*) AS analyzed_products,
            AVG(a.overall_score) AS average_score
         FROM `{$this->table_name}` AS a
         INNER JOIN `{$this->wpdb->posts}` AS p
            ON p.ID = a.product_id
         WHERE a.analysis_type = 'ai'
         AND a.status = 'completed'
         AND a.ai_status = 'completed'
         AND p.post_type = 'product'
         AND p.post_status = 'publish'
         AND p.post_password = ''
         AND NOT (
             EXISTS (
                 SELECT 1
                 FROM `{$this->wpdb->term_relationships}` AS tr
                 INNER JOIN `{$this->wpdb->term_taxonomy}` AS tt
                     ON tt.term_taxonomy_id = tr.term_taxonomy_id
                 INNER JOIN `{$this->wpdb->terms}` AS t
                     ON t.term_id = tt.term_id
                 WHERE tr.object_id = p.ID
                 AND tt.taxonomy = 'product_visibility'
                 AND t.slug = 'exclude-from-catalog'
             )
             AND EXISTS (
                 SELECT 1
                 FROM `{$this->wpdb->term_relationships}` AS tr
                 INNER JOIN `{$this->wpdb->term_taxonomy}` AS tt
                     ON tt.term_taxonomy_id = tr.term_taxonomy_id
                 INNER JOIN `{$this->wpdb->terms}` AS t
                     ON t.term_id = tt.term_id
                 WHERE tr.object_id = p.ID
                 AND tt.taxonomy = 'product_visibility'
                 AND t.slug = 'exclude-from-search'
             )
         )
         AND NOT EXISTS (
             SELECT 1
             FROM `{$this->table_name}` AS newer
             WHERE newer.product_id = a.product_id
             AND newer.analysis_type = 'ai'
             AND newer.status = 'completed'
             AND newer.ai_status = 'completed'
             AND (
                 newer.analysis_completed_at >
                    a.analysis_completed_at
                 OR (
                     newer.analysis_completed_at =
                        a.analysis_completed_at
                     AND newer.analysis_id > a.analysis_id
                 )
             )
         )",
            ARRAY_A
        );

        if (
            '' !== $this->wpdb->last_error ||
            ! is_array($statistics)
        ) {
            return $this->error(
                'statistics_query_failed',
                'Unable to retrieve AI dashboard statistics.'
            );
        }

        $eligible_products = (int) $eligible_products;

        $analyzed_products =
            (int) $statistics['analyzed_products'];

        $average_score =
            null === $statistics['average_score']
            ? null
            : round(
                (float) $statistics['average_score'],
                2
            );

        return array(
            'eligible_products' => $eligible_products,

            'analyzed_products' => $analyzed_products,

            'pending_products' => max(
                0,
                $eligible_products - $analyzed_products
            ),

            'average_score' => $average_score,
        );
    }

    /**
     * Prepare a lightweight AI analysis summary.
     *
     * @return array|WP_Error
     */
    private function prepare_analysis_summary(array $row)
    {
        $analysis_id =
            (int) ($row['analysis_id'] ?? 0);

        $product_id =
            (int) ($row['product_id'] ?? 0);

        $score = $row['overall_score'] ?? null;

        if (
            $analysis_id <= 0 ||
            $product_id <= 0 ||
            ! is_numeric($score) ||
            ! is_finite((float) $score) ||
            (float) $score < 0 ||
            (float) $score > 100 ||
            floor((float) $score) !== (float) $score
        ) {
            return $this->error(
                'invalid_analysis_summary',
                'Invalid stored analysis summary.'
            );
        }

        $provider = $row['ai_provider'] ?? null;

        $model = $row['ai_model'] ?? null;

        $completed_at =
            $row['analysis_completed_at'] ?? null;

        if (
            ! is_string($provider) ||
            ! preg_match(
                '/^[a-zA-Z0-9][a-zA-Z0-9._:\/-]{0,49}$/D',
                $provider
            ) ||
            ! is_string($model) ||
            ! preg_match(
                '/^[a-zA-Z0-9][a-zA-Z0-9._:\/-]{0,99}$/D',
                $model
            ) ||
            ! is_string($completed_at)
        ) {
            return $this->error(
                'invalid_analysis_summary',
                'Invalid stored analysis metadata.'
            );
        }

        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $completed_at,
            new DateTimeZone('UTC')
        );

        if (
            false === $date ||
            $date->format('Y-m-d H:i:s') !== $completed_at
        ) {
            return $this->error(
                'invalid_analysis_summary',
                'Invalid stored analysis timestamp.'
            );
        }

        return array(
            'analysis_id' => $analysis_id,
            'product_id' => $product_id,
            'score' => (int) $score,
            'provider' => $provider,
            'model' => $model,
            'analysis_completed_at' => $completed_at,
        );
    }

    /**
     * Validate the persistence-ready response contract.
     */
    private function validate_response($response)
    {
        if (is_wp_error($response)) {
            return $response;
        }

        if (
            ! is_array($response) ||
            self::RESPONSE_VERSION !==
            ($response['response_version'] ?? null) ||
            ! is_int($response['product_id'] ?? null) ||
            $response['product_id'] <= 0
        ) {
            return $this->error(
                'invalid_response',
                'Invalid prepared AI analysis response.'
            );
        }

        // Reuse the existing response handler for validation.
        $original = array(
            'success' => true,

            'analysis_type' =>
            $response['analysis_type'] ?? null,

            'product_id' =>
            $response['product_id'],

            'request_id' =>
            $response['request_id'] ?? null,

            'request_status' =>
            $response['request_status'] ?? null,

            'provider' =>
            $response['provider'] ?? null,

            'model' =>
            $response['model'] ?? null,

            'data' => array(
                'score' =>
                $response['score'] ?? null,

                'summary' =>
                $response['summary'] ?? null,

                'issues' =>
                $response['issues'] ?? null,

                'missing_information' =>
                $response['missing_information'] ?? null,
            ),

            'usage' =>
            $response['usage'] ?? null,

            'metadata' =>
            $response['metadata'] ?? null,

            'analysis_started_at' =>
            $response['analysis_started_at'] ?? null,

            'analysis_completed_at' =>
            $response['analysis_completed_at'] ?? null,
        );

        $validated = $this->response_handler->prepare(
            $original,
            $response['product_id']
        );

        if (is_wp_error($validated)) {
            return $validated;
        }

        // Reject modified or incomplete prepared responses.
        foreach ($validated as $key => $value) {

            if (
                ! array_key_exists($key, $response) ||
                $response[$key] !== $value
            ) {
                return $this->error(
                    'invalid_response_contract',
                    'The prepared AI response is inconsistent.'
                );
            }
        }

        return $validated;
    }

    /**
     * Validate and encode the analyzed product snapshot.
     */
    private function encode_snapshot(
        $product_data,
        int $product_id
    ) {
        if (
            ! is_array($product_data) ||
            empty($product_data) ||
            $product_id !== ($product_data['id'] ?? null) ||
            ! is_string($product_data['name'] ?? null) ||
            '' === trim($product_data['name'])
        ) {
            return $this->error(
                'invalid_snapshot',
                'The product snapshot is invalid or mismatched.'
            );
        }

        // Only allow fields supported by the AI product mapper.
        $allowed_fields = array(
            'id',
            'name',
            'slug',
            'sku',
            'type',
            'status',
            'description',
            'short_description',
            'permalink',
            'price',
            'regular_price',
            'sale_price',
            'currency',
            'stock_status',
            'image_id',
            'gallery_image_ids',
            'category_ids',
            'categories',
            'tag_ids',
            'tags',
            'attributes',
            'dimensions',
            'weight',
        );

        $unknown_fields = array_diff(
            array_keys($product_data),
            $allowed_fields
        );

        if (! empty($unknown_fields)) {
            return $this->error(
                'unsupported_snapshot_fields',
                'The product snapshot contains unsupported fields.'
            );
        }

        // Preserve the supplied analyzed product data.
        $json = wp_json_encode($product_data);

        if (
            false === $json ||
            strlen($json) > self::MAX_SNAPSHOT_BYTES
        ) {
            return $this->error(
                'snapshot_encoding_failed',
                'Unable to encode the product snapshot.'
            );
        }

        return $json;
    }

    /**
     * Find a record using its globally unique request UUID.
     */
    private function find_request_row(string $request_id)
    {
        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT *
                 FROM `{$this->table_name}`
                 WHERE ai_request_id = %s
                 LIMIT 1",
                $request_id
            ),
            ARRAY_A
        );

        if ('' !== $this->wpdb->last_error) {
            return $this->error(
                'query_failed',
                'Unable to retrieve the AI analysis.'
            );
        }

        return $row;
    }

    /**
     * Resolve repeated requests without overwriting history.
     */
    private function resolve_existing_record(
        array $existing,
        array $record
    ) {
        // A UUID must not be reused with different data.
        foreach ($record as $field => $value) {

            // Record creation time may differ during a retry.
            if ('created_at' === $field) {
                continue;
            }

            if (! array_key_exists($field, $existing)) {
                return $this->error(
                    'request_conflict',
                    'The existing request record is incomplete.'
                );
            }

            if ('overall_score' === $field) {

                if (
                    ! is_numeric($existing[$field]) ||
                    (float) $existing[$field] !==
                    (float) $value
                ) {
                    return $this->error(
                        'request_conflict',
                        'The request UUID has conflicting data.'
                    );
                }

                continue;
            }

            if ('product_id' === $field) {

                if (
                    (string) $existing[$field] !==
                    (string) $value
                ) {
                    return $this->error(
                        'request_conflict',
                        'The request UUID belongs to another product.'
                    );
                }

                continue;
            }

            if ($existing[$field] !== $value) {
                return $this->error(
                    'request_conflict',
                    'The request UUID has conflicting data.'
                );
            }
        }

        $analysis_id =
            (int) ($existing['analysis_id'] ?? 0);

        if ($analysis_id <= 0) {
            return $this->error(
                'invalid_stored_record',
                'The existing analysis identifier is invalid.'
            );
        }

        // Return the original ID for an identical retry.
        return $analysis_id;
    }

    /**
     * Validate and decode a database query result.
     */
    private function process_query_result($row)
    {
        if ('' !== $this->wpdb->last_error) {
            return $this->error(
                'query_failed',
                'Unable to retrieve the AI analysis.'
            );
        }

        if (null === $row) {
            return $this->error(
                'analysis_not_found',
                'AI analysis was not found.'
            );
        }

        if (
            ! is_array($row) ||
            'ai' !== ($row['analysis_type'] ?? null) ||
            'completed' !== ($row['status'] ?? null) ||
            'completed' !== ($row['ai_status'] ?? null) ||
            ! $this->valid_request_id(
                $row['ai_request_id'] ?? null
            )
        ) {
            return $this->error(
                'invalid_stored_record',
                'The stored AI analysis is invalid.'
            );
        }

        try {

            $metadata = json_decode(
                $row['analysis_metadata'] ?? '',
                true,
                64,
                JSON_THROW_ON_ERROR
            );

            $snapshot = json_decode(
                $row['product_data_snapshot'] ?? '',
                true,
                64,
                JSON_THROW_ON_ERROR
            );
        } catch (Throwable $exception) {

            return $this->error(
                'invalid_stored_json',
                'Stored AI analysis data could not be decoded.'
            );
        }

        if (
            ! is_array($metadata) ||
            ! is_array($snapshot)
        ) {
            return $this->error(
                'invalid_stored_record',
                'Stored AI analysis data is incomplete.'
            );
        }

        $analysis_id =
            (int) ($row['analysis_id'] ?? 0);

        $product_id =
            (int) ($row['product_id'] ?? 0);

        $score = $row['overall_score'] ?? null;

        if (
            $analysis_id <= 0 ||
            $product_id <= 0 ||
            ! is_numeric($score) ||
            (float) $score < 0 ||
            (float) $score > 100 ||
            floor((float) $score) !== (float) $score ||
            ($metadata['response_version'] ?? null) !==
            ($row['analysis_version'] ?? null)
        ) {
            return $this->error(
                'invalid_stored_record',
                'Stored analysis identifiers or score are invalid.'
            );
        }

        // Reconstruct the standardized response contract.
        $response = array(
            'response_version' =>
            $metadata['response_version'],

            'analysis_type' =>
            'ai',

            'product_id' =>
            $product_id,

            'request_id' =>
            $row['ai_request_id'],

            'request_status' =>
            'completed',

            'provider' =>
            $row['ai_provider'] ?? null,

            'model' =>
            $row['ai_model'] ?? null,

            'score' =>
            (int) $score,

            'summary' =>
            $metadata['summary'] ?? null,

            'issues' =>
            $metadata['issues'] ?? null,

            'total_issues' =>
            $metadata['total_issues'] ?? null,

            'missing_information' =>
            $metadata['missing_information'] ?? null,

            'total_missing_information' =>
            $metadata['total_missing_information'] ?? null,

            'usage' =>
            $metadata['usage'] ?? null,

            'metadata' =>
            $metadata['metadata'] ?? null,

            'analysis_started_at' =>
            $row['analysis_started_at'] ?? null,

            'analysis_completed_at' =>
            $row['analysis_completed_at'] ?? null,
        );

        $validated = $this->validate_response($response);

        if (is_wp_error($validated)) {
            return $validated;
        }

        $snapshot_check = $this->encode_snapshot(
            $snapshot,
            $product_id
        );

        if (is_wp_error($snapshot_check)) {
            return $snapshot_check;
        }

        return array(
            'analysis_id' => $analysis_id,

            'analysis' => $validated,

            'product_data_snapshot' => $snapshot,

            'created_at' => $row['created_at'],
        );
    }

    /**
     * Validate a Central Server request UUID.
     */
    private function valid_request_id($request_id): bool
    {
        return
            is_string($request_id) &&
            1 === preg_match(
                '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD',
                $request_id
            );
    }

    /**
     * Create a standardized repository error.
     */
    private function error(
        string $code,
        string $message
    ): WP_Error {
        return new WP_Error(
            'asr_ai_repository_' . $code,
            $message
        );
    }
}
