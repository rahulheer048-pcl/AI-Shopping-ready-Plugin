
<?php

/**
 * AI Shopping Ready dashboard view.
 *
 * @package AI_Shopping_Ready
 */

if (! defined('ABSPATH')) {
    exit;
}

// Retrieve available product categories.
$categories = $woocommerce_available
    ? get_terms(
        array(
            'taxonomy' => 'product_cat',
            'hide_empty' => false,
        )
    )
    : array();

if (is_wp_error($categories)) {
    $categories = array();
}

// Prepare the dashboard URL.
$dashboard_url = admin_url(
    'admin.php?page=ai-shopping-ready'
);

// Preserve active filters during pagination.
$pagination_args = array(
    'page' => 'ai-shopping-ready',
);

if ('' !== $search) {
    $pagination_args['asr_search'] = $search;
}

if ('' !== $stock_status) {
    $pagination_args['asr_stock_status'] =
        $stock_status;
}

if ($category_id > 0) {
    $pagination_args['asr_category'] =
        $category_id;
}

// Determine whether AI statistics are available.
$statistics_available =
    $can_access_ai &&
    $woocommerce_available &&
    ! $ai_statistics_error &&
    null !== $ai_statistics['eligible_products'];

?>

<div class="wrap asr-dashboard">

    <!-- Dashboard header. -->
    <div class="asr-dashboard-header">

        <div>

            <h1>
                <?php esc_html_e(
                    'AI Shopping Ready',
                    'ai-shopping-ready'
                ); ?>
            </h1>

            <p>
                <?php esc_html_e(
                    'Analyze and improve your WooCommerce product information for AI shopping platforms.',
                    'ai-shopping-ready'
                ); ?>
            </p>

        </div>

        <span class="asr-version">
            <?php echo esc_html(
                'v' . ASR_VERSION
            ); ?>
        </span>

    </div>

    <!-- Global AJAX feedback container. -->
    <div
        id="asr-dashboard-notice"
        class="asr-dashboard-notice"
        role="status"
        aria-live="polite"
        hidden
    ></div>

    <?php if (! $woocommerce_available) : ?>

        <div class="notice notice-warning inline">
            <p>
                <?php esc_html_e(
                    'WooCommerce is required to use product analysis functionality.',
                    'ai-shopping-ready'
                ); ?>
            </p>
        </div>

    <?php endif; ?>

    <?php if (! $can_access_ai) : ?>

        <div class="notice notice-warning inline">
            <p>
                <?php esc_html_e(
                    'You do not have permission to access AI analysis functionality.',
                    'ai-shopping-ready'
                ); ?>
            </p>
        </div>

    <?php endif; ?>

    <?php if ($ai_statistics_error) : ?>

        <div class="notice notice-error inline">
            <p>
                <?php esc_html_e(
                    'AI dashboard statistics could not be retrieved.',
                    'ai-shopping-ready'
                ); ?>
            </p>
        </div>

    <?php endif; ?>

    <!-- AI dashboard statistics. -->
    <div class="asr-cards asr-ai-statistics">

        <!-- Eligible products. -->
        <div class="asr-card">

            <h3>
                <?php esc_html_e(
                    'Eligible Products',
                    'ai-shopping-ready'
                ); ?>
            </h3>

            <div
                class="asr-card-value"
                id="asr-stat-eligible"
            >
                <?php echo esc_html(
                    $statistics_available
                        ? number_format_i18n(
                            $ai_statistics['eligible_products']
                        )
                        : '—'
                ); ?>
            </div>

            <p>
                <?php esc_html_e(
                    'Products eligible for AI analysis',
                    'ai-shopping-ready'
                ); ?>
            </p>

        </div>

        <!-- Analyzed products. -->
        <div class="asr-card">

            <h3>
                <?php esc_html_e(
                    'AI Analyzed',
                    'ai-shopping-ready'
                ); ?>
            </h3>

            <div
                class="asr-card-value"
                id="asr-stat-analyzed"
            >
                <?php echo esc_html(
                    $statistics_available
                        ? number_format_i18n(
                            $ai_statistics['analyzed_products']
                        )
                        : '—'
                ); ?>
            </div>

            <p>
                <span id="asr-stat-pending">
                    <?php echo esc_html(
                        $statistics_available
                            ? number_format_i18n(
                                $ai_statistics['pending_products']
                            )
                            : '—'
                    ); ?>
                </span>

                <?php esc_html_e(
                    'products awaiting analysis',
                    'ai-shopping-ready'
                ); ?>
            </p>

        </div>

        <!-- Average AI score. -->
        <div class="asr-card">

            <h3>
                <?php esc_html_e(
                    'Average AI Score',
                    'ai-shopping-ready'
                ); ?>
            </h3>

            <div
                class="asr-card-value"
                id="asr-stat-average"
            >
                <?php echo esc_html(
                    $statistics_available &&
                    null !== $ai_statistics['average_score']
                        ? number_format_i18n(
                            $ai_statistics['average_score'],
                            2
                        ) . '/100'
                        : '—'
                ); ?>
            </div>

            <p>
                <?php esc_html_e(
                    'Based on the latest completed analyses',
                    'ai-shopping-ready'
                ); ?>
            </p>

        </div>

        <!-- Future optimization statistics. -->
        <div class="asr-card">

            <h3>
                <?php esc_html_e(
                    'Products Optimized',
                    'ai-shopping-ready'
                ); ?>
            </h3>

            <div class="asr-card-value">
                —
            </div>

            <p>
                <?php esc_html_e(
                    'Optimization module coming soon',
                    'ai-shopping-ready'
                ); ?>
            </p>

        </div>

    </div>

    <!-- WooCommerce product listing. -->
    <div class="asr-section">

        <h2>
            <?php esc_html_e(
                'WooCommerce Products',
                'ai-shopping-ready'
            ); ?>
        </h2>

        <?php if ($woocommerce_available) : ?>

            <!-- Product filters. -->
            <form
                method="get"
                action="<?php echo esc_url(
                    admin_url('admin.php')
                ); ?>"
                class="asr-filters"
            >

                <input
                    type="hidden"
                    name="page"
                    value="ai-shopping-ready"
                >

                <!-- Product search. -->
                <input
                    type="search"
                    name="asr_search"
                    value="<?php echo esc_attr($search); ?>"
                    placeholder="<?php esc_attr_e(
                        'Search by name or SKU',
                        'ai-shopping-ready'
                    ); ?>"
                    aria-label="<?php esc_attr_e(
                        'Search products',
                        'ai-shopping-ready'
                    ); ?>"
                >

                <!-- Stock status filter. -->
                <select
                    name="asr_stock_status"
                    aria-label="<?php esc_attr_e(
                        'Filter by stock status',
                        'ai-shopping-ready'
                    ); ?>"
                >

                    <option value="">
                        <?php esc_html_e(
                            'All stock statuses',
                            'ai-shopping-ready'
                        ); ?>
                    </option>

                    <option
                        value="instock"
                        <?php selected(
                            $stock_status,
                            'instock'
                        ); ?>
                    >
                        <?php esc_html_e(
                            'In stock',
                            'ai-shopping-ready'
                        ); ?>
                    </option>

                    <option
                        value="outofstock"
                        <?php selected(
                            $stock_status,
                            'outofstock'
                        ); ?>
                    >
                        <?php esc_html_e(
                            'Out of stock',
                            'ai-shopping-ready'
                        ); ?>
                    </option>

                    <option
                        value="onbackorder"
                        <?php selected(
                            $stock_status,
                            'onbackorder'
                        ); ?>
                    >
                        <?php esc_html_e(
                            'On backorder',
                            'ai-shopping-ready'
                        ); ?>
                    </option>

                </select>

                <!-- Category filter. -->
                <select
                    name="asr_category"
                    aria-label="<?php esc_attr_e(
                        'Filter by category',
                        'ai-shopping-ready'
                    ); ?>"
                >

                    <option value="0">
                        <?php esc_html_e(
                            'All categories',
                            'ai-shopping-ready'
                        ); ?>
                    </option>

                    <?php foreach (
                        $categories as $category
                    ) : ?>

                        <option
                            value="<?php echo esc_attr(
                                $category->term_id
                            ); ?>"
                            <?php selected(
                                $category_id,
                                $category->term_id
                            ); ?>
                        >
                            <?php echo esc_html(
                                $category->name
                            ); ?>
                        </option>

                    <?php endforeach; ?>

                </select>

                <button
                    type="submit"
                    class="button button-primary"
                >
                    <?php esc_html_e(
                        'Apply Filters',
                        'ai-shopping-ready'
                    ); ?>
                </button>

                <a
                    href="<?php echo esc_url(
                        $dashboard_url
                    ); ?>"
                    class="button"
                >
                    <?php esc_html_e(
                        'Reset',
                        'ai-shopping-ready'
                    ); ?>
                </a>

            </form>

            <!-- Filtered product count. -->
            <p class="asr-product-count">
                <?php echo esc_html(
                    sprintf(
                        __(
                            '%s products matching current filters',
                            'ai-shopping-ready'
                        ),
                        number_format_i18n(
                            $total_products
                        )
                    )
                ); ?>
            </p>

        <?php endif; ?>

        <?php if ($ai_results_error) : ?>

            <div class="notice notice-error inline">
                <p>
                    <?php esc_html_e(
                        'Saved AI analysis results are currently unavailable. Refresh the page before starting another analysis.',
                        'ai-shopping-ready'
                    ); ?>
                </p>
            </div>

        <?php endif; ?>

        <?php if (! $woocommerce_available) : ?>

            <p>
                <?php esc_html_e(
                    'Activate WooCommerce to view products.',
                    'ai-shopping-ready'
                ); ?>
            </p>

        <?php elseif (empty($products)) : ?>

            <p>
                <?php esc_html_e(
                    'No products found.',
                    'ai-shopping-ready'
                ); ?>
            </p>

        <?php else : ?>

            <div class="asr-table-wrapper">

                <table
                    class="widefat striped asr-products-table"
                >

                    <thead>

                        <tr>

                            <th scope="col">
                                <?php esc_html_e(
                                    'Image',
                                    'ai-shopping-ready'
                                ); ?>
                            </th>

                            <th scope="col">
                                <?php esc_html_e(
                                    'Product',
                                    'ai-shopping-ready'
                                ); ?>
                            </th>

                            <th scope="col">
                                <?php esc_html_e(
                                    'SKU',
                                    'ai-shopping-ready'
                                ); ?>
                            </th>

                            <th scope="col">
                                <?php esc_html_e(
                                    'Price',
                                    'ai-shopping-ready'
                                ); ?>
                            </th>

                            <th scope="col">
                                <?php esc_html_e(
                                    'Stock Status',
                                    'ai-shopping-ready'
                                ); ?>
                            </th>

                            <th scope="col">
                                <?php esc_html_e(
                                    'AI Score',
                                    'ai-shopping-ready'
                                ); ?>
                            </th>

                            <th scope="col">
                                <?php esc_html_e(
                                    'AI Status',
                                    'ai-shopping-ready'
                                ); ?>
                            </th>

                            <th scope="col">
                                <?php esc_html_e(
                                    'Actions',
                                    'ai-shopping-ready'
                                ); ?>
                            </th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach (
                            $products as $product
                        ) : ?>

                            <?php

                            // Preserve the product's AI state.
                            $has_analysis =
                                $product['has_ai_analysis'];

                            $can_analyze =
                                $product['can_analyze'] &&
                                ! $ai_results_error;

                            $can_view =
                                $product['can_view_ai'] &&
                                ! $ai_results_error;

                            $status_labels = array(
                                'instock' => __(
                                    'In stock',
                                    'ai-shopping-ready'
                                ),

                                'outofstock' => __(
                                    'Out of stock',
                                    'ai-shopping-ready'
                                ),

                                'onbackorder' => __(
                                    'On backorder',
                                    'ai-shopping-ready'
                                ),
                            );

                            ?>

                            <tr
                                id="asr-product-<?php echo esc_attr(
                                    $product['id']
                                ); ?>"
                                data-product-id="<?php echo esc_attr(
                                    $product['id']
                                ); ?>"
                                data-product-name="<?php echo esc_attr(
                                    $product['name']
                                ); ?>"
                                data-can-analyze="<?php echo esc_attr(
                                    $can_analyze ? '1' : '0'
                                ); ?>"
                                data-has-analysis="<?php echo esc_attr(
                                    $has_analysis ? '1' : '0'
                                ); ?>"
                            >

                                <!-- Product image. -->
                                <td>

                                    <?php if (
                                        ! empty(
                                            $product['image_url']
                                        )
                                    ) : ?>

                                        <img
                                            src="<?php echo esc_url(
                                                $product['image_url']
                                            ); ?>"
                                            alt=""
                                            class="asr-product-image"
                                            width="50"
                                            height="50"
                                            loading="lazy"
                                        >

                                    <?php else : ?>

                                        <span
                                            class="dashicons dashicons-format-image"
                                            aria-hidden="true"
                                        ></span>

                                    <?php endif; ?>

                                </td>

                                <!-- Product name. -->
                                <td>
                                    <strong>
                                        <?php echo esc_html(
                                            $product['name']
                                        ); ?>
                                    </strong>
                                </td>

                                <!-- Product SKU. -->
                                <td>
                                    <?php echo esc_html(
                                        '' !== $product['sku']
                                            ? $product['sku']
                                            : '—'
                                    ); ?>
                                </td>

                                <!-- Product price. -->
                                <td>

                                    <?php if (
                                        is_numeric(
                                            $product['price']
                                        )
                                    ) : ?>

                                        <?php echo wp_kses_post(
                                            wc_price(
                                                (float)
                                                $product['price']
                                            )
                                        ); ?>

                                    <?php else : ?>

                                        —

                                    <?php endif; ?>

                                </td>

                                <!-- Stock status. -->
                                <td>
                                    <?php echo esc_html(
                                        $status_labels[
                                            $product['stock_status']
                                        ] ?? '—'
                                    ); ?>
                                </td>

                                <!-- Latest AI score. -->
                                <td class="asr-ai-score-cell">

                                    <span class="asr-ai-score-value">

                                        <?php echo esc_html(
                                            $has_analysis
                                                ? $product['ai_score']
                                                    . '/100'
                                                : '—'
                                        ); ?>

                                    </span>

                                    <progress
                                        class="asr-ai-score-progress"
                                        max="100"
                                        value="<?php echo esc_attr(
                                            $has_analysis
                                                ? $product['ai_score']
                                                : 0
                                        ); ?>"
                                        aria-label="<?php esc_attr_e(
                                            'AI readiness score',
                                            'ai-shopping-ready'
                                        ); ?>"
                                        <?php if (! $has_analysis) {
                                            echo 'hidden';
                                        } ?>
                                    ></progress>

                                </td>

                                <!-- Current AI status. -->
                                <td class="asr-ai-status-cell">

                                    <span
                                        class="asr-ai-status"
                                        data-status="<?php echo esc_attr(
                                            $product['ai_status']
                                        ); ?>"
                                    >

                                        <?php

                                        if (
                                            ! $can_view
                                        ) {
                                            esc_html_e(
                                                'Unavailable',
                                                'ai-shopping-ready'
                                            );

                                        } elseif (
                                            $has_analysis
                                        ) {
                                            esc_html_e(
                                                'Analyzed',
                                                'ai-shopping-ready'
                                            );

                                        } elseif (
                                            ! $can_analyze
                                        ) {
                                            esc_html_e(
                                                'Not eligible',
                                                'ai-shopping-ready'
                                            );

                                        } else {

                                            esc_html_e(
                                                'Not analyzed',
                                                'ai-shopping-ready'
                                            );
                                        }

                                        ?>

                                    </span>

                                </td>

                                <!-- Product actions. -->
                                <td class="asr-product-actions">

                                    <?php if ($can_view) : ?>

                                        <!-- Analyze or re-analyze. -->
                                        <?php if ($can_analyze) : ?>

                                            <button
                                                type="button"
                                                class="button button-primary asr-analyze-product"
                                                data-product-id="<?php echo esc_attr(
                                                    $product['id']
                                                ); ?>"
                                                disabled
                                            >
                                                <?php

                                                if ($has_analysis) {

                                                    esc_html_e(
                                                        'Re-analyze',
                                                        'ai-shopping-ready'
                                                    );

                                                } else {

                                                    esc_html_e(
                                                        'Analyze with AI',
                                                        'ai-shopping-ready'
                                                    );
                                                }

                                                ?>
                                            </button>

                                        <?php endif; ?>

                                        <!-- View latest analysis. -->
                                        <button
                                            type="button"
                                            class="button asr-view-analysis"
                                            data-product-id="<?php echo esc_attr(
                                                $product['id']
                                            ); ?>"
                                            data-analysis-id="<?php echo esc_attr(
                                                $product['ai_analysis_id']
                                                    ?? ''
                                            ); ?>"
                                            <?php if (! $has_analysis) {
                                                echo 'hidden';
                                            } ?>
                                            disabled
                                        >
                                            <?php esc_html_e(
                                                'View Analysis',
                                                'ai-shopping-ready'
                                            ); ?>
                                        </button>

                                        <!-- View analysis history. -->
                                        <button
                                            type="button"
                                            class="button asr-view-history"
                                            data-product-id="<?php echo esc_attr(
                                                $product['id']
                                            ); ?>"
                                            <?php if (! $has_analysis) {
                                                echo 'hidden';
                                            } ?>
                                            disabled
                                        >
                                            <?php esc_html_e(
                                                'History',
                                                'ai-shopping-ready'
                                            ); ?>
                                        </button>

                                    <?php endif; ?>

                                    <!-- Existing WooCommerce edit link. -->
                                    <?php if (
                                        ! empty(
                                            $product['edit_url']
                                        )
                                    ) : ?>

                                        <a
                                            href="<?php echo esc_url(
                                                $product['edit_url']
                                            ); ?>"
                                            class="button"
                                        >
                                            <?php esc_html_e(
                                                'View / Edit',
                                                'ai-shopping-ready'
                                            ); ?>
                                        </a>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

        <!-- Preserve product pagination. -->
        <?php if ($total_pages > 1) : ?>

            <div class="asr-pagination">

                <?php if ($current_page > 1) : ?>

                    <a
                        class="button"
                        href="<?php echo esc_url(
                            add_query_arg(
                                array_merge(
                                    $pagination_args,
                                    array(
                                        'paged' =>
                                            $current_page - 1,
                                    )
                                ),
                                admin_url('admin.php')
                            )
                        ); ?>"
                    >
                        <?php esc_html_e(
                            'Previous',
                            'ai-shopping-ready'
                        ); ?>
                    </a>

                <?php endif; ?>

                <span>

                    <?php echo esc_html(
                        sprintf(
                            __(
                                'Page %1$d of %2$d',
                                'ai-shopping-ready'
                            ),
                            $current_page,
                            $total_pages
                        )
                    ); ?>

                </span>

                <?php if (
                    $current_page < $total_pages
                ) : ?>

                    <a
                        class="button"
                        href="<?php echo esc_url(
                            add_query_arg(
                                array_merge(
                                    $pagination_args,
                                    array(
                                        'paged' =>
                                            $current_page + 1,
                                    )
                                ),
                                admin_url('admin.php')
                            )
                        ); ?>"
                    >
                        <?php esc_html_e(
                            'Next',
                            'ai-shopping-ready'
                        ); ?>
                    </a>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </div>

    <!-- AI analysis guidance. -->
    <div class="asr-section">

        <h2>
            <?php esc_html_e(
                'AI Product Analysis',
                'ai-shopping-ready'
            ); ?>
        </h2>

        <p>
            <?php esc_html_e(
                'AI analysis evaluates product information, identifies issues, and highlights missing details without modifying your WooCommerce products.',
                'ai-shopping-ready'
            ); ?>
        </p>

        <p>
            <?php esc_html_e(
                'Previous analyses are preserved so that you can review changes in product readiness over time.',
                'ai-shopping-ready'
            ); ?>
        </p>

    </div>

    <!-- Load the reusable AI result panel. -->
    <?php if (
        $can_access_ai &&
        $woocommerce_available
    ) : ?>

        <?php require ASR_PLUGIN_DIR .
            'admin/views/ai-analysis-panel.php'; ?>

    <?php endif; ?>

</div>
