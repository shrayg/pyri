<?php
/**
 * Writing Workspace Project Loading API
 * Handles loading specific projects for editing
 * File size: ~300 lines (within modular limits)
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

// Only allow GET requests for this endpoint
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

require_once '../config/config.inc.php';
require_once __DIR__ . '/shared/db.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';
require_once './shared/writing-workspace-validation.inc.php';
require_once './shared/writing-workspace-db.inc.php';

/**
 * Handle project loading request
 */
function handleProjectRequest() {
    global $dblink;
    
    try {
        // Validate authentication
        $user_id = JWTAuth::requireAuth();
        
        // Validate required parameters
        $params = validateApiParameters(['project_id']);
        $project_id = intval($params['project_id']);
        
        // Verify project ownership
        // Verify project ownership - inline check since we're removing the auth file
        $ownership_sql = "SELECT id FROM writing_projects WHERE id = ? AND user_id = ? AND deleted_at IS NULL";
        $ownership_stmt = mysqli_prepare($dblink, $ownership_sql);
        mysqli_stmt_bind_param($ownership_stmt, "ii", $project_id, $user_id);
        mysqli_stmt_execute($ownership_stmt);
        $ownership_result = mysqli_stmt_get_result($ownership_stmt);
        
        if (!mysqli_fetch_assoc($ownership_result)) {
            mysqli_stmt_close($ownership_stmt);
            http_response_code(404);
            echo json_encode(['error' => 'Project not found']);
            return;
        }
        mysqli_stmt_close($ownership_stmt);
        
        // Load complete project data
        $project = loadWritingProject($project_id, $user_id);
        
        if (!$project) {
            flog(LEVEL_WARNING, "Project not found: $project_id for user: $user_id", 'api');
            http_response_code(404);
            echo json_encode(['error' => 'Project not found']);
            return;
        }
        
        // Process project data for frontend
        $processed_project = processProjectForFrontend($project);
        
        // Log successful access
        flog(LEVEL_INFO, "Project loaded: $project_id by user: $user_id", 'api');
        
        // Send response
        echo json_encode([
            'success' => true,
            'data' => $processed_project,
            'meta' => [
                'loaded_at' => date('c'),
                'sections_count' => count($project['sections']),
                'annotations_count' => count($project['annotations'])
            ]
        ]);
        
    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Error loading project: " . $e->getMessage(), 'api-error');
        http_response_code(500);
        echo json_encode([
            'error' => 'Failed to load project',
            'message' => 'An internal error occurred'
        ]);
    }
}

/**
 * Process project data for frontend consumption
 * 
 * @param array $project Raw project data
 * @return array Processed project data
 */
function processProjectForFrontend($project) {
    // Calculate content statistics
    $content_stats = calculateContentStats($project['content'] ?? '');
    
    // Process sections for outline display
    $processed_sections = processSectionsForOutline($project['sections'] ?? []);
    
    // Process annotations for citations panel
    $processed_annotations = processAnnotationsForPanel($project['annotations'] ?? []);
    
    // Prepare editor configuration
    $editor_config = prepareEditorConfig($project);
    
    return [
        // Basic project info
        'id' => $project['id'],
        'title' => $project['title'],
        'description' => $project['description'],
        'category' => $project['category'],
        'status' => $project['status'],
        'word_count' => $project['word_count'],
        'created_at' => $project['created_at'],
        'updated_at' => $project['updated_at'],
        'last_modified' => $project['last_modified'],
        
        // Content data
        'content' => $project['content'] ?? '',
        'content_plain' => $project['content_plain'] ?? '',
        
        // Processed data for UI
        'content_stats' => $content_stats,
        'sections' => $processed_sections,
        'annotations' => $processed_annotations,
        'editor_config' => $editor_config,
        
        // Metadata
        'metadata' => $project['metadata'] ?? [],
        'ai_assistant_settings' => $project['ai_assistant_settings'] ?? [],
        
        // Template info if applicable
        'template_id' => $project['template_id']
    ];
}

/**
 * Calculate content statistics
 * 
 * @param string $content HTML content
 * @return array Content statistics
 */
