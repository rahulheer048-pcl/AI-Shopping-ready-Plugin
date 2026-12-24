
<?php

/**
 * Central API Client integration tests.
 *
 * Execute this script through PHP CLI only.
 */

// Prevent browser-based execution.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

// Load the actual WordPress environment.
require_once dirname(__DIR__, 3) . '/wp-load.php';

// Verify that the API Client is available.
if (!class_exists('ASR_API_Client')) {
    echo "ASR_API_Client class is not loaded." . PHP_EOL;
    exit(1);
}

// Validate the API configuration.
$validation = ASR_API_Config::validate();

if (is_wp_error($validation)) {
    echo $validation->get_error_code() . PHP_EOL;
    exit(1);
}

// Determine the requested testing mode.
$mode = $argv[1] ?? 'offline';

if (!in_array($mode, ['offline', 'live'], true)) {
    echo "Supported modes: offline, live" . PHP_EOL;
    exit(1);
}

// Create the API Client.
$client = new ASR_API_Client();

// Prepare synthetic product information.
$product = [
    'id'                => 569,
    'name'              => 'Apple MacBook Pro',
    'sku'               => '100245',
    'type'              => 'simple',
    'description'       => 'Powerful laptop for professionals.',
    'short_description' => '',
    'price'             => 149999,
    'currency'          => 'INR',
    'stock_status'      => 'instock',
    'image_id'          => 125,
    'categories'        => ['Laptops'],
    'tags'              => [],
    'attributes'        => [],
];

// Store test results.
$tests = [];

// Track analysis endpoint requests made by this script.
$analysis_requests = 0;

// Execute the health endpoint.
$health = $client->check_connection();

$tests['server_connectivity'] =
    !is_wp_error($health) &&
    ($health['success'] ?? false) === true;

// Execute the development authentication endpoint.
$authentication = $client->verify_authentication();

$tests['valid_authentication'] =
    !is_wp_error($authentication) &&
    ($authentication['data']['authenticated'] ?? false) === true;

// Stop before analysis if connectivity or authentication fails.
if (
    !$tests['server_connectivity'] ||
    !$tests['valid_authentication']
) {
    echo json_encode([
        'success' => false,
        'tests' => $tests,
        'health_error' => is_wp_error($health)
            ? $health->get_error_code()
            : null,
        'authentication_error' => is_wp_error($authentication)
            ? $authentication->get_error_code()
            : null,
        'analysis_requests_sent' => 0,
    ], JSON_PRETTY_PRINT);

    echo PHP_EOL;
    exit(1);
}

