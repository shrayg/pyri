<?php

/**
 * HTMLNormalizer - Ensure consistent HTML output
 * Normalizes EPUB HTML content for database storage and frontend display
 */
class HTMLNormalizer
{
    private $maxChunkSize = 500000; // 500KB default max size per chunk
    private $preserveTags = ['a', 'abbr', 'b', 'blockquote', 'br', 'cite', 'code', 'dd', 'del', 
                            'div', 'dl', 'dt', 'em', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 
                            'hr', 'i', 'img', 'ins', 'li', 'mark', 'ol', 'p', 'pre', 'q', 
                            's', 'small', 'span', 'strong', 'sub', 'sup', 'table', 'tbody', 
                            'td', 'tfoot', 'th', 'thead', 'tr', 'u', 'ul'];
    private $problematicTags = ['section', 'article', 'aside', 'nav', 'header', 'footer', 'main'];
    
    public function __construct(int $maxChunkSize = null)
    {
        if ($maxChunkSize !== null) {
            $this->maxChunkSize = $maxChunkSize;
        }
    }
    
    /**
     * Main normalization method
     */
    public function normalize(string $content): string
    {
        // Remove MS Word/Office XML garbage (must be first)
        $content = $this->removeMSWordXML($content);

        // Scope CSS styles to prevent them from affecting the whole page
        $content = $this->scopeStyleTags($content);

        // Remove problematic tags (following Okular pattern)
        $content = $this->removeProblematicTags($content);

        // Normalize headings hierarchy
        $content = $this->normalizeHeadings($content);

        // Clean up whitespace
        $content = $this->cleanupWhitespace($content);

        // Ensure valid XHTML
        $content = $this->ensureValidXHTML($content);

        // Remove empty paragraphs and divs
        $content = $this->removeEmptyElements($content);

        // Normalize quotes and special characters
        $content = $this->normalizeSpecialCharacters($content);

        return $content;
    }
    
    /**
     * Scope style tags to prevent them from affecting the whole page
     * This prefixes CSS selectors with a container class to isolate styles
     */
    public function scopeStyleTags(string $content): string
    {
        // Find all style tags
        preg_match_all('/<style[^>]*>(.*?)<\/style>/is', $content, $matches);

        if (empty($matches[0])) {
            return $content;
        }

        foreach ($matches[0] as $index => $fullMatch) {
            $cssContent = $matches[1][$index];

            // First, remove any styles that target html or body directly
            // These are the most problematic as they affect the entire page
            $cssContent = preg_replace('/\b(html|body)\s*\{[^}]*\}/i', '', $cssContent);

            // For remaining styles, prefix them with .book-content
            // This ensures styles only apply within the book content area
            $scopedCss = $this->prefixCssSelectors($cssContent, '.book-content');

            // Replace the original style tag with the scoped version
            if ($scopedCss !== $cssContent) {
                $newStyleTag = '<style type="text/css">' . $scopedCss . '</style>';
                $content = str_replace($fullMatch, $newStyleTag, $content);
            } else if (empty(trim($cssContent))) {
                // Remove empty style tags
                $content = str_replace($fullMatch, '', $content);
            }
        }

        return $content;
    }

    /**
     * Prefix CSS selectors with a parent selector to scope them
     */
    private function prefixCssSelectors(string $css, string $prefix): string
    {
        // Remove comments from CSS to simplify processing
        $css = preg_replace('/\/\*.*?\*\//s', '', $css);

        // Split CSS into rules
        preg_match_all('/([^{]+)\s*\{([^}]+)\}/s', $css, $rules, PREG_SET_ORDER);

        $scopedCss = '';
        foreach ($rules as $rule) {
            $selectors = $rule[1];
            $properties = $rule[2];

            // Skip @rules (like @font-face, @media)
            if (strpos(trim($selectors), '@') === 0) {
                $scopedCss .= $selectors . '{' . $properties . '}';
                continue;
            }

            // Split multiple selectors
            $selectorList = explode(',', $selectors);
            $scopedSelectors = [];

            foreach ($selectorList as $selector) {
                $selector = trim($selector);

                // Skip html and body selectors entirely
                if (preg_match('/^\s*(html|body)\s*$/i', $selector)) {
                    continue;
                }

                // Skip if already prefixed
                if (strpos($selector, $prefix) === 0) {
                    $scopedSelectors[] = $selector;
                } else {
                    // Add prefix to the selector
                    $scopedSelectors[] = $prefix . ' ' . $selector;
                }
            }

            // Only add the rule if we have valid selectors
            if (!empty($scopedSelectors)) {
                $scopedCss .= implode(', ', $scopedSelectors) . ' { ' . $properties . ' } ';
            }
        }

        return $scopedCss;
    }

