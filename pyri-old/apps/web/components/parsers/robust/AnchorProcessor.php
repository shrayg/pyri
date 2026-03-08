<?php

/**
 * AnchorProcessor - Handle all anchor and link processing
 * Based on Okular's _handle_anchors approach for robust cross-reference resolution
 */
class AnchorProcessor
{
    private $sectionMap = [];      // section_name => block_position
    private $linkMap = [];         // href => [title, target, source]
    private $anchorRegistry = [];  // all anchors for validation
    private $fileToChapterMap = []; // file => chapter_index
    private $chapterBlockOffsets = []; // chapter_index => starting_block_position
    private $processedAnchors = []; // Track processed anchors to avoid duplicates
    private $pageAnchors = [];     // Track detected page anchors for page-based annotation matching
    
    /**
     * Process anchors in content following Okular pattern
     * This is the main entry point for anchor processing
     */
    public function processAnchors(string $content, string $sourceFile, int $chapterIndex = 0): string
    {
        // Register the file to chapter mapping
        $this->fileToChapterMap[$sourceFile] = $chapterIndex;
        
        // Calculate block offset for this chapter
        if (!isset($this->chapterBlockOffsets[$chapterIndex])) {
            $this->chapterBlockOffsets[$chapterIndex] = count($this->sectionMap);
        }
        
        // Extract section name from file
        $sectionName = $this->extractSectionName($sourceFile);
        
        // Register this section with its position
        $this->registerSection($sectionName, $chapterIndex);
        
        // Process all anchors in the content
        $content = $this->processInternalAnchors($content, $sourceFile, $chapterIndex);
        
        // Process epub:type anchors (common in modern EPUBs)
        $content = $this->processEpubTypeAnchors($content, $sourceFile, $chapterIndex);
        
        // Process id attributes as potential anchor targets
        $content = $this->processIdAnchors($content, $sourceFile, $chapterIndex);
        
        // Process heading anchors for TOC
        $content = $this->processHeadingAnchors($content, $sourceFile, $chapterIndex);
        
        return $content;
    }
    
    /**
     * Register a section for anchor mapping
     */
    public function registerSection(string $name, int $position): void
    {
        $this->sectionMap[$name] = $position;
        
        // Also register without extension
        $nameWithoutExt = preg_replace('/\.(x?html?|xml)$/i', '', $name);
        if ($nameWithoutExt !== $name) {
            $this->sectionMap[$nameWithoutExt] = $position;
        }
    }
    
    /**
     * Process internal anchors following Okular's approach
     */
    private function processInternalAnchors(string $content, string $sourceFile, int $chapterIndex): string
    {
        // Pattern to match anchor tags with href
        $pattern = '/<\s*a\s+([^>]*\s+)?href\s*=\s*["\']([^"\']*)["\']([^>]*)>/i';
        
        $content = preg_replace_callback($pattern, function($matches) use ($sourceFile, $chapterIndex) {
            $preAttrs = $matches[1] ?? '';
            $href = $matches[2];
            $postAttrs = $matches[3] ?? '';
            
            // Skip external links
            if (preg_match('/^(https?:|mailto:|ftp:)/i', $href)) {
                return $matches[0];
            }
            
            // Process the href
            $processedHref = $this->processHref($href, $sourceFile, $chapterIndex);
            
            // Store original href as data attributes for JavaScript handling
            $dataAttrs = '';
            if ($href !== $processedHref) {
                $originalParts = $this->parseHref($href, $sourceFile);
                if ($originalParts['file']) {
                    $dataAttrs .= ' data-epub-source="' . htmlspecialchars($originalParts['file']) . '"';
                }
                if ($originalParts['anchor']) {
                    $dataAttrs .= ' data-anchor="' . htmlspecialchars($originalParts['anchor']) . '"';
                }
                $dataAttrs .= ' class="epub-internal-link"';
            }
            
            return '<a ' . $preAttrs . 'href="' . $processedHref . '"' . $dataAttrs . $postAttrs . '>';
        }, $content);
        
        return $content;
    }
    
