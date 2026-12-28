<?php

/**
 * Maps standardized WooCommerce product data
 * to the Central AI Server product contract.
 *
 * @package AI_Shopping_Ready
 */

// Prevent direct file access.
if (!defined('ABSPATH')) {
    exit;
}

class ASR_Product_Mapper
{
    /**
     * Supported source product data contract.
     */
    private const SUPPORTED_CONTRACT_VERSION = '1.0.0';

    /**
     * Maximum allowed Central API request size.
     */
    private const MAX_REQUEST_BYTES = 65536;

    /**
     * Map extracted product data to the Central API format.
     *
     * @param mixed $product_data Extracted product information.
     * @return array|WP_Error
     */
    public function map($product_data)
    {
        // Preserve errors returned by the extraction module.
        if (is_wp_error($product_data)) {
            return $product_data;
        }

        // Validate the source product data.
        $validation = $this->validate_product_data($product_data);

        if (is_wp_error($validation)) {
            return $validation;
        }

        // Extract category names from the existing taxonomy data.
        $categories = $this->map_taxonomy_names(
            $product_data,
            'categories',
            'category_summary'
        );

        if (is_wp_error($categories)) {
            return $categories;
        }

        // Extract tag names from the existing taxonomy data.
        $tags = $this->map_taxonomy_names(
            $product_data,
            'tags',
            'tag_summary'
        );

        if (is_wp_error($tags)) {
            return $tags;
        }

        // Simplify the existing normalized attributes.
        $attributes = $this->map_attributes($product_data);

        if (is_wp_error($attributes)) {
            return $attributes;
        }

        // Build the supported Central API product structure.
        $mapped_data = [

            // Product identification.
            'id' => $product_data['id'],

            'name' => $product_data['name'],

            'slug' => $product_data['slug'] ?? null,

            'sku' => $product_data['sku'] ?? null,

            'type' => $product_data['type'] ?? null,

            'status' => $product_data['status'] ?? null,

            // Product content.
            'description' =>
                $product_data['description'] ?? null,

            'short_description' =>
                $product_data['short_description'] ?? null,

            'permalink' =>
                $product_data['permalink'] ?? null,

            // Product pricing.
            'price' =>
                $product_data['price'] ?? null,

            'regular_price' =>
                $product_data['regular_price'] ?? null,

            'sale_price' =>
                $product_data['sale_price'] ?? null,

            'currency' =>
                $product_data['currency'] ?? null,

            // Product inventory.
            'stock_status' =>
                $product_data['stock_status'] ?? null,

            // Product image references.
            'image_id' =>
                $product_data['image_id'] ?? null,

            'gallery_image_ids' =>
                $product_data['gallery_image_ids'] ?? null,

            // Product taxonomy.
            'category_ids' =>
                $product_data['category_ids'] ?? null,

            'categories' => $categories,

            'tag_ids' =>
                $product_data['tag_ids'] ?? null,

            'tags' => $tags,

            // Product specifications.
            'attributes' => $attributes,

            'dimensions' =>
                $this->map_dimensions($product_data),

            'weight' =>
                $this->map_weight($product_data),
        ];

        // Encode the complete API request for size validation.
        $json = wp_json_encode([
            'product' => $mapped_data,
        ]);

        if ($json === false) {
            return new WP_Error(
                'asr_mapper_json_encoding_failed',
                'Unable to encode the mapped product data.'
            );
        }

        // Reject oversized payloads before HTTP communication.
        if (strlen($json) > self::MAX_REQUEST_BYTES) {
            return new WP_Error(
                'asr_mapper_payload_too_large',
                'Mapped product data exceeds the API request limit.'
            );
        }

        // Return only supported Central API fields.
        return $mapped_data;
    }

