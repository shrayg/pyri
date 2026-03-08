<?php
/**
 * DSPy Microservice Client
 *
 * HTTP client for communicating with the DSPy microservice.
 * Handles all LLM-related operations for Journey 2.
 *
 * @see PYR-31 BEFORE Flow Orchestration
 */

namespace Pyri\Journey2;

class DSPyClient {
    private string $baseUrl;
    private int $timeout;

    /**
     * @param string $baseUrl DSPy service URL (default from DSPY_SERVICE_URL constant)
     * @param int $timeout Request timeout in seconds (default: 30)
     */
    public function __construct(string $baseUrl = null, int $timeout = 30) {
        // Use provided URL, then environment variable, then constant, then fallback
        $this->baseUrl = $baseUrl
            ?? getenv('DSPY_SERVICE_URL')
            ?: (defined('DSPY_SERVICE_URL') ? DSPY_SERVICE_URL : 'http://ai-2026-claude:8001');
        $this->timeout = $timeout;
    }

    /**
     * Health check for DSPy service
     *
     * @return array{status: string, version: string, mlflow_connected: bool, redis_connected: bool}
     * @throws \Exception If service is unavailable
     */
    public function healthCheck(): array {
        return $this->request('GET', '/health');
    }

    /**
     * Generate Pyri response for a trigger
     *
     * @param array $request ResponseRequest data
     * @return array ResponseOutput data
     */
    public function generateResponse(array $request): array {
        return $this->request('POST', '/dspy/response', $request, 10);
    }

    /**
     * Pre-read chapter to extract concepts
     *
     * @param array $request ChapterPreReadRequest data
     * @return array ChapterPreReadOutput data
     */
    public function chapterPreRead(array $request): array {
        return $this->request('POST', '/dspy/chapter-preread', $request, 60);
    }

    /**
     * Construct personalized learning targets
     *
     * @param array $request TargetDeltaRequest data
     * @return array TargetDeltaOutput data
     */
    public function targetDelta(array $request): array {
        // Increased timeout: target delta with evolved Lattice can take 60+ seconds
        return $this->request('POST', '/dspy/target-delta', $request, 120);
    }

    /**
     * Generate session summary
     *
     * @param array $request SummaryRequest data
     * @return array SummaryOutput data
     */
    public function generateSummary(array $request): array {
        return $this->request('POST', '/dspy/summary', $request, 30);
    }

    /**
     * Update user's Lattice based on interaction
     *
     * @param array $request LatticeUpdateRequest data
     * @return array LatticeUpdateOutput data
     */
    public function updateLattice(array $request): array {
        return $this->request('POST', '/dspy/lattice-update', $request, 10);
    }

    /**
     * Bayesian update of Lattice based on trigger
     *
     * Processes a user trigger (highlight, question, etc.) and:
     * 1. Queries relevant prior knowledge from Lattice
     * 2. Uses LLM to judge appropriate property updates
     * 3. Applies changes to Neo4j graph
     * 4. Checks shadow target achievement
     *
     * @param array $request BayesianUpdateRequest data:
     *   - user_id: (string) Required
     *   - session_id: (string) Required
     *   - trigger: (array) {type, content, chapter_context, location}
     *   - current_lattice: (array) Optional - will be fetched if empty
     *   - shadow_nodes: (array) Optional - shadow targets to check
     * @return array{applied_changes: array, shadow_updates: array, event_id: string}
     */
    public function bayesianUpdate(array $request): array {
        // 120 second timeout: pipeline runs 5 LLM stages (EXTRACT → RESOLVE → EVALUATE → MERGE → PERSIST)
        return $this->request('POST', '/dspy/bayesian-update', $request, 120);
    }

    // =========================================================================
    // ADLERIAN TWO-PHASE PRE-READ (Mortimer Adler's "How to Read a Book")
    // =========================================================================

    /**
     * Phase 1: Inspectional Reading (Adler's Rules 1-4)
     *
     * Fast structural analysis to classify chapter, identify thesis,
     * divide into 5-10 sections, and define the problem.
     * Uses Claude Sonnet 4.5 for speed.
     *
     * @param array $request InspectionalReadRequest data:
     *   - chapter_id: string
     *   - chapter_title: string
     *   - chapter_text: string
     *   - book_context: ?string
     * @return array InspectionalReadOutput data
     */
    public function inspectionalRead(array $request): array {
        // Sonnet inspectional read can take 60-90s for large chapters
        return $this->request('POST', '/dspy/inspectional-read', $request, 120);
    }

    /**
     * Phase 2: Analytical Reading (Adler's Rules 5-8)
     *
     * SEQUENTIAL section-by-section analysis with evolving Lattice.
     * Each section builds on understanding from prior sections.
     * Uses Claude Opus 4.5 for deep reasoning.
     *
     * @param array $request AnalyticalReadRequest data:
     *   - session_id: string
     *   - chapter_id: string
     *   - inspectional_output: InspectionalReadOutput
     *   - sections: array of {section_number, section_text, section_title}
     *   - user_lattice: array of LatticeNode
     *   - user_objective: ?string
     *   - user_sketch: ?UserSketch
     * @return array AnalyticalReadOutput data
     */
    public function analyticalRead(array $request): array {
        // Very long timeout: Opus calls are sequential, one per section
        // With 5-10 sections at ~30s each = 2.5-5 minutes
        return $this->request('POST', '/dspy/analytical-read', $request, 300);
    }

