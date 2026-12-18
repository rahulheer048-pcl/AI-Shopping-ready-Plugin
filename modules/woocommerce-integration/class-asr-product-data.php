<?php

/**
 * Extracts and normalizes WooCommerce product data.
 *
 * @package AI_Shopping_Ready
 */

if (! defined('ABSPATH')) {
    exit;
}

class ASR_Product_Data
{

    /**
     * Standardized product data contract version.
     *
     * @var string
     */
    const DATA_CONTRACT_VERSION = '1.0.0';


    /**
     * Product taxonomy extractor instance.
     *
     * @var ASR_Product_Taxonomy
     */
    private $product_taxonomy;


    /**
     * Constructor.
     *
     * @param ASR_Product_Taxonomy $product_taxonomy
     * Product taxonomy extractor instance.
     */
    public function __construct(
        ASR_Product_Taxonomy $product_taxonomy
    ) {

        $this->product_taxonomy = $product_taxonomy;
    }


    /**
     * Extract product information.
     *
     * @param WC_Product $product WooCommerce product object.
     * @return array|WP_Error
     */
    public function extract($product)
    {

        // Validate the WooCommerce product object.
        if (! $product instanceof WC_Product) {

            return new WP_Error(
                'asr_invalid_product',
                __(
                    'Invalid WooCommerce product object.',
                    'ai-shopping-ready'
                )
            );
        }

        // Retrieve and validate the product ID.
        $product_id = $product->get_id();

        if (! is_int($product_id) || $product_id <= 0) {

            return new WP_Error(
                'asr_invalid_product_id',
                __(
                    'A valid saved WooCommerce product is required.',
                    'ai-shopping-ready'
                )
            );
        }

        // Initialize recoverable extraction issues.
        $extraction_issues = array();

        // Initialize the per-product image metadata cache.
        $image_cache = array();

        // Extract normalized product attributes.
        $attributes = $this->extract_attributes(
            $product,
            $extraction_issues
        );

        // Handle attribute extraction errors.
        if (is_wp_error($attributes)) {
            return $attributes;
        }

        // Retrieve assigned variation IDs once.
        $variation_ids = $product instanceof WC_Product_Variable
            ? $product->get_children()
            : array();

        // Extract normalized product variations.
        $variations = $this->extract_variations(
            $product,
            $extraction_issues,
            $variation_ids,
            $image_cache
        );

        // Handle variation extraction errors.
        if (is_wp_error($variations)) {
            return $variations;
        }

        // Calculate variation extraction counts.
        $assigned_variation_count  = count($variation_ids);
        $extracted_variation_count = count($variations);

        $skipped_variation_count =
            $assigned_variation_count - $extracted_variation_count;

        $taxonomy = $this->extract_taxonomy($product, $extraction_issues);

        if (is_wp_error($taxonomy)) {
            return $taxonomy;
        }

        // Retrieve product dates for reuse.
        $date_created  = $product->get_date_created();
        $date_modified = $product->get_date_modified();


        // Extract standardized product identifiers once.
        $identifiers = $this->extract_identifiers($product);

        // Extract normalized product image information once.
        $images = $this->extract_product_images(
            $product,
            $image_cache,
            $extraction_issues
        );

        // Extract basic product information.
        $product_data = array(

            'data_contract_version' => self::DATA_CONTRACT_VERSION,

            'id' => $product_id,

            'name' => $product->get_name(),

            'slug' => $product->get_slug(),

            'sku' => $identifiers['sku'],

            'identifiers' => $identifiers,

            'type' => $product->get_type(),

            'status' => $product->get_status(),

            'is_virtual' => $product->is_virtual(),

            'is_downloadable' => $product->is_downloadable(),

            'description' => $product->get_description(),

            'short_description' => $product->get_short_description(),

            'permalink' => $product->get_permalink(),

            'regular_price' => $this->normalize_numeric_string(
                $product->get_regular_price()
            ),

            'sale_price' => $this->normalize_numeric_string(
                $product->get_sale_price()
            ),

            'price' => $this->normalize_numeric_string(
                $product->get_price()
            ),
            'currency' => get_woocommerce_currency(),

            'on_sale' => $product->is_on_sale(),

            'stock_status' => $product->get_stock_status(),

            'stock_quantity' => $product->get_stock_quantity(),

            'manage_stock' => $product->get_manage_stock(),


            'weight' => $this->normalize_numeric_string(
                $product->get_weight()
            ),
            'weight_unit' => get_option(
                'woocommerce_weight_unit',
                'kg'
            ),

            'length' => $this->normalize_numeric_string(
                $product->get_length()
            ),

            'width' => $this->normalize_numeric_string(
                $product->get_width()
            ),

            'height' => $this->normalize_numeric_string(
                $product->get_height()
            ),

            'dimension_unit' => get_option(
                'woocommerce_dimension_unit',
                'cm'
            ),

            'image_id' => $images['featured_image_id'],

            'gallery_image_ids' => $images['gallery_image_ids'],

            'images' => $images,

            'category_ids' => $taxonomy['category_summary']['assigned_ids'],

            'tag_ids' => $taxonomy['tag_summary']['assigned_ids'],

            'taxonomy' => $taxonomy,

            'attributes' => $attributes,

            'variation_count' => $extracted_variation_count,

            'variation_summary' => array(

                'assigned_count' => $assigned_variation_count,

                'extracted_count' => $extracted_variation_count,

                'skipped_count' => $skipped_variation_count,

                'is_complete' => 0 === $skipped_variation_count,
            ),

            'variations' => $variations,

            'created_at' => $date_created
                ? $date_created->date('Y-m-d H:i:s')
                : null,

            'updated_at' => $date_modified
                ? $date_modified->date('Y-m-d H:i:s')
                : null,

            'created_at_utc' => $date_created
                ? gmdate(
                    'Y-m-d\TH:i:s\Z',
                    $date_created->getTimestamp()
                )
                : null,

            'updated_at_utc' => $date_modified
                ? gmdate(
                    'Y-m-d\TH:i:s\Z',
                    $date_modified->getTimestamp()
                )
                : null,

            'extraction' => $this->build_extraction_summary(
                $extraction_issues
            ),

        );

        return $product_data;
    }