    /**
     * Validate the standardized source product data.
     *
     * @param mixed $product_data Extracted product information.
     * @return true|WP_Error
     */
    private function validate_product_data($product_data)
    {
        // Require a non-empty product array.
        if (!is_array($product_data) || empty($product_data)) {
            return new WP_Error(
                'asr_mapper_invalid_product_data',
                'A valid extracted product array is required.'
            );
        }

        // Verify the source data contract version.
        if (
            ($product_data['data_contract_version'] ?? null)
            !== self::SUPPORTED_CONTRACT_VERSION
        ) {
            return new WP_Error(
                'asr_mapper_unsupported_contract',
                'The product data contract version is unsupported.'
            );
        }

        // Validate the product identifier without coercion.
        if (
            !isset($product_data['id']) ||
            !is_int($product_data['id']) ||
            $product_data['id'] <= 0
        ) {
            return new WP_Error(
                'asr_mapper_invalid_product_id',
                'A valid product ID is required.'
            );
        }

        // Validate the required product name.
        if (
            !isset($product_data['name']) ||
            !is_string($product_data['name']) ||
            trim($product_data['name']) === ''
        ) {
            return new WP_Error(
                'asr_mapper_invalid_product_name',
                'A valid product name is required.'
            );
        }

        // Restrict the initial AI integration to published products.
        if (($product_data['status'] ?? null) !== 'publish') {
            return new WP_Error(
                'asr_mapper_unsupported_product_status',
                'Only published products are supported for AI analysis.'
            );
        }

        // Individual variations require a separate AI data contract.
        if (($product_data['type'] ?? null) === 'variation') {
            return new WP_Error(
                'asr_mapper_unsupported_product_type',
                'Individual product variations are not supported.'
            );
        }

        // Validate optional string fields without changing their values.
        $string_fields = [
            'slug',
            'sku',
            'type',
            'status',
            'description',
            'short_description',
            'permalink',
            'currency',
            'stock_status',
            'dimension_unit',
            'weight_unit',
        ];

        foreach ($string_fields as $field) {

            if (
                isset($product_data[$field]) &&
                !is_string($product_data[$field])
            ) {
                return new WP_Error(
                    'asr_mapper_invalid_field',
                    'The extracted product contains an invalid field.',
                    ['field' => $field]
                );
            }
        }

        // Preserve numeric strings, empty values and valid zero values.
        $numeric_fields = [
            'price',
            'regular_price',
            'sale_price',
            'length',
            'width',
            'height',
            'weight',
        ];

        foreach ($numeric_fields as $field) {

            $value = $product_data[$field] ?? null;

            if (
                $value !== null &&
                !is_string($value) &&
                !is_int($value) &&
                !(is_float($value) && is_finite($value))
            ) {
                return new WP_Error(
                    'asr_mapper_invalid_field',
                    'The extracted product contains an invalid numeric field.',
                    ['field' => $field]
                );
            }
        }

        // Validate the featured image identifier.
        $image_id = $product_data['image_id'] ?? null;

        if (
            $image_id !== null &&
            (!is_int($image_id) || $image_id < 0)
        ) {
            return new WP_Error(
                'asr_mapper_invalid_image_id',
                'The extracted product image ID is invalid.'
            );
        }

        // Validate all supported identifier collections.
        $id_fields = [
            'gallery_image_ids',
            'category_ids',
            'tag_ids',
        ];

        foreach ($id_fields as $field) {

            $ids = $product_data[$field] ?? null;

            // Null represents unavailable information.
            if ($ids === null) {
                continue;
            }

            // Require sequential arrays.
            if (
                !is_array($ids) ||
                array_values($ids) !== $ids
            ) {
                return new WP_Error(
                    'asr_mapper_invalid_id_collection',
                    'The extracted product contains an invalid ID collection.',
                    ['field' => $field]
                );
            }

            $seen = [];

            foreach ($ids as $id) {

                // Reject invalid and duplicate identifiers.
                if (
                    !is_int($id) ||
                    $id <= 0 ||
                    isset($seen[$id])
                ) {
                    return new WP_Error(
                        'asr_mapper_invalid_id_collection',
                        'The extracted product contains an invalid identifier.',
                        ['field' => $field]
                    );
                }

                $seen[$id] = true;
            }
        }

        return true;
    }

    /**
     * Map category or tag records to a list of names.
     *
     * @return array|null|WP_Error
     */
    private function map_taxonomy_names(
        array $product_data,
        string $field,
        string $summary_field
    ) {
        // Retrieve the existing taxonomy information.
        $taxonomy = $product_data['taxonomy'] ?? null;

        // Preserve unavailable taxonomy information.
        if ($taxonomy === null) {
            return null;
        }

        if (!is_array($taxonomy)) {
            return new WP_Error(
                'asr_mapper_invalid_taxonomy',
                'The extracted taxonomy data is invalid.'
            );
        }

        $terms = $taxonomy[$field] ?? null;

        $summary = $taxonomy[$summary_field] ?? null;

        // Missing extraction metadata means completeness is unknown.
        if ($terms === null || $summary === null) {
            return null;
        }

        // Validate the taxonomy collection and summary.
        if (
            !is_array($terms) ||
            array_values($terms) !== $terms ||
            !is_array($summary) ||
            !isset($summary['is_complete']) ||
            !is_bool($summary['is_complete'])
        ) {
            return new WP_Error(
                'asr_mapper_invalid_taxonomy',
                'The extracted taxonomy structure is invalid.'
            );
        }

        // Do not present incomplete extraction as confirmed absence.
        if ($summary['is_complete'] !== true) {
            return null;
        }

        $names = [];

        // Extract only the supported taxonomy names.
        foreach ($terms as $term) {

            if (
                !is_array($term) ||
                !isset($term['name']) ||
                !is_string($term['name']) ||
                trim($term['name']) === ''
            ) {
                return new WP_Error(
                    'asr_mapper_invalid_taxonomy_term',
                    'The extracted taxonomy contains an invalid term.'
                );
            }

            $names[] = $term['name'];
        }

        // Preserve an empty list when no terms are assigned.
        return $names;
    }

