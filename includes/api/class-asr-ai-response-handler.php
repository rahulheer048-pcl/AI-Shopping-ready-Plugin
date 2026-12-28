<?php

/**
 * Validates and prepares AI analysis results for persistence.
 *
 * @package AI_Shopping_Ready
 */

if (! defined('ABSPATH')) {
    exit;
}

class ASR_AI_Response_Handler
{
    private const RESPONSE_VERSION = '1.0.0';

    private const MAX_SUMMARY_BYTES = 16000;

    private const MAX_ITEM_BYTES = 4000;

    private const MAX_LIST_ITEMS = 100;

    /**
     * Prepare an AI analysis result for database persistence.
     *
     * @param mixed $response AI analysis response.
     * @param int $expected_product_id Expected WooCommerce product ID.
     * @return array|WP_Error
     */
    public function prepare($response, int $expected_product_id)
    {
        // Preserve errors returned by the existing analysis service.
        if (is_wp_error($response)) {
            return $response;
        }

        if (
            $expected_product_id <= 0 ||
            ! is_array($response) ||
            true !== ($response['success'] ?? false) ||
            'ai' !== ($response['analysis_type'] ?? null) ||
            'completed' !== ($response['request_status'] ?? null)
        ) {
            return $this->error(
                'invalid_response',
                'Invalid or incomplete AI analysis response.'
            );
        }

        // Ensure the response belongs to the requested product.
        if (
            $expected_product_id !==
            ($response['product_id'] ?? null)
        ) {
            return $this->error(
                'product_mismatch',
                'AI response product identity does not match.'
            );
        }

        $request_id = $response['request_id'] ?? null;

        // Validate the Central Server request UUID.
        if (
            ! is_string($request_id) ||
            ! preg_match(
                '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD',
                $request_id
            )
        ) {
            return $this->error(
                'invalid_request_id',
                'Invalid AI request identifier.'
            );
        }

        $provider = $response['provider'] ?? null;
        $model = $response['model'] ?? null;

        // Validate provider and model identifiers.
        if (
            ! $this->valid_identifier($provider, 50) ||
            ! $this->valid_identifier($model, 100)
        ) {
            return $this->error(
                'invalid_provider',
                'Invalid AI provider or model.'
            );
        }

        $data = $response['data'] ?? null;

        if (! is_array($data)) {
            return $this->error(
                'invalid_data',
                'AI analysis data is missing.'
            );
        }

        $score = $data['score'] ?? null;

        // Preserve the original AI score without recalculation.
        if (
            ! is_int($score) ||
            $score < 0 ||
            $score > 100
        ) {
            return $this->error(
                'invalid_score',
                'AI analysis score must be an integer from 0 to 100.'
            );
        }

        $summary = $this->normalize_text(
            $data['summary'] ?? null,
            self::MAX_SUMMARY_BYTES
        );

        if (is_wp_error($summary)) {
            return $summary;
        }

        // Normalize AI issues and missing information separately.
        $issues = $this->normalize_list(
            $data['issues'] ?? null
        );

        if (is_wp_error($issues)) {
            return $issues;
        }

        $missing_information = $this->normalize_list(
            $data['missing_information'] ?? null
        );

        if (is_wp_error($missing_information)) {
            return $missing_information;
        }

        $usage = $this->normalize_usage(
            $response['usage'] ?? null
        );

        if (is_wp_error($usage)) {
            return $usage;
        }

        $metadata = $this->normalize_metadata(
            $response['metadata'] ?? null
        );

        if (is_wp_error($metadata)) {
            return $metadata;
        }

        $started_at = $response['analysis_started_at'] ?? null;
        $completed_at = $response['analysis_completed_at'] ?? null;

        // Validate UTC timestamps and chronological ordering.
        if (
            ! $this->valid_timestamp($started_at) ||
            ! $this->valid_timestamp($completed_at) ||
            strcmp($completed_at, $started_at) < 0
        ) {
            return $this->error(
                'invalid_timestamps',
                'Invalid AI analysis timestamps.'
            );
        }

        // Return a persistence-ready response.
        return array(
            'response_version' => self::RESPONSE_VERSION,

            'analysis_type' => 'ai',

            'product_id' => $expected_product_id,

            'request_id' => strtolower($request_id),

            'request_status' => 'completed',

            'provider' => $provider,

            'model' => $model,

            'score' => $score,

            'summary' => $summary,

            'issues' => $issues,

            'total_issues' => count($issues),

            'missing_information' => $missing_information,

            'total_missing_information' =>
            count($missing_information),

            'usage' => $usage,

            'metadata' => $metadata,

            'analysis_started_at' => $started_at,

            'analysis_completed_at' => $completed_at,
        );
    }

    /**
     * Validate a provider or model identifier.
     */
    private function valid_identifier($value, int $max_bytes): bool
    {
        return
            is_string($value) &&
            strlen($value) <= $max_bytes &&
            1 === preg_match(
                '/^[a-zA-Z0-9][a-zA-Z0-9._:\/-]*$/D',
                $value
            );
    }

