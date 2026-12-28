<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once dirname(__DIR__, 3) . '/wp-load.php';

// Verify that both analysis repositories are available.
$tests = array(
    'rule_based_repository_loaded' =>
        class_exists('ASR_Analysis_Repository'),

    'ai_repository_loaded' =>
        class_exists('ASR_AI_Analysis_Repository'),

    'response_handler_loaded' =>
        class_exists('ASR_AI_Response_Handler'),

    'analysis_service_loaded' =>
        class_exists('ASR_AI_Analysis'),

    'database_version_correct' =>
        '1.2.0' === get_option('asr_db_version'),
);

$success = !in_array(false, $tests, true);

echo wp_json_encode(
    array(
        'success' => $success,
        'tests' => $tests,
        'database_version' =>
            get_option('asr_db_version'),
    ),
    JSON_PRETTY_PRINT
);

echo PHP_EOL;

exit($success ? 0 : 1);