<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/config.inc.php';
require_once __DIR__ . '/../../api/shared/db.inc.php';
require_once __DIR__ . '/../../api/shared/logging.inc.php';
require_once __DIR__ . '/../../api/shared/transaction_helpers.php';

class TranscriptService
{
    private const SESSION_TABLE = 'session_transcripts';
    private const TURNS_TABLE = 'transcript_turns';

    public function createSession(int $userId, int $bookId, int $chapterId, string $status = 'active'): array
    {
        $sessionId = $this->generateUuid();

        $result = executeInTransaction(function(PDO $db) use ($sessionId, $userId, $bookId, $chapterId, $status) {
            validateRequiredTables([self::SESSION_TABLE], $db);

            $stmt = $db->prepare(
                "INSERT INTO " . self::SESSION_TABLE . " (id, user_id, book_id, chapter_id, status) VALUES (?, ?, ?, ?, ?)"
            );
            $stmt->execute([$sessionId, $userId, $bookId, $chapterId, $status]);

            return $this->fetchSessionRow($db, $sessionId);
        });

        flog(LEVEL_INFO, "Transcript session created: {$sessionId} (user {$userId}, book {$bookId}, chapter {$chapterId})", 'journey2');

        return $this->formatSession($result, []);
    }

    public function addTurn(
        string $sessionId,
        int $userId,
        string $role,
        string $content,
        ?string $triggerType = null,
        ?string $interventionType = null
    ): array {
        $turnId = $this->generateUuid();

        $result = executeInTransaction(function(PDO $db) use ($turnId, $sessionId, $userId, $role, $content, $triggerType, $interventionType) {
            validateRequiredTables([self::SESSION_TABLE, self::TURNS_TABLE], $db);

            $session = $this->fetchSessionRow($db, $sessionId);
            if (!$session) {
                throw new Exception("Session not found: {$sessionId}");
            }
            if ((int)$session['user_id'] !== $userId) {
                throw new Exception("Session {$sessionId} does not belong to user {$userId}");
            }

            $stmt = $db->prepare(
                "INSERT INTO " . self::TURNS_TABLE . " (id, session_id, role, content, trigger_type, intervention_type) VALUES (?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([$turnId, $sessionId, $role, $content, $triggerType, $interventionType]);

            return $this->fetchTurnRow($db, $turnId);
        });

        flog(LEVEL_INFO, "Transcript turn added: {$turnId} (session {$sessionId}, role {$role})", 'journey2');

        return $this->formatTurn($result);
    }

    public function endSession(string $sessionId, int $userId, string $status = 'completed'): array
    {
        $result = executeInTransaction(function(PDO $db) use ($sessionId, $userId, $status) {
            validateRequiredTables([self::SESSION_TABLE], $db);

            $session = $this->fetchSessionRow($db, $sessionId);
            if (!$session) {
                throw new Exception("Session not found: {$sessionId}");
            }
            if ((int)$session['user_id'] !== $userId) {
                throw new Exception("Session {$sessionId} does not belong to user {$userId}");
            }

            $stmt = $db->prepare(
                "UPDATE " . self::SESSION_TABLE . " SET status = ?, ended_at = CURRENT_TIMESTAMP WHERE id = ?"
            );
            $stmt->execute([$status, $sessionId]);

            return $this->fetchSessionRow($db, $sessionId);
        });

        flog(LEVEL_INFO, "Transcript session ended: {$sessionId} (status {$status})", 'journey2');

        $turns = $this->listTurns($sessionId);

        return $this->formatSession($result, $turns);
    }

    public function getSession(string $sessionId, int $userId, bool $includeTurns = true): array
    {
        $db = getDbConnection();
        $session = $this->fetchSessionRow($db, $sessionId);

        if (!$session) {
            throw new Exception("Session not found: {$sessionId}");
        }
        if ((int)$session['user_id'] !== $userId) {
            throw new Exception("Session {$sessionId} does not belong to user {$userId}");
        }

        $turns = $includeTurns ? $this->listTurns($sessionId) : [];

        return $this->formatSession($session, $turns);
    }

    public function listTurns(string $sessionId): array
    {
        $db = getDbConnection();
        $stmt = $db->prepare(
            "SELECT id, session_id, role, content, trigger_type, intervention_type, created_at
             FROM " . self::TURNS_TABLE . " WHERE session_id = ? ORDER BY created_at ASC"
        );
        $stmt->execute([$sessionId]);
        $rows = $stmt->fetchAll();

        $turns = [];
        foreach ($rows as $row) {
            $turns[] = $this->formatTurn($row);
        }

        return $turns;
    }

    private function fetchSessionRow(PDO $db, string $sessionId): ?array
    {
        $stmt = $db->prepare(
            "SELECT id, user_id, book_id, chapter_id, status, started_at, ended_at
             FROM " . self::SESSION_TABLE . " WHERE id = ?"
        );
        $stmt->execute([$sessionId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    private function fetchTurnRow(PDO $db, string $turnId): ?array
    {
        $stmt = $db->prepare(
            "SELECT id, session_id, role, content, trigger_type, intervention_type, created_at
             FROM " . self::TURNS_TABLE . " WHERE id = ?"
        );
        $stmt->execute([$turnId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    private function formatSession(array $row, array $turns): array
    {
        return [
            'id' => $row['id'],
            'sessionId' => $row['id'],
            'userId' => (string)$row['user_id'],
            'bookId' => (string)$row['book_id'],
            'chapterId' => (string)$row['chapter_id'],
            'status' => $row['status'],
            'turns' => $turns,
            'startedAt' => $row['started_at'],
            'endedAt' => $row['ended_at'],
        ];
    }

    private function formatTurn(array $row): array
    {
        return [
            'turnId' => $row['id'],
            'sessionId' => $row['session_id'],
            'role' => $row['role'],
            'content' => $row['content'],
            'triggerType' => $row['trigger_type'],
            'interventionType' => $row['intervention_type'],
            'createdAt' => $row['created_at'],
        ];
    }

    private function generateUuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