    /**
     * Process epub:type anchors (e.g., noteref, footnote)
     */
    private function processEpubTypeAnchors(string $content, string $sourceFile, int $chapterIndex): string
    {
        // Pattern for epub:type attributes
        $pattern = '/<\s*a\s+([^>]*\s+)?epub:type\s*=\s*["\']([^"\']*)["\']([^>]*)>/i';
        
        $content = preg_replace_callback($pattern, function($matches) use ($sourceFile, $chapterIndex) {
            $fullTag = $matches[0];
            $epubType = $matches[2];
            
            // Check if this is a noteref or similar
            if (strpos($epubType, 'noteref') !== false || strpos($epubType, 'footnote') !== false) {
                // Extract href if present
                if (preg_match('/href\s*=\s*["\']([^"\']*)["\']/', $fullTag, $hrefMatch)) {
                    $href = $hrefMatch[1];
                    $processedHref = $this->processHref($href, $sourceFile, $chapterIndex);
                    
                    // Add data attributes for JavaScript handling
                    $originalParts = $this->parseHref($href, $sourceFile);
                    $dataAttrs = '';
                    if ($originalParts['file']) {
                        $dataAttrs .= ' data-epub-source="' . htmlspecialchars($originalParts['file']) . '"';
                    }
                    if ($originalParts['anchor']) {
                        $dataAttrs .= ' data-anchor="' . htmlspecialchars($originalParts['anchor']) . '"';
                    }
                    
                    // Replace href and add attributes
                    $fullTag = preg_replace(
                        '/href\s*=\s*["\'][^"\']*["\']/',
                        'href="' . $processedHref . '"' . $dataAttrs,
                        $fullTag
                    );
                    
                    // Ensure epub-internal-link class
                    if (strpos($fullTag, 'class=') === false) {
                        $fullTag = str_replace('>', ' class="epub-internal-link">', $fullTag);
                    } else {
                        $fullTag = preg_replace(
                            '/class\s*=\s*["\']([^"\']*)["\']/',
                            'class="$1 epub-internal-link"',
                            $fullTag
                        );
                    }
                }
            }
            
            return $fullTag;
        }, $content);
        
        return $content;
    }
    
    /**
     * Process id attributes as anchor targets
     * Enhanced to detect page number patterns and add data-page-number attribute
     */
    private function processIdAnchors(string $content, string $sourceFile, int $chapterIndex): string
    {
        // Page number detection patterns (in priority order)
        $pagePatterns = [
            '/^p-?(\d+)$/i',         // Pattern 1: Kindle direct (p1, p36, p-1, p-36)
            '/^pg_?(\d+)$/i',        // Pattern 2: Commercial pg (pg_10, pg10)
            '/^page_?(\d+)$/i',      // Pattern 3: page with optional underscore (page_10, page001)
            '/^page\s+(\d+)$/i',     // Pattern 4: Gutenberg with space (page 10)
            '/^np-(\d+)$/i',         // Pattern 5: Gutenberg "number page" (np-1, np-146)
            '/^link\d+-(\d+)$/i',    // Pattern 6: Gutenberg chapter-page (link10-107, link11-121)
            '/^filepos(\d+)$/i',     // Pattern 7: Google Play Books (filepos19627)
        ];

        // Find all elements with id attributes
        $pattern = '/(<[^>]+\s+)id\s*=\s*["\']([^"\']+)["\']([^>]*>)/i';

        $content = preg_replace_callback($pattern, function($matches) use ($sourceFile, $chapterIndex, $pagePatterns) {
            $preTag = $matches[1];
            $id = $matches[2];
            $postTag = $matches[3];

            // Register this anchor in multiple formats for flexible lookup
            $this->registerAnchor($id, $chapterIndex);
            $anchorKey = $sourceFile . '#' . $id;
            if (!isset($this->anchorRegistry[$anchorKey])) {
                $this->anchorRegistry[$anchorKey] = [
                    'chapter' => $chapterIndex,
                    'id' => $id,
                    'file' => $sourceFile
                ];
            }

            // Create a unique anchor for this chapter
            $uniqueAnchor = 'chapter_' . $chapterIndex . '_' . $id;

            // Check if this ID represents a page number
            $pageNumber = null;
            $pagePattern = null;
            foreach ($pagePatterns as $pattern) {
                if (preg_match($pattern, $id, $pageMatch)) {
                    $pageNumber = (int)$pageMatch[1];
                    $pagePattern = $this->getPagePatternName($pattern);
                    break; // Use first matching pattern (priority order)
                }
            }

            // Build data attributes
            $dataAttrs = ' data-chapter-anchor="' . $uniqueAnchor . '"';
            if ($pageNumber !== null) {
                $dataAttrs .= ' data-page-number="' . $pageNumber . '"';
                $dataAttrs .= ' data-page-pattern="' . $pagePattern . '"';

                // Track page anchors for later extraction
                $this->registerPageAnchor($pageNumber, $chapterIndex, $id, $pagePattern, $sourceFile);
            }

            // Keep original id and add data attributes for mapping
            return $preTag . 'id="' . $id . '"' . $dataAttrs . $postTag;
        }, $content);

        return $content;
    }
    
