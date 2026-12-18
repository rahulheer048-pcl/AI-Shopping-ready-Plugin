<?php

/**
 * Final category and stock filtering regression tests.
 *
 * Temporary CLI testing script.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once dirname(__DIR__, 3) . '/wp-load.php';

require_once __DIR__ .
    '/modules/woocommerce-integration/class-asr-product-repository.php';

$repository = new ASR_Product_Repository();

$original_ids = array(
    569,
    611,
    651,
    655,
    656,
    657,
    658,
);

$tests = array(

    'original_catalogue' => array(
        'args' => array(),
        'expected' => $original_ids,
    ),

    'empty_category' => array(
        'args' => array(
            'category' => '',
        ),
        'expected' => $original_ids,
    ),

    'empty_category_array' => array(
        'args' => array(
            'category' => array(),
        ),
        'expected' => $original_ids,
    ),

    'empty_stock_status' => array(
        'args' => array(
            'stock_status' => '',
        ),
        'expected' => $original_ids,
    ),

    'all_empty_filters' => array(
        'args' => array(
            's' => '',
            'category' => '',
            'stock_status' => '',
        ),
        'expected' => $original_ids,
    ),

    'product_name_search' => array(
        'args' => array(
            's' => 'MacBook',
        ),
        'expected' => array(569),
    ),

    'parent_sku_search' => array(
        'args' => array(
            's' => '100245',
        ),
        'expected' => array(569),
    ),

    'partial_sku_search' => array(
        'args' => array(
            's' => '0245',
        ),
        'expected' => array(569),
    ),

    'first_variation_sku' => array(
        'args' => array(
            's' => 'ASR-TEST-LAPTOP-1',
        ),
        'expected' => array(651),
    ),

    'second_variation_sku' => array(
        'args' => array(
            's' => 'ASR-TEST-LAPTOP-2',
        ),
        'expected' => array(651),
    ),

    'single_category_slug' => array(
        'args' => array(
            's' => '100245',
            'category' => 'laptop',
        ),
        'expected' => array(569),
    ),

    'single_category_array' => array(
        'args' => array(
            's' => '100245',
            'category' => array('laptop'),
        ),
        'expected' => array(569),
    ),

    'multiple_categories' => array(
        'args' => array(
            's' => '100245',
            'category' => array(
                'laptop',
                'macbook',
            ),
        ),
        'expected' => array(569),
    ),

    'duplicate_categories' => array(
        'args' => array(
            's' => '100245',
            'category' => array(
                'laptop',
                'laptop',
            ),
        ),
        'expected' => array(569),
    ),

    'nonexistent_category' => array(
        'args' => array(
            'category' =>
                'asr-nonexistent-category-987654',
        ),
        'expected' => array(),
    ),

    'existing_and_nonexistent_category' => array(
        'args' => array(
            's' => '100245',
            'category' => array(
                'laptop',
                'asr-nonexistent-category-987654',
            ),
        ),
        'expected' => array(569),
    ),

    'combined_matching_filters' => array(
        'args' => array(
            's' => '100245',
            'category' => 'laptop',
            'stock_status' => 'instock',
        ),
        'expected' => array(569),
    ),

    'combined_nonmatching_stock' => array(
        'args' => array(
            's' => '100245',
            'category' => 'laptop',
            'stock_status' => 'outofstock',
        ),
        'expected' => array(),
    ),

    'variation_parent_stock_match' => array(
        'args' => array(
            's' => 'ASR-TEST-LAPTOP-2',
            'category' => 'laptop',
            'stock_status' => 'instock',
        ),
        'expected' => array(651),
    ),

    'variation_parent_stock_mismatch' => array(
        'args' => array(
            's' => 'ASR-TEST-LAPTOP-2',
            'category' => 'laptop',
            'stock_status' => 'outofstock',
        ),
        'expected' => array(),
    ),

    'invalid_category' => array(
        'args' => array(
            'category' => 60,
        ),
        'expected_error' => 'category',
    ),

    'invalid_stock_status' => array(
        'args' => array(
            'stock_status' => 'available',
        ),
        'expected_error' => 'stock_status',
    ),

    'invalid_nested_category' => array(
        'args' => array(
            'category' => array(
                array('laptop'),
            ),
        ),
        'expected_error' => 'category',
    ),

    'invalid_stock_type' => array(
        'args' => array(
            'stock_status' => true,
        ),
        'expected_error' => 'stock_status',
    ),

    'nonexistent_search' => array(
        'args' => array(
            's' => 'ASR-NONEXISTENT-987654',
        ),
        'expected' => array(),
    ),

    'temporary_products_removed' => array(
        'args' => array(
            's' => 'ASR-FILTER-',
        ),
        'expected' => array(),
    ),

    'pagination_first_page' => array(
        'args' => array(
            'limit' => 3,
            'page' => 1,
            'orderby' => 'ID',
            'order' => 'ASC',
        ),
        'expected' => array(569, 611, 651),
        'expected_total' => 7,
        'expected_pages' => 3,
    ),

    'pagination_second_page' => array(
        'args' => array(
            'limit' => 3,
            'page' => 2,
            'orderby' => 'ID',
            'order' => 'ASC',
        ),
        'expected' => array(655, 656, 657),
        'expected_total' => 7,
        'expected_pages' => 3,
    ),

    'pagination_last_page' => array(
        'args' => array(
            'limit' => 3,
            'page' => 3,
            'orderby' => 'ID',
            'order' => 'ASC',
        ),
        'expected' => array(658),
        'expected_total' => 7,
        'expected_pages' => 3,
    ),

    'unrestricted_query_restored' => array(
        'args' => array(),
        'expected' => $original_ids,
    ),
);

$passed = 0;
$failed = 0;
$results = array();

foreach ($tests as $name => $test) {

    $args = array_merge(
        array(
            'limit' => 100,
            'paginate' => true,
            'return' => 'ids',
        ),
        $test['args']
    );

    $result = $repository->get_products($args);

    if (is_wp_error($result)) {

        $error_data = $result->get_error_data();

        $test_passed =
            isset($test['expected_error']) &&
            'asr_invalid_product_query_argument' ===
                $result->get_error_code() &&
            is_array($error_data) &&
            $test['expected_error'] ===
                ($error_data['argument'] ?? '');

        $details = array(
            'error_code' => $result->get_error_code(),
            'error_data' => $error_data,
        );

    } elseif (
        ! is_object($result) ||
        ! isset(
            $result->products,
            $result->total,
            $result->max_num_pages
        ) ||
        ! is_array($result->products)
    ) {

        $test_passed = false;

        $details = array(
            'reason' => 'Invalid response structure.',
        );

    } elseif (isset($test['expected_error'])) {

        $test_passed = false;

        $details = array(
            'reason' => 'Expected WP_Error not returned.',
        );

    } else {

        $actual_ids = $result->products;
        $expected_ids = $test['expected'];

        // Preserve ordering for pagination tests.
        if (! isset($test['expected_pages'])) {
            sort($actual_ids, SORT_NUMERIC);
            sort($expected_ids, SORT_NUMERIC);
        }

        $expected_total =
            $test['expected_total'] ??
            count($expected_ids);

        $expected_pages =
            $test['expected_pages'] ??
            ($expected_total > 0 ? 1 : 0);

        $unique_ids =
            count($actual_ids) ===
            count(array_unique($actual_ids));

        $test_passed =
            $actual_ids === $expected_ids &&
            (int) $result->total === $expected_total &&
            (int) $result->max_num_pages ===
                $expected_pages &&
            $unique_ids;

        $details = array(
            'expected_ids' => $expected_ids,
            'actual_ids' => $actual_ids,

            'expected_total' => $expected_total,
            'actual_total' => (int) $result->total,

            'expected_pages' => $expected_pages,
            'actual_pages' => (int) $result->max_num_pages,

            'unique_ids' => $unique_ids,
        );
    }

    $results[$name] = array_merge(
        array(
            'status' => $test_passed
                ? 'PASSED'
                : 'FAILED',
        ),
        $details
    );

    if ($test_passed) {
        $passed++;
    } else {
        $failed++;
    }
}

echo wp_json_encode(
    array(
        'summary' => array(
            'total_tests' => count($tests),
            'passed' => $passed,
            'failed' => $failed,
        ),
        'results' => $results,
    ),
    JSON_PRETTY_PRINT
);

exit($failed > 0 ? 1 : 0);