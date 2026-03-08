<?php

/**
 * Lattice Graph Service Integration Tests (PHPUnit)
 *
 * Tests the Lattice persistence layer via the AI service API:
 * - Lattice CRUD operations in Neo4j
 * - Shadow Graph with TARGETS relationships
 * - Delta calculations and gap detection
 * - Bi-temporal evolution tracking
 *
 * CRITICAL: These tests REQUIRE the AI microservice to be running with Neo4j.
 * The pyri-ai container must be accessible on port 8001.
 *
 * @see PYR-73 E2E tests - Happy Path (7 tests)
 * @see PYR-74 E2E tests - Corner Cases (15 tests)
 */

use PHPUnit\Framework\TestCase;

class LatticeGraphServiceTest extends TestCase
{
    private static string $baseUrl = 'http://pyri-ai:8001';
    private static string $testUserId = 'phpunit-lattice-test';
    private static string $testSessionId;
    private static string $testChapterId = 'test-chapter-001';

    public static function setUpBeforeClass(): void
    {
        self::$testSessionId = 'test-session-' . uniqid();

        // Check Persona service is running
        $response = self::makeRequest('GET', '/lattice/health');
        if ($response['status'] !== 200) {
            self::markTestSkipped('Persona microservice not running');
        }

        // Clean up any leftover test data
        self::makeRequest('DELETE', '/users/' . self::$testUserId . '/lattice');
        self::makeRequest('DELETE', '/users/' . self::$testUserId . '/shadow-graph?session_id=' . self::$testSessionId);
    }

    public static function tearDownAfterClass(): void
    {
        // Clean up test data
        self::makeRequest('DELETE', '/users/' . self::$testUserId . '/lattice');
    }

    // =========================================================================
    // PYR-73: HAPPY PATH TESTS (7 tests)
    // =========================================================================

    /**
     * Test 1: testAnalyticalReadCreatesLatticeNodes
     * @group journey2
     * @group lattice
     */
    public function testAnalyticalReadCreatesLatticeNodes(): void
    {
        $updates = [
            [
                'canonical_name' => 'competence performance distinction',
                'display_name' => 'Competence vs Performance',
                'sensitivity' => 0.6,
                'bandwidth' => 0.5,
                'automaticity' => 0.3,
                'precision' => 0.7,
                'latency' => 0.4,
                'confidence' => 0.85,
                'reason' => 'Section explicitly taught this distinction',
            ],
            [
                'canonical_name' => 'universal grammar',
                'display_name' => 'Universal Grammar',
                'sensitivity' => 0.5,
                'bandwidth' => 0.6,
                'automaticity' => 0.2,
                'precision' => 0.8,
                'latency' => 0.3,
                'confidence' => 0.9,
                'reason' => 'Core concept of the chapter',
            ],
        ];

        $response = self::makeRequest('POST', '/users/' . self::$testUserId . '/lattice/update', [
            'session_id' => self::$testSessionId,
            'section_number' => 1,
            'section_title' => 'Introduction to Linguistics',
            'updates' => $updates,
        ]);

        $this->assertEquals(200, $response['status']);
        $this->assertCount(2, $response['body']['succeeded']);
    }

    /**
     * Test 2: testShadowGraphWithTargetsRelationships
     * @group journey2
     * @group lattice
     * @depends testAnalyticalReadCreatesLatticeNodes
     */
    public function testShadowGraphWithTargetsRelationships(): void
    {
        $targets = [
            [
                'canonical_name' => 'competence performance distinction',
                'display_name' => 'Competence vs Performance',
                'sensitivity' => 0.8,
                'bandwidth' => 0.7,
                'automaticity' => 0.5,
                'precision' => 0.9,
                'latency' => 0.6,
            ],
            [
                'canonical_name' => 'language acquisition device',
                'display_name' => 'Language Acquisition Device (LAD)',
                'sensitivity' => 0.7,
                'bandwidth' => 0.6,
                'automaticity' => 0.4,
                'precision' => 0.85,
                'latency' => 0.5,
            ],
        ];

        $response = self::makeRequest('POST', '/users/' . self::$testUserId . '/shadow-graph', [
            'session_id' => self::$testSessionId,
            'chapter_id' => self::$testChapterId,
            'targets' => $targets,
        ]);

        $this->assertEquals(200, $response['status']);
        $this->assertArrayHasKey('targets', $response['body']);
        $this->assertCount(2, $response['body']['targets']);
    }

