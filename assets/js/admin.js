
/**
 * AI Shopping Ready admin dashboard.
 *
 * Handles AI analysis, saved results, history,
 * dashboard statistics and accessible panel states.
 */

(function ($) {
    'use strict';

    $(function () {

        // Stop initialization when configuration is unavailable.
        if (
            typeof window.asrAdmin !== 'object' ||
            !window.asrAdmin.ajaxUrl ||
            !window.asrAdmin.nonce ||
            !window.asrAdmin.actions
        ) {
            return;
        }

        const config = window.asrAdmin;
        const messages = config.messages || {};

        const $panel = $('#asr-ai-panel');

        if ($panel.length !== 1) {
            return;
        }

        // Maintain the current dashboard interaction state.
        const state = {
            productId: null,
            productName: '',
            busy: false,
            panelOpen: false,
            historyPage: 1,
            historyTotalPages: 0,
            lastFocusedElement: null,
            analysisUncertain: new Set(),
            statisticsSequence: 0
        };

        /**
         * Validate a positive integer identifier.
         */
        function positiveInteger(value) {
            const text = String(value);

            if (!/^[1-9][0-9]*$/.test(text)) {
                return null;
            }

            const number = Number(text);

            return Number.isSafeInteger(number)
                ? number
                : null;
        }

        /**
         * Validate an AI readiness score.
         */
        function validScore(value) {
            return Number.isInteger(value) &&
                value >= 0 &&
                value <= 100;
        }

        /**
         * Validate a non-negative integer.
         */
        function nonNegativeInteger(value) {
            return Number.isSafeInteger(value) &&
                value >= 0;
        }

        /**
         * Retrieve the current product row.
         */
        function getProductRow(productId) {
            return $('#asr-product-' + productId);
        }

        /**
         * Format nullable numeric values.
         */
        function formatNumber(value) {
            if (
                value === null ||
                value === undefined ||
                typeof value !== 'number' ||
                !Number.isFinite(value)
            ) {
                return '—';
            }

            return value.toLocaleString();
        }

        /**
         * Return safe user-facing text.
         */
        function safeText(value) {
            return typeof value === 'string' &&
                value.trim() !== ''
                ? value
                : '—';
        }

        /**
         * Send an authenticated WordPress AJAX request.
         *
         * No automatic retries are performed.
         */
        function request(action, payload) {
            return new Promise(function (resolve, reject) {

                $.ajax({
                    url: config.ajaxUrl,
                    method: 'POST',
                    dataType: 'json',
                    timeout: 150000,
                    data: Object.assign(
                        {},
                        payload || {},
                        {
                            action: action,
                            nonce: config.nonce
                        }
                    )
                })
                .done(function (response) {

                    if (
                        response &&
                        response.success === true &&
                        response.data &&
                        typeof response.data === 'object'
                    ) {
                        resolve(response.data);
                        return;
                    }

                    reject(
                        normalizeError(
                            response && response.data,
                            'invalid_response'
                        )
                    );
                })
                .fail(function (xhr, textStatus) {

                    const response = xhr.responseJSON;

                    reject(
                        normalizeError(
                            response && response.data,
                            textStatus || 'request_failed'
                        )
                    );
                });
            });
        }

        /**
         * Normalize errors without exposing raw server output.
         */
        function normalizeError(data, fallbackCode) {

            const error = {
                code: fallbackCode || 'request_failed',
                message: messages.requestFailed ||
                    'Unable to complete the request.',
                requestCompleted: false
            };

            if (data && typeof data === 'object') {

                if (typeof data.code === 'string') {
                    error.code = data.code;
                }

                if (
                    typeof data.message === 'string' &&
                    data.message.trim() !== ''
                ) {
                    error.message = data.message;
                }

                if (
                    data.context &&
                    data.context.ai_request_completed === true
                ) {
                    error.requestCompleted = true;
                }
            }

            if (fallbackCode === 'timeout') {
                error.message =
                    'The request timed out. Its final server ' +
                    'status may be unknown. Refresh and check ' +
                    'saved analysis before trying again.';
            }

            return error;
        }

        /**
         * Show a dashboard-level notification.
         */
        function showNotice(message, type) {

            const $notice = $('#asr-dashboard-notice');

            $notice
                .removeClass(
                    'notice-success notice-error notice-warning'
                )
                .addClass(
                    'notice inline notice-' +
                    (type || 'success')
                )
                .empty()
                .append(
                    $('<p>').text(message)
                )
                .prop('hidden', false);
        }

        /**
         * Hide all dynamic panel states.
         */
        function hidePanelStates() {
            $(
                '#asr-ai-panel-loading,' +
                '#asr-ai-panel-error,' +
                '#asr-ai-panel-result,' +
                '#asr-ai-panel-history'
            ).prop('hidden', true);
        }

        /**
         * Update panel footer action availability.
         */
        function updatePanelActions() {

            const $row = getProductRow(state.productId);

            const hasAnalysis =
                $row.attr('data-has-analysis') === '1';

            const canAnalyze =
                $row.attr('data-can-analyze') === '1' &&
                !state.analysisUncertain.has(state.productId);

            $('#asr-ai-panel-view-latest')
                .prop('hidden', !hasAnalysis)
                .prop('disabled', state.busy || !hasAnalysis);

            $('#asr-ai-panel-view-history')
                .prop('hidden', !hasAnalysis)
                .prop('disabled', state.busy || !hasAnalysis);

            $('#asr-ai-panel-reanalyze')
                .prop('hidden', !hasAnalysis || !canAnalyze)
                .prop(
                    'disabled',
                    state.busy || !hasAnalysis || !canAnalyze
                );
        }

        /**
         * Enable or disable dashboard action buttons.
         */
        function updateDashboardControls() {

            $('.asr-analyze-product').each(function () {

                const $button = $(this);
                const $row = $button.closest('tr');

                const productId = positiveInteger(
                    $row.attr('data-product-id')
                );

                const allowed =
                    productId !== null &&
                    $row.attr('data-can-analyze') === '1' &&
                    !state.analysisUncertain.has(productId);

                $button.prop(
                    'disabled',
                    state.busy || !allowed
                );
            });

            $('.asr-view-analysis, .asr-view-history')
                .each(function () {

                    const $button = $(this);
                    const $row = $button.closest('tr');

                    const available =
                        $row.attr('data-has-analysis') === '1';

                    $button.prop(
                        'disabled',
                        state.busy || !available
                    );
                });

            $('#asr-ai-panel-close')
                .prop('disabled', state.busy);

            $('#asr-ai-history-previous')
                .prop(
                    'disabled',
                    state.busy || state.historyPage <= 1
                );

            $('#asr-ai-history-next')
                .prop(
                    'disabled',
                    state.busy ||
                    state.historyPage >= state.historyTotalPages
                );

            updatePanelActions();
        }

        /**
         * Update the global request state.
         */
        function setBusy(busy) {

            state.busy = busy;

            $panel.attr(
                'aria-busy',
                busy ? 'true' : 'false'
            );

            updateDashboardControls();
        }

        /**
         * Open the reusable AI result panel.
         */
        function openPanel(productId) {

            const $row = getProductRow(productId);

            if ($row.length !== 1) {
                return false;
            }

            if (!state.panelOpen) {
                state.lastFocusedElement =
                    document.activeElement;
            }

            state.productId = productId;

            state.productName =
                $row.attr('data-product-name') || '';

            state.panelOpen = true;

            $('#asr-ai-panel-product-name')
                .text(state.productName);

            hidePanelStates();

            $panel.prop('hidden', false);

            $('body').addClass('asr-ai-panel-open');

            updatePanelActions();

            $panel.find('.asr-ai-panel-content')
                .trigger('focus');

            return true;
        }

        /**
         * Close the panel and restore keyboard focus.
         */
        function closePanel() {

            if (state.busy || !state.panelOpen) {
                return;
            }

            $panel.prop('hidden', true);

            $('body').removeClass('asr-ai-panel-open');

            state.panelOpen = false;

            if (
                state.lastFocusedElement &&
                document.contains(state.lastFocusedElement)
            ) {
                state.lastFocusedElement.focus();
            }

            state.lastFocusedElement = null;
        }

        /**
         * Display the loading state.
         */
        function showLoading(message) {

            hidePanelStates();

            $('#asr-ai-loading-message')
                .text(message);

            $('#asr-ai-panel-loading')
                .prop('hidden', false);
        }

        /**
         * Display a safe error inside the panel.
         */
        function showPanelError(error) {

            hidePanelStates();

            let message =
                error.message ||
                'Unable to complete the request.';

            if (error.requestCompleted === true) {
                message +=
                    ' The central AI request has completed. ' +
                    'Do not immediately repeat the analysis.';
            }

            $('#asr-ai-error-message').text(message);

            $('#asr-ai-panel-error')
                .prop('hidden', false);
        }

        /**
         * Normalize new and saved analysis responses.
         */
        function normalizeAnalysis(response, productId) {

            // Saved results contain a nested analysis object.
            // New analysis results use a flat response.
            const data = response.analysis || response;

            const analysisId = positiveInteger(
                response.analysis_id
            );

            const responseProductId = positiveInteger(
                data.product_id
            );

            if (
                analysisId === null ||
                responseProductId !== productId ||
                !validScore(data.score) ||
                typeof data.summary !== 'string' ||
                data.summary.trim() === '' ||
                !Array.isArray(data.issues) ||
                !Array.isArray(data.missing_information) ||
                !data.issues.every(
                    item => typeof item === 'string'
                ) ||
                !data.missing_information.every(
                    item => typeof item === 'string'
                ) ||
                typeof data.provider !== 'string' ||
                typeof data.model !== 'string' ||
                typeof data.request_id !== 'string' ||
                typeof data.analysis_completed_at !== 'string'
            ) {
                throw normalizeError(
                    null,
                    'invalid_analysis_response'
                );
            }

            return {
                analysisId: analysisId,
                productId: responseProductId,
                requestId: data.request_id,
                provider: data.provider,
                model: data.model,
                score: data.score,
                summary: data.summary,
                issues: data.issues,
                missingInformation: data.missing_information,
                usage: data.usage || {},
                completedAt: data.analysis_completed_at
            };
        }

        /**
         * Safely render a list of AI-generated strings.
         */
        function renderList(
            listSelector,
            countSelector,
            emptySelector,
            items
        ) {

            const $list = $(listSelector).empty();

            items.forEach(function (item) {

                // Never render AI-generated content as HTML.
                $('<li>')
                    .text(item)
                    .appendTo($list);
            });

            $(countSelector).text(items.length);

            $(emptySelector)
                .prop('hidden', items.length !== 0);

            $list.prop('hidden', items.length === 0);
        }

        /**
         * Render the validated analysis result.
         */
        function renderAnalysis(analysis) {

            hidePanelStates();

            $('#asr-ai-result-score')
                .text(analysis.score);

            $('#asr-ai-result-progress')
                .val(analysis.score);

            $('#asr-ai-result-provider')
                .text(safeText(analysis.provider));

            $('#asr-ai-result-model')
                .text(safeText(analysis.model));

            $('#asr-ai-result-date')
                .text(safeText(analysis.completedAt));

            $('#asr-ai-result-summary')
                .text(analysis.summary);

            $('#asr-ai-result-analysis-id')
                .text(analysis.analysisId);

            $('#asr-ai-result-request-id')
                .text(safeText(analysis.requestId));

            renderList(
                '#asr-ai-result-issues',
                '#asr-ai-issues-count',
                '#asr-ai-no-issues',
                analysis.issues
            );

            renderList(
                '#asr-ai-result-missing',
                '#asr-ai-missing-count',
                '#asr-ai-no-missing',
                analysis.missingInformation
            );

            $('#asr-ai-input-tokens').text(
                formatNumber(analysis.usage.input_tokens)
            );

            $('#asr-ai-output-tokens').text(
                formatNumber(analysis.usage.output_tokens)
            );

            $('#asr-ai-total-tokens').text(
                formatNumber(analysis.usage.total_tokens)
            );

            $('#asr-ai-panel-result')
                .prop('hidden', false);
        }

        /**
         * Update the product row after a successful save.
         */
        function updateProductRow(analysis) {

            const $row = getProductRow(
                analysis.productId
            );

            $row.attr('data-has-analysis', '1');

            $row.find('.asr-ai-score-value')
                .text(analysis.score + '/100');

            $row.find('.asr-ai-score-progress')
                .val(analysis.score)
                .prop('hidden', false);

            $row.find('.asr-ai-status')
                .attr('data-status', 'completed')
                .text('Analyzed');

            $row.find('.asr-analyze-product')
                .text('Re-analyze');

            $row.find('.asr-view-analysis')
                .attr(
                    'data-analysis-id',
                    analysis.analysisId
                )
                .prop('hidden', false);

            $row.find('.asr-view-history')
                .prop('hidden', false);

            updateDashboardControls();
        }

        /**
         * Refresh store-wide statistics.
         */
        async function refreshStatistics() {

            const sequence = ++state.statisticsSequence;

            try {

                const data = await request(
                    config.actions.getStatistics,
                    {}
                );

                // Ignore an outdated statistics response.
                if (sequence !== state.statisticsSequence) {
                    return;
                }

                if (
                    !nonNegativeInteger(data.eligible_products) ||
                    !nonNegativeInteger(data.analyzed_products) ||
                    !nonNegativeInteger(data.pending_products) ||
                    data.analyzed_products > data.eligible_products ||
                    data.pending_products !==
                        data.eligible_products - data.analyzed_products ||
                    (
                        data.average_score !== null &&
                        (
                            typeof data.average_score !== 'number' ||
                            !Number.isFinite(data.average_score) ||
                            data.average_score < 0 ||
                            data.average_score > 100
                        )
                    )
                ) {
                    throw new Error(
                        'Invalid dashboard statistics.'
                    );
                }

                $('#asr-stat-eligible').text(
                    formatNumber(data.eligible_products)
                );

                $('#asr-stat-analyzed').text(
                    formatNumber(data.analyzed_products)
                );

                $('#asr-stat-pending').text(
                    formatNumber(data.pending_products)
                );

                $('#asr-stat-average').text(
                    data.average_score === null
                        ? '—'
                        : data.average_score.toLocaleString(
                            undefined,
                            {
                                minimumFractionDigits: 2,
                                maximumFractionDigits: 2
                            }
                        ) + '/100'
                );

            } catch (error) {

                if (sequence !== state.statisticsSequence) {
                    return;
                }

                showNotice(
                    'Analysis saved, but dashboard statistics ' +
                    'could not be refreshed. Reload the page ' +
                    'to retrieve the latest values.',
                    'warning'
                );
            }
        }

        /**
         * Execute a new AI analysis and persist its result.
         */
        async function analyzeProduct(productId) {

            if (
                state.busy ||
                state.analysisUncertain.has(productId)
            ) {
                return;
            }

            const $row = getProductRow(productId);

            if (
                $row.attr('data-can-analyze') !== '1'
            ) {
                return;
            }

            const hasAnalysis =
                $row.attr('data-has-analysis') === '1';

            if (
                hasAnalysis &&
                !window.confirm(
                    messages.confirmReanalysis ||
                    'Run a new AI analysis for this product?'
                )
            ) {
                return;
            }

            if (!openPanel(productId)) {
                return;
            }

            setBusy(true);

            showLoading(
                messages.analyzing ||
                'Analyzing product...'
            );

            try {

                const response = await request(
                    config.actions.analyze,
                    {
                        product_id: productId
                    }
                );

                const analysis = normalizeAnalysis(
                    response,
                    productId
                );

                updateProductRow(analysis);

                renderAnalysis(analysis);

                showNotice(
                    messages.analysisSaved ||
                    'AI analysis saved successfully.',
                    'success'
                );

                await refreshStatistics();

            } catch (error) {

                // A failed browser request does not prove that
                // the server failed to complete the operation.
                // Prevent another analysis until page refresh.
                state.analysisUncertain.add(productId);

                showPanelError(error);

                showNotice(
                    'Analysis could not be confirmed. Refresh ' +
                    'the dashboard and check saved results ' +
                    'before trying again.',
                    'warning'
                );

            } finally {

                setBusy(false);
            }
        }

        /**
         * Retrieve an existing saved AI analysis.
         */
        async function loadAnalysis(
            productId,
            analysisId
        ) {

            if (state.busy) {
                return;
            }

            if (!openPanel(productId)) {
                return;
            }

            setBusy(true);

            showLoading(
                messages.loading ||
                'Loading analysis...'
            );

            try {

                const payload = {
                    product_id: productId
                };

                if (analysisId !== null &&
                    analysisId !== undefined) {

                    payload.analysis_id = analysisId;
                }

                const response = await request(
                    config.actions.getAnalysis,
                    payload
                );

                const analysis = normalizeAnalysis(
                    response,
                    productId
                );

                // Historical results must not overwrite
                // the latest score in the product table.
                renderAnalysis(analysis);

            } catch (error) {

                showPanelError(error);

            } finally {

                setBusy(false);
            }
        }

        /**
         * Render saved analysis history.
         */
        function renderHistory(data, productId) {

            if (
                positiveInteger(data.product_id) !== productId ||
                !Array.isArray(data.history) ||
                !data.pagination ||
                !positiveInteger(
                    data.pagination.current_page
                ) ||
                !nonNegativeInteger(
                    data.pagination.total_pages
                )
            ) {
                throw normalizeError(
                    null,
                    'invalid_history_response'
                );
            }

            const $rows = $('#asr-ai-history-rows')
                .empty();

            data.history.forEach(function (item) {

                const analysisId = positiveInteger(
                    item.analysis_id
                );

                if (
                    analysisId === null ||
                    positiveInteger(item.product_id) !== productId ||
                    !validScore(item.score)
                ) {
                    throw normalizeError(
                        null,
                        'invalid_history_record'
                    );
                }

                const $row = $('<tr>');

                $('<td>')
                    .text(
                        safeText(item.analysis_completed_at)
                    )
                    .appendTo($row);

                $('<td>')
                    .text(item.score + '/100')
                    .appendTo($row);

                $('<td>')
                    .text(safeText(item.provider))
                    .appendTo($row);

                const $button = $('<button>', {
                    type: 'button',
                    class: 'button asr-history-view-result'
                })
                    .attr('data-analysis-id', analysisId)
                    .text('View');

                $('<td>')
                    .append($button)
                    .appendTo($row);

                $rows.append($row);
            });

            state.historyPage =
                data.pagination.current_page;

            state.historyTotalPages =
                data.pagination.total_pages;

            const empty = data.history.length === 0;

            $('#asr-ai-history-empty')
                .prop('hidden', !empty);

            $('#asr-ai-history-table')
                .prop('hidden', empty);

            $('#asr-ai-history-page').text(
                'Page ' + state.historyPage +
                ' of ' + state.historyTotalPages
            );

            $('#asr-ai-history-pagination')
                .prop(
                    'hidden',
                    state.historyTotalPages <= 1
                );

            hidePanelStates();

            $('#asr-ai-panel-history')
                .prop('hidden', false);
        }

        /**
         * Retrieve paginated saved analysis history.
         */
        async function loadHistory(productId, page) {

            if (state.busy) {
                return;
            }

            if (!openPanel(productId)) {
                return;
            }

            setBusy(true);

            showLoading('Loading analysis history...');

            try {

                const data = await request(
                    config.actions.getHistory,
                    {
                        product_id: productId,
                        history_page: page,
                        limit: 10
                    }
                );

                renderHistory(data, productId);

            } catch (error) {

                showPanelError(error);

            } finally {

                setBusy(false);
            }
        }

        // Handle new analysis and re-analysis buttons.
        $(document).on(
            'click',
            '.asr-analyze-product',
            function () {

                const productId = positiveInteger(
                    $(this).attr('data-product-id')
                );

                if (productId !== null) {
                    analyzeProduct(productId);
                }
            }
        );

        // Handle saved analysis retrieval.
        $(document).on(
            'click',
            '.asr-view-analysis',
            function () {

                const productId = positiveInteger(
                    $(this).attr('data-product-id')
                );

                if (productId !== null) {
                    loadAnalysis(productId, null);
                }
            }
        );

        // Handle product analysis history.
        $(document).on(
            'click',
            '.asr-view-history',
            function () {

                const productId = positiveInteger(
                    $(this).attr('data-product-id')
                );

                if (productId !== null) {
                    loadHistory(productId, 1);
                }
            }
        );

        // Open an individual historical result.
        $panel.on(
            'click',
            '.asr-history-view-result',
            function () {

                const analysisId = positiveInteger(
                    $(this).attr('data-analysis-id')
                );

                if (
                    analysisId !== null &&
                    state.productId !== null
                ) {
                    loadAnalysis(
                        state.productId,
                        analysisId
                    );
                }
            }
        );

        // Handle panel footer actions.
        $('#asr-ai-panel-view-latest').on(
            'click',
            function () {
                loadAnalysis(state.productId, null);
            }
        );

        $('#asr-ai-panel-view-history').on(
            'click',
            function () {
                loadHistory(state.productId, 1);
            }
        );

        $('#asr-ai-panel-reanalyze').on(
            'click',
            function () {
                analyzeProduct(state.productId);
            }
        );

        // Handle history pagination.
        $('#asr-ai-history-previous').on(
            'click',
            function () {

                if (state.historyPage > 1) {

                    loadHistory(
                        state.productId,
                        state.historyPage - 1
                    );
                }
            }
        );

        $('#asr-ai-history-next').on(
            'click',
            function () {

                if (
                    state.historyPage <
                    state.historyTotalPages
                ) {
                    loadHistory(
                        state.productId,
                        state.historyPage + 1
                    );
                }
            }
        );

        // Handle panel closing.
        $('#asr-ai-panel-close').on(
            'click',
            closePanel
        );

        $panel.find('.asr-ai-panel-overlay').on(
            'click',
            closePanel
        );

        /**
         * Support Escape and keyboard focus containment.
         */
        $(document).on('keydown', function (event) {

            if (!state.panelOpen) {
                return;
            }

            if (event.key === 'Escape') {

                event.preventDefault();

                closePanel();

                return;
            }

            if (event.key !== 'Tab') {
                return;
            }

            const $focusable = $panel.find(
                'button:not(:disabled), ' +
                'a[href], input:not(:disabled), ' +
                'select:not(:disabled), ' +
                'textarea:not(:disabled), summary, ' +
                '[tabindex="0"]'
            ).filter(':visible');

            if ($focusable.length === 0) {

                event.preventDefault();

                $panel.find('.asr-ai-panel-content')
                    .trigger('focus');

                return;
            }

            const first = $focusable.get(0);

            const last = $focusable.get(
                $focusable.length - 1
            );

            const active = document.activeElement;

            if (
                !$.contains($panel.get(0), active)
            ) {

                event.preventDefault();

                first.focus();

            } else if (
                event.shiftKey &&
                (active === first ||
                    active === $panel.find(
                        '.asr-ai-panel-content'
                    ).get(0))
            ) {

                event.preventDefault();

                last.focus();

            } else if (
                !event.shiftKey &&
                active === last
            ) {

                event.preventDefault();

                first.focus();
            }
        });

        // Enable eligible controls only after initialization.
        updateDashboardControls();

        console.log(
            'AI Shopping Ready Admin Initialized'
        );

    });

})(jQuery);