    /**
     * Process heading anchors for TOC navigation
     */
    private function processHeadingAnchors(string $content, string $sourceFile, int $chapterIndex): string
    {
        // Process h1-h6 tags
        $pattern = '/<(h[1-6])(\s+[^>]*)?>(.*?)<\/\1>/is';
        
        $headingCount = 0;
        $content = preg_replace_callback($pattern, function($matches) use ($sourceFile, $chapterIndex, &$headingCount) {
            $tag = $matches[1];
            $attrs = $matches[2] ?? '';
            $text = $matches[3];
            
            // Check if already has an id
            if (!preg_match('/\bid\s*=/', $attrs)) {
                $headingCount++;
                $id = 'heading_' . $chapterIndex . '_' . $headingCount;
                
                // Register this heading anchor
                $anchorKey = $sourceFile . '#' . $id;
                $this->anchorRegistry[$anchorKey] = [
                    'chapter' => $chapterIndex,
                    'id' => $id,
                    'file' => $sourceFile,
                    'title' => strip_tags($text)
                ];
                
                $attrs .= ' id="' . $id . '"';
            }
            
            return '<' . $tag . $attrs . '>' . $text . '</' . $tag . '>';
        }, $content);
        
        return $content;
    }
    
    /**
     * Process href to resolve internal links
     */
    private function processHref(string $href, string $sourceFile, int $chapterIndex): string
    {
        // Parse the href
        $parts = $this->parseHref($href, $sourceFile);
        
        // For hash-only links, use direct anchor (within same chapter)
        if ($parts['anchor'] && !$parts['file']) {
            return '#' . $parts['anchor'];
        }
        
        // For file + anchor links (cross-chapter references)
        if ($parts['file'] && $parts['anchor']) {
            // Find which chapter contains the target file
            $targetChapter = $this->findChapterForFile($parts['file']);
            if ($targetChapter !== null) {
                // For Gutenberg EPUBs, navigate to the chapter that contains the file
                // The specific anchor within that chapter is less important than getting to the right chapter
                return '#chapter-anchor-' . $targetChapter;
            }
            // Fallback: use the original anchor if we can't find the chapter
            return '#' . $parts['anchor'];
        }
        
        // For file-only links
        if ($parts['file'] && !$parts['anchor']) {
            $targetChapter = $this->findChapterForFile($parts['file']);
            if ($targetChapter !== null) {
                return '#chapter-anchor-' . $targetChapter;
            }
        }
        
        // Default: return as hash link to be handled by JavaScript
        return '#';
    }
    
    /**
     * Parse href into components
     */
    private function parseHref(string $href, string $sourceFile): array
    {
        $result = [
            'file' => null,
            'anchor' => null,
            'original' => $href
        ];
        
        // Handle hash-only links
        if (strpos($href, '#') === 0) {
            $result['anchor'] = substr($href, 1);
            return $result;
        }
        
        // Split by hash
        $parts = explode('#', $href, 2);
        $filePart = $parts[0];
        $result['anchor'] = isset($parts[1]) ? $parts[1] : null;
        
        // Resolve relative paths
        if ($filePart) {
            if (strpos($filePart, '../') === 0) {
                // Go up one directory
                $sourceDir = dirname($sourceFile);
                $filePart = substr($filePart, 3);
                if ($sourceDir !== '.') {
                    $result['file'] = dirname($sourceDir) . '/' . $filePart;
                } else {
                    $result['file'] = $filePart;
                }
            } elseif (strpos($filePart, './') === 0) {
                // Same directory
                $sourceDir = dirname($sourceFile);
                $filePart = substr($filePart, 2);
                if ($sourceDir !== '.') {
                    $result['file'] = $sourceDir . '/' . $filePart;
                } else {
                    $result['file'] = $filePart;
                }
            } elseif (strpos($filePart, '/') === false) {
                // Relative to current directory
                $sourceDir = dirname($sourceFile);
                if ($sourceDir !== '.') {
                    $result['file'] = $sourceDir . '/' . $filePart;
                } else {
                    $result['file'] = $filePart;
                }
            } else {
                // Absolute or already resolved
                $result['file'] = $filePart;
            }
            
            // Normalize path
            $result['file'] = $this->normalizePath($result['file']);
        }
        
        return $result;
    }
    
