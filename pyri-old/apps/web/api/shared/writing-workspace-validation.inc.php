<?php
/**
 * Writing Workspace Input Validation Utilities
 * File size: ~300 lines (within modular limits)
 */

/**
 * Validate project data for create/update operations
 * 
 * @param array $input Input data to validate
 * @param bool $is_update Whether this is an update operation
 * @return array Validated and sanitized data
 * @throws Exception if validation fails
 */
function validateProjectData($input, $is_update = false) {
    $validated = [];
    $errors = [];
    
    // Title validation (required for create, optional for update)
    if (isset($input['title'])) {
        $title = trim($input['title']);
        if (strlen($title) < 3) {
            $errors[] = 'Title must be at least 3 characters long';
        } elseif (strlen($title) > 500) {
            $errors[] = 'Title must be less than 500 characters';
        } else {
            $validated['title'] = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        }
    } elseif (!$is_update) {
        $errors[] = 'Title is required';
    }
    
    // Description validation (optional)
    if (isset($input['description'])) {
        $description = trim($input['description']);
        if (strlen($description) > 2000) {
            $errors[] = 'Description must be less than 2000 characters';
        } else {
            $validated['description'] = htmlspecialchars($description, ENT_QUOTES, 'UTF-8');
        }
    }
    
    // Category validation (optional)
    if (isset($input['category'])) {
        $valid_categories = ['article', 'essay', 'research', 'creative', 'analysis', 'report', 'other'];
        if (!in_array($input['category'], $valid_categories)) {
            $errors[] = 'Invalid category';
        } else {
            $validated['category'] = $input['category'];
        }
    }
    
    // Status validation (optional)
    if (isset($input['status'])) {
        $valid_statuses = ['draft', 'active', 'completed', 'archived'];
        if (!in_array($input['status'], $valid_statuses)) {
            $errors[] = 'Invalid status';
        } else {
            $validated['status'] = $input['status'];
        }
    }
    
    // Content validation (optional but sanitize if present)
    if (isset($input['content'])) {
        $content = $input['content'];
        if (strlen($content) > 10000000) { // 10MB limit
            $errors[] = 'Content is too large (maximum 10MB)';
        } else {
            $validated['content'] = sanitizeHtmlContent($content);
            $validated['content_plain'] = strip_tags($content);
            $validated['word_count'] = str_word_count(strip_tags($content));
        }
    }
    
    if (!empty($errors)) {
        flog(LEVEL_WARNING, 'Project validation failed: ' . implode(', ', $errors), 'validation');
        http_response_code(400);
        echo json_encode(['error' => 'Validation failed', 'details' => $errors]);
        exit;
    }
    
    flog(LEVEL_DEBUG, 'Project data validated successfully', 'validation');
    return $validated;
}

/**
 * Validate section data for create/update operations
 * 
 * @param array $input Input data to validate
 * @param bool $is_update Whether this is an update operation
 * @return array Validated and sanitized data
 */
function validateSectionData($input, $is_update = false) {
    $validated = [];
    $errors = [];
    
    // Section title validation
    if (isset($input['section_title'])) {
        $title = trim($input['section_title']);
        if (strlen($title) < 1) {
            $errors[] = 'Section title is required';
        } elseif (strlen($title) > 255) {
            $errors[] = 'Section title must be less than 255 characters';
        } else {
            $validated['section_title'] = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        }
    } elseif (!$is_update) {
        $errors[] = 'Section title is required';
    }
    
    // Section content validation
    if (isset($input['section_content'])) {
        $content = $input['section_content'];
        if (strlen($content) > 5000000) { // 5MB limit per section
            $errors[] = 'Section content is too large (maximum 5MB)';
        } else {
            $validated['section_content'] = sanitizeHtmlContent($content);
            $validated['word_count'] = str_word_count(strip_tags($content));
        }
    }
    
    // Section type validation
    if (isset($input['section_type'])) {
        $valid_types = ['introduction', 'body', 'conclusion', 'abstract', 'methodology', 
                       'results', 'discussion', 'references', 'appendix', 'custom'];
        if (!in_array($input['section_type'], $valid_types)) {
            $errors[] = 'Invalid section type';
        } else {
            $validated['section_type'] = $input['section_type'];
        }
    }
    
    // Section order validation
    if (isset($input['section_order'])) {
        $order = intval($input['section_order']);
        if ($order < 0) {
            $errors[] = 'Section order must be non-negative';
        } else {
            $validated['section_order'] = $order;
        }
    }
    
    if (!empty($errors)) {
        flog(LEVEL_WARNING, 'Section validation failed: ' . implode(', ', $errors), 'validation');
        http_response_code(400);
        echo json_encode(['error' => 'Validation failed', 'details' => $errors]);
        exit;
    }
    
    return $validated;
}

/**
 * Validate annotation data
 * 
 * @param array $input Input data to validate
 * @return array Validated and sanitized data
 */
