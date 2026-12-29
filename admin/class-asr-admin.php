
<?php

/**
 * Handles the AI Shopping Ready admin dashboard.
 *
 * @package AI_Shopping_Ready
 */

if (! defined('ABSPATH')) {
    exit;
}

class ASR_Admin
{
    private $dashboard_page_hook;

    private $product_repository;

    private $product_data;

    private $ai_repository;

    /**
     * Initialize admin controller dependencies.
     */
    public function __construct(
        $product_repository,
        $product_data
    ) {
        $this->product_repository = $product_repository;

        $this->product_data = $product_data;

        $this->ai_repository =
            new ASR_AI_Analysis_Repository();
    }

    /**
     * Register the plugin admin menu.
     */
    public function add_plugin_admin_menu()
    {
        $this->dashboard_page_hook = add_menu_page(
            'AI Shopping Ready',
            'AI Shopping Ready',
            'manage_options',
            'ai-shopping-ready',
            array($this, 'display_dashboard'),
            'dashicons-chart-line',
            56
        );
    }

    /**
     * Load dashboard-specific styles.
     */
    public function enqueue_styles($hook)
    {
        if ($hook !== $this->dashboard_page_hook) {
            return;
        }

        wp_enqueue_style(
            'asr-admin',
            ASR_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            ASR_VERSION
        );
    }

    /**
     * Load dashboard scripts and secure AJAX configuration.
     */
    public function enqueue_scripts($hook)
    {
        if ($hook !== $this->dashboard_page_hook) {
            return;
        }

        wp_enqueue_script(
            'asr-admin',
            ASR_PLUGIN_URL . 'assets/js/admin.js',
            array('jquery'),
            ASR_VERSION,
            true
        );

        // Do not expose AI controls to unauthorized users.
        if (! $this->can_access_ai()) {
            return;
        }

        // Provide only browser-safe configuration.
        wp_localize_script(
            'asr-admin',
            'asrAdmin',
            array(
                'ajaxUrl' => admin_url('admin-ajax.php'),

                'nonce' => wp_create_nonce(
                    ASR_AI_Ajax::NONCE_ACTION
                ),

                'actions' => array(
                    'analyze' =>
                        'asr_analyze_product',

                    'getAnalysis' =>
                        'asr_get_ai_analysis',

                    'getHistory' =>
                        'asr_get_ai_history',

                    'getStatistics' =>
                        'asr_get_ai_statistics',
                ),

                'messages' => array(
                    'analyzing' => __(
                        'Analyzing product...',
                        'ai-shopping-ready'
                    ),

                    'loading' => __(
                        'Loading analysis...',
                        'ai-shopping-ready'
                    ),

                    'requestFailed' => __(
                        'Unable to complete the request.',
                        'ai-shopping-ready'
                    ),

                    'analysisSaved' => __(
                        'AI analysis saved successfully.',
                        'ai-shopping-ready'
                    ),

                    'confirmReanalysis' => __(
                        'Run a new AI analysis for this product?',
                        'ai-shopping-ready'
                    ),
                ),
            )
        );
    }

    /**
     * Render the plugin dashboard.
     */
    public function display_dashboard()
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        // Initialize existing dashboard variables.
        $products = array();

        $total_products = 0;

        $total_pages = 0;

        // Initialize AI dashboard variables.
        $ai_statistics = array(
            'eligible_products' => null,
            'analyzed_products' => null,
            'pending_products' => null,
            'average_score' => null,
        );

        $ai_statistics_error = false;

        $ai_results_error = false;

        $latest_analyses = array();

        $can_access_ai = $this->can_access_ai();

        $woocommerce_available =
            class_exists('WooCommerce') &&
            function_exists('WC') &&
            function_exists('wc_get_product');

        // Read and sanitize dashboard filters.
        $current_page = max(
            1,
            $this->get_query_integer('paged', 1)
        );

        $search = $this->get_query_text('asr_search');

        $stock_status = $this->get_query_text(
            'asr_stock_status'
        );

        $category_id = $this->get_query_integer(
            'asr_category'
        );

        // Restrict stock status to supported values.
        $allowed_stock_statuses = array(
            '',
            'instock',
            'outofstock',
            'onbackorder',
        );

        if (
            ! in_array(
                $stock_status,
                $allowed_stock_statuses,
                true
            )
        ) {
            $stock_status = '';
        }

        $category_slugs = array();

        // Resolve the selected WooCommerce category.
        if (
            $woocommerce_available &&
            $category_id > 0
        ) {
            $category = get_term(
                $category_id,
                'product_cat'
            );

            if ($category instanceof WP_Term) {

                $category_slugs[] = $category->slug;

            } else {

                $category_id = 0;
            }
        }

