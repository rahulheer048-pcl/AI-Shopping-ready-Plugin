<?php

/**
 * Handles authenticated AI dashboard AJAX requests.
 *
 * @package AI_Shopping_Ready
 */

if (! defined('ABSPATH')) {
    exit;
}

class ASR_AI_Ajax
{
    public const NONCE_ACTION = 'asr_ai_dashboard';

    private $analysis_service;

    private $repository;

    /**
     * Initialize AJAX controller dependencies.
     */
    public function __construct(
        ASR_AI_Analysis $analysis_service,
        ASR_AI_Analysis_Repository $repository
    ) {
        $this->analysis_service = $analysis_service;

        $this->repository = $repository;
    }

    /**
     * Execute and persist a new AI analysis.
     */
    public function analyze_product()
    {
        $this->authorize_request();

        $product_id = $this->get_positive_integer(
            'product_id'
        );

        $this->authorize_product($product_id);

        try {

            // Execute the existing validated persistence flow.
            $result =
                $this->analysis_service->analyze_and_save(
                    $product_id
                );

            if (is_wp_error($result)) {

                $this->send_service_error($result);

                return;
            }

            // Return only dashboard-required fields.
            wp_send_json_success(
                array(
                    'analysis_id' =>
                        $result['analysis_id'],

                    'product_id' =>
                        $result['product_id'],

                    'request_id' =>
                        $result['request_id'],

                    'provider' =>
                        $result['provider'],

                    'model' =>
                        $result['model'],

                    'score' =>
                        $result['data']['score'],

                    'summary' =>
                        $result['data']['summary'],

                    'issues' =>
                        $result['data']['issues'],

                    'missing_information' =>
                        $result['data']['missing_information'],

                    'usage' =>
                        $result['usage'],

                    'analysis_completed_at' =>
                        $result['analysis_completed_at'],
                ),
                200
            );

        } catch (Throwable $exception) {

            $this->handle_exception($exception);
        }
    }

    /**
     * Retrieve a saved AI analysis.
     */
    public function get_analysis()
    {
        $this->authorize_request();

        $product_id = $this->get_positive_integer(
            'product_id'
        );

        $this->authorize_product($product_id);

        try {

            // Retrieve a specific record when an ID is supplied.
            if (isset($_POST['analysis_id'])) {

                $analysis_id =
                    $this->get_positive_integer(
                        'analysis_id'
                    );

                $result = $this->repository->get_analysis(
                    $analysis_id
                );

            } else {

                // Otherwise retrieve the latest saved analysis.
                $result =
                    $this->repository->get_latest_analysis(
                        $product_id
                    );
            }

            if (is_wp_error($result)) {

                $this->send_service_error($result);

                return;
            }

            // Prevent access to another product's analysis.
            if (
                $product_id !==
                $result['analysis']['product_id']
            ) {
                $this->send_error(
                    'analysis_not_found',
                    'AI analysis was not found.',
                    404
                );

                return;
            }

            // Do not expose stored product snapshots unnecessarily.
            wp_send_json_success(
                array(
                    'analysis_id' =>
                        $result['analysis_id'],

                    'analysis' =>
                        $result['analysis'],

                    'created_at' =>
                        $result['created_at'],
                ),
                200
            );

        } catch (Throwable $exception) {

            $this->handle_exception($exception);
        }
    }

    /**
     * Retrieve paginated analysis history.
     */
    public function get_history()
    {
        $this->authorize_request();

        $product_id = $this->get_positive_integer(
            'product_id'
        );

        $this->authorize_product($product_id);

        $page = $this->get_positive_integer(
            'history_page',
            1,
            100000
        );

        $limit = $this->get_positive_integer(
            'limit',
            10,
            50
        );

        try {

            $history =
                $this->repository->get_analysis_history(
                    $product_id,
                    $page,
                    $limit
                );

            if (is_wp_error($history)) {

                $this->send_service_error($history);

                return;
            }

            wp_send_json_success(
                $history,
                200
            );

        } catch (Throwable $exception) {

            $this->handle_exception($exception);
        }
    }

    /**
     * Retrieve current AI dashboard statistics.
     */
    public function get_statistics()
    {
        $this->authorize_request();

        try {

            $statistics =
                $this->repository->get_dashboard_statistics();

            if (is_wp_error($statistics)) {

                $this->send_service_error($statistics);

                return;
            }

            wp_send_json_success(
                $statistics,
                200
            );

        } catch (Throwable $exception) {

            $this->handle_exception($exception);
        }
    }