    /**
     * Add a recoverable product extraction issue.
     *
     * @param array  $issues         Extraction issue collection.
     * @param string $issue_code     Machine-readable issue code.
     * @param string $field_name     Affected product field.
     * @param string $message        Issue description.
     * @param string $recommendation Recommended corrective action.
     * @param array  $context        Additional issue information.
     *
     * @return void
     */
    private function add_extraction_issue(
        array &$issues,
        string $issue_code,
        string $field_name,
        string $message,
        string $recommendation,
        array $context = array()
    ): void {

        $issues[] = array(
            'issue_code'     => $issue_code,
            'field_name'     => $field_name,
            'severity'       => 'warning',
            'message'        => $message,
            'recommendation' => $recommendation,
            'context'        => $context,
        );
    }


    /**
     * Build the standardized extraction summary.
     *
     * @param array $issues Recoverable extraction issues.
     *
     * @return array
     */
    private function build_extraction_summary(
        array $issues
    ): array {

        return array(
            'status' => empty($issues)
                ? 'success'
                : 'partial',

            'total_issues' => count($issues),

            'issues' => array_values($issues),
        );
    }


    /**
     * Extract and normalize product attributes.
     *
     * Supports global and custom WooCommerce attributes.
     *
     * @param WC_Product $product WooCommerce product object.
     * @param array $extraction_issues Recoverable extraction issues.
     * @return array|WP_Error
     */
    private function extract_attributes(
        $product,
        array &$extraction_issues
    ) {

        // 1. Initialize normalized attributes array.
        $normalized_attributes = array();

        // 2. Retrieve product attributes.
        $attributes = $product->get_attributes();

        // 3. Process each product attribute.
        foreach ($attributes as $attribute) {

            // Variation products use a different attribute structure.
            if (! $attribute instanceof WC_Product_Attribute) {
                continue;
            }

            // 4. Retrieve the attribute name.
            $attribute_name = $attribute->get_name();

            // 5. Initialize attribute values.
            $attribute_values = array();

            // 6. Process global taxonomy attributes.
            if ($attribute->is_taxonomy()) {

                foreach ($attribute->get_options() as $term_id) {

                    $term = get_term(
                        (int) $term_id,
                        $attribute_name
                    );

                    if (is_wp_error($term)) {
                        return $term;
                    }


                    if (! $term instanceof WP_Term) {

                        $this->add_extraction_issue(
                            $extraction_issues,
                            'asr_attribute_term_not_found',
                            'attributes',
                            __(
                                'Unable to resolve a product attribute term.',
                                'ai-shopping-ready'
                            ),
                            __(
                                'Review the assigned product attribute values.',
                                'ai-shopping-ready'
                            ),
                            array(
                                'product_id'     => $product->get_id(),
                                'attribute_name' => $attribute_name,
                                'term_id'        => (int) $term_id,
                            )
                        );

                        continue;
                    }


                    $attribute_values[] = $term->name;
                }
            } else {

                // 7. Process custom product attributes.
                foreach ($attribute->get_options() as $option) {

                    $attribute_values[] = (string) $option;
                }
            }

            // 8. Remove empty values and duplicate entries.
            $attribute_values = array_values(
                array_unique(
                    array_filter(
                        array_map('trim', $attribute_values),
                        static function ($value) {
                            return '' !== $value;
                        }
                    )
                )
            );

            // 9. Build standardized attribute information.
            $normalized_attributes[] = array(

                'id' => (int) $attribute->get_id(),

                'name' => $attribute_name,

                'label' => wc_attribute_label(
                    $attribute_name,
                    $product
                ),

                'type' => $attribute->is_taxonomy()
                    ? 'global'
                    : 'custom',

                'values' => $attribute_values,

                'visible' => (bool) $attribute->get_visible(),

                'used_for_variation' =>
                (bool) $attribute->get_variation(),

                'position' => (int) $attribute->get_position(),

            );
        }

        // 10. Return normalized product attributes.
        return $normalized_attributes;
    }


