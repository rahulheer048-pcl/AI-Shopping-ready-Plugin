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


    /**
     * Validate product data and analysis results before persistence.
     *
     * @param array $product_data    Standardized product data.
     * @param array $analysis_result Product analysis result.
     *
     * @return true|WP_Error
     */
    private function validate_analysis_data(
        $product_data,
        $analysis_result
    ) {

        // 1. Validate input structure.
        if (
            ! is_array($product_data) ||
            empty($product_data) ||
            ! is_array($analysis_result) ||
            empty($analysis_result)
        ) {
            return new WP_Error(
                'asr_invalid_analysis_data',
                __('Invalid product or analysis data.', 'ai-shopping-ready')
            );
        }

        // 2. Validate product ID.
        // if the product ID is missing or invalid, return false. if we use absint() then it will convert to invalid id , which leads to wrong product.
        $product_id = filter_var(
            $product_data['id'] ?? null,
            FILTER_VALIDATE_INT,
            array(
                'options' => array(
                    'min_range' => 1,
                ),
            )
        );

        // if the product ID return false then following statement will be executed.

        if (false === $product_id) {
            return new WP_Error(
                'asr_invalid_product_id',
                __('Invalid product ID.', 'ai-shopping-ready')
            );
        }

        // 3. Verify analysis belongs to the same product.
        $analysis_product_id = filter_var(
            $analysis_result['product_id'] ?? null,
            FILTER_VALIDATE_INT,
            array(
                'options' => array(
                    'min_range' => 1,
                ),
            )
        );

        // if the product ID and analysis product ID are not same then return error.

        if ($product_id !== $analysis_product_id) {
            return new WP_Error(
                'asr_product_id_mismatch',
                __('Product and analysis IDs do not match.', 'ai-shopping-ready')
            );
        }

        // 4. Validate scoring information exists and in a valid sturcture format.
        if (
            ! isset($analysis_result['scoring']) ||
            ! is_array($analysis_result['scoring'])
        ) {
            return new WP_Error(
                'asr_missing_scoring_data',
                __('Analysis scoring data is missing.', 'ai-shopping-ready')
            );
        }


        // this is the scoring data which is used to validate the overall score and field scores.
        $scoring = $analysis_result['scoring'];

        // 5. Validate overall score.
        if (
            ! isset($scoring['overall_score']) ||
            ! is_numeric($scoring['overall_score']) ||
            ! is_finite((float) $scoring['overall_score']) ||
            $scoring['overall_score'] < 0 ||
            $scoring['overall_score'] > 100
        ) {
            return new WP_Error(
                'asr_invalid_overall_score',
                __('Overall score must be between 0 and 100.', 'ai-shopping-ready')
            );
        }

        // 6. Validate field scores structure.
        if (
            ! isset($scoring['field_scores']) ||
            ! is_array($scoring['field_scores']) ||
            empty($scoring['field_scores'])
        ) {
            return new WP_Error(
                'asr_invalid_field_scores',
                __('Field-level scores are missing or invalid.', 'ai-shopping-ready')
            );
        }

        $total_weight = 0;
        $calculated_score = 0;

        // 7. Validate individual field scores.
        foreach ($scoring['field_scores'] as $field => $field_score) {

            if (
                ! is_string($field) ||
                ! preg_match('/^[a-z0-9_]{1,50}$/D', $field) ||
                ! is_array($field_score) ||
                ! isset($field_score['score'], $field_score['weight']) ||
                ! is_numeric($field_score['score']) ||
                ! is_numeric($field_score['weight']) ||
                ! is_finite((float) $field_score['score']) ||
                ! is_finite((float) $field_score['weight']) ||
                $field_score['score'] < 0 ||
                $field_score['score'] > 100 ||
                $field_score['weight'] < 0 ||
                $field_score['weight'] > 100
            ) {
                return new WP_Error(
                    'asr_invalid_field_score',
                    __('Invalid field score or weight detected.', 'ai-shopping-ready')
                );
            }

            $score  = (float) $field_score['score'];
            $weight = (float) $field_score['weight'];

            // Match the database's decimal precision.
            if (
                abs($score - round($score, 2)) > 0.000001 ||
                abs($weight - round($weight, 2)) > 0.000001
            ) {
                return new WP_Error(
                    'asr_invalid_score_precision',
                    __('Scores and weights support up to two decimal places.', 'ai-shopping-ready')
                );
            }

            $total_weight += $weight;

            $calculated_score += ($score * $weight) / 100;
        }

        // 8. Verify  total sum of the  scoring weights will exactly equipvalent to 100 .
        if (abs($total_weight - 100) > 0.000001) {
            return new WP_Error(
                'asr_invalid_total_weight',
                __('Total scoring weight must equal 100.', 'ai-shopping-ready')
            );
        }

        // 9. Verify overall score consistency.
        if (
            abs(
                round($calculated_score, 2) -
                    (float) $scoring['overall_score']
            ) > 0.000001
        ) {
            return new WP_Error(
                'asr_score_mismatch',
                __('Overall score does not match the field scores.', 'ai-shopping-ready')
            );
        }

        // 10. Validate analysis issues structure.
        if (
            ! isset($analysis_result['issues']) ||
            ! is_array($analysis_result['issues'])
        ) {
            return new WP_Error(
                'asr_invalid_analysis_issues',
                __('Analysis issues data is invalid.', 'ai-shopping-ready')
            );
        }

        // 11. Validate individual issues.
        foreach ($analysis_result['issues'] as $issue) {

            if (
                ! is_array($issue) ||
                ! isset(
                    $issue['issue_code'],
                    $issue['field_name'],
                    $issue['severity'],
                    $issue['message']
                ) ||
                ! is_string($issue['issue_code']) ||
                ! preg_match('/^[a-z0-9_]{1,100}$/D', $issue['issue_code']) ||
                ! is_string($issue['field_name']) ||
                ! preg_match('/^[a-z0-9_]{1,100}$/D', $issue['field_name']) ||
                ! in_array(
                    $issue['severity'],
                    array('error', 'warning', 'info'),
                    true
                ) ||
                ! is_string($issue['message']) ||
                '' === trim($issue['message']) ||
                strlen($issue['message']) > 65535 ||
                (
                    isset($issue['recommendation']) &&
                    (
                        ! is_string($issue['recommendation']) ||
                        strlen($issue['recommendation']) > 65535
                    )
                )
            ) {
                return new WP_Error(
                    'asr_invalid_issue_structure',
                    __('An analysis issue contains invalid data.', 'ai-shopping-ready')
                );
            }
        }

        // 12. Verify total issues count.
        if (
            ! isset($analysis_result['total_issues']) ||
            ! is_int($analysis_result['total_issues']) ||
            $analysis_result['total_issues'] !== count($analysis_result['issues'])
        ) {
            return new WP_Error(
                'asr_issue_count_mismatch',
                __('Total issues count does not match the analysis issues.', 'ai-shopping-ready')
            );
        }

        return true;
    }



    /**
     * Insert the parent product analysis record.
     *
     * @param array       $product_data          Standardized product data.
     * @param array       $analysis_result       Validated analysis result.
     * @param string|null $analysis_started_at   Analysis start time in UTC.
     * @param string|null $analysis_completed_at Analysis completion time in UTC.
     *
     * @return int|WP_Error
     */
    private function insert_analysis(
        $product_data,
        $analysis_result,
        $analysis_started_at = null,
        $analysis_completed_at = null
    ) {

        // 1. Encode product data into a JSON snapshot.
        $product_snapshot = wp_json_encode($product_data);

        if (false === $product_snapshot) {
            return new WP_Error(
                'asr_snapshot_encoding_failed',
                __(
                    'Unable to encode the product data snapshot.',
                    'ai-shopping-ready'
                )
            );
        }

        // 2. Get the current database record creation time in UTC.
        $created_at = current_time('mysql', true);

        // 3. Prepare the analysis record.
        $data = array(
            'product_id'            => (int) $product_data['id'],
            'analysis_version'      => '1.0.0',
            'status'                => 'completed',
            'overall_score'         => (float) $analysis_result['scoring']['overall_score'],
            'product_data_snapshot' => $product_snapshot,
            'analysis_started_at'   => $analysis_started_at,
            'analysis_completed_at' => $analysis_completed_at,
            'created_at'            => $created_at,
        );

        // 4. Define database value formats.
        $formats = array(
            '%d',
            '%s',
            '%s',
            '%f',
            '%s',
            '%s',
            '%s',
            '%s',
        );

        // 5. Insert the analysis record.
        $inserted = $this->wpdb->insert(
            $this->tables['product_analysis'],
            $data,
            $formats
        );

        // 6. Handle database insertion failure.
        if (false === $inserted) {

            return new WP_Error(
                'asr_analysis_insert_failed',
                __(
                    'Unable to save the product analysis record.',
                    'ai-shopping-ready'
                )
            );
        }

        // 7. Retrieve the generated analysis ID.
        $analysis_id = (int) $this->wpdb->insert_id;

        // 8. Verify the generated analysis ID.
        if ($analysis_id <= 0) {

            return new WP_Error(
                'asr_invalid_analysis_id',
                __(
                    'Unable to retrieve a valid analysis ID.',
                    'ai-shopping-ready'
                )
            );
        }

        // 9. Return the parent analysis identifier.
        return $analysis_id;
    }
}
