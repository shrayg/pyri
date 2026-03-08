<?php

/**
 * TOCBuilder - Build consistent TOC from multiple sources
 * Handles duplicate detection and proper anchor mapping
 */
class TOCBuilder
{
    private $tocEntries = [];
    private $flatTOC = [];      // For database storage
    private $nestedTOC = [];    // For hierarchical display
    private $anchorProcessor;
    private $seenTitles = [];   // Track seen titles to avoid duplicates
    private $seenHrefs = [];    // Track seen hrefs to avoid duplicates
    
    public function __construct(AnchorProcessor $anchorProcessor = null)
    {
        $this->anchorProcessor = $anchorProcessor;
    }
    
    /**
     * Add an entry to the TOC
     */
    public function addEntry(string $title, string $href, int $level = 0, int $order = null, array $metadata = []): bool
    {
        // Skip empty titles
        $title = trim($title);
        if (empty($title)) {
            return false;
        }
        
        // Create a unique key for duplicate detection
        $uniqueKey = $this->createUniqueKey($title, $href, $level);
        
        // Check for duplicates
        if ($this->isDuplicate($uniqueKey, $title, $href)) {
            flog(LEVEL_DEBUG, "Skipping duplicate TOC entry: $title ($href)");
            return false;
        }
        
        // Process the href to get chapter and anchor info
        $processedHref = $this->processHref($href);
        
        // Create the entry
        $entry = [
            'title' => $title,
            'original_href' => $href,
            'href' => $processedHref['href'],
            'chapter_index' => $processedHref['chapter'],
            'anchor' => $processedHref['anchor'],
            'level' => $level,
            'order' => $order !== null ? $order : count($this->tocEntries),
            'unique_key' => $uniqueKey
        ];
        
        // Add metadata if provided
        if (!empty($metadata)) {
            $entry = array_merge($entry, $metadata);
        }
        
        // Add to entries
        $this->tocEntries[] = $entry;
        
        // Mark as seen
        $this->seenTitles[$title . '_' . $level] = true;
        $this->seenHrefs[$href] = true;
        
        return true;
    }
    
    /**
     * Build TOC from NAVMAP structure
     */
    public function buildFromNAVMAP(array $navmap): void
    {
        $this->processNavMapItems($navmap, 0);
    }
    
    /**
     * Process NAVMAP items recursively
     */
    private function processNavMapItems(array $items, int $parentLevel = 0): void
    {
        foreach ($items as $index => $item) {
            $title = $item['title'] ?? '';
            $href = $item['href'] ?? '';
            $level = $item['level'] ?? $parentLevel;
            
            // Add the entry
            $this->addEntry($title, $href, $level, null, [
                'id' => $item['id'] ?? null,
                'playOrder' => $item['playOrder'] ?? null
            ]);
            
            // Process children if present
            if (!empty($item['children'])) {
                $this->processNavMapItems($item['children'], $level + 1);
            }
        }
    }
    
    /**
     * Build TOC from GUIDE structure (fallback)
     */
    public function buildFromGuide(array $guide): void
    {
        foreach ($guide as $index => $item) {
            $title = $item['title'] ?? $item['type'] ?? '';
            $href = $item['href'] ?? '';
            
            $this->addEntry($title, $href, 0, $index, [
                'type' => $item['type'] ?? null
            ]);
        }
    }
    
    /**
     * Build TOC from SPINE structure (last resort)
     */
    public function buildFromSpine(array $spine, array $manifest): void
    {
        foreach ($spine as $spineItem) {
            if ($spineItem['linear'] === 'no') {
                continue;
            }
            
            $idref = $spineItem['idref'];
            if (!isset($manifest[$idref])) {
                continue;
            }
            
            $manifestItem = $manifest[$idref];
            $href = $manifestItem['href'];
            $title = $this->generateTitleFromHref($href);
            
            $this->addEntry($title, $href, 0, $spineItem['order']);
        }
    }
    
    /**
     * Build TOC from extracted headings (for Gutenberg books)
     */
    public function buildFromHeadings(array $headings): void
    {
        foreach ($headings as $index => $heading) {
            $this->addEntry(
                $heading['text'],
                $heading['anchor'],
                $heading['level'] - 1, // h1 = level 0, h2 = level 1, etc.
                $index
            );
        }
    }
    
