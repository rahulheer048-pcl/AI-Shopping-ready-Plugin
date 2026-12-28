<?php

/**
 * Temporary final ASR product response regression tests.
 */

if ('cli' !== PHP_SAPI) {
    exit;
}

require_once dirname(__DIR__, 3) . '/wp-load.php';

require_once __DIR__ .
    '/modules/woocommerce-integration/class-asr-product-repository.php';

$repository = new ASR_Product_Repository();

require_once __DIR__ . '/tests/class-asr-test-fixtures.php';
$fixtures = new ASR_Test_Fixtures();
try {
    $fixtures->create();
    $expected_ids = $fixtures->ids;
    $results = array();
    $passed = 0;
    $failed = 0;

    /**
     * Record test result.
     */
    function asr_record_result($name, $success, $details = array())
    {
        global $results, $passed, $failed;

        $results[$name] = array(
            'status' => $success ? 'PASSED' : 'FAILED',
            'details' => $details,
        );

        if ($success) {
            $passed++;
        } else {
            $failed++;
        }
    }

    /**
     * Capture existing repository-related hooks.
     */
    function asr_capture_hooks()
    {
        global $wp_filter;

        $hook_names = array(
            'woocommerce_product_data_store_cpt_get_products_query',
            'posts_search',
            'woocommerce_data_stores',
        );

        $snapshot = array();

        foreach ($hook_names as $hook_name) {

            $snapshot[$hook_name] =
                isset($wp_filter[$hook_name])
                ? $wp_filter[$hook_name]->callbacks
                : array();
        }

        return $snapshot;
    }

    /**
     * Return readable response details.
     */
    function asr_describe_response($response)
    {
        if (is_wp_error($response)) {

            return array(
                'error_code' => $response->get_error_code(),
                'error_data' => $response->get_error_data(),
            );
        }

        return $response;
    }

    /**
     * Verify the complete product response contract.
     */
    function asr_verify_collection_response(
        $response,
        $paginate,
        $return_type,
        $expected_ids,
        $expected_total = null,
        $expected_pages = null
    ) {
        $actual_ids = array();

        if (is_wp_error($response)) {

            return array(
                'valid' => false,
                'response' => asr_describe_response($response),
            );
        }

        if ($paginate) {

            if (
                ! is_object($response) ||
                ! isset(
                    $response->products,
                    $response->total,
                    $response->max_num_pages
                )
            ) {
                return array(
                    'valid' => false,
                    'reason' => 'invalid_paginated_structure',
                );
            }

            $collection = $response->products;

            $metadata_valid =
                is_int($response->total) &&
                is_int($response->max_num_pages) &&
                $expected_total === $response->total &&
                $expected_pages === $response->max_num_pages;
        } else {

            $collection = $response;
            $metadata_valid = true;
        }

        if (
            ! is_array($collection) ||
            array_values($collection) !== $collection
        ) {
            return array(
                'valid' => false,
                'reason' => 'invalid_collection',
            );
        }

        foreach ($collection as $item) {

            if ('ids' === $return_type) {

                if (! is_int($item) || $item <= 0) {

                    return array(
                        'valid' => false,
                        'reason' => 'invalid_integer_id',
                    );
                }

                $actual_ids[] = $item;
            } else {

                if (! $item instanceof WC_Product) {

                    return array(
                        'valid' => false,
                        'reason' => 'invalid_product_object',
                    );
                }

                $product_id = $item->get_id();

                if (! is_int($product_id) || $product_id <= 0) {

                    return array(
                        'valid' => false,
                        'reason' => 'invalid_object_identity',
                    );
                }

                $actual_ids[] = $product_id;
            }
        }

        $unique_ids =
            count($actual_ids) ===
            count(array_unique($actual_ids));

        return array(
            'valid' =>
            $metadata_valid &&
                $unique_ids &&
                $expected_ids === $actual_ids,

            'expected_ids' => $expected_ids,
            'actual_ids' => $actual_ids,
            'unique_ids' => $unique_ids,
            'metadata_valid' => $metadata_valid,

            'total' => $paginate
                ? $response->total
                : null,

            'max_num_pages' => $paginate
                ? $response->max_num_pages
                : null,
        );
    }

    $base_args = array(
        'limit' => 100,
        'page' => 1,
        'orderby' => 'ID',
        'order' => 'ASC',
        'status' => 'publish',
    );

    $response_tests = array(

        'non_paginated_ids' => array(
            'args' => array(
                'paginate' => false,
                'return' => 'ids',
            ),
            'ids' => $expected_ids,
        ),

        'non_paginated_objects' => array(
            'args' => array(
                'paginate' => false,
                'return' => 'objects',
            ),
            'ids' => $expected_ids,
        ),

        'paginated_ids' => array(
            'args' => array(
                'paginate' => true,
                'return' => 'ids',
            ),
            'ids' => $expected_ids,
            'total' => 7,
            'pages' => 1,
        ),

        'paginated_objects' => array(
            'args' => array(
                'paginate' => true,
                'return' => 'objects',
            ),
            'ids' => $expected_ids,
            'total' => 7,
            'pages' => 1,
        ),

        'default_response_format' => array(
            'args' => array(),
            'ids' => $expected_ids,
        ),

        'first_page_ids' => array(
            'args' => array(
                'paginate' => true,
                'return' => 'ids',
                'limit' => 3,
                'page' => 1,
            ),
            'ids' => array_slice($expected_ids, 0, 3),
            'total' => 7,
            'pages' => 3,
        ),

        'second_page_ids' => array(
            'args' => array(
                'paginate' => true,
                'return' => 'ids',
                'limit' => 3,
                'page' => 2,
            ),
            'ids' => array_slice($expected_ids, 3, 3),
            'total' => 7,
            'pages' => 3,
        ),

        'last_page_ids' => array(
            'args' => array(
                'paginate' => true,
                'return' => 'ids',
                'limit' => 3,
                'page' => 3,
            ),
            'ids' => array_slice($expected_ids, 6, 1),
            'total' => 7,
            'pages' => 3,
        ),

        'first_page_objects' => array(
            'args' => array(
                'paginate' => true,
                'return' => 'objects',
                'limit' => 3,
            ),
            'ids' => array_slice($expected_ids, 0, 3),
            'total' => 7,
            'pages' => 3,
        ),

        'last_page_objects' => array(
            'args' => array(
                'paginate' => true,
                'return' => 'objects',
                'limit' => 3,
                'page' => 3,
            ),
            'ids' => array_slice($expected_ids, 6, 1),
            'total' => 7,
            'pages' => 3,
        ),

        'numeric_string_pagination' => array(
            'args' => array(
                'paginate' => true,
                'return' => 'ids',
                'limit' => '3',
                'page' => '2',
            ),
            'ids' => array_slice($expected_ids, 3, 3),
            'total' => 7,
            'pages' => 3,
        ),

        'empty_paginated_search' => array(
            'args' => array(
                'paginate' => true,
                'return' => 'ids',
                's' => $fixtures->prefix . '-nonexistent',
            ),
            'ids' => array(),
            'total' => 0,
            'pages' => 0,
        ),

        'empty_non_paginated_search' => array(
            'args' => array(
                'paginate' => false,
                'return' => 'ids',
                's' => $fixtures->prefix . '-nonexistent',
            ),
            'ids' => array(),
        ),

        'empty_paginated_objects' => array(
            'args' => array(
                'paginate' => true,
                'return' => 'objects',
                's' => $fixtures->prefix . '-nonexistent',
            ),
            'ids' => array(),
            'total' => 0,
            'pages' => 0,
        ),

        'product_name_search' => array(
            'args' => array(
                'paginate' => true,
                'return' => 'ids',
                's' => $fixtures->prefix . ' MacBook',
            ),
            'ids' => array($expected_ids[0]),
            'total' => 1,
            'pages' => 1,
        ),

        'parent_sku_search' => array(
            'args' => array(
                'paginate' => true,
                'return' => 'ids',
                's' => $fixtures->sku,
            ),
            'ids' => array($expected_ids[0]),
            'total' => 1,
            'pages' => 1,
        ),

        'variation_sku_search_1' => array(
            'args' => array(
                'paginate' => true,
                'return' => 'ids',
                's' => $fixtures->variation_skus[0],
            ),
            'ids' => array($expected_ids[2]),
            'total' => 1,
            'pages' => 1,
        ),

        'variation_sku_search_2' => array(
            'args' => array(
                'paginate' => true,
                'return' => 'ids',
                's' => $fixtures->variation_skus[1],
            ),
            'ids' => array($expected_ids[2]),
            'total' => 1,
            'pages' => 1,
        ),

        'combined_filters_match' => array(
            'args' => array(
                'paginate' => true,
                'return' => 'ids',
                's' => $fixtures->sku,
                'category' => $fixtures->categories['laptop'],
                'stock_status' => 'instock',
            ),
            'ids' => array($expected_ids[0]),
            'total' => 1,
            'pages' => 1,
        ),

        'combined_filters_no_match' => array(
            'args' => array(
                'paginate' => true,
                'return' => 'ids',
                's' => $fixtures->sku,
                'category' => $fixtures->categories['laptop'],
                'stock_status' => 'outofstock',
            ),
            'ids' => array(),
            'total' => 0,
            'pages' => 0,
        ),

        'nonexistent_category' => array(
            'args' => array(
                'paginate' => true,
                'return' => 'ids',
                'category' => $fixtures->prefix . '-nonexistent',
            ),
            'ids' => array(),
            'total' => 0,
            'pages' => 0,
        ),
    );

    foreach ($response_tests as $name => $test) {

        $args = array_merge(
            $base_args,
            $test['args']
        );

        $before = asr_capture_hooks();

        $response = $repository->get_products($args);

        $after = asr_capture_hooks();

        $verification = asr_verify_collection_response(
            $response,
            $args['paginate'] ?? false,
            $args['return'] ?? 'objects',
            $test['ids'],
            $test['total'] ?? null,
            $test['pages'] ?? null
        );

        $verification['hooks_clean'] = $before === $after;

        asr_record_result(
            $name,
            $verification['valid'] &&
                $verification['hooks_clean'],
            $verification
        );
    }

    foreach (array(4, 10, 100) as $page) {

        $before = asr_capture_hooks();

        $response = $repository->get_products(
            array_merge(
                $base_args,
                array(
                    'limit' => 3,
                    'page' => $page,
                    'paginate' => true,
                    'return' => 'ids',
                )
            )
        );

        $valid =
            ! is_wp_error($response) &&
            is_object($response) &&
            isset(
                $response->products,
                $response->total,
                $response->max_num_pages
            ) &&
            array() === $response->products;

        if ($valid) {

            $valid =
                (
                    0 === $response->total &&
                    0 === $response->max_num_pages
                ) ||
                (
                    7 === $response->total &&
                    3 === $response->max_num_pages
                );
        }

        $hooks_clean = $before === asr_capture_hooks();

        asr_record_result(
            'out_of_range_page_' . $page,
            $valid && $hooks_clean,
            array(
                'requested_page' => $page,
                'response' => asr_describe_response($response),
                'hooks_clean' => $hooks_clean,
            )
        );
    }

    $limit_tests = array(
        array('requested' => 1, 'expected' => 1),
        array('requested' => 100, 'expected' => 100),
        array('requested' => 101, 'expected' => 100),
        array('requested' => 500, 'expected' => 100),
        array('requested' => '250', 'expected' => 100),
    );

    foreach ($limit_tests as $index => $test) {

        $observed = array();

        $before = asr_capture_hooks();

        $observer = function ($query, $query_vars)
        use (&$observed) {

            $observed[] = array(
                'woocommerce_limit' =>
                $query_vars['limit'] ?? null,

                'wp_posts_per_page' =>
                $query['posts_per_page'] ?? null,
            );

            return $query;
        };

        add_filter(
            'woocommerce_product_data_store_cpt_get_products_query',
            $observer,
            PHP_INT_MAX,
            2
        );

        try {

            $response = $repository->get_products(
                array_merge(
                    $base_args,
                    array(
                        'limit' => $test['requested'],
                        'paginate' => true,
                        'return' => 'ids',
                    )
                )
            );
        } finally {

            remove_filter(
                'woocommerce_product_data_store_cpt_get_products_query',
                $observer,
                PHP_INT_MAX
            );
        }

        $limit_valid = ! empty($observed);

        foreach ($observed as $query_data) {

            if (
                $test['expected'] !==
                $query_data['woocommerce_limit'] ||

                $test['expected'] !==
                $query_data['wp_posts_per_page']
            ) {
                $limit_valid = false;
                break;
            }
        }

        $expected_count = min(7, $test['expected']);

        $expected_pages = intdiv(
            7,
            $test['expected']
        ) + (
            0 !== 7 % $test['expected'] ? 1 : 0
        );

        $verification = asr_verify_collection_response(
            $response,
            true,
            'ids',
            array_slice($expected_ids, 0, $expected_count),
            7,
            $expected_pages
        );

        $hooks_clean = $before === asr_capture_hooks();

        asr_record_result(
            'request_limit_' . $index,
            $limit_valid &&
                $verification['valid'] &&
                $hooks_clean,
            array(
                'requested_limit' => $test['requested'],
                'expected_limit' => $test['expected'],
                'observed' => $observed,
                'response_verification' => $verification,
                'hooks_clean' => $hooks_clean,
            )
        );
    }

    $invalid_argument_tests = array(

        'zero_limit' => array(
            'argument' => 'limit',
            'value' => 0,
        ),

        'negative_limit' => array(
            'argument' => 'limit',
            'value' => -1,
        ),

        'boolean_limit' => array(
            'argument' => 'limit',
            'value' => true,
        ),

        'malformed_limit' => array(
            'argument' => 'limit',
            'value' => '10abc',
        ),

        'zero_page' => array(
            'argument' => 'page',
            'value' => 0,
        ),

        'negative_page' => array(
            'argument' => 'page',
            'value' => -5,
        ),

        'unsafe_page_overflow' => array(
            'argument' => 'page',
            'value' => PHP_INT_MAX,
        ),

        'invalid_paginate_type' => array(
            'argument' => 'paginate',
            'value' => 'true',
        ),

        'invalid_return_type' => array(
            'argument' => 'return',
            'value' => 'invalid',
        ),
    );

    foreach ($invalid_argument_tests as $name => $test) {

        $query_calls = 0;

        $before = asr_capture_hooks();

        $observer = function ($query, $query_vars)
        use (&$query_calls) {

            $query_calls++;

            return $query;
        };

        add_filter(
            'woocommerce_product_data_store_cpt_get_products_query',
            $observer,
            PHP_INT_MAX,
            2
        );

        try {

            $args = array(
                'limit' => 100,
                'page' => 1,
                'paginate' => true,
                'return' => 'ids',
            );

            $args[$test['argument']] = $test['value'];

            $response = $repository->get_products($args);
        } finally {

            remove_filter(
                'woocommerce_product_data_store_cpt_get_products_query',
                $observer,
                PHP_INT_MAX
            );
        }

        $error_data = is_wp_error($response)
            ? $response->get_error_data()
            : null;

        $valid =
            is_wp_error($response) &&
            'asr_invalid_product_query_argument' ===
            $response->get_error_code() &&
            is_array($error_data) &&
            $test['argument'] ===
            ($error_data['argument'] ?? null);

        $hooks_clean = $before === asr_capture_hooks();

        asr_record_result(
            $name,
            $valid &&
                0 === $query_calls &&
                $hooks_clean,
            array(
                'response' => asr_describe_response($response),
                'query_calls' => $query_calls,
                'hooks_clean' => $hooks_clean,
            )
        );
    }

    foreach ($expected_ids as $product_id) {

        $before = asr_capture_hooks();

        $product = $repository->get_product($product_id);

        $valid =
            $product instanceof WC_Product &&
            $product_id === $product->get_id();

        $hooks_clean = $before === asr_capture_hooks();

        asr_record_result(
            'single_product_' . $product_id,
            $valid && $hooks_clean,
            array(
                'expected_id' => $product_id,

                'actual_id' => $product instanceof WC_Product
                    ? $product->get_id()
                    : null,

                'product_type' => $product instanceof WC_Product
                    ? $product->get_type()
                    : null,

                'hooks_clean' => $hooks_clean,
            )
        );
    }

    $invalid_product_ids = array(
        'zero' => 0,
        'negative' => -569,
        'malformed' => '569abc',
        'boolean' => true,
        'nonexistent' => 999999999,
    );

    foreach ($invalid_product_ids as $name => $product_id) {

        $response = $repository->get_product($product_id);

        asr_record_result(
            'invalid_single_product_' . $name,
            false === $response,
            array(
                'requested_id' => $product_id,
                'response' => asr_describe_response($response),
            )
        );
    }

    $before = asr_capture_hooks();

    $final_response = $repository->get_products(
        array(
            'status' => 'publish',
            'limit' => 100,
            'page' => 1,
            'paginate' => true,
            'return' => 'ids',
            'orderby' => 'ID',
            'order' => 'ASC',
        )
    );

    $after = asr_capture_hooks();

    $final_verification = asr_verify_collection_response(
        $final_response,
        true,
        'ids',
        $expected_ids,
        7,
        1
    );

    $hooks_clean = $before === $after;

    $final_valid =
        $final_verification['valid'] &&
        $hooks_clean;

    asr_record_result(
        'rf01_final_repository_recovery',
        $final_valid,
        array(
            'expected_ids' => $expected_ids,
            'expected_total' => 7,
            'expected_max_num_pages' => 1,
            'response' => asr_describe_response($final_response),
            'verification' => $final_verification,
            'hooks_clean' => $hooks_clean,
        )
    );

    // Always remove fixtures before reporting success.
} finally {
    $fixtures->cleanup();
}
echo wp_json_encode(
    array(
        'cleanup_verified' => true,
        'summary' => array(
            'total_tests' => count($results),
            'passed' => $passed,
            'failed' => $failed,
        ),
        'results' => $results,
    ),
    JSON_PRETTY_PRINT
);

echo PHP_EOL;

exit($failed > 0 ? 1 : 0);
