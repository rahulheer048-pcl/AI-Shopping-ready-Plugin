<?php

/**
 * Central AI Server API configuration.
 *
 * @package AI_Shopping_Ready
 */

// Prevent direct file access.
if (!defined('ABSPATH')) {
    exit;
}

class ASR_API_Config
{
    /**
     * Check whether Central AI integration is enabled.
     */
    public static function is_enabled(): bool
    {
        return defined('ASR_CENTRAL_AI_ENABLED')
            && ASR_CENTRAL_AI_ENABLED === true;
    }

    /**
     * Retrieve the Central AI Server base URL.
     */
    public static function get_base_url(): string
    {
        if (
            !defined('ASR_CENTRAL_API_URL') ||
            !is_string(ASR_CENTRAL_API_URL)
        ) {
            return '';
        }

        return rtrim(trim(ASR_CENTRAL_API_URL), '/');
    }

    /**
     * Retrieve the product analysis endpoint.
     */
    public static function get_analysis_endpoint(): string
    {
        return self::get_base_url() . '/api/v1/analyze';
    }

    /**
     * Retrieve the Central Server authentication token.
     */
    public static function get_token(): string
    {
        if (
            !defined('ASR_CENTRAL_API_TOKEN') ||
            !is_string(ASR_CENTRAL_API_TOKEN)
        ) {
            return '';
        }

        return ASR_CENTRAL_API_TOKEN;
    }

    /**
     * Retrieve the HTTP request timeout.
     */
    public static function get_timeout(): int
    {
        if (!defined('ASR_CENTRAL_API_TIMEOUT')) {
            return 90;
        }

        if (!is_int(ASR_CENTRAL_API_TIMEOUT)) {
            return 0;
        }

        return ASR_CENTRAL_API_TIMEOUT;
    }

    /**
     * Validate the Central API configuration.
     *
     * @return true|WP_Error
     */
    public static function validate()
    {
        // Reject requests when integration is disabled.
        if (!self::is_enabled()) {
            return new WP_Error(
                'asr_ai_disabled',
                'Central AI integration is disabled.'
            );
        }

        $base_url = self::get_base_url();

        // Validate the configured server URL.
        if (
            $base_url === '' ||
            filter_var($base_url, FILTER_VALIDATE_URL) === false
        ) {
            return new WP_Error(
                'asr_invalid_api_url',
                'Central API URL is missing or invalid.'
            );
        }

        $url_parts = wp_parse_url($base_url);

        // Reject unsupported URL components.
        if (
            !is_array($url_parts) ||
            empty($url_parts['scheme']) ||
            empty($url_parts['host']) ||
            isset($url_parts['user']) ||
            isset($url_parts['pass']) ||
            isset($url_parts['query']) ||
            isset($url_parts['fragment']) ||
            !empty($url_parts['path'])
        ) {
            return new WP_Error(
                'asr_invalid_api_url',
                'Central API URL must be a valid base URL.'
            );
        }

        $scheme = strtolower($url_parts['scheme']);
        $host   = strtolower($url_parts['host']);

        // Permit HTTP only for local loopback development.
        $is_loopback = in_array(
            $host,
            ['localhost', '127.0.0.1', '[::1]'],
            true
        );

        if (
            $scheme !== 'https' &&
            !($scheme === 'http' && $is_loopback)
        ) {
            return new WP_Error(
                'asr_insecure_api_url',
                'Central API requires HTTPS outside local development.'
            );
        }

        // Validate the current authentication token format.
        $token = self::get_token();

        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
            return new WP_Error(
                'asr_invalid_api_token',
                'Central API authentication token is missing or invalid.'
            );
        }

        // Validate the configured HTTP timeout.
        $timeout = self::get_timeout();

        if ($timeout < 1 || $timeout > 120) {
            return new WP_Error(
                'asr_invalid_api_timeout',
                'Central API timeout must be between 1 and 120 seconds.'
            );
        }

        // All configuration checks passed.
        return true;
    }
}
