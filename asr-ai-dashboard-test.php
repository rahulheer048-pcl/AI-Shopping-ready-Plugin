
<?php

/**
 * Final offline AI dashboard integration test.
 *
 * Creates temporary AI analysis records inside
 * a database transaction and rolls them back.
 *
 * No external AI requests are required.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

if (getenv('ASR_ALLOW_DB_TESTS') !== '1') {
    exit("Database testing is not authorized.\n");
}

require_once dirname(__DIR__, 3) . '/wp-load.php';

global $wpdb;

// Restrict database testing to a local environment.
$host = wp_parse_url(home_url(), PHP_URL_HOST);

if (! in_array(
    $host,
    array('localhost', '127.0.0.1', '::1', '[::1]'),
    true
)) {
    exit("Testing is restricted to localhost.\n");
}

$tests = array();
$details = array();

$transaction_started = false;
$baseline_count = null;
$temporary_ids = array();
$request_ids = array();
$blocked_requests = 0;
$table = null;

// Prevent external HTTP requests during testing.
$http_blocker = static function (
    $preempt,
    $args,
    $url
) use (&$blocked_requests) {

    $blocked_requests++;

    return new WP_Error(
        'asr_test_http_blocked',
        'HTTP requests are disabled during this test.'
    );
};

add_filter(
    'pre_http_request',
    $http_blocker,
    PHP_INT_MAX,
    3
);

/**
 * Assert a test condition.
 */
function asr_dashboard_assert(
    array &$tests,
    string $name,
    bool $condition
): void {
    $tests[$name] = $condition;

    if (! $condition) {
        throw new RuntimeException(
            'Test failed: ' . $name
        );
    }
}