    /**
     * Extract and normalize product variations.
     *
     * @param WC_Product $product           WooCommerce product object.
     * @param array      $extraction_issues Recoverable extraction issues.
     * @param array      $variation_ids     Assigned child variation IDs.
     * @param array      $image_cache       Shared image metadata cache.
     *
     * @return array|WP_Error
     */
    private function extract_variations(
        $product,
        array &$extraction_issues,
        array $variation_ids,
        array &$image_cache
    ) {

        // Initialize normalized variations.
        $normalized_variations = array();

        // Only variable parent products have child variations.
        if (! $product instanceof WC_Product_Variable) {
            return $normalized_variations;
        }

        // Retrieve the parent product ID once.
        $parent_id = $product->get_id();

        // Process each assigned variation.
        foreach ($variation_ids as $variation_id) {

            // Retrieve the variation object.
            $variation = wc_get_product($variation_id);

            // Validate the retrieved variation object.
            if (! $variation instanceof WC_Product_Variation) {

                $this->add_extraction_issue(
                    $extraction_issues,
                    'asr_invalid_product_variation',
                    'variations',
                    __(
                        'Unable to retrieve a valid product variation.',
                        'ai-shopping-ready'
                    ),
                    __(
                        'Review the assigned product variations.',
                        'ai-shopping-ready'
                    ),
                    array(
                        'product_id'   => $parent_id,
                        'variation_id' => (int) $variation_id,
                    )
                );

                continue;
            }

            // Retrieve variation identity information.
            $child_id = $variation->get_id();

            $actual_parent_id = $variation->get_parent_id();

            // Validate the variation parent relationship.
            if ((int) $actual_parent_id !== (int) $parent_id) {

                $this->add_extraction_issue(
                    $extraction_issues,
                    'asr_variation_parent_mismatch',
                    'variations',
                    __(
                        'The variation does not belong to the expected parent product.',
                        'ai-shopping-ready'
                    ),
                    __(
                        'Review the product variation relationship.',
                        'ai-shopping-ready'
                    ),
                    array(
                        'product_id'         => $parent_id,
                        'variation_id'       => $child_id,
                        'expected_parent_id' => $parent_id,
                        'actual_parent_id'   => $actual_parent_id,
                    )
                );

                continue;
            }

            // Extract selected variation attributes.
            $attributes = $this->extract_variation_attributes(
                $variation,
                $product,
                $extraction_issues
            );

            if (is_wp_error($attributes)) {
                return $attributes;
            }

            // Extract standardized variation identifiers.
            $identifiers = $this->extract_identifiers(
                $variation
            );

            // Retrieve raw image IDs once per context.
            $raw_image_id = $variation->get_image_id();

            $raw_own_image_id = $variation->get_image_id(
                'edit'
            );

            // Normalize image IDs.
            $image_id = $this->normalize_image_id(
                $raw_image_id
            );

            $own_image_id = $this->normalize_image_id(
                $raw_own_image_id
            );

            // Check malformed image assignments.
            $image_assignments = array(
                'effective' => array(
                    'raw_id' => $raw_image_id,
                    'id'     => $image_id,
                ),
                'own' => array(
                    'raw_id' => $raw_own_image_id,
                    'id'     => $own_image_id,
                ),
            );

            foreach ($image_assignments as $image_role => $assignment) {

                $raw_id = $assignment['raw_id'];

                if (
                    0 === $assignment['id'] &&
                    ! in_array(
                        $raw_id,
                        array('', 0, '0', null),
                        true
                    )
                ) {

                    $this->add_extraction_issue(
                        $extraction_issues,
                        'asr_invalid_image_id',
                        'variations',
                        __(
                            'A variation image ID is invalid.',
                            'ai-shopping-ready'
                        ),
                        __(
                            'Review the assigned variation image.',
                            'ai-shopping-ready'
                        ),
                        array(
                            'product_id'   => $parent_id,
                            'variation_id' => $child_id,
                            'image_role'   => $image_role,
                            'raw_id'       => is_scalar($raw_id)
                                ? $raw_id
                                : null,
                            'raw_id_type'  => gettype($raw_id),
                        )
                    );
                }
            }

            // Initialize effective image metadata.
            $image_metadata = null;

            // Retrieve effective image metadata.
            if ($image_id > 0) {

                $image_metadata =
                    $this->get_cached_image_metadata(
                        $image_id,
                        $image_cache
                    );

                $this->report_invalid_image_reference(
                    $extraction_issues,
                    $image_metadata,
                    'variations',
                    array(
                        'product_id'   => $parent_id,
                        'variation_id' => $child_id,
                        'image_role'   => 'effective',
                    )
                );
            }

            // Validate the own image separately when different.
            if (
                $own_image_id > 0 &&
                $own_image_id !== $image_id
            ) {

                $own_image_metadata =
                    $this->get_cached_image_metadata(
                        $own_image_id,
                        $image_cache
                    );

                $this->report_invalid_image_reference(
                    $extraction_issues,
                    $own_image_metadata,
                    'variations',
                    array(
                        'product_id'   => $parent_id,
                        'variation_id' => $child_id,
                        'image_role'   => 'own',
                    )
                );
            }

            // Build standardized variation information.
            $normalized_variations[] = array(

                'id' => (int) $child_id,

                'parent_id' => (int) $actual_parent_id,

                'sku' => $identifiers['sku'],

                'identifiers' => $identifiers,

                'status' => $variation->get_status(),

                'description' => $variation->get_description(),

                'regular_price' => $this->normalize_numeric_string(
                    $variation->get_regular_price()
                ),

                'sale_price' => $this->normalize_numeric_string(
                    $variation->get_sale_price()
                ),

                'price' => $this->normalize_numeric_string(
                    $variation->get_price()
                ),

                'on_sale' => $variation->is_on_sale(),

                'stock_status' => $variation->get_stock_status(),

                'stock_quantity' => $variation->get_stock_quantity(),

                'manage_stock' => $variation->get_manage_stock(),

                'is_virtual' => $variation->is_virtual(),

                'is_downloadable' => $variation->is_downloadable(),

                'weight' => $this->normalize_numeric_string(
                    $variation->get_weight()
                ),

                'length' => $this->normalize_numeric_string(
                    $variation->get_length()
                ),

                'width' => $this->normalize_numeric_string(
                    $variation->get_width()
                ),

                'height' => $this->normalize_numeric_string(
                    $variation->get_height()
                ),

                'image_id' => $image_id,

                'own_image_id' => $own_image_id,

                'has_valid_image' =>
                null !== $image_metadata &&
                    true === $image_metadata['is_valid'],

                'image_metadata' => $image_metadata,

                'attributes' => $attributes,
            );
        }

        return $normalized_variations;
    }


