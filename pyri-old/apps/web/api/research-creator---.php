<?php
require_once('../config/config.inc.php');
require_once('shared/db.inc.php');
require_once __DIR__ . '/shared/jwt-auth.inc.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$userId = JWTAuth::requireAuth();

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $action = $_GET['action'] ?? 'load';
        
        switch ($action) {
            case 'load':
                // Load initial data for the Research Creator page
                $data = [
                    'templates' => loadTemplates($userId),
                    'research_domains' => sqlSelect("SELECT id, domain_name, bit_value, description FROM research_domains_flags WHERE is_active = 1 ORDER BY sort_order"),
                    'priority_levels' => sqlSelect("SELECT id, priority_key, priority_name, description FROM priority_levels WHERE is_active = 1 ORDER BY sort_order"),
                    'visibility_levels' => sqlSelect("SELECT id, visibility_key, visibility_name, description FROM visibility_levels WHERE is_active = 1 ORDER BY sort_order"),
                    'ai_assistant_flags' => sqlSelect("SELECT id, flag_name, flag_display_name, bit_value, description FROM ai_research_assistant_flags WHERE is_active = 1 ORDER BY sort_order")
                ];
                
                echo json_encode(['success' => true, 'data' => $data]);
                break;
                
            case 'load_draft':
                // Load existing draft project data
                $projectId = $_GET['project_id'] ?? 0;
                
                if (!$projectId) {
                    throw new Exception('Project ID is required');
                }
                
                $project = sqlSelect1("SELECT * FROM user_research_projects WHERE id = ? AND user_id = ? AND is_draft = 1", 'ii', [$projectId, $userId]);
                
                if (!$project) {
                    throw new Exception('Draft project not found');
                }
                
                echo json_encode(['success' => true, 'project' => $project]);
                break;
                
            default:
                throw new Exception('Invalid action');
        }
        
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input) {
            throw new Exception('Invalid JSON input');
        }
        
        $action = $input['action'] ?? 'save_project';
        
        switch ($action) {
            case 'create_custom_template':
                // Create a new custom template
                $templateData = $input['template'] ?? [];
                $sections = $input['sections'] ?? [];
                
                // Validate required fields
                if (empty($templateData['template_name']) || empty($templateData['template_description'])) {
                    throw new Exception('Template name and description are required');
                }
                
                // Begin transaction
                global $dblink;
                mysqli_begin_transaction($dblink);
                
                try {
                    // Insert custom template
                    $templateId = sqlQuery(
                        "INSERT INTO research_project_templates (template_name, template_description, template_category, template_badge_class, estimated_timeline, created_by, is_global) VALUES (?, ?, ?, ?, ?, ?, ?)",
                        'sssssii',
                        [
                            $templateData['template_name'],
                            $templateData['template_description'],
                            'Custom',
                            'badge-light bg-blue-light',
                            $templateData['estimated_timeline'] ?? 'Custom timeline',
                            $userId,
                            false
                        ]
                    );
                    
                    // Insert template sections
                    foreach ($sections as $index => $section) {
                        if (!empty($section['section_title'])) {
                            sqlQuery(
                                "INSERT INTO research_template_sections (template_id, section_title, section_description, section_order) VALUES (?, ?, ?, ?)",
                                'issi',
                                [$templateId, $section['section_title'], $section['section_description'] ?? '', $index + 1]
                            );
                        }
                    }
                    
                    mysqli_commit($dblink);
                    
                    echo json_encode(['success' => true, 'template_id' => $templateId, 'message' => 'Custom template created successfully']);
                    
                } catch (Exception $e) {
                    mysqli_rollback($dblink);
                    throw $e;
                }
                break;
                
            case 'remove_custom_template':
                // Remove a custom template (only user's own templates)
                $templateId = $input['template_id'] ?? 0;
                
                if (!$templateId) {
                    throw new Exception('Template ID is required');
                }
                
                // Verify template belongs to the user and is custom
                $template = sqlSelect1(
                    "SELECT id FROM research_project_templates WHERE id = ? AND created_by = ? AND is_global = 0",
                    'ii',
                    [$templateId, $userId]
                );
                
                if (!$template) {
                    throw new Exception('Template not found or access denied');
                }
                
                // Begin transaction
                global $dblink;
                mysqli_begin_transaction($dblink);
                
                try {
                    // Delete template sections first (foreign key constraint)
                    sqlQuery(
                        "DELETE FROM research_template_sections WHERE template_id = ?",
                        'i',
                        [$templateId]
                    );
                    
                    // Delete the template
                    sqlQuery(
                        "DELETE FROM research_project_templates WHERE id = ?",
                        'i',
                        [$templateId]
                    );
                    
                    mysqli_commit($dblink);
                    
                    echo json_encode(['success' => true, 'message' => 'Template removed successfully']);
                    
                } catch (Exception $e) {
                    mysqli_rollback($dblink);
                    throw $e;
                }
                break;
                
            case 'save_draft':
            case 'create_project':
                // Save project as draft or create final project
                $isDraft = ($action === 'save_draft');
                
                // Validate required fields
                $requiredFields = ['project_title', 'project_description'];
                foreach ($requiredFields as $field) {
                    if (empty($input[$field])) {
                        throw new Exception("Missing required field: $field");
                    }
                }
                
                // Process research domains bit flags
                $researchDomainsFlags = 0;
                if (!empty($input['research_domains'])) {
                    foreach ($input['research_domains'] as $domainId) {
                        $domain = sqlSelect1("SELECT bit_value FROM research_domains_flags WHERE id = ?", 'i', [$domainId]);
                        if ($domain) {
                            $researchDomainsFlags |= $domain['bit_value'];
                        }
                    }
                }
                
                // Process AI assistant flags
                $aiAssistantFlags = 0;
                if (!empty($input['ai_assistant_flags'])) {
                    foreach ($input['ai_assistant_flags'] as $flagId) {
                        $flag = sqlSelect1("SELECT bit_value FROM ai_research_assistant_flags WHERE id = ?", 'i', [$flagId]);
                        if ($flag) {
                            $aiAssistantFlags |= $flag['bit_value'];
                        }
                    }
                }
                
                // Check if updating existing draft
                $projectId = $input['project_id'] ?? null;
                
                if ($projectId) {
                    // Update existing project
                    $existingProject = sqlSelect1("SELECT id FROM user_research_projects WHERE id = ? AND user_id = ?", 'ii', [$projectId, $userId]);
                    
                    if (!$existingProject) {
                        throw new Exception('Project not found or access denied');
                    }
                    
                    sqlQuery(
                        "UPDATE user_research_projects SET template_id = ?, project_title = ?, project_description = ?, research_domains_flags = ?, priority_level_id = ?, visibility_level_id = ?, ai_assistant_flags = ?, start_date = ?, target_end_date = ?, is_draft = ?, updated_at = NOW() WHERE id = ?",
                        'issiiiissii',
                        [
                            $input['template_id'] ?? null,
                            $input['project_title'],
                            $input['project_description'],
                            $researchDomainsFlags,
                            $input['priority_level_id'] ?? null,
                            $input['visibility_level_id'] ?? null,
                            $aiAssistantFlags,
                            $input['start_date'] ?? null,
                            $input['target_end_date'] ?? null,
                            $isDraft,
                            $projectId
                        ]
                    );
                    
                    $resultProjectId = $projectId;
                    
                } else {
                    // Create new project
                    $resultProjectId = sqlQuery(
                        "INSERT INTO user_research_projects (user_id, template_id, project_title, project_description, research_domains_flags, priority_level_id, visibility_level_id, ai_assistant_flags, start_date, target_end_date, is_draft) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                        'iissiiiissi',
                        [
                            $userId,
                            $input['template_id'] ?? null,
                            $input['project_title'],
                            $input['project_description'],
                            $researchDomainsFlags,
                            $input['priority_level_id'] ?? null,
                            $input['visibility_level_id'] ?? null,
                            $aiAssistantFlags,
                            $input['start_date'] ?? null,
                            $input['target_end_date'] ?? null,
                            $isDraft
                        ]
                    );
                }
                
                $message = $isDraft ? 'Project saved as draft' : 'Project created successfully';
                echo json_encode(['success' => true, 'project_id' => $resultProjectId, 'message' => $message]);
                break;
                
            default:
                throw new Exception('Invalid action');
        }
        
    } else {
        throw new Exception('Method not allowed');
    }
    
} catch (Exception $e) {
    flog(LEVEL_ERROR, "Research Creator API Error: " . $e->getMessage());
    flog(LEVEL_ERROR, "Research Creator API Error: " . $e->getMessage());
    
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

function loadTemplates($userId) {
    // Load both global templates and user's custom templates
    $globalTemplates = sqlSelect("
        SELECT id, template_name, template_description, template_category, template_badge_class, estimated_timeline, is_global 
        FROM research_project_templates 
        WHERE is_global = 1 AND is_active = 1 
        ORDER BY id
    ");
    
    $customTemplates = sqlSelect("
        SELECT id, template_name, template_description, template_category, template_badge_class, estimated_timeline, is_global 
        FROM research_project_templates 
        WHERE is_global = 0 AND created_by = ? AND is_active = 1 
        ORDER BY created_at DESC
    ", 'i', [$userId]);
    
    // Combine templates, with custom templates appearing after global ones but before the "Create Custom" button
    return array_merge($globalTemplates, $customTemplates);
}
?>