if ($mode === 'offline') {

    // Test invalid authentication using a temporary HTTP filter.
    $invalid_token_filter = static function ($args, $url) {

        $auth_url = ASR_API_Config::get_base_url()
            . '/api/v1/auth/test';

        if ($url === $auth_url) {
            $args['headers']['Authorization'] =
                'Bearer ' . str_repeat('0', 64);
        }

        return $args;
    };

    add_filter(
        'http_request_args',
        $invalid_token_filter,
        10,
        2
    );

    try {
        $invalid_auth = $client->verify_authentication();
    } finally {
        remove_filter(
            'http_request_args',
            $invalid_token_filter,
            10
        );
    }

    $tests['invalid_authentication_rejected'] =
        is_wp_error($invalid_auth) &&
        ($invalid_auth->get_error_data()['http_status'] ?? null)
            === 401;

    // Test empty product rejection.
    $empty_product = $client->analyze_product([]);

    $tests['empty_product_rejected'] =
        is_wp_error($empty_product) &&
        $empty_product->get_error_code()
            === 'asr_empty_product';

    // Test invalid product ID rejection.
    $invalid_product = $product;
    $invalid_product['id'] = 0;

    $invalid_id = $client->analyze_product($invalid_product);

    $tests['invalid_product_id_rejected'] =
        is_wp_error($invalid_id) &&
        $invalid_id->get_error_code()
            === 'asr_invalid_product_id';

    // Test invalid product name rejection.
    $invalid_product = $product;
    $invalid_product['name'] = '';

    $invalid_name = $client->analyze_product($invalid_product);

    $tests['invalid_product_name_rejected'] =
        is_wp_error($invalid_name) &&
        $invalid_name->get_error_code()
            === 'asr_invalid_product_name';

    // Test oversized request rejection.
    $large_product = $product;
    $large_product['description'] = str_repeat('A', 70000);

    $large_response = $client->analyze_product($large_product);

    $tests['oversized_request_rejected'] =
        is_wp_error($large_response) &&
        $large_response->get_error_code()
            === 'asr_request_too_large';

    // Simulate network and response errors without HTTP requests.
    $mock_cases = [
        'network_failure_handled' => [
            'response' => new WP_Error(
                'http_request_failed',
                'Simulated connection failure.'
            ),
            'expected' => 'asr_connection_failed',
        ],

        'invalid_json_rejected' => [
            'response' => [
                'headers' => [],
                'body' => 'Invalid JSON',
                'response' => [
                    'code' => 200,
                    'message' => 'OK',
                ],
            ],
            'expected' => 'asr_invalid_json_response',
        ],

        'invalid_analysis_rejected' => [
            'response' => [
                'headers' => [],
                'body' => wp_json_encode([
                    'success' => true,
                    'request_id' => 'mock-request',
                    'request_status' => 'completed',
                    'product_id' => 569,
                    'data' => [
                        'score' => 150,
                    ],
                ]),
                'response' => [
                    'code' => 200,
                    'message' => 'OK',
                ],
            ],
            'expected' => 'asr_invalid_analysis_score',
        ],
    ];

    foreach ($mock_cases as $test_name => $case) {

        // Intercept only the analysis endpoint.
        $mock_filter = static function (
            $preempt,
            $args,
            $url
        ) use ($case) {

            if (
                $url === ASR_API_Config::get_analysis_endpoint()
            ) {
                return $case['response'];
            }

            return $preempt;
        };

        add_filter(
            'pre_http_request',
            $mock_filter,
            10,
            3
        );

        try {
            $mock_result = $client->analyze_product($product);
        } finally {
            remove_filter(
                'pre_http_request',
                $mock_filter,
                10
            );
        }

        $tests[$test_name] =
            is_wp_error($mock_result) &&
            $mock_result->get_error_code()
                === $case['expected'];
    }

    // Verify the real AI-disabled response.
    // Central Server AI_ENABLED must be false for this test.
    $analysis_requests++;

    $disabled_response = $client->analyze_product($product);

    $disabled_error = is_wp_error($disabled_response)
        ? $disabled_response->get_error_data()
        : [];

    $tests['ai_disabled_handled'] =
        is_wp_error($disabled_response) &&
        ($disabled_error['http_status'] ?? null) === 503 &&
        ($disabled_error['server_error_code'] ?? null)
            === 'ai_disabled';

    $details = [
        'ai_disabled_response' => $disabled_error,
    ];

} else {

    // Execute one real AI analysis request.
    $analysis_requests++;

    $analysis = $client->analyze_product($product);

    $tests['live_analysis_successful'] =
        !is_wp_error($analysis) &&
        ($analysis['success'] ?? false) === true;

    // Prepare safe live analysis details.
    $details = is_wp_error($analysis)
        ? [
            'error_code' => $analysis->get_error_code(),
            'error_message' => $analysis->get_error_message(),
            'error_data' => $analysis->get_error_data(),
        ]
        : [
            'request_id' => $analysis['request_id'],
            'request_status' => $analysis['request_status'],
            'product_id' => $analysis['product_id'],
            'provider' => $analysis['provider'] ?? null,
            'model' => $analysis['model'] ?? null,
            'analysis' => $analysis['data'],
            'usage' => $analysis['usage'] ?? null,
            'metadata' => $analysis['metadata'] ?? null,
        ];
}

// Calculate the final test results.
$total_tests = count($tests);

$passed_tests = count(array_filter(
    $tests,
    static function ($result) {
        return $result === true;
    }
));

$failed_tests = $total_tests - $passed_tests;

// Display the test report without exposing credentials.
echo json_encode([
    'success' => $failed_tests === 0,
    'mode' => $mode,
    'total_tests' => $total_tests,
    'passed_tests' => $passed_tests,
    'failed_tests' => $failed_tests,
    'tests' => $tests,
    'details' => $details,
    'analysis_requests_sent' => $analysis_requests,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

echo PHP_EOL;

exit($failed_tests === 0 ? 0 : 1);
