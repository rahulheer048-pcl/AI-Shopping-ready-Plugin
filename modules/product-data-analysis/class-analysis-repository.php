<?php

/**
 * Handles product analysis database operations.
 *
 * @package AI_Shopping_Ready
 */

if (! defined('ABSPATH')) {
    exit;
}

class ASR_Analysis_Repository
{
    /**
     * WordPress database instance.
     *
     * @var wpdb
     */
    private $wpdb;

    /**
     * Product analysis table name.
     *
     * @var string
     */
    private $analysis_table;

    /**
     * Product scores table name.
     *
     * @var string
     */
    private $scores_table;

    /**
     * Analysis issues table name.
     *
     * @var string
     */
    private $issues_table;

    /**
     * Constructor.
     */
    public function __construct()
    {
        global $wpdb;

        $this->wpdb = $wpdb;

        $this->analysis_table =
            $wpdb->prefix . 'asr_product_analysis';

        $this->scores_table =
            $wpdb->prefix . 'asr_product_scores';

        $this->issues_table =
            $wpdb->prefix . 'asr_analysis_issues';
    }
}