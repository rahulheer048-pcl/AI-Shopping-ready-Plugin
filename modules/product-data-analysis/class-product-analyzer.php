<?php

/**
 * Coordinates product data analysis operations.
 *
 * @package AI_Shopping_Ready
 */

if (! defined('ABSPATH')) {
    exit;
}

class ASR_Product_Analyzer
{

    /**
     * Product validator instance.
     *
     * @var ASR_Product_Validator
     */
    private $product_validator;


    /**
     * Product completeness analyzer instance.
     *
     * @var ASR_Product_Completeness
     */
    private $product_completeness;


    /**
     * Product analysis score calculator instance.
     *
     * @var ASR_Product_Analysis_Score
     */
    private $product_analysis_score;


    /**
     * Constructor.
     *
     * @param ASR_Product_Validator       $product_validator
     * @param ASR_Product_Completeness    $product_completeness
     * @param ASR_Product_Analysis_Score  $product_analysis_score
     */
    public function __construct(
        $product_validator,
        $product_completeness,
        $product_analysis_score
    ) {

        $this->product_validator = $product_validator;

        $this->product_completeness = $product_completeness;

        $this->product_analysis_score = $product_analysis_score;
    }

    /**
     * Perform rule-based product data analysis.
     *
     * @param array $product_data Standardized product data.
     * @return array|WP_Error Product analysis result or error.
     */
    public function analyze($product_data)
    {

        // Step 1: Validate input data.
        if (! is_array($product_data) || empty($product_data)) {

            return new WP_Error(
                'asr_invalid_product_data',
                __('Invalid product data provided for analysis.', 'ai-shopping-ready')
            );
        }

        // Step 2: Execute product validation.
        $validation_result = $this->product_validator->validate(
            $product_data
        );

        if (is_wp_error($validation_result)) {
            return $validation_result;
        }

        // Step 3: Execute product completeness analysis.
        $completeness_result = $this->product_completeness->analyze(
            $product_data
        );

        if (is_wp_error($completeness_result)) {
            return $completeness_result;
        }

        // Step 4: Calculate product readiness score.
        $score_result = $this->product_analysis_score->calculate(
            $product_data
        );

        if (is_wp_error($score_result)) {
            return $score_result;
        }

        // Step 5: Consolidate product analysis issues.
        $issues = $this->consolidate_issues(
            $validation_result,
            $completeness_result
        );

        // Step 6: Prepare unified analysis result.
        return array(
            'analysis_type' => 'rule_based',
            'product_id'    => isset($product_data['id'])
                ? absint($product_data['id'])
                : 0,
            'validation'    => $validation_result,
            'completeness'  => $completeness_result,
            'scoring'       => $score_result,
            'issues'        => $issues,
            'total_issues'  => count($issues),
        );
    }

    /**
     * Consolidate product analysis issues.
     *
     * @param array $validation_result   Product validation result.
     * @param array $completeness_result Product completeness result.
     * @return array Consolidated product analysis issues.
     */
    private function consolidate_issues(
        $validation_result,
        $completeness_result
    ) {

        $issues = array();

        $reported_fields = array();

        // Step 1: Collect validation errors and warnings.
        $validation_issues = array_merge(
            $validation_result['errors'],
            $validation_result['warnings']
        );

        // Step 2: Preserve unique validation issues.
        foreach ($validation_issues as $issue) {

            $field_name = $issue['field_name'];

            $issue_key = $field_name . ':' . $issue['issue_code'];

            if (! isset($issues[$issue_key])) {

                $issues[$issue_key] = $issue;
            }

            // Track fields already reported by the validator.
            $reported_fields[$field_name] = true;
        }

        // Step 3: Process missing completeness fields.
        foreach ($completeness_result['missing_fields'] as $missing_field) {

            $field_name = $missing_field['field_name'];

            // Avoid redundant completeness issues.
            if (isset($reported_fields[$field_name])) {

                continue;
            }

            $issue_code = 'incomplete_product_' . $field_name;

            $issue_key = $field_name . ':' . $issue_code;

            // Step 4: Normalize completeness issue.
            $issues[$issue_key] = array(
                'issue_code' => $issue_code,
                'field_name' => $field_name,
                'severity'   => 'warning',
                'message'    => $missing_field['message'],
                'recommendation' => sprintf(
                    __('Provide valid and complete information for %s.', 'ai-shopping-ready'),
                    $missing_field['label']
                ),
            );

            $reported_fields[$field_name] = true;
        }

        // Step 5: Return indexed array of unique issues.
        return array_values($issues);
    }
}