    /**
     * Map normalized product attributes.
     *
     * @return array|null|WP_Error
     */
    private function map_attributes(array $product_data)
    {
        $attributes = $product_data['attributes'] ?? null;

        // Preserve unavailable attribute information.
        if ($attributes === null) {
            return null;
        }

        if (
            !is_array($attributes) ||
            array_values($attributes) !== $attributes
        ) {
            return new WP_Error(
                'asr_mapper_invalid_attributes',
                'The extracted product attributes are invalid.'
            );
        }

        // Identify attributes affected by extraction warnings.
        $unresolved_attributes = [];

        foreach (
            ($product_data['extraction']['issues'] ?? [])
            as $issue
        ) {
            if (($issue['field_name'] ?? null) !== 'attributes') {
                continue;
            }

            $attribute_name =
                $issue['context']['attribute_name'] ?? null;

            // Unknown affected attribute means completeness is unknown.
            if (!is_string($attribute_name)) {
                return null;
            }

            $unresolved_attributes[$attribute_name] = true;
        }

        $mapped_attributes = [];

        foreach ($attributes as $attribute) {

            // Validate the existing normalized attribute structure.
            if (
                !is_array($attribute) ||
                !isset($attribute['name']) ||
                !is_string($attribute['name']) ||
                trim($attribute['name']) === '' ||
                !isset($attribute['values']) ||
                !is_array($attribute['values']) ||
                array_values($attribute['values'])
                    !== $attribute['values'] ||
                !isset($attribute['used_for_variation']) ||
                !is_bool($attribute['used_for_variation'])
            ) {
                return new WP_Error(
                    'asr_mapper_invalid_attribute',
                    'The extracted product contains an invalid attribute.'
                );
            }

            // Prefer the human-readable attribute label.
            $name = $attribute['label'] ?? $attribute['name'];

            if (!is_string($name) || trim($name) === '') {
                $name = $attribute['name'];
            }

            $values = [];

            // Validate attribute values without inventing specifications.
            foreach ($attribute['values'] as $value) {

                if (!is_string($value) || trim($value) === '') {
                    return new WP_Error(
                        'asr_mapper_invalid_attribute_value',
                        'The extracted product contains an invalid attribute value.'
                    );
                }

                $values[] = $value;
            }

            // Mark incomplete attribute values as unavailable.
            if (isset($unresolved_attributes[$attribute['name']])) {
                $values = null;
            }

            // Build a simplified AI-compatible attribute record.
            $mapped_attributes[] = [
                'name' => $name,

                'values' => $values,

                'used_for_variation' =>
                    $attribute['used_for_variation'],
            ];
        }

        return $mapped_attributes;
    }

    /**
     * Combine product dimensions with their measurement unit.
     *
     * @return array|null
     */
    private function map_dimensions(array $product_data): ?array
    {
        // Preserve unknown dimensions as null.
        if (
            !isset($product_data['length']) &&
            !isset($product_data['width']) &&
            !isset($product_data['height'])
        ) {
            return null;
        }

        // Preserve empty values instead of converting them to zero.
        return [
            'length' => $product_data['length'] ?? null,

            'width' => $product_data['width'] ?? null,

            'height' => $product_data['height'] ?? null,

            'unit' => $product_data['dimension_unit'] ?? null,
        ];
    }

    /**
     * Combine product weight with its measurement unit.
     *
     * @return array|null
     */
    private function map_weight(array $product_data): ?array
    {
        // Preserve unavailable weight information.
        if (!isset($product_data['weight'])) {
            return null;
        }

        return [
            'value' => $product_data['weight'],

            'unit' => $product_data['weight_unit'] ?? null,
        ];
    }
}
