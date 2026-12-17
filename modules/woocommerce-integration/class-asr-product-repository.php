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
     * Normalize a positive integer without coercing malformed values.
     *
     * @param mixed $value Value to validate.
     * @return int|null Positive integer or null on invalid input.
     */
    private function normalize_positive_integer($value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (
            ! is_string($value) ||
            ! preg_match('/^[1-9][0-9]*$/D', $value)
        ) {
            return null;
        }

        $normalized = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            array(
                'options' => array(
                    'min_range' => 1,
                ),
            )
        );

        return false !== $normalized ? $normalized : null;
    }

    /**
     * Build a standardized invalid query argument error.
     *
     * @param string $argument Invalid argument name.
     * @return WP_Error
     */
    private function invalid_query_argument(string $argument): WP_Error
    {
        return new WP_Error(
            'asr_invalid_product_query_argument',
            sprintf(
                /* translators: %s: Product query argument name. */
                __('Invalid product query argument: %s.', 'ai-shopping-ready'),
                $argument
            ),
            array(
                'argument' => $argument,
            )
        );
    }


    /**
     * Validate and normalize product category filter values.
     *
     * @param mixed $value Category slug or collection of slugs.
     * @return array|WP_Error Normalized category slugs or error.
     */
    private function normalize_category_filter($value)
    {
        // An empty string represents no category restriction.
        if ('' === $value) {
            return array();
        }

        // Normalize a single category slug into an array.
        if (is_string($value)) {
            $value = array($value);
        }

        // Reject unsupported category input types.
        if (! is_array($value)) {
            return $this->invalid_query_argument('category');
        }

        // Limit the number of supplied category values.
        if (count($value) > 50) {
            return $this->invalid_query_argument('category');
        }

        // Require a sequential category collection.
        if (array_values($value) !== $value) {
            return $this->invalid_query_argument('category');
        }

        $categories = array();

        foreach ($value as $category) {

            // Validate the category slug type and length.
            if (
                ! is_string($category) ||
                '' === $category ||
                strlen($category) > 200
            ) {
                return $this->invalid_query_argument('category');
            }

            // Require a canonical WordPress category slug.
            if (sanitize_title($category) !== $category) {
                return $this->invalid_query_argument('category');
            }

            $categories[] = $category;
        }

        // Remove duplicates and normalize array indexes.
        return array_values(
            array_unique($categories)
        );
    }

    /**
     * Validate and normalize the product stock status filter.
     *
     * @param mixed $value Stock status filter value.
     * @return string|WP_Error Valid stock status or error.
     */
    private function normalize_stock_status_filter($value)
    {
        // Reject unsupported stock status input types.
        if (! is_string($value)) {
            return $this->invalid_query_argument(
                'stock_status'
            );
        }

        // An empty string represents no stock restriction.
        if ('' === $value) {
            return '';
        }

        // Supported WooCommerce stock statuses.
        $allowed_statuses = array(
            'instock',
            'outofstock',
            'onbackorder',
        );

        // Require a canonical WooCommerce stock status.
        if (! in_array($value, $allowed_statuses, true)) {
            return $this->invalid_query_argument(
                'stock_status'
            );
        }

        return $value;
    }


    /**
     * Validate and normalize supported product query arguments.
     *
     * @param mixed $args Product query arguments.
     * @return array|WP_Error
     */
    private function validate_query_args($args)
    {
        if (! is_array($args)) {
            return $this->invalid_query_argument('args');
        }

        $defaults = array(
            'status'   => 'publish',
            'limit'    => 20,
            'page'     => 1,
            'orderby'  => 'date',
            'order'    => 'DESC',
            'paginate' => false,
        );

        // Supported repository query arguments.
        $allowed_arguments = array(
            'status',
            'limit',
            'page',
            'orderby',
            'order',
            'paginate',
            's',
            'stock_status',
            'category',
            'return',
        );

        foreach (array_keys($args) as $argument) {
            if (! in_array($argument, $allowed_arguments, true)) {
                return $this->invalid_query_argument(
                    (string) $argument
                );
            }
        }

        $query_args = wp_parse_args($args, $defaults);

        // Validate pagination limit.
        $limit = $this->normalize_positive_integer(
            $query_args['limit']
        );

        if (null === $limit) {
            return $this->invalid_query_argument('limit');
        }

        $query_args['limit'] = min(100, $limit);

        // Validate page number.
        $page = $this->normalize_positive_integer(
            $query_args['page']
        );

        if (null === $page) {
            return $this->invalid_query_argument('page');
        }

        $query_args['page'] = $page;

        // Validate sorting direction.
        if (! is_string($query_args['order'])) {
            return $this->invalid_query_argument('order');
        }

        $query_args['order'] = strtoupper($query_args['order']);

        if (
            ! in_array(
                $query_args['order'],
                array('ASC', 'DESC'),
                true
            )
        ) {
            return $this->invalid_query_argument('order');
        }

        // Validate supported sorting fields.
        $allowed_orderby = array(
            'date',
            'modified',
            'ID',
            'name',
            'title',
            'menu_order',
            'rand',
        );

        if (
            ! in_array(
                $query_args['orderby'],
                $allowed_orderby,
                true
            )
        ) {
            return $this->invalid_query_argument('orderby');
        }

        // Validate pagination mode.
        if (! is_bool($query_args['paginate'])) {
            return $this->invalid_query_argument('paginate');
        }

        // Validate product statuses.
        $allowed_statuses = array(
            'publish',
            'draft',
            'pending',
            'private',
            'future',
        );

        $statuses = is_array($query_args['status'])
            ? $query_args['status']
            : array($query_args['status']);

        if (empty($statuses)) {
            return $this->invalid_query_argument('status');
        }

        foreach ($statuses as $status) {
            if (! in_array($status, $allowed_statuses, true)) {
                return $this->invalid_query_argument('status');
            }
        }

        // Validate search input.
        if (array_key_exists('s', $query_args)) {

            if (! is_string($query_args['s'])) {
                return $this->invalid_query_argument('s');
            }

            $search_term = sanitize_text_field(
                $query_args['s']
            );

            if (strlen($search_term) > 500) {
                return $this->invalid_query_argument('s');
            }

            if ('' === $search_term) {
                unset($query_args['s']);
            } else {
                $query_args['s'] = $search_term;
            }
        }

        // Validate and normalize the stock status filter.
if (array_key_exists('stock_status', $query_args)) {

    $stock_status = $this->normalize_stock_status_filter(
        $query_args['stock_status']
    );

    // Stop processing if stock status validation fails.
    if (is_wp_error($stock_status)) {
        return $stock_status;
    }

    // Remove the restriction when no status is supplied.
    if ('' === $stock_status) {
        unset($query_args['stock_status']);
    } else {
        $query_args['stock_status'] = $stock_status;
    }
}

        // Validate and normalize the category filter.
        if (array_key_exists('category', $query_args)) {

            $categories = $this->normalize_category_filter(
                $query_args['category']
            );

            // Stop processing if category validation fails.
            if (is_wp_error($categories)) {
                return $categories;
            }

            // Remove the restriction when no categories are supplied.
            if (empty($categories)) {
                unset($query_args['category']);
            } else {
                $query_args['category'] = $categories;
            }
        }

        // Validate the requested return format.
        if (
            array_key_exists('return', $query_args) &&
            ! in_array(
                $query_args['return'],
                array('objects', 'ids'),
                true
            )
        ) {
            return $this->invalid_query_argument('return');
        }

        return $query_args;
    }

    /**
     * Retrieve WooCommerce products with isolated search filters.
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
                __(
                    'WooCommerce product API is not available.',
                    'ai-shopping-ready'
                )
            );
        }

        // Validate and normalize query arguments.
        $query_args = $this->validate_query_args($args);

        if (is_wp_error($query_args)) {
            return $query_args;
        }

        // Retrieve the validated search term.
        $search_term = $query_args['s'] ?? '';

        // Track callbacks owned by this repository call.
        $query_callback = null;
        $search_callback = null;

        try {

            if ('' !== $search_term) {

                // Generate a unique identifier for this query.
                $query_token = wp_generate_uuid4();

                // Attach internal search parameters.
                $query_args['asr_search_name_or_sku'] =
                    $search_term;

                $query_args['asr_search_query_token'] =
                    $query_token;


                // Prevent native search from restricting SKU-only matches.
                unset($query_args['s']);

                // Transfer search parameters only for this query.
                $query_callback = function (
                    $query,
                    $query_vars
                ) use ($query_token) {

                    if (
                        ! isset(
                            $query_vars['asr_search_query_token']
                        ) ||
                        $query_token !==
                        $query_vars['asr_search_query_token']
                    ) {
                        return $query;
                    }

                    return $this->add_search_query_parameter(
                        $query,
                        $query_vars
                    );
                };

                // Apply custom search only to the owned query.
                $search_callback = function (
                    $search,
                    $wp_query
                ) use ($query_token) {

                    if (! $wp_query instanceof WP_Query) {
                        return $search;
                    }

                    if (
                        $query_token !==
                        $wp_query->get('asr_search_query_token')
                    ) {
                        return $search;
                    }

                    // Restrict the custom search to product queries.
                    $post_type = $wp_query->get('post_type');

                    if (
                        'product' !== $post_type &&
                        array('product') !== $post_type
                    ) {
                        return $search;
                    }

                    return $this->filter_product_name_and_sku_search(
                        $search,
                        $wp_query
                    );
                };

                // Register query-specific callbacks.
                add_filter(
                    'woocommerce_product_data_store_cpt_get_products_query',
                    $query_callback,
                    10,
                    2
                );

                add_filter(
                    'posts_search',
                    $search_callback,
                    10,
                    2
                );
            }

            // Retrieve products through WooCommerce.
            $products = wc_get_products($query_args);
        } catch (\Throwable $exception) {

            return new WP_Error(
                'asr_product_query_failed',
                __(
                    'Unable to retrieve WooCommerce products.',
                    'ai-shopping-ready'
                )
            );
        } finally {

            // Remove only callbacks owned by this query.
            if (null !== $query_callback) {
                remove_filter(
                    'woocommerce_product_data_store_cpt_get_products_query',
                    $query_callback,
                    10
                );
            }

            if (null !== $search_callback) {
                remove_filter(
                    'posts_search',
                    $search_callback,
                    10
                );
            }
        }

        return $products;
    }


    /**
     * Transfer internal search parameters to the WordPress query.
     *
     * @param array $query      WordPress query arguments.
     * @param array $query_vars WooCommerce query variables.
     * @return array
     */
    public function add_search_query_parameter(
        $query,
        $query_vars
    ) {
        if (
            ! is_array($query) ||
            ! is_array($query_vars)
        ) {
            return $query;
        }

        $search_term =
            $query_vars['asr_search_name_or_sku'] ?? '';

        $query_token =
            $query_vars['asr_search_query_token'] ?? '';

        // Validate internal search parameters.
        if (
            ! is_string($search_term) ||
            '' === $search_term ||
            ! is_string($query_token) ||
            '' === $query_token
        ) {
            return $query;
        }

        // Transfer the validated search term.
        $query['asr_search_name_or_sku'] =
            $search_term;

        // Transfer query ownership information.
        $query['asr_search_query_token'] =
            $query_token;


        // Ensure native text search is not applied to this query.
        unset($query['s']);

        return $query;
    }


    /**
     * Search parent products by name, own SKU and variation SKU.
     *
     * @param string   $search   Existing WordPress search SQL.
     * @param WP_Query $wp_query Current WordPress query.
     * @return string
     */
    public function filter_product_name_and_sku_search(
        $search,
        $wp_query
    ) {
        global $wpdb;

        // Validate the WordPress query object.
        if (! $wp_query instanceof WP_Query) {
            return $search;
        }

        // Retrieve internal search parameters.
        $search_term = $wp_query->get(
            'asr_search_name_or_sku'
        );

        $query_token = $wp_query->get(
            'asr_search_query_token'
        );

        // Validate internal search parameters.
        if (
            ! is_string($search_term) ||
            '' === $search_term ||
            ! is_string($query_token) ||
            '' === $query_token
        ) {
            return $search;
        }

        // Restrict custom search to parent product queries.
        $post_type = $wp_query->get('post_type');

        if (
            'product' !== $post_type &&
            array('product') !== $post_type
        ) {
            return $search;
        }

        // Escape literal LIKE wildcard characters.
        $like = '%' . $wpdb->esc_like($search_term) . '%';

        // Search product name, own SKU and published variation SKU.
        $custom_search = $wpdb->prepare(
            " AND (
            {$wpdb->posts}.post_title LIKE %s

            OR EXISTS (
                SELECT 1
                FROM {$wpdb->postmeta} AS asr_sku_meta
                WHERE asr_sku_meta.post_id =
                    {$wpdb->posts}.ID
                AND asr_sku_meta.meta_key = '_sku'
                AND asr_sku_meta.meta_value LIKE %s
            )

            OR EXISTS (
                SELECT 1
                FROM {$wpdb->posts} AS asr_variation
                INNER JOIN {$wpdb->postmeta}
                    AS asr_variation_sku
                    ON asr_variation_sku.post_id =
                        asr_variation.ID
                WHERE asr_variation.post_parent =
                    {$wpdb->posts}.ID
                AND asr_variation.post_type =
                    'product_variation'
                AND asr_variation.post_status =
                    'publish'
                AND asr_variation_sku.meta_key =
                    '_sku'
                AND asr_variation_sku.meta_value LIKE %s
            )
        )",
            $like,
            $like,
            $like
        );

        // Preserve native password restrictions for logged-out users.
        if (! is_user_logged_in()) {
            $custom_search .=
                " AND ({$wpdb->posts}.post_password = '')";
        }

        // Preserve existing search conditions.
        return $search . $custom_search;
    }


    /**
     * Retrieve and verify a single WooCommerce product.
     *
     * @param int|string $product_id WooCommerce product ID.
     * @return WC_Product|false|WP_Error
     */
    public function get_product($product_id)
    {
        // Check WooCommerce availability.
        if (! function_exists('wc_get_product')) {
            return new WP_Error(
                'asr_woocommerce_unavailable',
                __(
                    'WooCommerce product API is not available.',
                    'ai-shopping-ready'
                )
            );
        }

        // Strictly validate the supplied product ID.
        $product_id = $this->normalize_positive_integer(
            $product_id
        );

        if (null === $product_id) {
            return false;
        }

        try {

            // Retrieve the product using WooCommerce API.
            $product = wc_get_product($product_id);

            // Preserve native product-not-found behaviour.
            if (false === $product) {
                return false;
            }

            // Preserve errors returned by an integration.
            if (is_wp_error($product)) {
                return $product;
            }

            // Validate the returned product object.
            if (! $product instanceof WC_Product) {
                return new WP_Error(
                    'asr_invalid_product_response',
                    __(
                        'WooCommerce returned an invalid product response.',
                        'ai-shopping-ready'
                    ),
                    array(
                        'product_id' => $product_id,
                    )
                );
            }

            // Verify the identity of the retrieved product.
            if ($product->get_id() !== $product_id) {
                return new WP_Error(
                    'asr_product_identity_mismatch',
                    __(
                        'The retrieved product does not match the requested product.',
                        'ai-shopping-ready'
                    ),
                    array(
                        'product_id' => $product_id,
                    )
                );
            }

            return $product;
        } catch (\Throwable $exception) {

            return new WP_Error(
                'asr_product_retrieval_failed',
                __(
                    'Unable to retrieve the requested product.',
                    'ai-shopping-ready'
                ),
                array(
                    'product_id' => $product_id,
                )
            );
        }
    }
}
