
<?php

/**
 * WooCommerce product mapper integration tests.
 *
 * Execute through PHP CLI only.
 */

// Prevent browser-based execution.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

// Load the actual WordPress environment.
require_once dirname(__DIR__, 3) . '/wp-load.php';

// Load existing WooCommerce integration classes if required.
require_once __DIR__
    . '/modules/woocommerce-integration/class-asr-product-taxonomy.php';

require_once __DIR__
    . '/modules/woocommerce-integration/class-asr-product-repository.php';

require_once __DIR__
    . '/modules/woocommerce-integration/class-asr-product-data.php';

// Define a safe test failure handler.
function asr_mapper_test_fail(string $code): void
{
    echo json_encode([
        'success' => false,
        'error_code' => $code,
        'api_requests_sent' => 0,
    ], JSON_PRETTY_PRINT);

    echo PHP_EOL;

    exit(1);
}

// Verify WooCommerce availability.
if (
    !function_exists('wc_get_products') ||
    !function_exists('wc_get_product')
) {
    asr_mapper_test_fail('woocommerce_unavailable');
}

// Verify that the mapper was loaded by the plugin.
if (!class_exists('ASR_Product_Mapper')) {
    asr_mapper_test_fail('mapper_class_not_loaded');
}

// Initialize existing WooCommerce integration classes.
$repository = new ASR_Product_Repository();

$taxonomy = new ASR_Product_Taxonomy();

$extractor = new ASR_Product_Data($taxonomy);

// Initialize the new product mapper.
$mapper = new ASR_Product_Mapper();

// Allow an optional product ID from the CLI.
$product_id = $argv[1] ?? null;

// Automatically select a published product when no ID is provided.
if ($product_id === null) {

    $products = $repository->get_products([
        'status' => 'publish',
        'limit' => 20,
        'page' => 1,
        'paginate' => false,
        'return' => 'objects',
    ]);

    if (is_wp_error($products)) {
        asr_mapper_test_fail($products->get_error_code());
    }

    // Select a published, non-password-protected parent product.
    foreach ($products as $candidate) {

        if (
            $candidate->get_type() !== 'variation' &&
            $candidate->get_status() === 'publish' &&
            get_post_field(
                'post_password',
                $candidate->get_id()
            ) === ''
        ) {
            $product_id = $candidate->get_id();
            break;
        }
    }

    if ($product_id === null) {
        asr_mapper_test_fail('no_eligible_product_found');
    }
}

// Retrieve the actual WooCommerce product.
$product = $repository->get_product($product_id);

if (is_wp_error($product)) {
    asr_mapper_test_fail($product->get_error_code());
}

if (!$product instanceof WC_Product) {
    asr_mapper_test_fail('product_not_found');
}

// Restrict testing to published, non-password-protected products.
if (
    $product->get_status() !== 'publish' ||
    get_post_field('post_password', $product->get_id()) !== '' ||
    $product->get_type() === 'variation'
) {
    asr_mapper_test_fail('product_not_eligible');
}

// Extract product information using the existing module.
$extracted_data = $extractor->extract($product);

if (is_wp_error($extracted_data)) {
    asr_mapper_test_fail($extracted_data->get_error_code());
}

// Execute the new product mapper.
$mapped_data = $mapper->map($extracted_data);

if (is_wp_error($mapped_data)) {
    asr_mapper_test_fail($mapped_data->get_error_code());
}

// Define the supported Central API fields.
$expected_fields = [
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
];

// Initialize test results.
$tests = [];

// Test 1: Verify real WooCommerce product retrieval.
$tests['product_retrieval'] =
    $product instanceof WC_Product &&
    $product->get_id() > 0;

// Test 2: Verify the existing extraction contract.
$tests['product_extraction'] =
    is_array($extracted_data) &&
    ($extracted_data['data_contract_version'] ?? null)
        === '1.0.0';

// Test 3: Verify required product identity.
$tests['product_identity_mapping'] =
    $mapped_data['id'] === $product->get_id() &&
    $mapped_data['name'] === $product->get_name();

