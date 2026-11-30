
<?php

/**
 * Handles WooCommerce product retrieval.
 *
 * @package AI_Shopping_Ready
 */

if (! defined('ABSPATH')) {
    exit;
}

class ASR_Product_Repository
{

    /**
     * Retrieve WooCommerce products.
     *
     * @param array $args Product query arguments.
     * @return array|object|WP_Error
     */
    public function get_products($args = array())
    {

        // Check WooCommerce availability.
        if (! function_exists('wc_get_products')) {
            return new WP_Error(
                'asr_woocommerce_unavailable',
                'WooCommerce product API is not available.'
            );
        }

        // Default product query arguments.
        $defaults = array(
            'status'   => 'publish',
            'limit'    => 20,
            'page'     => 1,
            'orderby'  => 'date',
            'order'    => 'DESC',
            'paginate' => false,
        );

        // Merge custom arguments with defaults.
        $query_args = wp_parse_args($args, $defaults);

        // Validate pagination values.
        $query_args['limit'] = min(
            100,
            max(1, absint($query_args['limit']))
        );

        $query_args['page'] = max(
            1,
            absint($query_args['page'])
        );

        // Prepare product name and SKU search.
        $search_term = '';

        if (isset($query_args['s'])) {
            $search_term = sanitize_text_field($query_args['s']);
        }

        if ('' !== $search_term) {

            // Keep the existing search argument.
            $query_args['s'] = $search_term;

            // Add a custom search parameter for our repository.
            $query_args['asr_search_name_or_sku'] = $search_term;

            // Register search filters only for this query.
            add_filter(
                'woocommerce_product_data_store_cpt_get_products_query',
                array($this, 'add_search_query_parameter'),
                10,
                2
            );

            add_filter(
                'posts_search',
                array($this, 'filter_product_name_and_sku_search'),
                10,
                2
            );
        }

        // Retrieve products using WooCommerce API.
        try {

            $products = wc_get_products($query_args);
        } finally {

            // Remove temporary filters after query execution.
            remove_filter(
                'woocommerce_product_data_store_cpt_get_products_query',
                array($this, 'add_search_query_parameter'),
                10
            );

            remove_filter(
                'posts_search',
                array($this, 'filter_product_name_and_sku_search'),
                10
            );
        }
        return  $products;
    }


    /**
     * Add custom search parameter to WooCommerce product query.
     *
     * @param array $query      WordPress query arguments.
     * @param array $query_vars WooCommerce query variables.
     * @return array
     */
    public function add_search_query_parameter($query, $query_vars)
    {

        if (empty($query_vars['asr_search_name_or_sku'])) {
            return $query;
        }

        $query['asr_search_name_or_sku'] = sanitize_text_field(
            $query_vars['asr_search_name_or_sku']
        );

        return $query;
    }


    /**
     * Search products by name, description and SKU.
     *
     * @param string   $search Search SQL clause.
     * @param WP_Query $wp_query Current WordPress query.
     * @return string
     */
    public function filter_product_name_and_sku_search($search, $wp_query)
    {

        global $wpdb;

        // Get our custom search term.
        $search_term = $wp_query->get('asr_search_name_or_sku');

        if (empty($search_term)) {
            return $search;
        }

        // Prepare partial matching safely.
        $like = '%' . $wpdb->esc_like($search_term) . '%';

        // Search product name, description and SKU.
        $search = $wpdb->prepare(
            " AND (
            {$wpdb->posts}.post_title LIKE %s
            OR {$wpdb->posts}.post_excerpt LIKE %s
            OR {$wpdb->posts}.post_content LIKE %s
            OR EXISTS (
                SELECT 1
                FROM {$wpdb->postmeta} AS asr_sku_meta
                WHERE asr_sku_meta.post_id = {$wpdb->posts}.ID
                AND asr_sku_meta.meta_key = '_sku'
                AND asr_sku_meta.meta_value LIKE %s
            )
        )",
            $like,
            $like,
            $like,
            $like
        );

        return $search;
    }
    /**
     * Retrieve a single WooCommerce product.
     *
     * @param int $product_id WooCommerce product ID.
     * @return WC_Product|false|WP_Error
     */
    public function get_product($product_id)
    {

        if (! function_exists('wc_get_product')) {
            return new WP_Error(
                'asr_woocommerce_unavailable',
                'WooCommerce product API is not available.'
            );
        }

        $product_id = absint($product_id);

        if (! $product_id) {
            return false;
        }

        $product = wc_get_product($product_id);

        if (! $product instanceof WC_Product) {
            return false;
        }

        return $product;
    }
}
