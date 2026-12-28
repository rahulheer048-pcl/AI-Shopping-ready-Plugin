
<?php

/**
 * Tests the complete WooCommerce AI analysis pipeline.
 *
 * Usage:
 * php asr-ai-analysis-test.php offline 16
 * php asr-ai-analysis-test.php live 16
 */

// Prevent browser-based execution.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

// Load the actual WordPress environment.
require_once dirname(__DIR__, 3) . '/wp-load.php';

// Load the existing WooCommerce dependencies.
require_once __DIR__
    . '/modules/woocommerce-integration/class-asr-product-taxonomy.php';

require_once __DIR__
    . '/modules/woocommerce-integration/class-asr-product-repository.php';

require_once __DIR__
    . '/modules/woocommerce-integration/class-asr-product-data.php';

// Define a safe test failure handler.
function asr_ai_test_fail(string $code): void
{
    echo json_encode([
        'success' => false,
        'error_code' => $code,
    ], JSON_PRETTY_PRINT);

    echo PHP_EOL;

    exit(1);
}

// Read the execution mode and product ID.
$mode = $argv[1] ?? 'offline';

$product_id = filter_var(
    $argv[2] ?? '16',
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1,
        ],
    ]
);

if (!in_array($mode, ['offline', 'live'], true)) {
    asr_ai_test_fail('invalid_test_mode');
}

if ($product_id === false) {
    asr_ai_test_fail('invalid_test_product_id');
}

// Verify required classes and WooCommerce availability.
if (
    !class_exists('ASR_AI_Analysis') ||
    !class_exists('ASR_API_Client') ||
    !class_exists('ASR_Product_Mapper') ||
    !function_exists('wc_get_product')
) {
    asr_ai_test_fail('required_dependencies_unavailable');
}

// Verify Central API configuration.
$configuration = ASR_API_Config::validate();

if (is_wp_error($configuration)) {
    asr_ai_test_fail($configuration->get_error_code());
}

// Retrieve the actual WooCommerce test product.
$product = wc_get_product($product_id);

if (!$product instanceof WC_Product) {
    asr_ai_test_fail('test_product_not_found');
}

if (
    $product->get_status() !== 'publish' ||
    $product->get_type() === 'variation' ||
    $product->get_catalog_visibility() === 'hidden' ||
    get_post_field('post_password', $product_id) !== ''
) {
    asr_ai_test_fail('test_product_not_eligible');
}

// Find an existing authorized administrator for CLI testing.
$administrators = get_users([
    'role' => 'administrator',
    'number' => 20,
    'fields' => 'ID',
]);

$administrator_id = 0;

foreach ($administrators as $candidate_id) {

    $candidate_id = (int) $candidate_id;

    if (
        user_can($candidate_id, 'manage_woocommerce') &&
        user_can($candidate_id, 'edit_post', $product_id)
    ) {
        $administrator_id = $candidate_id;
        break;
    }
}

if ($administrator_id <= 0) {
    asr_ai_test_fail('authorized_test_user_not_found');
}

// Preserve the original WordPress user context.
$original_user_id = get_current_user_id();

// Initialize the analysis orchestration module.
$analysis = new ASR_AI_Analysis();

// Initialize test results and captured request information.
$tests = [];

$details = [];

$captured_payload = null;

$mock_requests = 0;

$live_requests = 0;

// Retrieve the exact analysis endpoint.
$endpoint = ASR_API_Config::get_analysis_endpoint();

// Preserve the original product description.
$original_description = $product->get_description();

// Create a valid mock Central Server response.
$mock_response = [
    'success' => true,

    'http_status' => 200,

    'request_id' =>
        '11111111-1111-4111-8111-111111111111',

    'request_status' => 'completed',

    'product_id' => $product_id,

    'provider' => 'mock',

    'model' => 'mock-analysis-model',

    'data' => [
        'score' => 75,

        'summary' => 'Mock product analysis completed.',

        'issues' => [
            'Mock product information issue.',
        ],

        'missing_information' => [
            'Mock missing specification.',
        ],
    ],

    'usage' => [
        'input_tokens' => 100,
        'output_tokens' => 50,
        'total_tokens' => 150,
    ],

    'metadata' => [
        'duration_ms' => 100,
        'http_status' => 200,
    ],

    'error' => null,
];

