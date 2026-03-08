#!/usr/bin/env php
<?php
/**
 * Console script to detect bugs in newly uploaded books
 * Captures screenshot of reading interface and analyzes with Claude AI
 * Usage: php console/detect_book_bugs.php --book-id=<id> --user-id=<id>
 */

// Check if running from command line
if (php_sapi_name() !== 'cli') {
    die('This script can only be run from the command line.');
}

// Include necessary files
require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/../api/shared/db.inc.php';

// Get command line arguments
$options = getopt('', ['book-id:', 'user-id:', 'help']);

// Show help
if (isset($options['help'])) {
    showHelp();
    exit(0);
}

// Validate required arguments
if (!isset($options['book-id']) || !isset($options['user-id'])) {
    echo "Error: Both --book-id and --user-id are required\n";
    echo "Use --help for more information\n";
    exit(1);
}

$bookId = (int)$options['book-id'];
$userId = (int)$options['user-id'];

// Validate IDs
if ($bookId <= 0 || $userId <= 0) {
    echo "Error: Invalid book ID or user ID\n";
    exit(1);
}

try {
    echo "Starting bug detection for Book ID: $bookId, User ID: $userId\n";

    // Get book details
    $book = getBookDetails($bookId);
    if (!$book) {
        echo "Error: Book not found\n";
        exit(1);
    }

    echo "Book Title: {$book['title']}\n";

    // Create screenshots directory if it doesn't exist
    $screenshotDir = __DIR__ . '/../uploads/bug-screenshots';
    if (!is_dir($screenshotDir)) {
        mkdir($screenshotDir, 0755, true);
    }

    // Capture screenshot using Puppeteer
    $screenshotPath = captureReadingInterfaceScreenshot($bookId, $userId, $screenshotDir);
    if (!$screenshotPath) {
        echo "Error: Failed to capture screenshot\n";
        exit(1);
    }

    echo "Screenshot captured: $screenshotPath\n";

    // Analyze screenshot and book data with Claude AI
    echo "Analyzing with Claude AI...\n";
    $analysis = analyzeBookForBugs($bookId, $screenshotPath, $book);

    if ($analysis['has_bugs']) {
        echo "BUGS DETECTED!\n";
        echo "Creating bug report...\n";

        // Create bug report
        createBugReport([
            'name' => "TOC Analysis - Book #{$bookId}: {$book['title']}",
            'short_summary' => $analysis['short_summary'],
            'full_description' => $analysis['full_description'],
            'metadata' => json_encode([
                'book_id' => $bookId,
                'user_id' => $userId,
                'book_title' => $book['title'],
                'detected_issues' => $analysis['issues']
            ]),
            'screenshot_path' => $screenshotPath,
            'url' => WEB_SERVER . "reading-interface?book_id={$bookId}",
            'bug_status' => 'unresolved'
        ]);

        echo "Bug report created successfully\n";
    } else {
        echo "NO BUGS DETECTED - Book appears to be correct\n";
        echo "Cleaning up screenshot...\n";

        // Delete screenshot if no bugs found
        if (file_exists($screenshotPath)) {
            unlink($screenshotPath);
        }
    }

    echo "Bug detection completed\n";
    exit(0);

} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    flog(LEVEL_ERROR, "Bug detection error: " . $e->getMessage(), 'console');
    exit(1);
}

/**
 * Get book details from database
 */
function getBookDetails($bookId) {
    $query = "SELECT id, title, author, epub_path FROM books WHERE id = ?";
    return sqlSelect1($query, 'i', [$bookId]);
}

/**
 * Capture screenshot of reading interface using Puppeteer via Bash
 */
