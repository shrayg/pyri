<?php

/**
 * ContentIterator - Unified iteration through EPUB content
 * Implements Okular's priority-based iteration: NAVMAP > GUIDE > SPINE
 * Implements PHP Iterator interface for memory-efficient foreach usage
 */
class ContentIterator implements Iterator
{
    private $analyzer;
    private $structure;
    private $iteratorType;
    private $currentPosition = 0;
    private $iteratorData = [];
    private $contentCache = [];
    
    const ITERATOR_NAVMAP = 'NAVMAP';
    const ITERATOR_GUIDE = 'GUIDE';
    const ITERATOR_SPINE = 'SPINE';
    
    public function __construct(EPUBStructureAnalyzer $analyzer, array $structure)
    {
        $this->analyzer = $analyzer;
        $this->structure = $structure;
        
        // Automatically select best iterator based on available navigation
        $this->iteratorType = $structure['navigation_source'];
        $this->initializeIterator($this->iteratorType);
    }
    
    /**
     * Get iterator for specific type
     */
    public function getIterator(string $type): self
    {
        $newIterator = clone $this;
        $newIterator->iteratorType = $type;
        $newIterator->currentPosition = 0;
        $newIterator->initializeIterator($type);
        return $newIterator;
    }
    
    /**
     * Initialize iterator based on type
     */
    private function initializeIterator(string $type): void
    {
        switch ($type) {
            case self::ITERATOR_NAVMAP:
                $this->initializeNavMapIterator();
                break;
            case self::ITERATOR_GUIDE:
                $this->initializeGuideIterator();
                break;
            case self::ITERATOR_SPINE:
                $this->initializeSpineIterator();
                break;
            default:
                throw new Exception("Unknown iterator type: $type");
        }
    }
    
    /**
     * Initialize NAVMAP iterator
     */
    private function initializeNavMapIterator(): void
    {
        if (empty($this->structure['navmap'])) {
            $this->iteratorData = [];
            return;
        }
        
        // Flatten the hierarchical navmap for iteration
        $this->iteratorData = $this->flattenNavMap($this->structure['navmap']);
    }
    
    /**
     * Flatten hierarchical navigation map
     */
    private function flattenNavMap(array $navMap, int $parentLevel = 0): array
    {
        $flattened = [];
        
        foreach ($navMap as $item) {
            $flatItem = [
                'title' => $item['title'] ?? '',
                'href' => $item['href'] ?? '',
                'level' => $item['level'] ?? $parentLevel,
                'order' => count($flattened),
                'id' => $item['id'] ?? null,
                'playOrder' => $item['playOrder'] ?? null
            ];
            
            // Parse href to separate file and anchor
            if (!empty($flatItem['href'])) {
                $parts = explode('#', $flatItem['href'], 2);
                $flatItem['file'] = $parts[0];
                $flatItem['anchor'] = isset($parts[1]) ? $parts[1] : null;
            }
            
            $flattened[] = $flatItem;
            
            // Process children recursively
            if (!empty($item['children'])) {
                $childItems = $this->flattenNavMap($item['children'], $item['level'] + 1);
                $flattened = array_merge($flattened, $childItems);
            }
        }
        
        return $flattened;
    }
    
    /**
     * Initialize GUIDE iterator
     */
    private function initializeGuideIterator(): void
    {
        if (empty($this->structure['guide'])) {
            $this->iteratorData = [];
            return;
        }
        
        $this->iteratorData = [];
        foreach ($this->structure['guide'] as $index => $item) {
            $flatItem = [
                'title' => $item['title'] ?? $item['type'] ?? '',
                'href' => $item['href'] ?? '',
                'type' => $item['type'] ?? '',
                'level' => 0,
                'order' => $index
            ];
            
            // Parse href
            if (!empty($flatItem['href'])) {
                $parts = explode('#', $flatItem['href'], 2);
                $flatItem['file'] = $parts[0];
                $flatItem['anchor'] = isset($parts[1]) ? $parts[1] : null;
            }
            
            $this->iteratorData[] = $flatItem;
        }
    }
    
