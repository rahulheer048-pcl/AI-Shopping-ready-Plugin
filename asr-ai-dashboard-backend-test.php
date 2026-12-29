<?php

/**
 * Offline dashboard backend smoke tests.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once dirname(__DIR__, 3) . '/wp-load.php';

$tests = array();

$details = array();

try {

    // Verify required classes.
    $tests['ajax_class_loaded'] =
        class_exists('ASR_AI_Ajax');

    $tests['repository_class_loaded'] =
        class_exists('ASR_AI_Analysis_Repository');

    // Verify registered authenticated AJAX actions.
    $actions = array(
        'asr_analyze_product',
        'asr_get_ai_analysis',
        'asr_get_ai_history',
        'asr_get_ai_statistics',
    );

    foreach ($actions as $action) {

        $tests[$action . '_registered'] =
            false !== has_action(
                'wp_ajax_' . $action
            );
    }

    // Ensure no unauthenticated actions are registered.
    $public_actions_disabled = true;

    foreach ($actions as $action) {

        if (
            false !== has_action(
                'wp_ajax_nopriv_' . $action
            )
        ) {
            $public_actions_disabled = false;
        }
    }

    $tests['public_ajax_actions_disabled'] =
        $public_actions_disabled;

    $repository = new ASR_AI_Analysis_Repository();

    // Test dashboard statistics retrieval.
    $statistics =
        $repository->get_dashboard_statistics();

    $tests['dashboard_statistics_retrieved'] =
        is_array($statistics) &&
        isset(
            $statistics['eligible_products'],
            $statistics['analyzed_products'],
            $statistics['pending_products']
        ) &&
        array_key_exists(
            'average_score',
            $statistics
        );

    // Verify statistics arithmetic.
    $tests['statistics_consistent'] =
        $tests['dashboard_statistics_retrieved'] &&
        $statistics['analyzed_products'] <=
        $statistics['eligible_products'] &&
        $statistics['pending_products'] ===
        (
            $statistics['eligible_products'] -
            $statistics['analyzed_products']
        );

    // Verify batch retrieval for product ID 16.
    $latest =
        $repository->get_latest_analyses_for_products(
            array(16)
        );

    $tests['batch_retrieval_successful'] =
        is_array($latest);

    // Verify empty batch handling.
    $tests['empty_batch_handled'] =
        array() ===
        $repository->get_latest_analyses_for_products(
            array()
        );

    // Verify invalid product identifiers are rejected.
    $tests['invalid_batch_rejected'] =
        is_wp_error(
            $repository->get_latest_analyses_for_products(
                array(0)
            )
        );

    // Verify maximum batch size.
    $tests['oversized_batch_rejected'] =
        is_wp_error(
            $repository->get_latest_analyses_for_products(
                range(1, 101)
            )
        );

    // Retrieve analysis history.
    $history = $repository->get_analysis_history(
        16,
        1,
        10
    );

    $tests['history_retrieved'] =
        is_array($history) &&
        16 === ($history['product_id'] ?? null) &&
        is_array($history['history'] ?? null) &&
        is_array($history['pagination'] ?? null);

    // Verify pagination validation.
    $tests['invalid_history_page_rejected'] =
        is_wp_error(
            $repository->get_analysis_history(
                16,
                0,
                10
            )
        );

    $tests['invalid_history_limit_rejected'] =
        is_wp_error(
            $repository->get_analysis_history(
                16,
                1,
                51
            )
        );

    $tests['database_version_unchanged'] =
        '1.2.0' === get_option('asr_db_version');

    // Preserve safe diagnostic information.
    $details['statistics'] =
        is_wp_error($statistics)
        ? $statistics->get_error_code()
        : $statistics;

    $details['latest_analyses'] =
        is_wp_error($latest)
        ? $latest->get_error_code()
        : $latest;

    $details['history'] =
        is_wp_error($history)
        ? $history->get_error_code()
        : $history;
} catch (Throwable $exception) {

    $details['execution_error'] =
        $exception->getMessage();
}

$expected_tests = 17;

$passed = count(
    array_filter(
        $tests,
        static function ($value) {
            return true === $value;
        }
    )
);

$success =
    $expected_tests === count($tests) &&
    $expected_tests === $passed &&
    ! isset($details['execution_error']);

echo wp_json_encode(
    array(
        'success' => $success,
        'mode' => 'offline_dashboard_backend',
        'total_tests' => $expected_tests,
        'executed_tests' => count($tests),
        'passed_tests' => $passed,
        'failed_or_unexecuted_tests' =>
        $expected_tests - $passed,
        'tests' => $tests,
        'details' => $details,
    ),
    JSON_PRETTY_PRINT
);

echo PHP_EOL;

exit($success ? 0 : 1);
