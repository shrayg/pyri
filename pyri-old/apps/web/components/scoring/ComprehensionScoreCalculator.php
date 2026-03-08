<?php
/**
 * ComprehensionScoreCalculator
 *
 * Calculates comprehension score (0-100) from Persona microservice bloom_distribution.
 * Uses Bloom's Taxonomy levels with weighted scoring:
 * - Remember (1) - weight 1
 * - Understand (2) - weight 2
 * - Apply (3) - weight 3
 * - Analyze (4) - weight 4
 * - Evaluate (5) - weight 5
 * - Create (6) - weight 6
 */

require_once __DIR__ . '/../../config/config.inc.php';

class ComprehensionScoreCalculator
{
    // Bloom's Taxonomy level weights (higher levels indicate deeper comprehension)
    private const BLOOM_WEIGHTS = [
        1 => 1,  // Remember
        2 => 2,  // Understand
        3 => 3,  // Apply
        4 => 4,  // Analyze
        5 => 5,  // Evaluate
        6 => 6   // Create
    ];

    // Map CognitiveLevel node names to Bloom levels
    private const BLOOM_NAME_TO_LEVEL = [
        'Remember' => 1,
        'Understand' => 2,
        'Apply' => 3,
        'Analyze' => 4,
        'Evaluate' => 5,
        'Create' => 6
    ];

    // API timeout in seconds
    private const API_TIMEOUT = 5;

    /**
     * Calculate the comprehension score for a user's book
     *
     * @param int $userId User ID
     * @param int $bookId Book ID
     * @return float Score from 0 to 100
     */
    public function calculate(int $userId, int $bookId): float
    {
        $bloomDist = $this->fetchBloomDistribution($userId, $bookId);

        if (empty($bloomDist)) {
            return 0.0;
        }

        $weightedSum = 0;
        $totalEntities = 0;

        foreach ($bloomDist as $level => $count) {
            $level = (int)$level;
            $count = (int)$count;

            $weight = self::BLOOM_WEIGHTS[$level] ?? 1;
            $weightedSum += $count * $weight;
            $totalEntities += $count;
        }

        if ($totalEntities === 0) {
            return 0.0;
        }

        // Maximum possible score if all entities were at Create level (weight 6)
        $maxPossible = $totalEntities * 6;

        $score = ($weightedSum / $maxPossible) * 100;

        return min(100, round($score, 1));
    }

    /**
     * Get the raw bloom distribution for a user's book
     *
     * @param int $userId User ID
     * @param int $bookId Book ID
     * @return array Bloom distribution aggregated across all topics
     */
    public function getBloomDistribution(int $userId, int $bookId): array
    {
        return $this->fetchBloomDistribution($userId, $bookId);
    }

    /**
     * Fetch bloom distribution from Persona service
     *
     * @param int $userId User ID
     * @param int $bookId Book ID
     * @return array Aggregated bloom distribution [level => count]
     */
    private function fetchBloomDistribution(int $userId, int $bookId): array
    {
        // Persona service (Bloom taxonomy source) has been deprecated.
        // Comprehension score is no longer calculated from PKG nodes.
        return [];
    }
}
