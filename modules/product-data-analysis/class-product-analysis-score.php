
<?php

/**
 * Calculates product data readiness scores.
 *
 * @package AI_Shopping_Ready
 */

if (! defined('ABSPATH')) {
    exit;
}

class ASR_Product_Analysis_Score
{

    /**
     * Get field weights for product scoring.
     *
     * Total weight must always equal 100.
     *
     * @return array
     */
    public function get_field_weights()
    {

        return array(
            'name'              => 15,
            'sku'               => 5,
            'description'       => 20,
            'short_description' => 10,
            'price'             => 10,
            'image_id'          => 15,
            'category_ids'      => 15,
            'tag_ids'           => 10,
        );
    }


    /**
     * Calculate individual product field scores.
     *
     * @param array $product_data Standardized product data.
     * @return array|WP_Error
     */
    public function calculate_field_scores($product_data)
    {

        if (! is_array($product_data) || empty($product_data)) {
            return new WP_Error(
                'asr_invalid_product_data',
                __('Invalid product data provided for scoring.', 'ai-shopping-ready')
            );
        }

        $field_weights = $this->get_field_weights();
        $field_scores  = array();

        foreach ($field_weights as $field_name => $weight) {

            $value = isset($product_data[$field_name])
                ? $product_data[$field_name]
                : null;

            $score = 0;

            switch ($field_name) {

                case 'name':
                case 'sku':
                case 'description':
                case 'short_description':

                    $score = ! empty(trim(wp_strip_all_tags((string) $value)))
                        ? 100
                        : 0;

                    break;

                case 'price':

                    $score = (
                        is_numeric($value) &&
                        (float) $value >= 0
                    ) ? 100 : 0;

                    break;

                case 'image_id':

                    $score = (
                        is_numeric($value) &&
                        absint($value) > 0
                    ) ? 100 : 0;

                    break;

                case 'category_ids':
                case 'tag_ids':

                    $score = (
                        is_array($value) &&
                        ! empty($value)
                    ) ? 100 : 0;

                    break;
            }

            $field_scores[$field_name] = array(
                'score'  => $score,
                'weight' => $weight,
            );
        }
        return $field_scores;
    }


    /**
     * Calculate overall product data readiness score.
     *
     * @param array $product_data Standardized product data.
     * @return array|WP_Error
     */
    public function calculate($product_data)
    {

        $field_scores = $this->calculate_field_scores($product_data);

        if (is_wp_error($field_scores)) {
            return $field_scores;
        }

        $overall_score = 0;

        foreach ($field_scores as $field_name => $field_data) {

            $score  = $field_data['score'];
            $weight = $field_data['weight'];

            $weighted_score = ($score * $weight) / 100;

            $overall_score += $weighted_score;
        }

        $overall_score = round($overall_score, 2);

        return array(
            'overall_score' => $overall_score,
            'status'        => $this->get_score_status($overall_score),
            'field_scores'  => $field_scores,
        );
    }


    /**
     * Get status based on overall product score.
     *
     * @param float $score Overall product readiness score.
     * @return string
     */
    public function get_score_status($score)
    {

        if (
            ! is_numeric($score) ||
            (float) $score < 0 ||
            (float) $score > 100
        ) {
            return 'Invalid Score';
        }

        $score = (float) $score;

        if ($score >= 90) {
            return 'Excellent';
        }

        if ($score >= 75) {
            return 'Good';
        }

        if ($score >= 50) {
            return 'Needs Improvement';
        }

        return 'Poor';
    }
}
