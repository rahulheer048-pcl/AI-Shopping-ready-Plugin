<?php

/**
 * Plugin Name: AI Shopping Ready
 * Description: Helps WooCommerce stores improve product data for AI shopping platforms.
 * Version: 1.0.0
 * Author: Your Company
 * Text Domain: ai-shopping-ready
 */

if (! defined('ABSPATH')) {
    exit;
}


/*
|--------------------------------------------------------------------------
| Plugin Constants
|--------------------------------------------------------------------------
*/

define('ASR_VERSION', '1.0.0');

define('ASR_DB_VERSION', '1.2.0');

define('ASR_PLUGIN_DIR', plugin_dir_path(__FILE__));

define('ASR_PLUGIN_URL', plugin_dir_url(__FILE__));

define('ASR_PLUGIN_BASENAME', plugin_basename(__FILE__));



/*
|--------------------------------------------------------------------------
| Load Core Dependencies
|--------------------------------------------------------------------------
*/

require_once ASR_PLUGIN_DIR . 'includes/class-asr-loader.php';

require_once ASR_PLUGIN_DIR . 'includes/database/class-asr-database.php';

require_once ASR_PLUGIN_DIR . 'includes/database/class-asr-database-upgrader.php';

// Load Central AI Server API configuration.
require_once ASR_PLUGIN_DIR . 'includes/api/class-asr-api-config.php';

// Load Central AI Server HTTP client.
require_once ASR_PLUGIN_DIR . 'includes/api/class-asr-api-client.php';

// Load Central AI Server product data mapper.
require_once ASR_PLUGIN_DIR . 'includes/api/class-asr-product-mapper.php';

// Load the Central AI analysis orchestration module.
require_once ASR_PLUGIN_DIR . 'includes/api/class-asr-ai-analysis.php';

// Load the AI response normalization service.
require_once ASR_PLUGIN_DIR . 'includes/api/class-asr-ai-response-handler.php';

// Load the rule-based analysis repository.
require_once ASR_PLUGIN_DIR . 'modules/product-data-analysis/class-analysis-repository.php';

// Load the AI analysis repository.
require_once ASR_PLUGIN_DIR . 'modules/product-data-analysis/class-ai-analysis-repository.php';

// Load the AI analysis persistence repository.
require_once ASR_PLUGIN_DIR . 'modules/product-data-analysis/class-ai-analysis-repository.php';

require_once ASR_PLUGIN_DIR . 'includes/class-asr-activator.php';

require_once ASR_PLUGIN_DIR . 'includes/class-asr-core.php';

/*
|--------------------------------------------------------------------------
| Register Activation Hook
|--------------------------------------------------------------------------
*/

register_activation_hook(
    __FILE__,
    array('ASR_Activator', 'activate')
);


/*
|--------------------------------------------------------------------------
| Database Error Notice
|--------------------------------------------------------------------------
*/

function asr_database_error_notice()
{
    if (! current_user_can('manage_options')) {
        return;
    }

    echo '<div class="notice notice-error"><p>';

    echo esc_html__(
        'AI Shopping Ready is temporarily unavailable because its database requires a successful upgrade.',
        'ai-shopping-ready'
    );

    echo '</p></div>';
}


/*
|--------------------------------------------------------------------------
| Initialize Plugin
|--------------------------------------------------------------------------
*/

function asr_run_plugin()
{
    $upgrade_required =
        ASR_Database_Upgrader::is_upgrade_required();

    if (is_wp_error($upgrade_required)) {

        add_action(
            'admin_notices',
            'asr_database_error_notice'
        );

        return;
    }

    if (true === $upgrade_required) {

        // Execute migration only for authorized admin requests.
        if (
            ! is_admin() ||
            wp_doing_ajax() ||
            ! current_user_can('manage_options')
        ) {
            return;
        }

        $upgrade_result =
            ASR_Database_Upgrader::maybe_upgrade();

        if (true !== $upgrade_result) {

            add_action(
                'admin_notices',
                'asr_database_error_notice'
            );

            return;
        }
    }

    $plugin = new ASR_Core();

    $plugin->run();
}

add_action('plugins_loaded', 'asr_run_plugin');
