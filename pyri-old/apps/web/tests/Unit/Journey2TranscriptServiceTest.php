<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/config.inc.php';
require_once __DIR__ . '/../../api/shared/db.inc.php';
require_once __DIR__ . '/../../components/journey2/TranscriptService.php';

use PHPUnit\Framework\TestCase;

final class Journey2TranscriptServiceTest extends TestCase
{
    private PDO $db;
    private int $userId;
    private int $bookId;
    private string $sessionId;

    protected function setUp(): void
    {
        $this->db = getDbConnection();
        $this->userId = $this->createTestUser();
        $this->bookId = $this->createTestBook($this->userId);
    }

    protected function tearDown(): void
    {
        $this->cleanupTestData();
    }

    public function testCreateSessionAndAddTurn(): void
    {
        $service = new TranscriptService();

        $session = $service->createSession($this->userId, $this->bookId, 1);
        $this->sessionId = $session['id'];

        $this->assertSame((string)$this->userId, $session['userId']);
        $this->assertSame((string)$this->bookId, $session['bookId']);
        $this->assertSame('active', $session['status']);
        $this->assertIsArray($session['turns']);
        $this->assertCount(0, $session['turns']);

        $turn = $service->addTurn($this->sessionId, $this->userId, 'user', 'What does this mean?', 'question', null);
        $this->assertSame('user', $turn['role']);
        $this->assertSame('question', $turn['triggerType']);

        $fetched = $service->getSession($this->sessionId, $this->userId, true);
        $this->assertCount(1, $fetched['turns']);
        $this->assertSame($turn['turnId'], $fetched['turns'][0]['turnId']);
    }

    public function testEndSession(): void
    {
        $service = new TranscriptService();

        $session = $service->createSession($this->userId, $this->bookId, 2);
        $this->sessionId = $session['id'];

        $ended = $service->endSession($this->sessionId, $this->userId, 'completed');
        $this->assertSame('completed', $ended['status']);
        $this->assertNotEmpty($ended['endedAt']);
    }

    private function createTestUser(): int
    {
        $roleId = $this->resolveUserRoleId();
        $email = 'journey2_transcript_' . uniqid() . '@example.com';

        $stmt = $this->db->prepare(
            'INSERT INTO users (first_name, last_name, email, role_id, status) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute(['Journey', 'Transcript', $email, $roleId, 'active']);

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

    private function createTestBook(int $userId): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO books (title, author, format, category, book_type, uploaded_by) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            'Journey 2 Transcript Test Book',
            'Test Author',
            'epub',
            'book',
            'user_uploaded',
            $userId
        ]);

        return (int)$this->db->lastInsertId();
    }

    private function cleanupTestData(): void
    {
        if (!isset($this->db)) {
            return;
        }

        if (!empty($this->sessionId)) {
            $stmt = $this->db->prepare('DELETE FROM transcript_turns WHERE session_id = ?');
            $stmt->execute([$this->sessionId]);

            $stmt = $this->db->prepare('DELETE FROM session_transcripts WHERE id = ?');
            $stmt->execute([$this->sessionId]);
        }

        if (!empty($this->bookId)) {
            $stmt = $this->db->prepare('DELETE FROM books WHERE id = ?');
            $stmt->execute([$this->bookId]);
        }

        if (!empty($this->userId)) {
            $stmt = $this->db->prepare('DELETE FROM users WHERE id = ?');
            $stmt->execute([$this->userId]);
        }
    }
}
