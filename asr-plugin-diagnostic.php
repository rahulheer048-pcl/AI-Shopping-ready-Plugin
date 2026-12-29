<?php

/**
 * Diagnose plugin activation and database configuration.
 *
 * This script does not modify plugin options or database tables.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once dirname(__DIR__, 3) . '/wp-load.php';

require_once ABSPATH . 'wp-admin/includes/plugin.php';

global $wpdb;

// Identify the expected plugin file.
$plugin_file = __DIR__ . '/ai-shopping-ready.php';

$plugin_basename = plugin_basename($plugin_file);

// Retrieve registered and active plugins.
$installed_plugins = get_plugins();

$active_plugins = get_option(
    'active_plugins',
    array()
);

// Retrieve the current analysis table structure.
$analysis_table = $wpdb->prefix . 'asr_product_analysis';

$table_exists = $wpdb->get_var(
    $wpdb->prepare(
        'SHOW TABLES LIKE %s',
        $wpdb->esc_like($analysis_table)
    )
) === $analysis_table;

$columns = array();

$indexes = array();

if ($table_exists) {

    $columns = $wpdb->get_col(
        "SHOW COLUMNS FROM `{$analysis_table}`"
    );

    $indexes = $wpdb->get_results(
        "SHOW INDEX FROM `{$analysis_table}`
         WHERE Key_name = 'ai_request_id'",
        ARRAY_A
    );
}

// Verify the unique request index.
$unique_request_index = (
    is_array($indexes) &&
    count($indexes) === 1 &&
    'ai_request_id' === $indexes[0]['Column_name'] &&
    0 === (int) $indexes[0]['Non_unique'] &&
    1 === (int) $indexes[0]['Seq_in_index'] &&
    null === $indexes[0]['Sub_part']
);

// Prepare diagnostic output.
$result = array(

    'wordpress_directory' => ABSPATH,

    'database_name' => DB_NAME,

    'table_prefix' => $wpdb->prefix,

    'site_url' => site_url(),

    'plugin' => array(

        'expected_file' => $plugin_file,

        'file_exists' => file_exists($plugin_file),

        'plugin_basename' => $plugin_basename,

        'recognized_by_wordpress' =>
            isset($installed_plugins[$plugin_basename]),

        'is_active' =>
            is_plugin_active($plugin_basename),

        'active_plugins' => $active_plugins,

        'plugin_constant_defined' =>
            defined('ASR_PLUGIN_DIR'),

        'required_database_version' =>
            defined('ASR_DB_VERSION')
                ? ASR_DB_VERSION
                : null,
    ),

    'database' => array(

        'installed_version' =>
            get_option('asr_db_version'),

        'analysis_table' => $analysis_table,

        'analysis_table_exists' => $table_exists,

        'analysis_type_column_exists' =>
            in_array(
                'analysis_type',
                $columns,
                true
            ),

        'ai_request_id_column_exists' =>
            in_array(
                'ai_request_id',
                $columns,
                true
            ),

        'unique_request_index_exists' =>
            $unique_request_index,

        'analysis_table_columns' => $columns,
    ),

    'runtime' => array(

        'core_loaded' =>
            class_exists('ASR_Core'),

        'ai_repository_loaded' =>
            class_exists('ASR_AI_Analysis_Repository'),

        'ai_ajax_loaded' =>
            class_exists('ASR_AI_Ajax'),
    ),
);

echo wp_json_encode(
    $result,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
);

echo PHP_EOL;