    /**
     * Generate database-ready flat TOC structure
     */
    public function generateDatabaseTOC(): array
    {
        $this->flatTOC = [];
        
        // Sort entries by order
        usort($this->tocEntries, function($a, $b) {
            return $a['order'] <=> $b['order'];
        });
        
        foreach ($this->tocEntries as $entry) {
            // Store the actual anchor name without the # symbol
            $anchorName = isset($entry['anchor']) ? $entry['anchor'] : '';
            if (empty($anchorName) && isset($entry['href'])) {
                // Extract anchor from href by removing the # prefix
                $anchorName = ltrim($entry['href'], '#');
            }

            $this->flatTOC[] = [
                'title' => $entry['title'],
                'anchor' => $anchorName,  // Store just the anchor name, not the full href
                'chapter_index' => $entry['chapter_index'],
                'level' => $entry['level'],
                'order_index' => $entry['order'],
                'original_href' => $entry['original_href']
            ];
        }
        
        return $this->flatTOC;
    }
    
    /**
     * Generate hierarchical HTML TOC structure
     */
    public function generateHTMLTOC(): string
    {
        if (empty($this->tocEntries)) {
            return '';
        }
        
        // Build nested structure
        $this->buildNestedStructure();
        
        // Generate HTML
        return $this->generateHTMLFromNested($this->nestedTOC);
    }
    
    /**
     * Build nested TOC structure from flat entries
     */
    private function buildNestedStructure(): void
    {
        $this->nestedTOC = [];
        $stack = [];
        
        // Sort by order first
        usort($this->tocEntries, function($a, $b) {
            return $a['order'] <=> $b['order'];
        });
        
        foreach ($this->tocEntries as $entry) {
            $level = $entry['level'];
            
            // Pop stack to current level
            while (count($stack) > $level) {
                array_pop($stack);
            }
            
            // Create node
            $node = [
                'data' => $entry,
                'children' => []
            ];
            
            if ($level === 0) {
                // Root level
                $this->nestedTOC[] = &$node;
            } else {
                // Child level
                if (!empty($stack)) {
                    $parent = &$stack[count($stack) - 1];
                    $parent['children'][] = &$node;
                } else {
                    // Orphaned child, add as root
                    $this->nestedTOC[] = &$node;
                }
            }
            
            // Push to stack
            $stack[] = &$node;
            unset($node); // Break reference
        }
    }
    
    /**
     * Generate HTML from nested structure
     */
    private function generateHTMLFromNested(array $nested, int $depth = 0): string
    {
        if (empty($nested)) {
            return '';
        }
        
        $html = '<ul class="toc-level-' . $depth . '">';
        
        foreach ($nested as $node) {
            $entry = $node['data'];
            $html .= '<li>';
            $html .= '<a href="' . htmlspecialchars($entry['href']) . '" ';
            $html .= 'data-chapter="' . $entry['chapter_index'] . '" ';
            
            if ($entry['anchor']) {
                $html .= 'data-anchor="' . htmlspecialchars($entry['anchor']) . '" ';
            }
            
            $html .= 'class="toc-link">';
            $html .= htmlspecialchars($entry['title']);
            $html .= '</a>';
            
            // Add children if present
            if (!empty($node['children'])) {
                $html .= $this->generateHTMLFromNested($node['children'], $depth + 1);
            }
            
            $html .= '</li>';
        }
        
        $html .= '</ul>';
        
        return $html;
    }
    
    /**
     * Create unique key for duplicate detection
     */
    private function createUniqueKey(string $title, string $href, int $level): string
    {
        // Normalize title for comparison
        $normalizedTitle = $this->normalizeTitle($title);
        
        // Parse href to get file and anchor
        $parts = explode('#', $href, 2);
        $file = $parts[0];
        $anchor = isset($parts[1]) ? $parts[1] : '';
        
        // Create key combining normalized elements
        return md5($normalizedTitle . '|' . $file . '|' . $anchor . '|' . $level);
    }
    