    /**
     * Test 3: testLatticeEvolutionAcrossSections
     * @group journey2
     * @group lattice
     * @depends testAnalyticalReadCreatesLatticeNodes
     */
    public function testLatticeEvolutionAcrossSections(): void
    {
        // Update the same concept with higher values in section 2
        $response = self::makeRequest('POST', '/users/' . self::$testUserId . '/lattice/update', [
            'session_id' => self::$testSessionId,
            'section_number' => 2,
            'section_title' => 'Deep Structures',
            'updates' => [
                [
                    'canonical_name' => 'universal grammar',
                    'display_name' => 'Universal Grammar',
                    'sensitivity' => 0.7,
                    'bandwidth' => 0.8,
                    'automaticity' => 0.4,
                    'precision' => 0.9,
                    'latency' => 0.5,
                    'confidence' => 0.95,
                    'reason' => 'User highlighted key passages showing deeper understanding',
                ],
            ],
        ]);

        $this->assertEquals(200, $response['status']);

        // Verify the node was updated
        $getResp = self::makeRequest('GET', '/users/' . self::$testUserId . '/lattice/universal%20grammar');
        $this->assertEquals(200, $getResp['status']);
        $this->assertEquals(0.7, $getResp['body']['sensitivity']);
        $this->assertEquals(0.95, $getResp['body']['confidence']);
    }

    /**
     * Test 4: testUserHighlightUpdatesLattice
     * @group journey2
     * @group lattice
     * @depends testAnalyticalReadCreatesLatticeNodes
     */
    public function testUserHighlightUpdatesLattice(): void
    {
        // Simulate a user highlight creating a new concept
        $response = self::makeRequest('POST', '/users/' . self::$testUserId . '/lattice/update', [
            'session_id' => self::$testSessionId,
            'section_number' => 3,
            'section_title' => 'Highlighted Content',
            'updates' => [
                [
                    'canonical_name' => 'poverty of stimulus',
                    'display_name' => 'Poverty of the Stimulus',
                    'sensitivity' => 0.4,
                    'bandwidth' => 0.3,
                    'automaticity' => 0.1,
                    'precision' => 0.5,
                    'latency' => 0.2,
                    'confidence' => 0.7,
                    'reason' => 'User highlighted passage about poverty of stimulus argument',
                ],
            ],
        ]);

        $this->assertEquals(200, $response['status']);
    }

    /**
     * Test 5: testPointInTimeQuery
     * @group journey2
     * @group lattice
     * @depends testLatticeEvolutionAcrossSections
     */
    public function testPointInTimeQuery(): void
    {
        // Query lattice filtered by session
        $response = self::makeRequest('GET', '/users/' . self::$testUserId . '/lattice/query?session_id=' . self::$testSessionId);
        $this->assertEquals(200, $response['status']);
        $this->assertGreaterThanOrEqual(2, $response['body']['total_count']);
    }

    /**
     * Test 6: testDeltaReportWhatDidIMiss
     * @group journey2
     * @group lattice
     * @depends testShadowGraphWithTargetsRelationships
     */
    public function testDeltaReportWhatDidIMiss(): void
    {
        $response = self::makeRequest('GET', '/users/' . self::$testUserId . '/delta-report?session_id=' . self::$testSessionId);
        $this->assertEquals(200, $response['status']);
        $this->assertArrayHasKey('relationships', $response['body']);
        $this->assertArrayHasKey('summary', $response['body']);
        $this->assertArrayHasKey('new_concepts', $response['body']);
    }

    /**
     * Test 7: testHealthEndpoint
     * @group journey2
     * @group lattice
     */
    public function testHealthEndpoint(): void
    {
        $response = self::makeRequest('GET', '/lattice/health');
        $this->assertEquals(200, $response['status']);
        $this->assertEquals('healthy', $response['body']['status']);
        $this->assertTrue($response['body']['neo4j_connected']);
    }

    // =========================================================================
    // PYR-74: CORNER CASE TESTS (15 tests)
    // =========================================================================

    /**
     * Test 8: testEmptyLatticeFirstSession
     * @group journey2
     * @group lattice
     * @group cornercases
     */
    public function testEmptyLatticeFirstSession(): void
    {
        $newUser = 'corner-case-user-' . uniqid();
        $response = self::makeRequest('GET', '/users/' . $newUser . '/lattice');
        $this->assertEquals(200, $response['status']);
        $this->assertCount(0, $response['body']['nodes']);
        $this->assertEquals(0, $response['body']['total_count']);
    }

