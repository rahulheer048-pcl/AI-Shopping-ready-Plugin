<?php

/**
 * The core plugin class.
 *
 * @package AI_Shopping_Ready
 */

if (! defined('ABSPATH')) {
    exit;
}

class ASR_Core
{

    /**
     * Plugin loader instance.
     *
     * @var ASR_Loader
     */
    protected $loader;

    /**
     * Admin controller instance.
     *
     * @var ASR_Admin
     */
    protected $admin;

    /**
     * WooCommerce compatibility checker.
     *
     * @var ASR_WooCommerce_Compatibility
     */
    protected $woocommerce_compatibility;

    /**
     * WooCommerce integration controller.
     *
     * @var ASR_WooCommerce_Integration
     */
    protected $woocommerce_integration;

    /**
     * WooCommerce product repository.
     *
     * @var ASR_Product_Repository
     */
    protected $product_repository;

    /**
     * Product data extractor.
     *
     * @var ASR_Product_Data
     */
    protected $product_data;

    /**
     * Product validator instance.
     *
     * @var ASR_Product_Validator
     */
    private $product_validator;

    /**
     * Product completeness analyzer instance.
     *
     * @var ASR_Product_Completeness
     */
    private $product_completeness;

    /**
     * Product analysis score calculator.
     *
     * @var ASR_Product_Analysis_Score
     */
    private $product_analysis_score;

    /**
     * Centralized product analyzer instance.
     *
     * @var ASR_Product_Analyzer
     */
    private $product_analyzer;

    /**
     * Product taxonomy extractor.
     *
     * @var ASR_Product_Taxonomy
     */
    protected $product_taxonomy;
    /**
     * Product synchronize.
     *
     * @var ASR_Product_Sync
     */
    protected $product_sync;

    /**
     * AI dashboard AJAX controller.
     *
     * @var ASR_AI_Ajax
     */
    protected $ai_ajax;

    /**
     * Product testing controller.
     *
     * @var ASR_Product_Test
     */
    protected $product_test;

    /**
     * Initialize the core functionality.
     */
    public function __construct()
    {

        $this->load_dependencies();

        $this->define_admin_hooks();

        $this->define_module_hooks();
    }


    /**
     * Load required plugin classes.
     */
    private function load_dependencies()
    {

        // Core loader.
        require_once ASR_PLUGIN_DIR . 'includes/class-asr-loader.php';

        // Admin controller.
        require_once ASR_PLUGIN_DIR . 'admin/class-asr-admin.php';

        // AI dashboard AJAX controller.
        require_once ASR_PLUGIN_DIR . 'admin/class-asr-ai-ajax.php';

        // WooCommerce integration classes.
        require_once ASR_PLUGIN_DIR . 'modules/woocommerce-integration/class-asr-woocommerce-compatibility.php';

        require_once ASR_PLUGIN_DIR . 'modules/woocommerce-integration/class-asr-product-repository.php';

        require_once ASR_PLUGIN_DIR . 'modules/woocommerce-integration/class-asr-product-data.php';

        require_once ASR_PLUGIN_DIR . 'modules/woocommerce-integration/class-asr-product-taxonomy.php';

        // Product testing class.
        require_once ASR_PLUGIN_DIR . 'modules/woocommerce-integration/class-asr-product-test.php';

        require_once ASR_PLUGIN_DIR . 'modules/woocommerce-integration/class-asr-woocommerce-integration.php';

        require_once ASR_PLUGIN_DIR . 'modules/woocommerce-integration/class-asr-product-sync.php';

        require_once ASR_PLUGIN_DIR . 'modules/product-data-analysis/class-product-validator.php';

        require_once ASR_PLUGIN_DIR . 'modules/product-data-analysis/class-product-completeness.php';

        require_once ASR_PLUGIN_DIR . 'modules/product-data-analysis/class-product-analysis-score.php';

        require_once ASR_PLUGIN_DIR . 'modules/product-data-analysis/class-product-analyzer.php';


        // Initialize core objects.
        $this->loader = new ASR_Loader();


        $this->woocommerce_compatibility = new ASR_WooCommerce_Compatibility();

        $this->product_repository =
            new ASR_Product_Repository();

        $this->product_taxonomy =
            new ASR_Product_Taxonomy();

        $this->product_data =
            new ASR_Product_Data(
                $this->product_taxonomy
            );

        // Initialize product validator.
        $this->product_validator = new ASR_Product_Validator();



        // Initialize product completeness analyzer.
        $this->product_completeness = new ASR_Product_Completeness();

        // Initialize product analysis score calculator.
        $this->product_analysis_score = new ASR_Product_Analysis_Score();

        // Initialize centralized product analyzer.
        $this->product_analyzer = new ASR_Product_Analyzer(
            $this->product_validator,
            $this->product_completeness,
            $this->product_analysis_score
        );



        $this->admin = new ASR_Admin(
            $this->product_repository,
            $this->product_data
        );

        // Initialize the AI dashboard AJAX controller.
        $this->ai_ajax = new ASR_AI_Ajax(
            new ASR_AI_Analysis(),
            new ASR_AI_Analysis_Repository()
        );


        // Initialize product testing controller.
        $this->product_test = new ASR_Product_Test(
            $this->product_repository,
            $this->product_data,
            $this->product_taxonomy,
            $this->product_analyzer
        );
        $this->woocommerce_integration = new ASR_WooCommerce_Integration(
            $this->product_repository,
            $this->product_data,
            $this->product_taxonomy
        );

        $this->product_sync = new ASR_Product_Sync(
            $this->product_repository,
            $this->product_data,
            $this->product_taxonomy
        );
    }


