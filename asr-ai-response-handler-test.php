<?php

/**
 * Offline tests for the AI response handler.
 *
 * No external API requests or database writes are performed
 * by this test script.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once dirname(__DIR__, 3) . '/wp-load.php';

require_once __DIR__ .
    '/includes/api/class-asr-ai-response-handler.php';

$handler = new ASR_AI_Response_Handler();

$product_id = 16;

// Fixture based on the previously successful live response.
$fixture = array(
    'success' => true,

    'analysis_type' => 'ai',

    'product_id' => $product_id,

    'request_id' =>
        'fa60ccc3-d600-4329-b87b-b16bc00e7d39',

    'request_status' => 'completed',

    'provider' => 'groq',

    'model' => 'openai/gpt-oss-120b',

    'data' => array(
        'score' => 45,

        'summary' =>
            'Product information requires improvements.',

        'issues' => array(
            'Incorrect product categorization.',
            'Product attributes are empty.',
            'Physical dimensions are missing.',
        ),

        'missing_information' => array(
            'Storage capacity.',
            'Battery specifications.',
            'Physical weight.',
        ),
    ),

    'usage' => array(
        'input_tokens' => 1003,
        'output_tokens' => 402,
        'total_tokens' => 1405,
    ),

    'metadata' => array(
        'provider_request_id' =>
            'chatcmpl-b0778d75-30ef-47e6-9169-cd9600ec1820',

        'duration_ms' => 1453,

        'finish_reason' => 'stop',

        'http_status' => 200,
    ),

    'analysis_started_at' =>
        '2026-12-26 07:41:03',

    'analysis_completed_at' =>
        '2026-12-26 07:41:05',
);

$tests = array();

$blocked_http_requests = 0;

// Block unintended external requests during testing.
$http_blocker = function () use (&$blocked_http_requests) {

    $blocked_http_requests++;

    return new WP_Error(
        'asr_test_http_blocked',
        'HTTP requests are disabled during offline testing.'
    );
};

add_filter(
    'pre_http_request',
    $http_blocker,
    PHP_INT_MAX
);

/**
 * Verify the exact expected error code.
 */
function asr_response_test_error($result, $code)
{
    return
        is_wp_error($result) &&
        $code === $result->get_error_code();
}