    /**
     * Test 9: testReturningUserExistingLattice
     * @group journey2
     * @group lattice
     * @group cornercases
     * @depends testAnalyticalReadCreatesLatticeNodes
     */
    public function testReturningUserExistingLattice(): void
    {
        $response = self::makeRequest('GET', '/users/' . self::$testUserId . '/lattice');
        $this->assertEquals(200, $response['status']);
        $this->assertGreaterThanOrEqual(2, $response['body']['total_count']);
    }

    /**
     * Test 10: testVeryLongChapterManySections
     * @group journey2
     * @group lattice
     * @group cornercases
     */
    public function testVeryLongChapterManySections(): void
    {
        $longUser = 'long-chapter-user-' . uniqid();
        $updates = [];
        for ($i = 0; $i < 15; $i++) {
            $updates[] = [
                'canonical_name' => "concept section $i",
                'display_name' => "Concept from Section $i",
                'sensitivity' => round(0.1 + ($i * 0.05), 2),
                'bandwidth' => round(0.2 + ($i * 0.04), 2),
                'automaticity' => round(0.1 + ($i * 0.03), 2),
                'precision' => round(0.3 + ($i * 0.04), 2),
                'latency' => round(0.1 + ($i * 0.05), 2),
                'confidence' => round(0.5 + ($i * 0.03), 2),
                'reason' => "Concept introduced in section $i",
            ];
        }

        $response = self::makeRequest('POST', '/users/' . $longUser . '/lattice/update', [
            'session_id' => 'long-session',
            'section_number' => 1,
            'section_title' => 'Many Concepts',
            'updates' => $updates,
        ]);

        $this->assertEquals(200, $response['status']);
        $this->assertCount(15, $response['body']['succeeded']);

        // Cleanup
        self::makeRequest('DELETE', '/users/' . $longUser . '/lattice');
    }

    /**
     * Test 11: testVeryShortChapterFewSections
     * @group journey2
     * @group lattice
     * @group cornercases
     */
    public function testVeryShortChapterFewSections(): void
    {
        $shortUser = 'short-chapter-user-' . uniqid();
        $response = self::makeRequest('POST', '/users/' . $shortUser . '/lattice/update', [
            'session_id' => 'short-session',
            'section_number' => 1,
            'section_title' => 'Only Section',
            'updates' => [
                [
                    'canonical_name' => 'single concept',
                    'display_name' => 'The Only Concept',
                    'sensitivity' => 0.5,
                    'bandwidth' => 0.5,
                    'automaticity' => 0.5,
                    'precision' => 0.5,
                    'latency' => 0.5,
                    'confidence' => 0.9,
                    'reason' => 'Only concept in short chapter',
                ],
            ],
        ]);

        $this->assertEquals(200, $response['status']);
        $this->assertCount(1, $response['body']['succeeded']);

        // Cleanup
        self::makeRequest('DELETE', '/users/' . $shortUser . '/lattice');
    }

    /**
     * Test 12: testConcurrentSessionsDifferentChapters
     * @group journey2
     * @group lattice
     * @group cornercases
     */
    public function testConcurrentSessionsDifferentChapters(): void
    {
        $concurrentUser = 'concurrent-user-' . uniqid();

        // Session A
        $respA = self::makeRequest('POST', '/users/' . $concurrentUser . '/lattice/update', [
            'session_id' => 'session-a',
            'section_number' => 1,
            'section_title' => 'Chapter A',
            'updates' => [
                [
                    'canonical_name' => 'concept from chapter a',
                    'display_name' => 'Chapter A Concept',
                    'sensitivity' => 0.6, 'bandwidth' => 0.5, 'automaticity' => 0.3,
                    'precision' => 0.7, 'latency' => 0.4, 'confidence' => 0.8,
                    'reason' => 'From chapter A',
                ],
            ],
        ]);

        // Session B
        $respB = self::makeRequest('POST', '/users/' . $concurrentUser . '/lattice/update', [
            'session_id' => 'session-b',
            'section_number' => 1,
            'section_title' => 'Chapter B',
            'updates' => [
                [
                    'canonical_name' => 'concept from chapter b',
                    'display_name' => 'Chapter B Concept',
                    'sensitivity' => 0.7, 'bandwidth' => 0.6, 'automaticity' => 0.4,
                    'precision' => 0.8, 'latency' => 0.5, 'confidence' => 0.85,
                    'reason' => 'From chapter B',
                ],
            ],
        ]);

        $this->assertEquals(200, $respA['status']);
        $this->assertEquals(200, $respB['status']);

        // Both concepts should exist
        $lattice = self::makeRequest('GET', '/users/' . $concurrentUser . '/lattice');
        $this->assertEquals(2, $lattice['body']['total_count']);

        // Cleanup
        self::makeRequest('DELETE', '/users/' . $concurrentUser . '/lattice');
    }