    /**
     * Register admin functionality.
     */
    private function define_admin_hooks()
    {

        // Register plugin admin menu.
        $this->loader->add_action(
            'admin_menu',
            $this->admin,
            'add_plugin_admin_menu'
        );

        // Load admin styles.
        $this->loader->add_action(
            'admin_enqueue_scripts',
            $this->admin,
            'enqueue_styles'
        );

        // Load admin scripts.
        $this->loader->add_action(
            'admin_enqueue_scripts',
            $this->admin,
            'enqueue_scripts'
        );

        // Execute and save a new AI product analysis.
        $this->loader->add_action(
            'wp_ajax_asr_analyze_product',
            $this->ai_ajax,
            'analyze_product',
            10,
            0
        );

        // Retrieve a saved AI analysis.
        $this->loader->add_action(
            'wp_ajax_asr_get_ai_analysis',
            $this->ai_ajax,
            'get_analysis',
            10,
            0
        );

        // Retrieve paginated AI analysis history.
        $this->loader->add_action(
            'wp_ajax_asr_get_ai_history',
            $this->ai_ajax,
            'get_history',
            10,
            0
        );

        // Retrieve AI dashboard statistics.
        $this->loader->add_action(
            'wp_ajax_asr_get_ai_statistics',
            $this->ai_ajax,
            'get_statistics',
            10,
            0
        );

        // Retrieve a saved AI analysis.
        $this->loader->add_action(
            'wp_ajax_asr_get_ai_analysis',
            $this->ai_ajax,
            'get_analysis',
            10,
            0
        );
    }


    /**
     * Register project module functionality.
     */
    private function define_module_hooks()
    {

        // WooCommerce availability check.
        $this->loader->add_action(
            'plugins_loaded',
            $this->woocommerce_compatibility,
            'check_woocommerce',
            20,
            0
        );

        // WooCommerce dependency warning.
        $this->loader->add_action(
            'admin_notices',
            $this->woocommerce_compatibility,
            'display_missing_notice',
            10,
            0
        );

        // Product testing page.
        $this->loader->add_action(
            'admin_menu',
            $this->product_test,
            'register_test_page',
            10,
            0
        );

        // Initialize WooCommerce integration.
        $this->loader->add_action(
            'plugins_loaded',
            $this->woocommerce_integration,
            'init',
            25,
            0
        );

        $this->woocommerce_integration->set_product_sync(
            $this->product_sync
        );
    }


    /**
     * Execute registered hooks.
     */
    public function run()
    {

        $this->loader->run();
    }
}