    /**
     * Extract selected attributes from a product variation.
     *
     * @param WC_Product_Variation $variation Variation object.
     * @param WC_Product_Variable  $parent Parent product.
     * @param array $extraction_issues Recoverable extraction issues.
     *
     * @return array
     */
    private function extract_variation_attributes(
        $variation,
        $parent,
        array &$extraction_issues
    ) {

        // Initialize normalized attributes.
        $normalized_attributes = array();

        // Retrieve selected variation attributes.
        $attributes = $variation->get_attributes();

        foreach ($attributes as $name => $value) {

            $raw_value = (string) $value;

            // Empty values represent wildcard attributes.
            $is_any = '' === $raw_value;

            $display_value = $raw_value;

            $is_resolved = true;

            // Resolve selected global taxonomy terms.
            if (! $is_any && taxonomy_exists($name)) {

                $term = get_term_by(
                    'slug',
                    $raw_value,
                    $name
                );

                if (! $term instanceof WP_Term) {

                    $is_resolved = false;

                    $display_value = null;

                    $this->add_extraction_issue(
                        $extraction_issues,
                        'asr_variation_attribute_term_not_found',
                        'variations',
                        __(
                            'Unable to resolve a variation attribute.',
                            'ai-shopping-ready'
                        ),
                        __(
                            'Review the selected variation attribute value.',
                            'ai-shopping-ready'
                        ),
                        array(
                            'product_id'     => $parent->get_id(),
                            'variation_id'   => $variation->get_id(),
                            'attribute_name' => $name,
                            'raw_value'      => $raw_value,
                        )
                    );
                } else {

                    $display_value = $term->name;
                }
            }

            // Build standardized attribute information.
            $normalized_attributes[] = array(

                'name' => $name,

                'label' => wc_attribute_label(
                    $name,
                    $parent
                ),

                'raw_value' => $raw_value,

                'value' => $display_value,

                'is_any' => $is_any,

                'is_resolved' => $is_resolved,
            );
        }

        return $normalized_attributes;
    }


    /**
     * Extract standardized product identifiers.
     *
     * Supports native WooCommerce global unique identifiers
     * while maintaining compatibility with older versions.
     *
     * @param WC_Product $product WooCommerce product object.
     * @return array
     */
    private function extract_identifiers($product)
    {

        // 1. Check native global identifier support.
        $supports_global_unique_id = method_exists(
            $product,
            'get_global_unique_id'
        );

        // 2. Initialize default identifier values.
        $global_unique_id = null;

        $source = null;

        // 3. Retrieve native global identifier if supported.
        if ($supports_global_unique_id) {

            $global_unique_id = trim(
                (string) $product->get_global_unique_id('edit')
            );

            $source = 'woocommerce_native';
        }

        // 4. Build standardized identifier information.
        $identifiers = array(

            'sku' => (string) $product->get_sku('edit'),

            'global_unique_id' => $global_unique_id,

            'global_unique_id_supported' =>
            $supports_global_unique_id,

            'source' => $source,

        );

        // 5. Return normalized identifiers.
        return $identifiers;
    }


    /**
     * Retrieve image metadata using the per-product cache.
     *
     * @param int   $image_id    Image attachment ID.
     * @param array $image_cache Shared image metadata cache.
     *
     * @return array
     */
    private function get_cached_image_metadata(
        int $image_id,
        array &$image_cache
    ): array {

        // Return cached metadata when already available.
        if (isset($image_cache[$image_id])) {

            return $image_cache[$image_id];
        }

        // Extract and cache metadata for a new image.
        $image_cache[$image_id] =
            $this->extract_image_metadata($image_id);

        // Return the extracted metadata.
        return $image_cache[$image_id];
    }


