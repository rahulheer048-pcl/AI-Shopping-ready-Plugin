<?php

/**
 * Handles WooCommerce product categories and tags.
 *
 * @package AI_Shopping_Ready
 */

if (! defined('ABSPATH')) {
    exit;
}

class ASR_Product_Taxonomy
{

    /**
     * Validate a WooCommerce product before taxonomy extraction.
     *
     * @param mixed $product Product object.
     * @return true|WP_Error
     */
    private function validate_product($product)
    {

        // Validate the WooCommerce product object.
        if (! $product instanceof WC_Product) {

            return new WP_Error(
                'asr_invalid_product',
                __(
                    'Invalid WooCommerce product.',
                    'ai-shopping-ready'
                )
            );
        }

        // Retrieve the product ID.
        $product_id = $product->get_id();

        // Validate the product ID.
        if (! is_int($product_id) || $product_id <= 0) {

            return new WP_Error(
                'asr_invalid_product_id',
                __(
                    'A valid saved WooCommerce product is required.',
                    'ai-shopping-ready'
                )
            );
        }

        return true;
    }

    /**
     * Validate taxonomy extraction input.
     *
     * @param mixed $term_ids Assigned term IDs.
     * @param mixed $taxonomy Taxonomy name.
     * @return true|WP_Error
     */
    private function validate_taxonomy_input(
        $term_ids,
        $taxonomy
    ) {

        // Validate the assigned term collection.
        if (! is_array($term_ids)) {

            return new WP_Error(
                'asr_invalid_term_collection',
                __(
                    'Taxonomy term IDs must be provided as an array.',
                    'ai-shopping-ready'
                )
            );
        }

        // Define supported product taxonomies.
        $supported_taxonomies = array(
            'product_cat',
            'product_tag',
        );

        // Validate the requested taxonomy.
        if (
            ! is_string($taxonomy) ||
            ! in_array(
                $taxonomy,
                $supported_taxonomies,
                true
            )
        ) {

            return new WP_Error(
                'asr_unsupported_taxonomy',
                __(
                    'The requested product taxonomy is not supported.',
                    'ai-shopping-ready'
                )
            );
        }

        // Verify that the taxonomy is registered.
        if (! taxonomy_exists($taxonomy)) {

            return new WP_Error(
                'asr_taxonomy_not_registered',
                __(
                    'The requested product taxonomy is not registered.',
                    'ai-shopping-ready'
                )
            );
        }

        return true;
    }

