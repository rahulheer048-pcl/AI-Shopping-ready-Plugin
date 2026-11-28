
<?php
/**
 * Handles the main WooCommerce integration.
 *
 * @package AI_Shopping_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ASR_WooCommerce_Integration {

    private $product_repository;
    private $product_data;
    private $product_taxonomy;
    private $product_sync;

    public function __construct(
        $product_repository,
        $product_data,
        $product_taxonomy
    ) {
        $this->product_repository = $product_repository;
        $this->product_data       = $product_data;
        $this->product_taxonomy   = $product_taxonomy;
    }

    /**
     * Connect the product synchronization module.
     */
    public function set_product_sync( $product_sync ) {
        $this->product_sync = $product_sync;
    }

    /**
     * Initialize WooCommerce integration.
     */
    public function init() {

        if ( ! $this->is_woocommerce_active() ) {
            return;
        }

        if ( ! $this->product_sync ) {
            return;
        }

        // Product creation event.
        add_action(
            'woocommerce_new_product',
            array( $this->product_sync, 'handle_product_created' ),
            10,
            1
        );

        // Product update event.
        add_action(
            'woocommerce_update_product',
            array( $this->product_sync, 'handle_product_updated' ),
            10,
            1
        );

        // Product deletion event.
        add_action(
            'before_delete_post',
            array( $this, 'handle_before_product_delete' ),
            10,
            2
        );

        do_action( 'asr_woocommerce_integration_ready' );
    }

    /**
     * Check WooCommerce availability.
     */
    private function is_woocommerce_active() {
        return class_exists( 'WooCommerce' )
            && function_exists( 'WC' );
    }

    /**
     * Handle product deletion before WordPress deletes it.
     *
     * @param int     $post_id Product post ID.
     * @param WP_Post $post    WordPress post object.
     */
    public function handle_before_product_delete( $post_id, $post ) {

        if ( ! $post || 'product' !== $post->post_type ) {
            return;
        }

        $this->product_sync->handle_product_deleted( $post_id );
    }

    /**
     * Retrieve complete product information.
     *
     * @param int $product_id Product ID.
     * @return array|WP_Error
     */
    public function get_product_information( $product_id ) {

        if ( ! $this->is_woocommerce_active() ) {
            return new WP_Error(
                'asr_woocommerce_inactive',
                'WooCommerce is not active.'
            );
        }

        $product = $this->product_repository->get_product(
            absint( $product_id )
        );

        if ( is_wp_error( $product ) ) {
            return $product;
        }

        if ( ! $product ) {
            return new WP_Error(
                'asr_product_not_found',
                'WooCommerce product not found.'
            );
        }

        $product_data = $this->product_data->extract( $product );

        if ( is_wp_error( $product_data ) ) {
            return $product_data;
        }

        $categories = $this->product_taxonomy->get_product_categories( $product );

        if ( is_wp_error( $categories ) ) {
            return $categories;
        }

        $tags = $this->product_taxonomy->get_product_tags( $product );

        if ( is_wp_error( $tags ) ) {
            return $tags;
        }

        return array(
            'product'    => $product_data,
            'categories' => $categories,
            'tags'       => $tags,
        );
    }
}