function calculateContentStats($content) {
    require_once './shared/writing-workspace-content.inc.php';
    
    $plain_text = strip_tags($content);
    $reading_time = calculateReadingTime($content);
    $complexity = analyzeContentComplexity($content);
    
    return [
        'word_count' => str_word_count($plain_text),
        'character_count' => strlen($plain_text),
        'character_count_with_spaces' => strlen($content),
        'paragraph_count' => substr_count($content, '<p>'),
        'reading_time' => $reading_time,
        'complexity' => $complexity,
        'last_updated' => date('c')
    ];
}

/**
 * Process sections for outline display
 * 
 * @param array $sections Raw sections data
 * @return array Processed sections
 */
function processSectionsForOutline($sections) {
    $processed = [];
    
    foreach ($sections as $section) {
        $processed[] = [
            'id' => $section['id'],
            'title' => $section['section_title'],
            'type' => $section['section_type'],
            'order' => $section['section_order'],
            'word_count' => $section['word_count'],
            'content_preview' => generateContentPreview($section['section_content'] ?? ''),
            'created_at' => $section['created_at'],
            'updated_at' => $section['updated_at']
        ];
    }
    
    return $processed;
}

/**
 * Process annotations for citations panel
 * 
 * @param array $annotations Raw annotations data
 * @return array Processed annotations
 */
function processAnnotationsForPanel($annotations) {
    $processed = [];
    
    foreach ($annotations as $annotation) {
        $processed[] = [
            'id' => $annotation['id'],
            'type' => $annotation['annotation_type'],
            'text' => $annotation['annotation_text'],
            'position_start' => $annotation['position_start'],
            'position_end' => $annotation['position_end'],
            'section_title' => $annotation['section_title'] ?? null,
            'created_at' => $annotation['created_at'],
            'display_text' => truncateText($annotation['annotation_text'] ?? '', 100)
        ];
    }
    
    return $processed;
}

/**
 * Prepare editor configuration
 * 
 * @param array $project Project data
 * @return array Editor configuration
 */
function prepareEditorConfig($project) {
    return [
        'auto_save_interval' => 30000, // 30 seconds
        'spell_check' => true,
        'word_count_display' => true,
        'toolbar_config' => getToolbarConfig($project['category'] ?? 'article'),
        'citation_format' => getCitationFormat($project['category'] ?? 'article'),
        'content_type' => $project['category'] ?? 'article'
    ];
}

/**
 * Get toolbar configuration based on project category
 * 
 * @param string $category Project category
 * @return array Toolbar configuration
 */
function getToolbarConfig($category) {
    $base_toolbar = [
        'bold', 'italic', 'underline', '|',
        'h1', 'h2', 'h3', '|',
        'ul', 'ol', '|',
        'link', 'blockquote'
    ];
    
    switch ($category) {
        case 'research':
        case 'analysis':
            return array_merge($base_toolbar, ['|', 'table', 'footnote', 'citation']);
        case 'creative':
            return array_merge($base_toolbar, ['|', 'hr', 'special_chars']);
        default:
            return $base_toolbar;
    }
}

/**
 * Get citation format based on project category
 * 
 * @param string $category Project category
 * @return string Citation format
 */
function getCitationFormat($category) {
    switch ($category) {
        case 'research':
            return 'apa';
        case 'analysis':
            return 'mla';
        case 'report':
            return 'chicago';
        default:
            return 'apa';
    }
}

/**
 * Generate content preview
 * 
 * @param string $content Content to preview
 * @param int $length Maximum length
 * @return string Content preview
 */
function generateContentPreview($content, $length = 100) {
    $plain_text = strip_tags($content);
    return truncateText($plain_text, $length);
}

/**
 * Truncate text to specified length
 * 
 * @param string $text Text to truncate
 * @param int $length Maximum length
 * @return string Truncated text
 */
function truncateText($text, $length) {
    if (strlen($text) <= $length) {
        return $text;
    }
    
    return substr($text, 0, $length - 3) . '...';
}

// Handle the request
try {
    handleProjectRequest();
} catch (Exception $e) {
    flog(LEVEL_FATAL, "Unhandled exception in writing-workspace---project.php: " . $e->getMessage(), 'api-error');
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error']);
}
?>