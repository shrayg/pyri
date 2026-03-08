<?php

/**
 * Journey 2 Adlerian Pre-Read E2E Tests
 *
 * Tests the two-phase Adlerian pre-read system (Mortimer Adler's "How to Read a Book"):
 * - Phase 1 (Inspectional Read): Claude Sonnet for structural analysis (Rules 1-4)
 * - Phase 2 (Analytical Read): Claude Opus for deep section-by-section analysis (Rules 5-8)
 *
 * CRITICAL: These tests REQUIRE the DSPy microservice to be running.
 * Start it with: docker-compose -f docker-compose.journey2.yml up dspy
 *
 * @see PYR-31 BEFORE Flow Orchestration
 * @see User conversation: "sequential for sure. the whole point is to emulate how human reads"
 */
class Journey2AdlerianPrereadCest
{
    private const SAMPLE_CHAPTER_TEXT = <<<'EOT'
Chapter 2: The Birth of Good and Bad

Introduction: The Fundamental Question

What makes something good or bad? This question, perhaps the most fundamental
in all philosophy and psychology, has its roots in the very origins of life itself.
Before there were brains, before there were neurons, there was valence.

Section 1: Valence Defined

Valence is what determines whether something is experienced as good or bad.
This fundamental distinction drives all animal behavior, from the simplest
bacteria to the most complex mammals. Without valence, there would be no
motivation, no desire, no preference.

Section 2: The Approach/Avoid Distinction

The approach/avoid distinction is the most basic binary in all of life.
Organisms move toward things that promote survival (positive valence) and
away from things that threaten it (negative valence). This is not learned
behavior - it is hardwired into the very fabric of life.

Section 3: The Humble Bacterium

Consider the humble bacterium. When it detects nutrients in its environment,
it swims toward them. When it encounters toxins, it tumbles randomly to change
direction. This simple mechanism, requiring no brain, represents the earliest
form of intelligent behavior.

Section 4: The Navigation of Life

The navigation of life, then, is fundamentally about valence. Every decision
an organism makes can be traced back to this approach/avoid calculus. From
the bacterium seeking nutrients to the human choosing a career, the principle
remains the same.

Conclusion: The Foundation

Understanding valence is the foundation for understanding intelligence. Without
grasping this fundamental distinction, we cannot hope to understand the more
complex cognitive processes that evolved from it.
EOT;

    public function _before(AcceptanceTester $I)
    {
        $I->setAuthTokens();
        // FAIL (not skip) if DSPy microservice not running
        $I->requireDspyMicroservice();
    }

    // =========================================================================
    // Phase 1: Inspectional Read Tests (Adler's Rules 1-4)
    // =========================================================================

    /**
     * @group journey2
     * @group adlerian
     * @group smoke
     */
    public function testInspectionalReadBasic(AcceptanceTester $I)
    {
        $I->wantTo('verify inspectional read returns valid structure (Adler Rules 1-4)');

        $response = $I->callDspyInspectionalRead([
            'chapter_id' => 'test-ch-1',
            'chapter_title' => 'The Birth of Good and Bad',
            'chapter_text' => self::SAMPLE_CHAPTER_TEXT,
        ]);

        // Rule 1: Classification
        $I->assertArrayHasKey('classification', $response, 'Should have classification');
        $I->assertArrayHasKey('kind', $response['classification'], 'Classification should have kind');
        $I->assertArrayHasKey('subject', $response['classification'], 'Classification should have subject');

        // Rule 2: Main Thesis
        $I->assertArrayHasKey('main_thesis', $response, 'Should have main thesis');
        $I->assertNotEmpty($response['main_thesis'], 'Main thesis should not be empty');

        // Rule 3: Chapter Structure (5-10 sections)
        $I->assertArrayHasKey('chapter_structure', $response, 'Should have chapter structure');
        $I->assertArrayHasKey('total_sections', $response['chapter_structure'], 'Structure should have total_sections');
        $I->assertArrayHasKey('sections', $response['chapter_structure'], 'Structure should have sections');
        $I->assertGreaterThanOrEqual(1, $response['chapter_structure']['total_sections'], 'Should have at least 1 section');

        // Rule 4: Problem Statement
        $I->assertArrayHasKey('problem_statement', $response, 'Should have problem statement');
        $I->assertNotEmpty($response['problem_statement'], 'Problem statement should not be empty');

        // Verify metadata
        $I->assertArrayHasKey('run_id', $response, 'Should have run_id');
        $I->assertArrayHasKey('latency_ms', $response, 'Should have latency_ms');
        $I->assertArrayHasKey('model', $response, 'Should have model');
        $I->assertStringContainsString('sonnet', strtolower($response['model']), 'Should use Sonnet model');
    }

