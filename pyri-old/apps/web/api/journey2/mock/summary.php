<?php
/**
 * Journey 2 Mock Summary API
 *
 * Returns mock session summaries for the SessionSummaryModal component.
 * This is a Phase 1B mock - real implementation in Phase 2 will call DSPy service.
 *
 * @see PYR-29 SessionSummaryModal
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// Parse request body
$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON']);
    exit;
}

// Extract request data
$sessionId = $input['sessionId'] ?? 'mock-session';
$chapterId = $input['chapterId'] ?? '1';
$sessionDurationMinutes = $input['sessionDurationMinutes'] ?? 10;
$conversationHistory = $input['conversationHistory'] ?? [];
$highlightsWithResponses = $input['highlightsWithResponses'] ?? [];

// Calculate mock stats
$highlightsCount = count($highlightsWithResponses);
$questionsCount = count(array_filter($conversationHistory, function($turn) {
    return ($turn['role'] ?? '') === 'user';
}));

// Build mock summary
$response = [
    'summary' => [
        'keyTakeaways' => [
            'Explored core concepts from the chapter',
            'Made connections between ideas',
            'Developed deeper understanding through questioning',
        ],
        'questionsRaised' => [
            'How do these concepts apply in practice?',
            'What are the implications for related topics?',
        ],
        'conceptsExplored' => [
            'Main argument of the chapter',
            'Supporting evidence and examples',
            'Connections to prior knowledge',
        ],
        'connectionsFormed' => [
            'Linked new concepts to existing knowledge',
            'Identified patterns across ideas',
        ],
    ],
    'progress' => [
        'targetConceptsCovered' => rand(60, 90),
        'targetConnectionsMade' => rand(40, 80),
        'overallEngagement' => 'Good',
    ],
    'recommendations' => [
        'reviewConcepts' => [
            'Consider revisiting the main argument',
            'Explore related chapters for deeper context',
        ],
        'nextSteps' => [
            'Continue to the next section',
            'Review your highlights before moving on',
            'Consider journaling about your key insights',
        ],
    ],
    'stats' => [
        'highlightsCount' => $highlightsCount,
        'questionsCount' => $questionsCount,
        'sessionDurationMinutes' => $sessionDurationMinutes,
    ],
    'runId' => 'mock-summary-' . uniqid(),
    'latencyMs' => rand(100, 500),
    'model' => 'mock-gpt-4',
];

// Add slight delay to simulate real API
usleep(rand(200000, 500000)); // 200-500ms

echo json_encode($response);
