<?php

/** Temporary WooCommerce fixtures for local CLI regression tests only. */
if (PHP_SAPI !== 'cli' || !defined('ABSPATH')) {
    exit;
}

final class ASR_Test_Fixtures
{
    public $ids = [];
    public $prefix;
    public $sku;
    public $variation_skus = [];
    public $categories = [];
    private $created = [];
    private $terms = [];
    private $scope;
    private $block_http;
    private $cleaned = false;
    private $baseline = [];

    public function __construct()
    {
        // Require explicit opt-in and a loopback WordPress site.
        $host = wp_parse_url(home_url(), PHP_URL_HOST);
        if (getenv('ASR_ALLOW_TEST_FIXTURES') !== '1' || !in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)) {
            throw new RuntimeException('Local fixture execution requires ASR_ALLOW_TEST_FIXTURES=1 and a loopback site.');
        }
        if (!class_exists('WC_Product_Simple')) {
            throw new RuntimeException('WooCommerce unavailable.');
        }
        $this->prefix = 'asrfixture' . bin2hex(random_bytes(8));
        $this->sku = $this->prefix . '-parent-0245';
        $this->variation_skus = [$this->prefix . '-variant-one', $this->prefix . '-variant-two'];
        $this->baseline = $this->catalogue();
        // Prevent WordPress HTTP API calls during fixture creation and tests.
        $this->block_http = static function () {
            return new WP_Error('asr_fixture_http_blocked', 'HTTP disabled during fixture tests.');
        };
        add_filter('pre_http_request', $this->block_http, PHP_INT_MAX);
        register_shutdown_function(function () {
            if (!$this->cleaned) {
                try {
                    $this->cleanup();
                } catch (Throwable $e) {
                    fwrite(STDERR, "Fixture cleanup failed: {$this->prefix}\n");
                }
            }
        });
    }

    private function catalogue(): array
    {
        $ids = get_posts(['post_type' => 'product', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC', 'suppress_filters' => true]);
        return array_map('intval', $ids);
    }

    private function save($product): int
    {
        // Track the ID even if a later save hook throws.
        try {
            $id = $product->save();
        } finally {
            if ($product->get_id() > 0) {
                $this->created[] = $product->get_id();
            }
        }
        if (!$id) {
            throw new RuntimeException('Fixture save failed.');
        }
        return (int) $id;
    }

    public function create(): void
    {
        foreach (['laptop', 'macbook'] as $label) {
            $slug = $this->prefix . '-' . $label;
            $term = wp_insert_term($slug, 'product_cat', ['slug' => $slug]);
            if (is_wp_error($term)) {
                throw new RuntimeException($term->get_error_code());
            }
            $this->terms[] = (int) $term['term_id'];
            $this->categories[$label] = $slug;
        }
        for ($i = 0; $i < 7; $i++) {
            $p = $i === 2 ? new WC_Product_Variable() : new WC_Product_Simple();
            $p->set_name($this->prefix . ($i === 0 ? ' MacBook' : ' Product ' . ($i + 1)));
            $p->set_status('publish');
            $p->set_catalog_visibility('visible');
            $p->set_sku($i === 0 ? $this->sku : $this->prefix . '-p' . $i);
            $p->set_manage_stock(false);
            $p->set_stock_status(in_array($i, [1, 4], true) ? 'outofstock' : 'instock');
            if ($i === 0) {
                $p->set_category_ids($this->terms);
            }
            if ($i === 2) {
                $p->set_category_ids([$this->terms[0]]);
                $attribute = new WC_Product_Attribute();
                $attribute->set_name('Size');
                $attribute->set_options(['Small', 'Large']);
                $attribute->set_visible(true);
                $attribute->set_variation(true);
                $p->set_attributes([$attribute]);
            } else {
                $p->set_regular_price('100');
            }
            $id = $this->save($p);
            $this->ids[] = $id;
            if ($i === 2) {
                foreach (['Small', 'Large'] as $j => $size) {
                    $v = new WC_Product_Variation();
                    $v->set_parent_id($id);
                    $v->set_status('publish');
                    $v->set_sku($this->variation_skus[$j]);
                    $v->set_attributes(['size' => $size]);
                    $v->set_regular_price('100');
                    $v->set_manage_stock(false);
                    $v->set_stock_status('instock');
                    $this->save($v);
                }
                WC_Product_Variable::sync($id);
            }
        }
        // Scope WooCommerce collection queries without changing search or filter logic.
        $ids = $this->ids;
        $this->scope = static function ($query) use ($ids) {
            $existing = $query['post__in'] ?? [];
            $allowed = $existing ? array_values(array_intersect($ids, (array)$existing)) : $ids;
            $query['post__in'] = $allowed ?: [0];
            return $query;
        };
        add_filter('woocommerce_product_data_store_cpt_get_products_query', $this->scope, 1);
    }

    public function cleanup(): void
    {
        if ($this->cleaned) {
            return;
        }
        if ($this->scope) {
            remove_filter('woocommerce_product_data_store_cpt_get_products_query', $this->scope, 1);
        }
        $errors = [];
        // Delete children before parents; never delete by search or category.
        foreach (array_reverse(array_unique($this->created)) as $id) {
            try {
                if (get_post($id)) {
                    wp_delete_post($id, true);
                }
                if (get_post($id)) {
                    $errors[] = 'product:' . $id;
                }
            } catch (Throwable $e) {
                $errors[] = 'product:' . $id;
            }
        }
        foreach ($this->terms as $id) {
            try {
                wp_delete_term($id, 'product_cat');
                if (term_exists($id, 'product_cat')) {
                    $errors[] = 'term:' . $id;
                }
            } catch (Throwable $e) {
                $errors[] = 'term:' . $id;
            }
        }
        remove_filter('pre_http_request', $this->block_http, PHP_INT_MAX);
        if ($this->catalogue() !== $this->baseline) {
            $errors[] = 'catalogue_changed';
        }
        $this->cleaned = !$errors;
        if ($errors) {
            throw new RuntimeException('Cleanup verification failed: ' . implode(', ', $errors));
        }
    }
}