    /**
     * Remove problematic tags (section, custom tags) following Okular approach
     */
    public function removeProblematicTags(string $content): string
    {
        foreach ($this->problematicTags as $tag) {
            // Remove opening and closing tags but keep content
            $content = preg_replace('/<\/?'.$tag.'[^>]*>/i', '', $content);
        }
        
        // Remove link tags entirely (stylesheets, favicons, etc.) - they don't work in our context
        // and cause console errors
        $content = preg_replace('/<link[^>]*>/i', '', $content);
        
        // Remove custom/unknown tags but preserve content
        $content = preg_replace('/<\/?(epub:[^>\s]+)[^>]*>/i', '', $content);
        
        // Remove namespaced attributes
        $content = preg_replace('/\s+epub:[^=]+=("[^"]*"|\'[^\']*\')/i', '', $content);
        
        return $content;
    }
    
    /**
     * Normalize heading hierarchy to ensure proper h1-h6 structure
     */
    public function normalizeHeadings(string $content): string
    {
        // Extract all headings
        preg_match_all('/<(h[1-6])([^>]*)>(.*?)<\/\1>/is', $content, $matches, PREG_SET_ORDER);
        
        if (empty($matches)) {
            return $content;
        }
        
        // Analyze heading levels
        $levels = [];
        foreach ($matches as $match) {
            $level = (int)substr($match[1], 1);
            $levels[] = $level;
        }
        
        // Find minimum level
        $minLevel = min($levels);
        
        // If minimum is not 1, adjust all headings
        if ($minLevel > 1) {
            $adjustment = $minLevel - 1;
            
            foreach ($matches as $match) {
                $oldTag = $match[1];
                $oldLevel = (int)substr($oldTag, 1);
                $newLevel = max(1, $oldLevel - $adjustment);
                $newTag = 'h' . $newLevel;
                
                if ($oldTag !== $newTag) {
                    $oldPattern = '/<' . $oldTag . '([^>]*)>(.*?)<\/' . $oldTag . '>/is';
                    $replacement = '<' . $newTag . '$1>$2</' . $newTag . '>';
                    $content = preg_replace($oldPattern, $replacement, $content);
                }
            }
        }
        
        return $content;
    }
    
    /**
     * Clean up whitespace
     */
    public function cleanupWhitespace(string $content): string
    {
        // Remove excessive line breaks
        $content = preg_replace('/(\r\n|\r|\n){3,}/', "\n\n", $content);
        
        // Remove spaces before/after block-level tags only
        // Preserve spaces around inline tags like <em>, <i>, <strong>, <b>, <span>, <a>
        $blockTags = 'div|p|h[1-6]|section|article|header|footer|nav|aside|main|ul|ol|li|blockquote|pre|table|tr|td|th|form';
        $content = preg_replace('/\s*(<(?:' . $blockTags . ')[^>]*>)\s*/si', '$1', $content);
        $content = preg_replace('/\s*(<\/(?:' . $blockTags . ')>)\s*/si', '$1', $content);

        // For inline tags, only trim excessive spaces (keep single spaces)
        $inlineTags = 'em|i|strong|b|span|a|code|small|sub|sup|u|strike|del|ins';
        $content = preg_replace('/\s{2,}(<(?:' . $inlineTags . ')[^>]*>)/si', ' $1', $content);
        $content = preg_replace('/(<\/(?:' . $inlineTags . ')>)\s{2,}/si', '$1 ', $content);

        // Ensure space between closing inline tag and following text
        $content = preg_replace('/(<\/(?:' . $inlineTags . ')>)([A-Za-z0-9])/s', '$1 $2', $content);

        // Ensure space between text and opening inline tag
        $content = preg_replace('/([A-Za-z0-9])(<(?:' . $inlineTags . ')[^>]*>)/s', '$1 $2', $content);
        
        // Remove multiple spaces
        $content = preg_replace('/[ \t]+/', ' ', $content);
        
        // Trim lines
        $lines = explode("\n", $content);
        $lines = array_map('trim', $lines);
        $content = implode("\n", $lines);
        
        // Remove empty lines
        $content = preg_replace('/^\s*$/m', '', $content);
        $content = preg_replace('/\n{2,}/', "\n", $content);
        
        return trim($content);
    }
    