    /**
     * Convert AI-generated content into bounded, stable plain text.
     *
     * Repeated normalization must produce the same result.
     */
    private function normalize_text($value, int $max_bytes)
    {
        if (
            ! is_string($value) ||
            strlen($value) > $max_bytes ||
            1 !== preg_match('//u', $value)
        ) {
            return $this->error(
                'invalid_text',
                'Invalid AI-generated text.'
            );
        }

        // Limit normalization passes to prevent excessive processing.
        $max_passes = 10;

        $stable = false;

        for ($pass = 0; $pass < $max_passes; $pass++) {

            $previous = $value;

            // Decode HTML entities, including nested encodings.
            $value = html_entity_decode(
                $value,
                ENT_QUOTES | ENT_HTML5,
                'UTF-8'
            );

            // Remove HTML tags, scripts and styles.
            $value = wp_strip_all_tags($value);

            // Remove unsafe ASCII control characters.
            $value = preg_replace(
                '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u',
                '',
                $value
            );

            if (! is_string($value)) {
                return $this->error(
                    'invalid_text',
                    'AI text normalization failed.'
                );
            }

            // Normalize repeated whitespace.
            $value = preg_replace('/\s+/u', ' ', $value);

            if (! is_string($value)) {
                return $this->error(
                    'invalid_text',
                    'AI text normalization failed.'
                );
            }

            $value = trim($value);

            // Verify the normalized text remains within its limits.
            if (
                '' === $value ||
                strlen($value) > $max_bytes ||
                1 !== preg_match('//u', $value)
            ) {
                return $this->error(
                    'invalid_text',
                    'AI-generated text is empty or invalid.'
                );
            }

            // Stop when another normalization pass changes nothing.
            if ($value === $previous) {

                $stable = true;

                break;
            }
        }

        // Reject excessively nested or unstable encoded content.
        if (! $stable) {
            return $this->error(
                'unstable_text',
                'AI-generated text could not be safely normalized.'
            );
        }

        return $value;
    }

    /**
     * Normalize a sequential list of AI-generated strings.
     */
    private function normalize_list($items)
    {
        if (
            ! is_array($items) ||
            array_values($items) !== $items ||
            count($items) > self::MAX_LIST_ITEMS
        ) {
            return $this->error(
                'invalid_list',
                'Invalid AI-generated information list.'
            );
        }

        $normalized = array();

        foreach ($items as $item) {

            $text = $this->normalize_text(
                $item,
                self::MAX_ITEM_BYTES
            );

            if (is_wp_error($text)) {
                return $text;
            }

            // Remove exact duplicates after normalization.
            if (! in_array($text, $normalized, true)) {
                $normalized[] = $text;
            }
        }

        return $normalized;
    }

    /**
     * Validate token consumption without inventing missing values.
     */
    private function normalize_usage($usage)
    {
        $normalized = array(
            'input_tokens' => null,
            'output_tokens' => null,
            'total_tokens' => null,
        );

        // Missing provider usage must remain unknown.
        if (null === $usage) {
            return $normalized;
        }

        if (! is_array($usage)) {
            return $this->error(
                'invalid_usage',
                'Invalid AI token usage information.'
            );
        }

        foreach ($normalized as $field => $default) {

            $value = $usage[$field] ?? null;

            if (
                null !== $value &&
                (
                    ! is_int($value) ||
                    $value < 0 ||
                    $value > 4294967295
                )
            ) {
                return $this->error(
                    'invalid_usage',
                    'Invalid token count.'
                );
            }

            $normalized[$field] = $value;
        }

        $input = $normalized['input_tokens'];
        $output = $normalized['output_tokens'];
        $total = $normalized['total_tokens'];

        // Verify arithmetic when all token counts are available.
        if (
            null !== $input &&
            null !== $output &&
            null !== $total &&
            ($input + $output) !== $total
        ) {
            return $this->error(
                'invalid_usage',
                'AI token totals are inconsistent.'
            );
        }

        return $normalized;
    }

    /**
     * Validate and allowlist provider response metadata.
     */
    private function normalize_metadata($metadata)
    {
        $normalized = array(
            'provider_request_id' => null,
            'duration_ms' => null,
            'finish_reason' => null,
            'http_status' => null,
        );

        if (null === $metadata) {
            return $normalized;
        }

        if (! is_array($metadata)) {
            return $this->error(
                'invalid_metadata',
                'Invalid AI response metadata.'
            );
        }

        $provider_request_id =
            $metadata['provider_request_id'] ?? null;

        $duration_ms =
            $metadata['duration_ms'] ?? null;

        $finish_reason =
            $metadata['finish_reason'] ?? null;

        $http_status =
            $metadata['http_status'] ?? null;

        if (
            null !== $provider_request_id &&
            ! $this->valid_identifier(
                $provider_request_id,
                255
            )
        ) {
            return $this->error(
                'invalid_metadata',
                'Invalid provider request identifier.'
            );
        }

        if (
            null !== $duration_ms &&
            (
                ! is_int($duration_ms) ||
                $duration_ms < 0 ||
                $duration_ms > 4294967295
            )
        ) {
            return $this->error(
                'invalid_metadata',
                'Invalid AI execution duration.'
            );
        }

        // A completed Groq response must not be truncated.
        if (
            null !== $finish_reason &&
            'stop' !== $finish_reason
        ) {
            return $this->error(
                'invalid_metadata',
                'AI response did not finish successfully.'
            );
        }

        if (
            null !== $http_status &&
            200 !== $http_status
        ) {
            return $this->error(
                'invalid_metadata',
                'Invalid provider HTTP response status.'
            );
        }

        return array(
            'provider_request_id' => $provider_request_id,
            'duration_ms' => $duration_ms,
            'finish_reason' => $finish_reason,
            'http_status' => $http_status,
        );
    }

    /**
     * Validate a UTC MySQL-format timestamp.
     */
    private function valid_timestamp($value): bool
    {
        if (
            ! is_string($value) ||
            ! preg_match(
                '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',
                $value
            )
        ) {
            return false;
        }

        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $value,
            new DateTimeZone('UTC')
        );

        return
            false !== $date &&
            $date->format('Y-m-d H:i:s') === $value;
    }

    /**
     * Generate a standardized WordPress error.
     */
    private function error(
        string $code,
        string $message
    ): WP_Error {
        return new WP_Error(
            'asr_ai_response_' . $code,
            $message
        );
    }
}
