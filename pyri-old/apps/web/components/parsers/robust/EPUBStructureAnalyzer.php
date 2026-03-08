<?php

/**
 * EPUBStructureAnalyzer - Analyzes EPUB structure and determines navigation source
 * Based on Okular's approach for robust EPUB handling
 */
class EPUBStructureAnalyzer
{
    private $epubPath;
    private $zipArchive;
    private $opfContent;
    private $opfPath;
    private $manifest = [];
    private $spine = [];
    private $navMap = null;
    private $guide = null;
    private $epubVersion = '2.0';
    private $specialCase = null;
    
    const SPECIAL_CASE_GUTENBERG = 'gutenberg';
    const SPECIAL_CASE_CALIBRE = 'calibre';
    const SPECIAL_CASE_MULTI_VOLUME = 'multi_volume';
    const SPECIAL_CASE_IMAGE_HEAVY = 'image_heavy';
    
    public function __construct(string $epubPath)
    {
        $this->epubPath = $epubPath;
        $this->zipArchive = new ZipArchive();
        
        if ($this->zipArchive->open($epubPath) !== true) {
            throw new Exception("Cannot open EPUB file: $epubPath");
        }
    }
    
    public function __destruct()
    {
        if ($this->zipArchive) {
            $this->zipArchive->close();
        }
    }
    
    /**
     * Analyze the EPUB structure
     */
    public function analyze(): array
    {
        $this->loadOPF();
        $this->detectEPUBVersion();
        $this->buildManifestIndex();
        $this->extractSpine();
        $this->extractNavigation();
        $this->detectSpecialCases();
        
        return [
            'version' => $this->epubVersion,
            'navigation_source' => $this->identifyNavigationSource(),
            'manifest' => $this->manifest,
            'spine' => $this->spine,
            'navmap' => $this->navMap,
            'guide' => $this->guide,
            'special_case' => $this->specialCase,
            'opf_path' => $this->opfPath,
            'content_files' => $this->mapContentFiles()
        ];
    }
    
    /**
     * Detect EPUB version from OPF
     */
    public function detectEPUBVersion(): string
    {
        $this->ensureOPFLoaded();
        
        $dom = new DOMDocument();
        @$dom->loadXML($this->opfContent);
        $xpath = new DOMXPath($dom);
        
        // Register namespaces
        $xpath->registerNamespace('opf', 'http://www.idpf.org/2007/opf');
        
        // Check package version attribute
        $package = $xpath->query('//opf:package')->item(0);
        if ($package && $package->hasAttribute('version')) {
            $this->epubVersion = $package->getAttribute('version');
        }
        
        // EPUB 3 detection - check for nav document
        $navItems = $xpath->query("//opf:item[@properties='nav']");
        if ($navItems->length > 0) {
            $this->epubVersion = '3.0';
        }
        
        return $this->epubVersion;
    }
    
    /**
     * Identify the best navigation source (NAVMAP > GUIDE > SPINE)
     * Following Okular's priority order
     */
    public function identifyNavigationSource(): string
    {
        if ($this->navMap && !empty($this->navMap)) {
            // Check if NAVMAP is complete compared to SPINE
            if ($this->isNavigationComplete('NAVMAP')) {
                return 'NAVMAP';
            } else {
                flog(LEVEL_INFO, "NAVMAP exists but appears incomplete, falling back to SPINE");
                return 'SPINE';
            }
        }
        
        if ($this->guide && !empty($this->guide)) {
            if ($this->isNavigationComplete('GUIDE')) {
                return 'GUIDE';
            } else {
                flog(LEVEL_INFO, "GUIDE exists but appears incomplete, falling back to SPINE");
                return 'SPINE';
            }
        }
        
        return 'SPINE';
    }
    