    /**
     * Ensure valid XHTML
     */
    public function ensureValidXHTML(string $content): string
    {
        // Skip DOMDocument processing for large content with base64 images
        // DOMDocument can fail silently with very large base64 data URIs
        if (strlen($content) > 1000000 && strpos($content, 'data:image') !== false) {
            flog(LEVEL_DEBUG, "Skipping DOMDocument XHTML validation for large base64 content (" . strlen($content) . " bytes)");
            
            // Apply basic fixes without DOMDocument
            $content = preg_replace('/<(img|br|hr|input|meta|link)([^>]*)\/>/', '<$1$2 />', $content);
            
            // Ensure img tags have alt attribute
            $content = preg_replace_callback('/<img\s+([^>]+)>/i', function($matches) {
                if (strpos($matches[1], 'alt=') === false) {
                    return '<img ' . $matches[1] . ' alt="">';
                }
                return $matches[0];
            }, $content);
            
            return $content;
        }
        
        // Store original content in case DOMDocument fails
        $originalContent = $content;
        
        // Use DOMDocument to parse and fix HTML for normal-sized content
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = false;
        
        // Suppress warnings for malformed HTML
        $internalErrors = libxml_use_internal_errors(true);
        
        // Wrap content to ensure proper parsing
        $wrappedContent = '<?xml version="1.0" encoding="UTF-8"?>' .
                         '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" ' .
                         '"http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">' .
                         '<html xmlns="http://www.w3.org/1999/xhtml"><head><meta charset="UTF-8"/></head><body>' .
                         $content . '</body></html>';
        
        // Load HTML
        if (@$dom->loadHTML($wrappedContent, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD)) {
            // Extract body content
            $body = $dom->getElementsByTagName('body')->item(0);
            
            if ($body) {
                $processedContent = '';
                foreach ($body->childNodes as $child) {
                    $processedContent .= $dom->saveHTML($child);
                }
                
                // If DOMDocument silently failed (content became empty), restore original
                if (strlen($processedContent) === 0 && strlen($originalContent) > 0) {
                    flog(LEVEL_WARNING, "DOMDocument processing resulted in empty content, restoring original");
                    $content = $originalContent;
                } else {
                    $content = $processedContent;
                }
            }
        } else {
            // DOMDocument failed completely, restore original
            flog(LEVEL_WARNING, "DOMDocument loadHTML failed, restoring original content");
            $content = $originalContent;
        }
        
        // Restore error handling
        libxml_use_internal_errors($internalErrors);
        
        // Fix self-closing tags
        $content = preg_replace('/<(img|br|hr|input|meta|link)([^>]*)\/>/', '<$1$2 />', $content);
        
        // Ensure img tags have alt attribute
        $content = preg_replace_callback('/<img\s+([^>]+)>/i', function($matches) {
            if (strpos($matches[1], 'alt=') === false) {
                return '<img ' . $matches[1] . ' alt="">';
            }
            return $matches[0];
        }, $content);
        
        return $content;
    }
    