    /**
     * Check if entry is a duplicate
     */
    private function isDuplicate(string $uniqueKey, string $title, string $href): bool
    {
        // Check if we've seen this exact combination
        if (isset($this->tocEntries[$uniqueKey])) {
            return true;
        }
        
        // Check for same title at same position (href)
        foreach ($this->tocEntries as $entry) {
            if ($entry['unique_key'] === $uniqueKey) {
                return true;
            }
            
            // Also check for exact title and href match
            if ($entry['title'] === $title && $entry['original_href'] === $href) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Normalize title for comparison
     */
    private function normalizeTitle(string $title): string
    {
        // Remove extra whitespace
        $title = preg_replace('/\s+/', ' ', $title);
        
        // Convert to lowercase for comparison
        $title = strtolower($title);
        
        // Remove common punctuation variations
        $title = str_replace([':', ';', ',', '.', '!', '?'], '', $title);
        
        return trim($title);
    }
    
    /**
     * Process href to extract chapter and anchor information
     */
    private function processHref(string $href): array
    {
        $result = [
            'href' => '#',
            'chapter' => null,
            'anchor' => null
        ];
        
        // Handle empty href
        if (empty($href)) {
            return $result;
        }
        
        // Parse href
        $parts = explode('#', $href, 2);
        $file = $parts[0];
        $anchor = isset($parts[1]) ? $parts[1] : null;
        
        // Use anchor processor if available
        if ($this->anchorProcessor) {
            $fileMap = $this->anchorProcessor->getFileToChapterMap();
            
            // Find chapter for file
            if ($file && isset($fileMap[$file])) {
                $result['chapter'] = $fileMap[$file];
            } elseif ($file) {
                // Try basename match
                $basename = basename($file);
                foreach ($fileMap as $mappedFile => $chapter) {
                    if (basename($mappedFile) === $basename) {
                        $result['chapter'] = $chapter;
                        break;
                    }
                }
            }
            
            // Build final href
            if ($result['chapter'] !== null) {
                $result['href'] = '#chapter_' . $result['chapter'];
                if ($anchor) {
                    $result['href'] .= '_' . $anchor;
                    $result['anchor'] = $anchor;
                }
            }
        }
        
        // Fallback to original if no processing available
        if ($result['href'] === '#' && $href !== '#') {
            $result['href'] = $href;
        }
        
        return $result;
    }
    
    /**
     * Generate title from href/filename
     */
    private function generateTitleFromHref(string $href): string
    {
        $basename = basename($href);
        $basename = preg_replace('/\.(x?html?|xml)$/i', '', $basename);
        $basename = preg_replace('/[-_]/', ' ', $basename);
        
        // Try to extract chapter number
        if (preg_match('/chapter[\s_-]*(\d+)/i', $basename, $matches)) {
            return "Chapter " . $matches[1];
        }
        
        if (preg_match('/ch[\s_-]*(\d+)/i', $basename, $matches)) {
            return "Chapter " . $matches[1];
        }
        
        return ucwords($basename) ?: 'Untitled';
    }
    
    /**
     * Get all TOC entries
     */
    public function getEntries(): array
    {
        return $this->tocEntries;
    }
    
    /**
     * Get entry count
     */
    public function count(): int
    {
        return count($this->tocEntries);
    }
    
    /**
     * Clear all entries
     */
    public function clear(): void
    {
        $this->tocEntries = [];
        $this->flatTOC = [];
        $this->nestedTOC = [];
        $this->seenTitles = [];
        $this->seenHrefs = [];
    }
    
    /**
     * Set anchor processor
     */
    public function setAnchorProcessor(AnchorProcessor $processor): void
    {
        $this->anchorProcessor = $processor;
    }
    
    /**
     * Remap chapter anchors to match actually processed chapters
     * This fixes anchor mismatches when TOC and content use different navigation sources
     */
    public function remapChapterAnchors(array $fileToChapterMap, array $titleToChapterMap = [], bool $preserveAnchors = false, array $fileToTitleMap = []): void
    {
        flog(LEVEL_DEBUG, "Remapping TOC anchors with " . count($fileToChapterMap) . " file mappings and " . count($titleToChapterMap) . " title mappings");

        foreach ($this->tocEntries as $key => &$entry) {
            $tocTitle = $entry['title'];
            $normalizedTocTitle = $this->normalizeTitleForMapping($tocTitle);

            // First, try to match by title (most accurate)
            if (!empty($titleToChapterMap) && isset($titleToChapterMap[$normalizedTocTitle])) {
                $actualChapterNumber = $titleToChapterMap[$normalizedTocTitle];

                $entry['chapter_index'] = $actualChapterNumber;
                $entry['anchor'] = 'chapter-anchor-' . $actualChapterNumber;
                $entry['href'] = '#chapter-anchor-' . $actualChapterNumber;

                echo "TOC: '{$tocTitle}' -> MATCHED to chapter $actualChapterNumber\n";
                flush();
                ob_flush();
                flog(LEVEL_DEBUG, "Remapped TOC entry '{$tocTitle}' by title match to chapter $actualChapterNumber");
                continue;
            }

            // Fallback to file-based matching
            $originalHref = $entry['original_href'];
            $file = explode('#', $originalHref)[0]; // Remove anchor part

            // Check if we have a mapping for this file
            if (isset($fileToChapterMap[$file])) {
                $actualChapterNumber = $fileToChapterMap[$file];

                // Update title if we have an improved title from content extraction
                if (!empty($fileToTitleMap[$file]) && RobustEpubParser::isGenericTitle($tocTitle)) {
                    $improvedTitle = $fileToTitleMap[$file];
                    if (!RobustEpubParser::isGenericTitle($improvedTitle)) {
                        flog(LEVEL_DEBUG, "Updating TOC title from '{$tocTitle}' to '{$improvedTitle}'");
                        $entry['title'] = $improvedTitle;
                        $tocTitle = $improvedTitle;  // Update for logging
                    }
                }

                // Extract anchor from original href
                $anchorPart = '';
                if (strpos($originalHref, '#') !== false) {
                    $anchorPart = explode('#', $originalHref)[1];
                }

                // Update the entry to point to the correct chapter with preserved anchor
                $entry['chapter_index'] = $actualChapterNumber;
                if (!empty($anchorPart)) {
                    // Preserve original anchor for navigation within chapter
                    $entry['anchor'] = $anchorPart;
                    $entry['href'] = '#' . $anchorPart;
                    echo "TOC: '{$tocTitle}' -> FILE MAPPED '$file' to chapter $actualChapterNumber with anchor '$anchorPart'\n";
                } else {
                    // No anchor, just point to chapter start
                    $entry['anchor'] = 'chapter-anchor-' . $actualChapterNumber;
                    $entry['href'] = '#chapter-anchor-' . $actualChapterNumber;
                    echo "TOC: '{$tocTitle}' -> FILE MAPPED '$file' to chapter $actualChapterNumber\n";
                }

                flog(LEVEL_DEBUG, "Remapped TOC entry '{$tocTitle}' from file '$file' to chapter $actualChapterNumber");
            } else {
                // File not found in processed chapters - might be a section within a chapter
                // Try to find the best match by looking for files that start with the same base
                $bestMatch = null;
                $bestMatchChapter = null;
                
                foreach ($fileToChapterMap as $processedFile => $chapterNum) {
                    // Check if the processed file contains or is similar to the TOC file
                    if (strpos($processedFile, $file) !== false || strpos($file, $processedFile) !== false) {
                        $bestMatch = $processedFile;
                        $bestMatchChapter = $chapterNum;
                        break;
                    }
                }
                
                if ($bestMatch) {
                    $entry['chapter_index'] = $bestMatchChapter;
                    $entry['anchor'] = 'chapter-anchor-' . $bestMatchChapter;
                    $entry['href'] = '#chapter-anchor-' . $bestMatchChapter;
                    
                    flog(LEVEL_DEBUG, "Mapped TOC entry '{$tocTitle}' from unprocessed file '$file' to closest match chapter $bestMatchChapter");
                } else {
                    // Final fallback: use sequential/positional mapping for broken EPUBs
                    // Map TOC entries to chapters sequentially based on order
                    $availableChapters = array_values($fileToChapterMap);
                    sort($availableChapters); // Sort chapters numerically
                    
                    // Use TOC entry position as index into available chapters
                    $tocPosition = $key; // Current position in TOC
                    
                    // Skip initial pages (cover, copyright, etc.) and start from content chapters
                    $contentChapters = array_filter($availableChapters, function($ch) { return $ch >= 6; });
                    $contentChapters = array_values($contentChapters); // Reindex
                    
                    if (isset($contentChapters[$tocPosition - 1])) { // -1 because first real content entry should map to first content chapter
                        $fallbackChapter = $contentChapters[$tocPosition - 1];
                        $entry['chapter_index'] = $fallbackChapter;
                        $entry['anchor'] = 'chapter-anchor-' . $fallbackChapter;
                        $entry['href'] = '#chapter-anchor-' . $fallbackChapter;
                        
                        echo "TOC: '{$tocTitle}' -> FALLBACK MAPPED to chapter $fallbackChapter (position-based)\n";
                        flog(LEVEL_DEBUG, "Fallback mapped TOC entry '{$tocTitle}' to chapter $fallbackChapter using position $tocPosition");
                    } else {
                        flog(LEVEL_WARNING, "Could not remap TOC entry '{$tocTitle}' - file '$file' not found and no fallback available");
                    }
                }
            }
        }
        
        // Post-process to handle duplicate chapter assignments and spread them out
        $this->redistributeClusteredEntries();
        
        // Rebuild flat and nested TOC with updated anchors
        $this->rebuildTOCStructures();
    }
    
    /**
     * Redistribute TOC entries that are clustered on the same chapters
     * This fixes cases where multiple TOC entries point to the same chapter
     */
    private function redistributeClusteredEntries(): void
    {
        // Group entries by chapter_index to find clusters
        $chapterGroups = [];
        foreach ($this->tocEntries as $key => $entry) {
            $chapterIndex = $entry['chapter_index'];
            if (!isset($chapterGroups[$chapterIndex])) {
                $chapterGroups[$chapterIndex] = [];
            }
            $chapterGroups[$chapterIndex][] = $key;
        }
        
        // Find available chapters for redistribution
        $allChapterIndexes = array_keys($chapterGroups);
        sort($allChapterIndexes);
        
        // Process groups with multiple entries
        foreach ($chapterGroups as $chapterIndex => $entryKeys) {
            if (count($entryKeys) > 1) {
                flog(LEVEL_DEBUG, "Found " . count($entryKeys) . " TOC entries clustered on chapter $chapterIndex, redistributing...");
                
                // Keep the first entry on the original chapter, redistribute others
                for ($i = 1; $i < count($entryKeys); $i++) {
                    $entryKey = $entryKeys[$i];
                    $entry = &$this->tocEntries[$entryKey];
                    
                    // Find the next available chapter after the current one
                    $nextChapterIndex = $this->findNextAvailableChapter($chapterIndex + $i, $allChapterIndexes);
                    
                    if ($nextChapterIndex !== null) {
                        $entry['chapter_index'] = $nextChapterIndex;
                        $entry['anchor'] = 'chapter-anchor-' . $nextChapterIndex;
                        $entry['href'] = '#chapter-anchor-' . $nextChapterIndex;
                        
                        echo "TOC: '{$entry['title']}' -> REDISTRIBUTED from chapter $chapterIndex to chapter $nextChapterIndex\n";
                        flog(LEVEL_DEBUG, "Redistributed TOC entry '{$entry['title']}' from chapter $chapterIndex to chapter $nextChapterIndex");
                        
                        // Add to the new chapter group
                        if (!isset($chapterGroups[$nextChapterIndex])) {
                            $chapterGroups[$nextChapterIndex] = [];
                        }
                        $chapterGroups[$nextChapterIndex][] = $entryKey;
                    }
                }
            }
        }
    }
    
    /**
     * Find the next available chapter for redistribution
     */
    private function findNextAvailableChapter(int $startFrom, array $allChapterIndexes): ?int
    {
        // Look for the next chapter that exists
        foreach ($allChapterIndexes as $chapterIndex) {
            if ($chapterIndex >= $startFrom) {
                return $chapterIndex;
            }
        }
        
        // If no higher chapter found, find the highest available
        return max($allChapterIndexes);
    }

    /**
     * Normalize title for mapping comparison
     */
    private function normalizeTitleForMapping(string $title): string
    {
        // Remove extra whitespace and convert to lowercase
        $title = trim(preg_replace('/\s+/', ' ', strtolower($title)));
        
        // Remove common punctuation
        $title = str_replace([':', ';', ',', '.', '!', '?'], '', $title);
        
        return $title;
    }
    
    /**
     * Rebuild internal TOC structures after remapping
     */
    private function rebuildTOCStructures(): void
    {
        // Rebuild flat TOC for database
        $this->flatTOC = [];
        foreach ($this->tocEntries as $entry) {
            $this->flatTOC[] = [
                'level' => $entry['level'],
                'title' => $entry['title'],
                'anchor' => $entry['anchor'],
                'chapter_number' => $entry['chapter_index']
            ];
        }
        
        // Nested TOC will be rebuilt on next call to generateHTMLTOC()
    }
}