<?php

/**
 * AI Shopping Ready dashboard view.
 *
 * @package AI_Shopping_Ready
 */

if (! defined('ABSPATH')) {
    exit;
}

?>

<div class="wrap asr-dashboard">

    <div class="asr-dashboard-header">

        <div>
            <h1><?php esc_html_e('AI Shopping Ready', 'ai-shopping-ready'); ?></h1>

            <p>
                <?php
                esc_html_e(
                    'Manage your WooCommerce product data and AI shopping readiness.',
                    'ai-shopping-ready'
                );
                ?>
            </p>
        </div>

        <span class="asr-version">
            <?php echo esc_html('Version ' . ASR_VERSION); ?>
        </span>

    </div>

    <!-- Dashboard Cards -->

    <div class="asr-dashboard-cards">

        <div class="asr-card">
            <h3><?php esc_html_e('Total Products', 'ai-shopping-ready'); ?></h3>
            <p class="asr-card-value">
                <?php echo esc_html($total_products); ?>
            </p>
            <span><?php esc_html_e('WooCommerce products', 'ai-shopping-ready'); ?></span>
        </div>

        <div class="asr-card">
            <h3><?php esc_html_e('Products Analyzed', 'ai-shopping-ready'); ?></h3>
            <p class="asr-card-value">--</p>
            <span><?php esc_html_e('Analysis not started', 'ai-shopping-ready'); ?></span>
        </div>

        <div class="asr-card">
            <h3><?php esc_html_e('Products Optimized', 'ai-shopping-ready'); ?></h3>
            <p class="asr-card-value">--</p>
            <span><?php esc_html_e('Optimization not started', 'ai-shopping-ready'); ?></span>
        </div>

    </div>

    <!-- Product Listing -->

    <div class="asr-dashboard-section">

        <h2><?php esc_html_e('WooCommerce Products', 'ai-shopping-ready'); ?></h2>

        <?php
        $product_categories = get_terms(
            array(
                'taxonomy'   => 'product_cat',
                'hide_empty' => false,
            )
        );
        ?>

        <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="asr-product-filters">

            <input
                type="hidden"
                name="page"
                value="ai-shopping-ready">

            <input
                type="search"
                name="asr_search"
                placeholder="Search by product name or SKU..."
                value="<?php echo esc_attr($search_query); ?>">

            <select name="asr_stock_status">
                <option value="">All Stock Statuses</option>
                <option value="instock" <?php selected($stock_status, 'instock'); ?>>
                    In Stock
                </option>
                <option value="outofstock" <?php selected($stock_status, 'outofstock'); ?>>
                    Out of Stock
                </option>
                <option value="onbackorder" <?php selected($stock_status, 'onbackorder'); ?>>
                    On Backorder
                </option>
            </select>

            <select name="asr_category">
                <option value="0">All Categories</option>

                <?php if (! is_wp_error($product_categories) && ! empty($product_categories)) : ?>
                    <?php foreach ($product_categories as $category) : ?>
                        <option
                            value="<?php echo esc_attr($category->term_id); ?>"
                            <?php selected($category_id, $category->term_id); ?>>
                            <?php echo esc_html($category->name); ?>
                        </option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>

            <button type="submit" class="button button-primary">
                Apply Filters
            </button>

            <a
                href="<?php echo esc_url(admin_url('admin.php?page=ai-shopping-ready')); ?>"
                class="button">
                Reset Filters
            </a>

        </form>

        <?php if (! class_exists('WooCommerce') || ! function_exists('WC')) : ?>

            <p>
                <?php esc_html_e('Please activate WooCommerce to view your products.', 'ai-shopping-ready'); ?>
            </p>

        <?php elseif (empty($products)) : ?>

            <p>
                <?php esc_html_e('No products found in your WooCommerce store.', 'ai-shopping-ready'); ?>
            </p>

        <?php else : ?>

            <div class="asr-products-table-wrapper">

                <table class="widefat striped asr-products-table">

                    <thead>
                        <tr>
                            <th><?php esc_html_e('Image', 'ai-shopping-ready'); ?></th>
                            <th><?php esc_html_e('Product Name', 'ai-shopping-ready'); ?></th>
                            <th><?php esc_html_e('SKU', 'ai-shopping-ready'); ?></th>
                            <th><?php esc_html_e('Price', 'ai-shopping-ready'); ?></th>
                            <th><?php esc_html_e('Stock Status', 'ai-shopping-ready'); ?></th>
                            <th><?php esc_html_e('Action', 'ai-shopping-ready'); ?></th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($products as $product) : ?>

                            <tr>

                                <td>
                                    <?php if (! empty($product['image_url'])) : ?>
                                        <img
                                            src="<?php echo esc_url($product['image_url']); ?>"
                                            alt="<?php echo esc_attr($product['name']); ?>"
                                            width="50"
                                            height="50">
                                    <?php else : ?>
                                        <span><?php esc_html_e('No image', 'ai-shopping-ready'); ?></span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <strong><?php echo esc_html($product['name']); ?></strong>
                                </td>

                                <td>
                                    <?php echo esc_html($product['sku'] ? $product['sku'] : '—'); ?>
                                </td>

                                <td>
                                    <?php
                                    echo wp_kses_post(
                                        wc_price((float) $product['price'])
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo esc_html(
                                        ucwords(str_replace('_', ' ', $product['stock_status']))
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php if (! empty($product['edit_url'])) : ?>
                                        <a
                                            href="<?php echo esc_url($product['edit_url']); ?>"
                                            class="button button-small">
                                            <?php esc_html_e('View / Edit', 'ai-shopping-ready'); ?>
                                        </a>
                                    <?php endif; ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <!-- Pagination -->

            <?php if ($total_pages > 1) : ?>

                <div class="asr-pagination">

                    <?php if ($current_page > 1) : ?>
                        <a
                            class="button"
                            href="<?php echo esc_url(add_query_arg('paged', $current_page - 1)); ?>">
                            <?php esc_html_e('Previous', 'ai-shopping-ready'); ?>
                        </a>
                    <?php endif; ?>

                    <span>
                        <?php
                        printf(
                            /* translators: 1: current page, 2: total pages */
                            esc_html__('Page %1$d of %2$d', 'ai-shopping-ready'),
                            absint($current_page),
                            absint($total_pages)
                        );
                        ?>
                    </span>

                    <?php if ($current_page < $total_pages) : ?>
                        <a
                            class="button"
                            href="<?php echo esc_url(add_query_arg('paged', $current_page + 1)); ?>">
                            <?php esc_html_e('Next', 'ai-shopping-ready'); ?>
                        </a>
                    <?php endif; ?>

                </div>

            <?php endif; ?>

        <?php endif; ?>

    </div>

    <!-- Getting Started -->

    <div class="asr-dashboard-section">

        <h2><?php esc_html_e('Getting Started', 'ai-shopping-ready'); ?></h2>

        <p>
            <?php
            esc_html_e(
                'Your WooCommerce products are now available in AI Shopping Ready. Product analysis and optimization will be available in upcoming stages.',
                'ai-shopping-ready'
            );
            ?>
        </p>

    </div>

</div>