// Test 4: Verify the complete supported field allowlist.
$tests['supported_fields_only'] =
    count($mapped_data) === 23 &&
    empty(array_diff(
        array_keys($mapped_data),
        $expected_fields
    )) &&
    empty(array_diff(
        $expected_fields,
        array_keys($mapped_data)
    ));

// Test 5: Verify pricing values are preserved.
$tests['pricing_mapping'] =
    $mapped_data['price'] === $extracted_data['price'] &&
    $mapped_data['regular_price']
        === $extracted_data['regular_price'] &&
    $mapped_data['sale_price']
        === $extracted_data['sale_price'] &&
    $mapped_data['currency']
        === $extracted_data['currency'];

// Test 6: Verify category and tag mapping.
$expected_categories =
    $extracted_data['taxonomy']['category_summary']['is_complete']
        ? array_column(
            $extracted_data['taxonomy']['categories'],
            'name'
        )
        : null;

$expected_tags =
    $extracted_data['taxonomy']['tag_summary']['is_complete']
        ? array_column(
            $extracted_data['taxonomy']['tags'],
            'name'
        )
        : null;

$tests['taxonomy_mapping'] =
    $mapped_data['category_ids']
        === $extracted_data['category_ids'] &&
    $mapped_data['tag_ids']
        === $extracted_data['tag_ids'] &&
    $mapped_data['categories'] === $expected_categories &&
    $mapped_data['tags'] === $expected_tags;

// Test 7: Verify image reference mapping.
$tests['image_mapping'] =
    $mapped_data['image_id']
        === $extracted_data['image_id'] &&
    $mapped_data['gallery_image_ids']
        === $extracted_data['gallery_image_ids'];

// Test 8: Verify attribute transformation with a controlled fixture.
$attribute_fixture = $extracted_data;

$attribute_fixture['attributes'] = [
    [
        'name' => 'pa_ram',
        'label' => 'RAM',
        'values' => ['16 GB', '32 GB'],
        'used_for_variation' => true,
    ],
];

$attribute_fixture['extraction']['issues'] = [];

$attribute_result = $mapper->map($attribute_fixture);

$tests['attribute_mapping'] =
    !is_wp_error($attribute_result) &&
    $attribute_result['attributes'] === [
        [
            'name' => 'RAM',
            'values' => ['16 GB', '32 GB'],
            'used_for_variation' => true,
        ],
    ];

// Test 9: Verify dimensions and measurement units.
$tests['dimensions_mapping'] =
    $mapped_data['dimensions'] === [
        'length' => $extracted_data['length'],
        'width' => $extracted_data['width'],
        'height' => $extracted_data['height'],
        'unit' => $extracted_data['dimension_unit'],
    ];

// Test 10: Verify weight and its measurement unit.
$tests['weight_mapping'] =
    $mapped_data['weight'] === [
        'value' => $extracted_data['weight'],
        'unit' => $extracted_data['weight_unit'],
    ];

// Test 11: Verify empty and zero values are preserved.
$empty_fixture = $extracted_data;

$empty_fixture['price'] = '0';

$empty_fixture['sale_price'] = '';

$empty_fixture['short_description'] = '';

$empty_fixture['image_id'] = 0;

$empty_fixture['gallery_image_ids'] = [];

$empty_fixture['attributes'] = [];

$empty_fixture['extraction']['issues'] = [];

$empty_result = $mapper->map($empty_fixture);

$tests['empty_and_zero_values_preserved'] =
    !is_wp_error($empty_result) &&
    $empty_result['price'] === '0' &&
    $empty_result['sale_price'] === '' &&
    $empty_result['short_description'] === '' &&
    $empty_result['image_id'] === 0 &&
    $empty_result['gallery_image_ids'] === [] &&
    $empty_result['attributes'] === [];

// Test 12: Verify partial taxonomy extraction handling.
$partial_fixture = $extracted_data;

$partial_fixture['taxonomy']['category_summary']['is_complete']
    = false;

