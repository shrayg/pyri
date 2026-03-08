<?php
/**
 * Writing Workspace Content Processing Utilities
 * File size: ~500 lines (within modular limits)
 */

/**
 * Process and update word count for content
 * 
 * @param string $html_content HTML content from editor
 * @return array Processed content data
 */
function processContentUpdate($html_content) {
    $plain_content = strip_tags($html_content);
    $word_count = str_word_count($plain_content);
    
    return [
        'content' => $html_content,
        'content_plain' => $plain_content,
        'word_count' => $word_count,
        'character_count' => strlen($plain_content),
        'character_count_with_spaces' => strlen($html_content)
    ];
}

/**
 * Generate document outline from content
 * 
 * @param string $html_content HTML content
 * @return array Document outline structure
 */
function generateDocumentOutline($html_content) {
    $outline = [];
    
    // Extract headings using regex
    $pattern = '/<h([1-6])[^>]*>(.*?)<\/h[1-6]>/i';
    preg_match_all($pattern, $html_content, $matches, PREG_SET_ORDER);
    
    foreach ($matches as $match) {
        $level = intval($match[1]);
        $title = strip_tags($match[2]);
        $title = trim($title);
        
        if (!empty($title)) {
            $outline[] = [
                'level' => $level,
                'title' => $title,
                'id' => generateHeadingId($title),
                'type' => determineHeadingType($title)
            ];
        }
    }
    
    return $outline;
}

/**
 * Generate a URL-safe ID from heading text
 * 
 * @param string $title Heading title
 * @return string URL-safe ID
 */
function generateHeadingId($title) {
    $id = strtolower($title);
    $id = preg_replace('/[^a-z0-9\s-]/', '', $id);
    $id = preg_replace('/\s+/', '-', $id);
    $id = trim($id, '-');
    return $id;
}

/**
 * Determine heading type based on content
 * 
 * @param string $title Heading title
 * @return string Heading type classification
 */
function determineHeadingType($title) {
    $title_lower = strtolower($title);
    
    $type_patterns = [
        'introduction' => ['introduction', 'intro', 'overview', 'background'],
        'methodology' => ['methodology', 'methods', 'approach', 'technique'],
        'results' => ['results', 'findings', 'data', 'analysis'],
        'discussion' => ['discussion', 'interpretation', 'implications'],
        'conclusion' => ['conclusion', 'summary', 'conclusions'],
        'references' => ['references', 'bibliography', 'works cited', 'citations']
    ];
    
    foreach ($type_patterns as $type => $patterns) {
        foreach ($patterns as $pattern) {
            if (strpos($title_lower, $pattern) !== false) {
                return $type;
            }
        }
    }
    
    return 'custom';
}

/**
 * Extract and format citations from content
 * 
 * @param string $html_content HTML content
 * @return array Array of citations found in content
 */
function extractCitations($html_content) {
    $citations = [];
    
    // Look for citation patterns (Author, Year) or [1] style
    $patterns = [
        '/\(([A-Za-z\s,]+),?\s*(\d{4})\)/',  // (Author, 2024)
        '/\[(\d+)\]/',                        // [1]
        '/\(([A-Za-z\s,&]+),?\s*(\d{4}),?\s*p\.?\s*(\d+)\)/' // (Author, 2024, p. 123)
    ];
    
    foreach ($patterns as $pattern) {
        preg_match_all($pattern, $html_content, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $citations[] = [
                'full_match' => $match[0],
                'author' => isset($match[1]) ? trim($match[1]) : '',
                'year' => isset($match[2]) ? $match[2] : '',
                'page' => isset($match[3]) ? $match[3] : ''
            ];
        }
    }
    
    return array_unique($citations, SORT_REGULAR);
}

/**
 * Insert citation into content at specified position
 * 
 * @param string $content Current content
 * @param array $citation Citation data
 * @param int $position Insert position
 * @param string $format Citation format (apa, mla, chicago)
 * @return string Updated content
 */
function insertCitation($content, $citation, $position, $format = 'apa') {
    $formatted_citation = formatCitation($citation, $format);
    
    // Insert citation at specified position
    $before = substr($content, 0, $position);
    $after = substr($content, $position);
    
    return $before . $formatted_citation . $after;
}

/**
 * Format citation according to specified style
 * 
 * @param array $citation Citation data
 * @param string $format Citation format
 * @return string Formatted citation
 */
function formatCitation($citation, $format = 'apa') {
    switch (strtolower($format)) {
        case 'apa':
            return formatCitationAPA($citation);
        case 'mla':
            return formatCitationMLA($citation);
        case 'chicago':
            return formatCitationChicago($citation);
        default:
            return formatCitationAPA($citation);
    }
}