    /**
     * @group journey2
     * @group adlerian
     */
    public function testInspectionalReadWithBookContext(AcceptanceTester $I)
    {
        $I->wantTo('verify inspectional read uses book context when provided');

        $response = $I->callDspyInspectionalRead([
            'chapter_id' => 'test-ch-2',
            'chapter_title' => 'The Birth of Good and Bad',
            'chapter_text' => self::SAMPLE_CHAPTER_TEXT,
            'book_context' => "From 'A Brief History of Intelligence' by Max Bennett, a neuroscientist exploring the evolution of intelligence.",
        ]);

        // Should still return valid structure
        $I->assertArrayHasKey('classification', $response);
        $I->assertArrayHasKey('main_thesis', $response);
        $I->assertArrayHasKey('chapter_structure', $response);
    }

    /**
     * @group journey2
     * @group adlerian
     */
    public function testInspectionalReadSectionStartMarkers(AcceptanceTester $I)
    {
        $I->wantTo('verify inspectional read returns valid section start markers');

        $response = $I->callDspyInspectionalRead([
            'chapter_id' => 'test-ch-3',
            'chapter_title' => 'The Birth of Good and Bad',
            'chapter_text' => self::SAMPLE_CHAPTER_TEXT,
        ]);

        $sections = $response['chapter_structure']['sections'] ?? [];
        $I->assertNotEmpty($sections, 'Should have at least one section');

        foreach ($sections as $section) {
            $I->assertArrayHasKey('section_number', $section, 'Section should have number');
            $I->assertArrayHasKey('title', $section, 'Section should have title');
            $I->assertArrayHasKey('start_marker', $section, 'Section should have start_marker');
            $I->assertNotEmpty($section['start_marker'], 'Start marker should not be empty');
        }
    }

    // =========================================================================
    // Phase 2: Analytical Read Tests (Adler's Rules 5-8)
    // =========================================================================

    /**
     * @group journey2
     * @group adlerian
     */
    public function testAnalyticalReadBasic(AcceptanceTester $I)
    {
        $I->wantTo('verify analytical read returns valid structure (Adler Rules 5-8)');

        // First get inspectional read output
        $inspectional = $I->callDspyInspectionalRead([
            'chapter_id' => 'test-ch-4',
            'chapter_title' => 'The Birth of Good and Bad',
            'chapter_text' => self::SAMPLE_CHAPTER_TEXT,
        ]);

        // Build sections from inspectional output
        $sections = [];
        foreach ($inspectional['chapter_structure']['sections'] as $section) {
            $sections[] = [
                'section_number' => $section['section_number'],
                'section_title' => $section['title'],
                'section_text' => "Sample text for section {$section['section_number']}. This section discusses key concepts about " . ($section['title'] ?? 'the topic'),
            ];
        }

        // Call analytical read
        $response = $I->callDspyAnalyticalRead([
            'session_id' => 'test-session-' . time(),
            'chapter_id' => 'test-ch-4',
            'inspectional_output' => $inspectional,
            'sections' => $sections,
            'user_lattice' => [],
            'user_objective' => 'Understand the biological basis of valence',
        ]);

        // Verify structure
        $I->assertArrayHasKey('chapter_id', $response);
        $I->assertArrayHasKey('section_outputs', $response);
        $I->assertArrayHasKey('final_lattice', $response);
        $I->assertArrayHasKey('key_concepts', $response);
        $I->assertArrayHasKey('main_arguments', $response);
        $I->assertArrayHasKey('lattice_evolution_trace', $response);
        $I->assertArrayHasKey('total_latency_ms', $response);

        // Verify model is Opus
        $I->assertArrayHasKey('model', $response);
        $I->assertStringContainsString('opus', strtolower($response['model']), 'Should use Opus model');
    }

