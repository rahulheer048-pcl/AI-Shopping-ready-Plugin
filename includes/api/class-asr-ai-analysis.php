
<?php

/**
 * Coordinates WooCommerce product AI analysis.
 *
 * @package AI_Shopping_Ready
 */

// Prevent direct file access.
if (!defined('ABSPATH')) {
    exit;
}

class ASR_AI_Analysis
{
    /**
     * Existing WooCommerce product repository.
     *
     * @var ASR_Product_Repository
     */
    private $product_repository;

    /**
     * Existing product data extraction module.
     *
     * @var ASR_Product_Data
     */
    private $product_data;

    /**
     * Central API product mapper.
     *
     * @var ASR_Product_Mapper
     */
    private $product_mapper;

    /**
     * Central AI Server API client.
     *
     * @var ASR_API_Client
     */
    private $api_client;

    /**
     * Initialize the existing analysis dependencies.
     *
     * Optional dependency injection supports isolated testing.
     */
    public function __construct(
        ?ASR_Product_Repository $product_repository = null,
        ?ASR_Product_Data $product_data = null,
        ?ASR_Product_Mapper $product_mapper = null,
        ?ASR_API_Client $api_client = null
    ) {
        $this->product_repository =
            $product_repository ?? new ASR_Product_Repository();

        $this->product_data =
            $product_data ?? new ASR_Product_Data(
                new ASR_Product_Taxonomy()
            );

        $this->product_mapper =
            $product_mapper ?? new ASR_Product_Mapper();

        $this->api_client =
            $api_client ?? new ASR_API_Client();
    }

    /**
     * Execute AI analysis for a WooCommerce product.
     *
     * @param mixed $product_id WooCommerce product identifier.
     * @return array|WP_Error
     */
    public function analyze_product($product_id)
    {
        // Preserve the existing analysis-only behavior.
        return $this->execute_analysis(
            $product_id,
            false
        );
    }

    /**
     * Execute and permanently save an AI product analysis.
     *
     * @param mixed $product_id WooCommerce product identifier.
     * @return array|WP_Error
     */
    public function analyze_and_save($product_id)
    {
        return $this->execute_analysis(
            $product_id,
            true
        );
    }

