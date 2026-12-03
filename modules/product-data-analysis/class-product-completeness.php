
<?php

/**
 * Analyzes WooCommerce product data completeness.
 *
 * @package AI_Shopping_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ASR_Product_Completeness {

    /**
     * Analyze product data completeness.
     *
     * @param array $product_data Standardized product data.
     * @return array|WP_Error Completeness analysis result.
     */
    public function analyze( $product_data ) {

        // Validate input data.
        if ( ! is_array( $product_data ) || empty( $product_data ) ) {
            return new WP_Error(
                'asr_invalid_product_data',
                'Invalid product data provided for completeness analysis.'
            );
        }

        // Define fields to analyze.
        $fields = array(
            'name' => array(
                'label' => 'Product Name',
                'type'  => 'text',
            ),
            'sku' => array(
                'label' => 'Product SKU',
                'type'  => 'text',
            ),
            'description' => array(
                'label' => 'Product Description',
                'type'  => 'text',
            ),
            'short_description' => array(
                'label' => 'Short Description',
                'type'  => 'text',
            ),
            'price' => array(
                'label' => 'Product Price',
                'type'  => 'price',
            ),
            'image_id' => array(
                'label' => 'Product Image',
                'type'  => 'image',
            ),
            'category_ids' => array(
                'label' => 'Product Categories',
                'type'  => 'array',
            ),
            'tag_ids' => array(
                'label' => 'Product Tags',
                'type'  => 'array',
            ),
        );

        // Initialize analysis results.
        $completed_fields = array();
        $missing_fields   = array();

        // Analyze each field.
        foreach ( $fields as $field_name => $field_config ) {

            $value = isset( $product_data[ $field_name ] )
                ? $product_data[ $field_name ]
                : null;

            $is_complete = $this->is_field_complete(
                $value,
                $field_config['type']
            );

            if ( $is_complete ) {

                $completed_fields[] = $field_name;

            } else {

                $missing_fields[] = array(
                    'field_name' => $field_name,
                    'label'      => $field_config['label'],
                    'message'    => $field_config['label'] . ' is missing or incomplete.',
                );
            }
        }

        // Calculate completeness statistics.
        $total_fields    = count( $fields );
        $completed_count = count( $completed_fields );
        $missing_count   = count( $missing_fields );

        $completeness_percentage = 0;

        if ( $total_fields > 0 ) {
            $completeness_percentage = round(
                ( $completed_count / $total_fields ) * 100,
                2
            );
        }

        // Return completeness analysis.
        return array(
            'total_fields'            => $total_fields,
            'completed_fields_count'  => $completed_count,
            'missing_fields_count'    => $missing_count,
            'completeness_percentage' => $completeness_percentage,
            'completed_fields'        => $completed_fields,
            'missing_fields'          => $missing_fields,
        );
    }

    /**
     * Check whether an individual field is complete.
     *
     * @param mixed  $value Field value.
     * @param string $type  Field data type.
     * @return bool
     */
    private function is_field_complete( $value, $type ) {

        // Missing or null values are incomplete.
        if ( null === $value ) {
            return false;
        }

        switch ( $type ) {

            case 'text':

                return is_scalar( $value )
                    && '' !== trim( (string) $value );

            case 'price':

                return is_numeric( $value )
                    && (float) $value >= 0;

            case 'image':

                return is_numeric( $value )
                    && absint( $value ) > 0;

            case 'array':

                return is_array( $value )
                    && ! empty( $value );

            default:

                return false;
        }
    }
}