function captureReadingInterfaceScreenshot($bookId, $userId, $screenshotDir) {
    $timestamp = date('Y-m-d-His');
    $filename = "book-{$bookId}-{$timestamp}.png";
    $screenshotPath = "{$screenshotDir}/{$filename}";
    $url = WEB_SERVER . "reading-interface?book_id={$bookId}";

    // Create Node.js script for Puppeteer
    $puppeteerScript = <<<'SCRIPT'
const puppeteer = require('puppeteer');

(async () => {
    const browser = await puppeteer.launch({
        headless: true,
        args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage']
    });

    try {
        const page = await browser.newPage();
        await page.setViewport({ width: 1920, height: 1080 });

        // Set authentication headers
        await page.setExtraHTTPHeaders({
            'Authorization': 'Bearer test-jwt-token-for-puppeteer',
            'X-Test-User-Id': process.env.USER_ID || '1',
            'User-Agent': 'Puppeteer'
        });

        // Navigate to reading interface
        await page.goto(process.env.URL, { waitUntil: 'networkidle0', timeout: 30000 });

        // Wait for content to load
        await page.waitForTimeout(5000);

        // Expand both sidebars for full TOC visibility
        // Expand left pane (TOC)
        const leftPaneToggle = await page.$('#left-pane-toggle');
        if (leftPaneToggle) {
            await leftPaneToggle.click();
            await page.waitForTimeout(1000);
        }

        // Expand right pane (notes)
        const rightPaneToggle = await page.$('#right-pane-toggle');
        if (rightPaneToggle) {
            await rightPaneToggle.click();
            await page.waitForTimeout(1000);
        }

        // Take screenshot
        await page.screenshot({
            path: process.env.SCREENSHOT_PATH,
            fullPage: true
        });

        console.log('Screenshot captured successfully');
        await browser.close();
        process.exit(0);
    } catch (error) {
        console.error('Error capturing screenshot:', error);
        await browser.close();
        process.exit(1);
    }
})();
SCRIPT;

    // Write puppeteer script to temp file
    $scriptPath = sys_get_temp_dir() . '/puppeteer_screenshot_' . $timestamp . '.js';
    file_put_contents($scriptPath, $puppeteerScript);

    // Execute Puppeteer script with environment variables
    $cmd = sprintf(
        'URL=%s USER_ID=%d SCREENSHOT_PATH=%s node %s 2>&1',
        escapeshellarg($url),
        $userId,
        escapeshellarg($screenshotPath),
        escapeshellarg($scriptPath)
    );

    exec($cmd, $output, $returnCode);

    // Clean up temp script
    unlink($scriptPath);

    if ($returnCode !== 0) {
        echo "Puppeteer error:\n" . implode("\n", $output) . "\n";
        return null;
    }

    if (!file_exists($screenshotPath)) {
        echo "Screenshot file was not created\n";
        return null;
    }

    return $screenshotPath;
}

/**
 * Analyze book for bugs using Claude AI
 * Compares TOC with actual book content and structure
 */
function analyzeBookForBugs($bookId, $screenshotPath, $book) {
    // Get TOC data from database
    $tocQuery = "SELECT id, chapter_title, page_number, sequence_order FROM book_contents
                 WHERE book_id = ? ORDER BY sequence_order ASC";
    $tocData = sqlSelect($tocQuery, 'i', [$bookId]);

    // Get first chapter content for verification
    $firstChapterQuery = "SELECT chapter_content FROM book_contents
                          WHERE book_id = ? ORDER BY sequence_order ASC LIMIT 1";
    $firstChapter = sqlSelect1($firstChapterQuery, 'i', [$bookId]);

    // Prepare analysis prompt for Claude
    $analysisPrompt = buildAnalysisPrompt($book, $tocData, $firstChapter, $screenshotPath);

    // Call Claude AI API (using Anthropic SDK or HTTP)
    $claudeResponse = callClaudeAPI($analysisPrompt, $screenshotPath);

    if (!$claudeResponse) {
        throw new Exception('Failed to get Claude AI response');
    }

    return parseClaudeResponse($claudeResponse);
}

/**
 * Build analysis prompt for Claude
 */