    /**
     * Execute the shared AI analysis workflow.
     *
     * @param mixed $product_id WooCommerce product identifier.
     * @param bool  $persist Whether to persist the result.
     * @return array|WP_Error
     */
    private function execute_analysis(
        $product_id,
        bool $persist
    ) {
        try {

            // Step 1: Verify that the caller is authorized.
            $authorization = $this->validate_authorization();

            if (is_wp_error($authorization)) {
                return $authorization;
            }

            // Step 2: Validate and normalize the product ID.
            $product_id = $this->validate_product_id(
                $product_id
            );

            if (is_wp_error($product_id)) {
                return $product_id;
            }

            // Step 3: Validate Central AI Server configuration.
            $configuration = ASR_API_Config::validate();

            if (is_wp_error($configuration)) {
                return $configuration;
            }

            // Verify persistence availability before consuming AI resources.
            if ($persist) {

                if (
                    !class_exists('ASR_AI_Response_Handler') ||
                    !class_exists('ASR_AI_Analysis_Repository')
                ) {
                    return new WP_Error(
                        'asr_ai_persistence_unavailable',
                        'AI analysis storage is currently unavailable.'
                    );
                }

                $upgrade_required =
                    ASR_Database_Upgrader::is_upgrade_required();

                if (is_wp_error($upgrade_required)) {
                    return $upgrade_required;
                }

                if (true === $upgrade_required) {
                    return new WP_Error(
                        'asr_ai_database_upgrade_required',
                        'The database must be upgraded before saving AI analyses.'
                    );
                }

                $schema_verified =
                    ASR_Database::verify_analysis_schema();

                if (is_wp_error($schema_verified)) {
                    return $schema_verified;
                }
            }

            // Step 4: Verify WooCommerce availability.
            if (!function_exists('wc_get_product')) {
                return new WP_Error(
                    'asr_woocommerce_unavailable',
                    'WooCommerce is currently unavailable.'
                );
            }

            // Step 5: Retrieve the actual WooCommerce product.
            $product = $this->product_repository->get_product(
                $product_id
            );

            if (is_wp_error($product)) {
                return $product;
            }

            if (!$product instanceof WC_Product) {
                return new WP_Error(
                    'asr_ai_product_not_found',
                    'The requested product could not be found.'
                );
            }

            // Verify the retrieved product identity.
            if ($product->get_id() !== $product_id) {
                return new WP_Error(
                    'asr_ai_product_id_mismatch',
                    'The retrieved product ID does not match.'
                );
            }

            // Step 6: Verify product-specific permissions.
            if (!current_user_can('edit_post', $product_id)) {
                return new WP_Error(
                    'asr_ai_product_access_denied',
                    'You are not authorized to analyze this product.'
                );
            }

            // Step 7: Verify product eligibility.
            $eligibility = $this->validate_product_eligibility(
                $product
            );

            if (is_wp_error($eligibility)) {
                return $eligibility;
            }

            // Record the analysis start time in UTC.
            $started_at = current_time('mysql', true);

            // Step 8: Extract standardized product information.
            $extracted_data = $this->product_data->extract(
                $product
            );

            if (is_wp_error($extracted_data)) {
                return $extracted_data;
            }

            // Verify extraction output and product identity.
            if (
                !is_array($extracted_data) ||
                ($extracted_data['id'] ?? null) !== $product_id
            ) {
                return new WP_Error(
                    'asr_ai_invalid_extracted_data',
                    'The extracted product information is invalid.'
                );
            }

            // Step 9: Map the product to the Central API contract.
            $mapped_data = $this->product_mapper->map(
                $extracted_data
            );

            if (is_wp_error($mapped_data)) {
                return $mapped_data;
            }

            // Verify the mapped product identity.
            if (
                !is_array($mapped_data) ||
                ($mapped_data['id'] ?? null) !== $product_id
            ) {
                return new WP_Error(
                    'asr_ai_invalid_mapped_data',
                    'The mapped product information is invalid.'
                );
            }

            // Step 10: Remove unnecessary HTML from descriptions.
            $mapped_data = $this->prepare_descriptions(
                $mapped_data
            );

            // Step 11: Execute the authenticated AI request.
            $response = $this->api_client->analyze_product(
                $mapped_data
            );

            if (is_wp_error($response)) {
                return $response;
            }

            // Step 12: Verify the final response identity and status.
            if (
                !is_array($response) ||
                ($response['success'] ?? null) !== true ||
                ($response['product_id'] ?? null) !== $product_id ||
                ($response['request_status'] ?? null)
                !== 'completed' ||
                !isset($response['request_id']) ||
                !is_string($response['request_id']) ||
                trim($response['request_id']) === '' ||
                !isset($response['data']) ||
                !is_array($response['data'])
            ) {
                return new WP_Error(
                    'asr_ai_invalid_response',
                    'The Central Server returned an invalid analysis.'
                );
            }

            // Record the successful completion time in UTC.
            $completed_at = current_time('mysql', true);

            // Step 13: Build the normalized AI analysis result.
            $analysis_result = [
                'success' => true,

                'analysis_type' => 'ai',

                'product_id' => $product_id,

                'request_id' => $response['request_id'],

                'request_status' => 'completed',

                'provider' => $response['provider'] ?? null,

                'model' => $response['model'] ?? null,

                'data' => [
                    'score' => $response['data']['score'],

                    'summary' => $response['data']['summary'],

                    'issues' => $response['data']['issues'],

                    'missing_information' =>
                    $response['data']['missing_information'],
                ],

                'usage' => $response['usage'] ?? null,

                'metadata' => $response['metadata'] ?? null,

                'analysis_started_at' => $started_at,

                'analysis_completed_at' => $completed_at,
            ];

            // Step 14: Preserve the existing analysis-only workflow.
            if (!$persist) {
                return $analysis_result;
            }

            // Step 15: Validate and persist the completed AI analysis.
            return $this->persist_analysis(
                $analysis_result,
                $mapped_data,
                $product_id
            );
        } catch (\Throwable $exception) {

            // Log only the exception type, never product data or tokens.
            error_log(
                '[ASR] AI analysis execution failed: ' .
                    get_class($exception)
            );

            // Return a safe error without exposing internal details.
            return new WP_Error(
                'asr_ai_execution_failed',
                'An unexpected error occurred during AI analysis.'
            );
        }
    }