    /**
     * Check if navigation source includes all significant content from SPINE
     * This prevents missing cover pages and TOC pages that may be in SPINE but not NAVMAP
     *
     * Bug Fix (Feature 042): Changed from checking only first 8 spine items to checking all items
     * with percentage-based coverage threshold to handle books where NAVMAP is incomplete
     */
    private function isNavigationComplete(string $navigationType): bool
    {
        // Bug Fix (Feature 042): Don't validate NAVMAP by checking SPINE coverage.
        // Multiple SPINE files can belong to one logical chapter (e.g., chapter001.xhtml,
        // chapter002.xhtml, chapter003.xhtml are all part of one continuous story).
        // NAVMAP is authoritative for chapter structure - if it exists, use it.

        if ($navigationType === 'NAVMAP') {
            $hasEntries = !empty($this->navMap);
            flog(LEVEL_DEBUG, "NAVMAP " . ($hasEntries ? "has entries" : "is empty") . " - considered " . ($hasEntries ? "complete" : "incomplete"));
            return $hasEntries;
        }

        if ($navigationType === 'GUIDE') {
            $hasEntries = !empty($this->guide);
            flog(LEVEL_DEBUG, "GUIDE " . ($hasEntries ? "has entries" : "is empty") . " - considered " . ($hasEntries ? "complete" : "incomplete"));
            return $hasEntries;
        }

        // SPINE is always complete if it exists
        return !empty($this->spine);
    }
    
    /**
     * Extract file paths from NAVMAP structure
     */
    private function extractFilesFromNavMap(array $navMap): array
    {
        $files = [];
        foreach ($navMap as $item) {
            if (!empty($item['href'])) {
                $file = explode('#', $item['href'])[0]; // Remove anchor
                if (!empty($file)) {
                    $files[] = $file;
                }
            }
            // Recursively process children
            if (!empty($item['children'])) {
                $childFiles = $this->extractFilesFromNavMap($item['children']);
                $files = array_merge($files, $childFiles);
            }
        }
        return array_unique($files);
    }
    
    /**
     * Extract file paths from GUIDE structure
     */
    private function extractFilesFromGuide(array $guide): array
    {
        $files = [];
        foreach ($guide as $item) {
            if (!empty($item['href'])) {
                $file = explode('#', $item['href'])[0]; // Remove anchor
                if (!empty($file)) {
                    $files[] = $file;
                }
            }
        }
        return array_unique($files);
    }
    
    /**
     * Map all content files in the EPUB
     */
    public function mapContentFiles(): array
    {
        $contentFiles = [];
        
        foreach ($this->manifest as $id => $item) {
            if (in_array($item['media-type'], ['application/xhtml+xml', 'text/html', 'application/xml'])) {
                $fullPath = $this->resolveContentPath($item['href']);
                $contentFiles[$id] = [
                    'href' => $item['href'],
                    'full_path' => $fullPath,
                    'media_type' => $item['media-type'],
                    'in_spine' => in_array($id, array_column($this->spine, 'idref'))
                ];
            }
        }
        
        return $contentFiles;
    }
    
    /**
     * Build manifest index from OPF
     */
    public function buildManifestIndex(): array
    {
        $this->ensureOPFLoaded();
        
        $dom = new DOMDocument();
        @$dom->loadXML($this->opfContent);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('opf', 'http://www.idpf.org/2007/opf');
        
        $items = $xpath->query('//opf:manifest/opf:item');
        
        foreach ($items as $item) {
            $id = $item->getAttribute('id');
            $this->manifest[$id] = [
                'href' => $item->getAttribute('href'),
                'media-type' => $item->getAttribute('media-type'),
                'properties' => $item->getAttribute('properties') ?: null
            ];
        }
        
        return $this->manifest;
    }
    