    /**
     * Find chapter index for a file
     */
    private function findChapterForFile(string $file): ?int
    {
        // Direct match
        if (isset($this->fileToChapterMap[$file])) {
            return $this->fileToChapterMap[$file];
        }
        
        // Try without directory
        $basename = basename($file);
        foreach ($this->fileToChapterMap as $registeredFile => $chapter) {
            if (basename($registeredFile) === $basename) {
                return $chapter;
            }
        }
        
        // Try matching by section name
        $sectionName = $this->extractSectionName($file);
        if (isset($this->sectionMap[$sectionName])) {
            return $this->sectionMap[$sectionName];
        }
        
        return null;
    }
    
    /**
     * Extract section name from file path
     */
    private function extractSectionName(string $file): string
    {
        $basename = basename($file);
        // Remove extension
        $basename = preg_replace('/\.(x?html?|xml)$/i', '', $basename);
        return $basename;
    }
    
    /**
     * Normalize file path
     */
    private function normalizePath(string $path): string
    {
        $parts = explode('/', $path);
        $normalized = [];
        
        foreach ($parts as $part) {
            if ($part === '..') {
                array_pop($normalized);
            } elseif ($part !== '.' && $part !== '') {
                $normalized[] = $part;
            }
        }
        
        return implode('/', $normalized);
    }
    
    /**
     * Resolve all internal links in final pass
     */
    public function resolveInternalLinks(string $html): string
    {
        // Memory optimization: skip processing if content is too large
        if (strlen($html) > 50000000) { // 50MB limit
            flog(LEVEL_WARNING, "Content too large for link resolution, skipping internal link processing");
            return $html;
        }

        // This is called after all content is processed
        // It handles any remaining unresolved links

        // Process data-epub-source and data-anchor attributes
        $pattern = '/<a\s+[^>]*data-epub-source="([^"]+)"[^>]*data-anchor="([^"]+)"[^>]*>/i';

        $html = preg_replace_callback($pattern, function($matches) {
            $fullTag = $matches[0];
            $sourceFile = html_entity_decode($matches[1]);
            $anchor = html_entity_decode($matches[2]);

            // Find the target chapter
            $targetChapter = $this->findChapterForFile($sourceFile);

            if ($targetChapter !== null) {
                $newHref = '#chapter-anchor-' . $targetChapter;

                // Replace the href - use simpler chapter navigation
                $fullTag = preg_replace(
                    '/href="[^"]*"/',
                    'href="' . $newHref . '"',
                    $fullTag
                );
            }

            return $fullTag;
        }, $html);

        return $html;
    }
    
    /**
     * Generate anchor targets for all registered anchors
     */
    public function generateAnchorTargets(): array
    {
        return $this->anchorRegistry;
    }
    
    /**
     * Get anchors for a specific section
     */
    public function getAnchorsForSection(string $section): array
    {
        $anchors = [];
        
        foreach ($this->anchorRegistry as $key => $anchor) {
            // Handle both integer values (from registerAnchor) and array values (from processIdAnchors)
            if (is_array($anchor) && isset($anchor['file']) && $anchor['file'] === $section) {
                $anchors[] = $anchor;
            }
        }
        
        return $anchors;
    }
    
    /**
     * Get the complete link map
     */
    public function getLinkMap(): array
    {
        return $this->linkMap;
    }
    
    /**
     * Get the section map
     */
    public function getSectionMap(): array
    {
        return $this->sectionMap;
    }
    
    /**
     * Register file to chapter mapping (external method for pre-building)
     */
    public function registerFileToChapter(string $file, int $chapterIndex): void
    {
        $this->fileToChapterMap[$file] = $chapterIndex;
        
        // Also register basename for matching
        $basename = basename($file);
        if ($basename !== $file) {
            $this->fileToChapterMap[$basename] = $chapterIndex;
        }
        
        // Register section as well
        $sectionName = $this->extractSectionName($file);
        $this->registerSection($sectionName, $chapterIndex);
        
        flog(LEVEL_DEBUG, "Registered file '$file' to chapter $chapterIndex");
    }

    /**
     * Check if anchor exists in the registry
     */
    private function anchorExists(string $anchor): bool
    {
        return isset($this->anchorRegistry[$anchor]);
    }
    
    /**
     * Register an anchor for later validation
     */
    private function registerAnchor(string $anchor, int $chapterIndex): void
    {
        $this->anchorRegistry[$anchor] = $chapterIndex;
    }

    /**
     * Get file to chapter mapping
     */
    public function getFileToChapterMap(): array
    {
        return $this->fileToChapterMap;
    }

