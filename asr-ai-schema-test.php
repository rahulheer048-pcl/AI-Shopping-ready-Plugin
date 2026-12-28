<?php

/**
 * Offline database schema tests for Phase 5.6.1.
 *
 * Temporary test records are rolled back after execution.
 *
 * @package AI_Shopping_Ready
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

// Require explicit permission for database write tests.
if ('1' !== getenv('ASR_ALLOW_DB_TESTS')) {
    echo "Database tests are disabled.\n";
    exit(1);
}

require_once dirname(__DIR__, 3) . '/wp-load.php';

global $wpdb;

$tests = array();

$details = array();

$transaction_started = false;

$rollback_verified = false;

$test_record_ids = array();

$previous_suppression = null;

// Use a fresh request identifier for every execution.
$request_id = wp_generate_uuid4();

$tables = ASR_Database::get_table_names();

$table_name = $tables['product_analysis'];

try {

    // Test 1: Database class is available.
    $tests['database_class_loaded'] =
        class_exists('ASR_Database');

    // Test 2: Required database version.
    $tests['required_version_correct'] =
        defined('ASR_DB_VERSION') &&
        '1.2.0' === ASR_DB_VERSION;

    // Test 3: Installed database version.
    $installed_version =
        ASR_Database_Upgrader::get_installed_version();

    $tests['installed_version_correct'] =
        '1.2.0' === $installed_version;

    // Test 4: No further database upgrade required.
    $tests['no_upgrade_required'] =
        false === ASR_Database_Upgrader::is_upgrade_required();

    // Test 5: Verify the complete analysis schema.
    $schema_result =
        ASR_Database::verify_analysis_schema();

    $tests['analysis_schema_verified'] =
        true === $schema_result;

    if (is_wp_error($schema_result)) {

        $details['schema_error'] =
            $schema_result->get_error_code();
    }

    // Stop before database writes if preflight checks fail.
    if (in_array(false, $tests, true)) {
        throw new RuntimeException(
            'Database schema preflight checks failed.'
        );
    }

    // Test 6: Confirm all nine custom tables exist.
    $all_tables_exist = 9 === count($tables);

    foreach ($tables as $table) {

        $exists = $wpdb->get_var(
            $wpdb->prepare(
                'SHOW TABLES LIKE %s',
                $wpdb->esc_like($table)
            )
        );

        if (
            '' !== $wpdb->last_error ||
            $exists !== $table
        ) {
            $all_tables_exist = false;
            break;
        }
    }

    $tests['all_nine_tables_exist'] =
        $all_tables_exist;

    // Test 7: Confirm that the UUID column exists.
    $column = $wpdb->get_row(
        $wpdb->prepare(
            "SHOW FULL COLUMNS FROM `{$table_name}`
             WHERE Field = %s",
            'ai_request_id'
        ),
        ARRAY_A
    );

    $tests['request_column_valid'] =
        '' === $wpdb->last_error &&
        is_array($column) &&
        'char(36)' === strtolower($column['Type'] ?? '') &&
        'YES' === ($column['Null'] ?? '') &&
        array_key_exists('Default', $column) &&
        null === $column['Default'];

    // Test 8: Confirm the single-column unique index.
    $indexes = $wpdb->get_results(
        $wpdb->prepare(
            "SHOW INDEX FROM `{$table_name}`
             WHERE Key_name = %s",
            'ai_request_id'
        ),
        ARRAY_A
    );

    $tests['unique_index_valid'] =
        '' === $wpdb->last_error &&
        is_array($indexes) &&
        1 === count($indexes) &&
        'ai_request_id' === ($indexes[0]['Column_name'] ?? '') &&
        '0' === (string) ($indexes[0]['Non_unique'] ?? '') &&
        '1' === (string) ($indexes[0]['Seq_in_index'] ?? '') &&
        array_key_exists('Sub_part', $indexes[0]) &&
        null === $indexes[0]['Sub_part'];

    if (in_array(false, $tests, true)) {
        throw new RuntimeException(
            'Required database structures are invalid.'
        );
    }

    // Retrieve one existing published WooCommerce product.
    $product_ids = wc_get_products(
        array(
            'status' => 'publish',
            'limit'  => 1,
            'return' => 'ids',
        )
    );

    if (
        ! is_array($product_ids) ||
        empty($product_ids)
    ) {
        throw new RuntimeException(
            'No published WooCommerce product is available.'
        );
    }

    $product_id = (int) $product_ids[0];

    // Begin an isolated transaction for temporary test records.
    $transaction_started =
        false !== $wpdb->query('START TRANSACTION');

    if (! $transaction_started) {
        throw new RuntimeException(
            'Unable to start the test transaction.'
        );
    }

    // Suppress expected duplicate-key database errors.
    $previous_suppression =
        $wpdb->suppress_errors(true);

    $now = current_time('mysql', true);

    // Build a synthetic AI analysis record.
    $ai_record = array(
        'product_id'       => $product_id,
        'analysis_version' => '1.0.0',
        'analysis_type'    => 'ai',
        'ai_request_id'    => $request_id,
        'status'           => 'completed',
        'overall_score'    => 45,
        'ai_provider'      => 'mock',
        'ai_model'         => 'mock-schema-test',
        'ai_status'        => 'completed',
        'created_at'       => $now,
    );

    $ai_formats = array(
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
    );

    // Test 9: Insert a valid AI request identifier.
    $inserted = $wpdb->insert(
        $table_name,
        $ai_record,
        $ai_formats
    );

    $tests['valid_ai_request_inserted'] =
        1 === $inserted;

    if (1 !== $inserted) {
        throw new RuntimeException(
            'Unable to insert the temporary AI record.'
        );
    }

    $test_record_ids[] = (int) $wpdb->insert_id;

    // Test 10: Reject an identical request identifier.
    $duplicate_result = $wpdb->insert(
        $table_name,
        $ai_record,
        $ai_formats
    );

    $duplicate_error = $wpdb->last_error;

    if (1 === $duplicate_result) {
        $test_record_ids[] = (int) $wpdb->insert_id;
    }

    $tests['duplicate_request_rejected'] =
        false === $duplicate_result &&
        false !== stripos(
            $duplicate_error,
            'Duplicate entry'
        );

    // Test 11: Confirm only one matching AI record exists.
    $matching_records = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COUNT(*)
             FROM `{$table_name}`
             WHERE ai_request_id = %s",
            $request_id
        )
    );

    $tests['single_request_record_confirmed'] =
        '' === $wpdb->last_error &&
        '1' === (string) $matching_records;

    // Build a legacy-compatible rule-based analysis record.
    $rule_record = array(
        'product_id'       => $product_id,
        'analysis_version' => '1.0.0',
        'analysis_type'    => 'rule_based',
        'ai_request_id'    => null,
        'status'           => 'completed',
        'overall_score'    => 80,
        'created_at'       => $now,
    );

    $rule_formats = array(
        '%d',
        '%s',
        '%s',
        '%s',
        '%s',
        '%f',
        '%s',
    );

    // Test 12: Multiple NULL request identifiers are allowed.
    $rule_insertions = 0;

    for ($i = 0; $i < 2; $i++) {

        $inserted = $wpdb->insert(
            $table_name,
            $rule_record,
            $rule_formats
        );

        if (1 === $inserted) {

            $rule_insertions++;

            $test_record_ids[] =
                (int) $wpdb->insert_id;
        }
    }

    $tests['multiple_null_requests_allowed'] =
        2 === $rule_insertions;

    $details['product_id'] = $product_id;

    $details['temporary_request_id'] = $request_id;

    $details['temporary_record_ids'] = $test_record_ids;
} catch (Throwable $exception) {

    $details['execution_error'] =
        $exception->getMessage();
} finally {

    // Always attempt to roll back temporary database records.
    if ($transaction_started) {

        $rollback_success =
            false !== $wpdb->query('ROLLBACK');

        $rollback_verified = $rollback_success;

        // Independently verify that temporary records are absent.
        foreach ($test_record_ids as $analysis_id) {

            $remaining = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*)
                     FROM `{$table_name}`
                     WHERE analysis_id = %d",
                    $analysis_id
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

    // Restore the original database error suppression setting.
    if (null !== $previous_suppression) {

        $wpdb->suppress_errors(
            $previous_suppression
        );
    }
}

// Test 13: Verify that all temporary records were rolled back.
$tests['temporary_records_rolled_back'] =
    $rollback_verified;

// Require the complete planned test suite.
$expected_tests = 13;

$passed = count(
    array_filter(
        $tests,
        static function ($result) {
            return true === $result;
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

        'mode' => 'offline_database',

        'total_tests' => $expected_tests,

        'executed_tests' => count($tests),

        'passed_tests' => $passed,

        'failed_or_unexecuted_tests' => $failed,

        'tests' => $tests,

        'details' => $details,

        'installed_db_version' =>
        get_option('asr_db_version'),

        'required_db_version' =>
        ASR_DB_VERSION,

        'temporary_records_rolled_back' =>
        $rollback_verified,
    ),
    JSON_PRETTY_PRINT
);

echo PHP_EOL;

exit($success ? 0 : 1);