    /**
     * Split content into chunks for database storage
     */
    public function splitIntoChunks(string $content, int $maxSize = null): array
    {
        if ($maxSize === null) {
            $maxSize = $this->maxChunkSize;
        }
        
        // If content is small enough, return as single chunk
        if (strlen($content) <= $maxSize) {
            return [$content];
        }
        
        $chunks = [];
        $currentChunk = '';
        
        // Try to split by paragraphs first
        $paragraphs = preg_split('/(<\/p>|<\/div>|<\/h[1-6]>)/i', $content, -1, PREG_SPLIT_DELIM_CAPTURE);
        
        foreach ($paragraphs as $i => $paragraph) {
            // Add closing tag back if it's a delimiter
            if ($i > 0 && preg_match('/<\/(p|div|h[1-6])>/i', $paragraphs[$i-1])) {
                $paragraph = $paragraphs[$i-1] . $paragraph;
            }
            
            // Check if adding this paragraph would exceed limit
            if (strlen($currentChunk) + strlen($paragraph) > $maxSize) {
                if (!empty($currentChunk)) {
                    $chunks[] = $currentChunk;
                    $currentChunk = '';
                }
                
                // If single paragraph is too large, split it
                if (strlen($paragraph) > $maxSize) {
                    $subChunks = $this->splitLargeParagraph($paragraph, $maxSize);
                    foreach ($subChunks as $subChunk) {
                        $chunks[] = $subChunk;
                    }
                } else {
                    $currentChunk = $paragraph;
                }
            } else {
                $currentChunk .= $paragraph;
            }
        }
        
        // Add remaining chunk
        if (!empty($currentChunk)) {
            $chunks[] = $currentChunk;
        }
        
        return $chunks;
    }
    
    /**
     * Split a large paragraph that exceeds max size
     */
    private function splitLargeParagraph(string $paragraph, int $maxSize): array
    {
        $chunks = [];
        
        // Try to split by sentences
        $sentences = preg_split('/([.!?]+\s+)/', $paragraph, -1, PREG_SPLIT_DELIM_CAPTURE);
        
        $currentChunk = '';
        foreach ($sentences as $sentence) {
            if (strlen($currentChunk) + strlen($sentence) > $maxSize) {
                if (!empty($currentChunk)) {
                    $chunks[] = $currentChunk;
                    $currentChunk = '';
                }
                
                // If single sentence is too large, do hard split
                if (strlen($sentence) > $maxSize) {
                    while (strlen($sentence) > 0) {
                        $chunks[] = substr($sentence, 0, $maxSize);
                        $sentence = substr($sentence, $maxSize);
                    }
                } else {
                    $currentChunk = $sentence;
                }
            } else {
                $currentChunk .= $sentence;
            }
        }
        
        if (!empty($currentChunk)) {
            $chunks[] = $currentChunk;
        }
        
        return $chunks;
    }
    
    /**
     * Remove empty elements
     */
    private function removeEmptyElements(string $content): string
    {
        // Remove empty paragraphs
        $content = preg_replace('/<p[^>]*>(\s|&nbsp;)*<\/p>/i', '', $content);

        // Remove empty divs
        $content = preg_replace('/<div[^>]*>(\s|&nbsp;)*<\/div>/i', '', $content);
        
        // Remove empty spans (match only whitespace or &nbsp; entities, not single letters)
        $content = preg_replace('/<span[^>]*>(\s|&nbsp;)*<\/span>/i', '', $content);
        
        // Remove multiple consecutive br tags
        $content = preg_replace('/(<br\s*\/?>[\s]*){3,}/i', '<br><br>', $content);
        
        return $content;
    }
    