    /**
     * Detect special cases (Gutenberg, Calibre, etc.)
     */
    public function detectSpecialCases(): ?string
    {
        $this->ensureOPFLoaded();
        
        // Check for image-heavy EPUB pattern (many image wrapper files)
        $this->detectImageHeavyEPUB();
        if ($this->specialCase === self::SPECIAL_CASE_IMAGE_HEAVY) {
            return $this->specialCase;
        }
        
        // Check for Gutenberg
        if (strpos($this->opfContent, 'gutenberg.org') !== false ||
            strpos($this->opfContent, 'Project Gutenberg') !== false) {
            $this->specialCase = self::SPECIAL_CASE_GUTENBERG;
            return $this->specialCase;
        }
        
        // Check for Calibre
        if (strpos($this->opfContent, 'calibre') !== false ||
            strpos($this->opfContent, 'calibre-ebook.com') !== false) {
            $this->specialCase = self::SPECIAL_CASE_CALIBRE;
            return $this->specialCase;
        }
        
        // Check for multi-volume by looking for volume indicators
        $volumePatterns = ['/volume\s+\d+/i', '/vol\.\s*\d+/i', '/book\s+\d+/i'];
        foreach ($volumePatterns as $pattern) {
            if (preg_match($pattern, $this->opfContent)) {
                $this->specialCase = self::SPECIAL_CASE_MULTI_VOLUME;
                return $this->specialCase;
            }
        }
        
        return null;
    }
    
    /**
     * Detect image-heavy EPUB pattern
     * These EPUBs have many image wrapper files that should be treated as pages, not chapters
     */
    private function detectImageHeavyEPUB(): void
    {
        // Build manifest if not already built
        if (empty($this->manifest)) {
            $this->buildManifestIndex();
        }
        
        $imageWrapperCount = 0;
        $totalXhtmlFiles = 0;
        $mainContentFiles = 0;
        
        // Analyze manifest items
        foreach ($this->manifest as $id => $item) {
            if ($item['media-type'] === 'application/xhtml+xml') {
                $totalXhtmlFiles++;
                
                // Check if this looks like an image wrapper file
                if (strpos($item['href'], '.png.id-') !== false || 
                    strpos($item['href'], '.jpg.id-') !== false || 
                    strpos($item['href'], '.wrap-') !== false ||
                    preg_match('/\.(png|jpg|jpeg|gif)\..*\.html?\.xhtml$/i', $item['href'])) {
                    $imageWrapperCount++;
                } else {
                    // Check file size to identify main content files
                    $content = $this->getContent($item['href']);
                    if ($content && strlen($content) > 50000) { // Files larger than 50KB are likely main content
                        $mainContentFiles++;
                    }
                }
            }
        }
        
        // Determine if this is image-heavy EPUB
        // Criteria: More than 30 image wrapper files AND fewer than 5 main content files AND low text-to-image ratio
        $totalTextContent = 0;
        foreach ($this->manifest as $id => $item) {
            if ($item['media-type'] === 'application/xhtml+xml') {
                $content = $this->getContent($item['href']);
                if ($content) {
                    // Count actual text content (not HTML tags)
                    $textOnly = strip_tags($content);
                    $totalTextContent += str_word_count($textOnly);
                }
            }
        }

        // Only classify as image-heavy if there's truly minimal text content relative to images
        if ($imageWrapperCount > 30 && $mainContentFiles <= 5 && $totalTextContent < 5000) {
            $this->specialCase = self::SPECIAL_CASE_IMAGE_HEAVY;
            flog(LEVEL_INFO, "Detected image-heavy EPUB: $imageWrapperCount wrappers, $mainContentFiles main files, $totalTextContent words");
        } else {
            flog(LEVEL_INFO, "EPUB classification: $imageWrapperCount image wrappers, $mainContentFiles main files, $totalTextContent words - treating as text-based");
        }
    }
    
    /**
     * Load OPF content file
     */
    private function loadOPF(): void
    {
        // First, try to find OPF through container.xml
        $containerXml = $this->zipArchive->getFromName('META-INF/container.xml');
        
        if ($containerXml) {
            $dom = new DOMDocument();
            @$dom->loadXML($containerXml);
            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('container', 'urn:oasis:names:tc:opendocument:xmlns:container');
            
            $rootfiles = $xpath->query('//container:rootfile[@media-type="application/oebps-package+xml"]');
            if ($rootfiles->length > 0) {
                $this->opfPath = $rootfiles->item(0)->getAttribute('full-path');
                $this->opfContent = $this->zipArchive->getFromName($this->opfPath);
                return;
            }
        }
        
        // Fallback: search for OPF file
        for ($i = 0; $i < $this->zipArchive->numFiles; $i++) {
            $filename = $this->zipArchive->getNameIndex($i);
            if (preg_match('/\.opf$/i', $filename)) {
                $this->opfPath = $filename;
                $this->opfContent = $this->zipArchive->getFromIndex($i);
                return;
            }
        }
        
        throw new Exception("Cannot find OPF file in EPUB");
    }
    