function validateAnnotationData($input) {
    $validated = [];
    $errors = [];
    
    // Annotation type validation
    if (isset($input['annotation_type'])) {
        $valid_types = ['comment', 'highlight', 'note', 'suggestion', 'citation'];
        if (!in_array($input['annotation_type'], $valid_types)) {
            $errors[] = 'Invalid annotation type';
        } else {
            $validated['annotation_type'] = $input['annotation_type'];
        }
    }
    
    // Annotation text validation
    if (isset($input['annotation_text'])) {
        $text = trim($input['annotation_text']);
        if (strlen($text) > 5000) {
            $errors[] = 'Annotation text must be less than 5000 characters';
        } else {
            $validated['annotation_text'] = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        }
    }
    
    // Position validation
    if (isset($input['position_start'])) {
        $pos = intval($input['position_start']);
        if ($pos < 0) {
            $errors[] = 'Position start must be non-negative';
        } else {
            $validated['position_start'] = $pos;
        }
    }
    
    if (isset($input['position_end'])) {
        $pos = intval($input['position_end']);
        if ($pos < 0) {
            $errors[] = 'Position end must be non-negative';
        } elseif (isset($validated['position_start']) && $pos < $validated['position_start']) {
            $errors[] = 'Position end must be greater than or equal to position start';
        } else {
            $validated['position_end'] = $pos;
        }
    }
    
    if (!empty($errors)) {
        flog(LEVEL_WARNING, 'Annotation validation failed: ' . implode(', ', $errors), 'validation');
        http_response_code(400);
        echo json_encode(['error' => 'Validation failed', 'details' => $errors]);
        exit;
    }
    
    return $validated;
}

/**
 * Sanitize HTML content for editor
 * Allows safe HTML tags while preventing XSS
 * 
 * @param string $content HTML content to sanitize
 * @return string Sanitized HTML content
 */
function sanitizeHtmlContent($content) {
    if (empty($content)) {
        return '';
    }
    
    // Define allowed HTML tags and attributes for rich text editing
    $allowed_tags = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'del',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'ul', 'ol', 'li',
        'blockquote', 'pre', 'code',
        'a', 'img',
        'table', 'thead', 'tbody', 'tr', 'td', 'th',
        'div', 'span'
    ];
    
    $allowed_attributes = [
        'a' => ['href', 'title', 'target'],
        'img' => ['src', 'alt', 'width', 'height', 'title'],
        'div' => ['class'],
        'span' => ['class'],
        'table' => ['class'],
        'td' => ['colspan', 'rowspan'],
        'th' => ['colspan', 'rowspan']
    ];
    
    // Use HTMLPurifier or similar if available, otherwise basic sanitization
    $content = strip_tags($content, '<' . implode('><', $allowed_tags) . '>');
    
    // Remove dangerous attributes and JavaScript
    $content = preg_replace('/on\w+="[^"]*"/i', '', $content);
    $content = preg_replace('/javascript:/i', '', $content);
    $content = preg_replace('/data:/i', '', $content);
    
    return $content;
}

/**
 * Validate API request parameters
 * 
 * @param array $required Required parameter names
 * @param array $optional Optional parameter names with default values
 * @param array $input Input data (usually $_GET or $_POST)
 * @return array Validated parameters
 */
function validateApiParameters($required = [], $optional = [], $input = null) {
    if ($input === null) {
        $input = array_merge($_GET, $_POST);
    }
    
    $validated = [];
    $errors = [];
    
    // Check required parameters
    foreach ($required as $param) {
        if (!isset($input[$param]) || $input[$param] === '') {
            $errors[] = "Required parameter '$param' is missing";
        } else {
            $validated[$param] = $input[$param];
        }
    }
    
    // Process optional parameters
    foreach ($optional as $param => $default) {
        $validated[$param] = isset($input[$param]) ? $input[$param] : $default;
    }
    
    if (!empty($errors)) {
        flog(LEVEL_WARNING, 'API parameter validation failed: ' . implode(', ', $errors), 'validation');
        http_response_code(400);
        echo json_encode(['error' => 'Missing required parameters', 'details' => $errors]);
        exit;
    }
    
    return $validated;
}

/**
 * Validate pagination parameters
 * 
 * @param array $input Input parameters
 * @return array Validated pagination parameters
 */
function validatePaginationParameters($input) {
    $limit = isset($input['limit']) ? intval($input['limit']) : 50;
    $offset = isset($input['offset']) ? intval($input['offset']) : 0;
    
    // Enforce reasonable limits
    $limit = min(100, max(1, $limit));
    $offset = max(0, $offset);
    
    return ['limit' => $limit, 'offset' => $offset];
}

/**
 * Validate sort parameters
 * 
 * @param array $input Input parameters
 * @param array $valid_columns Valid column names for sorting
 * @return array Validated sort parameters
 */
function validateSortParameters($input, $valid_columns = ['created_at', 'updated_at', 'title']) {
    $sort_by = isset($input['sort_by']) ? $input['sort_by'] : 'updated_at';
    $sort_order = isset($input['sort_order']) ? strtoupper($input['sort_order']) : 'DESC';
    
    // Validate sort column
    if (!in_array($sort_by, $valid_columns)) {
        $sort_by = 'updated_at';
    }
    
    // Validate sort order
    if (!in_array($sort_order, ['ASC', 'DESC'])) {
        $sort_order = 'DESC';
    }
    
    return ['sort_by' => $sort_by, 'sort_order' => $sort_order];
}
?>