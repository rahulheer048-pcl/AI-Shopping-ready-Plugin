
<?php

/**
 * Reusable AI analysis and history panel.
 *
 * @package AI_Shopping_Ready
 */

if (! defined('ABSPATH')) {
    exit;
}

?>

<div
    id="asr-ai-panel"
    class="asr-ai-panel"
    hidden
>

    <!-- Panel background overlay. -->
    <div
        class="asr-ai-panel-overlay"
        aria-hidden="true"
    ></div>

    <!-- Accessible analysis dialog. -->
    <section
        class="asr-ai-panel-content"
        role="dialog"
        aria-modal="true"
        aria-labelledby="asr-ai-panel-title"
        tabindex="-1"
    >

        <!-- Panel header. -->
        <header class="asr-ai-panel-header">

            <div>

                <h2 id="asr-ai-panel-title">

                    <?php esc_html_e(
                        'AI Product Analysis',
                        'ai-shopping-ready'
                    ); ?>

                </h2>

                <p id="asr-ai-panel-product-name"></p>

            </div>

            <button
                type="button"
                id="asr-ai-panel-close"
                class="button asr-ai-panel-close"
                aria-label="<?php esc_attr_e(
                    'Close AI analysis panel',
                    'ai-shopping-ready'
                ); ?>"
            >

                <span
                    class="dashicons dashicons-no-alt"
                    aria-hidden="true"
                ></span>

            </button>

        </header>

        <!-- Panel loading state. -->
        <div
            id="asr-ai-panel-loading"
            class="asr-ai-panel-loading"
            role="status"
            aria-live="polite"
            hidden
        >

            <span
                class="spinner is-active"
                aria-hidden="true"
            ></span>

            <p id="asr-ai-loading-message">

                <?php esc_html_e(
                    'Loading AI analysis...',
                    'ai-shopping-ready'
                ); ?>

            </p>

        </div>

        <!-- Panel error state. -->
        <div
            id="asr-ai-panel-error"
            class="notice notice-error inline"
            role="alert"
            hidden
        >

            <p id="asr-ai-error-message"></p>

        </div>

        <!-- AI analysis result. -->
        <div
            id="asr-ai-panel-result"
            class="asr-ai-panel-result"
            hidden
        >

            <!-- Score overview. -->
            <div class="asr-ai-result-overview">

                <div class="asr-ai-result-score">

                    <span id="asr-ai-result-score">
                        —
                    </span>

                    <span class="asr-ai-score-maximum">
                        /100
                    </span>

                    <progress
                        id="asr-ai-result-progress"
                        max="100"
                        value="0"
                        aria-label="<?php esc_attr_e(
                            'AI readiness score',
                            'ai-shopping-ready'
                        ); ?>"
                    ></progress>

                    <p>

                        <?php esc_html_e(
                            'AI Readiness Score',
                            'ai-shopping-ready'
                        ); ?>

                    </p>

                </div>

                <!-- AI provider information. -->
                <div class="asr-ai-result-provider">

                    <dl>

                        <dt>
                            <?php esc_html_e(
                                'Provider',
                                'ai-shopping-ready'
                            ); ?>
                        </dt>

                        <dd id="asr-ai-result-provider">
                            —
                        </dd>

                        <dt>
                            <?php esc_html_e(
                                'Model',
                                'ai-shopping-ready'
                            ); ?>
                        </dt>

                        <dd id="asr-ai-result-model">
                            —
                        </dd>

                        <dt>
                            <?php esc_html_e(
                                'Analyzed at (UTC)',
                                'ai-shopping-ready'
                            ); ?>
                        </dt>

                        <dd id="asr-ai-result-date">
                            —
                        </dd>

                    </dl>

                </div>

            </div>

            <!-- Analysis summary. -->
            <section class="asr-ai-result-section">

                <h3>

                    <?php esc_html_e(
                        'Analysis Summary',
                        'ai-shopping-ready'
                    ); ?>

                </h3>

                <p id="asr-ai-result-summary"></p>

            </section>

            <!-- Identified issues. -->
            <section class="asr-ai-result-section">

                <h3>

                    <?php esc_html_e(
                        'Identified Issues',
                        'ai-shopping-ready'
                    ); ?>

                    <span
                        id="asr-ai-issues-count"
                        class="asr-ai-item-count"
                    >
                        0
                    </span>

                </h3>

                <ul id="asr-ai-result-issues"></ul>

                <p
                    id="asr-ai-no-issues"
                    hidden
                >

                    <?php esc_html_e(
                        'No issues were reported by this analysis.',
                        'ai-shopping-ready'
                    ); ?>

                </p>

            </section>

            <!-- Missing product information. -->
            <section class="asr-ai-result-section">

                <h3>

                    <?php esc_html_e(
                        'Missing Information',
                        'ai-shopping-ready'
                    ); ?>

                    <span
                        id="asr-ai-missing-count"
                        class="asr-ai-item-count"
                    >
                        0
                    </span>

                </h3>

                <ul
                    id="asr-ai-result-missing"
                ></ul>

                <p
                    id="asr-ai-no-missing"
                    hidden
                >

                    <?php esc_html_e(
                        'No missing information was reported by this analysis.',
                        'ai-shopping-ready'
                    ); ?>

                </p>

            </section>

            <!-- AI token usage. -->
            <section class="asr-ai-result-section">

                <h3>

                    <?php esc_html_e(
                        'AI Usage Information',
                        'ai-shopping-ready'
                    ); ?>

                </h3>

                <div class="asr-ai-usage-grid">

                    <div class="asr-ai-usage-item">

                        <span>

                            <?php esc_html_e(
                                'Input Tokens',
                                'ai-shopping-ready'
                            ); ?>

                        </span>

                        <strong
                            id="asr-ai-input-tokens"
                        >
                            —
                        </strong>

                    </div>

                    <div class="asr-ai-usage-item">

                        <span>

                            <?php esc_html_e(
                                'Output Tokens',
                                'ai-shopping-ready'
                            ); ?>

                        </span>

                        <strong
                            id="asr-ai-output-tokens"
                        >
                            —
                        </strong>

                    </div>

                    <div class="asr-ai-usage-item">

                        <span>

                            <?php esc_html_e(
                                'Total Tokens',
                                'ai-shopping-ready'
                            ); ?>

                        </span>

                        <strong
                            id="asr-ai-total-tokens"
                        >
                            —
                        </strong>

                    </div>

                </div>

            </section>

            <!-- Analysis identifiers. -->
            <section class="asr-ai-result-section">

                <details>

                    <summary>

                        <?php esc_html_e(
                            'Technical Details',
                            'ai-shopping-ready'
                        ); ?>

                    </summary>

                    <dl class="asr-ai-technical-details">

                        <dt>

                            <?php esc_html_e(
                                'Local Analysis ID',
                                'ai-shopping-ready'
                            ); ?>

                        </dt>

                        <dd id="asr-ai-result-analysis-id">
                            —
                        </dd>

                        <dt>

                            <?php esc_html_e(
                                'Central Request ID',
                                'ai-shopping-ready'
                            ); ?>

                        </dt>

                        <dd id="asr-ai-result-request-id">
                            —
                        </dd>

                    </dl>

                </details>

            </section>

        </div>

        <!-- Saved analysis history. -->
        <div
            id="asr-ai-panel-history"
            class="asr-ai-panel-history"
            hidden
        >

            <h3>

                <?php esc_html_e(
                    'Analysis History',
                    'ai-shopping-ready'
                ); ?>

            </h3>

            <p
                id="asr-ai-history-empty"
                hidden
            >

                <?php esc_html_e(
                    'No saved analyses were found.',
                    'ai-shopping-ready'
                ); ?>

            </p>

            <div class="asr-table-wrapper">

                <table
                    class="widefat striped"
                    id="asr-ai-history-table"
                    hidden
                >

                    <thead>

                        <tr>

                            <th scope="col">

                                <?php esc_html_e(
                                    'Date (UTC)',
                                    'ai-shopping-ready'
                                ); ?>

                            </th>

                            <th scope="col">

                                <?php esc_html_e(
                                    'Score',
                                    'ai-shopping-ready'
                                ); ?>

                            </th>

                            <th scope="col">

                                <?php esc_html_e(
                                    'Provider',
                                    'ai-shopping-ready'
                                ); ?>

                            </th>

                            <th scope="col">

                                <?php esc_html_e(
                                    'Action',
                                    'ai-shopping-ready'
                                ); ?>

                            </th>

                        </tr>

                    </thead>

                    <!-- JavaScript inserts history rows here. -->
                    <tbody
                        id="asr-ai-history-rows"
                    ></tbody>

                </table>

            </div>

            <!-- History pagination. -->
            <div
                id="asr-ai-history-pagination"
                class="asr-pagination"
                hidden
            >

                <button
                    type="button"
                    id="asr-ai-history-previous"
                    class="button"
                    disabled
                >

                    <?php esc_html_e(
                        'Previous',
                        'ai-shopping-ready'
                    ); ?>

                </button>

                <span
                    id="asr-ai-history-page"
                    aria-live="polite"
                ></span>

                <button
                    type="button"
                    id="asr-ai-history-next"
                    class="button"
                    disabled
                >

                    <?php esc_html_e(
                        'Next',
                        'ai-shopping-ready'
                    ); ?>

                </button>

            </div>

        </div>

        <!-- Panel footer actions. -->
        <footer class="asr-ai-panel-footer">

            <button
                type="button"
                id="asr-ai-panel-view-latest"
                class="button"
                hidden
                disabled
            >

                <?php esc_html_e(
                    'View Latest Analysis',
                    'ai-shopping-ready'
                ); ?>

            </button>

            <button
                type="button"
                id="asr-ai-panel-view-history"
                class="button"
                hidden
                disabled
            >

                <?php esc_html_e(
                    'View History',
                    'ai-shopping-ready'
                ); ?>

            </button>

            <button
                type="button"
                id="asr-ai-panel-reanalyze"
                class="button button-primary"
                hidden
                disabled
            >

                <?php esc_html_e(
                    'Re-analyze Product',
                    'ai-shopping-ready'
                ); ?>

            </button>

        </footer>

    </section>

</div>