$partial_result = $mapper->map($partial_fixture);

$tests['partial_taxonomy_handled'] =
    !is_wp_error($partial_result) &&
    $partial_result['categories'] === null &&
    $partial_result['category_ids']
        === $extracted_data['category_ids'];

// Test 13: Verify incomplete attribute values are not misrepresented.
$partial_attribute_fixture = $attribute_fixture;

$partial_attribute_fixture['extraction']['issues'] = [
    [
        'field_name' => 'attributes',
        'context' => [
            'attribute_name' => 'pa_ram',
        ],
    ],
];

$partial_attribute_result =
    $mapper->map($partial_attribute_fixture);

$tests['partial_attributes_handled'] =
    !is_wp_error($partial_attribute_result) &&
    $partial_attribute_result['attributes'][0]['values']
        === null;

// Test 14: Verify invalid product ID rejection.
$invalid_fixture = $extracted_data;

$invalid_fixture['id'] = 0;

$invalid_result = $mapper->map($invalid_fixture);

$tests['invalid_product_id_rejected'] =
    is_wp_error($invalid_result) &&
    $invalid_result->get_error_code()
        === 'asr_mapper_invalid_product_id';

// Test 15: Verify invalid contract version rejection.
$invalid_fixture = $extracted_data;

$invalid_fixture['data_contract_version'] = '99.0.0';

$invalid_result = $mapper->map($invalid_fixture);

$tests['unsupported_contract_rejected'] =
    is_wp_error($invalid_result) &&
    $invalid_result->get_error_code()
        === 'asr_mapper_unsupported_contract';

// Test 16: Verify unpublished product rejection.
$invalid_fixture = $extracted_data;

$invalid_fixture['status'] = 'draft';

$invalid_result = $mapper->map($invalid_fixture);

$tests['unpublished_product_rejected'] =
    is_wp_error($invalid_result) &&
    $invalid_result->get_error_code()
        === 'asr_mapper_unsupported_product_status';

// Test 17: Verify oversized request rejection.
$large_fixture = $extracted_data;

$large_fixture['description'] = str_repeat('A', 70000);

$large_result = $mapper->map($large_fixture);

$tests['oversized_payload_rejected'] =
    is_wp_error($large_result) &&
    $large_result->get_error_code()
        === 'asr_mapper_payload_too_large';

// Test 18: Verify the final JSON payload.
$payload_json = wp_json_encode([
    'product' => $mapped_data,
]);

$tests['json_payload_valid'] =
    is_string($payload_json) &&
    strlen($payload_json) <= 65536 &&
    json_decode($payload_json, true) === [
        'product' => $mapped_data,
    ];

// Calculate final test results.
$total_tests = count($tests);

$passed_tests = count(array_filter(
    $tests,
    static function ($result) {
        return $result === true;
    }
));

$failed_tests = $total_tests - $passed_tests;

// Prepare the integration test report.
$result = [
    'success' => $failed_tests === 0,

    'total_tests' => $total_tests,

    'passed_tests' => $passed_tests,

    'failed_tests' => $failed_tests,

    'product' => [
        'id' => $product->get_id(),

        'name' => $product->get_name(),

        'type' => $product->get_type(),

        'extraction_status' =>
            $extracted_data['extraction']['status'] ?? null,
    ],

    'mapping' => [
        'source_contract_version' =>
            $extracted_data['data_contract_version'],

        'source_fields' => count($extracted_data),

        'mapped_fields' => count($mapped_data),

        'payload_bytes' => is_string($payload_json)
            ? strlen($payload_json)
            : null,

        'maximum_payload_bytes' => 65536,
    ],

    'tests' => $tests,

    'mapped_product' => $mapped_data,

    'api_requests_sent' => 0,
];

// Display the final test report.
echo json_encode(
    $result,
    JSON_PRETTY_PRINT |
    JSON_UNESCAPED_SLASHES |
    JSON_UNESCAPED_UNICODE
);

echo PHP_EOL;

exit($failed_tests === 0 ? 0 : 1);
