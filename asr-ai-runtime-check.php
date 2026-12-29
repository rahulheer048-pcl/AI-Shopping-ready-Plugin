<?php

/**
 * Diagnose AI dashboard runtime class loading.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once dirname(__DIR__, 3) . '/wp-load.php';

$classes = array(
    'ASR_Core',
    'ASR_Admin',
    'ASR_AI_Ajax',
    'ASR_AI_Analysis',
    'ASR_AI_Analysis_Repository',
);

$results = array();

foreach ($classes as $class) {

    $loaded = class_exists($class);

    $results[$class] = array(
        'loaded' => $loaded,
        'file' => $loaded
            ? (new ReflectionClass($class))->getFileName()
            : null,
    );
}

$methods = array(
    'get_latest_analyses_for_products',
    'get_analysis_history',
    'get_dashboard_statistics',
    'prepare_analysis_summary',
);

$repository_methods = array();

foreach ($methods as $method) {

    $repository_methods[$method] = method_exists(
        'ASR_AI_Analysis_Repository',
        $method
    );
}

$actions = array(
    'asr_analyze_product',
    'asr_get_ai_analysis',
    'asr_get_ai_history',
    'asr_get_ai_statistics',
);

$registered_actions = array();

foreach ($actions as $action) {

    $registered_actions[$action] =
        false !== has_action('wp_ajax_' . $action);
}

echo wp_json_encode(
    array(
        'plugin_directory' => defined('ASR_PLUGIN_DIR')
            ? ASR_PLUGIN_DIR
            : null,

        'wordpress_directory' => ABSPATH,

        'database_version' => get_option('asr_db_version'),

        'classes' => $results,

        'repository_methods' => $repository_methods,

        'registered_actions' => $registered_actions,
    ),
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
);

echo PHP_EOL;