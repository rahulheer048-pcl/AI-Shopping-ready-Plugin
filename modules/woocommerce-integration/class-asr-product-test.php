<?php

/**
 * Temporary WooCommerce product testing tool.
 *
 * @package AI_Shopping_Ready
 */

if (! defined('ABSPATH')) {
    exit;
}

class ASR_Product_Test
{

    /**
     * Product repository instance.
     *
     * @var ASR_Product_Repository
     */
    private $product_repository;

    /**
     * Product data extractor instance.
     *
     * @var ASR_Product_Data
     */
    private $product_data;

    /**
     * Product taxonomy extractor instance.
     *
     * @var ASR_Product_Taxonomy
     */
    private $product_taxonomy;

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
     * Product analysis score calculator instance.
     *
     * @var ASR_Product_Analysis_Score
     */
    private $product_analysis_score;

    /**
     * Constructor.
     *
     * @param ASR_Product_Repository      $repository             Product repository.
     * @param ASR_Product_Data            $product_data           Product data extractor.
     * @param ASR_Product_Taxonomy        $product_taxonomy       Product taxonomy extractor.
     * @param ASR_Product_Validator       $product_validator      Product validator.
     * @param ASR_Product_Completeness    $product_completeness   Product completeness analyzer.
     * @param ASR_Product_Analysis_Score  $product_analysis_score Product score calculator.
     */
    public function __construct(
        $repository,
        $product_data,
        $product_taxonomy,
        $product_validator,
        $product_completeness,
        $product_analysis_score
    ) {

        $this->product_repository = $repository;
        $this->product_data = $product_data;
        $this->product_taxonomy = $product_taxonomy;
        $this->product_validator = $product_validator;
        $this->product_completeness = $product_completeness;
        $this->product_analysis_score = $product_analysis_score;
    }

    /**
     * Register temporary testing page.
     */
    public function register_test_page()
    {

        add_management_page(
            'ASR Product Testing',
            'ASR Product Testing',
            'manage_options',
            'asr-product-testing',
            array($this, 'display_test_page')
        );
    }

    /**
     * Display testing page and process test.
     */
    public function display_test_page()
    {

        if (! current_user_can('manage_options')) {
            return;
        }

        $test_result = null;
        $error = null;

        if (isset($_POST['asr_test_product'])) {

            check_admin_referer(
                'asr_test_product_action',
                'asr_test_product_nonce'
            );

            $product_id = isset($_POST['product_id'])
                ? absint(wp_unslash($_POST['product_id']))
                : 0;

            if (! $product_id) {

                $error = 'Please enter a valid product ID.';
            } else {

                // Step 1: Retrieve product.
                $product = $this->product_repository->get_product(
                    $product_id
                );

                if (is_wp_error($product)) {

                    $error = $product->get_error_message();
                } elseif (! $product) {

                    $error = 'Product not found.';
                } else {

                    // Step 2: Extract product information.
                    $product_data = $this->product_data->extract($product);

                    if (is_wp_error($product_data)) {

                        $error = $product_data->get_error_message();
                    } else {

                        // Step 2.1: Validate extracted product information.
                        $validation_result = $this->product_validator->validate(
                            $product_data
                        );

                        if (is_wp_error($validation_result)) {

                            $error = $validation_result->get_error_message();
                        } else {

                            // Step 3: Extract product categories.
                            $categories = $this->product_taxonomy->get_product_categories(
                                $product
                            );

                            // Step 4: Extract product tags.
                            $tags = $this->product_taxonomy->get_product_tags(
                                $product
                            );

                            if (is_wp_error($categories)) {

                                $error = $categories->get_error_message();
                            } elseif (is_wp_error($tags)) {

                                $error = $tags->get_error_message();
                            } else {

                                // Step 5: Run product completeness analysis.
                                $completeness_result = $this->product_completeness->analyze(
                                    $product_data
                                );

                                // Handle completeness analysis errors.
                                if (is_wp_error($completeness_result)) {

                                    $error = $completeness_result->get_error_message();
                                } else {

                                    // Step 6: Calculate product analysis score.
                                    $score_result = $this->product_analysis_score->calculate(
                                        $product_data
                                    );

                                    // Handle product scoring errors.
                                    if (is_wp_error($score_result)) {

                                        $error = $score_result->get_error_message();
                                    } else {

                                        // Step 7: Prepare final testing result.
                                        $test_result = array(
                                            'product'      => $product_data,
                                            'categories'   => $categories,
                                            'tags'         => $tags,
                                            'validation'   => $validation_result,
                                            'completeness' => $completeness_result,
                                            'scoring'      => $score_result,
                                        );
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }

?>

        <div class="wrap">

            <h1>AI Shopping Ready - Product Testing</h1>

            <p>
                Enter a WooCommerce product ID to test
                Product Repository, Product Data, Product Taxonomy,
                Product Validator, Product Completeness
                and Product Analysis Score classes.
            </p>

            <form method="post">

                <?php
                wp_nonce_field(
                    'asr_test_product_action',
                    'asr_test_product_nonce'
                );
                ?>

                <p>
                    <label for="product_id">
                        <strong>WooCommerce Product ID:</strong>
                    </label>
                </p>

                <input
                    type="number"
                    name="product_id"
                    id="product_id"
                    min="1"
                    required />

                <input
                    type="submit"
                    name="asr_test_product"
                    class="button button-primary"
                    value="Test Product" />

            </form>

            <?php if ($error) : ?>

                <div class="notice notice-error">
                    <p>
                        <?php echo esc_html($error); ?>
                    </p>
                </div>

            <?php endif; ?>

            <?php if ($test_result) : ?>

                <h2>Product Testing Completed Successfully</h2>

                <pre><?php
                        echo esc_html(
                            wp_json_encode(
                                $test_result,
                                JSON_PRETTY_PRINT
                            )
                        );
                        ?></pre>

            <?php endif; ?>

        </div>

<?php
    }
}
