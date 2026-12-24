<?php

/**
 * Fired during plugin activation.
 *
 * @package AI_Shopping_Ready
 */

if (! defined('ABSPATH')) {
    exit;
}

class ASR_Activator
{
    /**
     * Run plugin activation tasks.
     */
    public static function activate()
    {
        self::check_requirements();

        self::install_database();

        self::set_default_options();
    }


    /**
     * Check minimum plugin requirements.
     */
    private static function check_requirements()
    {
        if (version_compare(PHP_VERSION, '7.3', '<')) {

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
    private static function set_default_options()
    {
        if (false === get_option('asr_plugin_version')) {

            add_option(
                'asr_plugin_version',
                ASR_VERSION
            );
        }
    }


    /**
     * Install or upgrade ASR database tables.
     */
    private static function install_database()
    {
        $result =
            ASR_Database_Upgrader::maybe_upgrade();

        if (true !== $result) {

            wp_die(
                esc_html__(
                    'AI Shopping Ready database installation or upgrade failed. Please check your database permissions and try again.',
                    'ai-shopping-ready'
                )
            );
        }
    }
}