// Create a reusable mocked HTTP response handler.
$mock_mode = 'success';

$mock_http = static function (
    $preempt,
    $args,
    $url
) use (
    $endpoint,
    &$mock_mode,
    &$mock_requests,
    &$captured_payload,
    $mock_response
) {
    // Block other WordPress HTTP requests during offline testing.
    if ($url !== $endpoint) {
        return new WP_Error(
            'asr_test_external_http_blocked',
            'External HTTP is disabled during offline testing.'
        );
    }

    $mock_requests++;

    // Capture the outgoing product payload for verification.
    $captured_payload = json_decode(
        (string) ($args['body'] ?? ''),
        true
    );

    // Simulate a network failure.
    if ($mock_mode === 'network_failure') {
        return new WP_Error(
            'http_request_failed',
            'Simulated network failure.'
        );
    }

    // Simulate an unavailable or disabled AI service.
    if ($mock_mode === 'ai_disabled') {
        return [
            'headers' => [],

            'body' => wp_json_encode([
                'success' => false,
                'error' => [
                    'code' => 'ai_disabled',
                    'message' => 'AI service is disabled.',
                ],
            ]),

            'response' => [
                'code' => 503,
                'message' => 'Service Unavailable',
            ],

            'cookies' => [],
        ];
    }

    // Simulate a successful HTTP response containing invalid AI data.
    if ($mock_mode === 'invalid_response') {

        $invalid_response = $mock_response;

        $invalid_response['data']['score'] = 150;

        return [
            'headers' => [],

            'body' => wp_json_encode($invalid_response),

            'response' => [
                'code' => 200,
                'message' => 'OK',
            ],

            'cookies' => [],
        ];
    }

    // Return a valid simulated Central Server response.
    return [
        'headers' => [],

        'body' => wp_json_encode($mock_response),

        'response' => [
            'code' => 200,
            'message' => 'OK',
        ],

        'cookies' => [],
    ];
};

// Install the HTTP mock only in offline mode.
if ($mode === 'offline') {
    add_filter(
        'pre_http_request',
        $mock_http,
        PHP_INT_MAX,
        3
    );
}