/**
 * Format citation in APA style
 * 
 * @param array $citation Citation data
 * @return string APA formatted citation
 */
function formatCitationAPA($citation) {
    $author = $citation['author'] ?? '';
    $year = $citation['year'] ?? '';
    $page = $citation['page'] ?? '';
    
    if (empty($author) || empty($year)) {
        return '';
    }
    
    $formatted = "({$author}, {$year}";
    if (!empty($page)) {
        $formatted .= ", p. {$page}";
    }
    $formatted .= ")";
    
    return $formatted;
}

/**
 * Format citation in MLA style
 * 
 * @param array $citation Citation data
 * @return string MLA formatted citation
 */
function formatCitationMLA($citation) {
    $author = $citation['author'] ?? '';
    $page = $citation['page'] ?? '';
    
    if (empty($author)) {
        return '';
    }
    
    $formatted = "({$author}";
    if (!empty($page)) {
        $formatted .= " {$page}";
    }
    $formatted .= ")";
    
    return $formatted;
}

/**
 * Format citation in Chicago style
 * 
 * @param array $citation Citation data
 * @return string Chicago formatted citation
 */
function formatCitationChicago($citation) {
    $author = $citation['author'] ?? '';
    $year = $citation['year'] ?? '';
    $page = $citation['page'] ?? '';
    
    if (empty($author)) {
        return '';
    }
    
    $formatted = "({$author}";
    if (!empty($year)) {
        $formatted .= " {$year}";
    }
    if (!empty($page)) {
        $formatted .= ", {$page}";
    }
    $formatted .= ")";
    
    return $formatted;
}

/**
 * Generate reading time estimate
 * 
 * @param string $content Text content
 * @param int $words_per_minute Average reading speed
 * @return array Reading time data
 */
function calculateReadingTime($content, $words_per_minute = 200) {
    $word_count = str_word_count(strip_tags($content));
    $minutes = ceil($word_count / $words_per_minute);
    
    $hours = floor($minutes / 60);
    $remaining_minutes = $minutes % 60;
    
    return [
        'word_count' => $word_count,
        'total_minutes' => $minutes,
        'hours' => $hours,
        'minutes' => $remaining_minutes,
        'display' => $hours > 0 ? "{$hours}h {$remaining_minutes}m" : "{$remaining_minutes}m"
    ];
}

/**
 * Analyze content complexity
 * 
 * @param string $content Text content
 * @return array Content analysis data
 */
function analyzeContentComplexity($content) {
    $plain_text = strip_tags($content);
    $sentences = preg_split('/[.!?]+/', $plain_text, -1, PREG_SPLIT_NO_EMPTY);
    $words = str_word_count($plain_text, 1);
    $paragraphs = preg_split('/\n\s*\n/', $plain_text, -1, PREG_SPLIT_NO_EMPTY);
    
    $sentence_count = count($sentences);
    $word_count = count($words);
    $paragraph_count = count($paragraphs);
    
    // Calculate averages
    $avg_words_per_sentence = $sentence_count > 0 ? $word_count / $sentence_count : 0;
    $avg_sentences_per_paragraph = $paragraph_count > 0 ? $sentence_count / $paragraph_count : 0;
    
    // Simple readability score (Flesch Reading Ease approximation)
    $avg_sentence_length = $avg_words_per_sentence;
    $syllable_count = estimateSyllableCount($plain_text);
    $avg_syllables_per_word = $word_count > 0 ? $syllable_count / $word_count : 0;
    
    $flesch_score = 206.835 - (1.015 * $avg_sentence_length) - (84.6 * $avg_syllables_per_word);
    $flesch_score = max(0, min(100, $flesch_score));
    
    return [
        'word_count' => $word_count,
        'sentence_count' => $sentence_count,
        'paragraph_count' => $paragraph_count,
        'avg_words_per_sentence' => round($avg_words_per_sentence, 2),
        'avg_sentences_per_paragraph' => round($avg_sentences_per_paragraph, 2),
        'readability_score' => round($flesch_score, 2),
        'readability_level' => getReadabilityLevel($flesch_score),
        'estimated_syllables' => $syllable_count
    ];
}

/**
 * Estimate syllable count for text
 * 
 * @param string $text Text to analyze
 * @return int Estimated syllable count
 */
function estimateSyllableCount($text) {
    $words = str_word_count(strtolower($text), 1);
    $total_syllables = 0;
    
    foreach ($words as $word) {
        // Simple syllable counting heuristic
        $syllables = preg_match_all('/[aeiouy]+/', $word);
        if (substr($word, -1) === 'e') {
            $syllables--;
        }
        $syllables = max(1, $syllables); // Every word has at least one syllable
        $total_syllables += $syllables;
    }
    
    return $total_syllables;
}

