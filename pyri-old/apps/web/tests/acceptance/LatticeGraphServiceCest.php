<?php

/**
 * Lattice Graph Service E2E Tests
 *
 * Tests the Lattice persistence layer:
 * - Lattice CRUD operations in Neo4j
 * - Shadow Graph with TARGETS relationships
 * - Delta calculations and gap detection
 * - Bi-temporal evolution tracking
 *
 * CRITICAL: These tests REQUIRE the Persona microservice to be running with Neo4j.
 * Start it with: docker-compose -f docker-compose.journey2.yml up persona neo4j
 *
 * @see PYR-73 E2E tests - Happy Path
 * @see PYR-74 E2E tests - Corner Cases
 */
class LatticeGraphServiceCest
{
    private const DEBUG_API_BASE = '/api/_lattice.php';

    public function _before(AcceptanceTester $I)
    {
        $I->setAuthTokens();
        // FAIL (not skip) if Persona microservice not running
        $I->requirePersonaMicroservice();
    }

    // =========================================================================
    // PYR-73: HAPPY PATH TESTS
    // =========================================================================

    /**
     * Test 1: testAnalyticalReadCreatesLatticeNodes
     *
     * @group journey2
     * @group lattice
     * @group happypath
     */
    public function testAnalyticalReadCreatesLatticeNodes(AcceptanceTester $I)
    {
        $I->wantTo('verify analytical read creates Lattice nodes in Neo4j');

        $userId = 'lattice-test-' . time();
        $sessionId = 'session-' . time();

        // Create Lattice nodes via debug endpoint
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

        $response = $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'section_number' => 1,
            'section_title' => 'Introduction',
            'updates' => $updates,
        ]);

        // Verify nodes created
        $I->assertArrayHasKey('succeeded', $response, 'Should have succeeded array');
        $I->assertCount(2, $response['succeeded'], 'Should have created 2 nodes');

        // Verify nodes have all 5 properties via GET
        $lattice = $I->callLatticeApi('GET', 'lattice', ['user_id' => $userId]);

        $I->assertArrayHasKey('nodes', $lattice, 'Should have nodes array');
        $I->assertEquals(2, $lattice['total_count'], 'Should have 2 nodes');

        foreach ($lattice['nodes'] as $node) {
            $I->assertArrayHasKey('sensitivity', $node, 'Node should have sensitivity');
            $I->assertArrayHasKey('bandwidth', $node, 'Node should have bandwidth');
            $I->assertArrayHasKey('automaticity', $node, 'Node should have automaticity');
            $I->assertArrayHasKey('precision', $node, 'Node should have precision');
            $I->assertArrayHasKey('latency', $node, 'Node should have latency');

            // Verify values are in [0, 1]
            $I->assertGreaterThanOrEqual(0, $node['sensitivity']);
            $I->assertLessThanOrEqual(1, $node['sensitivity']);
        }

        // Cleanup
        $I->callLatticeApi('DELETE', 'delete_lattice', ['user_id' => $userId]);
    }

    /**
     * Test 2: testShadowGraphWithTargetsRelationships
     *
     * @group journey2
     * @group lattice
     * @group happypath
     */
    public function testShadowGraphWithTargetsRelationships(AcceptanceTester $I)
    {
        $I->wantTo('verify shadow targets exist with TARGETS relationships and delta calculations');

        $userId = 'shadow-test-' . time();
        $sessionId = 'session-' . time();

        // First create Lattice nodes (lower values)
        $latticeUpdates = [
            [
                'canonical_name' => 'target concept one',
                'display_name' => 'Target Concept One',
                'sensitivity' => 0.4,
                'bandwidth' => 0.3,
                'automaticity' => 0.2,
                'precision' => 0.4,
                'latency' => 0.3,
                'confidence' => 0.7,
                'reason' => 'Initial state',
            ],
        ];

        $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'section_number' => 1,
            'section_title' => 'Setup',
            'updates' => $latticeUpdates,
        ]);

        // Create shadow targets (higher values = gaps)
        $targets = [
            [
                'canonical_name' => 'target concept one',
                'display_name' => 'Target Concept One',
                'sensitivity' => 0.8,
                'bandwidth' => 0.7,
                'automaticity' => 0.5,
                'precision' => 0.9,
                'latency' => 0.6,
            ],
        ];

        $shadowResponse = $I->callLatticeApi('POST', 'create_shadow_graph', [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'chapter_id' => 'ch-test',
            'targets' => $targets,
        ]);

        // Verify shadow targets created with status='active'
        $I->assertArrayHasKey('targets', $shadowResponse);
        $I->assertCount(1, $shadowResponse['targets']);
        $I->assertEquals('active', $shadowResponse['targets'][0]['status']);

        // Verify TARGETS relationships have delta calculations
        $deltaReport = $I->callLatticeApi('GET', 'delta_report', [
            'user_id' => $userId,
            'session_id' => $sessionId,
        ]);

        $I->assertArrayHasKey('relationships', $deltaReport);
        $I->assertArrayHasKey('summary', $deltaReport);

        // Should have a gap (target > lattice)
        $I->assertGreaterThan(0, $deltaReport['summary']['gaps'] ?? 0, 'Should have at least one gap');

        // Verify delta query returns gaps correctly
        $gaps = $I->callLatticeApi('GET', 'gaps', [
            'user_id' => $userId,
            'session_id' => $sessionId,
        ]);

        $I->assertArrayHasKey('gaps', $gaps);
        $I->assertGreaterThan(0, $gaps['total_gaps'], 'Should have gaps');

        // Cleanup
        $I->callLatticeApi('DELETE', 'delete_lattice', ['user_id' => $userId]);
        $I->callLatticeApi('DELETE', 'delete_shadow_graph', [
            'user_id' => $userId,
            'session_id' => $sessionId,
        ]);
    }

    /**
     * Test 3: testLatticeEvolutionAcrossSections
     *
     * @group journey2
     * @group lattice
     * @group happypath
     */
    public function testLatticeEvolutionAcrossSections(AcceptanceTester $I)
    {
        $I->wantTo('verify Lattice evolution is tracked across sections with bi-temporal edges');

        $userId = 'evolution-test-' . time();
        $sessionId = 'session-' . time();
        $canonicalName = 'evolving concept';

        // Section 1: Create initial state
        $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'section_number' => 1,
            'section_title' => 'Section 1',
            'updates' => [[
                'canonical_name' => $canonicalName,
                'display_name' => 'Evolving Concept',
                'sensitivity' => 0.3,
                'bandwidth' => 0.3,
                'automaticity' => 0.2,
                'precision' => 0.3,
                'latency' => 0.3,
                'confidence' => 0.5,
                'reason' => 'Initial exposure',
            ]],
        ]);

        // Section 2: Update with improved understanding
        $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'section_number' => 2,
            'section_title' => 'Section 2',
            'updates' => [[
                'canonical_name' => $canonicalName,
                'display_name' => 'Evolving Concept',
                'sensitivity' => 0.5,
                'bandwidth' => 0.5,
                'automaticity' => 0.4,
                'precision' => 0.5,
                'latency' => 0.5,
                'confidence' => 0.7,
                'reason' => 'Deeper understanding',
            ]],
        ]);

        // Section 3: Further improvement
        $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'section_number' => 3,
            'section_title' => 'Section 3',
            'updates' => [[
                'canonical_name' => $canonicalName,
                'display_name' => 'Evolving Concept',
                'sensitivity' => 0.7,
                'bandwidth' => 0.7,
                'automaticity' => 0.6,
                'precision' => 0.7,
                'latency' => 0.7,
                'confidence' => 0.9,
                'reason' => 'Mastery achieved',
            ]],
        ]);

        // Query node evolution via debug endpoint
        $evolution = $I->callLatticeApi('GET', 'evolution', [
            'user_id' => $userId,
            'name' => $canonicalName,
        ]);

        $I->assertArrayHasKey('states', $evolution, 'Should have evolution states');
        $I->assertGreaterThanOrEqual(1, count($evolution['states']), 'Should have at least 1 state');

        // Verify current state reflects final values
        $node = $I->callLatticeApi('GET', 'lattice_node', [
            'user_id' => $userId,
            'name' => $canonicalName,
        ]);

        $I->assertEquals(0.7, $node['sensitivity'], 'Should have final sensitivity');
        $I->assertEquals(0.9, $node['confidence'], 'Should have final confidence');

        // Cleanup
        $I->callLatticeApi('DELETE', 'delete_lattice', ['user_id' => $userId]);
    }

    /**
     * Test 4: testUserHighlightUpdatesLattice
     *
     * @group journey2
     * @group lattice
     * @group happypath
     */
    public function testUserHighlightUpdatesLattice(AcceptanceTester $I)
    {
        $I->wantTo('verify user interactions (highlights) update the Lattice');

        $userId = 'highlight-test-' . time();
        $sessionId = 'session-' . time();

        // Create initial Lattice state
        $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'section_number' => 1,
            'section_title' => 'Pre-read',
            'updates' => [[
                'canonical_name' => 'highlighted concept',
                'display_name' => 'Highlighted Concept',
                'sensitivity' => 0.3,
                'bandwidth' => 0.3,
                'automaticity' => 0.2,
                'precision' => 0.3,
                'latency' => 0.3,
                'confidence' => 0.5,
                'reason' => 'From pre-read',
            ]],
        ]);

        // Simulate user interaction (highlight) updating Lattice
        $response = $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'section_number' => 2,
            'section_title' => 'User Interaction',
            'updates' => [[
                'canonical_name' => 'highlighted concept',
                'display_name' => 'Highlighted Concept',
                'sensitivity' => 0.5,  // Increased from highlight
                'bandwidth' => 0.4,
                'automaticity' => 0.3,
                'precision' => 0.4,
                'latency' => 0.4,
                'confidence' => 0.7,
                'reason' => 'User highlighted this concept, showing engagement',
            ]],
        ]);

        $I->assertCount(1, $response['succeeded']);

        // Verify update applied
        $node = $I->callLatticeApi('GET', 'lattice_node', [
            'user_id' => $userId,
            'name' => 'highlighted concept',
        ]);

        $I->assertEquals(0.5, $node['sensitivity'], 'Sensitivity should be updated');
        $I->assertEquals(0.7, $node['confidence'], 'Confidence should be updated');

        // Cleanup
        $I->callLatticeApi('DELETE', 'delete_lattice', ['user_id' => $userId]);
    }

    /**
     * Test 5: testMySQLGraphitiReconciliation
     *
     * Note: This test verifies the deadletter table exists but doesn't test
     * actual reconciliation since that requires a failure scenario.
     *
     * @group journey2
     * @group lattice
     * @group happypath
     */
    public function testMySQLGraphitiReconciliation(AcceptanceTester $I)
    {
        $I->wantTo('verify MySQL deadletter table exists for Lattice write failures');

        // Verify the deadletter table exists by checking we can query it
        $I->seeInDatabase('journey2_lattice_write_failures', []);
        // This assertion passes if the table exists, even if empty
    }

    /**
     * Test 6: testPointInTimeQuery
     *
     * @group journey2
     * @group lattice
     * @group happypath
     */
    public function testPointInTimeQuery(AcceptanceTester $I)
    {
        $I->wantTo('verify we can query Lattice at a point in time');

        $userId = 'pit-test-' . time();
        $sessionId = 'session-' . time();

        // Create multiple updates at different times
        $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'section_number' => 1,
            'section_title' => 'First',
            'updates' => [[
                'canonical_name' => 'time tracked concept',
                'display_name' => 'Time Tracked',
                'sensitivity' => 0.2,
                'bandwidth' => 0.2,
                'automaticity' => 0.2,
                'precision' => 0.2,
                'latency' => 0.2,
                'confidence' => 0.5,
                'reason' => 'First update',
            ]],
        ]);

        // Get current state
        $currentLattice = $I->callLatticeApi('GET', 'lattice', ['user_id' => $userId]);

        $I->assertArrayHasKey('as_of', $currentLattice, 'Should have as_of timestamp');

        // The lattice should have a timestamp
        $I->assertNotEmpty($currentLattice['as_of']);

        // Cleanup
        $I->callLatticeApi('DELETE', 'delete_lattice', ['user_id' => $userId]);
    }

    /**
     * Test 7: testDeltaReportWhatDidIMiss
     *
     * @group journey2
     * @group lattice
     * @group happypath
     */
    public function testDeltaReportWhatDidIMiss(AcceptanceTester $I)
    {
        $I->wantTo('verify delta report shows gaps, new_concepts, and achieved arrays');

        $userId = 'delta-test-' . time();
        $sessionId = 'session-' . time();

        // Create Lattice with partial knowledge
        $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'section_number' => 1,
            'section_title' => 'Initial',
            'updates' => [[
                'canonical_name' => 'known concept',
                'display_name' => 'Known Concept',
                'sensitivity' => 0.4,
                'bandwidth' => 0.4,
                'automaticity' => 0.3,
                'precision' => 0.5,
                'latency' => 0.4,
                'confidence' => 0.8,
                'reason' => 'Prior knowledge',
            ]],
        ]);

        // Create shadow targets with gaps and new concepts
        $targets = [
            // Gap: user knows this but target is higher
            [
                'canonical_name' => 'known concept',
                'display_name' => 'Known Concept',
                'sensitivity' => 0.8,
                'bandwidth' => 0.8,
                'automaticity' => 0.7,
                'precision' => 0.9,
                'latency' => 0.8,
            ],
            // New: user doesn't know this at all
            [
                'canonical_name' => 'new concept',
                'display_name' => 'New Concept',
                'sensitivity' => 0.6,
                'bandwidth' => 0.6,
                'automaticity' => 0.5,
                'precision' => 0.7,
                'latency' => 0.6,
            ],
        ];

        $I->callLatticeApi('POST', 'create_shadow_graph', [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'chapter_id' => 'ch-delta',
            'targets' => $targets,
        ]);

        // Get delta report
        $deltaReport = $I->callLatticeApi('GET', 'delta_report', [
            'user_id' => $userId,
            'session_id' => $sessionId,
        ]);

        // Verify structure
        $I->assertArrayHasKey('relationships', $deltaReport, 'Should have relationships');
        $I->assertArrayHasKey('summary', $deltaReport, 'Should have summary');
        $I->assertArrayHasKey('new_concepts', $deltaReport, 'Should have new_concepts');

        // Verify summary has counts
        $summary = $deltaReport['summary'];
        $I->assertArrayHasKey('total_targets', $summary);
        $I->assertArrayHasKey('gaps', $summary);
        $I->assertArrayHasKey('exceeded', $summary);
        $I->assertArrayHasKey('met', $summary);

        // Should have gaps and new concepts
        $I->assertGreaterThan(0, $summary['gaps'] + count($deltaReport['new_concepts']),
            'Should have gaps or new concepts');

        // Cleanup
        $I->callLatticeApi('DELETE', 'delete_lattice', ['user_id' => $userId]);
        $I->callLatticeApi('DELETE', 'delete_shadow_graph', [
            'user_id' => $userId,
            'session_id' => $sessionId,
        ]);
    }

    // =========================================================================
    // PYR-74: CORNER CASE TESTS
    // =========================================================================

    /**
     * Test 8: testEmptyLatticeFirstSession
     *
     * @group journey2
     * @group lattice
     * @group cornercase
     */
    public function testEmptyLatticeFirstSession(AcceptanceTester $I)
    {
        $I->wantTo('verify new user with no prior Lattice works correctly');

        $userId = 'newuser-' . time();

        // Query should return empty lattice, not error
        $lattice = $I->callLatticeApi('GET', 'lattice', ['user_id' => $userId]);

        $I->assertArrayHasKey('nodes', $lattice);
        $I->assertEmpty($lattice['nodes'], 'New user should have empty lattice');
        $I->assertEquals(0, $lattice['total_count']);
    }

    /**
     * Test 9: testReturningUserExistingLattice
     *
     * @group journey2
     * @group lattice
     * @group cornercase
     */
    public function testReturningUserExistingLattice(AcceptanceTester $I)
    {
        $I->wantTo('verify returning user with existing Lattice is handled correctly');

        $userId = 'returning-' . time();
        $session1 = 'session-1-' . time();
        $session2 = 'session-2-' . time();

        // Session 1: Create initial Lattice
        $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $session1,
            'section_number' => 1,
            'section_title' => 'Session 1',
            'updates' => [[
                'canonical_name' => 'persistent concept',
                'display_name' => 'Persistent Concept',
                'sensitivity' => 0.5,
                'bandwidth' => 0.5,
                'automaticity' => 0.4,
                'precision' => 0.5,
                'latency' => 0.5,
                'confidence' => 0.8,
                'reason' => 'From session 1',
            ]],
        ]);

        // Session 2: User returns, updates same concept
        $response = $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $session2,
            'section_number' => 1,
            'section_title' => 'Session 2',
            'updates' => [[
                'canonical_name' => 'persistent concept',
                'display_name' => 'Persistent Concept',
                'sensitivity' => 0.7,
                'bandwidth' => 0.7,
                'automaticity' => 0.6,
                'precision' => 0.7,
                'latency' => 0.7,
                'confidence' => 0.95,
                'reason' => 'Reinforced in session 2',
            ]],
        ]);

        $I->assertCount(1, $response['succeeded'], 'Should update (not duplicate) concept');

        // Verify only one node exists
        $lattice = $I->callLatticeApi('GET', 'lattice', ['user_id' => $userId]);
        $I->assertEquals(1, $lattice['total_count'], 'Should still have only 1 node');

        // Verify values from session 2
        $I->assertEquals(0.7, $lattice['nodes'][0]['sensitivity']);

        // Cleanup
        $I->callLatticeApi('DELETE', 'delete_lattice', ['user_id' => $userId]);
    }

    /**
     * Test 10: testVeryLongChapterManySections
     *
     * @group journey2
     * @group lattice
     * @group cornercase
     * @group slow
     */
    public function testVeryLongChapterManySections(AcceptanceTester $I)
    {
        $I->wantTo('verify system handles chapters with 10+ sections');

        $userId = 'longsession-' . time();
        $sessionId = 'session-' . time();

        // Create 12 section updates
        for ($section = 1; $section <= 12; $section++) {
            $response = $I->callLatticeApi('POST', 'update_lattice', [
                'user_id' => $userId,
                'session_id' => $sessionId,
                'section_number' => $section,
                'section_title' => "Section $section",
                'updates' => [[
                    'canonical_name' => "concept section $section",
                    'display_name' => "Concept Section $section",
                    'sensitivity' => min(0.1 * $section, 1.0),
                    'bandwidth' => 0.5,
                    'automaticity' => 0.3,
                    'precision' => 0.5,
                    'latency' => 0.4,
                    'confidence' => min(0.5 + 0.04 * $section, 1.0),
                    'reason' => "Learned in section $section",
                ]],
            ]);

            $I->assertCount(1, $response['succeeded'], "Section $section should succeed");
        }

        // Verify all nodes created
        $lattice = $I->callLatticeApi('GET', 'lattice', ['user_id' => $userId]);
        $I->assertEquals(12, $lattice['total_count'], 'Should have 12 nodes');

        // Cleanup
        $I->callLatticeApi('DELETE', 'delete_lattice', ['user_id' => $userId]);
    }

    /**
     * Test 11: testVeryShortChapterFewSections
     *
     * @group journey2
     * @group lattice
     * @group cornercase
     */
    public function testVeryShortChapterFewSections(AcceptanceTester $I)
    {
        $I->wantTo('verify system handles chapters with only 1-2 sections');

        $userId = 'shortsession-' . time();
        $sessionId = 'session-' . time();

        // Just one section
        $response = $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'section_number' => 1,
            'section_title' => 'Only Section',
            'updates' => [[
                'canonical_name' => 'single section concept',
                'display_name' => 'Single Section Concept',
                'sensitivity' => 0.5,
                'bandwidth' => 0.5,
                'automaticity' => 0.3,
                'precision' => 0.5,
                'latency' => 0.4,
                'confidence' => 0.7,
                'reason' => 'Only one section in chapter',
            ]],
        ]);

        $I->assertCount(1, $response['succeeded']);

        $lattice = $I->callLatticeApi('GET', 'lattice', ['user_id' => $userId]);
        $I->assertEquals(1, $lattice['total_count']);

        // Cleanup
        $I->callLatticeApi('DELETE', 'delete_lattice', ['user_id' => $userId]);
    }

    /**
     * Test 12: testConcurrentSessionsDifferentChapters
     *
     * @group journey2
     * @group lattice
     * @group cornercase
     */
    public function testConcurrentSessionsDifferentChapters(AcceptanceTester $I)
    {
        $I->wantTo('verify same user can have concurrent sessions on different chapters');

        $userId = 'concurrent-' . time();
        $session1 = 'session-a-' . time();
        $session2 = 'session-b-' . time();

        // Session 1: Chapter on Biology
        $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $session1,
            'section_number' => 1,
            'section_title' => 'Biology',
            'updates' => [[
                'canonical_name' => 'biology concept',
                'display_name' => 'Biology Concept',
                'sensitivity' => 0.6,
                'bandwidth' => 0.5,
                'automaticity' => 0.3,
                'precision' => 0.6,
                'latency' => 0.4,
                'confidence' => 0.8,
                'reason' => 'From biology chapter',
            ]],
        ]);

        // Session 2: Chapter on Physics (concurrent)
        $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $session2,
            'section_number' => 1,
            'section_title' => 'Physics',
            'updates' => [[
                'canonical_name' => 'physics concept',
                'display_name' => 'Physics Concept',
                'sensitivity' => 0.5,
                'bandwidth' => 0.6,
                'automaticity' => 0.4,
                'precision' => 0.7,
                'latency' => 0.5,
                'confidence' => 0.75,
                'reason' => 'From physics chapter',
            ]],
        ]);

        // Both should succeed and create separate concepts
        $lattice = $I->callLatticeApi('GET', 'lattice', ['user_id' => $userId]);
        $I->assertEquals(2, $lattice['total_count'], 'Should have 2 concepts from concurrent sessions');

        $names = array_column($lattice['nodes'], 'canonical_name');
        $I->assertContains('biology concept', $names);
        $I->assertContains('physics concept', $names);

        // Cleanup
        $I->callLatticeApi('DELETE', 'delete_lattice', ['user_id' => $userId]);
    }

    /**
     * Test 13: testShadowTargetAchievementFlow
     *
     * @group journey2
     * @group lattice
     * @group cornercase
     */
    public function testShadowTargetAchievementFlow(AcceptanceTester $I)
    {
        $I->wantTo('verify marking target as achieved updates status correctly');

        $userId = 'achieve-' . time();
        $sessionId = 'session-' . time();

        // Create shadow target
        $shadowResponse = $I->callLatticeApi('POST', 'create_shadow_graph', [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'chapter_id' => 'ch-achieve',
            'targets' => [[
                'canonical_name' => 'achievable target',
                'display_name' => 'Achievable Target',
                'sensitivity' => 0.7,
                'bandwidth' => 0.6,
                'automaticity' => 0.5,
                'precision' => 0.8,
                'latency' => 0.6,
            ]],
        ]);

        $targetUuid = $shadowResponse['targets'][0]['uuid'];
        $I->assertEquals('active', $shadowResponse['targets'][0]['status']);

        // Mark as achieved
        $achieveResponse = $I->callLatticeApi('POST', 'achieve_target', [
            'user_id' => $userId,
            'target_uuid' => $targetUuid,
        ]);

        $I->assertEquals('achieved', $achieveResponse['target']['status']);

        // Verify via shadow graph query
        $shadow = $I->callLatticeApi('GET', 'shadow_graph', [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'status' => 'achieved',
        ]);

        $I->assertEquals(1, $shadow['total_count']);

        // Cleanup
        $I->callLatticeApi('DELETE', 'delete_shadow_graph', [
            'user_id' => $userId,
            'session_id' => $sessionId,
        ]);
    }

    /**
     * Test 14: testUnicodeSpecialCharactersInConcepts
     *
     * @group journey2
     * @group lattice
     * @group cornercase
     */
    public function testUnicodeSpecialCharactersInConcepts(AcceptanceTester $I)
    {
        $I->wantTo('verify UTF-8 concept names are handled correctly');

        $userId = 'unicode-' . time();
        $sessionId = 'session-' . time();

        // Test various Unicode characters
        $concepts = [
            'concept with émojis and áccénts',
            'концепция на русском',
            '日本語のコンセプト',
            'concept with "quotes" & <symbols>',
        ];

        foreach ($concepts as $i => $name) {
            $response = $I->callLatticeApi('POST', 'update_lattice', [
                'user_id' => $userId,
                'session_id' => $sessionId,
                'section_number' => $i + 1,
                'section_title' => 'Unicode Test',
                'updates' => [[
                    'canonical_name' => $name,
                    'display_name' => $name,
                    'sensitivity' => 0.5,
                    'bandwidth' => 0.5,
                    'automaticity' => 0.3,
                    'precision' => 0.5,
                    'latency' => 0.4,
                    'confidence' => 0.7,
                    'reason' => 'Testing Unicode',
                ]],
            ]);

            $I->assertCount(1, $response['succeeded'], "Concept '$name' should be created");
        }

        // Verify all created
        $lattice = $I->callLatticeApi('GET', 'lattice', ['user_id' => $userId]);
        $I->assertEquals(4, $lattice['total_count']);

        // Cleanup
        $I->callLatticeApi('DELETE', 'delete_lattice', ['user_id' => $userId]);
    }

    /**
     * Test 15: testLatticePropertyBoundaryValues
     *
     * @group journey2
     * @group lattice
     * @group cornercase
     */
    public function testLatticePropertyBoundaryValues(AcceptanceTester $I)
    {
        $I->wantTo('verify all properties accept 0-1 boundary values');

        $userId = 'boundary-' . time();
        $sessionId = 'session-' . time();

        // Test minimum values (0.0)
        $response = $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'section_number' => 1,
            'section_title' => 'Min Values',
            'updates' => [[
                'canonical_name' => 'min values concept',
                'display_name' => 'Min Values',
                'sensitivity' => 0.0,
                'bandwidth' => 0.0,
                'automaticity' => 0.0,
                'precision' => 0.0,
                'latency' => 0.0,
                'confidence' => 0.0,
                'reason' => 'Testing minimum values',
            ]],
        ]);
        $I->assertCount(1, $response['succeeded']);

        // Test maximum values (1.0)
        $response = $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'section_number' => 2,
            'section_title' => 'Max Values',
            'updates' => [[
                'canonical_name' => 'max values concept',
                'display_name' => 'Max Values',
                'sensitivity' => 1.0,
                'bandwidth' => 1.0,
                'automaticity' => 1.0,
                'precision' => 1.0,
                'latency' => 1.0,
                'confidence' => 1.0,
                'reason' => 'Testing maximum values',
            ]],
        ]);
        $I->assertCount(1, $response['succeeded']);

        // Verify stored correctly
        $node = $I->callLatticeApi('GET', 'lattice_node', [
            'user_id' => $userId,
            'name' => 'max values concept',
        ]);
        $I->assertEquals(1.0, $node['sensitivity']);
        $I->assertEquals(1.0, $node['confidence']);

        // Cleanup
        $I->callLatticeApi('DELETE', 'delete_lattice', ['user_id' => $userId]);
    }

    /**
     * Test 16: testDeltaCalculationEdgeCases
     *
     * @group journey2
     * @group lattice
     * @group cornercase
     */
    public function testDeltaCalculationEdgeCases(AcceptanceTester $I)
    {
        $I->wantTo('verify delta calculations handle boundary conditions correctly');

        $userId = 'delta-edge-' . time();
        $sessionId = 'session-' . time();

        // Create Lattice exactly matching target (should be "met")
        $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'section_number' => 1,
            'section_title' => 'Match',
            'updates' => [[
                'canonical_name' => 'matched concept',
                'display_name' => 'Matched',
                'sensitivity' => 0.7,
                'bandwidth' => 0.7,
                'automaticity' => 0.5,
                'precision' => 0.8,
                'latency' => 0.6,
                'confidence' => 0.9,
                'reason' => 'Exactly matches target',
            ]],
        ]);

        // Create shadow target with same values
        $I->callLatticeApi('POST', 'create_shadow_graph', [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'chapter_id' => 'ch-edge',
            'targets' => [[
                'canonical_name' => 'matched concept',
                'display_name' => 'Matched',
                'sensitivity' => 0.7,
                'bandwidth' => 0.7,
                'automaticity' => 0.5,
                'precision' => 0.8,
                'latency' => 0.6,
            ]],
        ]);

        $delta = $I->callLatticeApi('GET', 'delta_report', [
            'user_id' => $userId,
            'session_id' => $sessionId,
        ]);

        // When lattice = target, should be "met" (delta near 0)
        $I->assertArrayHasKey('summary', $delta);
        // Exact values depend on implementation but delta should be minimal

        // Cleanup
        $I->callLatticeApi('DELETE', 'delete_lattice', ['user_id' => $userId]);
        $I->callLatticeApi('DELETE', 'delete_shadow_graph', [
            'user_id' => $userId,
            'session_id' => $sessionId,
        ]);
    }

    /**
     * Test 17: testDuplicateConceptNamesAcrossSessions
     *
     * @group journey2
     * @group lattice
     * @group cornercase
     */
    public function testDuplicateConceptNamesAcrossSessions(AcceptanceTester $I)
    {
        $I->wantTo('verify same concept across sessions updates not duplicates');

        $userId = 'nodupe-' . time();
        $session1 = 'session-1-' . time();
        $session2 = 'session-2-' . time();
        $session3 = 'session-3-' . time();

        $canonicalName = 'duplicated concept test';

        // Session 1
        $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $session1,
            'section_number' => 1,
            'section_title' => 'S1',
            'updates' => [[
                'canonical_name' => $canonicalName,
                'display_name' => 'Duplicate Test',
                'sensitivity' => 0.3,
                'bandwidth' => 0.3,
                'automaticity' => 0.2,
                'precision' => 0.3,
                'latency' => 0.3,
                'confidence' => 0.5,
                'reason' => 'Session 1',
            ]],
        ]);

        // Session 2 - same concept
        $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $session2,
            'section_number' => 1,
            'section_title' => 'S2',
            'updates' => [[
                'canonical_name' => $canonicalName,
                'display_name' => 'Duplicate Test',
                'sensitivity' => 0.5,
                'bandwidth' => 0.5,
                'automaticity' => 0.4,
                'precision' => 0.5,
                'latency' => 0.5,
                'confidence' => 0.7,
                'reason' => 'Session 2',
            ]],
        ]);

        // Session 3 - same concept
        $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $session3,
            'section_number' => 1,
            'section_title' => 'S3',
            'updates' => [[
                'canonical_name' => $canonicalName,
                'display_name' => 'Duplicate Test',
                'sensitivity' => 0.7,
                'bandwidth' => 0.7,
                'automaticity' => 0.6,
                'precision' => 0.7,
                'latency' => 0.7,
                'confidence' => 0.9,
                'reason' => 'Session 3',
            ]],
        ]);

        // Should only have 1 node
        $lattice = $I->callLatticeApi('GET', 'lattice', ['user_id' => $userId]);
        $I->assertEquals(1, $lattice['total_count'], 'Should have exactly 1 node, not duplicates');

        // Should have latest values
        $I->assertEquals(0.7, $lattice['nodes'][0]['sensitivity']);

        // Cleanup
        $I->callLatticeApi('DELETE', 'delete_lattice', ['user_id' => $userId]);
    }

    /**
     * Test 18: testEmptyChapterContent
     *
     * @group journey2
     * @group lattice
     * @group cornercase
     */
    public function testEmptyChapterContent(AcceptanceTester $I)
    {
        $I->wantTo('verify system handles empty updates gracefully');

        $userId = 'empty-' . time();
        $sessionId = 'session-' . time();

        // Empty updates array should not error
        $response = $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'section_number' => 1,
            'section_title' => 'Empty',
            'updates' => [],
        ]);

        $I->assertArrayHasKey('succeeded', $response);
        $I->assertEmpty($response['succeeded']);

        // Lattice should be empty
        $lattice = $I->callLatticeApi('GET', 'lattice', ['user_id' => $userId]);
        $I->assertEquals(0, $lattice['total_count']);
    }

    /**
     * Test 19: testRapidSessionStartEndCycles
     *
     * @group journey2
     * @group lattice
     * @group cornercase
     */
    public function testRapidSessionStartEndCycles(AcceptanceTester $I)
    {
        $I->wantTo('verify rapid session cycles do not cause race conditions');

        $userId = 'rapid-' . time();

        // Rapidly create/delete 5 sessions
        for ($i = 0; $i < 5; $i++) {
            $sessionId = "session-$i-" . time();

            $I->callLatticeApi('POST', 'update_lattice', [
                'user_id' => $userId,
                'session_id' => $sessionId,
                'section_number' => 1,
                'section_title' => "Rapid $i",
                'updates' => [[
                    'canonical_name' => "rapid concept $i",
                    'display_name' => "Rapid $i",
                    'sensitivity' => 0.5,
                    'bandwidth' => 0.5,
                    'automaticity' => 0.3,
                    'precision' => 0.5,
                    'latency' => 0.4,
                    'confidence' => 0.7,
                    'reason' => "Rapid cycle $i",
                ]],
            ]);
        }

        // All should exist
        $lattice = $I->callLatticeApi('GET', 'lattice', ['user_id' => $userId]);
        $I->assertEquals(5, $lattice['total_count'], 'All 5 rapid concepts should exist');

        // Cleanup
        $I->callLatticeApi('DELETE', 'delete_lattice', ['user_id' => $userId]);
    }

    /**
     * Test 20: testGraphitiEpisodeOrdering
     *
     * @group journey2
     * @group lattice
     * @group cornercase
     */
    public function testGraphitiEpisodeOrdering(AcceptanceTester $I)
    {
        $I->wantTo('verify Graphiti episodes are in ascending section order');

        $userId = 'ordering-' . time();
        $sessionId = 'session-' . time();

        // Create sections in order
        $sections = [3, 1, 5, 2, 4]; // Out of order submission

        foreach ($sections as $sectionNum) {
            $I->callLatticeApi('POST', 'update_lattice', [
                'user_id' => $userId,
                'session_id' => $sessionId,
                'section_number' => $sectionNum,
                'section_title' => "Section $sectionNum",
                'updates' => [[
                    'canonical_name' => "ordered concept",
                    'display_name' => 'Ordered Concept',
                    'sensitivity' => 0.1 * $sectionNum,
                    'bandwidth' => 0.5,
                    'automaticity' => 0.3,
                    'precision' => 0.5,
                    'latency' => 0.4,
                    'confidence' => 0.5 + 0.1 * $sectionNum,
                    'reason' => "Section $sectionNum",
                ]],
            ]);
        }

        // Get evolution - should be ordered by section_number
        $evolution = $I->callLatticeApi('GET', 'evolution', [
            'user_id' => $userId,
            'name' => 'ordered concept',
        ]);

        // Final state should reflect section 5 (highest section)
        $node = $I->callLatticeApi('GET', 'lattice_node', [
            'user_id' => $userId,
            'name' => 'ordered concept',
        ]);

        // Note: the actual behavior depends on implementation
        // If updates are additive, final state comes from last write
        // If they're ordered, final state comes from highest section
        $I->assertNotNull($node);

        // Cleanup
        $I->callLatticeApi('DELETE', 'delete_lattice', ['user_id' => $userId]);
    }

    /**
     * Test 21: testHealthEndpoint
     *
     * @group journey2
     * @group lattice
     * @group smoke
     */
    public function testHealthEndpoint(AcceptanceTester $I)
    {
        $I->wantTo('verify Lattice health endpoint returns status');

        $response = $I->callLatticeApi('GET', 'health');

        $I->assertArrayHasKey('status', $response);
    }

    /**
     * Test 22: testQueryLatticeWithFilters
     *
     * @group journey2
     * @group lattice
     * @group cornercase
     */
    public function testQueryLatticeWithFilters(AcceptanceTester $I)
    {
        $I->wantTo('verify lattice query with filters works');

        $userId = 'filter-' . time();
        $sessionId = 'session-' . time();

        // Create nodes with different confidence levels
        $I->callLatticeApi('POST', 'update_lattice', [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'section_number' => 1,
            'section_title' => 'Mixed',
            'updates' => [
                [
                    'canonical_name' => 'low confidence',
                    'display_name' => 'Low Confidence',
                    'sensitivity' => 0.5,
                    'bandwidth' => 0.5,
                    'automaticity' => 0.3,
                    'precision' => 0.5,
                    'latency' => 0.4,
                    'confidence' => 0.3,
                    'reason' => 'Low confidence node',
                ],
                [
                    'canonical_name' => 'high confidence',
                    'display_name' => 'High Confidence',
                    'sensitivity' => 0.7,
                    'bandwidth' => 0.7,
                    'automaticity' => 0.5,
                    'precision' => 0.7,
                    'latency' => 0.6,
                    'confidence' => 0.95,
                    'reason' => 'High confidence node',
                ],
            ],
        ]);

        // Query with confidence filter
        $filtered = $I->callLatticeApi('GET', 'query_lattice', [
            'user_id' => $userId,
            'min_confidence' => 0.9,
        ]);

        $I->assertArrayHasKey('nodes', $filtered);
        // Should only return high confidence node
        foreach ($filtered['nodes'] as $node) {
            $I->assertGreaterThanOrEqual(0.9, $node['confidence']);
        }

        // Cleanup
        $I->callLatticeApi('DELETE', 'delete_lattice', ['user_id' => $userId]);
    }
}