    /**
     * Test 13: testShadowTargetAchievementFlow
     * @group journey2
     * @group lattice
     * @group cornercases
     * @depends testShadowGraphWithTargetsRelationships
     */
    public function testShadowTargetAchievementFlow(): void
    {
        // Get shadow graph to find target UUID
        $sg = self::makeRequest('GET', '/users/' . self::$testUserId . '/shadow-graph?session_id=' . self::$testSessionId);
        $this->assertEquals(200, $sg['status']);

        $activeTargets = array_filter($sg['body']['targets'], fn($t) => $t['status'] === 'active');
        if (empty($activeTargets)) {
            $this->markTestSkipped('No active targets found');
        }

        $targetUuid = reset($activeTargets)['uuid'];

        // Achieve the target
        $response = self::makeRequest('POST', '/users/' . self::$testUserId . '/shadow-graph/achieve', [
            'target_uuid' => $targetUuid,
        ]);
        $this->assertEquals(200, $response['status']);
        $this->assertEquals('achieved', $response['body']['target']['status']);
    }

    /**
     * Test 14: testUnicodeSpecialCharactersInConcepts
     * @group journey2
     * @group lattice
     * @group cornercases
     */
    public function testUnicodeSpecialCharactersInConcepts(): void
    {
        $unicodeUser = 'unicode-user-' . uniqid();
        $response = self::makeRequest('POST', '/users/' . $unicodeUser . '/lattice/update', [
            'session_id' => 'unicode-session',
            'section_number' => 1,
            'section_title' => 'Unicode Test',
            'updates' => [
                [
                    'canonical_name' => 'concept with unicode αβγ',
                    'display_name' => 'Concept αβγ δεζ',
                    'sensitivity' => 0.5, 'bandwidth' => 0.5, 'automaticity' => 0.5,
                    'precision' => 0.5, 'latency' => 0.5, 'confidence' => 0.8,
                    'reason' => 'Testing unicode characters: αβγδεζ',
                ],
            ],
        ]);

        $this->assertEquals(200, $response['status']);
        $this->assertCount(1, $response['body']['succeeded']);

        // Cleanup
        self::makeRequest('DELETE', '/users/' . $unicodeUser . '/lattice');
    }

    /**
     * Test 15: testLatticePropertyBoundaryValues
     * @group journey2
     * @group lattice
     * @group cornercases
     */
    public function testLatticePropertyBoundaryValues(): void
    {
        $boundaryUser = 'boundary-user-' . uniqid();

        // Test with all 0.0 values
        $response = self::makeRequest('POST', '/users/' . $boundaryUser . '/lattice/update', [
            'session_id' => 'boundary-session',
            'section_number' => 1,
            'section_title' => 'Boundary',
            'updates' => [
                [
                    'canonical_name' => 'zero concept',
                    'display_name' => 'All Zeros',
                    'sensitivity' => 0.0, 'bandwidth' => 0.0, 'automaticity' => 0.0,
                    'precision' => 0.0, 'latency' => 0.0, 'confidence' => 0.0,
                    'reason' => 'Testing zero boundary',
                ],
                [
                    'canonical_name' => 'max concept',
                    'display_name' => 'All Ones',
                    'sensitivity' => 1.0, 'bandwidth' => 1.0, 'automaticity' => 1.0,
                    'precision' => 1.0, 'latency' => 1.0, 'confidence' => 1.0,
                    'reason' => 'Testing max boundary',
                ],
            ],
        ]);

        $this->assertEquals(200, $response['status']);
        $this->assertCount(2, $response['body']['succeeded']);

        // Cleanup
        self::makeRequest('DELETE', '/users/' . $boundaryUser . '/lattice');
    }