    /**
     * Initialize SPINE iterator
     */
    private function initializeSpineIterator(): void
    {
        if (empty($this->structure['spine'])) {
            $this->iteratorData = [];
            return;
        }
        
        $this->iteratorData = [];
        foreach ($this->structure['spine'] as $spineItem) {
            if ($spineItem['linear'] === 'no') {
                continue; // Skip non-linear items
            }
            
            $idref = $spineItem['idref'];
            if (!isset($this->structure['manifest'][$idref])) {
                continue;
            }
            
            $manifestItem = $this->structure['manifest'][$idref];
            
            $flatItem = [
                'title' => $this->enhanceTitleFromNavigation($manifestItem['href']),
                'href' => $manifestItem['href'],
                'file' => $manifestItem['href'],
                'anchor' => null,
                'level' => 0,
                'order' => $spineItem['order'],
                'idref' => $idref
            ];
            
            $this->iteratorData[] = $flatItem;
        }
    }
    
    /**
     * Enhance title using cascade: HTML content → NAVMAP → GUIDE → SPINE → filename
     */
    private function enhanceTitleFromNavigation(string $href): string
    {
        // PRIORITY 1: Try to extract title from actual HTML content first
        $contentTitle = $this->extractTitleFromHTMLContent($href);
        if ($contentTitle) {
            return $contentTitle;
        }
        
        // PRIORITY 2: Try NAVMAP (existing logic)
        if (!empty($this->structure['navmap'])) {
            $navTitle = $this->findTitleInNavMap($href, $this->structure['navmap']);
            if ($navTitle) {
                return $navTitle;
            }
        }
        
        // Try GUIDE second
        if (!empty($this->structure['guide'])) {
            $guideTitle = $this->findTitleInGuide($href, $this->structure['guide']);
            if ($guideTitle) {
                return $guideTitle;
            }
        }
        
        // Try SPINE third (spine items themselves usually don't have titles, but check anyway)
        if (!empty($this->structure['spine']) && !empty($this->structure['manifest'])) {
            $spineTitle = $this->findTitleInSpine($href, $this->structure['spine'], $this->structure['manifest']);
            if ($spineTitle) {
                return $spineTitle;
            }
        }
        
        // Final fallback to enhanced filename-based generation
        return $this->generateTitleFromFile($href);
    }
    
    /**
     * Recursively search NAVMAP for title matching the href
     */
    private function findTitleInNavMap(string $targetHref, array $navMap): ?string
    {
        foreach ($navMap as $item) {
            if (!empty($item['href'])) {
                // Remove anchor from both hrefs for comparison
                $itemFile = explode('#', $item['href'])[0];
                $targetFile = explode('#', $targetHref)[0];
                
                if ($itemFile === $targetFile && !empty($item['title'])) {
                    return $item['title'];
                }
            }
            
            // Search recursively in children
            if (!empty($item['children'])) {
                $childTitle = $this->findTitleInNavMap($targetHref, $item['children']);
                if ($childTitle) {
                    return $childTitle;
                }
            }
        }
        
        return null;
    }
    
    /**
     * Search GUIDE for title matching the href
     */
    private function findTitleInGuide(string $targetHref, array $guide): ?string
    {
        foreach ($guide as $item) {
            if (!empty($item['href'])) {
                // Remove anchor from both hrefs for comparison
                $itemFile = explode('#', $item['href'])[0];
                $targetFile = explode('#', $targetHref)[0];
                
                if ($itemFile === $targetFile && !empty($item['title'])) {
                    return $item['title'];
                }
            }
        }
        
        return null;
    }
    
    /**
     * Search SPINE for title matching the href (usually spine doesn't have titles, but worth checking)
     */
    private function findTitleInSpine(string $targetHref, array $spine, array $manifest): ?string
    {
        // SPINE items typically don't have titles, they reference manifest items
        // But we can check if the manifest item has a title attribute
        foreach ($spine as $spineItem) {
            $idref = $spineItem['idref'];
            if (isset($manifest[$idref])) {
                $manifestItem = $manifest[$idref];
                if ($manifestItem['href'] === $targetHref) {
                    // Check if manifest item has a title attribute (rare but possible)
                    if (!empty($manifestItem['title'])) {
                        return $manifestItem['title'];
                    }
                }
            }
        }
        
        return null;
    }
    