try {

    // Test 1: Valid AI response.
    $prepared = $handler->prepare(
        $fixture,
        $product_id
    );

    $tests['valid_response'] =
        is_array($prepared) &&
        45 === ($prepared['score'] ?? null) &&
        $product_id === ($prepared['product_id'] ?? null) &&
        '1.0.0' === ($prepared['response_version'] ?? null) &&
        'ai' === ($prepared['analysis_type'] ?? null);

    // Test 2: Correct issue counters.
    $tests['issue_counts'] =
        is_array($prepared) &&
        3 === ($prepared['total_issues'] ?? null) &&
        3 === (
            $prepared['total_missing_information'] ?? null
        );

    // Test 3: Preserve original token consumption.
    $tests['token_usage_preserved'] =
        is_array($prepared) &&
        $fixture['usage'] === ($prepared['usage'] ?? null);

    // Test 4: Preserve existing WordPress errors.
    $error = new WP_Error(
        'asr_connection_failed',
        'Connection failed.'
    );

    $tests['wp_error_preserved'] =
        $error === $handler->prepare(
            $error,
            $product_id
        );

    // Test 5: Reject a mismatched product ID.
    $tests['product_mismatch_rejected'] =
        asr_response_test_error(
            $handler->prepare($fixture, 999),
            'asr_ai_response_product_mismatch'
        );

    // Test 6: Reject invalid request identifiers.
    $invalid = $fixture;
    $invalid['request_id'] = 'invalid-request';

    $tests['invalid_request_id_rejected'] =
        asr_response_test_error(
            $handler->prepare($invalid, $product_id),
            'asr_ai_response_invalid_request_id'
        );

    // Test 7: Reject scores above the allowed range.
    $invalid = $fixture;
    $invalid['data']['score'] = 101;

    $tests['invalid_score_rejected'] =
        asr_response_test_error(
            $handler->prepare($invalid, $product_id),
            'asr_ai_response_invalid_score'
        );

    // Test 8: Reject numeric strings as scores.
    $invalid = $fixture;
    $invalid['data']['score'] = '45';

    $tests['string_score_rejected'] =
        asr_response_test_error(
            $handler->prepare($invalid, $product_id),
            'asr_ai_response_invalid_score'
        );

    // Test 9: Reject empty summaries.
    $invalid = $fixture;
    $invalid['data']['summary'] = '   ';

    $tests['empty_summary_rejected'] =
        asr_response_test_error(
            $handler->prepare($invalid, $product_id),
            'asr_ai_response_invalid_text'
        );

    // Test 10: Remove HTML and encoded markup.
    $modified = $fixture;

    $modified['data']['summary'] =
        '<b>Product summary</b> ' .
        '&lt;script&gt;alert(1)&lt;/script&gt;';

    $result = $handler->prepare(
        $modified,
        $product_id
    );

    $tests['unsafe_markup_removed'] =
        is_array($result) &&
        'Product summary' === ($result['summary'] ?? null);

    // Test 11: Remove duplicate issues.
    $modified = $fixture;

    $modified['data']['issues'][] =
        'Incorrect product categorization.';

    $result = $handler->prepare(
        $modified,
        $product_id
    );

    $tests['duplicate_issues_removed'] =
        is_array($result) &&
        3 === ($result['total_issues'] ?? null);

    // Test 12: Reject malformed issue lists.
    $invalid = $fixture;

    $invalid['data']['issues'] = array(
        'invalid_key' => 'Invalid list structure.',
    );

    $tests['invalid_issue_list_rejected'] =
        asr_response_test_error(
            $handler->prepare($invalid, $product_id),
            'asr_ai_response_invalid_list'
        );

    // Test 13: Accept empty issue lists.
    $modified = $fixture;

    $modified['data']['issues'] = array();
    $modified['data']['missing_information'] = array();

    $result = $handler->prepare(
        $modified,
        $product_id
    );

    $tests['empty_lists_accepted'] =
        is_array($result) &&
        0 === ($result['total_issues'] ?? null) &&
        0 === (
            $result['total_missing_information'] ?? null
        );

    // Test 14: Reject inconsistent token totals.
    $invalid = $fixture;
    $invalid['usage']['total_tokens'] = 999;

    $tests['invalid_token_total_rejected'] =
        asr_response_test_error(
            $handler->prepare($invalid, $product_id),
            'asr_ai_response_invalid_usage'
        );

    // Test 15: Preserve unknown token usage.
    $modified = $fixture;
    $modified['usage'] = null;

    $result = $handler->prepare(
        $modified,
        $product_id
    );

    $tests['unknown_usage_preserved'] =
        is_array($result) &&
        array(
            'input_tokens' => null,
            'output_tokens' => null,
            'total_tokens' => null,
        ) === ($result['usage'] ?? null);

    // Test 16: Reject invalid provider duration.
    $invalid = $fixture;
    $invalid['metadata']['duration_ms'] = -1;

    $tests['invalid_duration_rejected'] =
        asr_response_test_error(
            $handler->prepare($invalid, $product_id),
            'asr_ai_response_invalid_metadata'
        );

    // Test 17: Reject truncated AI responses.
    $invalid = $fixture;
    $invalid['metadata']['finish_reason'] = 'length';

    $tests['truncated_response_rejected'] =
        asr_response_test_error(
            $handler->prepare($invalid, $product_id),
            'asr_ai_response_invalid_metadata'
        );

    // Test 18: Reject invalid timestamp ordering.
    $invalid = $fixture;

    $invalid['analysis_completed_at'] =
        '2026-12-26 07:40:00';

    $tests['invalid_timestamp_order_rejected'] =
        asr_response_test_error(
            $handler->prepare($invalid, $product_id),
            'asr_ai_response_invalid_timestamps'
        );

    // Test 19: Reject impossible calendar dates.
    $invalid = $fixture;

    $invalid['analysis_started_at'] =
        '2026-02-30 07:41:03';

    $tests['invalid_calendar_date_rejected'] =
        asr_response_test_error(
            $handler->prepare($invalid, $product_id),
            'asr_ai_response_invalid_timestamps'
        );

    // Test 20: Reject invalid provider identifiers.
    $invalid = $fixture;
    $invalid['provider'] = '<script>groq</script>';

    $tests['invalid_provider_rejected'] =
        asr_response_test_error(
            $handler->prepare($invalid, $product_id),
            'asr_ai_response_invalid_provider'
        );

    // Test 21: Reject oversized text.
    $invalid = $fixture;

    $invalid['data']['summary'] =
        str_repeat('A', 16001);

    $tests['oversized_summary_rejected'] =
        asr_response_test_error(
            $handler->prepare($invalid, $product_id),
            'asr_ai_response_invalid_text'
        );

    // Test 22: Reject incomplete analysis results.
    $invalid = $fixture;
    $invalid['request_status'] = 'processing';

    $tests['incomplete_response_rejected'] =
        asr_response_test_error(
            $handler->prepare($invalid, $product_id),
            'asr_ai_response_invalid_response'
        );

    // Test 23: Exclude unsupported response fields.
    $modified = $fixture;

    $modified['unexpected_field'] = 'ignored';

    $modified['metadata']['unexpected_field'] =
        'ignored';

    $result = $handler->prepare(
        $modified,
        $product_id
    );

    $tests['unknown_fields_excluded'] =
        is_array($result) &&
        ! array_key_exists('unexpected_field', $result) &&
        ! array_key_exists(
            'unexpected_field',
            $result['metadata']
        );

    // Test 24: Verify no HTTP request was attempted.
    $tests['no_external_requests'] =
        0 === $blocked_http_requests;

} finally {

    remove_filter(
        'pre_http_request',
        $http_blocker,
        PHP_INT_MAX
    );
}

$passed = count(
    array_filter(
        $tests,
        static function ($result) {
            return true === $result;
        }
    )
);

$total = count($tests);

$failed = $total - $passed;

echo wp_json_encode(
    array(
        'success' => 0 === $failed,

        'mode' => 'offline',

        'total_tests' => $total,

        'passed_tests' => $passed,

        'failed_tests' => $failed,

        'tests' => $tests,

        'prepared_response' => is_wp_error($prepared)
            ? array(
                'error_code' =>
                    $prepared->get_error_code(),
            )
            : $prepared,

        'blocked_http_requests' =>
            $blocked_http_requests,

        'live_ai_requests_sent' => 0,

        'database_persistence_performed' => false,
    ),
    JSON_PRETTY_PRINT
);

echo PHP_EOL;

exit($failed > 0 ? 1 : 0);