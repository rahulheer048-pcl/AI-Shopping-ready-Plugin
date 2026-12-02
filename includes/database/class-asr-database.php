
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
                status varchar(20) NOT NULL,
                overall_score decimal(5,2) DEFAULT NULL,
                product_data_snapshot longtext DEFAULT NULL,
                analysis_started_at datetime DEFAULT NULL,
                analysis_completed_at datetime DEFAULT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (analysis_id),
                KEY product_id (product_id),
                KEY status (status),
                KEY created_at (created_at)
            ) $charset_collate;",

            // 2. Category-wise product analysis scores.
            "CREATE TABLE {$tables['product_scores']} (
                score_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                analysis_id bigint(20) unsigned NOT NULL,
                category varchar(50) NOT NULL,
                score decimal(5,2) NOT NULL,
                max_score decimal(5,2) NOT NULL,
                weight_percentage decimal(5,2) NOT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (score_id),
                UNIQUE KEY analysis_category (analysis_id,category),
                KEY analysis_id (analysis_id)
            ) $charset_collate;",

            // 3. Product analysis issues.
            "CREATE TABLE {$tables['analysis_issues']} (
                issue_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                analysis_id bigint(20) unsigned NOT NULL,
                issue_code varchar(100) NOT NULL,
                field_name varchar(100) NOT NULL,
                severity varchar(20) NOT NULL,
                message text NOT NULL,
                recommendation text DEFAULT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (issue_id),
                KEY analysis_id (analysis_id),
                KEY severity (severity),
                KEY field_name (field_name)
            ) $charset_collate;",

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


        // Create or update tables using WordPress dbDelta().
        foreach ($sql_queries as $index => $sql) {

            $result = dbDelta($sql);

            // Capture database errors for debugging.
            if (! empty($wpdb->last_error)) {

                error_log(
                    '[ASR Database] Table query failed: ' .
                        $wpdb->last_error
                );
            }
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

        // Log missing tables.
        if (! empty($missing_tables)) {

            error_log(
                '[ASR Database] Missing tables: ' .
                    implode(', ', $missing_tables)
            );

            return false;
        }

        return true;
    }
}