    /**
     * @group journey2
     * @group adlerian
     */
    public function testAnalyticalReadLatticeEvolution(AcceptanceTester $I)
    {
        $I->wantTo('verify analytical read evolves Lattice sequentially across sections');

        // First get inspectional read output
        $inspectional = $I->callDspyInspectionalRead([
            'chapter_id' => 'test-ch-5',
            'chapter_title' => 'The Birth of Good and Bad',
            'chapter_text' => self::SAMPLE_CHAPTER_TEXT,
        ]);

        // Build sections
        $sections = [];
        $sectionTexts = [
            'Valence is the fundamental property that makes stimuli good or bad.',
            'Approach behavior moves organisms toward beneficial stimuli.',
            'Bacteria demonstrate chemotaxis as primitive approach/avoid behavior.',
        ];

        for ($i = 0; $i < min(3, count($inspectional['chapter_structure']['sections'])); $i++) {
            $section = $inspectional['chapter_structure']['sections'][$i];
            $sections[] = [
                'section_number' => $section['section_number'],
                'section_title' => $section['title'],
                'section_text' => $sectionTexts[$i] ?? "Section {$section['section_number']} content",
            ];
        }

        // Start with empty Lattice
        $response = $I->callDspyAnalyticalRead([
            'session_id' => 'test-session-' . time(),
            'chapter_id' => 'test-ch-5',
            'inspectional_output' => $inspectional,
            'sections' => $sections,
            'user_lattice' => [],
            'user_objective' => 'Understand valence',
        ]);

        // Verify Lattice evolved (cold start should create new nodes)
        $finalLattice = $response['final_lattice'] ?? [];
        $I->assertGreaterThan(0, count($finalLattice), 'Lattice should have grown from empty');

        // Verify evolution trace exists
        $trace = $response['lattice_evolution_trace'] ?? [];
        $I->assertNotEmpty($trace, 'Should have evolution trace');

        // Verify trace has bayesian_reasoning
        foreach ($trace as $step) {
            $I->assertArrayHasKey('bayesian_reasoning', $step, 'Evolution step should have bayesian_reasoning');
        }
    }

    /**
     * @group journey2
     * @group adlerian
     */
    public function testAnalyticalReadKeyTerms(AcceptanceTester $I)
    {
        $I->wantTo('verify analytical read extracts key terms (Adler Rule 5)');

        // First get inspectional read output
        $inspectional = $I->callDspyInspectionalRead([
            'chapter_id' => 'test-ch-6',
            'chapter_title' => 'The Birth of Good and Bad',
            'chapter_text' => self::SAMPLE_CHAPTER_TEXT,
        ]);

        // Build one section with technical terms
        $sections = [[
            'section_number' => 1,
            'section_title' => 'Valence Defined',
            'section_text' => 'Valence is the fundamental property that determines whether something is good or bad. Chemotaxis is how bacteria navigate using chemical gradients.',
        ]];

        $response = $I->callDspyAnalyticalRead([
            'session_id' => 'test-session-' . time(),
            'chapter_id' => 'test-ch-6',
            'inspectional_output' => $inspectional,
            'sections' => $sections,
            'user_lattice' => [],
        ]);

        // Verify section outputs have key_terms
        $sectionOutputs = $response['section_outputs'] ?? [];
        $I->assertNotEmpty($sectionOutputs, 'Should have section outputs');

        $firstSection = $sectionOutputs[0];
        $I->assertArrayHasKey('section_analysis', $firstSection);
        $I->assertArrayHasKey('key_terms', $firstSection['section_analysis']);
    }

    // =========================================================================
    // Combined Adlerian Pre-Read Tests
    // =========================================================================

    /**
     * @group journey2
     * @group adlerian
     * @group smoke
     */
    public function testAdlerianPrereadCombinedEndpoint(AcceptanceTester $I)
    {
        $I->wantTo('verify combined adlerian-preread endpoint runs both phases');

        $response = $I->callDspyAdlerianPreread([
            'session_id' => 'test-session-' . time(),
            'chapter_id' => 'test-ch-7',
            'chapter_title' => 'The Birth of Good and Bad',
            'chapter_text' => self::SAMPLE_CHAPTER_TEXT,
            'user_lattice' => [],
            'user_objective' => 'Understand the evolution of intelligence',
        ]);

        // Verify both phases are present
        $I->assertArrayHasKey('inspectional', $response, 'Should have inspectional phase');
        $I->assertArrayHasKey('analytical', $response, 'Should have analytical phase');

        // Verify inspectional output structure
        $inspectional = $response['inspectional'];
        $I->assertArrayHasKey('classification', $inspectional);
        $I->assertArrayHasKey('main_thesis', $inspectional);
        $I->assertArrayHasKey('chapter_structure', $inspectional);
        $I->assertArrayHasKey('problem_statement', $inspectional);

        // Verify analytical output structure
        $analytical = $response['analytical'];
        $I->assertArrayHasKey('section_outputs', $analytical);
        $I->assertArrayHasKey('final_lattice', $analytical);
        $I->assertArrayHasKey('key_concepts', $analytical);

        // Verify total latency is tracked
        $I->assertArrayHasKey('total_latency_ms', $response);
        $I->assertGreaterThan(0, $response['total_latency_ms']);
    }

