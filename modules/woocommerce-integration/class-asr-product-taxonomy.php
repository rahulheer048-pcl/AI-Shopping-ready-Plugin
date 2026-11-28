
<?php
/**
 * Handles WooCommerce product categories and tags.
 *
 * @package AI_Shopping_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ASR_Product_Taxonomy {

    /**
     * Get categories assigned to a product.
     *
     * @param WC_Product $product WooCommerce product object.
     * @return array|WP_Error
     */
    public function get_product_categories( $product ) {

        if ( ! $product instanceof WC_Product ) {
            return new WP_Error(
                'asr_invalid_product',
                'Invalid WooCommerce product.'
            );
        }

        $category_ids = $product->get_category_ids();

        return $this->get_taxonomy_terms( $category_ids, 'product_cat' );
    }

    /**
     * Get tags assigned to a product.
     *
     * @param WC_Product $product WooCommerce product object.
     * @return array|WP_Error
     */
    public function get_product_tags( $product ) {

        if ( ! $product instanceof WC_Product ) {
            return new WP_Error(
                'asr_invalid_product',
                'Invalid WooCommerce product.'
            );
        }

        $tag_ids = $product->get_tag_ids();

        return $this->get_taxonomy_terms( $tag_ids, 'product_tag' );
    }

    /**
     * Retrieve and format taxonomy terms.
     *
     * @param array  $term_ids Term IDs.
     * @param string $taxonomy Taxonomy name.
     * @return array
     */
    private function get_taxonomy_terms( $term_ids, $taxonomy ) {

        $formatted_terms = array();

        foreach ( $term_ids as $term_id ) {

            $term = get_term( absint( $term_id ), $taxonomy );

            if ( ! $term || is_wp_error( $term ) ) {
                continue;
            }

            $term_link = get_term_link( $term );

            if ( is_wp_error( $term_link ) ) {
                $term_link = '';
            }

            $formatted_terms[] = array(
                'id'          => (int) $term->term_id,
                'name'        => $term->name,
                'slug'        => $term->slug,
                'description' => $term->description,
                'parent_id'   => (int) $term->parent,
                'url'         => $term_link,
            );
        }

        return $formatted_terms;
    }
}
