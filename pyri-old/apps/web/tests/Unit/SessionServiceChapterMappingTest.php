<?php

declare(strict_types=1);

/**
 * Unit test for SessionService chapter mapping (WS-1 bug fix).
 *
 * Tests that resolveChapterNumber() correctly maps user-facing chapter
 * numbers to book_content.chapter_number for books with front matter.
 *
 * @group journey2
 */

require_once __DIR__ . '/../../components/journey2/DSPyClient.php';
require_once __DIR__ . '/../../components/journey2/LatticeClient.php';
require_once __DIR__ . '/../../components/journey2/SketchService.php';
require_once __DIR__ . '/../../components/journey2/SessionService.php';

use PHPUnit\Framework\TestCase;

final class SessionServiceChapterMappingTest extends TestCase
{
    /**
     * Test: Book WITH front matter should resolve to correct chapter_number.
     *
     * Book 25 has front matter (chapters 1-8), so user "Chapter 1" = chapter_number 9.
     */
    public function testResolvesChapterWithFrontMatter(): void
    {
        // Mock PDO and statement
        $stmt = $this->createMock(\PDOStatement::class);
        $stmt->method('execute')->willReturn(true);
        $stmt->method('fetch')->willReturn(['chapter_number' => 9]);

        $pdo = $this->createMock(\PDO::class);
        $pdo->method('prepare')->willReturn($stmt);

        $service = new \Pyri\Journey2\SessionService($pdo);

        $result = $service->resolveChapterNumber(25, 1);
        $this->assertEquals(9, $result);
    }

    /**
     * Test: Book WITHOUT front matter should return chapter number as-is.
     */
    public function testFallsBackForBooksWithoutFrontMatter(): void
    {
        $stmt = $this->createMock(\PDOStatement::class);
        $stmt->method('execute')->willReturn(true);
        $stmt->method('fetch')->willReturn(false); // No match found

        $pdo = $this->createMock(\PDO::class);
        $pdo->method('prepare')->willReturn($stmt);

        $service = new \Pyri\Journey2\SessionService($pdo);

        $result = $service->resolveChapterNumber(10, 3);
        $this->assertEquals(3, $result);
    }

    /**
     * Test: Chapter 2 should resolve to correct offset too.
     */
    public function testResolvesChapter2WithFrontMatter(): void
    {
        $stmt = $this->createMock(\PDOStatement::class);
        $stmt->method('execute')->willReturn(true);
        $stmt->method('fetch')->willReturn(['chapter_number' => 11]);

        $pdo = $this->createMock(\PDO::class);
        $pdo->method('prepare')->willReturn($stmt);

        $service = new \Pyri\Journey2\SessionService($pdo);

        $result = $service->resolveChapterNumber(25, 2);
        $this->assertEquals(11, $result);
    }
}
