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

        // 8. Verify the generated analysis ID is valid or not.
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


    /**
     * Save individual field scores for a product analysis.
     *
     * Must be called within the analysis persistence transaction
     * after the analysis data has been validated.
     *
     * @param int   $analysis_id  Parent analysis identifier.
     * @param array $field_scores Validated field-level scores.
     *
     * @return true|WP_Error
     */
    private function save_scores(
        $analysis_id,
        $field_scores
    ) {

        // 1. Validate the parent analysis ID.
        if (
            ! is_int($analysis_id) ||
            $analysis_id <= 0
        ) {
            return new WP_Error(
                'asr_invalid_analysis_id',
                __(
                    'Invalid analysis ID provided for saving scores.',
                    'ai-shopping-ready'
                )
            );
        }

        // 2. Validate the field scores structure.
        if (
            ! is_array($field_scores) ||
            empty($field_scores)
        ) {
            return new WP_Error(
                'asr_invalid_field_scores',
                __(
                    'Field scores are missing or invalid.',
                    'ai-shopping-ready'
                )
            );
        }

        // 3. Generate a common creation timestamp in UTC.
        $created_at = current_time('mysql', true);

        // 4. Define database value formats.
        $formats = array(
            '%d',
            '%s',
            '%f',
            '%f',
            '%f',
            '%s',
        );

        // 5. Iterate through individual field scores.
        foreach ($field_scores as $field => $field_score) {

            // 6. Prepare the score record.
            $data = array(
                'analysis_id'       => $analysis_id,
                'category'          => $field,
                'score'             => (float) $field_score['score'],
                'max_score'         => 100.00,
                'weight_percentage' => (float) $field_score['weight'],
                'created_at'        => $created_at,
            );

            // 7. Insert the score record.
            $inserted = $this->wpdb->insert(
                $this->tables['product_scores'],
                $data,
                $formats
            );

            // 8. Handle insertion failure.
            if (1 !== $inserted) {

                return new WP_Error(
                    'asr_score_insert_failed',
                    sprintf(
                        __(
                            'Unable to save the score for field: %s.',
                            'ai-shopping-ready'
                        ),
                        $field
                    )
                );
            }
        }

        // 9. All field scores were saved successfully.
        return true;
    }


    /**
     * Save identified issues for a product analysis.
     *
     * Must be called within the analysis persistence transaction
     * after the analysis data has been validated.
     *
     * @param int   $analysis_id Parent analysis identifier.
     * @param array $issues      Validated analysis issues.
     *
     * @return true|WP_Error
     */
    private function save_issues(
        $analysis_id,
        $issues
    ) {

        // 1. Validate the parent analysis ID.
        if (
            ! is_int($analysis_id) ||
            $analysis_id <= 0
        ) {
            return new WP_Error(
                'asr_invalid_analysis_id',
                __(
                    'Invalid analysis ID provided for saving issues.',
                    'ai-shopping-ready'
                )
            );
        }

        // 2. Validate the issues structure.
        if (! is_array($issues)) {

            return new WP_Error(
                'asr_invalid_analysis_issues',
                __(
                    'Analysis issues must be provided as an array.',
                    'ai-shopping-ready'
                )
            );
        }

        // 3. Handle an analysis with no identified issues.
        if (empty($issues)) {

            return true;
        }

        // 4. Generate a common creation timestamp in UTC.
        $created_at = current_time('mysql', true);

        // 5. Define database value formats.
        $formats = array(
            '%d',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
        );

        // 6. Iterate through identified analysis issues.
        foreach ($issues as $issue) {

            // 7. Prepare the issue record.
            $data = array(
                'analysis_id'    => $analysis_id,  // if we directly use product_id against the issue then it will be difficult to distinguish the current and previous analysis issues. so we are using analysis_id to identify the issue belongs to which analysis.
                'issue_code'     => $issue['issue_code'], // suppose in case if the issue message will be chnaged then we can identify the issue using issue_code
                'field_name'     => $issue['field_name'],
                'severity'       => $issue['severity'], // severrity will represent the seriousness of the severity issue.
                'message'        => $issue['message'],
                'recommendation' => $issue['recommendation'] ?? null,
                'created_at'     => $created_at,
            );

            // this will store the issue record in the  databse against the analysis like this.
            //             $issues = array(

            //     array(
            //         'issue_code' => 'missing_processor',
            //         'field_name' => 'processor',
            //         'severity'   => 'warning',
            //         'message'    => 'Processor model is missing.',
            //         'recommendation' => 'Provide the exact processor model.',
            //     ),

            //     array(
            //         'issue_code' => 'missing_ram',
            //         'field_name' => 'ram',
            //         'severity'   => 'warning',
            //         'message'    => 'RAM capacity is missing.',
            //         'recommendation' => 'Provide the RAM capacity.',
            //     ),

            //     array(
            //         'issue_code' => 'missing_storage',
            //         'field_name' => 'storage',
            //         'severity'   => 'warning',
            //         'message'    => 'Storage capacity is missing.',
            //         'recommendation' => 'Provide storage capacity and type.',
            //     ),

            // );

            // 8. Insert the issue record.
            $inserted = $this->wpdb->insert(
                $this->tables['analysis_issues'],
                $data,
                $formats
            );

            // 9. Handle database insertion failure.
            if (1 !== $inserted) {

                return new WP_Error(
                    'asr_issue_insert_failed',
                    sprintf(
                        /* translators: %s: Analysis issue code. */
                        __(
                            'Unable to save analysis issue: %s.',
                            'ai-shopping-ready'
                        ),
                        $issue['issue_code']
                    )
                );
            }
        }

        // 10. All analysis issues were saved successfully.
        return true;
    }


    /**
     * Save a complete product analysis within a database transaction.
     *
     * @param array       $product_data          Standardized product data.
     * @param array       $analysis_result       Product analysis result.
     * @param string|null $analysis_started_at   Analysis start time in UTC.
     * @param string|null $analysis_completed_at Analysis completion time in UTC.
     *
     * @return int|WP_Error
     */
    public function save_analysis(
        $product_data,
        $analysis_result,
        $analysis_started_at = null,
        $analysis_completed_at = null
    ) {

        // 1. Validate the complete analysis payload, this will checks that if product data and analysis resuly is valid or not.
        $validation = $this->validate_analysis_data(
            $product_data,
            $analysis_result
        );

        // if there is any error in the above protion then the following code will be executed.

        if (is_wp_error($validation)) {
            return $validation;
        }

        // we have Implemented the validation logic to ensure if data is valid or not because if the data is invalid then no need to start transaction.

        // 2. Start the database transaction.
        $transaction_started = $this->wpdb->query(
            'START TRANSACTION'
        );

        // if there is any error in the above protion then the following code will be executed.

        if (is_wp_error($validation)) {
            return $validation;
        }

        // we have Implemented the validation logic to ensure if data is valid or not because if the data is invalid then no need to start transaction.

        // 2. Start the database transaction.
        $transaction_started = $this->wpdb->query(
            'START TRANSACTION'
        );

        if (false === $transaction_started) { // this check is very important because it will checks if the transaction is started or not. if in case transaction will not start this check will be executed and returns error.

            return new WP_Error(
                'asr_transaction_start_failed',
                __(
                    'Unable to start the analysis database transaction.',
                    'ai-shopping-ready'
                )
            );
        }


        try {

            // 3. Insert the parent analysis record and retrieve the generated analysis ID.
            $analysis_id = $this->insert_analysis(
                $product_data,
                $analysis_result,
                $analysis_started_at,
                $analysis_completed_at
            );

            // if the analysis_id is not valid the following statement will be executed and it will rollback the transaction and return the error.
            if (is_wp_error($analysis_id)) {
                return $this->rollback_analysis($analysis_id);
            }

            // 4. Save individual field scores with the analysis ID.
            $scores_saved = $this->save_scores(
                $analysis_id,
                $analysis_result['scoring']['field_scores']
            );

            // if the scores_saved is not valid the following statement will be executed and it will rollback the transaction and return the error.
            if (is_wp_error($scores_saved)) {
                return $this->rollback_analysis($scores_saved);
            }

            // 5. Save identified analysis issues.
            $issues_saved = $this->save_issues(
                $analysis_id,
                $analysis_result['issues']
            );

            // if the issues_saved is not valid the following statement will be executed and it will rollback the transaction and return the error.
            if (is_wp_error($issues_saved)) {
                return $this->rollback_analysis($issues_saved);
            }

            // 6. Commit gives the instruction to MYSQL to complete the transacation and confirm the finalized changes.
            $committed = $this->wpdb->query('COMMIT');

            // if the commmit is not valid or the commit is failed to execute then it will rollback the transaction and return the error.
            if (false === $committed) {

                return $this->rollback_analysis(
                    new WP_Error(
                        'asr_transaction_commit_failed',
                        __(
                            'Unable to confirm that the analysis was saved.',
                            'ai-shopping-ready'
                        )
                    )
                );
            }

            // 7. Return the successfully persisted analysis ID.
            return $analysis_id;
        } catch (\Throwable $exception) {   // \Throwbale can handle both Interface_Exception and PHP errors object.

            // 8. Handle unexpected execution failures.
            return $this->rollback_analysis(
                new WP_Error(
                    'asr_analysis_persistence_failed',
                    __(
                        'An unexpected error occurred while saving the analysis.',
                        'ai-shopping-ready'
                    )
                )
            );
        }
    }


    /**
     * Roll back the analysis transaction and return an error.
     *
     * @param WP_Error $error Original persistence error.
     *
     * @return WP_Error
     */
    private function rollback_analysis($error)
    {
        try {

            // 1. Attempt to roll back the transaction.
            $rolled_back = $this->wpdb->query('ROLLBACK');
        } catch (\Throwable $exception) {

            $rolled_back = false;
        }

        // 2. Handle rollback failure.
        if (false === $rolled_back) { // this is used to handle the rollback failure suose in case if database connection is unavailable then it will be the rollback==false.

            return new WP_Error(
                'asr_transaction_rollback_failed',
                __(
                    'Unable to confirm that the analysis transaction was rolled back.',
                    'ai-shopping-ready'
                ),
                array(
                    'original_error_code' => $error->get_error_code(),
                )
            );
        }

        // 3. Return the original persistence error.
        return $error;
    }



    /**
     * Retrieve a complete saved product analysis.
     *
     * @param int|string $analysis_id Analysis identifier.
     *
     * @return array|WP_Error
     */
    public function get_analysis($analysis_id)
    {

        // 1. Validate the analysis ID.
        $analysis_id = filter_var(
            $analysis_id,
            FILTER_VALIDATE_INT,
            array(
                'options' => array(
                    'min_range' => 1,
                ),
            )
        );
        // if the analysis_id is not valid then it will return the error.
        if (false === $analysis_id) {

            return new WP_Error(
                'asr_invalid_analysis_id',
                __(
                    'Invalid analysis ID.',
                    'ai-shopping-ready'
                )
            );
        }

        // 2. Retrieve the parent analysis record.
        $analysis = $this->wpdb->get_row( // get_row() is used to retrieve a single row from the database. it will return the result as an object.
            $this->wpdb->prepare(
                "SELECT *
                 FROM {$this->tables['product_analysis']}
                 WHERE analysis_id = %d",
                $analysis_id
            ),
            ARRAY_A // this will returns the result as an associative array.
        );

        // 3. Handle database query failure.
        if ('' !== $this->wpdb->last_error) {  // $this->wpdb->last_error method will returns error message related to last database Operation. if there is any error in the last database operation then it will return the error message otherwise it will return empty string.

            return new WP_Error(
                'asr_analysis_query_failed',
                __(
                    'Unable to retrieve the product analysis.',
                    'ai-shopping-ready'
                )
            );
        }

        // 4. Handle a non-existent analysis and return an error.
        if (null === $analysis) {

            return new WP_Error(
                'asr_analysis_not_found',
                __(
                    'The requested analysis does not exist.',
                    'ai-shopping-ready'
                )
            );
        }

        // 5. Retrieve individual field scores.
        $scores = $this->wpdb->get_results( // get_results() is used to retrieve multiple rows from the database. it will return the result as an array of objects.
            $this->wpdb->prepare(
                "SELECT *
                 FROM {$this->tables['product_scores']}
                 WHERE analysis_id = %d
                 ORDER BY score_id ASC",
                $analysis_id
            ),
            ARRAY_A
        );

        if (
            '' !== $this->wpdb->last_error ||
            ! is_array($scores)
        ) {

            return new WP_Error(
                'asr_scores_query_failed',
                __(
                    'Unable to retrieve the analysis scores.',
                    'ai-shopping-ready'
                )
            );
        }

        // 6. Check for missing score records.
        if (empty($scores)) {

            return new WP_Error(
                'asr_analysis_scores_missing',
                __(
                    'The saved analysis does not contain score records.',
                    'ai-shopping-ready'
                )
            );
        }

        // 7. Retrieve identified analysis issues.
        $issues = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT *
                 FROM {$this->tables['analysis_issues']}
                 WHERE analysis_id = %d
                 ORDER BY issue_id ASC",
                $analysis_id
            ),
            ARRAY_A
        );

        if (
            '' !== $this->wpdb->last_error ||
            ! is_array($issues)
        ) {

            return new WP_Error(
                'asr_issues_query_failed',
                __(
                    'Unable to retrieve the analysis issues.',
                    'ai-shopping-ready'
                )
            );
        }

        // 8. Decode the stored product data snapshot.
        $product_snapshot = json_decode(
            (string) $analysis['product_data_snapshot'],
            true
        );

        if (
            JSON_ERROR_NONE !== json_last_error() ||
            ! is_array($product_snapshot) ||
            empty($product_snapshot)
        )
        // this check will verify if JSOn decoding is Sucessful or not, if Decoded data is in array format and snapshot is empty.

        {

            return new WP_Error(
                'asr_invalid_product_snapshot',
                __(
                    'The saved product data snapshot is invalid.',
                    'ai-shopping-ready'
                )
            );
        }

        // 9. Normalize parent analysis data types.

        // this will convert the analysis_id and product_id to integer and overall_score to float and product_data_snapshot to array.
        $analysis['analysis_id'] =
            (int) $analysis['analysis_id'];

        $analysis['product_id'] =
            (int) $analysis['product_id'];

        $analysis['overall_score'] =
            null === $analysis['overall_score']
            ? null
            : (float) $analysis['overall_score'];

        $analysis['product_data_snapshot'] =
            $product_snapshot;

        // 10. Normalize individual score data types.

        // this will convert the score_id and analysis_id to integer and score, max_score, weight_percentage to float.
        foreach ($scores as $index => $score) {

            $scores[$index]['score_id'] =
                (int) $score['score_id'];

            $scores[$index]['analysis_id'] =
                (int) $score['analysis_id'];

            $scores[$index]['score'] =
                (float) $score['score'];

            $scores[$index]['max_score'] =
                (float) $score['max_score'];

            $scores[$index]['weight_percentage'] =
                (float) $score['weight_percentage'];
        }

        // 11. Normalize issue identifiers.
        foreach ($issues as $index => $issue) {

            $issues[$index]['issue_id'] =
                (int) $issue['issue_id'];

            $issues[$index]['analysis_id'] =
                (int) $issue['analysis_id'];
        }

        // 12. Return the complete analysis result.
        return array(
            'analysis'     => $analysis,
            'scores'       => $scores,
            'issues'       => $issues,
            'total_scores' => count($scores),
            'total_issues' => count($issues),
        );
    }
}