try {

    // Test 1: Verify class loading.
    $tests['class_loaded'] =
        $analysis instanceof ASR_AI_Analysis;

    if ($mode === 'offline') {

        // Test 2: Reject an unauthenticated caller.
        wp_set_current_user(0);

        $before = $mock_requests;

        $unauthorized = $analysis->analyze_product(
            $product_id
        );

        $tests['unauthorized_request_rejected'] =
            is_wp_error($unauthorized) &&
            $unauthorized->get_error_code()
                === 'asr_ai_unauthorized' &&
            $mock_requests === $before;

        // Set an authorized user for the remaining tests.
        wp_set_current_user($administrator_id);

        // Test 3: Reject invalid product identifiers.
        $before = $mock_requests;

        $invalid_id = $analysis->analyze_product(-1);

        $tests['invalid_product_id_rejected'] =
            is_wp_error($invalid_id) &&
            $invalid_id->get_error_code()
                === 'asr_ai_invalid_product_id' &&
            $mock_requests === $before;

        // Test 4: Reject a non-existent product.
        $before = $mock_requests;

        $missing_product = $analysis->analyze_product(
            PHP_INT_MAX
        );

        $tests['missing_product_rejected'] =
            is_wp_error($missing_product) &&
            $mock_requests === $before;

        // Test 5: Execute the complete mocked analysis pipeline.
        $mock_mode = 'success';

        $before = $mock_requests;

        $result = $analysis->analyze_product(
            $product_id
        );

        $tests['mock_analysis_successful'] =
            !is_wp_error($result) &&
            ($result['success'] ?? null) === true &&
            ($result['analysis_type'] ?? null) === 'ai' &&
            ($result['product_id'] ?? null) === $product_id &&
            ($result['data']['score'] ?? null) === 75 &&
            $mock_requests === $before + 1;

        // Test 6: Verify the actual mapped request payload.
        $tests['mapped_payload_valid'] =
            is_array($captured_payload) &&
            isset($captured_payload['product']) &&
            is_array($captured_payload['product']) &&
            count($captured_payload['product']) === 23 &&
            ($captured_payload['product']['id'] ?? null)
                === $product_id;

        // Test 7: Verify outgoing description cleaning.
        $clean_description =
            $captured_payload['product']['description'] ?? '';

        $clean_short_description =
            $captured_payload['product']['short_description']
                ?? '';

        $tests['description_cleaning'] =
            is_string($clean_description) &&
            is_string($clean_short_description) &&
            strpos($clean_description, '<!--') === false &&
            strpos($clean_short_description, '<!--') === false &&
            wp_strip_all_tags($clean_description)
                === $clean_description &&
            wp_strip_all_tags($clean_short_description)
                === $clean_short_description;

        // Record safe payload statistics.
        $details['payload'] = [
            'original_description_bytes' =>
                strlen($original_description),

            'cleaned_description_bytes' =>
                strlen($clean_description),

            'outgoing_payload_bytes' =>
                strlen(wp_json_encode($captured_payload)),
        ];

        // Test 8: Verify the original product content is unchanged.
        $fresh_product = wc_get_product($product_id);

        $tests['original_product_unchanged'] =
            $fresh_product instanceof WC_Product &&
            $fresh_product->get_description()
                === $original_description;

        // Test 9: Verify network failure handling.
        $mock_mode = 'network_failure';

        $network_error = $analysis->analyze_product(
            $product_id
        );

        $tests['network_failure_handled'] =
            is_wp_error($network_error) &&
            $network_error->get_error_code()
                === 'asr_connection_failed';

        // Test 10: Verify disabled Central AI service handling.
        $mock_mode = 'ai_disabled';

        $disabled_error = $analysis->analyze_product(
            $product_id
        );

        $disabled_data = is_wp_error($disabled_error)
            ? $disabled_error->get_error_data()
            : [];

        $tests['ai_disabled_handled'] =
            is_wp_error($disabled_error) &&
            ($disabled_data['http_status'] ?? null) === 503 &&
            ($disabled_data['server_error_code'] ?? null)
                === 'ai_disabled';

        // Test 11: Reject invalid AI analysis responses.
        $mock_mode = 'invalid_response';

        $invalid_response = $analysis->analyze_product(
            $product_id
        );

        $tests['invalid_ai_response_rejected'] =
            is_wp_error($invalid_response) &&
            $invalid_response->get_error_code()
                === 'asr_invalid_analysis_score';

        // Test 12: Verify unpublished product rejection.
        // Use a temporary in-memory product object.
        $draft_product = clone $product;

        $draft_product->set_status('draft');

        $draft_repository = new class(
            $draft_product
        ) extends ASR_Product_Repository {

            private $test_product;

            public function __construct($test_product)
            {
                $this->test_product = $test_product;
            }

            public function get_product($product_id)
            {
                return $this->test_product;
            }
        };

        $draft_analysis = new ASR_AI_Analysis(
            $draft_repository
        );

        $before = $mock_requests;

        $draft_result = $draft_analysis->analyze_product(
            $product_id
        );

        $tests['unpublished_product_rejected'] =
            is_wp_error($draft_result) &&
            $draft_result->get_error_code()
                === 'asr_ai_product_not_published' &&
            $mock_requests === $before;

        // Test 13: Verify hidden product rejection.
        $hidden_product = clone $product;

        $hidden_product->set_catalog_visibility('hidden');

        $hidden_repository = new class(
            $hidden_product
        ) extends ASR_Product_Repository {

            private $test_product;

            public function __construct($test_product)
            {
                $this->test_product = $test_product;
            }

            public function get_product($product_id)
            {
                return $this->test_product;
            }
        };

        $hidden_analysis = new ASR_AI_Analysis(
            $hidden_repository
        );

        $before = $mock_requests;

        $hidden_result = $hidden_analysis->analyze_product(
            $product_id
        );

        $tests['hidden_product_rejected'] =
            is_wp_error($hidden_result) &&
            $hidden_result->get_error_code()
                === 'asr_ai_hidden_product' &&
            $mock_requests === $before;

        // Test 14: Verify the expected number of mocked requests.
        $tests['expected_mock_request_count'] =
            $mock_requests === 4;

        // Include the successful mock analysis result.
        if (!is_wp_error($result)) {
            $details['analysis'] = $result;
        } else {
            $details['analysis_error'] =
                $result->get_error_code();
        }

    } else {

        // Set an authorized user for the live test.
        wp_set_current_user($administrator_id);

        // Test 2: Verify the Central Server is reachable.
        $client = new ASR_API_Client();

        $health = $client->check_connection();

        $tests['server_connectivity'] =
            !is_wp_error($health) &&
            ($health['success'] ?? null) === true;

        // Test 3: Verify Central Server authentication.
        $authentication = $client->verify_authentication();

        $tests['valid_authentication'] =
            !is_wp_error($authentication) &&
            ($authentication['data']['authenticated'] ?? null)
                === true;

        // Execute one live analysis only after preflight checks.
        if (
            $tests['server_connectivity'] &&
            $tests['valid_authentication']
        ) {
            $live_requests++;

            $result = $analysis->analyze_product(
                $product_id
            );

            // Test 4: Verify the actual AI analysis result.
            $tests['live_analysis_successful'] =
                !is_wp_error($result) &&
                ($result['success'] ?? null) === true &&
                ($result['analysis_type'] ?? null) === 'ai' &&
                ($result['product_id'] ?? null) === $product_id &&
                ($result['request_status'] ?? null)
                    === 'completed';

            if (is_wp_error($result)) {
                $details['analysis_error'] = [
                    'code' => $result->get_error_code(),
                    'message' => $result->get_error_message(),
                    'data' => $result->get_error_data(),
                ];
            } else {
                $details['analysis'] = $result;
            }

        } else {
            $tests['live_analysis_successful'] = false;

            $details['analysis_error'] = [
                'code' => 'preflight_checks_failed',
            ];
        }

        // Test 5: Verify the original product remains unchanged.
        $fresh_product = wc_get_product($product_id);

        $tests['original_product_unchanged'] =
            $fresh_product instanceof WC_Product &&
            $fresh_product->get_description()
                === $original_description;
    }

} finally {

    // Remove the HTTP mock after testing.
    if ($mode === 'offline') {
        remove_filter(
            'pre_http_request',
            $mock_http,
            PHP_INT_MAX
        );
    }

    // Restore the original WordPress user context.
    wp_set_current_user($original_user_id);
}

// Calculate final test statistics.
$total_tests = count($tests);

$passed_tests = count(array_filter(
    $tests,
    static function ($result) {
        return $result === true;
    }
));

$failed_tests = $total_tests - $passed_tests;

// Prepare the final test report.
$report = [
    'success' => $failed_tests === 0,

    'mode' => $mode,

    'total_tests' => $total_tests,

    'passed_tests' => $passed_tests,

    'failed_tests' => $failed_tests,

    'product' => [
        'id' => $product_id,

        'name' => $product->get_name(),

        'type' => $product->get_type(),
    ],

    'tests' => $tests,

    'details' => $details,

    'mock_analysis_requests' => $mock_requests,

    'live_analysis_attempts' => $live_requests,

    'wordpress_analysis_persistence_performed' => false,
];

// Display the final test report.
echo json_encode(
    $report,
    JSON_PRETTY_PRINT |
    JSON_UNESCAPED_SLASHES |
    JSON_UNESCAPED_UNICODE
);

echo PHP_EOL;

exit($failed_tests === 0 ? 0 : 1);