    /**
     * Validate and persist a completed AI analysis.
     *
     * The snapshot must be the same mapped product data
     * supplied to the Central API client.
     *
     * @param array $analysis_result Completed AI response.
     * @param array $product_snapshot Analyzed product snapshot.
     * @param int   $product_id WooCommerce product identifier.
     * @return array|WP_Error
     */
    private function persist_analysis(
        array $analysis_result,
        array $product_snapshot,
        int $product_id
    ) {
        $request_id = $analysis_result['request_id'];

        try {

            // Verify that the required persistence classes exist.
            if (
                !class_exists('ASR_AI_Response_Handler') ||
                !class_exists('ASR_AI_Analysis_Repository')
            ) {
                return new WP_Error(
                    'asr_ai_persistence_unavailable',
                    'AI analysis storage is currently unavailable.',
                    [
                        'request_id' => $request_id,
                        'ai_request_completed' => true,
                    ]
                );
            }

            // Verify the identity of the original product snapshot.
            if (
                ($product_snapshot['id'] ?? null) !== $product_id
            ) {
                return new WP_Error(
                    'asr_ai_snapshot_mismatch',
                    'The analyzed product snapshot does not match.',
                    [
                        'request_id' => $request_id,
                        'ai_request_completed' => true,
                    ]
                );
            }

            // Recheck permissions before permanently saving data.
            if (
                !is_user_logged_in() ||
                !current_user_can('manage_woocommerce') ||
                !current_user_can('edit_post', $product_id)
            ) {
                return new WP_Error(
                    'asr_ai_persistence_unauthorized',
                    'You are not authorized to save this analysis.',
                    [
                        'request_id' => $request_id,
                        'ai_request_completed' => true,
                    ]
                );
            }

            // Normalize the AI response for database persistence.
            $response_handler = new ASR_AI_Response_Handler();

            $prepared_response = $response_handler->prepare(
                $analysis_result,
                $product_id
            );

            if (is_wp_error($prepared_response)) {
                return new WP_Error(
                    'asr_ai_response_preparation_failed',
                    'The AI analysis could not be prepared for storage.',
                    [
                        'request_id' => $request_id,
                        'ai_request_completed' => true,
                        'original_error_code' =>
                        $prepared_response->get_error_code(),
                    ]
                );
            }

            // Initialize the existing AI persistence repository.
            $repository = new ASR_AI_Analysis_Repository();

            // Store the response and the original outgoing snapshot.
            $analysis_id = $repository->save_analysis(
                $prepared_response,
                $product_snapshot
            );

            if (is_wp_error($analysis_id)) {

                // Log only the safe internal error code.
                error_log(
                    '[ASR] AI analysis persistence failed: ' .
                        $analysis_id->get_error_code()
                );

                return new WP_Error(
                    'asr_ai_persistence_failed',
                    'AI analysis completed but could not be saved.',
                    [
                        'request_id' => $request_id,
                        'ai_request_completed' => true,
                        'original_error_code' =>
                        $analysis_id->get_error_code(),
                    ]
                );
            }

            // Verify the returned database identifier.
            if (
                !is_int($analysis_id) ||
                $analysis_id <= 0
            ) {
                return new WP_Error(
                    'asr_ai_invalid_analysis_id',
                    'The saved analysis could not be confirmed.',
                    [
                        'request_id' => $request_id,
                        'ai_request_completed' => true,
                    ]
                );
            }

            // Return the original analysis result with storage details.
            $analysis_result['analysis_id'] = $analysis_id;

            $analysis_result['persistence_status'] = 'saved';

            $analysis_result['database_persistence_performed'] =
                true;

            // Return the same normalized findings that were saved.
            $analysis_result['data'] = [
                'score' => $prepared_response['score'],

                'summary' => $prepared_response['summary'],

                'issues' => $prepared_response['issues'],

                'missing_information' =>
                $prepared_response['missing_information'],
            ];

            return $analysis_result;
        } catch (\Throwable $exception) {

            // Never log product content, credentials or raw responses.
            error_log(
                '[ASR] AI persistence exception: ' .
                    get_class($exception)
            );

            return new WP_Error(
                'asr_ai_persistence_exception',
                'An unexpected error occurred while saving the analysis.',
                [
                    'request_id' => $request_id,
                    'ai_request_completed' => true,
                ]
            );
        }
    }

    /**
     * Verify the current WordPress user's permissions.
     *
     * @return true|WP_Error
     */
    private function validate_authorization()
    {
        // Do not bypass authorization for CLI execution.
        if (
            !is_user_logged_in() ||
            !current_user_can('manage_woocommerce')
        ) {
            return new WP_Error(
                'asr_ai_unauthorized',
                'You are not authorized to execute AI analysis.'
            );
        }

        return true;
    }