    /**
     * Combined Adlerian Pre-Read (both phases)
     *
     * Runs the full two-phase methodology:
     * 1. Inspectional (Sonnet): structural analysis
     * 2. Analytical (Opus): section-by-section with Lattice evolution
     *
     * This is the preferred entry point for complete chapter analysis.
     *
     * @param array $request AdlerianPreReadRequest data:
     *   - session_id: string
     *   - chapter_id: string
     *   - chapter_title: string
     *   - chapter_text: string
     *   - book_context: ?string
     *   - user_lattice: array of LatticeNode
     *   - user_objective: ?string
     *   - user_sketch: ?UserSketch
     * @return array AdlerianPreReadOutput data
     */
    public function adlerianPreRead(array $request): array {
        // Very long timeout for both phases
        return $this->request('POST', '/dspy/adlerian-preread', $request, 360);
    }

    /**
     * Chat with Pyri using the agentic chat agent.
     *
     * The chat agent:
     * 1. Routes the query to determine which tools are needed
     * 2. Executes tools (vector search, web search, lattice search)
     * 3. Synthesizes a response using tool results
     *
     * @param array $request ChatRequest data:
     *   - query: (string) User's message
     *   - user_id: (string) User ID
     *   - session_id: (string) Journey 2 session ID
     *   - book_id: (int) Current book ID
     *   - book_title: (string) Book title
     *   - book_author: (string) Book author
     *   - chapter_number: (?int) Current chapter number
     *   - chapter_title: (?string) Current chapter title
     *   - user_sketch: (?array) User's profile/sketch
     *   - objectives: (?array) User's reading objectives
     *   - conversation_history: (?array) Previous conversation turns
     * @return array ChatResponse data
     */
    public function chat(array $request): array {
        // Chat responses can take up to 30 seconds with tool execution
        return $this->request('POST', '/chat', $request, 30);
    }

    /**
     * Process a SINGLE section in the Analytical Read phase.
     *
     * This allows PHP to orchestrate section-by-section processing,
     * enabling per-section progress updates in the UI.
     *
     * @param array $request AnalyticalReadSingleSectionRequest data:
     *   - session_id: string
     *   - chapter_id: string
     *   - inspectional_output: InspectionalReadOutput
     *   - section: AnalyticalReadSectionInput
     *   - current_lattice: array of LatticeNode (evolved from prior sections)
     *   - user_objective: ?string
     *   - user_sketch: ?UserSketch
     * @return array AnalyticalReadSectionOutput with evolved_lattice
     */
    public function analyticalReadSection(array $request): array {
        // 6-stage pipeline: 5-6 LLM calls per section, ~30s each = up to 180s
        return $this->request('POST', '/dspy/analytical-read-section', $request, 300);
    }

    /**
     * Make HTTP request to DSPy service
     *
     * @param string $method HTTP method
     * @param string $endpoint API endpoint
     * @param array|null $data Request body
     * @param int|null $timeout Override default timeout
     * @return array Response data
     * @throws \Exception On request failure
     */
    private function request(string $method, string $endpoint, ?array $data = null, ?int $timeout = null): array {
        $url = rtrim($this->baseUrl, '/') . $endpoint;
        $timeout = $timeout ?? $this->timeout;

        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ]);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($data !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            }
        }

        $startTime = microtime(true);
        $response = curl_exec($ch);
        $latencyMs = (int)((microtime(true) - $startTime) * 1000);

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        // Log the request
        if (function_exists('flog')) {
            flog(LEVEL_INFO, sprintf(
                "[DSPyClient] %s %s status=%d latency=%dms",
                $method, $endpoint, $httpCode, $latencyMs
            ), 'api');
        }

        if ($error) {
            throw new \Exception("DSPy service connection failed: $error", 502);
        }

        if ($httpCode === 0) {
            throw new \Exception("DSPy service unavailable", 503);
        }

        $decoded = json_decode($response, true);

        if ($httpCode >= 400) {
            // Handle error message extraction - detail might be array (Pydantic validation errors)
            $errorMessage = 'Unknown error';
            if (isset($decoded['error']['message'])) {
                $errorMessage = $decoded['error']['message'];
            } elseif (isset($decoded['detail'])) {
                if (is_array($decoded['detail'])) {
                    // Pydantic validation error - extract first message
                    $firstError = $decoded['detail'][0] ?? [];
                    $errorMessage = $firstError['msg'] ?? json_encode($decoded['detail']);
                } else {
                    $errorMessage = $decoded['detail'];
                }
            }
            throw new \Exception("DSPy service error: $errorMessage", $httpCode);
        }

        return $decoded ?? [];
    }
}