    /**
     * Record an invalid image reference.
     *
     * @param array  $extraction_issues Extraction issues.
     * @param array  $metadata          Image metadata.
     * @param string $field_name        Affected product field.
     * @param array  $context           Image assignment context.
     *
     * @return void
     */
    private function report_invalid_image_reference(
        array &$extraction_issues,
        array $metadata,
        string $field_name,
        array $context
    ): void {

        // No issue is required for a valid image.
        if (true === $metadata['is_valid']) {
            return;
        }

        // Identify the reason for the invalid reference.
        if (! $metadata['exists']) {

            $reason = 'attachment_not_found';
        } elseif (! $metadata['is_image']) {

            $reason = 'not_an_image';
        } else {

            $reason = 'missing_attachment_url';
        }

        $context['image_id'] = $metadata['id'];

        $context['reason'] = $reason;

        // Record the recoverable extraction issue.
        $this->add_extraction_issue(
            $extraction_issues,
            'asr_invalid_image_reference',
            $field_name,
            __(
                'An assigned product image could not be resolved.',
                'ai-shopping-ready'
            ),
            __(
                'Review or replace the assigned image in the Media Library.',
                'ai-shopping-ready'
            ),
            $context
        );
    }


    /**
     * Normalize a numeric product field as a string.
     *
     * Preserve empty values and avoid float conversion.
     * Numeric validity is evaluated by the analysis module.
     *
     * @param mixed $value Product field value.
     *
     * @return string
     */
    private function normalize_numeric_string($value): string
    {

        if (is_string($value)) {
            return $value;
        }

        if (
            is_int($value) ||
            is_float($value)
        ) {
            return (string) $value;
        }

        return '';
    }


    /**
     * Normalize a valid positive attachment ID.
     *
     * @param mixed $image_id Raw attachment ID.
     *
     * @return int Valid attachment ID or zero.
     */
    private function normalize_image_id($image_id): int
    {

        // Accept positive integer IDs.
        if (is_int($image_id)) {

            return $image_id > 0 ? $image_id : 0;
        }

        // Reject unsupported types and invalid strings.
        if (
            ! is_string($image_id) ||
            ! preg_match('/^[1-9][0-9]*$/D', $image_id)
        ) {
            return 0;
        }

        // Validate the integer range before conversion.
        $validated_id = filter_var(
            $image_id,
            FILTER_VALIDATE_INT,
            array(
                'options' => array(
                    'min_range' => 1,
                ),
            )
        );

        return false === $validated_id
            ? 0
            : $validated_id;
    }


    /**
     * Extract metadata for a WordPress image attachment.
     *
     * @param int $image_id Image attachment ID.
     * @return array
     */
    private function extract_image_metadata($image_id)
    {

        // 1. Normalize the attachment ID. This will converts image_id into a non-negative integer.
        $image_id = $this->normalize_image_id($image_id);
        // 2. Initialize standardized image metadata.
        $image_data = array(

            'id'              => $image_id,
            'exists'          => false,
            'is_image'        => false,
            'is_valid' => false,
            'url'             => null,
            'title'           => '',
            'alt_text'        => '',
            'caption'         => '',
            'description'     => '',
            'mime_type'       => null,
            'width'           => null,
            'height'          => null,
            'file_size_bytes' => null,

        );

        // 3. Validate the attachment ID.
        if (0 === $image_id) {
            return $image_data;
        }

        // 4. Retrieve the attachment object.
        $attachment = get_post($image_id);

        // 5. Verify that the attachment exists.
        if (
            ! $attachment instanceof WP_Post ||
            'attachment' !== $attachment->post_type ||
            'trash' === $attachment->post_status
        ) {
            return $image_data;
        }

        $image_data['exists'] = true;

        // 6. Verify that the attachment is an image.
        $image_data['is_image'] = wp_attachment_is_image(
            $image_id
        );

        if (! $image_data['is_image']) {
            return $image_data;
        }

        // 7. Retrieve the attachment URL.
        $image_url = wp_get_attachment_url($image_id);

        $image_data['url'] = $image_url
            ? $image_url
            : null;

        // 8. Retrieve descriptive metadata.
        $image_data['title'] = $attachment->post_title;

        $image_data['alt_text'] = trim(
            (string) get_post_meta(
                $image_id,
                '_wp_attachment_image_alt',
                true
            )
        );

        $image_data['caption'] =
            $attachment->post_excerpt;

        $image_data['description'] =
            $attachment->post_content;

        // 9. Retrieve the MIME type.
        $mime_type = get_post_mime_type($image_id);

        $image_data['mime_type'] = $mime_type
            ? $mime_type
            : null;

        // 10. Retrieve technical image metadata.
        $metadata = wp_get_attachment_metadata(
            $image_id
        );

        if (is_array($metadata)) {

            if (
                isset($metadata['width']) &&
                is_numeric($metadata['width']) &&
                $metadata['width'] > 0
            ) {
                $image_data['width'] =
                    (int) $metadata['width'];
            }

            if (
                isset($metadata['height']) &&
                is_numeric($metadata['height']) &&
                $metadata['height'] > 0
            ) {
                $image_data['height'] =
                    (int) $metadata['height'];
            }

            if (
                isset($metadata['filesize']) &&
                is_numeric($metadata['filesize']) &&
                $metadata['filesize'] > 0
            ) {
                $image_data['file_size_bytes'] =
                    (int) $metadata['filesize'];
            }
        }

        // 11. Retrieve local file size if unavailable.
        if (null === $image_data['file_size_bytes']) {

            $file_path = get_attached_file($image_id);

            if (
                is_string($file_path) &&
                '' !== $file_path &&
                ! wp_is_stream($file_path) &&
                is_file($file_path) &&
                is_readable($file_path)
            ) {

                $file_size = wp_filesize($file_path);

                if ($file_size > 0) {

                    $image_data['file_size_bytes'] =
                        (int) $file_size;
                }
            }
        }

        // Determine whether the image reference is valid.
        $image_data['is_valid'] =
            true === $image_data['exists'] &&
            true === $image_data['is_image'] &&
            is_string($image_data['url']) &&
            '' !== trim($image_data['url']);

        // Return standardized metadata.
        return $image_data;
    }