    /**
     * Validate a positive WooCommerce product identifier.
     *
     * @param mixed $product_id Product identifier.
     * @return int|WP_Error
     */
    private function validate_product_id($product_id)
    {
        // Reject unsupported input types before normalization.
        if (
            !is_int($product_id) &&
            !is_string($product_id)
        ) {
            return new WP_Error(
                'asr_ai_invalid_product_id',
                'A valid product ID is required.'
            );
        }

        // Reject malformed numeric strings.
        if (
            is_string($product_id) &&
            !preg_match('/^[1-9][0-9]*$/D', $product_id)
        ) {
            return new WP_Error(
                'asr_ai_invalid_product_id',
                'A valid product ID is required.'
            );
        }

        // Validate the integer range without unsafe coercion.
        $validated_id = filter_var(
            $product_id,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                ],
            ]
        );

        if ($validated_id === false) {
            return new WP_Error(
                'asr_ai_invalid_product_id',
                'A valid product ID is required.'
            );
        }

        return $validated_id;
    }

    /**
     * Verify whether a product is eligible for external AI analysis.
     *
     * @param WC_Product $product WooCommerce product.
     * @return true|WP_Error
     */
    private function validate_product_eligibility(
        WC_Product $product
    ) {
        // Restrict the initial integration to published products.
        if ($product->get_status() !== 'publish') {
            return new WP_Error(
                'asr_ai_product_not_published',
                'Only published products can be analyzed.'
            );
        }

        // Individual variations require a separate analysis contract.
        if ($product->get_type() === 'variation') {
            return new WP_Error(
                'asr_ai_unsupported_product_type',
                'Individual product variations are not supported.'
            );
        }

        // Verify the underlying WordPress product record.
        $post = get_post($product->get_id());

        if (
            !$post instanceof WP_Post ||
            $post->post_type !== 'product' ||
            $post->post_status !== 'publish'
        ) {
            return new WP_Error(
                'asr_ai_invalid_product_record',
                'The product record is not eligible for AI analysis.'
            );
        }

        // Never send password-protected product content externally.
        if ($post->post_password !== '') {
            return new WP_Error(
                'asr_ai_password_protected_product',
                'Password-protected products cannot be analyzed.'
            );
        }

        // Exclude hidden catalog products from the initial integration.
        if ($product->get_catalog_visibility() === 'hidden') {
            return new WP_Error(
                'asr_ai_hidden_product',
                'Hidden products cannot be analyzed.'
            );
        }

        return true;
    }

    /**
     * Clean descriptions in the outgoing API payload only.
     *
     * Original WooCommerce product content remains unchanged.
     *
     * @param array $product_data Mapped product data.
     * @return array
     */
    private function prepare_descriptions(
        array $product_data
    ): array {
        $fields = [
            'description',
            'short_description',
        ];

        foreach ($fields as $field) {

            // Preserve unavailable information.
            if (
                !isset($product_data[$field]) ||
                !is_string($product_data[$field])
            ) {
                continue;
            }

            $description = $product_data[$field];

            // Remove HTML comments and embedded metadata.
            $description = preg_replace(
                '/<!--.*?(?:-->|$)/s',
                '',
                $description
            ) ?? $description;

            // Preserve separation between common HTML blocks.
            $description = preg_replace(
                '/<br\s*\/?>|<\/(?:p|div|li|h[1-6]|tr|td|th)>/i',
                "\n",
                $description
            ) ?? $description;

            // Remove HTML tags, scripts and styles.
            $description = wp_strip_all_tags(
                $description,
                false
            );

            // Decode HTML entities into readable text.
            $description = html_entity_decode(
                $description,
                ENT_QUOTES | ENT_HTML5,
                'UTF-8'
            );

            // Remove any markup exposed by entity decoding.
            $description = wp_strip_all_tags(
                $description,
                false
            );

            // Normalize repeated horizontal whitespace.
            $description = preg_replace(
                '/[ \t]+/',
                ' ',
                $description
            ) ?? $description;

            // Reduce excessive blank lines.
            $description = preg_replace(
                '/(?:\r\n|\r|\n){3,}/',
                "\n\n",
                $description
            ) ?? $description;

            // Update only the outgoing product payload.
            $product_data[$field] = trim($description);
        }

        return $product_data;
    }
}
