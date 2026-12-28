<?php

/**
 * Handles AI Shopping Ready database tables.
 *
 * @package AI_Shopping_Ready
 */

if (! defined('ABSPATH')) {
    exit;
}

class ASR_Database
{

    /**
     * Get all ASR custom table names.
     *
     * @return array
     */
    public static function get_table_names()
    {

        global $wpdb;

        return array(
            'product_analysis' => $wpdb->prefix . 'asr_product_analysis',
            'product_scores'   => $wpdb->prefix . 'asr_product_scores',
            'analysis_issues'  => $wpdb->prefix . 'asr_analysis_issues',
            'optimization_logs' => $wpdb->prefix . 'asr_optimization_logs',
            'ai_referrals'     => $wpdb->prefix . 'asr_ai_referrals',
            'analytics_sessions' => $wpdb->prefix . 'asr_analytics_sessions',
            'analytics_events' => $wpdb->prefix . 'asr_analytics_events',
            'order_attribution' => $wpdb->prefix . 'asr_order_attribution',
            'sync_logs'        => $wpdb->prefix . 'asr_sync_logs',
        );
    }

    /**
     * Create or update all ASR database tables.
     *
     * @return bool
     */
    public static function create_tables()
    {

        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $tables = self::get_table_names();

        $charset_collate = $wpdb->get_charset_collate();

        $sql_queries = array(

            // 1. Product analysis history and product snapshots.
            "CREATE TABLE {$tables['product_analysis']} (
            analysis_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            product_id bigint(20) unsigned NOT NULL,
            analysis_version varchar(30) NOT NULL,
            analysis_type varchar(20) NOT NULL DEFAULT 'rule_based',
            ai_request_id char(36) DEFAULT NULL,
            status varchar(20) NOT NULL,
            overall_score decimal(5,2) DEFAULT NULL,
            ai_provider varchar(50) DEFAULT NULL,
            ai_model varchar(100) DEFAULT NULL,
            ai_status varchar(20) NOT NULL DEFAULT 'not_requested',
            prompt_version varchar(30) DEFAULT NULL,
            analysis_metadata longtext DEFAULT NULL,
            product_data_snapshot longtext DEFAULT NULL,
            analysis_started_at datetime DEFAULT NULL,
            analysis_completed_at datetime DEFAULT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (analysis_id),
            UNIQUE KEY ai_request_id (ai_request_id),
            KEY product_id (product_id),
            KEY status (status),
            KEY created_at (created_at)
            ) ENGINE=InnoDB $charset_collate;",

            // 2. Category-wise product analysis scores.
            "CREATE TABLE {$tables['product_scores']} (
            score_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            analysis_id bigint(20) unsigned NOT NULL,
            category varchar(50) NOT NULL,
            score decimal(5,2) NOT NULL,
            max_score decimal(5,2) NOT NULL,
            weight_percentage decimal(5,2) NOT NULL,
            score_source varchar(20) NOT NULL DEFAULT 'rule_based',
            reason text DEFAULT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (score_id),
            UNIQUE KEY analysis_category (analysis_id,category),
            KEY analysis_id (analysis_id)
            ) ENGINE=InnoDB $charset_collate;",

