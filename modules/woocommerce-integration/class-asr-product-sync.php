
<?php

/**
 * Handles WooCommerce product synchronization operations.
 *
 * @package AI_Shopping_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ASR_Product_Sync {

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
     * @param ASR_Product_Repository $repository       Product repository.
     * @param ASR_Product_Data       $product_data     Product data extractor.
     * @param ASR_Product_Taxonomy   $product_taxonomy Product taxonomy.
     */
    public function __construct(
        $repository,
        $product_data,
        $product_taxonomy
    ) {

        $this->product_repository = $repository;

        $this->product_data = $product_data;

        $this->product_taxonomy = $product_taxonomy;
    }


    /**
     * Handle newly created products.
     *
     * @param int $product_id Product ID.
     */
    public function handle_product_created( $product_id ) {

        $this->sync_product( $product_id, 'created' );
    }


    /**
     * Handle updated products.
     *
     * @param int $product_id Product ID.
     */
    public function handle_product_updated( $product_id ) {

        $this->sync_product( $product_id, 'updated' );
    }


    /**
     * Handle deleted products.
     *
     * @param int $product_id Product ID.
     */
    public function handle_product_deleted( $product_id ) {

        $product_id = absint( $product_id );

        if ( ! $product_id ) {
            return;
        }

        /**
         * Fires when a WooCommerce product is deleted.
         *
         * @param int $product_id Deleted product ID.
         */
        do_action(
            'asr_product_deleted',
            $product_id
        );
    }


    /**
     * Retrieve and process product information.
     *
     * @param int    $product_id Product ID.
     * @param string $event      Synchronization event.
     * @return array|WP_Error
     */
    public function sync_product( $product_id, $event = 'updated' ) {

        $product_id = absint( $product_id );

        if ( ! $product_id ) {

            return new WP_Error(
                'asr_invalid_product_id',
                'Invalid product ID.'
            );
        }

        // Step 1: Retrieve WooCommerce product.
        $product = $this->product_repository->get_product(
            $product_id
        );

        if ( is_wp_error( $product ) ) {
            return $product;
        }

        if ( ! $product ) {

            return new WP_Error(
                'asr_product_not_found',
                'Product not found.'
            );
        }

        // Step 2: Extract product data.
        $product_data = $this->product_data->extract( $product );

        if ( is_wp_error( $product_data ) ) {
            return $product_data;
        }

        // Step 3: Extract product categories.
        $categories = $this->product_taxonomy->get_product_categories(
            $product
        );

        if ( is_wp_error( $categories ) ) {
            return $categories;
        }

        // Step 4: Extract product tags.
        $tags = $this->product_taxonomy->get_product_tags(
            $product
        );

        if ( is_wp_error( $tags ) ) {
            return $tags;
        }

        // Step 5: Prepare synchronized information.
        $sync_data = array(
            'product'    => $product_data,
            'categories' => $categories,
            'tags'       => $tags,
            'event'      => sanitize_key( $event ),
            'synced_at'  => current_time( 'mysql' ),
        );

        /**
         * Fires after product information has been prepared.
         *
         * @param int   $product_id Product ID.
         * @param array $sync_data  Prepared product information.
         */
        do_action(
            'asr_product_synced',
            $product_id,
            $sync_data
        );

        return $sync_data;
    }
}