    /**
     * Load OPF content if not already loaded
     */
    private function ensureOPFLoaded(): void
    {
        if (!$this->opfContent) {
            $this->loadOPF();
        }
    }
    
    /**
     * Extract spine information
     */
    private function extractSpine(): void
    {
        $this->ensureOPFLoaded();
        
        $dom = new DOMDocument();
        @$dom->loadXML($this->opfContent);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('opf', 'http://www.idpf.org/2007/opf');
        
        $spineItems = $xpath->query('//opf:spine/opf:itemref');
        
        $this->spine = [];
        foreach ($spineItems as $index => $item) {
            $this->spine[] = [
                'idref' => $item->getAttribute('idref'),
                'linear' => $item->getAttribute('linear') ?: 'yes',
                'order' => $index
            ];
        }
    }
    
    /**
     * Extract navigation (TOC and guide)
     */
    private function extractNavigation(): void
    {
        // For EPUB 3, look for nav document
        if (version_compare($this->epubVersion, '3.0', '>=')) {
            $this->extractEPUB3Navigation();
        }
        
        // For EPUB 2 or as fallback, look for NCX
        $this->extractNCXNavigation();
        
        // Extract guide if present
        $this->extractGuide();
    }
    
    /**
     * Extract EPUB 3 navigation document
     */
    private function extractEPUB3Navigation(): void
    {
        foreach ($this->manifest as $id => $item) {
            if ($item['properties'] === 'nav') {
                $navPath = $this->resolveContentPath($item['href']);
                $navContent = $this->zipArchive->getFromName($navPath);
                
                if ($navContent) {
                    $dom = new DOMDocument();
                    @$dom->loadHTML($navContent);
                    $xpath = new DOMXPath($dom);
                    
                    // Register EPUB namespace if needed
                    $xpath->registerNamespace('epub', 'http://www.idpf.org/2007/ops');
                    
                    // Find nav element with epub:type="toc"
                    $tocNav = $xpath->query('//nav[@epub:type="toc" or @role="doc-toc"]');
                    if ($tocNav && $tocNav->length > 0) {
                        $tocNav = $tocNav->item(0);
                        if ($tocNav) {
                            $this->navMap = $this->parseNavElement($tocNav, $xpath);
                        }
                    }
                }
                break;
            }
        }
    }
    
    /**
     * Extract NCX navigation (EPUB 2)
     */
    private function extractNCXNavigation(): void
    {
        // Find NCX file
        $ncxId = null;
        $dom = new DOMDocument();
        @$dom->loadXML($this->opfContent);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('opf', 'http://www.idpf.org/2007/opf');
        
        $spine = $xpath->query('//opf:spine')->item(0);
        if ($spine && $spine->hasAttribute('toc')) {
            $ncxId = $spine->getAttribute('toc');
        }
        
        if (!$ncxId) {
            // Look for NCX in manifest
            foreach ($this->manifest as $id => $item) {
                if ($item['media-type'] === 'application/x-dtbncx+xml') {
                    $ncxId = $id;
                    break;
                }
            }
        }
        
        if ($ncxId && isset($this->manifest[$ncxId])) {
            $ncxPath = $this->resolveContentPath($this->manifest[$ncxId]['href']);
            $ncxContent = $this->zipArchive->getFromName($ncxPath);
            
            if ($ncxContent) {
                $this->navMap = $this->parseNCX($ncxContent);
            }
        }
    }
    
    /**
     * Extract guide section
     */
    private function extractGuide(): void
    {
        $dom = new DOMDocument();
        @$dom->loadXML($this->opfContent);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('opf', 'http://www.idpf.org/2007/opf');
        
        $guideRefs = $xpath->query('//opf:guide/opf:reference');
        
        $this->guide = [];
        foreach ($guideRefs as $ref) {
            $this->guide[] = [
                'type' => $ref->getAttribute('type'),
                'title' => $ref->getAttribute('title'),
                'href' => $ref->getAttribute('href')
            ];
        }
    }
    