    /**
     * @group journey2
     * @group adlerian
     */
    public function testAdlerianPrereadWithExistingLattice(AcceptanceTester $I)
    {
        $I->wantTo('verify adlerian-preread updates existing user Lattice');

        $existingLattice = [
            [
                'id' => 'node-existing-1',
                'name' => 'Philosophy of Mind',
                'sensitivity' => 0.5,
                'bandwidth' => 0.4,
                'precision' => 0.3,
                'last_updated' => date('c'),
            ],
            [
                'id' => 'node-existing-2',
                'name' => 'Evolutionary Biology',
                'sensitivity' => 0.6,
                'bandwidth' => 0.5,
                'precision' => 0.4,
                'last_updated' => date('c'),
            ],
        ];

        $response = $I->callDspyAdlerianPreread([
            'session_id' => 'test-session-' . time(),
            'chapter_id' => 'test-ch-8',
            'chapter_title' => 'The Birth of Good and Bad',
            'chapter_text' => self::SAMPLE_CHAPTER_TEXT,
            'user_lattice' => $existingLattice,
        ]);

        // Verify final Lattice has at least the original nodes + possibly new ones
        $finalLattice = $response['analytical']['final_lattice'] ?? [];
        $I->assertGreaterThanOrEqual(
            count($existingLattice),
            count($finalLattice),
            'Final Lattice should have at least as many nodes as initial'
        );
    }

    // =========================================================================
    // Error Handling Tests
    // =========================================================================

    /**
     * @group journey2
     * @group adlerian
     * @group error
     */
    public function testInspectionalReadEmptyText(AcceptanceTester $I)
    {
        $I->wantTo('verify inspectional read handles empty chapter text gracefully');

        try {
            $response = $I->callDspyInspectionalRead([
                'chapter_id' => 'test-empty',
                'chapter_title' => 'Empty Chapter',
                'chapter_text' => '',
            ]);
            // If it doesn't throw, it should still return valid structure
            $I->assertArrayHasKey('classification', $response);
        } catch (\Exception $e) {
            // Expected: validation error for empty text
            $I->assertStringContainsString('422', $e->getMessage() . $e->getCode());
        }
    }

    /**
     * @group journey2
     * @group adlerian
     */
    public function testInspectionalReadShortText(AcceptanceTester $I)
    {
        $I->wantTo('verify inspectional read handles very short chapter text');

        $response = $I->callDspyInspectionalRead([
            'chapter_id' => 'test-short',
            'chapter_title' => 'Short Chapter',
            'chapter_text' => 'This is a very short chapter about a single concept.',
        ]);

        // Should still return valid structure
        $I->assertArrayHasKey('classification', $response);
        $I->assertArrayHasKey('chapter_structure', $response);
        // May have only 1 section for very short text
        $I->assertGreaterThanOrEqual(1, $response['chapter_structure']['total_sections']);
    }

    // =========================================================================
    // Integration Tests - PHP DSPyClient
    // =========================================================================

    /**
     * @group journey2
     * @group adlerian
     * @group integration
     */
    public function testPHPDspyClientHealth(AcceptanceTester $I)
    {
        $I->wantTo('verify PHP DSPyClient can communicate with DSPy service');

        // This test verifies the PHP client can reach the DSPy service
        // The _before hook already verified the service is running via requireDspyMicroservice
        // This is a sanity check that the helper methods work correctly

        $response = $I->callDspyInspectionalRead([
            'chapter_id' => 'php-client-test',
            'chapter_title' => 'PHP Client Test',
            'chapter_text' => 'Testing the PHP DSPyClient integration.',
        ]);

        $I->assertNotEmpty($response);
        $I->assertArrayHasKey('run_id', $response);
    }

    // =========================================================================
    // Performance Tests
    // =========================================================================

    /**
     * @group journey2
     * @group adlerian
     * @group performance
     */
    public function testInspectionalReadLatency(AcceptanceTester $I)
    {
        $I->wantTo('verify inspectional read completes within acceptable time');

        $startTime = microtime(true);

        $response = $I->callDspyInspectionalRead([
            'chapter_id' => 'perf-test-1',
            'chapter_title' => 'Performance Test',
            'chapter_text' => self::SAMPLE_CHAPTER_TEXT,
        ]);

        $elapsedMs = (microtime(true) - $startTime) * 1000;

        // Inspectional read should complete within 30 seconds
        $I->assertLessThan(30000, $elapsedMs, 'Inspectional read should complete within 30 seconds');

        // Verify reported latency is reasonable
        $I->assertLessThan(30000, $response['latency_ms'], 'Reported latency should be under 30 seconds');
    }
}
