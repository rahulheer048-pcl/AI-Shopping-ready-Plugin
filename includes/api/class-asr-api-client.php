<?php

/**
 * Central AI Server HTTP API Client.
 *
 * @package AI_Shopping_Ready
 */

// Prevent direct file access.
if (!defined('ABSPATH')) {
    exit;
}

class ASR_API_Client
{
    /**
     * Maximum allowed JSON request size in bytes.
     */
    private const MAX_REQUEST_BYTES = 65536;

    /**
     * Maximum allowed HTTP response size in bytes.
     */
    private const MAX_RESPONSE_BYTES = 1048576;

    /**
     * Check Central AI Server availability.
     *
     * @return array|WP_Error
     */
    public function check_connection()
    {
        return $this->request(
            'GET',
            '/api/v1/health',
            null,
            false
        );
    }

    /**
     * Verify development authentication credentials.
     *
     * This endpoint is available in local development only.
     *
     * @return array|WP_Error
     */
    public function verify_authentication()
    {
        return $this->request(
            'GET',
            '/api/v1/auth/test'
        );
    }

    /**
     * Send product data for Central AI analysis.
     *
     * @param array $product Product information.
     * @return array|WP_Error
     */
    public function analyze_product(array $product)
    {
        // Reject empty product information.
        if (empty($product)) {
            return new WP_Error(
                'asr_empty_product',
                'Product information cannot be empty.'
            );
        }

        // Validate the required product identifier.
        if (
            !isset($product['id']) ||
            !is_int($product['id']) ||
            $product['id'] <= 0
        ) {
            return new WP_Error(
                'asr_invalid_product_id',
                'A valid product ID is required.'
            );
        }

        // Validate the required product name.
        if (
            !isset($product['name']) ||
            !is_string($product['name']) ||
            trim($product['name']) === ''
        ) {
            return new WP_Error(
                'asr_invalid_product_name',
                'A valid product name is required.'
            );
        }

        // Prepare the Central Server request structure.
        $payload = [
            'product' => $product,
        ];

        // Send the authenticated analysis request.
        $response = $this->request(
            'POST',
            '/api/v1/analyze',
            $payload
        );

        if (is_wp_error($response)) {
            return $response;
        }

        // Validate the essential analysis response fields.
        if (
            !isset($response['request_id']) ||
            !is_string($response['request_id']) ||
            trim($response['request_id']) === '' ||
            ($response['request_status'] ?? null) !== 'completed' ||
            ($response['product_id'] ?? null) !== $product['id'] ||
            !isset($response['data']) ||
            !is_array($response['data'])
        ) {
            return new WP_Error(
                'asr_invalid_analysis_response',
                'Central Server returned an invalid analysis response.'
            );
        }

        $data = $response['data'];

        // Validate the AI analysis score.
        if (
            !isset($data['score']) ||
            !is_int($data['score']) ||
            $data['score'] < 0 ||
            $data['score'] > 100
        ) {
            return new WP_Error(
                'asr_invalid_analysis_score',
                'Central Server returned an invalid analysis score.'
            );
        }

        // Validate the analysis summary and issue collections.
        if (
            !isset($data['summary']) ||
            !is_string($data['summary']) ||
            trim($data['summary']) === '' ||
            !isset($data['issues']) ||
            !is_array($data['issues']) ||
            !isset($data['missing_information']) ||
            !is_array($data['missing_information'])
        ) {
            return new WP_Error(
                'asr_invalid_analysis_data',
                'Central Server returned incomplete analysis data.'
            );
        }

        // Ensure issue collections contain lists of strings.
        foreach (['issues', 'missing_information'] as $field) {

            if (array_values($data[$field]) !== $data[$field]) {
                return new WP_Error(
                    'asr_invalid_analysis_data',
                    'Central Server returned an invalid analysis list.'
                );
            }

            foreach ($data[$field] as $item) {
                if (!is_string($item) || trim($item) === '') {
                    return new WP_Error(
                        'asr_invalid_analysis_data',
                        'Central Server returned an invalid analysis item.'
                    );
                }
            }
        }

        // Return the validated analysis response.
        return $response;
    }

