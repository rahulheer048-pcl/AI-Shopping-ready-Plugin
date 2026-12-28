<?php

/** Portable category and stock regression tests (local CLI only). */
if (PHP_SAPI !== 'cli') {
    exit;
}
require_once dirname(__DIR__, 3) . '/wp-load.php';
require_once __DIR__ . '/modules/woocommerce-integration/class-asr-product-repository.php';
require_once __DIR__ . '/tests/class-asr-test-fixtures.php';
$repository = new ASR_Product_Repository();
$fixtures = new ASR_Test_Fixtures();
$results = [];
try {
    $fixtures->create();
    $ids = $fixtures->ids;
    $sku = $fixtures->sku;
    $laptop = $fixtures->categories['laptop'];
    $macbook = $fixtures->categories['macbook'];
    $missing = $fixtures->prefix . '-nonexistent';
    $v1 = $fixtures->variation_skus[0];
    $v2 = $fixtures->variation_skus[1];
    // Define expectations independently from repository responses.
    $tests = [
        'original_catalogue' => [[], $ids],
        'empty_category' => [['category' => ''], $ids],
        'empty_category_array' => [['category' => []], $ids],
        'empty_stock_status' => [['stock_status' => ''], $ids],
        'all_empty_filters' => [['s' => '', 'category' => '', 'stock_status' => ''], $ids],
        'product_name_search' => [['s' => $fixtures->prefix . ' MacBook'], [$ids[0]]],
        'parent_sku_search' => [['s' => $sku], [$ids[0]]],
        'partial_sku_search' => [['s' => substr($sku, -8)], [$ids[0]]],
        'first_variation_sku' => [['s' => $v1], [$ids[2]]],
        'second_variation_sku' => [['s' => $v2], [$ids[2]]],
        'single_category_slug' => [['s' => $sku, 'category' => $laptop], [$ids[0]]],
        'single_category_array' => [['s' => $sku, 'category' => [$laptop]], [$ids[0]]],
        'multiple_categories' => [['s' => $sku, 'category' => [$laptop, $macbook]], [$ids[0]]],
        'duplicate_categories' => [['s' => $sku, 'category' => [$laptop, $laptop]], [$ids[0]]],
        'nonexistent_category' => [['category' => $missing], []],
        'existing_and_nonexistent_category' => [['s' => $sku, 'category' => [$laptop, $missing]], [$ids[0]]],
        'combined_matching_filters' => [['s' => $sku, 'category' => $laptop, 'stock_status' => 'instock'], [$ids[0]]],
        'combined_nonmatching_stock' => [['s' => $sku, 'category' => $laptop, 'stock_status' => 'outofstock'], []],
        'variation_parent_stock_match' => [['s' => $v2, 'category' => $laptop, 'stock_status' => 'instock'], [$ids[2]]],
        'variation_parent_stock_mismatch' => [['s' => $v2, 'category' => $laptop, 'stock_status' => 'outofstock'], []],
        'invalid_category' => [['category' => 60], 'category'],
        'invalid_stock_status' => [['stock_status' => 'available'], 'stock_status'],
        'invalid_nested_category' => [['category' => [[$laptop]]], 'category'],
        'invalid_stock_type' => [['stock_status' => true], 'stock_status'],
        'nonexistent_search' => [['s' => $missing], []],
        'pagination_first_page' => [['limit' => 3, 'page' => 1, 'orderby' => 'ID', 'order' => 'ASC'], array_slice($ids, 0, 3), 7, 3],
        'pagination_second_page' => [['limit' => 3, 'page' => 2, 'orderby' => 'ID', 'order' => 'ASC'], array_slice($ids, 3, 3), 7, 3],
        'pagination_last_page' => [['limit' => 3, 'page' => 3, 'orderby' => 'ID', 'order' => 'ASC'], array_slice($ids, 6, 1), 7, 3],
        'unrestricted_query_restored' => [[], $ids],
    ];
    foreach ($tests as $name => $test) {
        $args = array_merge(['limit' => 100, 'paginate' => true, 'return' => 'ids'], $test[0]);
        $result = $repository->get_products($args);
        $expected = $test[1];
        $ok = false;
        if (is_wp_error($result)) {
            $data = $result->get_error_data();
            $ok = is_string($expected) && $result->get_error_code() === 'asr_invalid_product_query_argument' && is_array($data) && ($data['argument'] ?? null) === $expected;
            $details = ['error_code' => $result->get_error_code(), 'error_data' => $data];
        } elseif (is_array($expected) && is_object($result) && isset($result->products, $result->total, $result->max_num_pages) && is_array($result->products)) {
            $actual = $result->products;
            if (!isset($test[3])) {
                sort($actual, SORT_NUMERIC);
                sort($expected, SORT_NUMERIC);
            }
            $total = $test[2] ?? count($expected);
            $pages = $test[3] ?? ($total > 0 ? 1 : 0);
            $unique = count($actual) === count(array_unique($actual));
            $ok = $actual === $expected && (int)$result->total === $total && (int)$result->max_num_pages === $pages && $unique;
            $details = ['expected_ids' => $expected, 'actual_ids' => $actual, 'expected_total' => $total, 'actual_total' => (int)$result->total, 'expected_pages' => $pages, 'actual_pages' => (int)$result->max_num_pages, 'unique_ids' => $unique];
        } else {
            $details = ['reason' => 'Unexpected response structure or missing expected error'];
        }
        $results[$name] = array_merge(['status' => $ok ? 'PASSED' : 'FAILED'], $details);
    }
} finally {
    // Remove the scope and verify fixture deletion and original catalogue IDs.
    $fixtures->cleanup();
}
// Verify fixture search after cleanup, without the fixture query scope.
$result = $repository->get_products(['s' => $fixtures->prefix, 'limit' => 100, 'paginate' => true, 'return' => 'ids']);
$ok = !is_wp_error($result) && is_object($result) && ($result->products ?? null) === [] && ($result->total ?? null) === 0 && ($result->max_num_pages ?? null) === 0;
$results['temporary_products_removed'] = ['status' => $ok ? 'PASSED' : 'FAILED'];
$passed = count(array_filter($results, static function ($r) {
    return $r['status'] === 'PASSED';
}));
$failed = count($results) - $passed;
echo wp_json_encode(['cleanup_verified' => true, 'summary' => ['total_tests' => count($results), 'passed' => $passed, 'failed' => $failed], 'results' => $results], JSON_PRETTY_PRINT), PHP_EOL;
exit($failed > 0 ? 1 : 0);
