<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/config.inc.php';
require_once __DIR__ . '/../../api/shared/db.inc.php';
require_once __DIR__ . '/../../api/shared/logging.inc.php';
require_once __DIR__ . '/../../api/shared/transaction_helpers.php';

class SketchService
{
    private const TABLE = 'user_sketches';

    public function getOrCreateSketch(int $userId): array
    {
        $db = getDbConnection();
        $row = $this->fetchSketchRow($db, $userId);

        if ($row) {
            return $this->formatSketch($row);
        }

        $created = executeInTransaction(function(PDO $db) use ($userId) {
            validateRequiredTables([self::TABLE], $db);

            $default = $this->defaultSketchPayload($userId);
            $sketchId = $this->generateUuid();

            $stmt = $db->prepare(
                "INSERT INTO " . self::TABLE . " (id, user_id, areas, patterns, active_objectives) VALUES (?, ?, ?, ?, ?)"
            );
            $stmt->execute([
                $sketchId,
                $userId,
                json_encode($default['areas'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                json_encode($default['patterns'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                json_encode($default['activeObjectives'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            ]);

            return $this->fetchSketchRow($db, $userId);
        });

        flog(LEVEL_INFO, "Sketch created for user {$userId}", 'journey2');

        return $this->formatSketch($created);
    }

    public function updateSketch(int $userId, array $updates): array
    {
        $result = executeInTransaction(function(PDO $db) use ($userId, $updates) {
            validateRequiredTables([self::TABLE], $db);

            $existing = $this->fetchSketchRow($db, $userId);
            if (!$existing) {
                $default = $this->defaultSketchPayload($userId);
                $sketchId = $this->generateUuid();

                $stmt = $db->prepare(
                    "INSERT INTO " . self::TABLE . " (id, user_id, areas, patterns, active_objectives) VALUES (?, ?, ?, ?, ?)"
                );
                $stmt->execute([
                    $sketchId,
                    $userId,
                    json_encode($default['areas'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    json_encode($default['patterns'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    json_encode($default['activeObjectives'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                ]);

                $existing = $this->fetchSketchRow($db, $userId);
            }

            $current = $this->decodeSketchRow($existing);

            $areas = $updates['areas'] ?? $current['areas'];
            $patterns = $updates['patterns'] ?? $current['patterns'];
            $activeObjectives = $updates['activeObjectives'] ?? $current['activeObjectives'];

            $stmt = $db->prepare(
                "UPDATE " . self::TABLE . " SET areas = ?, patterns = ?, active_objectives = ? WHERE user_id = ?"
            );
            $stmt->execute([
                json_encode($areas, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                json_encode($patterns, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                json_encode($activeObjectives, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                $userId
            ]);

            return $this->fetchSketchRow($db, $userId);
        });

        flog(LEVEL_INFO, "Sketch updated for user {$userId}", 'journey2');

        return $this->formatSketch($result);
    }

    private function fetchSketchRow(PDO $db, int $userId): ?array
    {
        $stmt = $db->prepare(
            "SELECT id, user_id, areas, patterns, active_objectives, created_at, updated_at
             FROM " . self::TABLE . " WHERE user_id = ?"
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    private function formatSketch(array $row): array
    {
        $decoded = $this->decodeSketchRow($row);

        return [
            'userId' => (string)$row['user_id'],
            'areas' => $decoded['areas'],
            'patterns' => $decoded['patterns'],
            'activeObjectives' => $decoded['activeObjectives'],
            'updatedAt' => $row['updated_at'],
        ];
    }

    private function decodeSketchRow(array $row): array
    {
        return [
            'areas' => $this->safeJsonDecode($row['areas']) ?? [],
            'patterns' => $this->safeJsonDecode($row['patterns']) ?? [],
            'activeObjectives' => $this->safeJsonDecode($row['active_objectives']) ?? [],
        ];
    }

    private function safeJsonDecode(?string $value): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        $decoded = json_decode($value, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }

        return $decoded;
    }

    private function defaultSketchPayload(int $userId): array
    {
        return [
            'userId' => (string)$userId,
            'areas' => [
                'Building Pyri — a reading companion that helps users develop mental models',
                'Cognitive science and how learning works',
                'AI/ML and its connection to human cognition',
                'Being a good father',
                'Strengthening the bond with my wife'
            ],
            'patterns' => [
                'respondsWellTo' => [
                    'Socratic questioning',
                    'Analogies to lived experience',
                    'Structural explanations (why is this here?)'
                ],
                'strugglesWith' => [
                    'Dense lists without chunking',
                    'Abstract claims without grounding'
                ],
                'readingPace' => 'medium',
                'engagementStyle' => 'questions_often'
            ],
            'activeObjectives' => []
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
