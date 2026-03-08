<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/config.inc.php';
require_once __DIR__ . '/../../api/shared/db.inc.php';
require_once __DIR__ . '/../../components/journey2/SketchService.php';

use PHPUnit\Framework\TestCase;

final class Journey2SketchServiceTest extends TestCase
{
    private PDO $db;
    private int $userId;

    protected function setUp(): void
    {
        $this->db = getDbConnection();
        $this->userId = $this->createTestUser();
    }

    protected function tearDown(): void
    {
        $this->cleanupTestData();
    }

    public function testGetOrCreateSketch(): void
    {
        $service = new SketchService();
        $sketch = $service->getOrCreateSketch($this->userId);

        $this->assertSame((string)$this->userId, $sketch['userId']);
        $this->assertNotEmpty($sketch['areas']);
        $this->assertArrayHasKey('respondsWellTo', $sketch['patterns']);
        $this->assertSame([], $sketch['activeObjectives']);
    }

    public function testUpdateSketch(): void
    {
        $service = new SketchService();
        $service->getOrCreateSketch($this->userId);

        $updates = [
            'areas' => ['New Area'],
            'patterns' => [
                'respondsWellTo' => ['Examples'],
                'strugglesWith' => ['Dense prose'],
                'readingPace' => 'fast',
                'engagementStyle' => 'questions_often'
            ],
            'activeObjectives' => [
                [
                    'id' => $this->generateUuid(),
                    'description' => 'Understand key arguments',
                    'relatedArea' => 'Reasoning',
                    'createdAt' => date(DATE_ATOM)
                ]
            ]
        ];

        $updated = $service->updateSketch($this->userId, $updates);
        $this->assertSame(['New Area'], $updated['areas']);
        $this->assertSame('fast', $updated['patterns']['readingPace']);
        $this->assertCount(1, $updated['activeObjectives']);
    }

    private function createTestUser(): int
    {
        $roleId = $this->resolveUserRoleId();
        $email = 'journey2_sketch_' . uniqid() . '@example.com';

        $stmt = $this->db->prepare(
            'INSERT INTO users (first_name, last_name, email, role_id, status) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute(['Journey', 'Sketch', $email, $roleId, 'active']);

        return (int)$this->db->lastInsertId();
    }

    private function resolveUserRoleId(): int
    {
        $stmt = $this->db->query('SELECT id FROM user_roles ORDER BY id ASC LIMIT 1');
        $row = $stmt->fetch();
        if ($row) {
            return (int)$row['id'];
        }

        $stmt = $this->db->prepare('INSERT INTO user_roles (name, description) VALUES (?, ?)');
        $stmt->execute(['journey2_test_role', 'Journey 2 test role']);

        return (int)$this->db->lastInsertId();
    }

    private function cleanupTestData(): void
    {
        if (!isset($this->db)) {
            return;
        }

        $stmt = $this->db->prepare('DELETE FROM user_sketches WHERE user_id = ?');
        $stmt->execute([$this->userId]);

        $stmt = $this->db->prepare('DELETE FROM users WHERE id = ?');
        $stmt->execute([$this->userId]);
    }

    private function generateUuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
