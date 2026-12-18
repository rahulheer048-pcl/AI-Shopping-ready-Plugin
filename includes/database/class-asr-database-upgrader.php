<?php

/**
 * Handles AI Shopping Ready database schema upgrades.
 *
 * @package AI_Shopping_Ready
 */

if (! defined('ABSPATH')) {
    exit;
}

class ASR_Database_Upgrader
{
    /**
     * Database version option name.
     *
     * @var string
     */
    const VERSION_OPTION = 'asr_db_version';

    /**
     * Get the installed database schema version.
     *
     * @return string|WP_Error
     */
    public static function get_installed_version()
    {
        $version = get_option(
            self::VERSION_OPTION,
            '0.0.0'
        );

        if (
            ! is_string($version) ||
            ! preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/D', $version)
        ) {
            return new WP_Error(
                'asr_invalid_installed_db_version',
                __(
                    'The installed database version is invalid.',
                    'ai-shopping-ready'
                )
            );
        }

        return $version;
    }

    /**
     * Get the required database schema version.
     *
     * @return string|WP_Error
     */
    public static function get_required_version()
    {
        if (
            ! defined('ASR_DB_VERSION') ||
            ! is_string(ASR_DB_VERSION) ||
            ! preg_match(
                '/^[0-9]+\.[0-9]+\.[0-9]+$/D',
                ASR_DB_VERSION
            )
        ) {
            return new WP_Error(
                'asr_invalid_required_db_version',
                __(
                    'The required database version is invalid.',
                    'ai-shopping-ready'
                )
            );
        }

        return ASR_DB_VERSION;
    }

    /**
     * Determine whether a database upgrade is required.
     *
     * @return bool|WP_Error
     */
    public static function is_upgrade_required()
    {
        $installed_version =
            self::get_installed_version();

        if (is_wp_error($installed_version)) {
            return $installed_version;
        }

        $required_version =
            self::get_required_version();

        if (is_wp_error($required_version)) {
            return $required_version;
        }

        // Prevent unsupported database downgrades.
        if (
            version_compare(
                $installed_version,
                $required_version,
                '>'
            )
        ) {
            return new WP_Error(
                'asr_database_downgrade_not_supported',
                __(
                    'The installed database version is newer than the supported version.',
                    'ai-shopping-ready'
                )
            );
        }

        return version_compare(
            $installed_version,
            $required_version,
            '<'
        );
    }

    /**
     * Generate a unique database migration lock name.
     *
     * @return string
     */
    private static function get_lock_name()
    {
        global $wpdb;

        return 'asr_db_' . md5(
            DB_NAME . ':' . $wpdb->prefix
        );
    }

    /**
     * Acquire the database migration lock.
     *
     * @param string $lock_name Database lock name.
     *
     * @return true|WP_Error
     */
    private static function acquire_lock($lock_name)
    {
        global $wpdb;

        $result = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT GET_LOCK(%s, %d)',
                $lock_name,
                0
            )
        );

        if (
            '' !== $wpdb->last_error ||
            null === $result
        ) {
            return new WP_Error(
                'asr_database_lock_failed',
                __(
                    'Unable to acquire the database migration lock.',
                    'ai-shopping-ready'
                )
            );
        }

        if ('1' !== (string) $result) {
            return new WP_Error(
                'asr_database_upgrade_in_progress',
                __(
                    'Another database upgrade is already in progress.',
                    'ai-shopping-ready'
                )
            );
        }

        return true;
    }

    /**
     * Release the database migration lock.
     *
     * @param string $lock_name Database lock name.
     *
     * @return bool
     */
    private static function release_lock($lock_name)
    {
        global $wpdb;

        $result = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT RELEASE_LOCK(%s)',
                $lock_name
            )
        );

        return (
            '' === $wpdb->last_error &&
            '1' === (string) $result
        );
    }

    /**
     * Upgrade the database schema when required.
     *
     * @return true|WP_Error
     */
    public static function maybe_upgrade()
    {
        // 1. Check whether migration is required.
        $upgrade_required =
            self::is_upgrade_required();

        if (is_wp_error($upgrade_required)) {
            return $upgrade_required;
        }

        if (false === $upgrade_required) {
            return true;
        }

        // 2. Generate and acquire the migration lock.
        $lock_name = self::get_lock_name();

        $lock_acquired =
            self::acquire_lock($lock_name);

        if (is_wp_error($lock_acquired)) {
            return $lock_acquired;
        }

        try {

            // 3. Recheck the version after acquiring the lock.
            $upgrade_required =
                self::is_upgrade_required();

            if (is_wp_error($upgrade_required)) {
                return $upgrade_required;
            }

            if (false === $upgrade_required) {
                return true;
            }

            // 4. Retrieve the target database version.
            $required_version =
                self::get_required_version();

            if (is_wp_error($required_version)) {
                return $required_version;
            }

            // 5. Create or update the database tables.
            $database_updated =
                ASR_Database::create_tables();

            if (true !== $database_updated) {
                return new WP_Error(
                    'asr_database_upgrade_failed',
                    __(
                        'Unable to upgrade the AI Shopping Ready database.',
                        'ai-shopping-ready'
                    )
                );
            }

            // 6. Save the verified database schema version.
            update_option(
                self::VERSION_OPTION,
                $required_version
            );

            // 7. Confirm that the version was saved.
            $saved_version =
                self::get_installed_version();

            if (
                is_wp_error($saved_version) ||
                $required_version !== $saved_version
            ) {
                return new WP_Error(
                    'asr_database_version_update_failed',
                    __(
                        'Unable to save the updated database version.',
                        'ai-shopping-ready'
                    )
                );
            }

            // 8. Return successful migration.
            return true;

        } catch (\Throwable $exception) {

            return new WP_Error(
                'asr_database_upgrade_exception',
                __(
                    'An unexpected error occurred during the database upgrade.',
                    'ai-shopping-ready'
                )
            );

        } finally {

            // 9. Always attempt to release the migration lock.
            try {

                $lock_released =
                    self::release_lock($lock_name);

                if (! $lock_released) {
                    error_log(
                        '[ASR Database] Unable to confirm migration lock release.'
                    );
                }

            } catch (\Throwable $exception) {

                error_log(
                    '[ASR Database] Migration lock release failed.'
                );
            }
        }
    }
}