<?php

/**
 * Fired during plugin activation.
 *
 * @package AI_Shopping_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
                            
class ASR_Activator {

    /**
     * Run plugin activation tasks.
     */
    public static function activate() {

        self::check_requirements();

        self::set_default_options();

        self::install_database();

    }

    /**
     * Check minimum plugin requirements.
     */
    private static function check_requirements() {

        if ( version_compare( PHP_VERSION, '7.3', '<' ) ) {

            wp_die(
                esc_html__(
                    'AI Shopping Ready requires PHP 7.3 or higher.',
                    'ai-shopping-ready'
                )
            );

        }

    }

    /**
     * Set default plugin options.
     */
    private static function set_default_options() {

        if ( false === get_option( 'asr_plugin_version' ) ) {

            add_option( 'asr_plugin_version', ASR_VERSION );

        }

    }

    /**
     * Install ASR database tables.
     */
    private static function install_database() {

        $database_created = ASR_Database::create_tables();

        if ( ! $database_created ) {

            wp_die(
                esc_html__(
                    'AI Shopping Ready database installation failed. Please check your database permissions and try again.',
                    'ai-shopping-ready'
                )
            );

        }

        self::set_database_version();

    }

    /**
     * Save database schema version after successful installation.
     */
    private static function set_database_version() {

        update_option( 'asr_db_version', ASR_DB_VERSION );

    }

}