    /**
     * Extract featured and gallery image information.
     *
     * @param WC_Product $product           Product object.
     * @param array      $image_cache       Shared image cache.
     * @param array      $extraction_issues Recoverable issues.
     *
     * @return array
     */
    private function extract_product_images(
        $product,
        array &$image_cache,
        array &$extraction_issues
    ) {

        $product_id = $product->get_id();

        // Retrieve and normalize the featured image ID.
        $raw_featured_id = $product->get_image_id();

        $featured_image_id = $this->normalize_image_id(
            $raw_featured_id
        );

        // Retrieve raw gallery image IDs.
        $raw_gallery_ids = $product->get_gallery_image_ids();

        $gallery_image_ids = array();

        // Report malformed featured image IDs.
        if (
            0 === $featured_image_id &&
            ! in_array(
                $raw_featured_id,
                array('', 0, '0', null),
                true
            )
        ) {

            $this->add_extraction_issue(
                $extraction_issues,
                'asr_invalid_image_id',
                'image_id',
                __(
                    'The featured image ID is invalid.',
                    'ai-shopping-ready'
                ),
                __(
                    'Review the assigned featured image.',
                    'ai-shopping-ready'
                ),
                array(
                    'product_id' => $product_id,
                    'image_role' => 'featured',

                    'raw_id' => is_scalar($raw_featured_id)
                        ? $raw_featured_id
                        : null,

                    'raw_id_type' => gettype($raw_featured_id),
                )
            );
        }

        // Normalize gallery image IDs.
        foreach ($raw_gallery_ids as $raw_image_id) {

            $image_id = $this->normalize_image_id(
                $raw_image_id
            );

            if (0 === $image_id) {

                $this->add_extraction_issue(
                    $extraction_issues,
                    'asr_invalid_image_id',
                    'gallery_image_ids',
                    __(
                        'A gallery image ID is invalid.',
                        'ai-shopping-ready'
                    ),
                    __(
                        'Review the assigned gallery images.',
                        'ai-shopping-ready'
                    ),
                    array(
                        'product_id' => $product_id,
                        'image_role' => 'gallery',
                    )
                );

                continue;
            }

            $gallery_image_ids[] = $image_id;
        }

        // Remove duplicate gallery IDs.
        $gallery_image_ids = array_values(
            array_unique($gallery_image_ids)
        );

        // Initialize image containers.
        $featured_image = null;
        $gallery_images = array();

        $valid_gallery_count = 0;
        $valid_image_ids = array();

        // Extract featured image metadata.
        if ($featured_image_id > 0) {

            $featured_image =
                $this->get_cached_image_metadata(
                    $featured_image_id,
                    $image_cache
                );

            $this->report_invalid_image_reference(
                $extraction_issues,
                $featured_image,
                'image_id',
                array(
                    'product_id' => $product_id,
                    'image_role' => 'featured',
                )
            );

            if ($featured_image['is_valid']) {

                $valid_image_ids[] = $featured_image_id;
            }
        }

        // Extract gallery image metadata.
        foreach ($gallery_image_ids as $image_id) {

            $metadata = $this->get_cached_image_metadata(
                $image_id,
                $image_cache
            );

            $gallery_images[] = $metadata;

            $this->report_invalid_image_reference(
                $extraction_issues,
                $metadata,
                'gallery_image_ids',
                array(
                    'product_id' => $product_id,
                    'image_role' => 'gallery',
                )
            );

            if ($metadata['is_valid']) {

                $valid_gallery_count++;

                $valid_image_ids[] = $image_id;
            }
        }

        // Calculate unique assigned image IDs.
        $unique_image_ids = $gallery_image_ids;

        if ($featured_image_id > 0) {

            $unique_image_ids[] = $featured_image_id;
        }

        $unique_image_ids = array_unique(
            $unique_image_ids
        );

        // Calculate unique valid image IDs.
        $valid_image_ids = array_unique(
            $valid_image_ids
        );

        $gallery_count = count($gallery_images);

        // Build standardized image information.
        return array(

            'featured_image_id' => $featured_image_id,

            'gallery_image_ids' => $gallery_image_ids,

            'has_featured_image' =>
            $featured_image_id > 0,

            'has_valid_featured_image' =>
            null !== $featured_image &&
                true === $featured_image['is_valid'],

            'gallery_count' => $gallery_count,

            'valid_gallery_count' =>
            $valid_gallery_count,

            'invalid_gallery_count' =>
            $gallery_count - $valid_gallery_count,

            'unique_image_count' =>
            count($unique_image_ids),

            'valid_unique_image_count' =>
            count($valid_image_ids),

            'featured_image_in_gallery' =>
            $featured_image_id > 0 &&
                in_array(
                    $featured_image_id,
                    $gallery_image_ids,
                    true
                ),

            'featured_image' => $featured_image,

            'gallery_images' => $gallery_images,
        );
    }


