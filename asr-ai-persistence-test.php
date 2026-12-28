<?php

/**
 * Combined offline AI persistence tests.
 *
 * @package AI_Shopping_Ready
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

// Require explicit permission for local database tests.
if ('1' !== getenv('ASR_ALLOW_DB_TESTS')) {
    echo "Database tests are disabled.\n";
    exit(1);
}

require_once dirname(__DIR__, 3) . '/wp-load.php';

global $wpdb;

// Restrict testing to a local WordPress installation.
$site_host = wp_parse_url(home_url(), PHP_URL_HOST);

if (
    ! in_array(
        $site_host,
        array('localhost', '127.0.0.1', '::1', '[::1]'),
        true
    )
) {
    echo "Tests are restricted to local installations.\n";
    exit(1);
}

$product_id = filter_var(
    $argv[1] ?? null,
    FILTER_VALIDATE_INT,
    array(
        'options' => array(
            'min_range' => 1,
        ),
    )
);

if (false === $product_id) {
    echo "Usage: php asr-ai-persistence-test.php 16\n";
    exit(1);
}

$tests = array();

$details = array();

$mock_requests = 0;

$blocked_requests = 0;

$captured_product = null;

$mock_mode = 'success';

$request_id = wp_generate_uuid4();

$transaction_started = false;

$temporary_ids = array();

$original_user_id = get_current_user_id();

$tables = ASR_Database::get_table_names();

$table_name = $tables['product_analysis'];

// Intercept all WordPress HTTP requests during testing.
$http_mock = static function (
    $preempt,
    $args,
    $url
) use (
    &$mock_requests,
    &$blocked_requests,
    &$captured_product,
    &$mock_mode,
    &$request_id,
    $product_id
) {

    $path = wp_parse_url($url, PHP_URL_PATH);

    // Block all requests outside the analysis endpoint.
    if (
        '/api/v1/analyze' !== $path ||
        'POST' !== strtoupper($args['method'] ?? '')
    ) {

        $blocked_requests++;

        return new WP_Error(
            'asr_test_http_blocked',
            'External HTTP requests are blocked during testing.'
        );
    }

    $mock_requests++;

    $body = json_decode(
        $args['body'] ?? '',
        true
    );

    $captured_product = $body['product'] ?? null;

    // Simulate a failed Central Server connection.
    if ('failure' === $mock_mode) {
        return new WP_Error(
            'asr_mock_connection_failure',
            'Simulated connection failure.'
        );
    }

    // Return a successful synthetic AI analysis.
    $response = array(
        'success' => true,

        'request_id' => $request_id,

        'request_status' => 'completed',

        'product_id' => $product_id,

        'provider' => 'mock',

        'model' => 'mock-persistence-model',

        'data' => array(
            'score' => 75,

            'summary' =>
                '&amp;lt;b&amp;gt;Mock analysis completed.&amp;lt;/b&amp;gt;',

            'issues' => array(
                'Product attributes require improvement.',
                'Product attributes require improvement.',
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
            'provider_request_id' => 'mock-request-001',
            'duration_ms' => 100,
            'finish_reason' => 'stop',
            'http_status' => 200,
        ),

        'error' => null,
    );

    return array(
        'headers' => array(
            'content-type' => 'application/json',
        ),

        'body' => wp_json_encode($response),

        'response' => array(
            'code' => 200,
            'message' => 'OK',
        ),

        'cookies' => array(),

        'filename' => null,
    );
};

add_filter(
    'pre_http_request',
    $http_mock,
    PHP_INT_MAX,
    3
);

try {

    // Test 1: Verify the database schema.
    $tests['schema_verified'] =
        true === ASR_Database::verify_analysis_schema();

    // Test 2: Verify required database version.
    $tests['database_version_verified'] =
        '1.2.0' === get_option('asr_db_version') &&
        false === ASR_Database_Upgrader::is_upgrade_required();

    // Test 3: Verify Central API configuration.
    $tests['api_configuration_valid'] =
        true === ASR_API_Config::validate();

    // Find an administrator for authorized testing.
    $administrators = get_users(
        array(
            'role' => 'administrator',
            'number' => 1,
            'fields' => 'ID',
        )
    );

    if (empty($administrators)) {
        throw new RuntimeException(
            'No administrator is available for testing.'
        );
    }

    wp_set_current_user(
        (int) $administrators[0]
    );

    // Test 4: Verify product eligibility for testing.
    $product = wc_get_product($product_id);

    $tests['test_product_available'] =
        $product instanceof WC_Product &&
        'publish' === $product->get_status() &&
        'variation' !== $product->get_type() &&
        'hidden' !== $product->get_catalog_visibility() &&
        current_user_can('manage_woocommerce') &&
        current_user_can('edit_post', $product_id);

    if (in_array(false, $tests, true)) {
        throw new RuntimeException(
            'Persistence test preflight failed.'
        );
    }

    // Capture the original product description.
    $original_description =
        $product->get_description('edit');

    // Count existing AI analysis records before testing.
    $baseline_count = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COUNT(*)
             FROM `{$table_name}`
             WHERE product_id = %d
             AND analysis_type = %s",
            $product_id,
            'ai'
        )
    );

    if ('' !== $wpdb->last_error) {
        throw new RuntimeException(
            'Unable to retrieve baseline record count.'
        );
    }

    // Begin a transaction for temporary AI analysis records.
    $transaction_started =
        false !== $wpdb->query('START TRANSACTION');

    if (! $transaction_started) {
        throw new RuntimeException(
            'Unable to start test transaction.'
        );
    }

    $analysis_service = new ASR_AI_Analysis();

    $repository = new ASR_AI_Analysis_Repository();

    $response_handler = new ASR_AI_Response_Handler();

    $rule_repository = new ASR_Analysis_Repository();

    // Test 5: Reject unauthorized persistence requests.
    wp_set_current_user(0);

    $unauthorized =
        $analysis_service->analyze_and_save($product_id);

    $tests['unauthorized_persistence_rejected'] =
        is_wp_error($unauthorized) &&
        'asr_ai_unauthorized' ===
            $unauthorized->get_error_code() &&
        0 === $mock_requests;

    wp_set_current_user(
        (int) $administrators[0]
    );

    // Test 6: Execute and save a mocked AI analysis.
    $result =
        $analysis_service->analyze_and_save($product_id);

    $tests['analysis_and_save_successful'] =
        is_array($result) &&
        true === ($result['success'] ?? false) &&
        'saved' === ($result['persistence_status'] ?? null) &&
        true ===
            ($result['database_persistence_performed'] ?? false) &&
        is_int($result['analysis_id'] ?? null) &&
        $result['analysis_id'] > 0;

    if (! $tests['analysis_and_save_successful']) {

        if (is_wp_error($result)) {

            $details['persistence_error'] =
                $result->get_error_code();

            $details['persistence_error_data'] =
                $result->get_error_data();
        }

        throw new RuntimeException(
            'Mocked AI analysis could not be saved.'
        );
    }

    $analysis_id = $result['analysis_id'];

    $temporary_ids[] = $analysis_id;

    $original_request_id = $request_id;

    $original_snapshot = $captured_product;

    // Test 7: Retrieve the saved analysis by local ID.
    $stored = $repository->get_analysis($analysis_id);

    $tests['retrieval_by_analysis_id'] =
        is_array($stored) &&
        $analysis_id === ($stored['analysis_id'] ?? null);

    if (! $tests['retrieval_by_analysis_id']) {
        throw new RuntimeException(
            'Saved AI analysis could not be retrieved.'
        );
    }

    $prepared = $stored['analysis'];

    // Test 8: Verify exact outgoing snapshot persistence.
    $tests['exact_outgoing_snapshot_preserved'] =
        $original_snapshot ===
            $stored['product_data_snapshot'];

    // Test 9: Verify nested HTML normalization.
    $tests['nested_html_normalized'] =
        'Mock analysis completed.' ===
            $prepared['summary'];

    // Test 10: Verify duplicate issue normalization.
    $tests['duplicate_issues_removed'] =
        1 === $prepared['total_issues'] &&
        1 === count($prepared['issues']);

    // Test 11: Verify missing information persistence.
    $tests['missing_information_preserved'] =
        array('Technical specifications.') ===
            $prepared['missing_information'] &&
        1 === $prepared['total_missing_information'];

    // Test 12: Verify token usage persistence.
    $tests['token_usage_preserved'] =
        100 === $prepared['usage']['input_tokens'] &&
        50 === $prepared['usage']['output_tokens'] &&
        150 === $prepared['usage']['total_tokens'];

    // Test 13: Verify provider metadata persistence.
    $tests['provider_metadata_preserved'] =
        'mock-request-001' ===
            $prepared['metadata']['provider_request_id'] &&
        100 === $prepared['metadata']['duration_ms'] &&
        'stop' === $prepared['metadata']['finish_reason'] &&
        200 === $prepared['metadata']['http_status'];

    // Test 14: Retrieve using the Central Server UUID.
    $by_request =
        $repository->get_by_request_id($original_request_id);

    $tests['retrieval_by_request_id'] =
        $stored === $by_request;

    // Test 15: Retrieve the latest AI analysis.
    $latest =
        $repository->get_latest_analysis($product_id);

    $tests['latest_analysis_retrieved'] =
        is_array($latest) &&
        $analysis_id === ($latest['analysis_id'] ?? null);

    // Test 16: Repeat persistence using identical data.
    $duplicate_id = $repository->save_analysis(
        $prepared,
        $original_snapshot
    );

    $tests['identical_retry_returns_existing_id'] =
        $analysis_id === $duplicate_id;

    // Test 17: Reject a conflicting score for the same UUID.
    $conflicting = $prepared;

    $conflicting['score'] = 99;

    $conflict = $repository->save_analysis(
        $conflicting,
        $original_snapshot
    );

    $tests['conflicting_request_rejected'] =
        is_wp_error($conflict) &&
        'asr_ai_repository_request_conflict' ===
            $conflict->get_error_code();

    // Test 18: Reject a mismatched product snapshot.
    $invalid_snapshot = $original_snapshot;

    $invalid_snapshot['id'] = 0;

    $snapshot_error = $repository->save_analysis(
        $prepared,
        $invalid_snapshot
    );

    $tests['mismatched_snapshot_rejected'] =
        is_wp_error($snapshot_error) &&
        'asr_ai_repository_invalid_snapshot' ===
            $snapshot_error->get_error_code();

    // Test 19: Verify that the duplicate UUID has only one row.
    $request_count = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COUNT(*)
             FROM `{$table_name}`
             WHERE ai_request_id = %s",
            $original_request_id
        )
    );

    $tests['duplicate_database_record_prevented'] =
        '' === $wpdb->last_error &&
        '1' === (string) $request_count;

    // Test 20: Verify rule-based retrieval excludes AI records.
    $rule_result =
        $rule_repository->get_analysis($analysis_id);

    $tests['rule_repository_excludes_ai_records'] =
        is_wp_error($rule_result) &&
        'asr_analysis_not_found' ===
            $rule_result->get_error_code();

    // Test 21: Verify rule-based persistence rejects AI input.
    $wrong_repository = $rule_repository->save_analysis(
        $original_snapshot,
        $prepared
    );

    $tests['rule_repository_rejects_ai_payload'] =
        is_wp_error($wrong_repository) &&
        'asr_invalid_analysis_type' ===
            $wrong_repository->get_error_code();

    // Test 22: Verify AI analysis creates no artificial scores.
    $score_count = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COUNT(*)
             FROM `{$tables['product_scores']}`
             WHERE analysis_id = %d",
            $analysis_id
        )
    );

    $tests['no_artificial_field_scores'] =
        '' === $wpdb->last_error &&
        '0' === (string) $score_count;

    // Test 23: Verify AI analysis creates no artificial issues.
    $issue_count = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COUNT(*)
             FROM `{$tables['analysis_issues']}`
             WHERE analysis_id = %d",
            $analysis_id
        )
    );

    $tests['no_artificial_structured_issues'] =
        '' === $wpdb->last_error &&
        '0' === (string) $issue_count;

    // Test 24: Verify analysis-only mode does not persist.
    $request_id = wp_generate_uuid4();

    $analysis_only =
        $analysis_service->analyze_product($product_id);

    $analysis_only_row =
        $repository->get_by_request_id($request_id);

    $tests['analysis_only_does_not_persist'] =
        is_array($analysis_only) &&
        true === ($analysis_only['success'] ?? false) &&
        ! isset($analysis_only['analysis_id']) &&
        is_wp_error($analysis_only_row) &&
        'asr_ai_repository_analysis_not_found' ===
            $analysis_only_row->get_error_code();

    // Test 25: Verify failed API requests are not persisted.
    $mock_mode = 'failure';

    $request_id = wp_generate_uuid4();

    $failed_result =
        $analysis_service->analyze_and_save($product_id);

    $failed_row =
        $repository->get_by_request_id($request_id);

    $tests['failed_api_request_not_persisted'] =
        is_wp_error($failed_result) &&
        is_wp_error($failed_row) &&
        'asr_ai_repository_analysis_not_found' ===
            $failed_row->get_error_code();

    // Test 26: Verify original product content remains unchanged.
    $fresh_product = wc_get_product($product_id);

    $tests['original_product_unchanged'] =
        $fresh_product instanceof WC_Product &&
        $original_description ===
            $fresh_product->get_description('edit');

    // Test 27: Verify the expected number of mocked API requests.
    $tests['expected_mock_request_count'] =
        3 === $mock_requests;

    // Test 28: Verify the temporary analysis count.
    $current_count = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COUNT(*)
             FROM `{$table_name}`
             WHERE product_id = %d
             AND analysis_type = %s",
            $product_id,
            'ai'
        )
    );

    $tests['only_one_new_analysis_record'] =
        '' === $wpdb->last_error &&
        (int) $current_count ===
            ((int) $baseline_count + 1);

    // Preserve safe diagnostic information.
    $details['product_id'] = $product_id;

    $details['temporary_analysis_id'] = $analysis_id;

    $details['temporary_request_id'] = $original_request_id;

    $details['stored_score'] = $prepared['score'];

    $details['stored_summary'] = $prepared['summary'];

    $details['baseline_ai_records'] = (int) $baseline_count;

} catch (Throwable $exception) {

    $details['execution_error'] =
        $exception->getMessage();

} finally {

    // Always roll back temporary database changes.
    $rollback_verified = false;

    if ($transaction_started) {

        $rollback_verified =
            false !== $wpdb->query('ROLLBACK');

        // Independently verify that temporary rows are absent.
        foreach ($temporary_ids as $temporary_id) {

            $remaining = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*)
                     FROM `{$table_name}`
                     WHERE analysis_id = %d",
                    $temporary_id
                )
            );

            if (
                '' !== $wpdb->last_error ||
                '0' !== (string) $remaining
            ) {
                $rollback_verified = false;
            }
        }
    }

    // Test 29: Verify database rollback.
    $tests['temporary_records_rolled_back'] =
        $rollback_verified;

    // Test 30: Verify original database record count.
    $baseline_restored = false;

    if (isset($baseline_count)) {

        $final_count = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                 FROM `{$table_name}`
                 WHERE product_id = %d
                 AND analysis_type = %s",
                $product_id,
                'ai'
            )
        );

        $baseline_restored =
            '' === $wpdb->last_error &&
            (string) $baseline_count ===
                (string) $final_count;
    }

    $tests['original_record_count_restored'] =
        $baseline_restored;

    // Restore the original WordPress user.
    wp_set_current_user($original_user_id);

    // Remove the HTTP interception hook.
    remove_filter(
        'pre_http_request',
        $http_mock,
        PHP_INT_MAX
    );

    // Test 31: Verify test HTTP hook cleanup.
    $tests['http_mock_removed'] =
        false === has_filter(
            'pre_http_request',
            $http_mock
        );
}

// Calculate the final test result.
$expected_tests = 31;

$passed = count(
    array_filter(
        $tests,
        static function ($value) {
            return true === $value;
        }
    )
);

$failed = $expected_tests - $passed;

$success =
    $expected_tests === count($tests) &&
    0 === $failed &&
    ! isset($details['execution_error']);

echo wp_json_encode(
    array(
        'success' => $success,

        'mode' => 'offline_ai_persistence',

        'total_tests' => $expected_tests,

        'executed_tests' => count($tests),

        'passed_tests' => $passed,

        'failed_or_unexecuted_tests' => $failed,

        'tests' => $tests,

        'details' => $details,

        'mock_analysis_requests' => $mock_requests,

        'blocked_external_http_requests' =>
            $blocked_requests,

        'temporary_records_rolled_back' =>
            $rollback_verified,

        'database_version' =>
            get_option('asr_db_version'),
    ),
    JSON_PRETTY_PRINT
);

echo PHP_EOL;

exit($success ? 0 : 1);