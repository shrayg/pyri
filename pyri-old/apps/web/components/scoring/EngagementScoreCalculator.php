<?php
/**
 * EngagementScoreCalculator
 *
 * Calculates engagement score (0-100) from local database metrics:
 * - Highlights per 1000 words (25%)
 * - Notes per 1000 words (25%)
 * - Chat messages per chapter (20%)
 * - Reading time ratio vs expected (15%)
 * - Return reading sessions (15%)
 */

require_once __DIR__ . '/../../config/config.inc.php';
require_once __DIR__ . '/../../api/shared/db.inc.php';

class EngagementScoreCalculator
{
    // Weights for each component (must sum to 1.0)
    private const WEIGHTS = [
        'highlights' => 0.25,
        'notes' => 0.25,
        'chat' => 0.20,
        'reading_time' => 0.15,
        'sessions' => 0.15
    ];

    // Maximum values for normalization (reaching these = 100% for that component)
    private const MAXIMUMS = [
        'highlights_per_1k' => 10,    // 10 highlights per 1000 words
        'notes_per_1k' => 5,          // 5 notes per 1000 words
        'chat_per_chapter' => 20,     // 20 chat messages per chapter
        'time_ratio' => 2.0,          // 200% of expected reading time
        'sessions' => 10              // 10 return reading sessions
    ];

    private $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? getDbConnection();
    }

    /**
     * Calculate the engagement score for a user's book
     *
     * @param int $userId User ID
     * @param int $bookId Book ID
     * @return float Score from 0 to 100
     */
    public function calculate(int $userId, int $bookId): float
    {
        $metrics = $this->getMetrics($userId, $bookId);

        $score = 0;

        // Highlights component (25%)
        $highlightRatio = min(1, $metrics['highlights_per_1k'] / self::MAXIMUMS['highlights_per_1k']);
        $score += $highlightRatio * self::WEIGHTS['highlights'] * 100;

        // Notes component (25%)
        $notesRatio = min(1, $metrics['notes_per_1k'] / self::MAXIMUMS['notes_per_1k']);
        $score += $notesRatio * self::WEIGHTS['notes'] * 100;

        // Chat component (20%)
        $chatRatio = min(1, $metrics['chat_per_chapter'] / self::MAXIMUMS['chat_per_chapter']);
        $score += $chatRatio * self::WEIGHTS['chat'] * 100;

        // Reading time component (15%)
        $timeRatio = min(1, $metrics['time_ratio'] / self::MAXIMUMS['time_ratio']);
        $score += $timeRatio * self::WEIGHTS['reading_time'] * 100;

        // Sessions component (15%)
        $sessionRatio = min(1, $metrics['sessions'] / self::MAXIMUMS['sessions']);
        $score += $sessionRatio * self::WEIGHTS['sessions'] * 100;

        return min(100, round($score, 1));
    }

    /**
     * Get the raw engagement metrics for a user's book
     *
     * @param int $userId User ID
     * @param int $bookId Book ID
     * @return array Metrics data
     */
    public function getMetrics(int $userId, int $bookId): array
    {
        // Get total word count for the book
        $totalWords = $this->getBookWordCount($bookId);

        // Get highlight count
        $highlights = $this->getHighlightCount($userId, $bookId);

        // Get notes count
        $notes = $this->getNotesCount($userId, $bookId);

        // Get chat message count and chapter count
        $chatMessages = $this->getChatMessageCount($userId, $bookId);
        $chapters = $this->getChapterCount($bookId);

        // Get reading progress data
        $progressData = $this->getReadingProgressData($userId, $bookId);
        $readingTime = $progressData['reading_time_minutes'] ?? 0;
        $sessions = $progressData['reading_session_count'] ?? 0;
        $wpm = $progressData['reading_speed_wpm'] ?? 200;

        // Calculate expected reading time (in minutes)
        $expectedTime = $totalWords / max(1, $wpm);
        $timeRatio = $expectedTime > 0 ? ($readingTime / $expectedTime) : 0;

        return [
            'highlights' => $highlights,
            'highlights_per_1k' => $totalWords > 0 ? ($highlights / $totalWords) * 1000 : 0,
            'notes' => $notes,
            'notes_per_1k' => $totalWords > 0 ? ($notes / $totalWords) * 1000 : 0,
            'chat_messages' => $chatMessages,
            'chat_per_chapter' => $chapters > 0 ? $chatMessages / $chapters : 0,
            'reading_time_minutes' => $readingTime,
            'expected_time_minutes' => round($expectedTime, 1),
            'time_ratio' => round($timeRatio, 2),
            'sessions' => $sessions,
            'total_words' => $totalWords,
            'chapters' => $chapters
        ];
    }

    /**
     * Get total word count for a book
     */
    private function getBookWordCount(int $bookId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(word_count), 0) as total
             FROM book_content
             WHERE book_id = ?"
        );
        $stmt->execute([$bookId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        // If no word count data, use a reasonable default
        if (!$result || $result['total'] == 0) {
            return 50000; // Default 50k words for books without content data
        }

        return max(1, (int)$result['total']);
    }

    /**
     * Get highlight count for user's book
     */
    private function getHighlightCount(int $userId, int $bookId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) as count
             FROM highlights
             WHERE user_id = ? AND book_id = ?"
        );
        $stmt->execute([$userId, $bookId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int)($result['count'] ?? 0);
    }

    /**
     * Get notes count for user's book
     */
    private function getNotesCount(int $userId, int $bookId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) as count
             FROM user_notes
             WHERE user_id = ? AND book_id = ?
               AND note_text IS NOT NULL AND note_text != ''"
        );
        $stmt->execute([$userId, $bookId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int)($result['count'] ?? 0);
    }

    /**
     * Get chat message count for user's book conversations from AI service
     */
    private function getChatMessageCount(int $userId, int $bookId): int
    {
        try {
            // Call AI service to get chat history with message count
            $url = rtrim(DSPY_SERVICE_URL, '/') . '/chat/history/' . $userId . '?book_id=' . $bookId . '&limit=1';

            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
            ]);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);

            if ($error || $httpCode !== 200) {
                flog(LEVEL_WARNING, "Failed to get chat message count from AI service: HTTP {$httpCode}, error: {$error}", 'scoring');
                return 0;
            }

            $data = json_decode($response, true);

            // Extract total_count from response
            return (int)($data['total_count'] ?? 0);

        } catch (\Exception $e) {
            // Log but don't fail - just return 0 for chat component
            flog(LEVEL_WARNING, "Failed to get chat message count: " . $e->getMessage(), 'scoring');
            return 0;
        }
    }

    /**
     * Get chapter count for a book
     */
    private function getChapterCount(int $bookId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) as count
             FROM book_content
             WHERE book_id = ? AND content_type = 'chapter'"
        );
        $stmt->execute([$bookId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return max(1, (int)($result['count'] ?? 1));
    }

    /**
     * Get reading progress data for user's book
     */
    private function getReadingProgressData(int $userId, int $bookId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                COALESCE(total_reading_time_minutes, 0) as reading_time_minutes,
                COALESCE(reading_session_count, 1) as reading_session_count,
                COALESCE(reading_speed_wpm, 200) as reading_speed_wpm
             FROM user_reading_progress
             WHERE user_id = ? AND book_id = ?"
        );
        $stmt->execute([$userId, $bookId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        return $result ?: [
            'reading_time_minutes' => 0,
            'reading_session_count' => 0,
            'reading_speed_wpm' => 200
        ];
    }
}
