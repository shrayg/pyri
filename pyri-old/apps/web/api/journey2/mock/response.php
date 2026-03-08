<?php
/**
 * Journey 2 Mock Response API
 *
 * Returns mock Pyri responses for the AskPyriTab component.
 * This is a Phase 1B mock - real implementation in Phase 2 will call DSPy service.
 *
 * @see PYR-27 AskPyriTab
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
$triggerType = $input['triggerType'] ?? 'question';
$userInput = $input['userInput'] ?? '';
$chapterId = $input['chapterId'] ?? '1';
$sessionId = $input['sessionId'] ?? 'mock-session';

// Mock response templates based on trigger type
$responses = [
    'question' => [
        "That's a thoughtful question. What aspects of this concept are you most curious about?",
        "Interesting! Before I share my thoughts, what connections do you see to what you've read so far?",
        "Great question. Let's unpack this together - what's your initial intuition?",
        "I appreciate that question. What made you think of it at this point in your reading?",
    ],
    'highlight' => [
        "I see you've highlighted this passage. What stood out to you about it?",
        "That's a significant section. How does it connect to the main argument?",
        "Good eye on that highlight. What questions does it raise for you?",
        "Interesting choice to highlight. Does this challenge or confirm your prior understanding?",
    ],
    'comment' => [
        "Thanks for sharing that thought. Can you elaborate on what led you to that insight?",
        "That's an interesting observation. How might it apply to other contexts?",
        "I appreciate your comment. What evidence from the text supports that view?",
        "Good reflection. How does this connect to your personal experience?",
    ],
    'pyri_initiated' => [
        "I noticed you've been reading for a while. What's resonating with you so far?",
        "You've covered some important ground. Any concepts you'd like to explore deeper?",
        "Taking a moment to check in - how are you finding this section?",
    ],
];

// Select a random response based on trigger type
$responseSet = $responses[$triggerType] ?? $responses['question'];
$responseText = $responseSet[array_rand($responseSet)];

// Determine intervention type based on trigger
$interventionTypes = [
    'question' => 'probe',
    'highlight' => 'acknowledge',
    'comment' => 'crystallize_hunch',
    'pyri_initiated' => 'preview_question',
];
$interventionType = $interventionTypes[$triggerType] ?? 'probe';

// Build response
$response = [
    'response' => $responseText,
    'interventionType' => $interventionType,
    'latticeUpdates' => [],
    'followUpQuestion' => null,
    'runId' => 'mock-' . uniqid(),
    'latencyMs' => rand(50, 200),
    'model' => 'mock-gpt-4',
];

// Add slight delay to simulate real API
usleep(rand(100000, 300000)); // 100-300ms

echo json_encode($response);