    /**
     * Parse EPUB 3 nav element
     */
    private function parseNavElement($navElement, $xpath): array
    {
        $toc = [];
        $olElement = $xpath->query('.//ol', $navElement)->item(0);
        
        if ($olElement) {
            $toc = $this->parseNavList($olElement, $xpath);
        }
        
        return $toc;
    }
    
    /**
     * Parse navigation list recursively
     */
    private function parseNavList($olElement, $xpath, $level = 0): array
    {
        $items = [];
        $liElements = $xpath->query('./li', $olElement);
        
        foreach ($liElements as $index => $li) {
            $item = [
                'level' => $level,
                'order' => $index
            ];
            
            // Get the link
            $link = $xpath->query('./a', $li)->item(0);
            if ($link) {
                $item['title'] = trim($link->textContent);
                $item['href'] = $link->getAttribute('href');
            } else {
                // Try span for title
                $span = $xpath->query('./span', $li)->item(0);
                if ($span) {
                    $item['title'] = trim($span->textContent);
                }
            }
            
            // Check for nested list
            $nestedOl = $xpath->query('./ol', $li)->item(0);
            if ($nestedOl) {
                $item['children'] = $this->parseNavList($nestedOl, $xpath, $level + 1);
            }
            
            $items[] = $item;
        }
        
        return $items;
    }
    
    /**
     * Parse NCX content
     */
    private function parseNCX($ncxContent): array
    {
        $dom = new DOMDocument();
        @$dom->loadXML($ncxContent);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('ncx', 'http://www.daisy.org/z3986/2005/ncx/');
        
        $navPoints = $xpath->query('//ncx:navMap/ncx:navPoint');
        
        return $this->parseNavPoints($navPoints, $xpath);
    }
    
    /**
     * Parse NCX navigation points recursively
     */
    private function parseNavPoints($navPoints, $xpath, $level = 0): array
    {
        $items = [];
        
        foreach ($navPoints as $index => $navPoint) {
            $item = [
                'level' => $level,
                'order' => $index,
                'id' => $navPoint->getAttribute('id'),
                'playOrder' => $navPoint->getAttribute('playOrder')
            ];
            
            // Get title
            $navLabel = $xpath->query('./ncx:navLabel/ncx:text', $navPoint)->item(0);
            if ($navLabel) {
                $item['title'] = trim($navLabel->textContent);
            }
            
            // Get content source
            $content = $xpath->query('./ncx:content', $navPoint)->item(0);
            if ($content) {
                $item['href'] = $content->getAttribute('src');
            }
            
            // Check for nested navPoints
            $nestedNavPoints = $xpath->query('./ncx:navPoint', $navPoint);
            if ($nestedNavPoints->length > 0) {
                $item['children'] = $this->parseNavPoints($nestedNavPoints, $xpath, $level + 1);
            }
            
            $items[] = $item;
        }
        
        return $items;
    }
    
    /**
     * Resolve content path relative to OPF
     */
    private function resolveContentPath($href): string
    {
        $opfDir = dirname($this->opfPath);
        
        if ($opfDir === '.') {
            return $href;
        }
        
        return $opfDir . '/' . $href;
    }
    
    /**
     * Get content from EPUB by path
     */
    public function getContent(string $path): ?string
    {
        // If requesting the OPF file itself, don't resolve the path
        if ($path === $this->opfPath) {
            return $this->zipArchive->getFromName($path);
        }
        
        $fullPath = $this->resolveContentPath($path);
        return $this->zipArchive->getFromName($fullPath);
    }
    
    /**
     * Get all media files
     */
    public function getMediaFiles(): array
    {
        $media = [];
        
        foreach ($this->manifest as $id => $item) {
            if (strpos($item['media-type'], 'image/') === 0 ||
                strpos($item['media-type'], 'video/') === 0 ||
                strpos($item['media-type'], 'audio/') === 0) {
                $media[$id] = $item;
            }
        }
        
        return $media;
    }
}