    /**
     * Validate the internal taxonomy response before consuming it.
     *
     * @param mixed  $result Detailed taxonomy response.
     * @param string $taxonomy Expected taxonomy name.
     * @param int    $product_id Current product ID.
     * @return true|WP_Error
     */
    private function validate_taxonomy_result($result, string $taxonomy, int $product_id)
    {
        $fail = static function ($reason) use ($taxonomy) {
            return new WP_Error(
                'asr_invalid_taxonomy_data',
                __('Unable to retrieve valid product taxonomy data.', 'ai-shopping-ready'),
                array('taxonomy' => $taxonomy, 'reason' => $reason)
            );
        };
        $is_list = static function ($value) {
            return is_array($value) && array_keys($value) === array_keys(array_values($value));
        };
        $valid_ids = static function ($ids) use ($is_list) {
            if (! $is_list($ids)) {
                return false;
            }
            $seen = array();
            foreach ($ids as $id) {
                if (! is_int($id) || $id <= 0 || isset($seen[$id])) {
                    return false;
                }
                $seen[$id] = true;
            }
            return true;
        };
        if (
            ! is_array($result) || ! isset($result['terms'], $result['summary'], $result['issues']) ||
            ! $is_list($result['terms']) || ! is_array($result['summary']) || ! $is_list($result['issues'])
        ) {
            return $fail('invalid_response_structure');
        }
        $s = $result['summary'];
        foreach (array('assigned_count', 'valid_unique_count', 'resolved_count', 'unresolved_count', 'invalid_id_count', 'duplicate_count') as $key) {
            if (! isset($s[$key]) || ! is_int($s[$key]) || $s[$key] < 0) {
                return $fail('invalid_summary_count');
            }
        }
        foreach (array('assigned_ids', 'resolved_ids', 'unresolved_ids') as $key) {
            if (! isset($s[$key]) || ! $valid_ids($s[$key])) {
                return $fail('invalid_summary_ids');
            }
        }
        if (
            $s['assigned_count'] !== $s['valid_unique_count'] + $s['invalid_id_count'] + $s['duplicate_count'] ||
            $s['valid_unique_count'] !== $s['resolved_count'] + $s['unresolved_count'] ||
            $s['valid_unique_count'] !== count($s['assigned_ids']) ||
            $s['resolved_count'] !== count($s['resolved_ids']) ||
            $s['unresolved_count'] !== count($s['unresolved_ids']) ||
            $s['resolved_count'] !== count($result['terms'])
        ) {
            return $fail('inconsistent_counts');
        }
        $partition = array_merge($s['resolved_ids'], $s['unresolved_ids']);
        if (! $valid_ids($partition) || array_diff($partition, $s['assigned_ids']) || array_diff($s['assigned_ids'], $partition)) {
            return $fail('inconsistent_id_partition');
        }
        $complete = 0 === $s['invalid_id_count'] && 0 === $s['duplicate_count'] && 0 === $s['unresolved_count'];
        if (! isset($s['is_complete']) || $complete !== $s['is_complete']) {
            return $fail('inconsistent_completeness');
        }
        $record_ids = array();
        foreach ($result['terms'] as $term) {
            if (! is_array($term) || ! isset($term['id'], $term['parent_id']) || ! is_int($term['id']) || $term['id'] <= 0 || ! is_int($term['parent_id'])) {
                return $fail('invalid_term_record');
            }
            foreach (array('name', 'slug', 'description', 'url') as $key) {
                if (! isset($term[$key]) || ! is_string($term[$key])) {
                    return $fail('invalid_term_field');
                }
            }
            $record_ids[] = $term['id'];
            if ('product_cat' === $taxonomy) {
                if (
                    ! isset($term['ancestor_ids'], $term['ancestor_names'], $term['hierarchy_depth'], $term['category_path'], $term['is_hierarchy_complete'], $term['is_default_category']) ||
                    ! array_key_exists('hierarchy_error', $term) || ! $valid_ids($term['ancestor_ids']) || ! $is_list($term['ancestor_names']) ||
                    ! is_int($term['hierarchy_depth']) || $term['hierarchy_depth'] !== count($term['ancestor_ids']) ||
                    $term['hierarchy_depth'] !== count($term['ancestor_names']) || ! is_string($term['category_path']) ||
                    ! is_bool($term['is_hierarchy_complete']) || ! is_bool($term['is_default_category']) || in_array($term['id'], $term['ancestor_ids'], true)
                ) {
                    return $fail('invalid_hierarchy_structure');
                }
                $depth = $term['hierarchy_depth'];
                $parent_id = $term['parent_id'];
                if (
                    $parent_id < -1 ||
                    ($term['is_hierarchy_complete'] && $parent_id < 0) ||
                    (0 === $parent_id && (0 !== $depth || ! $term['is_hierarchy_complete'])) ||
                    ($depth > 0 && $parent_id !== $term['ancestor_ids'][$depth - 1]) ||
                    ($term['is_hierarchy_complete'] && $parent_id > 0 && 0 === $depth) ||
                    (-1 === $parent_id && (0 !== $depth || 'invalid_parent_id' !== $term['hierarchy_error']))
                ) {
                    return $fail('inconsistent_parent_relationship');
                }
                foreach ($term['ancestor_names'] as $name) {
                    if (! is_string($name)) {
                        return $fail('invalid_ancestor_name');
                    }
                }
                if (
                    $term['category_path'] !== implode(' > ', array_merge($term['ancestor_names'], array($term['name']))) ||
                    ($term['is_hierarchy_complete'] ? null !== $term['hierarchy_error'] : (! is_string($term['hierarchy_error']) || '' === $term['hierarchy_error']))
                ) {
                    return $fail('inconsistent_hierarchy');
                }
            }
        }
        if ($record_ids !== $s['resolved_ids']) {
            return $fail('inconsistent_term_records');
        }
        $field = 'product_cat' === $taxonomy ? 'category_ids' : 'tag_ids';
        $term_warnings = array();
        foreach ($result['issues'] as $issue) {
            if (! is_array($issue)) {
                return $fail('invalid_issue');
            }
            foreach (array('issue_code', 'field_name', 'severity', 'message', 'recommendation') as $key) {
                if (! isset($issue[$key]) || ! is_string($issue[$key]) || '' === trim($issue[$key])) {
                    return $fail('invalid_issue_field');
                }
            }
            if (
                $field !== $issue['field_name'] || 'warning' !== $issue['severity'] || ! isset($issue['context']) || ! is_array($issue['context']) ||
                ! isset($issue['context']['product_id'], $issue['context']['taxonomy']) || $product_id !== $issue['context']['product_id'] || $taxonomy !== $issue['context']['taxonomy']
            ) {
                return $fail('invalid_issue_context');
            }
            $code = $issue['issue_code'];
            if (in_array($code, array('asr_category_hierarchy_incomplete', 'asr_taxonomy_url_failed'), true)) {
                $context = $issue['context'];
                if (! isset($context['term_id']) || ! is_int($context['term_id']) || ! in_array($context['term_id'], $s['resolved_ids'], true)) {
                    return $fail('invalid_term_warning_reference');
                }
                $term_warnings[$context['term_id']][$code][] = $context;
            }
        }
        foreach ($result['terms'] as $term) {
            $warnings = $term_warnings[$term['id']] ?? array();
            $incomplete = 'product_cat' === $taxonomy && ! $term['is_hierarchy_complete'];
            $missing_url = '' === trim($term['url']);
            $hierarchy_warnings = $warnings['asr_category_hierarchy_incomplete'] ?? array();
            $url_warnings = $warnings['asr_taxonomy_url_failed'] ?? array();
            if ($incomplete) {
                if (
                    ! $missing_url || count($hierarchy_warnings) !== 1 ||
                    ($hierarchy_warnings[0]['reason'] ?? null) !== $term['hierarchy_error']
                ) {
                    return $fail('inconsistent_hierarchy_warning');
                }
            } elseif (! empty($hierarchy_warnings)) {
                return $fail('unexpected_hierarchy_warning');
            }
            if (count($url_warnings) !== ($missing_url && ! $incomplete ? 1 : 0)) {
                return $fail('inconsistent_url_warning');
            }
            if ('product_tag' === $taxonomy && 0 !== $term['parent_id']) {
                return $fail('invalid_tag_parent');
            }
        }
        if (! $complete && empty($result['issues'])) {
            return $fail('missing_integrity_warning');
        }
        return true;
    }

