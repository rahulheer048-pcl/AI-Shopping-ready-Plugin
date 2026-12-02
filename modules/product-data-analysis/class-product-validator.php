
<?php

/**
 * Validates standardized WooCommerce product data.
 *
 * @package AI_Shopping_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ASR_Product_Validator {

    /**
     * Validate standardized product data.
     *
     * @param array $product_data Standardized product data.
     * @return array|WP_Error Validation result or error.
     */
    public function validate( $product_data ) {

        // Ensure input is a valid array.
        if ( ! is_array( $product_data ) || empty( $product_data ) ) {

            return new WP_Error(
                'asr_invalid_product_data',
                __( 'Invalid or empty product data.', 'ai-shopping-ready' )
            );

        }

        $errors         = array();
        $warnings       = array();
        $checked_fields = array();

        /*
         * 1. Validate product ID.
         */
        $checked_fields[] = 'id';

        if (
            ! isset( $product_data['id'] ) ||
            absint( $product_data['id'] ) <= 0
        ) {

            $errors[] = $this->create_issue(
                'invalid_product_id',
                'id',
                'error',
                'Product ID is missing or invalid.',
                'Provide a valid WooCommerce product ID.'
            );

        }

        /*
         * 2. Validate product name.
         */
        $checked_fields[] = 'name';

        if (
            ! isset( $product_data['name'] ) ||
            '' === trim( (string) $product_data['name'] )
        ) {

            $errors[] = $this->create_issue(
                'missing_product_name',
                'name',
                'error',
                'Product name is missing.',
                'Add a meaningful product name.'
            );

        }

        /*
         * 3. Validate SKU.
         */
        $checked_fields[] = 'sku';

        if (
            ! isset( $product_data['sku'] ) ||
            '' === trim( (string) $product_data['sku'] )
        ) {

            $warnings[] = $this->create_issue(
                'missing_product_sku',
                'sku',
                'warning',
                'Product SKU is missing.',
                'Add a unique SKU to identify the product.'
            );

        }

        /*
         * 4. Validate product price.
         */
        $checked_fields[] = 'price';

        $product_type = isset( $product_data['type'] )
            ? $product_data['type']
            : '';

        $price = isset( $product_data['price'] )
            ? $product_data['price']
            : '';

        if ( '' === $price || null === $price ) {

            if ( ! in_array( $product_type, array( 'variable', 'grouped' ), true ) ) {

                $warnings[] = $this->create_issue(
                    'missing_product_price',
                    'price',
                    'warning',
                    'Product price is missing.',
                    'Add a valid product price.'
                );

            }

        } elseif ( ! is_numeric( $price ) || (float) $price < 0 ) {

            $errors[] = $this->create_issue(
                'invalid_product_price',
                'price',
                'error',
                'Product price is invalid.',
                'Provide a valid non-negative product price.'
            );

        }

        /*
         * 5. Validate stock status.
         */
        $checked_fields[] = 'stock_status';

        $valid_stock_statuses = array(
            'instock',
            'outofstock',
            'onbackorder',
        );

        $stock_status = isset( $product_data['stock_status'] )
            ? $product_data['stock_status']
            : '';

        if ( ! in_array( $stock_status, $valid_stock_statuses, true ) ) {

            $errors[] = $this->create_issue(
                'invalid_stock_status',
                'stock_status',
                'error',
                'Product stock status is missing or invalid.',
                'Set a valid WooCommerce stock status.'
            );

        }

        /*
         * 6. Validate product permalink.
         */
        $checked_fields[] = 'permalink';

        $permalink = isset( $product_data['permalink'] )
            ? $product_data['permalink']
            : '';

        $parsed_url = is_string( $permalink ) && '' !== $permalink
            ? wp_parse_url( $permalink )
            : false;

        if (
            false === $parsed_url ||
            empty( $parsed_url['host'] ) ||
            ! in_array(
                isset( $parsed_url['scheme'] ) ? strtolower( $parsed_url['scheme'] ) : '',
                array( 'http', 'https' ),
                true
            )
        ) {

            $warnings[] = $this->create_issue(
                'invalid_product_permalink',
                'permalink',
                'warning',
                'Product permalink is missing or invalid.',
                'Ensure the product has a valid public URL.'
            );

        }

        /*
         * 7. Validate product image.
         */
        $checked_fields[] = 'image_id';

        $image_id = isset( $product_data['image_id'] )
            ? absint( $product_data['image_id'] )
            : 0;

        if ( $image_id <= 0 ) {

            $warnings[] = $this->create_issue(
                'missing_product_image',
                'image_id',
                'warning',
                'Product image is missing.',
                'Upload a representative product image.'
            );

        }

        /*
         * 8. Validate product description.
         */
        $checked_fields[] = 'description';

        $description = isset( $product_data['description'] )
            ? trim( wp_strip_all_tags( $product_data['description'] ) )
            : '';

        if ( '' === $description ) {

            $warnings[] = $this->create_issue(
                'missing_product_description',
                'description',
                'warning',
                'Product description is missing.',
                'Add a detailed product description.'
            );

        }

        /*
         * Prepare validation result.
         */
        return array(
            'is_valid'       => empty( $errors ),
            'errors'         => $errors,
            'warnings'       => $warnings,
            'checked_fields' => $checked_fields,
        );

    }

    /**
     * Create a standardized issue record.
     *
     * @param string $code           Issue code.
     * @param string $field_name     Product field name.
     * @param string $severity       Issue severity.
     * @param string $message        Issue description.
     * @param string $recommendation Suggested correction.
     * @return array
     */
    private function create_issue(
        $code,
        $field_name,
        $severity,
        $message,
        $recommendation
    ) {

        return array(
            'issue_code'    => $code,
            'field_name'    => $field_name,
            'severity'      => $severity,
            'message'       => $message,
            'recommendation' => $recommendation,
        );

    }

}