    /**
     * Verify request method, permissions and nonce.
     */
    private function authorize_request(): void
    {
        if (
            'POST' !==
            ($_SERVER['REQUEST_METHOD'] ?? '')
        ) {
            $this->send_error(
                'invalid_method',
                'Only POST requests are supported.',
                405
            );
        }

        if (! is_user_logged_in()) {

            $this->send_error(
                'authentication_required',
                'Authentication is required.',
                401
            );
        }

        if (
            ! current_user_can('manage_options') ||
            ! current_user_can('manage_woocommerce')
        ) {
            $this->send_error(
                'forbidden',
                'You cannot access AI analysis functionality.',
                403
            );
        }

        // Reject malformed nonce values before verification.
        if (
            ! isset($_POST['nonce']) ||
            ! is_string($_POST['nonce'])
        ) {
            $this->send_error(
                'invalid_nonce',
                'Invalid security token. Refresh the page.',
                403
            );
        }

        $nonce = sanitize_text_field(
            wp_unslash($_POST['nonce'])
        );

        if (
            ! wp_verify_nonce(
                $nonce,
                self::NONCE_ACTION
            )
        ) {
            $this->send_error(
                'invalid_nonce',
                'Invalid security token. Refresh the page.',
                403
            );
        }

        // Verify WooCommerce availability.
        if (
            ! class_exists('WooCommerce') ||
            ! function_exists('wc_get_product')
        ) {
            $this->send_error(
                'woocommerce_unavailable',
                'WooCommerce is unavailable.',
                503
            );
        }

        // Ensure the required database upgrade is complete.
        $upgrade_required =
            ASR_Database_Upgrader::is_upgrade_required();

        if (
            is_wp_error($upgrade_required) ||
            true === $upgrade_required
        ) {
            $this->send_error(
                'database_upgrade_required',
                'The plugin database is not ready.',
                503
            );
        }
    }

    /**
     * Verify product existence and access permissions.
     */
    private function authorize_product(
        int $product_id
    ): void {
        $post = get_post($product_id);

        if (
            ! $post instanceof WP_Post ||
            'product' !== $post->post_type ||
            'trash' === $post->post_status
        ) {
            $this->send_error(
                'product_not_found',
                'WooCommerce product was not found.',
                404
            );
        }

        if (! current_user_can('edit_post', $product_id)) {

            $this->send_error(
                'product_access_denied',
                'You cannot access this product.',
                403
            );
        }

        $product = wc_get_product($product_id);

        if (
            ! $product instanceof WC_Product ||
            $product_id !== $product->get_id()
        ) {
            $this->send_error(
                'product_not_found',
                'WooCommerce product was not found.',
                404
            );
        }
    }

    /**
     * Read a bounded positive integer from POST data.
     */
    private function get_positive_integer(
        string $field,
        ?int $default = null,
        int $maximum = PHP_INT_MAX
    ): int {
        if (
            ! isset($_POST[$field]) &&
            null !== $default
        ) {
            return $default;
        }

        $value = $_POST[$field] ?? null;

        if (
            ! is_string($value) &&
            ! is_int($value)
        ) {
            $this->send_error(
                'invalid_parameter',
                'Invalid request parameter.',
                400
            );
        }

        $value = wp_unslash((string) $value);

        if (
            ! preg_match(
                '/^[1-9][0-9]*$/D',
                $value
            )
        ) {
            $this->send_error(
                'invalid_parameter',
                'Invalid request parameter.',
                400
            );
        }

        $integer = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            array(
                'options' => array(
                    'min_range' => 1,
                    'max_range' => $maximum,
                ),
            )
        );

        if (false === $integer) {

            $this->send_error(
                'invalid_parameter',
                'Invalid request parameter.',
                400
            );
        }

        return $integer;
    }

    /**
     * Convert internal service errors into safe AJAX responses.
     */
    private function send_service_error(
        WP_Error $error
    ): void {
        $code = $error->get_error_code();

        // Do not expose raw provider or database error messages.
        $status = 500;

        $message = 'Unable to complete the AI operation.';

        $error_map = array(

            'asr_ai_repository_analysis_not_found' =>
                array(
                    404,
                    'No saved AI analysis was found.'
                ),

            'asr_ai_unauthorized' =>
                array(
                    403,
                    'You cannot analyze this product.'
                ),

            'asr_ai_persistence_unauthorized' =>
                array(
                    403,
                    'You cannot save this analysis.'
                ),

            'asr_connection_failed' =>
                array(
                    503,
                    'The Central AI Server is unavailable.'
                ),

            'asr_api_http_error' =>
                array(
                    502,
                    'The Central AI Server returned an error.'
                ),

            'asr_ai_database_upgrade_required' =>
                array(
                    503,
                    'The plugin database requires an upgrade.'
                ),

            'asr_ai_persistence_failed' =>
                array(
                    500,
                    'AI analysis completed but could not be saved.'
                ),
        );

        if (isset($error_map[$code])) {

            $status = $error_map[$code][0];

            $message = $error_map[$code][1];
        }

        // Preserve only safe recovery information.
        $data = $error->get_error_data();

        $context = array();

        if (
            is_array($data) &&
            true === ($data['ai_request_completed'] ?? false)
        ) {
            $context['ai_request_completed'] = true;

            $message =
                'AI analysis completed but persistence failed. '
                . 'Do not automatically retry the AI request.';
        }

        $this->send_error(
            $code,
            $message,
            $status,
            $context
        );
    }

    /**
     * Return a standardized JSON error.
     */
    private function send_error(
        string $code,
        string $message,
        int $status,
        array $context = array()
    ): void {
        wp_send_json_error(
            array(
                'code' => $code,
                'message' => $message,
                'context' => $context,
            ),
            $status
        );
    }

    /**
     * Handle unexpected AJAX execution failures.
     */
    private function handle_exception(
        Throwable $exception
    ): void {
        // Log only the exception type.
        error_log(
            '[ASR AI AJAX] ' . get_class($exception)
        );

        $this->send_error(
            'unexpected_error',
            'An unexpected AI operation error occurred.',
            500
        );
    }
}