/**
 * Get readability level from Flesch score
 * 
 * @param float $score Flesch Reading Ease score
 * @return string Readability level description
 */
function getReadabilityLevel($score) {
    if ($score >= 90) return 'Very Easy';
    if ($score >= 80) return 'Easy';
    if ($score >= 70) return 'Fairly Easy';
    if ($score >= 60) return 'Standard';
    if ($score >= 50) return 'Fairly Difficult';
    if ($score >= 30) return 'Difficult';
    return 'Very Difficult';
}

/**
 * Extract keywords from content
 * 
 * @param string $content Text content
 * @param int $limit Maximum number of keywords
 * @return array Array of keywords with frequency
 */
function extractKeywords($content, $limit = 20) {
    $plain_text = strtolower(strip_tags($content));
    
    // Remove common stop words
    $stop_words = ['the', 'and', 'or', 'but', 'in', 'on', 'at', 'to', 'for', 'of', 'with', 'by', 
                   'a', 'an', 'is', 'are', 'was', 'were', 'be', 'been', 'have', 'has', 'had',
                   'do', 'does', 'did', 'will', 'would', 'could', 'should', 'may', 'might',
                   'this', 'that', 'these', 'those', 'he', 'she', 'it', 'they', 'we', 'you'];
    
    // Extract words
    $words = preg_split('/[^\w]+/', $plain_text, -1, PREG_SPLIT_NO_EMPTY);
    $words = array_filter($words, function($word) use ($stop_words) {
        return strlen($word) > 2 && !in_array($word, $stop_words);
    });
    
    // Count word frequency
    $word_counts = array_count_values($words);
    arsort($word_counts);
    
    return array_slice($word_counts, 0, $limit, true);
}

/**
 * Convert content to different formats
 * 
 * @param string $html_content HTML content
 * @param string $format Target format (plain, markdown, latex)
 * @return string Converted content
 */
function convertContentFormat($html_content, $format) {
    switch (strtolower($format)) {
        case 'plain':
            return strip_tags($html_content);
        case 'markdown':
            return convertHtmlToMarkdown($html_content);
        case 'latex':
            return convertHtmlToLatex($html_content);
        default:
            return $html_content;
    }
}

/**
 * Basic HTML to Markdown conversion
 * 
 * @param string $html HTML content
 * @return string Markdown content
 */
function convertHtmlToMarkdown($html) {
    // Basic conversion patterns
    $patterns = [
        '/<h1[^>]*>(.*?)<\/h1>/i' => '# $1',
        '/<h2[^>]*>(.*?)<\/h2>/i' => '## $1',
        '/<h3[^>]*>(.*?)<\/h3>/i' => '### $1',
        '/<strong[^>]*>(.*?)<\/strong>/i' => '**$1**',
        '/<b[^>]*>(.*?)<\/b>/i' => '**$1**',
        '/<em[^>]*>(.*?)<\/em>/i' => '*$1*',
        '/<i[^>]*>(.*?)<\/i>/i' => '*$1*',
        '/<p[^>]*>(.*?)<\/p>/i' => '$1' . "\n\n",
        '/<br\s*\/?>/i' => "\n",
        '/<ul[^>]*>(.*?)<\/ul>/is' => '$1',
        '/<li[^>]*>(.*?)<\/li>/i' => '- $1' . "\n"
    ];
    
    foreach ($patterns as $pattern => $replacement) {
        $html = preg_replace($pattern, $replacement, $html);
    }
    
    return strip_tags($html);
}

/**
 * Basic HTML to LaTeX conversion
 * 
 * @param string $html HTML content
 * @return string LaTeX content
 */
function convertHtmlToLatex($html) {
    // Basic conversion patterns for LaTeX
    $patterns = [
        '/<h1[^>]*>(.*?)<\/h1>/i' => '\section{$1}',
        '/<h2[^>]*>(.*?)<\/h2>/i' => '\subsection{$1}',
        '/<h3[^>]*>(.*?)<\/h3>/i' => '\subsubsection{$1}',
        '/<strong[^>]*>(.*?)<\/strong>/i' => '\textbf{$1}',
        '/<b[^>]*>(.*?)<\/b>/i' => '\textbf{$1}',
        '/<em[^>]*>(.*?)<\/em>/i' => '\textit{$1}',
        '/<i[^>]*>(.*?)<\/i>/i' => '\textit{$1}',
        '/<p[^>]*>(.*?)<\/p>/i' => '$1' . "\n\n"
    ];
    
    foreach ($patterns as $pattern => $replacement) {
        $html = preg_replace($pattern, $replacement, $html);
    }
    
    return strip_tags($html);
}
?>