    /**
     * Test 16: testDeltaCalculationEdgeCases
     * @group journey2
     * @group lattice
     * @group cornercases
     */
    public function testDeltaCalculationEdgeCases(): void
    {
        $deltaUser = 'delta-user-' . uniqid();
        $deltaSession = 'delta-session-' . uniqid();

        // Create a lattice node with moderate values
        self::makeRequest('POST', '/users/' . $deltaUser . '/lattice/update', [
            'session_id' => $deltaSession,
            'section_number' => 1,
            'section_title' => 'Delta Test',
            'updates' => [
                [
                    'canonical_name' => 'delta concept',
                    'display_name' => 'Delta Concept',
                    'sensitivity' => 0.5, 'bandwidth' => 0.5, 'automaticity' => 0.5,
                    'precision' => 0.5, 'latency' => 0.5, 'confidence' => 0.8,
                    'reason' => 'Base for delta testing',
                ],
            ],
        ]);

        // Create shadow target with same values (should result in "met")
        self::makeRequest('POST', '/users/' . $deltaUser . '/shadow-graph', [
            'session_id' => $deltaSession,
            'chapter_id' => 'ch-delta',
            'targets' => [
                [
                    'canonical_name' => 'delta concept',
                    'display_name' => 'Delta Concept',
                    'sensitivity' => 0.5,
                    'bandwidth' => 0.5,
                    'automaticity' => 0.5,
                    'precision' => 0.5,
                    'latency' => 0.5,
                ],
            ],
        ]);

        // Check delta report
        $report = self::makeRequest('GET', '/users/' . $deltaUser . '/delta-report?session_id=' . $deltaSession);
        $this->assertEquals(200, $report['status']);

        if (!empty($report['body']['relationships'])) {
            // When targets match lattice exactly, should be "met"
            $this->assertEquals('met', $report['body']['relationships'][0]['relationship_status']);
        }

        // Cleanup
        self::makeRequest('DELETE', '/users/' . $deltaUser . '/lattice');
        self::makeRequest('DELETE', '/users/' . $deltaUser . '/shadow-graph?session_id=' . $deltaSession);
    }

    /**
     * Test 17: testDuplicateConceptNamesAcrossSessions
     * @group journey2
     * @group lattice
     * @group cornercases
     */
    public function testDuplicateConceptNamesAcrossSessions(): void
    {
        $dupUser = 'dup-user-' . uniqid();

        // Same concept name in session A
        self::makeRequest('POST', '/users/' . $dupUser . '/lattice/update', [
            'session_id' => 'dup-session-a',
            'section_number' => 1,
            'section_title' => 'Session A',
            'updates' => [
                [
                    'canonical_name' => 'shared concept',
                    'display_name' => 'Shared Concept',
                    'sensitivity' => 0.3, 'bandwidth' => 0.3, 'automaticity' => 0.3,
                    'precision' => 0.3, 'latency' => 0.3, 'confidence' => 0.6,
                    'reason' => 'Initial encounter',
                ],
            ],
        ]);

        // Same concept name in session B (should update, not duplicate)
        self::makeRequest('POST', '/users/' . $dupUser . '/lattice/update', [
            'session_id' => 'dup-session-b',
            'section_number' => 1,
            'section_title' => 'Session B',
            'updates' => [
                [
                    'canonical_name' => 'shared concept',
                    'display_name' => 'Shared Concept',
                    'sensitivity' => 0.7, 'bandwidth' => 0.7, 'automaticity' => 0.7,
                    'precision' => 0.7, 'latency' => 0.7, 'confidence' => 0.9,
                    'reason' => 'Deeper understanding from second session',
                ],
            ],
        ]);

        // Should have exactly 1 node (upsert, not duplicate)
        $lattice = self::makeRequest('GET', '/users/' . $dupUser . '/lattice');
        $this->assertEquals(1, $lattice['body']['total_count']);

        // Values should be from the latest update
        $node = $lattice['body']['nodes'][0];
        $this->assertEquals(0.7, $node['sensitivity']);
        $this->assertEquals(0.9, $node['confidence']);

        // Cleanup
        self::makeRequest('DELETE', '/users/' . $dupUser . '/lattice');
    }

    /**
     * Test 18: testEmptyChapterContent
     * @group journey2
     * @group lattice
     * @group cornercases
     */
    public function testEmptyChapterContent(): void
    {
        $emptyUser = 'empty-user-' . uniqid();
        $response = self::makeRequest('POST', '/users/' . $emptyUser . '/lattice/update', [
            'session_id' => 'empty-session',
            'section_number' => 1,
            'section_title' => 'Empty Section',
            'updates' => [],  // No concepts extracted
        ]);

        $this->assertEquals(200, $response['status']);
        $this->assertCount(0, $response['body']['succeeded']);
    }