    /**
     * Generate title from filename with enhanced logic for initial pages
     */
    private function generateTitleFromFile(string $filename): string
    {
        $basename = basename($filename);
        
        // Special handling for common EPUB initial page patterns
        if (preg_match('/(title|cover)/i', $basename)) {
            return 'Cover';
        }
        
        if (preg_match('/(toc|contents|nav)/i', $basename)) {
            return 'Table of Contents';
        }
        
        if (preg_match('/(preface|foreword|intro)/i', $basename)) {
            return 'Preface';
        }
        
        // Handle split files that are likely initial pages
        if (preg_match('/part0000_split_(\d+)/i', $basename, $matches)) {
            $splitNum = intval($matches[1]);
            
            // Map first few splits to meaningful titles
            $initialPageTitles = [
                0 => 'Title Page',
                1 => 'Copyright',
                2 => 'Table of Contents', 
                3 => 'Preface',
                4 => 'Introduction'
            ];
            
            if (isset($initialPageTitles[$splitNum])) {
                return $initialPageTitles[$splitNum];
            }
        }
        
        // Clean up filename for general cases
        $basename = preg_replace('/\.(x?html?|xml)$/i', '', $basename);
        $basename = preg_replace('/[-_]/', ' ', $basename);
        $basename = ucwords($basename);
        
        // Try to extract chapter number
        if (preg_match('/chapter[\s_-]*(\d+)/i', $basename, $matches)) {
            return "Chapter " . $matches[1];
        }
        
        if (preg_match('/ch[\s_-]*(\d+)/i', $basename, $matches)) {
            return "Chapter " . $matches[1];
        }
        
        // Handle numbered splits as chapters
        if (preg_match('/split[\s_]*(\d+)/i', $basename, $matches)) {
            $splitNum = intval($matches[1]);
            // Start numbering chapters from split 5+ (after initial pages)
            if ($splitNum >= 5) {
                $chapterNum = $splitNum - 4; // So split 5 = Chapter 1, etc.
                return "Chapter $chapterNum";
            }
        }
        
        return $basename ?: 'Untitled';
    }
    
    /**
     * Extract title from actual HTML content by looking for h1, h2, title elements
     * This provides more accurate titles for books where NAVMAP contains subsection titles
     */
    private function extractTitleFromHTMLContent(string $href): ?string
    {
        if (!$this->analyzer) {
            return null;
        }
        
        try {
            // Get the HTML content from the EPUB
            $htmlContent = $this->analyzer->getContent($href);
            if (!$htmlContent) {
                return null;
            }
            
            // Create a DOM document to parse the HTML
            $doc = new DOMDocument();
            $doc->loadHTML($htmlContent, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING);
            
            // Strategy 1: Look for h1 elements (most likely to be chapter titles)
            $h1Elements = $doc->getElementsByTagName('h1');
            if ($h1Elements->length > 0) {
                $title = trim($h1Elements->item(0)->textContent);
                if ($title && strlen($title) > 0 && strlen($title) < 200) {
                    // Clean up the title
                    $title = preg_replace('/\s+/', ' ', $title); // Normalize whitespace
                    $title = trim($title);
                    return $title;
                }
            }
            
            // Strategy 2: Look for h2 elements if no good h1 found
            $h2Elements = $doc->getElementsByTagName('h2');
            if ($h2Elements->length > 0) {
                $title = trim($h2Elements->item(0)->textContent);
                if ($title && strlen($title) > 0 && strlen($title) < 200) {
                    // Clean up the title
                    $title = preg_replace('/\s+/', ' ', $title); // Normalize whitespace
                    $title = trim($title);
                    return $title;
                }
            }
            
            // Strategy 3: Look for title element in head
            $titleElements = $doc->getElementsByTagName('title');
            if ($titleElements->length > 0) {
                $title = trim($titleElements->item(0)->textContent);
                if ($title && strlen($title) > 0 && strlen($title) < 200 && 
                    !in_array(strtolower($title), ['unknown', 'untitled', ''])) {
                    return $title;
                }
            }
            
            return null;
            
        } catch (Exception $e) {
            // If HTML parsing fails, fall back to navigation metadata
            return null;
        }
    }
    
    /**
     * Get current URL/href
     */
    public function getCurrentURL(): ?string
    {
        if (!$this->isValid()) {
            return null;
        }
        
        return $this->iteratorData[$this->currentPosition]['href'] ?? 
               $this->iteratorData[$this->currentPosition]['file'] ?? null;
    }
    
    /**
     * Get current file (without anchor)
     */
    public function getCurrentFile(): ?string
    {
        if (!$this->isValid()) {
            return null;
        }
        
        return $this->iteratorData[$this->currentPosition]['file'] ?? null;
    }
    