    /**
     * Extract standardized product taxonomy information.
     *
     * @param WC_Product $product WooCommerce product object.
     * @param array      $extraction_issues Recoverable issues, updated by reference.
     * @return array|WP_Error
     */
    private function extract_taxonomy($product, array &$extraction_issues)
    {

        // 1. Retrieve product categories.
        $categories =
            $this->product_taxonomy
            ->get_product_categories_detailed($product);

        // 2. Handle category extraction errors.
        if (is_wp_error($categories)) {
            return $categories;
        }

        // 3. Retrieve product tags.
        $tags =
            $this->product_taxonomy
            ->get_product_tags_detailed($product);

        // 4. Handle tag extraction errors.
        if (is_wp_error($tags)) {
            return $tags;
        }

        // Validate both detailed results before merging any warnings.
        foreach (array('product_cat' => $categories, 'product_tag' => $tags) as $type => $result) {
            $validation = $this->validate_taxonomy_result($result, $type, $product->get_id());
            if (is_wp_error($validation)) {
                return $validation;
            }
        }

        // Merge recoverable taxonomy warnings into the product summary.
        $extraction_issues = array_merge(
            $extraction_issues,
            $categories['issues'],
            $tags['issues']
        );

        // 6. Normalize array indexes.
        $category_summary = $categories['summary'];
        $categories = array_values($categories['terms']);

        $tag_summary = $tags['summary'];
        $tags = array_values($tags['terms']);

        // 7. Build standardized taxonomy information.
        $taxonomy = array(

            'categories' => $categories,

            'tags' => $tags,

            'category_count' => count($categories),

            'tag_count' => count($tags),

            'has_categories' => ! empty($categories),

            'has_tags' => ! empty($tags),

            'category_summary' => $category_summary,

            'tag_summary' => $tag_summary,

        );

        // 8. Return standardized taxonomy data.
        return $taxonomy;
    }
}