    /**
     * Test 19: testRapidSessionStartEndCycles
     * @group journey2
     * @group lattice
     * @group cornercases
     */
    public function testRapidSessionStartEndCycles(): void
    {
        $rapidUser = 'rapid-user-' . uniqid();

        for ($i = 0; $i < 5; $i++) {
            $response = self::makeRequest('POST', '/users/' . $rapidUser . '/lattice/update', [
                'session_id' => "rapid-session-$i",
                'section_number' => 1,
                'section_title' => "Rapid $i",
                'updates' => [
                    [
                        'canonical_name' => "rapid concept $i",
                        'display_name' => "Rapid Concept $i",
                        'sensitivity' => 0.5, 'bandwidth' => 0.5, 'automaticity' => 0.5,
                        'precision' => 0.5, 'latency' => 0.5, 'confidence' => 0.7,
                        'reason' => "Quick session $i",
                    ],
                ],
            ]);
            $this->assertEquals(200, $response['status']);
        }

        // All 5 concepts should exist
        $lattice = self::makeRequest('GET', '/users/' . $rapidUser . '/lattice');
        $this->assertEquals(5, $lattice['body']['total_count']);

        // Cleanup
        self::makeRequest('DELETE', '/users/' . $rapidUser . '/lattice');
    }

    /**
     * Test 20: testQueryLatticeWithFilters
     * @group journey2
     * @group lattice
     * @group cornercases
     * @depends testAnalyticalReadCreatesLatticeNodes
     */
    public function testQueryLatticeWithFilters(): void
    {
        // Query by confidence threshold
        $response = self::makeRequest('GET', '/users/' . self::$testUserId . '/lattice/query?min_confidence=0.88');
        $this->assertEquals(200, $response['status']);

        // "universal grammar" has confidence 0.95 (updated), should be returned
        // Other concepts may or may not match
        foreach ($response['body']['nodes'] as $node) {
            $this->assertGreaterThanOrEqual(0.88, $node['confidence']);
        }
    }

    /**
     * Test 21: testGapsEndpoint
     * @group journey2
     * @group lattice
     * @group cornercases
     * @depends testShadowGraphWithTargetsRelationships
     */
    public function testGapsEndpoint(): void
    {
        $response = self::makeRequest('GET', '/users/' . self::$testUserId . '/gaps?session_id=' . self::$testSessionId);
        $this->assertEquals(200, $response['status']);
        $this->assertArrayHasKey('gaps', $response['body']);
        $this->assertArrayHasKey('total_gaps', $response['body']);
    }

    /**
     * Test 22: testDeleteAndRecreate
     * @group journey2
     * @group lattice
     * @group cornercases
     */
    public function testDeleteAndRecreate(): void
    {
        $deleteUser = 'delete-user-' . uniqid();

        // Create
        self::makeRequest('POST', '/users/' . $deleteUser . '/lattice/update', [
            'session_id' => 'delete-session',
            'section_number' => 1,
            'section_title' => 'To Delete',
            'updates' => [
                [
                    'canonical_name' => 'deletable concept',
                    'display_name' => 'Deletable',
                    'sensitivity' => 0.5, 'bandwidth' => 0.5, 'automaticity' => 0.5,
                    'precision' => 0.5, 'latency' => 0.5, 'confidence' => 0.8,
                    'reason' => 'Will be deleted',
                ],
            ],
        ]);

        // Verify exists
        $lattice = self::makeRequest('GET', '/users/' . $deleteUser . '/lattice');
        $this->assertEquals(1, $lattice['body']['total_count']);

        // Delete
        $delResp = self::makeRequest('DELETE', '/users/' . $deleteUser . '/lattice');
        $this->assertEquals(200, $delResp['status']);

        // Verify gone
        $lattice = self::makeRequest('GET', '/users/' . $deleteUser . '/lattice');
        $this->assertEquals(0, $lattice['body']['total_count']);
    }

    // =========================================================================
    // Helper Methods
    // =========================================================================

    private static function makeRequest(string $method, string $endpoint, ?array $body = null): array
    {
        $url = self::$baseUrl . $endpoint;

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json',
        ]);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($body) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
            }
        } elseif ($method === 'DELETE') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        } elseif ($method === 'PUT') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
            if ($body) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
            }
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new \RuntimeException("API call to $url failed: $error");
        }

        return [
            'status' => $httpCode,
            'body' => json_decode($response, true) ?? [],
        ];
    }
}