            // 3. Product analysis issues.
            "CREATE TABLE {$tables['analysis_issues']} (
            issue_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            analysis_id bigint(20) unsigned NOT NULL,
            issue_code varchar(100) NOT NULL,
            field_name varchar(100) NOT NULL,
            severity varchar(20) NOT NULL,
            issue_source varchar(20) NOT NULL DEFAULT 'rule_based',
            message text NOT NULL,
            recommendation text DEFAULT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (issue_id),
            KEY analysis_id (analysis_id),
            KEY severity (severity),
            KEY field_name (field_name)
            ) ENGINE=InnoDB $charset_collate;",

            // 4. Product optimization history.
            "CREATE TABLE {$tables['optimization_logs']} (
                optimization_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                product_id bigint(20) unsigned NOT NULL,
                analysis_id bigint(20) unsigned DEFAULT NULL,
                field_name varchar(100) NOT NULL,
                original_value longtext DEFAULT NULL,
                suggested_value longtext DEFAULT NULL,
                applied_value longtext DEFAULT NULL,
                status varchar(20) NOT NULL,
                created_at datetime NOT NULL,
                updated_at datetime DEFAULT NULL,
                PRIMARY KEY  (optimization_id),
                KEY product_id (product_id),
                KEY analysis_id (analysis_id),
                KEY status (status)
            ) $charset_collate;",

            // 5. AI referral sources.
            "CREATE TABLE {$tables['ai_referrals']} (
                referral_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                source_name varchar(100) NOT NULL,
                referral_domain varchar(191) NOT NULL,
                is_active tinyint(1) NOT NULL DEFAULT 1,
                created_at datetime NOT NULL,
                PRIMARY KEY  (referral_id),
                UNIQUE KEY referral_domain (referral_domain)
            ) $charset_collate;",

            // 6. Analytics sessions.
            "CREATE TABLE {$tables['analytics_sessions']} (
                session_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                session_token varchar(64) NOT NULL,
                referral_id bigint(20) unsigned DEFAULT NULL,
                referral_domain varchar(255) DEFAULT NULL,
                landing_page text DEFAULT NULL,
                first_seen_at datetime NOT NULL,
                last_seen_at datetime NOT NULL,
                consent_status varchar(20) NOT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (session_id),
                UNIQUE KEY session_token (session_token),
                KEY referral_id (referral_id),
                KEY first_seen_at (first_seen_at)
            ) $charset_collate;",

            // 7. Analytics events.
            "CREATE TABLE {$tables['analytics_events']} (
                event_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                session_id bigint(20) unsigned NOT NULL,
                event_type varchar(50) NOT NULL,
                product_id bigint(20) unsigned DEFAULT NULL,
                event_data longtext DEFAULT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (event_id),
                KEY session_id (session_id),
                KEY product_id (product_id),
                KEY created_at (created_at)
            ) $charset_collate;",

            // 8. WooCommerce order attribution.
            "CREATE TABLE {$tables['order_attribution']} (
                attribution_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                session_id bigint(20) unsigned NOT NULL,
                order_id bigint(20) unsigned NOT NULL,
                attribution_type varchar(30) NOT NULL,
                attributed_amount decimal(19,4) DEFAULT NULL,
                currency varchar(10) DEFAULT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (attribution_id),
                UNIQUE KEY session_order (session_id,order_id),
                KEY session_id (session_id),
                KEY order_id (order_id)
            ) $charset_collate;",

            // 9. WooCommerce product synchronization logs.
            "CREATE TABLE {$tables['sync_logs']} (
                log_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                product_id bigint(20) unsigned NOT NULL,
                event_type varchar(20) NOT NULL,
                status varchar(20) NOT NULL,
                message text DEFAULT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (log_id),
                KEY product_id (product_id),
                KEY created_at (created_at),
                KEY status (status)
            ) $charset_collate;",

        );


        $database_error_detected = false;

        foreach ($sql_queries as $index => $sql) {

            dbDelta($sql);

            if ('' !== $wpdb->last_error) {

                $database_error_detected = true;

                error_log(
                    '[ASR Database] Table creation or update failed. ' .
                        'Schema index: ' . $index
                );
            }
        }

        if ($database_error_detected) {
            return false;
        }

        // Verify that all expected tables exist.
        $missing_tables = array();

        foreach ($tables as $table_name) {

            $table_exists = $wpdb->get_var(
                $wpdb->prepare(
                    'SHOW TABLES LIKE %s',
                    $wpdb->esc_like($table_name)
                )
            );

            if ($table_exists !== $table_name) {

                $missing_tables[] = $table_name;
            }
        }

        if (! empty($missing_tables)) {

            error_log(
                '[ASR Database] Missing tables: ' .
                    implode(', ', $missing_tables)
            );

            return false;
        }

        // Verify required product analysis schema.
        $schema_verified = self::verify_analysis_schema();

        if (is_wp_error($schema_verified)) {

            error_log(
                '[ASR Database] Schema verification failed: ' .
                    $schema_verified->get_error_code()
            );

            return false;
        }

        return true;
    }

    /**
     * Get required columns for product analysis tables.
     *
     * @return array
     */
    private static function get_required_analysis_columns()
    {
        return array(
            'product_analysis' => array(
                'analysis_id',
                'product_id',
                'analysis_version',
                'analysis_type',
                'ai_request_id',
                'status',
                'overall_score',
                'ai_provider',
                'ai_model',
                'ai_status',
                'prompt_version',
                'analysis_metadata',
                'product_data_snapshot',
                'analysis_started_at',
                'analysis_completed_at',
                'created_at',
            ),
            'product_scores' => array(
                'score_id',
                'analysis_id',
                'category',
                'score',
                'max_score',
                'weight_percentage',
                'score_source',
                'reason',
                'created_at',
            ),

            'analysis_issues' => array(
                'issue_id',
                'analysis_id',
                'issue_code',
                'field_name',
                'severity',
                'issue_source',
                'message',
                'recommendation',
                'created_at',
            ),

        );
    }

    /**
     * Verify required product analysis database schema.
     *
     * @return true|WP_Error
     */
    public static function verify_analysis_schema()
    {
        global $wpdb;

        $tables = self::get_table_names();

        $required_columns =
            self::get_required_analysis_columns();

        foreach ($required_columns as $table_key => $columns) {

            // 1. Resolve the expected database table.
            $table_name = $tables[$table_key];

            // 2. Validate the SQL table identifier.
            if (
                ! is_string($table_name) ||
                ! preg_match('/^[a-zA-Z0-9_]+$/D', $table_name)
            ) {
                return new WP_Error(
                    'asr_invalid_table_name',
                    __('Invalid ASR database table name.', 'ai-shopping-ready')
                );
            }

            // 3. Retrieve existing table columns.
            $existing_columns = $wpdb->get_col(
                "SHOW COLUMNS FROM `{$table_name}`",
                0
            );

            // 4. Handle database query failure.
            if (
                '' !== $wpdb->last_error ||
                ! is_array($existing_columns) ||
                empty($existing_columns)
            ) {
                return new WP_Error(
                    'asr_schema_query_failed',
                    __('Unable to verify the analysis database schema.', 'ai-shopping-ready'),
                    array(
                        'table' => $table_key,
                    )
                );
            }

            // 5. Identify missing required columns.
            $missing_columns = array_values(
                array_diff(
                    $columns,
                    $existing_columns
                )
            );

            // 6. Reject incomplete table schema.
            if (! empty($missing_columns)) {

                return new WP_Error(
                    'asr_missing_database_columns',
                    __('Required analysis database columns are missing.', 'ai-shopping-ready'),
                    array(
                        'table'           => $table_key,
                        'missing_columns' => $missing_columns,
                    )
                );
            }

            // 7. Retrieve the table storage engine.
            $table_status = $wpdb->get_row(
                $wpdb->prepare(
                    'SHOW TABLE STATUS LIKE %s',
                    $wpdb->esc_like($table_name)
                ),
                ARRAY_A
            );

            // 8. Verify storage engine information.
            if (
                '' !== $wpdb->last_error ||
                ! is_array($table_status) ||
                empty($table_status['Engine'])
            ) {
                return new WP_Error(
                    'asr_table_engine_query_failed',
                    __('Unable to verify the analysis table storage engine.', 'ai-shopping-ready'),
                    array(
                        'table' => $table_key,
                    )
                );
            }

            // 9. Require transactional storage.
            if (
                0 !== strcasecmp(
                    $table_status['Engine'],
                    'InnoDB'
                )
            ) {
                return new WP_Error(
                    'asr_invalid_table_engine',
                    __('Analysis tables must use the InnoDB storage engine.', 'ai-shopping-ready'),
                    array(
                        'table'  => $table_key,
                        'engine' => $table_status['Engine'],
                    )
                );
            }
        }

        // 10. All required analysis tables passed verification.
        return true;
    }

    /**
     * Verify the AI request identifier column and unique index.
     *
     * @return true|WP_Error
     */
    private static function verify_ai_request_schema()
    {
        global $wpdb;

        $tables = self::get_table_names();

        $table_name = $tables['product_analysis'];

        // Validate the SQL table identifier.
        if (
            ! is_string($table_name) ||
            ! preg_match('/^[a-zA-Z0-9_]+$/D', $table_name)
        ) {
            return new WP_Error(
                'asr_invalid_table_name',
                'Invalid product analysis table name.'
            );
        }

        // Retrieve the AI request identifier column definition.
        $column = $wpdb->get_row(
            $wpdb->prepare(
                "SHOW FULL COLUMNS FROM `{$table_name}`
             WHERE Field = %s",
                'ai_request_id'
            ),
            ARRAY_A
        );

        // Verify that the column exists.
        if (
            '' !== $wpdb->last_error ||
            ! is_array($column)
        ) {
            return new WP_Error(
                'asr_ai_request_column_missing',
                'AI request identifier column is missing.'
            );
        }

        // Require a nullable CHAR(36) column with a NULL default.
        if (
            'char(36)' !== strtolower($column['Type'] ?? '') ||
            'YES' !== ($column['Null'] ?? '') ||
            ! array_key_exists('Default', $column) ||
            null !== $column['Default']
        ) {
            return new WP_Error(
                'asr_invalid_ai_request_column',
                'AI request identifier column has an invalid definition.'
            );
        }

        // Retrieve all components of the expected unique index.
        $indexes = $wpdb->get_results(
            $wpdb->prepare(
                "SHOW INDEX FROM `{$table_name}`
             WHERE Key_name = %s",
                'ai_request_id'
            ),
            ARRAY_A
        );

        // Reject missing indexes and composite indexes.
        if (
            '' !== $wpdb->last_error ||
            ! is_array($indexes) ||
            1 !== count($indexes)
        ) {
            return new WP_Error(
                'asr_ai_request_index_missing',
                'AI request unique index is missing or invalid.'
            );
        }

        $index = $indexes[0];

        // Require a full-column, single-column unique index.
        if (
            'ai_request_id' !== ($index['Column_name'] ?? '') ||
            '0' !== (string) ($index['Non_unique'] ?? '') ||
            '1' !== (string) ($index['Seq_in_index'] ?? '') ||
            ! array_key_exists('Sub_part', $index) ||
            null !== $index['Sub_part']
        ) {
            return new WP_Error(
                'asr_invalid_ai_request_index',
                'AI request identifier must have a full unique index.'
            );
        }

        // 10. Verify AI request identifier and duplicate protection.
        $ai_schema_verified = self::verify_ai_request_schema();

        if (is_wp_error($ai_schema_verified)) {
            return $ai_schema_verified;
        }

        // 11. All required analysis tables passed verification.
        return true;
    }
}
