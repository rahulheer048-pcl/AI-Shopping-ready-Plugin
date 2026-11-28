
<?php

/**
 * Temporary WooCommerce product testing tool.
 *
 * @package AI_Shopping_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ASR_Product_Test {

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
     * Constructor.
     *
     * @param ASR_Product_Repository $repository      Product repository.
     * @param ASR_Product_Data       $product_data    Product data extractor.
     * @param ASR_Product_Taxonomy   $product_taxonomy Product taxonomy extractor.
     */
    public function __construct( $repository, $product_data, $product_taxonomy ) {

        $this->product_repository = $repository;

        $this->product_data = $product_data;

        $this->product_taxonomy = $product_taxonomy;
    }


    /**
     * Register temporary testing page.
     */
    public function register_test_page() {

        add_management_page(
            'ASR Product Testing',
            'ASR Product Testing',
            'manage_options',
            'asr-product-testing',
            array( $this, 'display_test_page' )
        );
    }


    /**
     * Display testing page and process test.
     */
    public function display_test_page() {

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $test_result = null;
        $error = null;

        if ( isset( $_POST['asr_test_product'] ) ) {

            check_admin_referer(
                'asr_test_product_action',
                'asr_test_product_nonce'
            );

            $product_id = isset( $_POST['product_id'] )
                ? absint( wp_unslash( $_POST['product_id'] ) )
                : 0;

            if ( ! $product_id ) {

                $error = 'Please enter a valid product ID.';

            } else {

                // Step 1: Retrieve product.
                $product = $this->product_repository->get_product(
                    $product_id
                );

                if ( is_wp_error( $product ) ) {

                    $error = $product->get_error_message();

                } elseif ( ! $product ) {

                    $error = 'Product not found.';

                } else {

                    // Step 2: Extract product information.
                    $product_data = $this->product_data->extract( $product );

                    if ( is_wp_error( $product_data ) ) {

                        $error = $product_data->get_error_message();

                    } else {

                        // Step 3: Extract product categories.
                        $categories = $this->product_taxonomy->get_product_categories(
                            $product
                        );

                        // Step 4: Extract product tags.
                        $tags = $this->product_taxonomy->get_product_tags(
                            $product
                        );

                        if ( is_wp_error( $categories ) ) {

                            $error = $categories->get_error_message();

                        } elseif ( is_wp_error( $tags ) ) {

                            $error = $tags->get_error_message();

                        } else {

                            // Step 5: Prepare final testing result.
                            $test_result = array(
                                'product'    => $product_data,
                                'categories' => $categories,
                                'tags'       => $tags,
                            );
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
                Product Repository, Product Data and Product Taxonomy classes.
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
                    required
                />

                <input
                    type="submit"
                    name="asr_test_product"
                    class="button button-primary"
                    value="Test Product"
                />

            </form>

            <?php if ( $error ) : ?>

                <div class="notice notice-error">
                    <p>
                        <?php echo esc_html( $error ); ?>
                    </p>
                </div>

            <?php endif; ?>

            <?php if ( $test_result ) : ?>

                <h2>Product Data Retrieved Successfully</h2>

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