    /**
     * Get current anchor
     */
    public function getCurrentAnchor(): ?string
    {
        if (!$this->isValid()) {
            return null;
        }
        
        return $this->iteratorData[$this->currentPosition]['anchor'] ?? null;
    }
    
    /**
     * Get current title
     */
    public function getCurrentTitle(): ?string
    {
        if (!$this->isValid()) {
            return null;
        }
        
        return $this->iteratorData[$this->currentPosition]['title'] ?? null;
    }
    
    /**
     * Get current level (for hierarchy)
     */
    public function getCurrentLevel(): int
    {
        if (!$this->isValid()) {
            return 0;
        }
        
        return $this->iteratorData[$this->currentPosition]['level'] ?? 0;
    }
    
    /**
     * Get current metadata
     */
    public function getCurrentMetadata(): array
    {
        if (!$this->isValid()) {
            return [];
        }
        
        return $this->iteratorData[$this->currentPosition] ?? [];
    }
    
    /**
     * Get content for current position
     */
    public function getContent(): ?string
    {
        $file = $this->getCurrentFile();
        if (!$file) {
            return null;
        }
        
        // Check cache
        if (isset($this->contentCache[$file])) {
            return $this->contentCache[$file];
        }
        
        // Load content
        $content = $this->analyzer->getContent($file);
        if ($content) {
            $this->contentCache[$file] = $content;
        }
        
        return $content;
    }
    
    /**
     * Move to next item
     */
    public function getNext(): bool
    {
        if ($this->hasNext()) {
            $this->currentPosition++;
            return true;
        }
        return false;
    }
    
    /**
     * Check if has next item
     */
    public function hasNext(): bool
    {
        return ($this->currentPosition + 1) < count($this->iteratorData);
    }
    
    /**
     * Check if current position is valid
     */
    public function isValid(): bool
    {
        return isset($this->iteratorData[$this->currentPosition]);
    }
    
    /**
     * Reset iterator to beginning
     */
    public function reset(): void
    {
        $this->currentPosition = 0;
        $this->contentCache = [];
    }
    
    /**
     * Get total count of items
     */
    public function count(): int
    {
        return count($this->iteratorData);
    }
    
    /**
     * Get all items (for debugging/inspection)
     */
    public function getAllItems(): array
    {
        return $this->iteratorData;
    }
    
    // ===== Iterator Interface Implementation =====
    
    /**
     * Return the current element (Iterator interface)
     */
    public function current(): mixed
    {
        if (!$this->isValid()) {
            return null;
        }
        
        $item = $this->iteratorData[$this->currentPosition];
        
        // Return enriched item with content
        return [
            'item' => $item,
            'url' => $item['href'] ?? $item['file'] ?? '',
            'file' => $item['file'] ?? '',
            'title' => $item['title'] ?? '',
            'level' => $item['level'] ?? 0,
            'anchor' => $item['anchor'] ?? null,
            'chapter_index' => $this->currentPosition,
            'content' => $this->getContent()
        ];
    }
    
    /**
     * Return the key of the current element (Iterator interface)
     */
    public function key(): mixed
    {
        return $this->currentPosition;
    }
    
    /**
     * Move forward to next element (Iterator interface)
     */
    public function next(): void
    {
        $this->currentPosition++;
    }
    
    /**
     * Rewind the iterator to the first element (Iterator interface)
     */
    public function rewind(): void
    {
        $this->currentPosition = 0;
    }
    
    /**
     * Check if current position is valid (Iterator interface)
     */
    public function valid(): bool
    {
        return isset($this->iteratorData[$this->currentPosition]);
    }
    
    /**
     * Get iterator type
     */
    public function getType(): string
    {
        return $this->iteratorType;
    }
    
    /**
     * Find item by href
     */
    public function findByHref(string $href): ?array
    {
        foreach ($this->iteratorData as $item) {
            if ($item['href'] === $href || $item['file'] === $href) {
                return $item;
            }
        }
        return null;
    }
    
    /**
     * Get unique files in iteration order
     */
    public function getUniqueFiles(): array
    {
        $files = [];
        $seen = [];
        
        foreach ($this->iteratorData as $item) {
            $file = $item['file'] ?? null;
            if ($file && !isset($seen[$file])) {
                $files[] = $file;
                $seen[$file] = true;
            }
        }
        
        return $files;
    }
}