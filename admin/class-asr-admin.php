
<?php

/**
 * Handles all admin-related functionality.
 *
 * @package AI_Shopping_Ready
 */

if (! defined('ABSPATH')) {
    exit;
}

class ASR_Admin
{

    private $dashboard_page_hook;

    /**
     * Product repository.
     *
     * @var ASR_Product_Repository
     */
    private $product_repository;

    /**
     * Product data extractor.
     *
     * @var ASR_Product_Data
     */
    private $product_data;

    /**
     * Constructor.
     */
    public function __construct($product_repository, $product_data)
    {
        $this->product_repository = $product_repository;
        $this->product_data       = $product_data;
    }

    /**
     * Register the admin menu.
     */
    public function add_plugin_admin_menu()
    {

        $this->dashboard_page_hook = add_menu_page(
            __('AI Shopping Ready', 'ai-shopping-ready'),
            __('AI Shopping Ready', 'ai-shopping-ready'),
            'manage_options',
            'ai-shopping-ready',
            array($this, 'display_dashboard'),
            'dashicons-chart-line',
            56
        );
    }

    /**
     * Load admin CSS.
     */
    public function enqueue_styles($hook_suffix)
    {

        if ($this->dashboard_page_hook !== $hook_suffix) {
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
     * Load admin JavaScript.
     */
    public function enqueue_scripts($hook_suffix)
    {

        if ($this->dashboard_page_hook !== $hook_suffix) {
            return;
        }

        wp_enqueue_script(
            'asr-admin',
            ASR_PLUGIN_URL . 'assets/js/admin.js',
            array('jquery'),
            ASR_VERSION,
            true
        );
    }

    /**
     * Display the plugin dashboard.
     */
    public function display_dashboard()
    {

        if (! current_user_can('manage_options')) {
            return;
        }

        $products       = array();
        $total_products = 0;
        $current_page  = isset($_GET['paged'])
            ? max(1, absint(wp_unslash($_GET['paged'])))
            : 1;
        // Get product search keyword.
        $search_query = isset($_GET['asr_search'])
            ? sanitize_text_field(wp_unslash($_GET['asr_search']))
            : '';

        // Get stock status filter.
        $stock_status = isset($_GET['asr_stock_status'])
            ? sanitize_text_field(wp_unslash($_GET['asr_stock_status']))
            : '';

        // Get product category filter.
        $category_id = isset($_GET['asr_category'])
            ? absint($_GET['asr_category'])
            : 0;
        $total_pages   = 0;

        // Prepare category filter.
        $category_slugs = array();

        if ($category_id > 0) {
            $category = get_term($category_id, 'product_cat');

            if ($category && ! is_wp_error($category)) {
                $category_slugs[] = $category->slug;
            }
        }

        if (class_exists('WooCommerce') && function_exists('WC')) {

            $result = $this->product_repository->get_products(
                array(
                    'status'       => array('publish', 'draft', 'pending', 'private'),
                    'limit'        => 10,
                    'page'         => $current_page,
                    'paginate'     => true,
                    's'            => $search_query,
                    'stock_status' => $stock_status ? $stock_status : '',
                    'category'     => $category_slugs,
                )
            );

            if (! is_wp_error($result) && is_object($result)) {

                $total_products = isset($result->total)
                    ? absint($result->total)
                    : 0;

                $total_pages = isset($result->max_num_pages)
                    ? absint($result->max_num_pages)
                    : 0;

                if (! empty($result->products)) {

                    foreach ($result->products as $product) {

                        $data = $this->product_data->extract($product);

                        if (is_wp_error($data)) {
                            continue;
                        }

                        $image_url = wp_get_attachment_image_url(
                            $data['image_id'],
                            'thumbnail'
                        );

                        $products[] = array(
                            'id'           => $data['id'],
                            'name'         => $data['name'],
                            'sku'          => $data['sku'],
                            'price'        => $data['price'],
                            'stock_status' => $data['stock_status'],
                            'image_url'    => $image_url ? $image_url : '',
                            'edit_url'     => get_edit_post_link($data['id'], 'raw'),
                        );
                    }
                }
            }
        }

        require_once ASR_PLUGIN_DIR . 'admin/views/admin-dashboard.php';
    }
}
