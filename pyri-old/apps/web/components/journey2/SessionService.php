<?php
/**
 * Journey 2 Session Service
 *
 * Manages reading session lifecycle for Journey 2.
 * Handles session creation, state management, and orchestration flow.
 *
 * @see PYR-31 BEFORE Flow Orchestration
 * @see PYR-32 DURING Flow Orchestration
 * @see PYR-33 AFTER Flow Orchestration
 */

namespace Pyri\Journey2;

require_once __DIR__ . '/DSPyClient.php';
require_once __DIR__ . '/LatticeClient.php';
require_once __DIR__ . '/SketchService.php';

class SessionService {
    private \PDO $pdo;
    private DSPyClient $dspyClient;

    // Session status constants
    public const STATUS_INITIALIZING = 'initializing';
    public const STATUS_PREPARING = 'preparing';
    public const STATUS_READY = 'ready';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_ENDING = 'ending';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    // Adlerian pre-read phase constants
    public const PREREAD_NOT_STARTED = 'not_started';
    public const PREREAD_INSPECTIONAL_RUNNING = 'inspectional_running';
    public const PREREAD_INSPECTIONAL_COMPLETE = 'inspectional_complete';
    public const PREREAD_ANALYTICAL_RUNNING = 'analytical_running';
    public const PREREAD_COMPLETE = 'complete';
    public const PREREAD_FAILED = 'failed';

    public function __construct(\PDO $pdo, ?DSPyClient $dspyClient = null) {
        $this->pdo = $pdo;
        $this->dspyClient = $dspyClient ?? new DSPyClient();
    }