    /**
     * Execute an HTTP request to the Central AI Server.
     *
     * @param string     $method        HTTP request method.
     * @param string     $endpoint      API endpoint.
     * @param array|null $payload       Optional request payload.
     * @param bool       $authenticated Whether authentication is required.
     * @return array|WP_Error
     */
    private function request(
        string $method,
        string $endpoint,
        ?array $payload = null,
        bool $authenticated = true
    ) {
        // Validate the configuration before sending requests.
        $validation = ASR_API_Config::validate();

        if (is_wp_error($validation)) {
            return $validation;
        }

        // Construct the complete API URL.
        $url = ASR_API_Config::get_base_url() . $endpoint;

        // Prepare common HTTP headers.
        $headers = [
            'Accept' => 'application/json',
        ];

        // Attach authentication only when required.
        if ($authenticated) {
            $headers['Authorization'] =
                'Bearer ' . ASR_API_Config::get_token();
        }

        // Prepare secure HTTP request options.
        $args = [
            'timeout'             => ASR_API_Config::get_timeout(),
            'headers'             => $headers,
            'redirection'         => 0,
            'sslverify'           => true,
            'blocking'            => true,
            'limit_response_size' => self::MAX_RESPONSE_BYTES + 1,
        ];

        // Prepare JSON data for POST requests.
        if ($method === 'POST') {

            $body = wp_json_encode($payload);

            if ($body === false) {
                return new WP_Error(
                    'asr_json_encoding_failed',
                    'Unable to encode the API request.'
                );
            }

            // Reject requests exceeding the Central Server limit.
            if (strlen($body) > self::MAX_REQUEST_BYTES) {
                return new WP_Error(
                    'asr_request_too_large',
                    'Product information exceeds the API request limit.'
                );
            }

            $args['headers']['Content-Type'] =
                'application/json';

            $args['body'] = $body;

            // Execute the POST request.
            $response = wp_remote_post($url, $args);

        } elseif ($method === 'GET') {

            // Execute the GET request.
            $response = wp_remote_get($url, $args);

        } else {

            return new WP_Error(
                'asr_invalid_http_method',
                'Unsupported API request method.'
            );
        }

        // Handle network and transport failures safely.
        if (is_wp_error($response)) {
            return new WP_Error(
                'asr_connection_failed',
                'Unable to communicate with the Central AI Server.'
            );
        }

        // Validate and normalize the HTTP response.
        return $this->handle_response($response);
    }

    /**
     * Validate and normalize the Central Server response.
     *
     * @param array $response WordPress HTTP response.
     * @return array|WP_Error
     */
    private function handle_response(array $response)
    {
        // Retrieve the HTTP status code.
        $status_code = (int)
            wp_remote_retrieve_response_code($response);

        // Retrieve the response body.
        $body = wp_remote_retrieve_body($response);

        // Reject oversized responses.
        if (strlen($body) > self::MAX_RESPONSE_BYTES) {
            return new WP_Error(
                'asr_response_too_large',
                'Central Server response exceeds the permitted size.'
            );
        }

        // Decode the JSON response.
        $decoded = json_decode($body, true, 64);

        // Handle unsuccessful HTTP responses.
        if ($status_code !== 200) {

            $server_error_code = '';

            // Accept only safe machine-readable error codes.
            if (
                is_array($decoded) &&
                isset($decoded['error']['code']) &&
                is_string($decoded['error']['code']) &&
                preg_match(
                    '/^[a-z0-9_]{1,100}$/D',
                    $decoded['error']['code']
                ) === 1
            ) {
                $server_error_code = $decoded['error']['code'];
            }

            // Use safe local messages instead of raw server errors.
            $messages = [
                400 => 'Central Server rejected the request.',
                401 => 'Central Server authentication failed.',
                403 => 'Central Server access was denied.',
                404 => 'Central Server endpoint was not found.',
                405 => 'Central Server rejected the HTTP method.',
                413 => 'API request exceeds the permitted size.',
                415 => 'Central Server rejected the content type.',
                429 => 'Central Server request limit was reached.',
                500 => 'Central Server encountered an internal error.',
                502 => 'Central Server could not complete AI processing.',
                503 => 'Central AI service is currently unavailable.',
                504 => 'Central AI processing timed out.',
            ];

            return new WP_Error(
                'asr_api_http_error',
                $messages[$status_code]
                    ?? 'Central Server returned an unexpected HTTP status.',
                [
                    'http_status' => $status_code,
                    'server_error_code' => $server_error_code,
                ]
            );
        }

        // Reject malformed or unexpected JSON responses.
        if (
            json_last_error() !== JSON_ERROR_NONE ||
            !is_array($decoded)
        ) {
            return new WP_Error(
                'asr_invalid_json_response',
                'Central Server returned an invalid JSON response.'
            );
        }

        // Verify the API success flag.
        if (($decoded['success'] ?? null) !== true) {
            return new WP_Error(
                'asr_api_request_failed',
                'Central Server did not confirm request success.'
            );
        }

        // Return the successful API response.
        return $decoded;
    }
}
