<?php

/**
 * Temporary ASR environment and catalogue diagnostic.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once dirname(__DIR__, 3) . '/wp-load.php';

require_once __DIR__ .
    '/modules/woocommerce-integration/class-asr-product-repository.php';

global $wpdb;

if (! function_exists('wc_get_products')) {
    exit("WooCommerce product API unavailable.\n");
}

$repository = new ASR_Product_Repository();

$environment = array(
    'wordpress_path' => ABSPATH,
    'site_url'       => get_site_url(),
    'database_name'  => DB_NAME,
    'table_prefix'   => $wpdb->prefix,
    'wordpress_version' => get_bloginfo('version'),
    'woocommerce_version' => defined('WC_VERSION')
        ? WC_VERSION
        : null,
    'php_version' => PHP_VERSION,
);

// Retrieve current published parent products.
$result = $repository->get_products(
    array(
        'limit'    => 100,
        'paginate' => true,
        'return'   => 'objects',
        'orderby'  => 'ID',
        'order'    => 'ASC',
    )
);

if (is_wp_error($result)) {
    exit(
        $result->get_error_code() . ': ' .
        $result->get_error_message()
    );
}

if (
    ! is_object($result) ||
    ! isset($result->products, $result->total) ||
    ! is_array($result->products)
) {
    exit("Invalid repository response.\n");
}

$products = array();

foreach ($result->products as $product) {

    if (! $product instanceof WC_Product) {
        continue;
    }

    $categories = array();

    foreach ($product->get_category_ids() as $category_id) {

        $term = get_term(
            $category_id,
            'product_cat'
        );

        if ($term instanceof WP_Term) {

            $categories[] = array(
                'id'   => $term->term_id,
                'name' => $term->name,
                'slug' => $term->slug,
            );
        }
    }

    $variations = array();

    if ($product->is_type('variable')) {

        foreach ($product->get_children() as $variation_id) {

            $variation = wc_get_product($variation_id);

            if (! $variation instanceof WC_Product_Variation) {
                continue;
            }

            $variations[] = array(
                'id' => $variation->get_id(),

                'sku' => $variation->get_sku('edit'),

                'status' => $variation->get_status(),

                'stock_status' =>
                    $variation->get_stock_status(),
            );
        }
    }

    $products[] = array(
        'id' => $product->get_id(),

        'name' => $product->get_name(),

        'sku' => $product->get_sku(),

        'type' => $product->get_type(),

        'status' => $product->get_status(),

        'stock_status' =>
            $product->get_stock_status(),

        'categories' => $categories,

        'variations' => $variations,
    );
}

// Verify previous regression fixture IDs.
$previous_ids = array(
    569,
    611,
    651,
    655,
    656,
    657,
    658,
);

$previous_products = array();

foreach ($previous_ids as $product_id) {

    $product = $repository->get_product($product_id);

    $previous_products[] = array(
        'id' => $product_id,

        'exists' => $product instanceof WC_Product,

        'name' => $product instanceof WC_Product
            ? $product->get_name()
            : null,

        'error_code' => is_wp_error($product)
            ? $product->get_error_code()
            : null,
    );
}

echo wp_json_encode(
    array(
        'environment' => $environment,

        'catalogue' => array(
            'total_products' => $result->total,
            'returned_products' => count($products),
            'products' => $products,
        ),

        'previous_test_products' => $previous_products,
    ),
    JSON_PRETTY_PRINT
);