    /**
     * Resolve user-facing chapter selection to correct book_content.chapter_number.
     *
     * Books with front matter (Cover, Title Page, etc.) have chapter_number offsets.
     * User selects "Chapter 1" but the actual content may be at chapter_number=9.
     *
     * Strategy: Query book_content for chapters whose title starts with "{N}:"
     * (e.g., "1: The World Before Brains"). If found, use that chapter_number.
     * If not found, fall back to the original chapter_id (books without front matter).
     *
     * @param int $bookId Book ID
     * @param int $userChapterNumber User-facing chapter number (1-based)
     * @return int Resolved book_content.chapter_number
     */
    public function resolveChapterNumber(int $bookId, int $userChapterNumber): int
    {
        // Try to find a chapter whose title starts with "{N}:" pattern
        // This handles books with front matter where chapter_number != user-facing number
        $stmt = $this->pdo->prepare("
            SELECT chapter_number
            FROM book_content
            WHERE book_id = :book_id
              AND content_type = 'chapter'
              AND chapter_title LIKE :title_pattern
            ORDER BY chapter_number ASC
            LIMIT 1
        ");

        $titlePattern = $userChapterNumber . ':%';
        $stmt->execute([
            'book_id' => $bookId,
            'title_pattern' => $titlePattern,
        ]);

        $result = $stmt->fetch(\PDO::FETCH_ASSOC);

        if ($result) {
            return (int)$result['chapter_number'];
        }

        // Fallback: use the chapter number directly (books without front matter)
        return $userChapterNumber;
    }

    /**
     * Start a new reading session (BEFORE flow entry point)
     *
     * Creates session immediately and returns ID.
     * Background preparation (ChapterPreRead, TargetDelta) runs asynchronously.
     *
     * @param int $userId User ID
     * @param int $bookId Book ID
     * @param int $chapterId Chapter ID
     * @param array $userLattice Current user Lattice nodes
     * @param string|null $userObjective Optional reading objective
     * @return array{session_id: string, status: string}
     */
    public function startSession(
        int $userId,
        int $bookId,
        int $chapterId,
        array $userLattice = [],
        ?string $userObjective = null
    ): array {
        // Generate session ID
        $sessionId = $this->generateSessionId();

        // Resolve chapter number for books with front matter
        $resolvedChapterId = $this->resolveChapterNumber($bookId, $chapterId);

        // Check for existing active session
        $existingSession = $this->getActiveSession($userId, $bookId, $resolvedChapterId);
        if ($existingSession) {
            return [
                'session_id' => $existingSession['id'],
                'status' => $existingSession['status'],
                'resumed' => true,
            ];
        }

        // Create session record
        $stmt = $this->pdo->prepare("
            INSERT INTO journey2_sessions (
                id, user_id, book_id, chapter_id, status,
                user_objective, user_lattice_snapshot,
                created_at, updated_at
            ) VALUES (
                :id, :user_id, :book_id, :chapter_id, :status,
                :user_objective, :user_lattice,
                NOW(), NOW()
            )
        ");

        $stmt->execute([
            'id' => $sessionId,
            'user_id' => $userId,
            'book_id' => $bookId,
            'chapter_id' => $resolvedChapterId,
            'status' => self::STATUS_INITIALIZING,
            'user_objective' => $userObjective,
            'user_lattice' => json_encode($userLattice),
        ]);

        // Return immediately - preparation happens async or on-demand
        return [
            'session_id' => $sessionId,
            'status' => self::STATUS_INITIALIZING,
            'resumed' => false,
        ];
    }

    /**
     * Prepare session context (BEFORE flow continuation)
     *
     * Runs ChapterPreRead and TargetDelta generation.
     * Can be called synchronously for immediate use or by background worker.
     *
     * IMPORTANT: ChapterPreRead is personalized using:
     * - User's Sketch (areas of interest, learning patterns)
     * - User's current Objective
     * - User's Lattice (existing knowledge)
     *
     * @param string $sessionId Session ID
     * @param string $chapterText Full chapter text
     * @param string $chapterTitle Chapter title
     * @param string|null $bookContext Optional book context
     * @return array{status: string, chapter_preread?: array, target_delta?: array}
     */
    public function prepareSession(
        string $sessionId,
        string $chapterText,
        string $chapterTitle,
        ?string $bookContext = null
    ): array {
        // Get session
        $session = $this->getSession($sessionId);
        if (!$session) {
            throw new \Exception("Session not found: $sessionId", 404);
        }

        // Update status to preparing
        $this->updateSessionStatus($sessionId, self::STATUS_PREPARING);

        try {
            // Load user context for personalization
            $userId = (int)$session['user_id'];
            $userLattice = json_decode($session['user_lattice_snapshot'], true) ?? [];
            $userObjective = $session['user_objective'];

            // Load user's Sketch (learning profile)
            $sketchService = new \SketchService();
            $userSketch = null;
            try {
                $sketch = $sketchService->getOrCreateSketch($userId);
                $userSketch = [
                    'areas' => $sketch['areas'] ?? [],
                    'patterns' => $sketch['patterns'] ?? null,
                    'active_objectives' => $sketch['activeObjectives'] ?? [],
                ];
            } catch (\Exception $e) {
                // Log but don't fail - Sketch is optional enhancement
                if (function_exists('flog')) {
                    flog(LEVEL_WARNING, "Failed to load user Sketch for personalization: " . $e->getMessage(), 'journey2');
                }
            }

            // Step 1: Chapter PreRead (PERSONALIZED with Sketch + Objective + Lattice)
            $chapterPreRead = $this->dspyClient->chapterPreRead([
                'chapter_id' => (string)$session['chapter_id'],
                'chapter_title' => $chapterTitle,
                'chapter_text' => $chapterText,
                'book_context' => $bookContext,
                // Personalization context
                'user_sketch' => $userSketch,
                'user_objective' => $userObjective,
                'user_lattice' => $this->formatLatticeForDSPy($userLattice),
            ]);

            // Save chapter preread result
            $this->updateSession($sessionId, [
                'chapter_preread' => json_encode($chapterPreRead),
            ]);

            // Step 2: Target Delta (personalized learning targets)
            $targetDelta = $this->dspyClient->targetDelta([
                'session_id' => $sessionId,
                'chapter_id' => (string)$session['chapter_id'],
                'chapter_preread' => $chapterPreRead,
                'user_lattice' => $userLattice,
                'user_objective' => $userObjective,
            ]);

            // Save target delta result
            $this->updateSession($sessionId, [
                'target_delta' => json_encode($targetDelta),
            ]);

            // Update status to ready
            $this->updateSessionStatus($sessionId, self::STATUS_READY);

            return [
                'status' => self::STATUS_READY,
                'chapter_preread' => $chapterPreRead,
                'target_delta' => $targetDelta,
            ];

        } catch (\Exception $e) {
            // Mark session as failed
            $this->updateSession($sessionId, [
                'status' => self::STATUS_FAILED,
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Prepare session using Adlerian two-phase pre-read methodology
     *
     * Based on Mortimer Adler's "How to Read a Book":
     * - Phase 1 (Inspectional): Structural analysis with Sonnet
     * - Phase 2 (Analytical): Section-by-section analysis with Opus, evolving Lattice
     *
     * This is the PREFERRED method for chapter preparation as it:
     * - Emulates how humans actually read (sequential with building understanding)
     * - Provides Lattice evolution for personalized learning
     * - Uses best models: Sonnet for structure, Opus for deep reasoning
     *
     * @param string $sessionId Session ID
     * @param string $chapterText Full chapter text
     * @param string $chapterTitle Chapter title
     * @param string|null $bookContext Optional book context
     * @return array{status: string, inspectional?: array, analytical?: array, preread_phase: string}
     */
    public function prepareSessionAdlerian(
        string $sessionId,
        string $chapterText,
        string $chapterTitle,
        ?string $bookContext = null
    ): array {
        // Get session
        $session = $this->getSession($sessionId);
        if (!$session) {
            throw new \Exception("Session not found: $sessionId", 404);
        }

        // Update status to preparing
        $this->updateSessionStatus($sessionId, self::STATUS_PREPARING);
        $this->updatePrereadPhase($sessionId, self::PREREAD_INSPECTIONAL_RUNNING);

        try {
            // Load user context for personalization
            $userId = (int)$session['user_id'];
            $userLattice = json_decode($session['user_lattice_snapshot'], true) ?? [];
            $userObjective = $session['user_objective'];

            // Load user's Sketch (learning profile)
            $sketchService = new \SketchService();
            $userSketch = null;
            try {
                $sketch = $sketchService->getOrCreateSketch($userId);
                $userSketch = [
                    'areas' => $sketch['areas'] ?? [],
                    'patterns' => $sketch['patterns'] ?? null,
                    'active_objectives' => $sketch['activeObjectives'] ?? [],
                ];
            } catch (\Exception $e) {
                if (function_exists('flog')) {
                    flog(LEVEL_WARNING, "Failed to load user Sketch: " . $e->getMessage(), 'journey2');
                }
            }

            // Call the combined Adlerian pre-read endpoint
            // This runs both phases sequentially:
            // 1. Inspectional (Sonnet) - structural analysis
            // 2. Analytical (Opus) - section-by-section with Lattice evolution
            $adlerianResult = $this->dspyClient->adlerianPreRead([
                'session_id' => $sessionId,
                'chapter_id' => (string)$session['chapter_id'],
                'chapter_title' => $chapterTitle,
                'chapter_text' => $chapterText,
                'book_context' => $bookContext,
                'user_lattice' => $this->formatLatticeForDSPy($userLattice),
                'user_objective' => $userObjective,
                'user_sketch' => $userSketch,
            ]);

            // Extract results
            $inspectionalOutput = $adlerianResult['inspectional'] ?? null;
            $analyticalOutput = $adlerianResult['analytical'] ?? null;

            // Build ChapterPreRead-compatible output from analytical results
            // This maintains backward compatibility with existing code
            $chapterPreRead = null;
            if ($analyticalOutput) {
                $chapterPreRead = [
                    'chapter_id' => $analyticalOutput['chapter_id'],
                    'key_concepts' => $analyticalOutput['key_concepts'] ?? [],
                    'main_arguments' => $analyticalOutput['main_arguments'] ?? [],
                    'examples' => $analyticalOutput['examples'] ?? [],
                    'estimated_read_time_minutes' => $analyticalOutput['estimated_read_time_minutes'] ?? 10,
                    'difficulty_level' => $analyticalOutput['difficulty_level'] ?? 'intermediate',
                    'prerequisite_concepts' => $analyticalOutput['prerequisite_concepts'] ?? [],
                    'run_id' => $analyticalOutput['run_id'] ?? '',
                    'latency_ms' => $adlerianResult['total_latency_ms'] ?? 0,
                    'model' => $analyticalOutput['model'] ?? '',
                ];
            }

            // Save all results
            $this->updateSession($sessionId, [
                'inspectional_read' => json_encode($inspectionalOutput),
                'analytical_read' => json_encode($analyticalOutput),
                'lattice_evolution' => json_encode($analyticalOutput['lattice_evolution_trace'] ?? []),
                'chapter_preread' => json_encode($chapterPreRead), // Backward compatible
                'preread_phase' => self::PREREAD_COMPLETE,
            ]);

            // Now run Target Delta with the evolved Lattice
            $evolvedLattice = $analyticalOutput['final_lattice'] ?? $userLattice;
            $targetDelta = $this->dspyClient->targetDelta([
                'session_id' => $sessionId,
                'chapter_id' => (string)$session['chapter_id'],
                'chapter_preread' => $chapterPreRead,
                'user_lattice' => $this->formatLatticeForDSPy($evolvedLattice),
                'user_objective' => $userObjective,
            ]);

            // Save target delta
            $this->updateSession($sessionId, [
                'target_delta' => json_encode($targetDelta),
            ]);

            // Write shadow targets to Neo4j
            $targetConcepts = $targetDelta['target_concepts'] ?? [];
            if (!empty($targetConcepts)) {
                $shadowTargets = [];
                foreach ($targetConcepts as $concept) {
                    $deltas = $concept['expected_property_deltas'] ?? [];
                    $shadowTargets[] = [
                        'canonical_name' => $concept['name'],
                        'display_name' => $concept['name'],
                        'node_type' => 'concept',
                        'confidence_alpha' => max(1.0, 1.0 + ($deltas['confidence_alpha'] ?? 0)),
                        'confidence_beta' => max(1.0, 1.0 + ($deltas['confidence_beta'] ?? 0)),
                        'prior_strength' => max(0.0, min(1.0, $deltas['prior_strength'] ?? 0.0)),
                        'evidence_weight' => max(0.0, min(1.0, $deltas['evidence_weight'] ?? 0.0)),
                        'generativity' => max(0.0, min(1.0, $deltas['generativity'] ?? 0.0)),
                    ];
                }

                try {
                    $latticeClient = new LatticeClient();
                    $latticeClient->createShadowGraph(
                        (string)$session['user_id'],
                        $sessionId,
                        (string)$session['chapter_id'],
                        $shadowTargets
                    );
                } catch (\Exception $e) {
                    // Log but don't fail the session — shadow graph is non-critical
                    if (function_exists('flog')) {
                        flog(LEVEL_WARNING, "Shadow graph creation failed: " . $e->getMessage(), 'api');
                    }
                }
            }

            // Update status to ready
            $this->updateSessionStatus($sessionId, self::STATUS_READY);

            return [
                'status' => self::STATUS_READY,
                'preread_phase' => self::PREREAD_COMPLETE,
                'inspectional' => $inspectionalOutput,
                'analytical' => $analyticalOutput,
                'chapter_preread' => $chapterPreRead, // Backward compatible
                'target_delta' => $targetDelta,
            ];

        } catch (\Exception $e) {
            // Mark session as failed
            $this->updateSession($sessionId, [
                'status' => self::STATUS_FAILED,
                'preread_phase' => self::PREREAD_FAILED,
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Update the Adlerian pre-read phase
     */
    private function updatePrereadPhase(string $sessionId, string $phase): void {
        $stmt = $this->pdo->prepare("
            UPDATE journey2_sessions
            SET preread_phase = :phase, updated_at = NOW()
            WHERE id = :id
        ");
        $stmt->execute(['id' => $sessionId, 'phase' => $phase]);
    }

    /**
     * Update section progress for UI polling
     *
     * @param string $sessionId Session ID
     * @param int $total Total sections
     * @param int $completed Sections completed
     */
    private function updateSectionProgress(string $sessionId, int $total, int $completed): void {
        // Use GREATEST to prevent concurrent pipelines from decrementing progress
        $stmt = $this->pdo->prepare("
            UPDATE journey2_sessions
            SET sections_total = :total,
                sections_completed = GREATEST(COALESCE(sections_completed, 0), :completed),
                updated_at = NOW()
            WHERE id = :id
        ");
        $stmt->execute(['id' => $sessionId, 'total' => $total, 'completed' => $completed]);

        if (function_exists('flog')) {
            flog(LEVEL_INFO, "Journey2 section progress: {$completed}/{$total} for session {$sessionId}", 'journey2');
        }
    }

    /**
     * Split chapter text into sections based on inspectional output
     *
     * Uses start_markers from inspectional read to find section boundaries.
     * If exact markers aren't found, falls back to dividing text evenly.
     *
     * @param string $chapterText Full chapter text
     * @param array $structure Chapter structure from inspectional read
     * @return array Array of sections with section_number, section_title, section_text
     */
    private function splitChapterIntoSections(string $chapterText, array $structure): array {
        $sections = [];
        $structuredSections = $structure['sections'] ?? [];

        if (empty($structuredSections)) {
            // Fallback: treat entire chapter as one section
            return [[
                'section_number' => 1,
                'section_title' => 'Full Chapter',
                'section_text' => $chapterText,
            ]];
        }

        // Try to find section boundaries using start_markers
        $positions = [];
        foreach ($structuredSections as $section) {
            $marker = $section['start_marker'] ?? '';
            $pos = mb_strpos($chapterText, $marker);
            $positions[] = [
                'section_number' => $section['section_number'],
                'section_title' => $section['title'] ?? "Section " . $section['section_number'],
                'position' => $pos !== false ? $pos : -1,
            ];
        }

        // Sort by position
        usort($positions, fn($a, $b) => $a['position'] - $b['position']);

        // Build sections
        for ($i = 0; $i < count($positions); $i++) {
            $current = $positions[$i];
            $start = max(0, $current['position']);
            $end = isset($positions[$i + 1]) && $positions[$i + 1]['position'] > 0
                ? $positions[$i + 1]['position']
                : mb_strlen($chapterText);

            $text = mb_substr($chapterText, $start, $end - $start);
            if (mb_strlen(trim($text)) > 0) {
                $sections[] = [
                    'section_number' => $current['section_number'],
                    'section_title' => $current['section_title'],
                    'section_text' => $text,
                ];
            }
        }

        // Fallback if splitting failed
        if (empty($sections)) {
            return [[
                'section_number' => 1,
                'section_title' => 'Full Chapter',
                'section_text' => $chapterText,
            ]];
        }

        return $sections;
    }

    /**
     * Prepare session with Adlerian two-phase pre-read WITH per-section progress updates.
     *
     * This version processes analytical read sections one at a time,
     * updating the database after each section so the frontend can poll
     * for progress (e.g., "Processing section 3 of 7...").
     *
     * @param string $sessionId Session ID
     * @param string $chapterText Full chapter text
     * @param string $chapterTitle Chapter title
     * @param string|null $bookContext Optional book context
     * @return array Session data with all pre-read results
     */
    public function prepareSessionAdlerianWithProgress(
        string $sessionId,
        string $chapterText,
        string $chapterTitle,
        ?string $bookContext = null
    ): array {
        // Get session
        $session = $this->getSession($sessionId);
        if (!$session) {
            throw new \Exception("Session not found: $sessionId", 404);
        }

        // Guard: Don't re-run pre-read if already complete
        if ($session['preread_phase'] === self::PREREAD_COMPLETE) {
            return [
                'status' => $session['status'],
                'preread_phase' => self::PREREAD_COMPLETE,
                'sections_total' => (int)($session['sections_total'] ?? 0),
                'sections_completed' => (int)($session['sections_total'] ?? 0),
                'chapter_preread' => json_decode($session['chapter_preread'], true),
                'target_delta' => json_decode($session['target_delta'], true),
            ];
        }

        // Guard: Don't start if already running (prevents duplicate concurrent calls)
        if (in_array($session['preread_phase'], [
            self::PREREAD_INSPECTIONAL_RUNNING,
            self::PREREAD_ANALYTICAL_RUNNING,
        ])) {
            $updatedAt = strtotime(($session['updated_at'] ?? $session['created_at']) . ' UTC');
            if ($updatedAt === false) {
                $updatedAt = time();
            }
            if ((time() - $updatedAt) < 600) {
                // Still running within timeout window, return current progress
                return [
                    'status' => $session['status'],
                    'preread_phase' => $session['preread_phase'],
                    'sections_total' => (int)($session['sections_total'] ?? 0),
                    'sections_completed' => (int)($session['sections_completed'] ?? 0),
                    'message' => 'Pre-read already in progress',
                ];
            }
            // Stuck for >10 min, reset state and allow re-run
            $this->updateSession($sessionId, [
                'preread_phase' => self::PREREAD_NOT_STARTED,
                'status' => self::STATUS_INITIALIZING,
            ]);
        }

        // Update status to preparing
        $this->updateSessionStatus($sessionId, self::STATUS_PREPARING);
        $this->updatePrereadPhase($sessionId, self::PREREAD_INSPECTIONAL_RUNNING);

        try {
            // Load user context
            $userId = (int)$session['user_id'];
            $userLattice = json_decode($session['user_lattice_snapshot'], true) ?? [];
            $userObjective = $session['user_objective'];

            // Load user's Sketch
            $sketchService = new \SketchService();
            $userSketch = null;
            try {
                $sketch = $sketchService->getOrCreateSketch($userId);
                $userSketch = [
                    'areas' => $sketch['areas'] ?? [],
                    'patterns' => $sketch['patterns'] ?? null,
                    'active_objectives' => $sketch['activeObjectives'] ?? [],
                ];
            } catch (\Exception $e) {
                if (function_exists('flog')) {
                    flog(LEVEL_WARNING, "Failed to load user Sketch: " . $e->getMessage(), 'journey2');
                }
            }

            // ===== PHASE 1: Inspectional Read =====
            $inspectionalOutput = $this->dspyClient->inspectionalRead([
                'chapter_id' => (string)$session['chapter_id'],
                'chapter_title' => $chapterTitle,
                'chapter_text' => $chapterText,
                'book_context' => $bookContext,
            ]);

            // Save inspectional results and update phase
            $this->updateSession($sessionId, [
                'inspectional_read' => json_encode($inspectionalOutput),
                'preread_phase' => self::PREREAD_INSPECTIONAL_COMPLETE,
            ]);

            // Split chapter into sections based on inspectional output
            $chapterStructure = $inspectionalOutput['chapter_structure'] ?? [];
            $sections = $this->splitChapterIntoSections($chapterText, $chapterStructure);
            $totalSections = count($sections);

            // Update progress tracking
            $this->updateSectionProgress($sessionId, $totalSections, 0);
            $this->updatePrereadPhase($sessionId, self::PREREAD_ANALYTICAL_RUNNING);

            // ===== PHASE 2: Analytical Read (section by section) =====
            $sectionOutputs = [];
            $latticeEvolutionTrace = [];
            $currentLattice = $this->formatLatticeForDSPy($userLattice);
            $allConcepts = [];
            $allArguments = [];

            foreach ($sections as $sectionData) {
                // Process one section
                $sectionOutput = $this->dspyClient->analyticalReadSection([
                    'session_id' => $sessionId,
                    'chapter_id' => (string)$session['chapter_id'],
                    'inspectional_output' => $inspectionalOutput,
                    'section' => $sectionData,
                    'current_lattice' => $currentLattice,
                    'user_objective' => $userObjective,
                    'user_sketch' => $userSketch,
                ]);

                // Collect results
                $sectionOutputs[] = $sectionOutput;
                $latticeEvolutionTrace[] = $sectionOutput['lattice_evolution'] ?? [];

                // Collect concepts and arguments for aggregation
                if (!empty($sectionOutput['concepts_found'])) {
                    $allConcepts = array_merge($allConcepts, $sectionOutput['concepts_found']);
                }
                if (!empty($sectionOutput['arguments_found'])) {
                    $allArguments = array_merge($allArguments, $sectionOutput['arguments_found']);
                }

                // Update Lattice for next section (Bayesian evolution)
                $evolution = $sectionOutput['lattice_evolution'] ?? [];
                if (!empty($evolution['evolved_lattice'])) {
                    $currentLattice = $evolution['evolved_lattice'];
                }

                // Update progress in database for UI polling
                $completedSections = $sectionData['section_number'];
                $this->updateSectionProgress($sessionId, $totalSections, $completedSections);

                // Log progress
                if (function_exists('flog')) {
                    flog(LEVEL_INFO, "Completed analytical read section {$completedSections}/{$totalSections}", 'journey2');
                }
            }

            // Build aggregated analytical output (compatible with existing code)
            $analyticalOutput = [
                'chapter_id' => (string)$session['chapter_id'],
                'section_outputs' => $sectionOutputs,
                'final_lattice' => $currentLattice,
                'key_concepts' => $allConcepts,
                'main_arguments' => $allArguments,
                'examples' => [],
                'lattice_evolution_trace' => $latticeEvolutionTrace,
                'estimated_read_time_minutes' => 10,
                'difficulty_level' => 'intermediate',
                'prerequisite_concepts' => [],
                'total_latency_ms' => array_sum(array_map(fn($o) => $o['latency_ms'] ?? 0, $sectionOutputs)),
                'model' => $sectionOutputs[0]['model'] ?? '',
                'run_id' => 'analytical-' . uniqid(),
            ];

            // Build ChapterPreRead-compatible output
            $chapterPreRead = [
                'chapter_id' => $analyticalOutput['chapter_id'],
                'key_concepts' => $analyticalOutput['key_concepts'],
                'main_arguments' => $analyticalOutput['main_arguments'],
                'examples' => $analyticalOutput['examples'],
                'estimated_read_time_minutes' => $analyticalOutput['estimated_read_time_minutes'],
                'difficulty_level' => $analyticalOutput['difficulty_level'],
                'prerequisite_concepts' => $analyticalOutput['prerequisite_concepts'],
                'run_id' => $analyticalOutput['run_id'],
                'latency_ms' => $analyticalOutput['total_latency_ms'],
                'model' => $analyticalOutput['model'],
            ];

            // Save all results
            $this->updateSession($sessionId, [
                'analytical_read' => json_encode($analyticalOutput),
                'lattice_evolution' => json_encode($latticeEvolutionTrace),
                'chapter_preread' => json_encode($chapterPreRead),
                'preread_phase' => self::PREREAD_COMPLETE,
                'sections_completed' => $totalSections,
            ]);

            // Run Target Delta with the evolved Lattice
            $targetDelta = $this->dspyClient->targetDelta([
                'session_id' => $sessionId,
                'chapter_id' => (string)$session['chapter_id'],
                'chapter_preread' => $chapterPreRead,
                'user_lattice' => $currentLattice,
                'user_objective' => $userObjective,
            ]);

            // Save target delta
            $this->updateSession($sessionId, [
                'target_delta' => json_encode($targetDelta),
            ]);

            // Shadow graph nodes are created by the Python pipeline's Stage 6 PERSIST
            // during each section's processing (pyri_target label in shadow mode).
            // Target Delta analysis is stored in MySQL (above) and can be computed
            // on-the-fly by querying pyri_target vs user_lattice nodes.

            // Update status to ready
            $this->updateSessionStatus($sessionId, self::STATUS_READY);

            return [
                'status' => self::STATUS_READY,
                'preread_phase' => self::PREREAD_COMPLETE,
                'sections_total' => $totalSections,
                'sections_completed' => $totalSections,
                'inspectional' => $inspectionalOutput,
                'analytical' => $analyticalOutput,
                'chapter_preread' => $chapterPreRead,
                'target_delta' => $targetDelta,
            ];

        } catch (\Exception $e) {
            // Mark session as failed
            $this->updateSession($sessionId, [
                'status' => self::STATUS_FAILED,
                'preread_phase' => self::PREREAD_FAILED,
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Format Lattice nodes for DSPy service
     * Converts to the expected LatticeNode schema format
     */
    private function formatLatticeForDSPy(array $lattice): array {
        if (empty($lattice)) {
            return [];
        }

        $formatted = [];
        foreach ($lattice as $node) {
            $formatted[] = [
                'id' => $node['id'] ?? '',
                'name' => $node['name'] ?? '',
                'sensitivity' => (float)($node['sensitivity'] ?? 0.5),
                'bandwidth' => (float)($node['bandwidth'] ?? 0.5),
                'precision' => (float)($node['precision'] ?? 0.5),
                'last_updated' => $node['last_updated'] ?? date('c'),
            ];
        }
        return $formatted;
    }

    /**
     * Record failed Lattice writes to the deadletter table for later retry.
     */
    private function recordLatticeWriteFailures(
        string $sessionId,
        string $userId,
        array $failures,
        array $sectionOutputs,
        array $sections
    ): void {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO journey2_lattice_write_failures
                (session_id, user_id, canonical_name, operation, payload, error_message, status)
                VALUES (?, ?, ?, 'update', ?, ?, 'pending')
            ");

            foreach ($failures as $failure) {
                $sectionIdx = $failure['section'] - 1;
                $evolution = $sectionOutputs[$sectionIdx]['lattice_evolution'] ?? [];
                $updates = $evolution['updates'] ?? $evolution['evolved_nodes'] ?? [];

                foreach ($updates as $update) {
                    $canonicalName = $update['canonical_name'] ?? $update['name'] ?? 'unknown';
                    $stmt->execute([
                        $sessionId,
                        $userId,
                        $canonicalName,
                        json_encode($update),
                        $failure['error'],
                    ]);
                }
            }
        } catch (\Exception $e) {
            if (function_exists('flog')) {
                flog(LEVEL_ERROR, "Failed to record lattice write failures: " . $e->getMessage(), 'journey2');
            }
        }
    }

    /**
     * Get session status and context
     *
     * @param string $sessionId Session ID
     * @return array|null Session data or null if not found
     */
    public function getSessionStatus(string $sessionId): ?array {
        $session = $this->getSession($sessionId);
        if (!$session) {
            return null;
        }

        // Auto-recover stuck sessions (>30 minutes in *_running state)
        // Pipeline takes ~18 min (7 sections × ~2.5 min). 30 min gives safe margin.
        if (isset($session['preread_phase']) && in_array($session['preread_phase'], [
            self::PREREAD_INSPECTIONAL_RUNNING,
            self::PREREAD_ANALYTICAL_RUNNING,
        ])) {
            $updatedAtStr = $session['updated_at'] ?? $session['created_at'];
            $updatedAt = strtotime($updatedAtStr . ' UTC');
            if ($updatedAt === false) {
                $updatedAt = time(); // Treat missing timestamp as "just now" — don't trigger recovery
            }
            if ((time() - $updatedAt) > 1800) {
                if (!empty($session['chapter_preread'])) {
                    // Data was saved (PHP finished after HTTP timeout) - mark as complete
                    $this->updateSession($session['id'], [
                        'preread_phase' => self::PREREAD_COMPLETE,
                        'status' => self::STATUS_READY,
                    ]);
                    $session['preread_phase'] = self::PREREAD_COMPLETE;
                    $session['status'] = self::STATUS_READY;
                } else {
                    // Truly failed - mark as failed for retry
                    $this->updateSession($session['id'], [
                        'preread_phase' => self::PREREAD_FAILED,
                        'status' => self::STATUS_FAILED,
                        'error_message' => 'Pre-read timed out after 30 minutes',
                    ]);
                    $session['preread_phase'] = self::PREREAD_FAILED;
                    $session['status'] = self::STATUS_FAILED;
                    $session['error_message'] = 'Pre-read timed out after 30 minutes';
                }
            }
        }

        $result = [
            'session_id' => $session['id'],
            'status' => $session['status'],
            'book_id' => $session['book_id'],
            'chapter_id' => $session['chapter_id'],
            'created_at' => $session['created_at'],
        ];

        // Include Adlerian pre-read progress for UI polling
        if (isset($session['preread_phase'])) {
            $result['preread_phase'] = $session['preread_phase'];
        }
        if (isset($session['sections_total'])) {
            $result['sections_total'] = (int)$session['sections_total'];
        }
        if (isset($session['sections_completed'])) {
            $result['sections_completed'] = (int)$session['sections_completed'];
        }

        // Include prepared data if ready
        if ($session['status'] === self::STATUS_READY || $session['status'] === self::STATUS_ACTIVE) {
            if ($session['chapter_preread']) {
                $result['chapter_preread'] = json_decode($session['chapter_preread'], true);
            }
            if ($session['target_delta']) {
                $result['target_delta'] = json_decode($session['target_delta'], true);
            }
            // Include Adlerian phase details when available
            if (!empty($session['inspectional_read'])) {
                $inspectional = json_decode($session['inspectional_read'], true);
                $result['inspectional_summary'] = [
                    'classification' => $inspectional['classification'] ?? null,
                    'main_thesis' => $inspectional['main_thesis'] ?? null,
                    'chapter_structure' => $inspectional['chapter_structure'] ?? null,
                    'problem_statement' => $inspectional['problem_statement'] ?? null,
                ];
            }
            if (!empty($session['lattice_evolution'])) {
                $result['lattice_evolution'] = json_decode($session['lattice_evolution'], true);
            }
        }

        // Include error if failed
        if ($session['status'] === self::STATUS_FAILED && $session['error_message']) {
            $result['error'] = $session['error_message'];
        }

        return $result;
    }

    /**
     * Mark session as active (user started reading)
     *
     * @param string $sessionId Session ID
     * @return bool Success
     */
    public function activateSession(string $sessionId): bool {
        $session = $this->getSession($sessionId);
        if (!$session || $session['status'] !== self::STATUS_READY) {
            return false;
        }

        $this->updateSessionStatus($sessionId, self::STATUS_ACTIVE);
        return true;
    }

    /**
     * End session (AFTER flow entry point)
     *
     * Generates summary and finalizes session.
     *
     * @param string $sessionId Session ID
     * @param array $transcript Conversation transcript
     * @param array $latticeAfter Updated Lattice after session
     * @param int $durationMinutes Session duration
     * @return array{summary: array, status: string}
     */
    public function endSession(
        string $sessionId,
        array $transcript,
        array $latticeAfter,
        int $durationMinutes
    ): array {
        $session = $this->getSession($sessionId);
        if (!$session) {
            throw new \Exception("Session not found: $sessionId", 404);
        }

        $this->updateSessionStatus($sessionId, self::STATUS_ENDING);

        // Mark session as COMPLETED immediately (before summary attempt)
        $this->updateSession($sessionId, [
            'status' => self::STATUS_COMPLETED,
            'lattice_after_snapshot' => json_encode($latticeAfter),
            'transcript' => json_encode($transcript),
            'duration_minutes' => $durationMinutes,
            'ended_at' => date('Y-m-d H:i:s'),
        ]);

        // Attempt summary generation (non-fatal)
        $summary = null;
        try {
            $latticeBefore = json_decode($session['user_lattice_snapshot'], true) ?? [];
            $targetDelta = json_decode($session['target_delta'], true);

            $summary = $this->dspyClient->generateSummary([
                'session_id' => $sessionId,
                'transcript' => $transcript,
                'target_delta' => $targetDelta,
                'lattice_before' => $latticeBefore,
                'lattice_after' => $latticeAfter,
                'session_duration_minutes' => $durationMinutes,
            ]);

            // Update with summary if successful
            $this->updateSession($sessionId, [
                'summary' => json_encode($summary),
            ]);
        } catch (\Exception $e) {
            flog(LEVEL_WARNING, "Summary generation failed for session {$sessionId}: " . $e->getMessage(), 'api');
            // Session stays COMPLETED — summary is optional
        }

        return [
            'summary' => $summary,
            'status' => self::STATUS_COMPLETED,
        ];
    }

    /**
     * Get active session for user/book/chapter combination
     */
    private function getActiveSession(int $userId, int $bookId, int $chapterId): ?array {
        $stmt = $this->pdo->prepare("
            SELECT * FROM journey2_sessions
            WHERE user_id = :user_id
              AND book_id = :book_id
              AND chapter_id = :chapter_id
              AND status IN (:status1, :status2, :status3, :status4)
            ORDER BY created_at DESC
            LIMIT 1
        ");

        $stmt->execute([
            'user_id' => $userId,
            'book_id' => $bookId,
            'chapter_id' => $chapterId,
            'status1' => self::STATUS_INITIALIZING,
            'status2' => self::STATUS_PREPARING,
            'status3' => self::STATUS_READY,
            'status4' => self::STATUS_ACTIVE,
        ]);

        return $stmt->fetch() ?: null;
    }

    /**
     * Get session by ID
     */
    private function getSession(string $sessionId): ?array {
        $stmt = $this->pdo->prepare("SELECT * FROM journey2_sessions WHERE id = :id");
        $stmt->execute(['id' => $sessionId]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Update session status
     */
    private function updateSessionStatus(string $sessionId, string $status): void {
        $stmt = $this->pdo->prepare("
            UPDATE journey2_sessions
            SET status = :status, updated_at = NOW()
            WHERE id = :id
        ");
        $stmt->execute(['id' => $sessionId, 'status' => $status]);
    }

    /**
     * Update session with arbitrary fields
     */
    private function updateSession(string $sessionId, array $fields): void {
        $fields['updated_at'] = date('Y-m-d H:i:s');

        $setClauses = [];
        $params = ['id' => $sessionId];

        foreach ($fields as $key => $value) {
            $setClauses[] = "$key = :$key";
            $params[$key] = $value;
        }

        $sql = "UPDATE journey2_sessions SET " . implode(', ', $setClauses) . " WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
    }

    /**
     * Generate unique session ID
     */
    private function generateSessionId(): string {
        return sprintf(
            'j2-%s-%s',
            date('Ymd'),
            bin2hex(random_bytes(8))
        );
    }
}