    /**
     * Normalize a valid positive taxonomy term ID.
     *
     * @param mixed $term_id Raw taxonomy term ID.
     * @return int Valid term ID or zero.
     */
    private function normalize_term_id($term_id): int
    {

        // Accept positive integer IDs.
        if (is_int($term_id)) {

            return $term_id > 0 ? $term_id : 0;
        }

        // Reject unsupported types and malformed strings.
        if (
            ! is_string($term_id) ||
            ! preg_match('/^[1-9][0-9]*$/D', $term_id)
        ) {

            return 0;
        }

        // Validate the integer range before conversion.
        $validated_id = filter_var(
            $term_id,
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
     * Normalize a parent reference: zero is root, minus one is invalid.
     *
     * @param mixed $parent_id Raw parent reference.
     * @return int
     */
    private function normalize_parent_id($parent_id): int
    {
        if (0 === $parent_id || '0' === $parent_id) {
            return 0;
        }

        $normalized = $this->normalize_term_id($parent_id);
        return $normalized > 0 ? $normalized : -1;
    }

    /**
     * Extract the hierarchy of a product category.
     *
     * @param WP_Term $term Product category term.
     * @return array
     */
    private function extract_category_hierarchy(
        WP_Term $term
    ): array {

        $ancestor_ids   = array();
        $ancestor_names = array();

        $category_id = (int) $term->term_id;
        $parent_id   = $this->normalize_parent_id($term->parent);

        $is_complete    = true;
        $hierarchy_error = null;

        // Track visited IDs to prevent circular relationships.
        $visited_ids = array(
            $category_id => true,
        );

        // Traverse the category hierarchy.
        while (0 !== $parent_id) {

            // Reject malformed parent references.
            if ($parent_id < 0) {

                $is_complete = false;
                $hierarchy_error = 'invalid_parent_id';

                break;
            }

            // Prevent circular category relationships.
            if (isset($visited_ids[$parent_id])) {

                $is_complete = false;
                $hierarchy_error = 'circular_relationship';

                break;
            }

            $visited_ids[$parent_id] = true;

            // Retrieve the parent category.
            $parent_term = get_term(
                $parent_id,
                'product_cat'
            );

            // Handle parent lookup errors.
            if (is_wp_error($parent_term)) {

                $is_complete = false;
                $hierarchy_error = 'parent_lookup_failed';

                break;
            }

            // Validate the resolved parent category.
            if (
                ! $parent_term instanceof WP_Term ||
                'product_cat' !== $parent_term->taxonomy ||
                $parent_id !== (int) $parent_term->term_id
            ) {

                $is_complete = false;
                $hierarchy_error = 'parent_not_found';

                break;
            }

            // Store successfully resolved ancestor data.
            $ancestor_ids[] = (int) $parent_term->term_id;

            $ancestor_names[] = $parent_term->name;

            // Continue towards the root category.
            $parent_id = $this->normalize_parent_id($parent_term->parent);
        }

        // Convert parent-to-root order into root-to-parent order.
        $ancestor_ids = array_reverse($ancestor_ids);

        $ancestor_names = array_reverse($ancestor_names);

        // Build the category path.
        $path_names = $ancestor_names;

        $path_names[] = $term->name;

        return array(
            'ancestor_ids'          => $ancestor_ids,
            'ancestor_names'        => $ancestor_names,
            'hierarchy_depth'       => count($ancestor_ids),
            'category_path'         => implode(
                ' > ',
                $path_names
            ),
            'is_hierarchy_complete' => $is_complete,
            'hierarchy_error'       => $hierarchy_error,
        );
    }


    /**
     * Get categories assigned to a product.
     *
     * @param WC_Product $product WooCommerce product object.
     * @return array|WP_Error
     */
    public function get_product_categories($product)
    {
        $result = $this->get_product_categories_detailed($product);
        return is_wp_error($result) ? $result : $result['terms'];
    }

    /**
     * Retrieve product categories with reference integrity summary.
     *
     * @param WC_Product $product WooCommerce product object.
     * @return array|WP_Error
     */
    public function get_product_categories_detailed($product)
    {

        // Validate the product.
        $validation = $this->validate_product($product);

        if (is_wp_error($validation)) {
            return $validation;
        }

        // Retrieve assigned category IDs.
        $category_ids = $product->get_category_ids();

        // Retrieve standardized category information.
        return $this->get_taxonomy_terms(
            $category_ids,
            'product_cat',
            $product->get_id()
        );
    }

    /**
     * Get tags assigned to a product.
     *
     * @param WC_Product $product WooCommerce product object.
     * @return array|WP_Error
     */
    public function get_product_tags($product)
    {
        $result = $this->get_product_tags_detailed($product);
        return is_wp_error($result) ? $result : $result['terms'];
    }

    /**
     * Retrieve product tags with reference integrity summary.
     *
     * @param WC_Product $product WooCommerce product object.
     * @return array|WP_Error
     */
    public function get_product_tags_detailed($product)
    {

        // Validate the product.
        $validation = $this->validate_product($product);

        if (is_wp_error($validation)) {
            return $validation;
        }

        // Retrieve assigned tag IDs.
        $tag_ids = $product->get_tag_ids();

        // Retrieve standardized tag information.
        return $this->get_taxonomy_terms(
            $tag_ids,
            'product_tag',
            $product->get_id()
        );
    }


    /**
     * Retrieve and format taxonomy terms.
     *
     * @param array  $term_ids Assigned term IDs.
     * @param string $taxonomy Taxonomy name.
     * @param int    $product_id Current product ID.
     * @return array|WP_Error
     */
    private function get_taxonomy_terms(
        $term_ids,
        $taxonomy,
        int $product_id
    ) {

        // Validate taxonomy extraction input.
        $validation = $this->validate_taxonomy_input(
            $term_ids,
            $taxonomy
        );

        if (is_wp_error($validation)) {
            return $validation;
        }

        // Initialize formatted terms.
        $formatted_terms = array();
        $invalid_id_count = 0;
        $duplicate_count = 0;
        $unresolved_ids = array();
        $resolved_ids = array();
        $issues = array();
        $lookup_failed_ids = array();
        $context = array(
            'product_id' => $product_id,
            'taxonomy' => $taxonomy,
        );
        $field = 'product_cat' === $taxonomy ? 'category_ids' : 'tag_ids';

        // Track normalized IDs already processed.
        $processed_term_ids = array();

        // Retrieve the configured default product category.

        $default_category_id = 0;

        if ('product_cat' === $taxonomy) {

            $default_category_id = $this->normalize_term_id(
                get_option('default_product_cat', 0)
            );
        }

        // Process assigned taxonomy terms.
        foreach ($term_ids as $raw_term_id) {

            // Normalize the assigned term ID.
            $term_id = $this->normalize_term_id(
                $raw_term_id
            );

            // Skip malformed term IDs.
            if (0 === $term_id) {
                $invalid_id_count++;
                continue;
            }

            // Prevent duplicate term processing.
            if (isset($processed_term_ids[$term_id])) {
                $duplicate_count++;
                continue;
            }

            $processed_term_ids[$term_id] = true;

            // Retrieve the term from the expected taxonomy.
            $term = get_term(
                $term_id,
                $taxonomy
            );

            // Preserve other terms when an individual lookup fails.
            if (is_wp_error($term)) {
                if ('invalid_taxonomy' === $term->get_error_code()) {
                    return $term;
                }
                $unresolved_ids[] = $term_id;
                $lookup_failed_ids[] = $term_id;
                $issues[] = $this->build_taxonomy_issue(
                    'asr_taxonomy_lookup_failed',
                    $field,
                    __('A taxonomy term lookup failed.', 'ai-shopping-ready'),
                    array_merge($context, array('term_id' => $term_id, 'error_code' => $term->get_error_code()))
                );
                continue;
            }

            // Skip unresolved or unexpected term objects.
            if (! $term instanceof WP_Term) {
                $unresolved_ids[] = $term_id;
                continue;
            }

            // Verify the resolved taxonomy and term identity.
            if (
                $taxonomy !== $term->taxonomy ||
                $term_id !== (int) $term->term_id
            ) {
                $unresolved_ids[] = $term_id;
                continue;
            }

            // Retrieve the term URL.
            $hierarchy = 'product_cat' === $taxonomy
                ? $this->extract_category_hierarchy($term)
                : null;
            $term_link = null !== $hierarchy && ! $hierarchy['is_hierarchy_complete']
                ? '' : get_term_link($term);

            // Preserve term information when URL resolution fails.
            if (
                is_wp_error($term_link) ||
                ! is_string($term_link) || '' === trim($term_link)
            ) {
                if (null === $hierarchy || $hierarchy['is_hierarchy_complete']) {
                    $issues[] = $this->build_taxonomy_issue(
                        'asr_taxonomy_url_failed',
                        $field,
                        __('A taxonomy term URL could not be resolved.', 'ai-shopping-ready'),
                        array_merge($context, array('term_id' => $term_id))
                    );
                }
                $term_link = '';
            }


            // Build standardized term information.
            $formatted_term = array(
                'id'          => (int) $term->term_id,
                'name'        => $term->name,
                'slug'        => $term->slug,
                'description' => $term->description,
                'parent_id'   => $this->normalize_parent_id($term->parent),
                'url'         => $term_link,
            );

            // Add category-specific information.
            if ('product_cat' === $taxonomy) {

                // Report an incomplete category hierarchy.
                if (! $hierarchy['is_hierarchy_complete']) {
                    $issues[] = $this->build_taxonomy_issue(
                        'asr_category_hierarchy_incomplete',
                        $field,
                        __('A category hierarchy could not be fully resolved.', 'ai-shopping-ready'),
                        array_merge($context, array('term_id' => $term_id, 'reason' => $hierarchy['hierarchy_error']))
                    );
                }

                // Merge hierarchy information.
                $formatted_term = array_merge(
                    $formatted_term,
                    $hierarchy
                );

                // Identify the configured default category.
                $formatted_term['is_default_category'] =
                    $default_category_id > 0 &&
                    $default_category_id === (int) $term->term_id;
            }

            // Append the standardized term record.
            $formatted_terms[] = $formatted_term;
            $resolved_ids[] = $term_id;
        }

        if ($invalid_id_count > 0) {
            $issues[] = $this->build_taxonomy_issue(
                'asr_invalid_taxonomy_id',
                $field,
                __('Invalid taxonomy IDs detected.', 'ai-shopping-ready'),
                array_merge($context, array('invalid_id_count' => $invalid_id_count))
            );
        }
        if ($duplicate_count > 0) {
            $issues[] = $this->build_taxonomy_issue(
                'asr_duplicate_taxonomy_id',
                $field,
                __('Duplicate taxonomy IDs detected.', 'ai-shopping-ready'),
                array_merge($context, array('duplicate_count' => $duplicate_count))
            );
        }
        // Lookup failures already have their own warnings.
        $missing_ids = array_values(array_diff($unresolved_ids, $lookup_failed_ids));
        if (! empty($missing_ids)) {
            $issues[] = $this->build_taxonomy_issue(
                'asr_unresolved_taxonomy_term',
                $field,
                __('Assigned taxonomy terms could not be resolved.', 'ai-shopping-ready'),
                array_merge($context, array('unresolved_ids' => $missing_ids))
            );
        }

        return array(
            'terms' => $formatted_terms,
            'issues' => $issues,
            'summary' => array(
                'assigned_count'     => count($term_ids),
                'valid_unique_count' => count($processed_term_ids),
                'resolved_count'     => count($resolved_ids),
                'unresolved_count'   => count($unresolved_ids),
                'invalid_id_count'   => $invalid_id_count,
                'duplicate_count'    => $duplicate_count,
                'assigned_ids'       => array_keys($processed_term_ids),
                'resolved_ids'       => $resolved_ids,
                'unresolved_ids'     => $unresolved_ids,
                'is_complete'        => 0 === $invalid_id_count &&
                    0 === $duplicate_count && empty($unresolved_ids),
            ),
        );
    }

    /**
     * Build a recoverable taxonomy extraction warning.
     *
     * @param string $code Issue code.
     * @param string $field Affected product field.
     * @param string $message Human-readable warning.
     * @param array  $context Product and taxonomy context.
     * @return array
     */
    private function build_taxonomy_issue(
        string $code,
        string $field,
        string $message,
        array $context
    ): array {
        return array(
            'issue_code' => $code,
            'field_name' => $field,
            'severity' => 'warning',
            'message' => $message,
            'recommendation' => __('Review the assigned product taxonomy and its configuration.', 'ai-shopping-ready'),
            'context' => $context,
        );
    }
}
