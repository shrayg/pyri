<?php
/**
 * Journey 2 Behavioral Signal Service
 *
 * Handles logging of behavioral signals during reading sessions.
 * Signals are collected for analysis to improve the reading experience.
 *
 * @see PYR-34 Data Collection & Behavioral Signals
 */

namespace Pyri\Journey2;

class BehavioralSignalService {
    private \PDO $pdo;

    public function __construct(\PDO $pdo) {
        $this->pdo = $pdo;
    }

    /**
     * Log a behavioral signal
     *
     * @param array $data Signal data with keys:
     *   - user_id: (int) Required
     *   - session_id: (string) Required
     *   - event_type: (string) Required - session_start|session_end|trigger|response|lattice_update|scroll|time_on_page
     *   - trigger_type: (string|null) Optional - highlight|question|comment|pyri_initiated
     *   - content: (string|null) Optional - Event content
     *   - response_id: (string|null) Optional - DSPy run_id
     *   - chapter_id: (int|null) Optional
     *   - character_start: (int|null) Optional
     *   - character_end: (int|null) Optional
     * @return bool Success
     */
    public function log(array $data): bool {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO journey2_behavioral_signals
                (user_id, session_id, event_type, trigger_type, content, response_id, chapter_id, character_start, character_end, created_at)
                VALUES (:user_id, :session_id, :event_type, :trigger_type, :content, :response_id, :chapter_id, :character_start, :character_end, NOW())
            ");

            $stmt->execute([
                'user_id' => $data['user_id'],
                'session_id' => $data['session_id'],
                'event_type' => $data['event_type'],
                'trigger_type' => $data['trigger_type'] ?? null,
                'content' => isset($data['content']) ? substr($data['content'], 0, 5000) : null,
                'response_id' => $data['response_id'] ?? null,
                'chapter_id' => $data['chapter_id'] ?? null,
                'character_start' => $data['character_start'] ?? null,
                'character_end' => $data['character_end'] ?? null,
            ]);

            return true;
        } catch (\Exception $e) {
            // Table might not exist yet - log but don't fail the request
            flog(LEVEL_WARNING, "Failed to log behavioral signal: " . $e->getMessage(), 'api');
            return false;
        }
    }

    /**
     * Log session start signal
     */
    public function logSessionStart(int $userId, string $sessionId, array $metadata = []): bool {
        return $this->log([
            'user_id' => $userId,
            'session_id' => $sessionId,
            'event_type' => 'session_start',
            'content' => json_encode($metadata),
        ]);
    }

    /**
     * Log session end signal
     */
    public function logSessionEnd(int $userId, string $sessionId, array $metadata = []): bool {
        return $this->log([
            'user_id' => $userId,
            'session_id' => $sessionId,
            'event_type' => 'session_end',
            'content' => json_encode($metadata),
        ]);
    }

    /**
     * Log trigger signal (highlight, question, comment, pyri_initiated)
     */
    public function logTrigger(
        int $userId,
        string $sessionId,
        string $triggerType,
        string $content,
        ?string $responseId = null,
        ?array $location = null
    ): bool {
        return $this->log([
            'user_id' => $userId,
            'session_id' => $sessionId,
            'event_type' => 'trigger',
            'trigger_type' => $triggerType,
            'content' => $content,
            'response_id' => $responseId,
            'chapter_id' => $location['chapter_id'] ?? null,
            'character_start' => $location['character_start'] ?? null,
            'character_end' => $location['character_end'] ?? null,
        ]);
    }

    /**
     * Log Lattice update signal
     */
    public function logLatticeUpdate(int $userId, string $sessionId, array $update): bool {
        return $this->log([
            'user_id' => $userId,
            'session_id' => $sessionId,
            'event_type' => 'lattice_update',
            'content' => json_encode($update),
        ]);
    }

    /**
     * Get signals for a session
     */
    public function getSessionSignals(string $sessionId, ?string $eventType = null): array {
        $sql = "SELECT * FROM journey2_behavioral_signals WHERE session_id = :session_id";
        $params = ['session_id' => $sessionId];

        if ($eventType) {
            $sql .= " AND event_type = :event_type";
            $params['event_type'] = $eventType;
        }

        $sql .= " ORDER BY created_at ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Get signal counts for a session (for analytics)
     */
    public function getSessionSignalCounts(string $sessionId): array {
        $stmt = $this->pdo->prepare("
            SELECT event_type, trigger_type, COUNT(*) as count
            FROM journey2_behavioral_signals
            WHERE session_id = :session_id
            GROUP BY event_type, trigger_type
        ");
        $stmt->execute(['session_id' => $sessionId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
}