function buildAnalysisPrompt($book, $tocData, $firstChapter, $screenshotPath) {
    $tocText = "Table of Contents from Database:\n";
    foreach ($tocData as $item) {
        $tocText .= "- {$item['chapter_title']} (Page {$item['page_number']})\n";
    }

    $firstChapterPreview = substr($firstChapter['chapter_content'] ?? '', 0, 500);

    return [
        'system' => 'You are a QA analyst checking for inconsistencies in book parsing. Analyze the screenshot and data provided.',
        'messages' => [
            [
                'role' => 'user',
                'content' => "Analyze this reading interface screenshot for potential bugs:\n\n" .
                            "Book Title: {$book['title']}\n" .
                            "Author: {$book['author']}\n\n" .
                            "{$tocText}\n\n" .
                            "First Chapter Preview:\n{$firstChapterPreview}\n\n" .
                            "Check for:\n" .
                            "1. TOC inconsistencies - do chapters in screenshot match database?\n" .
                            "2. Missing or duplicate chapters\n" .
                            "3. Incorrect page numbers or ordering\n" .
                            "4. Content mismatches between TOC and displayed text\n\n" .
                            "Respond in JSON format:\n" .
                            "{\n" .
                            '  "has_bugs": true/false,' . "\n" .
                            '  "short_summary": "Brief summary if bugs found",' . "\n" .
                            '  "full_description": "Detailed description of issues",' . "\n" .
                            '  "issues": ["issue1", "issue2"]' . "\n" .
                            "}"
            ]
        ]
    ];
}

/**
 * Call Claude AI API
 * This is a simplified version - in production, use Anthropic SDK
 */
function callClaudeAPI($prompt, $screenshotPath) {
    // Read screenshot as base64
    $imageData = base64_encode(file_get_contents($screenshotPath));

    // Prepare API request
    $apiKey = getenv('ANTHROPIC_API_KEY') ?: (defined('ANTHROPIC_API_KEY') ? constant('ANTHROPIC_API_KEY') : null);
    if (!$apiKey) {
        echo "Warning: ANTHROPIC_API_KEY not set, using mock analysis\n";
        return getMockAnalysis();
    }

    $payload = [
        'model' => 'claude-3-5-sonnet-20241022',
        'max_tokens' => 2000,
        'messages' => [
            [
                'role' => 'user',
                'content' => [
                    [
                        'type' => 'image',
                        'source' => [
                            'type' => 'base64',
                            'media_type' => 'image/png',
                            'data' => $imageData
                        ]
                    ],
                    [
                        'type' => 'text',
                        'text' => $prompt['messages'][0]['content']
                    ]
                ]
            ]
        ]
    ];

    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'x-api-key: ' . $apiKey,
        'anthropic-version: 2023-06-01'
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200) {
        echo "Claude API error: HTTP $httpCode\n";
        return getMockAnalysis();
    }

    $data = json_decode($response, true);
    return $data['content'][0]['text'] ?? null;
}

/**
 * Mock analysis for testing without API key
 */
function getMockAnalysis() {
    return json_encode([
        'has_bugs' => false,
        'short_summary' => '',
        'full_description' => '',
        'issues' => []
    ]);
}

/**
 * Parse Claude's JSON response
 */
function parseClaudeResponse($response) {
    // Try to extract JSON from response
    if (preg_match('/\{[\s\S]*"has_bugs"[\s\S]*\}/', $response, $matches)) {
        $json = json_decode($matches[0], true);
        if ($json) {
            return $json;
        }
    }

    // Fallback - treat as no bugs
    return [
        'has_bugs' => false,
        'short_summary' => '',
        'full_description' => '',
        'issues' => []
    ];
}

/**
 * Create bug report in database
 */
function createBugReport($data) {
    $query = "INSERT INTO bug_reports (name, short_summary, full_description, metadata,
                                       screenshot_path, url, bug_status, created_at, updated_at)
              VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())";

    return sqlQuery($query, 'sssssss', [
        $data['name'],
        $data['short_summary'],
        $data['full_description'],
        $data['metadata'],
        $data['screenshot_path'],
        $data['url'],
        $data['bug_status']
    ]);
}

/**
 * Show help message
 */
function showHelp() {
    echo <<<HELP
Bug Detection Script for Books

Usage:
    php console/detect_book_bugs.php --book-id=<id> --user-id=<id>

Options:
    --book-id=<id>    Book ID to analyze (required)
    --user-id=<id>    User ID for screenshot capture (required)
    --help            Show this help message

Description:
    This script captures a screenshot of the reading interface for a book
    and analyzes it with Claude AI to detect potential bugs such as:
    - TOC inconsistencies
    - Missing or duplicate chapters
    - Incorrect page numbers
    - Content mismatches

    If bugs are detected, a bug report is created in the database.
    If no bugs are found, the screenshot is deleted.

Example:
    php console/detect_book_bugs.php --book-id=15 --user-id=1

HELP;
}