    /**
     * Normalize special characters
     */
    private function normalizeSpecialCharacters(string $content): string
    {
        // Convert smart quotes to regular quotes
        $content = str_replace(
            ["\u{201C}", "\u{201D}", "\u{2018}", "\u{2019}", "\u{2026}", "\u{2013}", "\u{2014}"],
            ['"', '"', "'", "'", '...', '-', '--'],
            $content
        );
        
        // Convert non-breaking spaces to regular spaces
        $content = str_replace('&nbsp;', ' ', $content);
        $content = str_replace("\xC2\xA0", ' ', $content); // UTF-8 non-breaking space
        
        // Ensure proper UTF-8 encoding
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'auto');
        }
        
        return $content;
    }
    
    /**
     * Add CSS classes for styling
     */
    public function addDefaultClasses(string $content): string
    {
        // Add classes to headings
        for ($i = 1; $i <= 6; $i++) {
            $content = preg_replace(
                '/<h' . $i . '(\s+[^>]*)?>/i',
                '<h' . $i . '$1 class="epub-heading epub-h' . $i . '">',
                $content
            );
        }
        
        // Add class to paragraphs
        $content = preg_replace(
            '/<p(\s+[^>]*)?>/i',
            '<p$1 class="epub-paragraph">',
            $content
        );
        
        // Add class to images
        $content = preg_replace(
            '/<img(\s+[^>]*)?>/i',
            '<img$1 class="epub-image">',
            $content
        );
        
        return $content;
    }
    
    /**
     * Strip all HTML tags (for plain text extraction)
     */
    public function stripTags(string $content): string
    {
        // Remove script and style content
        $content = preg_replace('/<script[^>]*>.*?<\/script>/is', '', $content);
        $content = preg_replace('/<style[^>]*>.*?<\/style>/is', '', $content);
        
        // Convert br tags to newlines
        $content = preg_replace('/<br\s*\/?>/i', "\n", $content);
        
        // Convert p tags to double newlines
        $content = preg_replace('/<\/p>/i', "\n\n", $content);
        
        // Strip remaining tags
        $content = strip_tags($content);
        
        // Clean up whitespace
        $content = preg_replace('/[ \t]+/', ' ', $content);
        $content = preg_replace('/\n{3,}/', "\n\n", $content);
        
        return trim($content);
    }
    
    /**
     * Remove Microsoft Word/Office XML and formatting garbage
     */
    private function removeMSWordXML(string $content): string
    {
        // Remove MS Word XML declarations and processing instructions
        $content = preg_replace('/<!--\?xml[^>]*\?>/', '', $content);
        
        // Remove MS Word conditional comments (<!--[if ...]--> blocks)
        $content = preg_replace('/<!--\[if[^>]*\]>.*?<!\[endif\]-->/is', '', $content);
        
        // Remove MS Word meta tags
        $content = preg_replace('/<meta[^>]*name=["\']?(ProgId|Generator|Originator)["\']?[^>]*>/i', '', $content);
        
        // Remove MS Word XML namespace blocks
        $content = preg_replace('/<xml[^>]*>.*?<\/xml>/is', '', $content);
        
        // Remove MS Word shapelayout
        $content = preg_replace('/<o:shapelayout[^>]*>.*?<\/o:shapelayout>/is', '', $content);
        
        // Remove MS Word style blocks containing VML and MSO-specific styles
        $content = preg_replace('/<style[^>]*>[\s\S]*?v\\:.*?[\s\S]*?<\/style>/i', '', $content);
        $content = preg_replace('/<style[^>]*>[\s\S]*?mso-.*?[\s\S]*?<\/style>/i', '', $content);
        
        // Remove specific MS Word CSS classes and styles
        $content = preg_replace('/\s*style="[^"]*mso-[^"]*"/i', '', $content);
        $content = preg_replace('/\s*class="[^"]*mso[^"]*"/i', '', $content);
        
        // Clean up MS Word paragraph classes
        $content = str_replace(['class="msonormal"', 'class="msonormal1"'], '', $content);
        
        // Remove MS Word language spans that don't add value
        $content = preg_replace('/<span[^>]*lang=["\'][^"\']*["\'][^>]*>([^<]*)<\/span>/i', '$1', $content);
        
        // Remove calibre classes (common in converted EPUBs)
        $content = preg_replace('/\s*class="calibre\d+"/i', '', $content);
        
        // Remove empty class attributes
        $content = preg_replace('/\s*class=""\s*/i', ' ', $content);
        
        // Clean up wordsection divs but keep the content
        $content = preg_replace('/<div[^>]*class="wordsection"[^>]*>/i', '<div>', $content);
        
        return $content;
    }
}