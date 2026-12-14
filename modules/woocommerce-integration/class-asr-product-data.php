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

        // Validate product object.
        if (! $product instanceof WC_Product) {

            return new WP_Error(
                'asr_invalid_product',
                'Invalid WooCommerce product object.'
            );
        }

        // Extract normalized product attributes.
        $attributes = $this->extract_attributes($product);

        // Handle attribute extraction errors.
        if (is_wp_error($attributes)) {
            return $attributes;
        }

        // Extract normalized product variations.
        $variations = $this->extract_variations($product);

        // Handle variation extraction errors.
        if (is_wp_error($variations)) {
            return $variations;
        }

        $taxonomy = $this->extract_taxonomy($product);

        if (is_wp_error($taxonomy)) {
            return $taxonomy;
        }

        // Extract basic product information.
        $product_data = array(

            'id'   => $product->get_id(),

            'name' => $product->get_name(),

            'slug' => $product->get_slug(),

            'sku'  => $product->get_sku(),

            'identifiers' => $this->extract_identifiers($product),

            'type' => $product->get_type(),

            'status' => $product->get_status(),

            'is_virtual' => $product->is_virtual(),

            'is_downloadable' => $product->is_downloadable(),

            'description' => $product->get_description(),

            'short_description' => $product->get_short_description(),

            'permalink' => $product->get_permalink(),

            'regular_price' => $product->get_regular_price(),

            'sale_price' => $product->get_sale_price(),

            'price' => $product->get_price(),

            'currency' => get_woocommerce_currency(),

            'on_sale' => $product->is_on_sale(),

            'stock_status' => $product->get_stock_status(),

            'stock_quantity' => $product->get_stock_quantity(),

            'manage_stock' => $product->get_manage_stock(),

            'weight' => $product->get_weight(),

            'weight_unit' => get_option(
                'woocommerce_weight_unit',
                'kg'
            ),

            'length' => $product->get_length(),

            'width' => $product->get_width(),

            'height' => $product->get_height(),

            'dimension_unit' => get_option(
                'woocommerce_dimension_unit',
                'cm'
            ),

            'image_id' => $product->get_image_id(),

            'gallery_image_ids' =>
            $product->get_gallery_image_ids(),

            'images' => $this->extract_product_images($product),

            'category_ids' => $product->get_category_ids(),

            'tag_ids' => $product->get_tag_ids(),

            'taxonomy' => $taxonomy,

            'attributes' => $attributes,

            'variation_count' => count($variations),

            'variations' => $variations,

            'created_at' => $product->get_date_created()
                ? $product->get_date_created()->date('Y-m-d H:i:s')
                : null,

            'updated_at' => $product->get_date_modified()
                ? $product->get_date_modified()->date('Y-m-d H:i:s')
                : null,

        );

        return $product_data;
    }


    /**
     * Extract and normalize product attributes.
     *
     * Supports global and custom WooCommerce attributes.
     *
     * @param WC_Product $product WooCommerce product object.
     * @return array|WP_Error
     */
    private function extract_attributes($product)
    {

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

                        return new WP_Error(
                            'asr_attribute_term_not_found',
                            __(
                                'Unable to retrieve a product attribute term.',
                                'ai-shopping-ready'
                            )
                        );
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
     * @param WC_Product $product WooCommerce product object.
     * @return array|WP_Error
     */
    private function extract_variations($product)
    {

        // 1. Initialize variations empty array. each and every extracted variation will be appended into this array.
        $normalized_variations = array();

        // 2. Only variable parent products have variations. This will verifies if recieved product is variable parent product or not.
        if (! $product instanceof WC_Product_Variable) {
            return $normalized_variations;
        }

        // 3. Retrieve child variation IDs.
        $variation_ids = $product->get_children();

        // 4. Process each variation.
        foreach ($variation_ids as $variation_id) {

            // Retrieve the variation object.
            $variation = wc_get_product($variation_id);

            // Validate variation object and parent relationship.
            if (
                ! $variation instanceof WC_Product_Variation ||
                (int) $variation->get_parent_id() !==
                (int) $product->get_id()
            ) {
                return new WP_Error(
                    'asr_invalid_product_variation',
                    __(
                        'Unable to retrieve a valid product variation.',
                        'ai-shopping-ready'
                    )
                );
            }

            // 5. Extract selected variation attributes.
            $attributes = $this->extract_variation_attributes(
                $variation,
                $product
            );

            if (is_wp_error($attributes)) {
                return $attributes;
            }

            // 6. Build normalized variation information.
            $normalized_variations[] = array(

                'id' => (int) $variation->get_id(),

                'parent_id' =>
                (int) $variation->get_parent_id(),

                'sku' => $variation->get_sku('edit'),

                'identifiers' => $this->extract_identifiers($variation),

                'status' => $variation->get_status(),

                'description' => $variation->get_description(),

                'regular_price' =>
                $variation->get_regular_price(),

                'sale_price' => $variation->get_sale_price(),

                'price' => $variation->get_price(),

                'on_sale' => $variation->is_on_sale(),

                'stock_status' =>
                $variation->get_stock_status(),

                'stock_quantity' =>
                $variation->get_stock_quantity(),

                'manage_stock' =>
                $variation->get_manage_stock(),

                'is_virtual' => $variation->is_virtual(),

                'is_downloadable' =>
                $variation->is_downloadable(),

                'weight' => $variation->get_weight(),

                'length' => $variation->get_length(),

                'width' => $variation->get_width(),

                'height' => $variation->get_height(),

                'image_id' =>
                (int) $variation->get_image_id(),

                'own_image_id' =>
                (int) $variation->get_image_id('edit'),

                'image_metadata' =>
                $variation->get_image_id() > 0
                    ? $this->extract_image_metadata(
                        $variation->get_image_id()
                    )
                    : null,

                'attributes' => $attributes,

            );
        }

        // 7. Return normalized variations.
        return $normalized_variations;
    }


    /**
     * Extract selected attributes from a product variation.
     *
     * @param WC_Product_Variation $variation Variation object.
     * @param WC_Product_Variable  $parent    Parent product.
     * @return array|WP_Error
     */
    private function extract_variation_attributes(
        $variation,
        $parent
    ) {

        // 1. Initialize normalized attributes.
        $normalized_attributes = array();

        // 2. Retrieve selected variation attributes.
        $attributes = $variation->get_attributes();

        // 3. Process each selected attribute.
        foreach ($attributes as $name => $value) {

            $raw_value = (string) $value;

            // An empty value represents an "Any" attribute.
            $is_any = '' === $raw_value;

            $display_value = $raw_value;

            // 4. Resolve global attribute term slugs.
            if (
                ! $is_any &&
                taxonomy_exists($name)
            ) {

                $term = get_term_by(
                    'slug',
                    $raw_value,
                    $name
                );

                if (! $term instanceof WP_Term) {

                    return new WP_Error(
                        'asr_variation_attribute_term_not_found',
                        __(
                            'Unable to resolve a variation attribute.',
                            'ai-shopping-ready'
                        )
                    );
                }

                $display_value = $term->name;
            }

            // 5. Build standardized attribute information.
            $normalized_attributes[] = array(

                'name' => $name,

                'label' => wc_attribute_label(
                    $name,
                    $parent
                ),

                'raw_value' => $raw_value,

                'value' => $display_value,

                'is_any' => $is_any,

            );
        }

        // 6. Return selected attributes.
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
     * Extract metadata for a WordPress image attachment.
     *
     * @param int $image_id Image attachment ID.
     * @return array
     */
    private function extract_image_metadata($image_id)
    {

        // 1. Normalize the attachment ID. This will converts image_id into a non-negative integer.
        $image_id = absint($image_id);

        // 2. Initialize standardized image metadata.
        $image_data = array(

            'id'              => $image_id,
            'exists'          => false,
            'is_image'        => false,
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

        // 12. Return standardized metadata.
        return $image_data;
    }


    /**
     * Extract featured and gallery image information.
     *
     * @param WC_Product $product WooCommerce product object.
     * @return array
     */
    private function extract_product_images($product)
    {

        // 1. Retrieve featured image ID.
        $featured_image_id = absint(
            $product->get_image_id()
        );

        // 2. Retrieve gallery image IDs.
        $gallery_image_ids = array_map(
            'absint',
            $product->get_gallery_image_ids()
        );

        // 3. Remove invalid and duplicate gallery IDs.
        $gallery_image_ids = array_values(
            array_unique(
                array_filter($gallery_image_ids)
            )
        );

        // 4. Initialize image containers.
        $featured_image = null;

        $gallery_images = array();

        $image_cache = array();

        // 5. Extract featured image metadata.
        if ($featured_image_id > 0) {

            $featured_image =
                $this->extract_image_metadata(
                    $featured_image_id
                );

            $image_cache[$featured_image_id] =
                $featured_image;
        }

        // 6. Extract gallery image metadata.
        foreach ($gallery_image_ids as $image_id) {

            if (! isset($image_cache[$image_id])) {

                $image_cache[$image_id] =
                    $this->extract_image_metadata(
                        $image_id
                    );
            }

            $gallery_images[] =
                $image_cache[$image_id];
        }

        // 7. Count unique assigned image IDs.
        $unique_image_ids = $gallery_image_ids;

        if ($featured_image_id > 0) {

            $unique_image_ids[] = $featured_image_id;
        }

        $unique_image_ids = array_unique(
            $unique_image_ids
        );

        // 8. Build standardized image information.
        $images = array(

            'has_featured_image' =>
            $featured_image_id > 0,

            'gallery_count' =>
            count($gallery_images),

            'unique_image_count' =>
            count($unique_image_ids),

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

        // 9. Return normalized image information.
        return $images;
    }


    /**
     * Extract standardized product taxonomy information.
     *
     * @param WC_Product $product WooCommerce product object.
     * @return array|WP_Error
     */
    private function extract_taxonomy($product)
    {

        // 1. Retrieve product categories.
        $categories =
            $this->product_taxonomy
            ->get_product_categories($product);

        // 2. Handle category extraction errors.
        if (is_wp_error($categories)) {
            return $categories;
        }

        // 3. Retrieve product tags.
        $tags =
            $this->product_taxonomy
            ->get_product_tags($product);

        // 4. Handle tag extraction errors.
        if (is_wp_error($tags)) {
            return $tags;
        }

        // 5. Validate the returned data structure.
        if (
            ! is_array($categories) ||
            ! is_array($tags)
        ) {

            return new WP_Error(
                'asr_invalid_taxonomy_data',
                __(
                    'Unable to retrieve valid product taxonomy data.',
                    'ai-shopping-ready'
                )
            );
        }

        // 6. Normalize array indexes.
        $categories = array_values($categories);

        $tags = array_values($tags);

        // 7. Build standardized taxonomy information.
        $taxonomy = array(

            'categories' => $categories,

            'tags' => $tags,

            'category_count' => count($categories),

            'tag_count' => count($tags),

            'has_categories' => ! empty($categories),

            'has_tags' => ! empty($tags),

        );

        // 8. Return standardized taxonomy data.
        return $taxonomy;
    }
}