        if ($woocommerce_available) {

            // Preserve existing product listing functionality.
            $result = $this->product_repository->get_products(
                array(
                    'status' => array(
                        'publish',
                        'draft',
                        'pending',
                        'private',
                    ),

                    'limit' => 10,

                    'page' => $current_page,

                    'paginate' => true,

                    's' => $search,

                    'stock_status' => $stock_status,

                    'category' => $category_slugs,
                )
            );

            if (
                ! is_wp_error($result) &&
                is_object($result)
            ) {
                $total_products = absint(
                    $result->total ?? 0
                );

                $total_pages = absint(
                    $result->max_num_pages ?? 0
                );

                foreach (
                    ($result->products ?? array())
                    as $product
                ) {
                    if (! $product instanceof WC_Product) {
                        continue;
                    }

                    $data = $this->product_data->extract(
                        $product
                    );

                    if (is_wp_error($data)) {
                        continue;
                    }

                    if (! is_array($data)) {
                        continue;
                    }

                    $product_id = $product->get_id();

                    // Retrieve the existing product thumbnail.
                    $image_url = wp_get_attachment_image_url(
                        absint($data['image_id'] ?? 0),
                        'thumbnail'
                    );

                    // Check product-specific permissions.
                    $can_edit_product = current_user_can(
                        'edit_post',
                        $product_id
                    );

                    $can_view_ai =
                        $can_access_ai &&
                        $can_edit_product;

                    // Determine whether a new AI analysis is allowed.
                    $can_analyze = false;

                    if ($can_view_ai) {

                        $can_analyze =
                            $this->is_product_ai_eligible(
                                $product
                            );
                    }

                    // Prepare product data for the dashboard view.
                    $products[] = array(
                        'id' => $product_id,

                        'name' => $data['name'] ?? '',

                        'sku' => $data['sku'] ?? '',

                        'price' => $data['price'] ?? '',

                        'stock_status' =>
                            $data['stock_status'] ?? '',

                        'image_url' =>
                            $image_url ?: '',

                        'edit_url' =>
                            get_edit_post_link(
                                $product_id,
                                'raw'
                            ),

                        'can_view_ai' => $can_view_ai,

                        'can_analyze' => $can_analyze,

                        'has_ai_analysis' => false,

                        'ai_analysis_id' => null,

                        'ai_score' => null,

                        'ai_provider' => null,

                        'ai_model' => null,

                        'ai_analyzed_at' => null,

                        'ai_status' =>
                            $can_view_ai
                                ? 'not_analyzed'
                                : 'unavailable',
                    );
                }
            }

            if ($can_access_ai) {

                // Retrieve store-wide AI statistics.
                $statistics =
                    $this->ai_repository
                        ->get_dashboard_statistics();

                if (is_wp_error($statistics)) {

                    $ai_statistics_error = true;

                } else {

                    $ai_statistics = $statistics;
                }

                // Collect product IDs accessible to the user.
                $product_ids = array();

                foreach ($products as $product_row) {

                    if ($product_row['can_view_ai']) {

                        $product_ids[] =
                            $product_row['id'];
                    }
                }

                // Retrieve latest analyses using one batch query.
                $latest =
                    $this->ai_repository
                        ->get_latest_analyses_for_products(
                            $product_ids
                        );

                if (is_wp_error($latest)) {

                    $ai_results_error = true;

                } else {

                    $latest_analyses = $latest;
                }

                // Attach AI summaries to the product rows.
                foreach ($products as &$product_row) {

                    if (! $product_row['can_view_ai']) {
                        continue;
                    }

                    if ($ai_results_error) {

                        $product_row['ai_status'] =
                            'unavailable';

                        continue;
                    }

                    $product_id = $product_row['id'];

                    if (
                        ! isset(
                            $latest_analyses[$product_id]
                        )
                    ) {
                        continue;
                    }

                    $analysis =
                        $latest_analyses[$product_id];

                    $product_row['has_ai_analysis'] = true;

                    $product_row['ai_analysis_id'] =
                        $analysis['analysis_id'];

                    $product_row['ai_score'] =
                        $analysis['score'];

                    $product_row['ai_provider'] =
                        $analysis['provider'];

                    $product_row['ai_model'] =
                        $analysis['model'];

                    $product_row['ai_analyzed_at'] =
                        $analysis['analysis_completed_at'];

                    $product_row['ai_status'] =
                        'completed';
                }

                // Release the reference after iteration.
                unset($product_row);
            }
        }

        // Preserve the existing dashboard view.
        require_once ASR_PLUGIN_DIR .
            'admin/views/admin-dashboard.php';
    }

    /**
     * Check dashboard AI access permissions.
     */
    private function can_access_ai(): bool
    {
        return
            is_user_logged_in() &&
            current_user_can('manage_options') &&
            current_user_can('manage_woocommerce');
    }

    /**
     * Determine product eligibility for new AI analysis.
     *
     * This is a UI eligibility check. The AI service must
     * independently validate the actual analysis request.
     */
    private function is_product_ai_eligible(
        WC_Product $product
    ): bool {
        $product_id = $product->get_id();

        if (
            $product_id <= 0 ||
            'publish' !== $product->get_status() ||
            $product->is_type('variation') ||
            'hidden' === $product->get_catalog_visibility()
        ) {
            return false;
        }

        $post = get_post($product_id);

        if (
            ! $post instanceof WP_Post ||
            'product' !== $post->post_type ||
            'publish' !== $post->post_status ||
            '' !== $post->post_password
        ) {
            return false;
        }

        return current_user_can(
            'edit_post',
            $product_id
        );
    }

    /**
     * Read a sanitized string from dashboard query parameters.
     */
    private function get_query_text(
        string $key
    ): string {
        if (
            ! isset($_GET[$key]) ||
            ! is_string($_GET[$key])
        ) {
            return '';
        }

        return sanitize_text_field(
            wp_unslash($_GET[$key])
        );
    }

    /**
     * Read a non-negative integer from query parameters.
     */
    private function get_query_integer(
        string $key,
        int $default = 0
    ): int {
        if (
            ! isset($_GET[$key]) ||
            ! is_string($_GET[$key])
        ) {
            return $default;
        }

        $value = wp_unslash($_GET[$key]);

        if (! preg_match('/^[0-9]+$/D', $value)) {
            return $default;
        }

        $integer = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            array(
                'options' => array(
                    'min_range' => 0,
                ),
            )
        );

        return false === $integer
            ? $default
            : $integer;
    }
}