try {

    // Verify required dependencies.
    asr_dashboard_assert(
        $tests,
        'required_classes_loaded',
        class_exists('ASR_AI_Analysis_Repository') &&
        class_exists('ASR_AI_Response_Handler') &&
        class_exists('ASR_Database')
    );

    asr_dashboard_assert(
        $tests,
        'database_version_correct',
        get_option('asr_db_version') === '1.2.0'
    );

    $schema = ASR_Database::verify_analysis_schema();

    asr_dashboard_assert(
        $tests,
        'database_schema_valid',
        $schema === true
    );

    $tables = ASR_Database::get_table_names();

    $table = $tables['product_analysis'];

    if (! preg_match('/^[a-zA-Z0-9_]+$/D', $table)) {
        throw new RuntimeException(
            'Invalid database table identifier.'
        );
    }

    // Retrieve the selected test product.
    $product_id = filter_var(
        $argv[1] ?? '16',
        FILTER_VALIDATE_INT,
        array(
            'options' => array(
                'min_range' => 1,
            ),
        )
    );

    if (false === $product_id) {
        throw new RuntimeException(
            'Invalid test product ID.'
        );
    }

    $product = wc_get_product($product_id);
    $post = get_post($product_id);

    asr_dashboard_assert(
        $tests,
        'eligible_test_product_available',
        $product instanceof WC_Product &&
        $post instanceof WP_Post &&
        $post->post_type === 'product' &&
        $post->post_status === 'publish' &&
        $post->post_password === '' &&
        ! $product->is_type('variation') &&
        $product->get_catalog_visibility() !== 'hidden'
    );

    $repository = new ASR_AI_Analysis_Repository();

    $handler = new ASR_AI_Response_Handler();

    // Start transaction before reading the baseline.
    if (false === $wpdb->query('START TRANSACTION')) {
        throw new RuntimeException(
            'Unable to start database transaction.'
        );
    }

    $transaction_started = true;

    $baseline_count = $wpdb->get_var(
        "SELECT COUNT(*) FROM {$table}"
    );

    if ($wpdb->last_error || null === $baseline_count) {
        throw new RuntimeException(
            'Unable to retrieve baseline record count.'
        );
    }

    $baseline_count = (int) $baseline_count;

    // Retrieve original dashboard statistics.
    $before = $repository->get_dashboard_statistics();

    asr_dashboard_assert(
        $tests,
        'baseline_statistics_retrieved',
        ! is_wp_error($before)
    );

    // Use a product without previous saved AI analyses.
    $existing = $repository->get_analysis_history(
        $product_id,
        1,
        10
    );

    asr_dashboard_assert(
        $tests,
        'baseline_history_retrieved',
        ! is_wp_error($existing)
    );

    asr_dashboard_assert(
        $tests,
        'test_product_has_no_previous_ai_analysis',
        (int) $existing['pagination']['total_records'] === 0
    );

    $details['statistics_before'] = $before;

    // Minimal valid repository snapshot.
    $snapshot = array(
        'id' => $product_id,
        'name' => $product->get_name(),
    );

    $original_name = $product->get_name();

    // Use identical completion timestamps to verify
    // deterministic ordering by analysis ID.
    $completed_at = gmdate('Y-m-d H:i:s');

    $started_at = gmdate(
        'Y-m-d H:i:s',
        time() - 2
    );

    $prepared_records = array();

    // Create two temporary analysis records.
    foreach (array(45, 75) as $score) {

        $request_id = wp_generate_uuid4();

        $request_ids[] = $request_id;

        $response = array(
            'success' => true,
            'analysis_type' => 'ai',
            'product_id' => $product_id,
            'request_id' => $request_id,
            'request_status' => 'completed',
            'provider' => 'groq',
            'model' => 'openai/gpt-oss-120b',

            'data' => array(
                'score' => $score,

                'summary' =>
                    'Temporary dashboard test analysis.',

                'issues' => array(
                    'Product attributes require review.',
                ),

                'missing_information' => array(
                    'Technical specifications.',
                ),
            ),

            'usage' => array(
                'input_tokens' => 100,
                'output_tokens' => 50,
                'total_tokens' => 150,
            ),

            'metadata' => array(
                'provider_request_id' =>
                    'dashboard-test-' . $score,

                'duration_ms' => 100,
                'finish_reason' => 'stop',
                'http_status' => 200,
            ),

            'analysis_started_at' => $started_at,

            'analysis_completed_at' => $completed_at,
        );

        $prepared = $handler->prepare(
            $response,
            $product_id
        );

        asr_dashboard_assert(
            $tests,
            'response_prepared_' . $score,
            ! is_wp_error($prepared)
        );

        $prepared_records[] = $prepared;

        $analysis_id = $repository->save_analysis(
            $prepared,
            $snapshot
        );

        asr_dashboard_assert(
            $tests,
            'analysis_saved_' . $score,
            is_int($analysis_id) &&
            $analysis_id > 0
        );

        $temporary_ids[] = $analysis_id;
    }

    $first_id = $temporary_ids[0];

    $latest_id = $temporary_ids[1];

    // Verify latest analysis retrieval.
    $latest = $repository->get_latest_analysis(
        $product_id
    );

    asr_dashboard_assert(
        $tests,
        'latest_analysis_retrieved',
        ! is_wp_error($latest)
    );

    asr_dashboard_assert(
        $tests,
        'latest_analysis_score_correct',
        $latest['analysis']['score'] === 75
    );

    asr_dashboard_assert(
        $tests,
        'latest_analysis_id_correct',
        $latest['analysis_id'] === $latest_id
    );

    // Verify dashboard batch retrieval.
    $batch = $repository
        ->get_latest_analyses_for_products(
            array($product_id, $product_id)
        );

    asr_dashboard_assert(
        $tests,
        'batch_analysis_retrieved',
        ! is_wp_error($batch) &&
        isset($batch[$product_id])
    );

    asr_dashboard_assert(
        $tests,
        'batch_duplicate_product_deduplicated',
        count($batch) === 1
    );

    asr_dashboard_assert(
        $tests,
        'batch_latest_score_correct',
        $batch[$product_id]['score'] === 75 &&
        $batch[$product_id]['analysis_id'] === $latest_id
    );

    // Verify populated history.
    $history = $repository->get_analysis_history(
        $product_id,
        1,
        10
    );

    asr_dashboard_assert(
        $tests,
        'history_retrieved',
        ! is_wp_error($history)
    );

    asr_dashboard_assert(
        $tests,
        'history_contains_two_records',
        count($history['history']) === 2 &&
        $history['pagination']['total_records'] === 2
    );

    asr_dashboard_assert(
        $tests,
        'history_order_correct',
        $history['history'][0]['analysis_id'] === $latest_id &&
        $history['history'][1]['analysis_id'] === $first_id
    );

    // Verify history pagination.
    $page_one = $repository->get_analysis_history(
        $product_id,
        1,
        1
    );

    $page_two = $repository->get_analysis_history(
        $product_id,
        2,
        1
    );

    asr_dashboard_assert(
        $tests,
        'history_pagination_correct',
        ! is_wp_error($page_one) &&
        ! is_wp_error($page_two) &&
        $page_one['pagination']['total_pages'] === 2 &&
        $page_one['history'][0]['score'] === 75 &&
        $page_two['history'][0]['score'] === 45
    );

    // Retrieve the older saved analysis.
    $historical = $repository->get_analysis(
        $first_id
    );

    asr_dashboard_assert(
        $tests,
        'historical_analysis_preserved',
        ! is_wp_error($historical) &&
        $historical['analysis']['score'] === 45
    );

    // Verify request ID lookup.
    $by_request = $repository->get_by_request_id(
        $request_ids[1]
    );

    asr_dashboard_assert(
        $tests,
        'request_id_lookup_correct',
        ! is_wp_error($by_request) &&
        $by_request['analysis_id'] === $latest_id
    );

    // Verify identical response does not create duplicates.
    $duplicate = $repository->save_analysis(
        $prepared_records[1],
        $snapshot
    );

    asr_dashboard_assert(
        $tests,
        'duplicate_request_returns_existing_id',
        $duplicate === $latest_id
    );

    // Verify updated dashboard statistics.
    $after = $repository->get_dashboard_statistics();

    asr_dashboard_assert(
        $tests,
        'updated_statistics_retrieved',
        ! is_wp_error($after)
    );

    asr_dashboard_assert(
        $tests,
        'eligible_product_count_unchanged',
        $after['eligible_products'] ===
            $before['eligible_products']
    );

    asr_dashboard_assert(
        $tests,
        'analyzed_count_increased_by_one',
        $after['analyzed_products'] ===
            $before['analyzed_products'] + 1
    );

    asr_dashboard_assert(
        $tests,
        'pending_count_decreased_by_one',
        $after['pending_products'] ===
            $before['pending_products'] - 1
    );

    // Calculate the expected average.
    // Existing average may already be rounded.
    $previous_count = $before['analyzed_products'];

    $previous_average =
        $before['average_score'] ?? 0;

    $expected_average = (
        ($previous_average * $previous_count) + 75
    ) / ($previous_count + 1);

    asr_dashboard_assert(
        $tests,
        'average_uses_latest_product_score',
        is_numeric($after['average_score']) &&
        abs(
            $after['average_score'] -
            $expected_average
        ) <= 0.011
    );

    // Verify exactly two temporary records exist.
    $current_count = $wpdb->get_var(
        "SELECT COUNT(*) FROM {$table}"
    );

    asr_dashboard_assert(
        $tests,
        'exactly_two_records_created',
        ! $wpdb->last_error &&
        null !== $current_count &&
        (int) $current_count === $baseline_count + 2
    );

    // Ensure WooCommerce product data remains unchanged.
    $reloaded_product = wc_get_product($product_id);

    asr_dashboard_assert(
        $tests,
        'original_product_name_unchanged',
        $reloaded_product instanceof WC_Product &&
        $reloaded_product->get_name() === $original_name
    );

    $details['product_id'] = $product_id;

    $details['temporary_analysis_ids'] =
        $temporary_ids;

    $details['statistics_after'] = $after;

    $details['history'] = $history;

} catch (Throwable $exception) {

    $details['execution_error'] =
        $exception->getMessage();

} finally {

    // Always roll back temporary database records.
    if ($transaction_started) {

        $rollback = $wpdb->query('ROLLBACK');

        $tests['transaction_rolled_back'] =
            false !== $rollback;

        $final_count = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$table}"
        );

        $tests['baseline_record_count_restored'] =
            ! $wpdb->last_error &&
            null !== $final_count &&
            null !== $baseline_count &&
            (int) $final_count === $baseline_count;

        // Verify temporary request IDs no longer exist.
        $remaining = 0;
        $cleanup_query_failed = false;

        foreach ($request_ids as $request_id) {

            $count = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$table}
                     WHERE ai_request_id = %s",
                    $request_id
                )
            );

            if ($wpdb->last_error || null === $count) {
                $cleanup_query_failed = true;
            }

            $remaining += (int) $count;
        }

        $tests['temporary_records_removed'] =
            ! $cleanup_query_failed &&
            $remaining === 0;

        $details['remaining_test_records'] =
            $remaining;
    }

    remove_filter(
        'pre_http_request',
        $http_blocker,
        PHP_INT_MAX
    );

    $tests['http_blocker_removed'] =
        false === has_filter(
            'pre_http_request',
            $http_blocker
        );

    $tests['no_external_http_attempts'] =
        $blocked_requests === 0;

    $details['blocked_http_requests'] =
        $blocked_requests;
}

// Report executed tests and final result.
$passed = count(
    array_filter(
        $tests,
        static function ($result) {
            return $result === true;
        }
    )
);

$expected_tests = 33;

$success =
    count($tests) === $expected_tests &&
    $passed === $expected_tests &&
    ! isset($details['execution_error']);

echo wp_json_encode(
    array(
        'success' => $success,
        'mode' => 'offline_dashboard_integration',
        'total_tests' => $expected_tests,
        'executed_tests' => count($tests),
        'passed_tests' => $passed,
        'failed_or_unexecuted_tests' =>
            max(0, $expected_tests - $passed),
        'tests' => $tests,
        'details' => $details,
    ),
    JSON_PRETTY_PRINT |
    JSON_UNESCAPED_SLASHES
);

echo PHP_EOL;

exit($success ? 0 : 1);