    /**
     * Pre-register all EPUB files with their final chapter destinations
     * This ensures all anchors from all source files are properly mapped
     */
    public function preRegisterAllFiles($analyzer, array $fileToChapterMapping): void
    {
        flog(LEVEL_DEBUG, "Pre-registering " . count($fileToChapterMapping) . " files for anchor processing");

        foreach ($fileToChapterMapping as $sourceFile => $chapterIndex) {
            $this->registerFileToChapter($sourceFile, $chapterIndex);

            // Get content from analyzer and scan for anchors
            try {
                $content = $analyzer->getContent($sourceFile);
                if ($content) {
                    $this->preProcessAnchorsFromContent($content, $sourceFile, $chapterIndex);
                    flog(LEVEL_DEBUG, "Pre-processed anchors from file: $sourceFile -> chapter $chapterIndex");
                }
            } catch (Exception $e) {
                flog(LEVEL_WARNING, "Could not get content for file $sourceFile: " . $e->getMessage());
            }
        }
    }

    /**
     * Pre-process anchors from content to register them early
     */
    private function preProcessAnchorsFromContent(string $content, string $sourceFile, int $chapterIndex): void
    {
        // Find all anchor IDs in the content and register them
        if (preg_match_all('/<[^>]+\s+id="([^"]+)"/', $content, $matches)) {
            foreach ($matches[1] as $anchorId) {
                $this->registerAnchor($anchorId, $chapterIndex);
                $anchorKey = $sourceFile . '#' . $anchorId;
                $this->anchorRegistry[$anchorKey] = [
                    'chapter' => $chapterIndex,
                    'id' => $anchorId,
                    'file' => $sourceFile
                ];

                flog(LEVEL_DEBUG, "Pre-registered anchor '$anchorId' from file '$sourceFile' to chapter $chapterIndex");
            }
        }
    }

    /**
     * Register a detected page anchor for page-based annotation matching
     *
     * @param int $pageNumber The detected page number
     * @param int $chapterIndex The chapter this page appears in
     * @param string $anchorId The original anchor ID (e.g., 'p1', 'filepos19627')
     * @param string $pattern The pattern type that matched
     * @param string $sourceFile The source file containing this anchor
     */
    private function registerPageAnchor(int $pageNumber, int $chapterIndex, string $anchorId, string $pattern, string $sourceFile): void
    {
        // Only register each page number once (first occurrence)
        if (!isset($this->pageAnchors[$pageNumber])) {
            $this->pageAnchors[$pageNumber] = [
                'page_number' => $pageNumber,
                'chapter' => $chapterIndex,
                'anchor_id' => $anchorId,
                'pattern' => $pattern,
                'source_file' => $sourceFile
            ];

            if (function_exists('flog')) {
                flog(LEVEL_DEBUG, "Registered page {$pageNumber} (pattern: {$pattern}, anchor: {$anchorId}, chapter: {$chapterIndex})", 'parsing');
            }
        }
    }

    /**
     * Get all detected page anchors (sorted by page number)
     * Used by RobustEpubParser to build page_ranges JSON
     *
     * @return array Array of page anchor data with keys: page_number, chapter, anchor_id, pattern, source_file
     */
    public function getPageAnchors(): array
    {
        ksort($this->pageAnchors); // Sort by page number
        return array_values($this->pageAnchors);
    }

    /**
     * Get pattern name from regex pattern for data-page-pattern attribute
     *
     * @param string $pattern The regex pattern that matched
     * @return string Human-readable pattern name
     */
    private function getPagePatternName(string $pattern): string
    {
        $patternMap = [
            '/^p-?(\d+)$/i' => 'kindle_direct',
            '/^pg_?(\d+)$/i' => 'commercial_pg',
            '/^page_?(\d+)$/i' => 'gutenberg_page',
            '/^page\s+(\d+)$/i' => 'gutenberg_page_space',
            '/^np-(\d+)$/i' => 'gutenberg_np',
            '/^link\d+-(\d+)$/i' => 'gutenberg_link',
            '/^filepos(\d+)$/i' => 'google_play_filepos',
        ];

        return $patternMap[$pattern] ?? 'unknown';
    }

    /**
     * Check if detected pages use the filepos pattern (requires INDEX mapping)
     *
     * @return bool True if pages use filepos pattern
     */
    public function hasFilePosPattern(): bool
    {
        if (empty($this->pageAnchors)) {
            return false;
        }

        $firstPage = reset($this->pageAnchors);
        return $firstPage['pattern'] === 'google_play_filepos';
    }
}