<?php

/**
 * RobustEpubParser - Enhanced EPUB parser with comprehensive anchor processing
 * Uses TOC-based approach with Okular-inspired anchor pre-registration
 */

require_once __DIR__ . '/../../BookParserInterface.php';
require_once __DIR__ . '/EPUBStructureAnalyzer.php';
require_once __DIR__ . '/ContentIterator.php';
require_once __DIR__ . '/AnchorProcessor.php';
require_once __DIR__ . '/TOCBuilder.php';
require_once __DIR__ . '/MediaHandler.php';
require_once __DIR__ . '/HTMLNormalizer.php';

class RobustEpubParser implements BookParserInterface
{
    private $analyzer;
    private $iterator;
    private $anchorProcessor;
    private $tocBuilder;
    private $mediaHandler;
    private $normalizer;
    private $bookInfo;
    private $debugMode = false;
    
    public function __construct(bool $debugMode = false)
    {
        $this->debugMode = $debugMode;
    }
    
    /**
     * Check if parser supports format
     */
    public function supports(string $format): bool
    {
        return strtolower($format) === 'epub';
    }
    
    /**
     * Get parser name
     */
    public function getName(): string
    {
        return 'Robust EPUB Parser';
    }

    /**
     * Extract metadata from EPUB file without full parsing
     * Used for duplicate detection during upload
     *
     * @param string $filePath Path to EPUB file
     * @return array Metadata array with title, author, etc.
     */
    public function extractMetadataFromFile(string $filePath): array
    {
        try {
            // Validate file exists
            if (!file_exists($filePath)) {
                throw new Exception('EPUB file not found: ' . $filePath);
            }

            // Analyze EPUB structure
            $analyzer = new EPUBStructureAnalyzer($filePath);
            $structure = $analyzer->analyze();

            // Extract metadata from OPF
            return $this->extractMetadataFromStructure($structure, $analyzer);

        } catch (Exception $e) {
            flog(LEVEL_WARNING, "Failed to extract EPUB metadata: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Extract metadata from analyzed structure
     *
     * @param array $structure EPUB structure from analyzer
     * @param EPUBStructureAnalyzer $analyzer Analyzer instance
     * @return array Metadata array
     */
    private function extractMetadataFromStructure(array $structure, EPUBStructureAnalyzer $analyzer): array
    {
        $metadata = [];

        // Parse OPF metadata
        try {
            $opfContent = $analyzer->getContent($structure['opf_path']);
            if ($opfContent) {
                $dom = new DOMDocument();
                @$dom->loadXML($opfContent);
                $xpath = new DOMXPath($dom);

                // Register namespaces
                $xpath->registerNamespace('dc', 'http://purl.org/dc/elements/1.1/');
                $xpath->registerNamespace('opf', 'http://www.idpf.org/2007/opf');

                // Extract DC metadata
                $dcElements = ['title', 'creator', 'subject', 'description', 'publisher',
                              'contributor', 'date', 'type', 'format', 'identifier',
                              'source', 'language', 'relation', 'coverage', 'rights'];

                foreach ($dcElements as $element) {
                    $nodes = $xpath->query("//dc:$element");
                    if ($nodes->length > 0) {
                        if ($nodes->length === 1) {
                            $metadata[$element] = trim($nodes->item(0)->textContent);
                        } else {
                            $metadata[$element] = [];
                            foreach ($nodes as $node) {
                                $metadata[$element][] = trim($node->textContent);
                            }
                        }
                    }
                }
            }
        } catch (Exception $e) {
            flog(LEVEL_WARNING, "Failed to extract metadata from OPF: " . $e->getMessage());
        }

        // Also add 'author' as alias for 'creator' for convenience
        if (isset($metadata['creator']) && !isset($metadata['author'])) {
            $metadata['author'] = $metadata['creator'];
        }

        return $metadata;
    }

    /**
     * Main parse method implementing multi-pass strategy
     */
    public function parse(string $filePath, array $bookInfo): array
    {
        try {
            $this->bookInfo = $bookInfo;
            $startTime = microtime(true);
            
            flog(LEVEL_INFO, "Starting robust EPUB parsing for book ID: " . ($bookInfo['id'] ?? 'unknown'));
            
            // Validate file exists
            if (!file_exists($filePath)) {
                return [
                    'success' => false,
                    'message' => 'EPUB file not found: ' . $filePath
                ];
            }
            
            // ===== PASS 1: Structure Analysis =====
            flog(LEVEL_DEBUG, "Pass 1: Analyzing EPUB structure");
            
            $this->analyzer = new EPUBStructureAnalyzer($filePath);
            $structure = $this->analyzer->analyze();
            
            flog(LEVEL_DEBUG, "EPUB Version: " . $structure['version']);
            flog(LEVEL_DEBUG, "Navigation Source: " . $structure['navigation_source']);
            flog(LEVEL_DEBUG, "Special Case: " . ($structure['special_case'] ?? 'none'));
            
            // Initialize components
            $this->iterator = new ContentIterator($this->analyzer, $structure);
            $this->anchorProcessor = new AnchorProcessor();
            $this->tocBuilder = new TOCBuilder($this->anchorProcessor);
            $this->mediaHandler = new MediaHandler($this->analyzer, $bookInfo['id'] ?? null);
            $this->normalizer = new HTMLNormalizer();
            
            // Create HTML content directory for this book
            $htmlContentPath = $this->createHtmlContentDirectory($bookInfo);
            
            // Store media files
            if (isset($bookInfo['id'])) {
                $this->mediaHandler->storeMediaFiles($bookInfo['id']);
            }
            
            // ===== PASS 2: Content Processing =====
            flog(LEVEL_DEBUG, "Pass 2: Processing content with iterator");
            
            $processedChapters = [];
            $combinedContent = '';
            $chapterIndex = 0;
            
            // Handle special case for image-heavy EPUBs
            if ($structure['special_case'] === EPUBStructureAnalyzer::SPECIAL_CASE_IMAGE_HEAVY) {
                echo "PROCESSING AS IMAGE-HEAVY EPUB\n";
                flog(LEVEL_INFO, "Processing image-heavy EPUB with special handling");
                return $this->processImageHeavyEPUB($structure, $htmlContentPath);
            }
            
            // First pass: Build file-to-chapter mapping for TOC
            flog(LEVEL_DEBUG, "Building file-to-chapter mapping");
            $this->buildFileToChapterMapping();
            
            // Build TOC based on navigation source (now with proper chapter mapping)
            $this->buildTableOfContents($structure);
            
            // Following Okular approach: Process cover page from spine if it exists
            // This ensures we capture cover SVG content that NAVMAP might miss
            $coverChapter = $this->processCoverPageFromSpine($structure, 1); // Always chapter 1
            if ($coverChapter) {
                $processedChapters[] = $coverChapter;
                $combinedContent .= "\n<!-- Chapter 1: Cover -->\n" . $coverChapter['content'] . "\n<!-- End Chapter 1 -->\n";
                $chapterIndex = 1; // Start other chapters from 2
                flog(LEVEL_DEBUG, "Cover chapter processed from spine successfully");
            }
            
            // Process chapters based on TOC entries instead of files
            flog(LEVEL_DEBUG, "Processing chapters based on TOC entries");

            // BUG FIX: Pass cover source file to skip duplicate cover entries in TOC
            $coverSourceFile = $coverChapter ? ($coverChapter['source_file'] ?? null) : null;
            $processedChapters = array_merge($processedChapters, $this->processChaptersFromTOC($structure, $coverChapter ? 1 : 0, $coverSourceFile));

            // Debug: Log chapters after merge
            $mergedChapterNums = array_map(function($ch) { return $ch['chapter_number']; }, $processedChapters);
            flog(LEVEL_DEBUG, "After array_merge, chapters: " . json_encode($mergedChapterNums));

            // Generate combined content from processed chapters
            foreach ($processedChapters as $chapter) {
                $chapterTitle = $chapter['chapter_title'] ?? 'Unknown Chapter';
                $chapterContent = "\n<!-- Chapter {$chapter['chapter_number']}: {$chapterTitle} -->\n" . $chapter['content'] . "\n<!-- End Chapter {$chapter['chapter_number']} -->\n";

                if (strlen($combinedContent) + strlen($chapterContent) > 50000000) { // 50MB total limit
                    flog(LEVEL_WARNING, "Combined content becoming too large, stopping at chapter {$chapter['chapter_number']}");
                    break;
                }

                $combinedContent .= $chapterContent;
            }
            
            flog(LEVEL_DEBUG, "Processed " . count($processedChapters) . " chapters");
            
            // Sync TOC anchors with actually processed chapters
            echo "About to sync TOC with " . count($processedChapters) . " chapters\n";
            flush();
            ob_flush();
            $this->syncTOCWithProcessedChapters($processedChapters);
            
            // ===== PASS 3: Post-Processing =====
            flog(LEVEL_DEBUG, "Pass 3: Resolving cross-references");
            
            // Skip combined content link resolution for large books to avoid memory issues
            if (strlen($combinedContent) < 50000000 && count($processedChapters) < 100) {
                // Resolve all internal links in combined content
                $combinedContent = $this->anchorProcessor->resolveInternalLinks($combinedContent);
            } else {
                flog(LEVEL_WARNING, "Skipping combined content link resolution due to size/chapter count");
                $combinedContent = '<!-- Combined content too large for processing -->';
            }

            // Skip individual chapter link resolution for large books
            if (count($processedChapters) < 100) {
                // Also update individual chapters
                foreach ($processedChapters as &$chapter) {
                    $chapter['content'] = $this->anchorProcessor->resolveInternalLinks($chapter['content']);
                }
                unset($chapter); // Break reference
            } else {
                flog(LEVEL_WARNING, "Skipping individual chapter link resolution due to chapter count");
            }

            // Debug: Log after link resolution
            $afterLinkChapterNums = array_map(function($ch) { return $ch['chapter_number']; }, $processedChapters);
            flog(LEVEL_DEBUG, "After link resolution, chapters: " . json_encode($afterLinkChapterNums));
            
            // Generate final TOC
            $tocDatabase = $this->tocBuilder->generateDatabaseTOC();
            $tocHTML = $this->tocBuilder->generateHTMLTOC();
            
            // Save combined HTML file
            $htmlFilePath = $htmlContentPath . '/content.html';
            $this->saveHtmlContent($htmlFilePath, $combinedContent, $tocHTML);
            
            // Extract metadata
            $metadata = $this->extractMetadata($structure);
            
            // Extract cover image
            $coverImage = $this->extractCoverImage($structure, $bookInfo);
            
            // Calculate statistics
            $endTime = microtime(true);
            $parseTime = round($endTime - $startTime, 2);
            
            // Calculate total word count from all chapters
            $totalWords = 0;
            foreach ($processedChapters as $chapter) {
                $totalWords += $this->countWords(strip_tags($chapter['content']));
            }
            
            $stats = [
                'chapters_count' => count($processedChapters),
                'toc_entries' => count($tocDatabase),
                'parse_time' => $parseTime . ' seconds',
                'navigation_source' => $structure['navigation_source'],
                'epub_version' => $structure['version'],
                'special_case' => $structure['special_case'] ?? 'none',
                // Add standard stats keys for compatibility with console/parse_books.php
                'total_chapters' => count($processedChapters),
                'total_words' => $totalWords,
                'parsing_method' => 'robust_epub_parser',
                'total_pages' => null // EPUBs don't have page counts
            ];
            
            flog(LEVEL_INFO, "Successfully parsed EPUB in {$parseTime} seconds");

            // Debug: Log chapter numbers to detect duplicates
            $chapterNumbers = array_map(function($ch) { return $ch['chapter_number']; }, $processedChapters);
            flog(LEVEL_DEBUG, "Final chapters array: " . json_encode($chapterNumbers));

            // Extract page ranges from anchor processor (Feature 054: Page-Based Annotation Matching)
            $pageRanges = $this->extractPageRangesFromAnchors($this->anchorProcessor, $processedChapters, $combinedContent);
            if ($pageRanges) {
                flog(LEVEL_INFO, "Detected {$pageRanges['total_pages']} pages using pattern: {$pageRanges['pattern_detected']}", 'parsing');
            }

            return [
                'success' => true,
                'content' => $combinedContent,
                'chapters' => $processedChapters,
                'metadata' => $metadata,
                'table_of_contents' => $tocDatabase,
                'table_of_contents_html' => $tocHTML,
                'cover_image' => $coverImage,
                'html_content_path' => $htmlContentPath,
                'stats' => $stats,
                'page_ranges' => $pageRanges
            ];
            
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "EPUB parsing failed: " . $e->getMessage());
            flog(LEVEL_ERROR, "Stack trace: " . $e->getTraceAsString());
            
            return [
                'success' => false,
                'message' => 'EPUB parsing failed: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Build file-to-chapter mapping for TOC generation
     */
    private function buildFileToChapterMapping(): void
    {
        flog(LEVEL_DEBUG, "Pre-building file-to-chapter mapping for TOC");

        // Filter out image wrapper files when building chapter mapping
        $imageWrapperPattern = '/(\.png\.id-|\.jpg\.id-|\.wrap-|\.(png|jpg|jpeg|gif)\..*\.html?\.xhtml$)/i';
        $chapterIndex = 0;

        // Iterate through all content to create mapping
        foreach ($this->iterator as $iteratorIndex => $item) {
            $url = $item['url'];

            if (!empty($url)) {
                // Skip image wrapper files
                if (preg_match($imageWrapperPattern, $url)) {
                    flog(LEVEL_DEBUG, "Skipping image wrapper in mapping: $url");
                    continue;
                }

                // Use 1-based indexing for frontend compatibility
                $chapterIndex++;

                // Register the mapping in AnchorProcessor
                $this->anchorProcessor->registerFileToChapter($url, $chapterIndex);

                flog(LEVEL_DEBUG, "Mapped file '$url' to chapter $chapterIndex");
            }
        }

        // Reset iterator for actual content processing
        $this->iterator->rewind();
    }

    /**
     * Build table of contents with preference for NAVMAP structure
     *
     * Strategy (Feature 042): Always prefer NAVMAP for TOC structure to maintain
     * proper chapter organization. Missing chapters from SPINE will be merged
     * intelligently during syncTOCWithProcessedChapters().
     */
    private function buildTableOfContents(array $structure): void
    {
        flog(LEVEL_DEBUG, "Building TOC with NAVMAP preference");

        // Always prefer NAVMAP for TOC structure
        if (!empty($structure['navmap'])) {
            flog(LEVEL_DEBUG, "Building TOC from NAVMAP");
            $this->tocBuilder->buildFromNAVMAP($structure['navmap']);

            // Check if NAVMAP is insufficient (sparse/incomplete TOC)
            // Some EPUBs have NAVMAP with only cover/title page but content in spine
            if (!empty($structure['spine']) && !empty($structure['manifest'])) {
                $spineContentCount = $this->countSpineContentFiles($structure['spine'], $structure['manifest']);
                $tocCount = $this->tocBuilder->count();

                // If NAVMAP has ≤2 entries but spine has ≥3 content files, NAVMAP is likely incomplete
                if ($tocCount <= 2 && $spineContentCount >= 3) {
                    flog(LEVEL_DEBUG, "NAVMAP insufficient ($tocCount entries) vs spine ($spineContentCount content files). Rebuilding from SPINE");
                    $this->tocBuilder->clear();
                    $this->tocBuilder->buildFromSpine($structure['spine'], $structure['manifest']);
                }
            }
        }
        // Fallback to GUIDE if NAVMAP unavailable
        else if (!empty($structure['guide'])) {
            flog(LEVEL_DEBUG, "Building TOC from GUIDE");
            $this->tocBuilder->buildFromGuide($structure['guide']);
        }
        // Final fallback to SPINE if no structured navigation exists
        else if (!empty($structure['spine']) && !empty($structure['manifest'])) {
            flog(LEVEL_DEBUG, "Building TOC from SPINE (no NAVMAP or GUIDE available)");
            $this->tocBuilder->buildFromSpine($structure['spine'], $structure['manifest']);
        }

        // For Gutenberg books, also extract headings
        if ($structure['special_case'] === EPUBStructureAnalyzer::SPECIAL_CASE_GUTENBERG) {
            $this->enhanceTOCWithHeadings();
        }

        flog(LEVEL_DEBUG, "TOC entries: " . $this->tocBuilder->count());
    }
    
    /**
     * Enhance TOC with headings for Gutenberg books
     */
    private function enhanceTOCWithHeadings(): void
    {
        // This would extract h1/h2 tags from content if TOC is insufficient
        // Implementation depends on specific Gutenberg format requirements
        flog(LEVEL_DEBUG, "Enhancing TOC for Gutenberg book");
    }

    /**
     * Count content files in spine (excluding covers, nav, toc, etc.)
     * Used to detect if NAVMAP is insufficient compared to actual content
     */
    private function countSpineContentFiles(array $spine, array $manifest): int
    {
        $count = 0;
        foreach ($spine as $spineItem) {
            $idref = $spineItem['idref'];
            if (!isset($manifest[$idref])) {
                continue;
            }

            $item = $manifest[$idref];
            // Only count XHTML content files
            if ($item['media-type'] !== 'application/xhtml+xml') {
                continue;
            }

            // Skip obvious non-content files
            $href = strtolower($item['href']);
            if (preg_match('/(titlepage|cover|nav|toc|copyright)\.(xhtml?|html)$/i', $href)) {
                continue;
            }

            $count++;
        }
        return $count;
    }

    /**
     * Extract metadata from structure
     */
    private function extractMetadata(array $structure): array
    {
        $metadata = [];
        
        // Parse OPF metadata
        try {
            $opfContent = $this->analyzer->getContent($structure['opf_path']);
            if ($opfContent) {
                $dom = new DOMDocument();
                @$dom->loadXML($opfContent);
                $xpath = new DOMXPath($dom);
                
                // Register namespaces
                $xpath->registerNamespace('dc', 'http://purl.org/dc/elements/1.1/');
                $xpath->registerNamespace('opf', 'http://www.idpf.org/2007/opf');
                
                // Extract DC metadata
                $dcElements = ['title', 'creator', 'subject', 'description', 'publisher', 
                              'contributor', 'date', 'type', 'format', 'identifier', 
                              'source', 'language', 'relation', 'coverage', 'rights'];
                
                foreach ($dcElements as $element) {
                    $nodes = $xpath->query("//dc:$element");
                    if ($nodes->length > 0) {
                        if ($nodes->length === 1) {
                            $metadata[$element] = trim($nodes->item(0)->textContent);
                        } else {
                            $metadata[$element] = [];
                            foreach ($nodes as $node) {
                                $metadata[$element][] = trim($node->textContent);
                            }
                        }
                    }
                }
            }
        } catch (Exception $e) {
            flog(LEVEL_WARNING, "Failed to extract metadata: " . $e->getMessage());
        }
        
        return $metadata;
    }
    
    /**
     * Extract cover image
     */
    private function extractCoverImage(array $structure, array $bookInfo): ?string
    {
        try {
            if (!isset($bookInfo['id'])) {
                return null;
            }
            
            $bookId = $bookInfo['id'];
            
            // Strategy 1: Check guide section for cover page
            if (!empty($structure['guide'])) {
                foreach ($structure['guide'] as $item) {
                    if ($item['type'] === 'cover' || stripos($item['type'], 'cover') !== false) {
                        flog(LEVEL_DEBUG, "Found cover page in guide: " . $item['href']);
                        
                        // Get cover page content and look for images
                        $coverPageContent = $this->analyzer->getContent($item['href']);
                        if ($coverPageContent && preg_match('/<img[^>]*src=["\']([^"\']+)["\']/', $coverPageContent, $matches)) {
                            $imagePath = $matches[1];
                            
                            // Handle relative paths
                            if (strpos($imagePath, '/') !== 0) {
                                $imagePath = dirname($item['href']) . '/' . $imagePath;
                                $imagePath = str_replace('//', '/', $imagePath);
                                $imagePath = str_replace('./', '', $imagePath);
                            }
                            
                            // Use MediaHandler to extract cover as file
                            $coverFilePath = $this->mediaHandler->extractCoverImageFile($imagePath);
                            if ($coverFilePath) {
                                flog(LEVEL_INFO, "Extracted cover from guide cover page for book $bookId");
                                return $coverFilePath;
                            }
                        }
                    }
                }
            }
            
            // Strategy 2: Search manifest for images with 'cover' in ID or filename
            foreach ($structure['manifest'] as $id => $item) {
                if (strpos($item['media-type'], 'image/') === 0) {
                    $filename = basename($item['href']);
                    $isLikelyCover = (
                        strpos($id, 'cover') !== false || 
                        strpos(strtolower($filename), 'cover') !== false
                    );
                    
                    if ($isLikelyCover) {
                        // Use MediaHandler to extract cover as file
                        $coverFilePath = $this->mediaHandler->extractCoverImageFile($item['href']);
                        if ($coverFilePath) {
                            flog(LEVEL_INFO, "Found cover in manifest for book $bookId: $filename");
                            return $coverFilePath;
                        }
                    }
                }
            }
            
            // Strategy 3: Use first/largest image as fallback (user suggestion)
            $largestImagePath = null;
            $largestSize = 0;
            
            foreach ($structure['manifest'] as $id => $item) {
                if (strpos($item['media-type'], 'image/') === 0) {
                    $imageContent = $this->analyzer->getContent($item['href']);
                    if ($imageContent && strlen($imageContent) > $largestSize) {
                        // Skip tiny images (likely icons/logos under 5KB)
                        if (strlen($imageContent) > 5000) {
                            $largestSize = strlen($imageContent);
                            $largestImagePath = $item['href'];
                        }
                    }
                }
            }
            
            if ($largestImagePath) {
                // Use MediaHandler to extract cover as file
                $coverFilePath = $this->mediaHandler->extractCoverImageFile($largestImagePath);
                if ($coverFilePath) {
                    flog(LEVEL_INFO, "Using largest image as cover for book $bookId: " . basename($largestImagePath));
                    return $coverFilePath;
                }
            }
            
            flog(LEVEL_WARNING, "No cover image found for book $bookId");
            
        } catch (Exception $e) {
            flog(LEVEL_WARNING, "Failed to extract cover image: " . $e->getMessage());
        }
        
        return null;
    }
    
    /**
     * Create HTML content directory for the book
     */
    private function createHtmlContentDirectory(array $bookInfo): string
    {
        $bookId = $bookInfo['id'] ?? 'temp_' . time();
        $basePath = __DIR__ . '/../../../books/extracted_content/book_' . $bookId;
        
        if (!file_exists($basePath)) {
            mkdir($basePath, 0777, true);
            chmod($basePath, 0777);
        }
        
        return $basePath;
    }
    
    /**
     * Save HTML content to file
     */
    private function saveHtmlContent(string $filePath, string $content, string $toc): void
    {
        $html = '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EPUB Content</title>
    <style>
        body { font-family: Georgia, serif; line-height: 1.6; max-width: 800px; margin: 0 auto; padding: 20px; }
        .toc { background: #f5f5f5; padding: 20px; margin-bottom: 30px; }
        .toc ul { list-style: none; padding-left: 20px; }
        .toc > ul { padding-left: 0; }
        .toc a { text-decoration: none; color: #333; }
        .toc a:hover { text-decoration: underline; }
        .chapter-anchor { display: block; height: 0; }
        .epub-heading { margin-top: 30px; }
        .epub-h1 { font-size: 2em; }
        .epub-h2 { font-size: 1.5em; }
        .epub-h3 { font-size: 1.3em; }
        .epub-image { max-width: 100%; height: auto; }
        .epub-internal-link { color: #0066cc; }
        .converted-svg { max-width: 100%; }
    </style>
</head>
<body>
    <div class="toc">
        <h2>Table of Contents</h2>
        ' . $toc . '
    </div>
    <div class="content">
        ' . $content . '
    </div>
    <script>
        // Handle internal navigation
        document.addEventListener("click", function(e) {
            if (e.target.classList.contains("epub-internal-link")) {
                e.preventDefault();
                var source = e.target.getAttribute("data-epub-source");
                var anchor = e.target.getAttribute("data-anchor");
                var href = e.target.getAttribute("href");
                
                if (href && href !== "#") {
                    var target = document.querySelector(href);
                    if (!target && anchor) {
                        // Try with just the anchor
                        target = document.getElementById(anchor);
                    }
                    if (target) {
                        target.scrollIntoView({ behavior: "smooth" });
                    }
                }
            }
        });
        
        // Handle TOC navigation
        document.querySelectorAll(".toc-link").forEach(function(link) {
            link.addEventListener("click", function(e) {
                e.preventDefault();
                var href = this.getAttribute("href");
                if (href && href !== "#") {
                    var target = document.querySelector(href);
                    if (target) {
                        target.scrollIntoView({ behavior: "smooth" });
                    }
                }
            });
        });
    </script>
</body>
</html>';
        
        file_put_contents($filePath, $html);
    }
    
    /**
     * Process image-heavy EPUB by focusing on main content files only
     */
    private function processImageHeavyEPUB(array $structure, string $htmlContentPath): array
    {
        flog(LEVEL_INFO, "Processing image-heavy EPUB - treating as single-chapter book");
        
        $processedChapters = [];
        $combinedContent = '';
        
        // Find main content files (non-wrapper files)
        $mainFiles = [];
        foreach ($structure['manifest'] as $id => $item) {
            if ($item['media-type'] === 'application/xhtml+xml') {
                // Skip image wrapper files
                if (strpos($item['href'], '.png.id-') !== false || 
                    strpos($item['href'], '.jpg.id-') !== false || 
                    strpos($item['href'], '.wrap-') !== false ||
                    preg_match('/\.(png|jpg|jpeg|gif)\..*\.html?\.xhtml$/i', $item['href'])) {
                    continue;
                }
                
                // Get content to check if it's substantial
                $content = $this->analyzer->getContent($item['href']);
                if ($content && strlen($content) > 10000) { // At least 10KB
                    $mainFiles[] = [
                        'id' => $id,
                        'href' => $item['href'],
                        'content' => $content,
                        'size' => strlen($content)
                    ];
                }
            }
        }
        
        flog(LEVEL_INFO, "Found " . count($mainFiles) . " main content files in image-heavy EPUB");
        
        // Extract meaningful titles directly from NCX/TOC for image-heavy EPUBs
        $meaningfulTitles = $this->extractNavigationTitles($structure, false, true);
        flog(LEVEL_DEBUG, "Extracted " . count($meaningfulTitles) . " meaningful titles from TOC");
        
        // Assign titles to main files (largest files get the best titles)
        usort($mainFiles, function($a, $b) {
            return $b['size'] - $a['size']; // Sort by size descending
        });
        
        $fileToTitleMap = [];
        for ($i = 0; $i < count($mainFiles) && $i < count($meaningfulTitles); $i++) {
            $fileToTitleMap[$mainFiles[$i]['href']] = $meaningfulTitles[$i];
            flog(LEVEL_DEBUG, "Mapped {$mainFiles[$i]['href']} -> {$meaningfulTitles[$i]}");
        }
        
        // Process main files as chapters
        foreach ($mainFiles as $index => $file) {
            $chapterIndex = $index + 1;
            $title = "Chapter " . $chapterIndex;
            
            // Use TOC title if available
            if (isset($fileToTitleMap[$file['href']])) {
                $title = $fileToTitleMap[$file['href']];
                flog(LEVEL_DEBUG, "Using TOC title for {$file['href']}: $title");
            } else {
                flog(LEVEL_DEBUG, "No TOC title found for {$file['href']}, using fallback");
                // Fallback: Extract title from content
                if (preg_match('/<title[^>]*>([^<]+)<\/title>/i', $file['content'], $matches)) {
                    $extractedTitle = trim(strip_tags($matches[1]));
                    // Only use if it's not the generic "Project Gutenberg" title
                    if (!preg_match('/project gutenberg|ebook/i', $extractedTitle)) {
                        $title = $extractedTitle;
                    }
                }
            }
            
            flog(LEVEL_DEBUG, "Chapter $chapterIndex will use title: $title");
            
            $content = $file['content'];
            
            // Process anchors
            $content = $this->anchorProcessor->processAnchors($content, $file['href'], $chapterIndex);
            
            // Handle media
            $sourceDir = dirname($file['href']);
            $content = $this->mediaHandler->processImages($content, $sourceDir);
            $content = $this->mediaHandler->processVideoTags($content, $sourceDir);
            $content = $this->mediaHandler->processAudioTags($content, $sourceDir);
            $content = $this->mediaHandler->extractBase64Images($content);
            
            // Normalize HTML
            $content = $this->normalizer->normalize($content);
            
            // Add chapter anchor
            $chapterAnchor = '<a id="chapter-anchor-' . $chapterIndex . '" class="chapter-anchor"></a>';
            $content = $chapterAnchor . $content;
            
            // Store processed chapter
            $processedChapters[] = [
                'chapter_number' => $chapterIndex,
                'chapter_title' => $title,
                'content' => $content,
                'level' => 0,
                'source_file' => $file['href'],
                'anchors' => $this->anchorProcessor->getAnchorsForSection($file['href'])
            ];
            
            // Add to combined content
            $chapterContent = "\n<!-- Chapter $chapterIndex: $title -->\n" . $content . "\n<!-- End Chapter $chapterIndex -->\n";
            $combinedContent .= $chapterContent;
        }
        
        // If no main files found, create a single chapter with a notice
        if (empty($processedChapters)) {
            flog(LEVEL_WARNING, "No substantial content files found in image-heavy EPUB");
            $processedChapters[] = [
                'chapter_number' => 1,
                'chapter_title' => 'Image-based Content',
                'content' => '<div class="image-heavy-notice"><p>This book contains primarily image-based content. Please use the original file for the best viewing experience.</p></div>',
                'level' => 0,
                'source_file' => 'generated',
                'anchors' => []
            ];
            $combinedContent = $processedChapters[0]['content'];
        }
        
        // Post-processing
        $combinedContent = $this->anchorProcessor->resolveInternalLinks($combinedContent);
        foreach ($processedChapters as &$chapter) {
            $chapter['content'] = $this->anchorProcessor->resolveInternalLinks($chapter['content']);
        }
        
        // Generate comprehensive TOC for image-heavy EPUB using original navigation structure
        $tocDatabase = $this->buildComprehensiveTOC($structure, $processedChapters);
        $tocHTML = $this->buildTOCHTML($tocDatabase);
        
        // Save HTML file
        $htmlFilePath = $htmlContentPath . '/content.html';
        $this->saveHtmlContent($htmlFilePath, $combinedContent, $tocHTML);
        
        // Extract metadata and cover
        $metadata = $this->extractMetadata($structure);
        $coverImage = $this->extractCoverImage($structure, $this->bookInfo);
        
        // Calculate statistics
        $totalWords = $this->countWords(strip_tags($combinedContent));
        $stats = [
            'chapters_count' => count($processedChapters),
            'toc_entries' => count($tocDatabase),
            'parse_time' => 'N/A seconds',
            'navigation_source' => $structure['navigation_source'],
            'epub_version' => $structure['version'],
            'special_case' => $structure['special_case'] ?? 'image_heavy',
            'total_chapters' => count($processedChapters),
            'total_words' => $totalWords,
            'parsing_method' => 'robust_epub_parser_image_heavy',
            'total_pages' => null
        ];
        
        flog(LEVEL_INFO, "Image-heavy EPUB processed: " . count($processedChapters) . " chapters");
        
        return [
            'success' => true,
            'content' => $combinedContent,
            'chapters' => $processedChapters,
            'metadata' => $metadata,
            'table_of_contents' => $tocDatabase,
            'table_of_contents_html' => $tocHTML,
            'cover_image' => $coverImage,
            'html_content_path' => $htmlContentPath,
            'stats' => $stats
        ];
    }
    
    /**
     * Extract titles from navigation structure with filtering options
     * 
     * @param array $structure EPUB structure
     * @param bool $includeStructural Include structural titles (default: false)
     * @param bool $flattenHierarchy Return flat list vs hierarchical (default: true)
     * @return array Extracted titles
     */
    private function extractNavigationTitles(array $structure, bool $includeStructural = false, bool $flattenHierarchy = true): array
    {
        $allTitles = [];
        
        // Try to extract from navmap first
        if (!empty($structure['navmap'])) {
            $allTitles = $this->extractTitlesFromNavigation($structure['navmap'], $flattenHierarchy);
        }
        
        // If we don't have enough titles, try parsing NCX directly
        if (count($allTitles) < 3) {
            flog(LEVEL_DEBUG, "Not enough titles from navmap, trying direct NCX parsing");
            $ncxTitles = $this->extractTitlesFromNCX($structure);
            $allTitles = array_merge($allTitles, $ncxTitles);
        }
        
        // Filter and clean titles if structural filtering is requested
        if (!$includeStructural) {
            $filteredTitles = [];
            foreach ($allTitles as $title) {
                if (is_array($title)) {
                    // Handle hierarchical structure
                    $titleText = $title['title'] ?? '';
                } else {
                    $titleText = $title;
                }
                
                $titleText = trim($titleText);
                
                // Skip generic or structural titles
                if (empty($titleText) || strlen($titleText) < 4 || $this->isStructuralTitle($titleText)) {
                    continue;
                }
                
                // Skip duplicates
                $isDuplicate = false;
                foreach ($filteredTitles as $existing) {
                    $existingText = is_array($existing) ? ($existing['title'] ?? '') : $existing;
                    if (strtolower(trim($existingText)) === strtolower($titleText)) {
                        $isDuplicate = true;
                        break;
                    }
                }
                
                if (!$isDuplicate) {
                    $filteredTitles[] = is_array($title) ? $title : $titleText;
                }
            }
            $allTitles = $filteredTitles;
        }
        
        flog(LEVEL_DEBUG, "Extracted " . count($allTitles) . " titles from navigation structure");
        return $allTitles;
    }
    
    /**
     * Determine if a title is structural/metadata rather than content
     */
    private function isStructuralTitle(string $title): bool
    {
        // Generic structural patterns
        if (preg_match('/^(Chapter|Section|\d+|Contents|Index|Copyright|Preface|Introduction|Table of Contents)$/i', $title)) {
            return true;
        }
        
        // Common publisher/metadata indicators
        $metadataPatterns = [
            'gutenberg',
            'ebook',
            'e-book',
            'copyright',
            'contents',
            'index',
            'library',
            'collection',
            'series',
            'volume',
            'edition',
            'publisher',
            'published by',
            'edited by',
            'author',
            'dedication',
            'acknowledgment',
            'bibliography',
            'glossary',
            'appendix',
            'notes',
            'references'
        ];
        
        // Check for very specific structural patterns (only titles that are clearly structural)
        $titleLower = strtolower($title);
        
        // Only flag as structural if it's clearly not a chapter/story title
        $clearlyStructuralPatterns = [
            '/^project\s+gutenberg/i',
            '/ebook\s*(of|collection)/i', 
            '/table\s+of\s+contents/i',
            '/^copyright/i',
            '/^dedication/i',
            '/^bibliography/i',
            '/^index$/i',
            '/^notes$/i',
            '/^references$/i',
            '/^appendix/i'
        ];
        
        foreach ($clearlyStructuralPatterns as $pattern) {
            if (preg_match($pattern, $title)) {
                return true;
            }
        }
        
        // Check for common structural title patterns that are clearly collections
        if (preg_match('/^(the\s+)?(complete\s+)?(works\s+of|tales\s+from|collection\s+of)/i', $title)) {
            return true;
        }
        
        // Check if title is mostly numbers/punctuation (likely structural)
        if (preg_match('/^[\d\s\.\-_]+$/', $title)) {
            return true;
        }
        
        return false;
    }
    
    /**
     * Build comprehensive TOC that includes all navigation items from EPUB structure
     */
    private function buildComprehensiveTOC(array $structure, array $processedChapters): array
    {
        $tocDatabase = [];
        
        // First, add the processed chapters (these are the main content sections)
        foreach ($processedChapters as $chapter) {
            $tocDatabase[] = [
                'level' => $chapter['level'],
                'title' => $chapter['chapter_title'],
                'anchor' => 'chapter-anchor-' . $chapter['chapter_number'],
                'chapter_number' => $chapter['chapter_number']
            ];
        }
        
        // Then, add all nested navigation items from the original EPUB structure
        if (!empty($structure['navmap'])) {
            $nestedItems = $this->extractNavigationTitles($structure, true, false);
            
            // Filter out items that are already included as chapters and structural items
            foreach ($nestedItems as $item) {
                // Skip if already included as a chapter
                $alreadyIncluded = false;
                foreach ($tocDatabase as $existing) {
                    if (strtolower(trim($existing['title'])) === strtolower(trim($item['title']))) {
                        $alreadyIncluded = true;
                        break;
                    }
                }
                
                if (!$alreadyIncluded && !$this->isStructuralTitle($item['title'])) {
                    // Find which chapter actually contains this anchor
                    $anchorId = $this->sanitizeAnchor($item['anchor']);
                    $assignedChapter = $this->findChapterContainingAnchor($anchorId, $processedChapters);
                    
                    $tocDatabase[] = [
                        'level' => $item['level'] + 1, // Indent nested items
                        'title' => $item['title'],
                        'anchor' => $anchorId ?? 'section-' . count($tocDatabase),
                        'chapter_number' => $assignedChapter
                    ];
                }
            }
        }
        
        return $tocDatabase;
    }
    
    
    /**
     * Build HTML representation of TOC
     */
    private function buildTOCHTML(array $tocDatabase): string
    {
        $tocHTML = '<ul class="toc-list">';
        
        foreach ($tocDatabase as $tocItem) {
            $level = $tocItem['level'] ?? 0;
            $title = htmlspecialchars($tocItem['title']);
            $anchor = $tocItem['anchor'];
            
            $tocHTML .= '<li class="toc-item level-' . $level . '">';
            $tocHTML .= '<a href="#' . $anchor . '" class="toc-link">' . $title . '</a>';
            $tocHTML .= '</li>';
        }
        
        $tocHTML .= '</ul>';
        return $tocHTML;
    }
    
    /**
     * Find which chapter actually contains the given anchor
     */
    private function findChapterContainingAnchor(?string $anchorId, array $processedChapters): int
    {
        if (empty($anchorId) || empty($processedChapters)) {
            return 1; // Default to first chapter
        }
        
        // Search for the anchor in each chapter's content
        foreach ($processedChapters as $chapter) {
            if (strpos($chapter['content'], 'id="' . $anchorId . '"') !== false) {
                flog(LEVEL_DEBUG, "Found anchor $anchorId in chapter " . $chapter['chapter_number']);
                return $chapter['chapter_number'];
            }
        }
        
        // If not found, default to the first chapter
        flog(LEVEL_DEBUG, "Anchor $anchorId not found in any chapter, defaulting to chapter 1");
        return 1;
    }
    
    /**
     * Sanitize anchor to work with frontend navigation
     */
    private function sanitizeAnchor(?string $anchor): ?string
    {
        if (empty($anchor)) {
            return null;
        }
        
        // Extract the fragment (part after #) if it exists
        if (strpos($anchor, '#') !== false) {
            $parts = explode('#', $anchor);
            return end($parts);
        }
        
        return $anchor;
    }
    
    /**
     * Extract titles from navigation structure (unified method)
     * 
     * @param array $navMap Navigation map array
     * @param bool $flattenHierarchy Return flat list vs hierarchical structure
     * @param int $level Current hierarchy level for recursion
     * @return array Extracted titles/items
     */
    private function extractTitlesFromNavigation(array $navMap, bool $flattenHierarchy = true, int $level = 0): array
    {
        $results = [];
        
        foreach ($navMap as $item) {
            if (!empty($item['title'])) {
                if ($flattenHierarchy) {
                    // Return simple title array
                    $results[] = $item['title'];
                } else {
                    // Return structured array with metadata
                    $results[] = [
                        'title' => $item['title'],
                        'anchor' => $item['href'] ?? null,
                        'level' => $level
                    ];
                }
            }
            
            // Recursively extract from children
            if (!empty($item['children'])) {
                $childResults = $this->extractTitlesFromNavigation($item['children'], $flattenHierarchy, $level + 1);
                $results = array_merge($results, $childResults);
            }
        }
        
        return $results;
    }
    
    /**
     * Extract titles directly from NCX file
     */
    private function extractTitlesFromNCX(array $structure): array
    {
        $titles = [];
        
        try {
            // Find and read NCX file
            $ncxContent = null;
            foreach ($structure['manifest'] as $id => $item) {
                if (strpos($item['media-type'], 'ncx') !== false) {
                    $ncxContent = $this->analyzer->getContent($item['href']);
                    break;
                }
            }
            
            if (!$ncxContent) {
                flog(LEVEL_DEBUG, "No NCX file found");
                return [];
            }
            
            // Parse NCX content
            $dom = new DOMDocument();
            @$dom->loadXML($ncxContent);
            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('ncx', 'http://www.daisy.org/z3986/2005/ncx/');
            
            // Extract all navPoint text elements (including nested ones)
            $navPoints = $xpath->query('//ncx:navPoint');
            foreach ($navPoints as $navPoint) {
                $textNode = $xpath->query('ncx:navLabel/ncx:text', $navPoint)->item(0);
                if ($textNode) {
                    $title = trim($textNode->nodeValue);
                    if (!empty($title)) {
                        $titles[] = $title;
                    }
                }
            }
            
            flog(LEVEL_DEBUG, "Extracted " . count($titles) . " titles from NCX");
            
        } catch (Exception $e) {
            flog(LEVEL_WARNING, "Failed to parse NCX file: " . $e->getMessage());
        }
        
        return $titles;
    }
    
    
    
    /**
     * Process cover page from spine following Okular approach
     * Okular processes ALL spine items, including cover pages with SVG content
     */
    private function processCoverPageFromSpine(array $structure, int $chapterNumber): ?array
    {
        // Check if first spine item exists and is a cover page
        if (empty($structure['spine']) || !isset($structure['spine'][0])) {
            return null;
        }
        
        $firstSpineItem = $structure['spine'][0];
        $idref = $firstSpineItem['idref'];
        
        // Check if this looks like a cover page (common patterns)
        if (!preg_match('/(cover|wrap)/i', $idref)) {
            return null;
        }
        
        // Get the manifest item
        if (!isset($structure['manifest'][$idref])) {
            return null;
        }
        
        $manifestItem = $structure['manifest'][$idref];
        
        // Get the raw content from the EPUB
        $rawContent = $this->analyzer->getContent($manifestItem['href']);
        if (!$rawContent) {
            flog(LEVEL_WARNING, "Could not get content for cover page: " . $manifestItem['href']);
            return null;
        }
        
        flog(LEVEL_DEBUG, "Processing cover page from spine: " . $manifestItem['href']);
        
        // Process content following Okular approach (SVG conversion, media handling)
        $basePath = dirname($manifestItem['href']);
        
        // Apply media processing (this will convert SVG to IMG following Okular pattern)
        $processedContent = $this->mediaHandler->processImages($rawContent, $basePath);
        
        // Apply HTML normalization
        $htmlNormalizer = new HTMLNormalizer();
        $processedContent = $htmlNormalizer->normalize($processedContent);
        
        // Add chapter anchor
        $chapterAnchor = '<a id="chapter-anchor-' . $chapterNumber . '" class="chapter-anchor"></a>';
        $finalContent = $chapterAnchor . $processedContent;

        // Extract title from content or use intelligent placeholder
        $extractedTitle = $this->extractTitleFromContent($finalContent, $chapterNumber, 1);

        if ($extractedTitle && !$this->isGenericTitle($extractedTitle)) {
            $coverTitle = $extractedTitle;
        } else {
            // BUG FIX (BUG-004): Use "Cover" without brackets as the placeholder
            // Brackets looked like internal EPUB labeling exposed to users
            $coverTitle = 'Cover';
        }

        return [
            'chapter_number' => $chapterNumber,
            'chapter_title' => $coverTitle,  // Fixed: use 'chapter_title' key to match BookContentParser expectation
            'content' => $finalContent,
            'level' => 0,
            'url' => $manifestItem['href'],
            'source_file' => $manifestItem['href']
        ];
    }
    
    
    /**
     * Sync TOC anchors with actually processed chapters
     * This fixes mismatched anchors when TOC uses different navigation source than content
     */
    private function syncTOCWithProcessedChapters(array $processedChapters): void
    {
        echo "=== SYNCING TOC WITH " . count($processedChapters) . " CHAPTERS ===\n";
        flush();
        ob_flush();
        flog(LEVEL_DEBUG, "Syncing TOC anchors with processed chapters");
        
        // Create mapping from source file to actual chapter number AND title
        $fileToChapterMap = [];
        $titleToChapterMap = [];
        $fileToTitleMap = [];  // Map file to improved title for TOC update

        foreach ($processedChapters as $chapter) {
            if (!empty($chapter['source_file'])) {
                $fileToChapterMap[$chapter['source_file']] = $chapter['chapter_number'];
                $fileToTitleMap[$chapter['source_file']] = $chapter['chapter_title'];

                // Also map by title for better matching - but prioritize first occurrence for duplicates
                $normalizedTitle = $this->normalizeTitle($chapter['chapter_title']);
                if (!isset($titleToChapterMap[$normalizedTitle]) || $chapter['chapter_number'] < $titleToChapterMap[$normalizedTitle]) {
                    $titleToChapterMap[$normalizedTitle] = $chapter['chapter_number'];
                    flog(LEVEL_DEBUG, "Title mapping: '{$chapter['chapter_title']}' -> Chapter {$chapter['chapter_number']} (prioritizing first occurrence)");
                }

                echo "Chapter {$chapter['chapter_number']}: '{$chapter['chapter_title']}' from file '{$chapter['source_file']}'\n";
                flush();
                ob_flush();
                flog(LEVEL_DEBUG, "Chapter {$chapter['chapter_number']}: '{$chapter['chapter_title']}' from file '{$chapter['source_file']}'");
            }
        }

        // Update TOC builder with correct chapter mappings and improved titles
        $this->tocBuilder->remapChapterAnchors($fileToChapterMap, $titleToChapterMap, false, $fileToTitleMap);
    }
    
    /**
     * Normalize title for comparison
     */
    private function normalizeTitle(string $title): string
    {
        // Remove extra whitespace and convert to lowercase
        $title = trim(preg_replace('/\s+/', ' ', strtolower($title)));
        
        // Remove common punctuation
        $title = str_replace([':', ';', ',', '.', '!', '?'], '', $title);
        
        return $title;
    }
    
    /**
     * Process chapters based on TOC entries instead of files
     * This creates individual chapters for each TOC entry with proper anchors
     *
     * @param array $structure EPUB structure from analyzer
     * @param int $startingChapterNumber Starting chapter number (usually 0 or 1 if cover was processed)
     * @param string|null $skipCoverFile File path of cover already processed from spine (to avoid duplicates)
     */
    private function processChaptersFromTOC(array $structure, int $startingChapterNumber = 0, ?string $skipCoverFile = null): array
    {
        $processedChapters = [];
        $tocEntries = $this->tocBuilder->getEntries();
        $chapterNumber = $startingChapterNumber;

        // Create file content cache to avoid re-reading
        $fileContentCache = [];

        // OKULAR ENHANCEMENT: Pre-register ALL files with anchor processor for comprehensive anchor mapping
        // This scans ALL EPUB files (not just TOC files) to register their anchors upfront
        $allFiles = [];
        if (!empty($structure['manifest'])) {
            foreach ($structure['manifest'] as $item) {
                if ($item['media-type'] === 'application/xhtml+xml') {
                    // Skip wrapper files but include all substantial content files
                    if (preg_match('/(\.png\.id-|\.jpg\.id-|\.wrap-|\.(png|jpg|jpeg|gif)\..*\.html?\.xhtml$|wrap\d+\.xhtml|toc\.xhtml)/i', $item['href'])) {
                        continue;
                    }

                    $content = $this->analyzer->getContent($item['href']);
                    if ($content && strlen($content) > 1000) { // At least 1KB of content
                        $allFiles[] = $item['href'];
                    }
                }
            }
        }

        // Create comprehensive file-to-chapter mapping
        $fileToChapterMapping = [];
        foreach ($allFiles as $index => $file) {
            $fileToChapterMapping[$file] = $startingChapterNumber + $index + 1;
        }

        if (!empty($fileToChapterMapping)) {
            flog(LEVEL_DEBUG, "OKULAR-STYLE: Pre-registering " . count($fileToChapterMapping) . " files for comprehensive anchor processing");
            $this->anchorProcessor->preRegisterAllFiles($this->analyzer, $fileToChapterMapping);
        }

        // Detect anchor pattern from TOC entries
        $anchorPattern = $this->detectAnchorPattern($tocEntries);
        flog(LEVEL_DEBUG, "Detected anchor pattern: $anchorPattern");

        // OKULAR FIX: Process ALL spine files, not just TOC entries
        // This ensures files like h-1.htm.xhtml with c11-c22 anchors are processed
        $allSpineFiles = [];
        if (!empty($structure['spine']) && !empty($structure['manifest'])) {
            foreach ($structure['spine'] as $spineItem) {
                $idref = $spineItem['idref'];
                if (isset($structure['manifest'][$idref])) {
                    $manifestItem = $structure['manifest'][$idref];
                    if ($manifestItem['media-type'] === 'application/xhtml+xml') {
                        // Skip wrapper files
                        if (!preg_match('/(\.png\.id-|\.jpg\.id-|\.wrap-|\.(png|jpg|jpeg|gif)\..*\.html?\.xhtml$|wrap\d+\.xhtml|toc\.xhtml)/i', $manifestItem['href'])) {
                            $content = $this->analyzer->getContent($manifestItem['href']);
                            if ($content && strlen($content) > 1000) {
                                $allSpineFiles[] = $manifestItem['href'];
                            }
                        }
                    }
                }
            }
        }

        // First, collect all files referenced by TOC entries
        $tocReferencedFiles = [];
        foreach ($tocEntries as $tocEntry) {
            $originalHref = $tocEntry['original_href'];
            $parts = explode('#', $originalHref);
            $file = $parts[0];
            if (!empty($file)) {
                $tocReferencedFiles[] = $file;
            }
        }
        $tocReferencedFiles = array_unique($tocReferencedFiles);

        // Count TOC entries per file to detect one-file-per-chapter structure
        $tocEntriesPerFile = [];
        foreach ($tocEntries as $entry) {
            $entryFile = explode('#', $entry['original_href'])[0];
            if (!empty($entryFile)) {
                $tocEntriesPerFile[$entryFile] = ($tocEntriesPerFile[$entryFile] ?? 0) + 1;
            }
        }

        // Process TOC entries first (this ensures proper section extraction for multiple entries per file)
        foreach ($tocEntries as $tocEntry) {
            $chapterNumber++;

            // Extract file and anchor from original href
            $originalHref = $tocEntry['original_href'];
            $parts = explode('#', $originalHref);
            $file = $parts[0];
            $anchor = $parts[1] ?? '';

            // Skip image wrapper files
            if (preg_match('/(\.png\.id-|\.jpg\.id-|\.wrap-|\.(png|jpg|jpeg|gif)\..*\.html?\.xhtml$)/i', $file)) {
                continue;
            }

            // BUG FIX (BUG-002): Skip TOC entries that reference the cover file already processed from spine
            // This prevents duplicate cover chapters with different titles ([Cover] vs Cover)
            if ($skipCoverFile !== null && $file === $skipCoverFile) {
                flog(LEVEL_DEBUG, "Skipping TOC entry '{$tocEntry['title']}' - already processed as cover from spine");
                $chapterNumber--; // Decrement because we incremented at loop start but are skipping this entry
                continue;
            }

            // Get file content (with caching)
            if (!isset($fileContentCache[$file])) {
                flog(LEVEL_DEBUG, "Attempting to get content for file: $file");
                $fileContent = $this->analyzer->getContent($file);
                if (!$fileContent) {
                    flog(LEVEL_WARNING, "Could not get content for file: $file (returned empty/null)");
                    continue;
                } else {
                    flog(LEVEL_DEBUG, "Successfully got content for file: $file, length: " . strlen($fileContent));
                }
                $fileContentCache[$file] = $fileContent;
            } else {
                $fileContent = $fileContentCache[$file];
            }

            // Handle section extraction based on anchor presence and content type
            if (!empty($anchor)) {
                // Check if this file has only one TOC entry — if so, skip section extraction
                // (the entire file IS the chapter content)
                $fileEntryCount = $tocEntriesPerFile[$file] ?? 1;

                if ($fileEntryCount <= 1) {
                    // One-file-per-chapter: use full file content, no section extraction needed
                    $sectionContent = $fileContent;
                    flog(LEVEL_DEBUG, "Using full file content for '{$tocEntry['title']}' (single TOC entry for file: {$file})");
                } else {
                    // Multiple TOC entries share this file — need section extraction
                    // For volume headers, extract minimal content
                    if (preg_match('/\b(volume|vol)\b/i', $tocEntry['title'])) {
                        $sectionContent = $this->extractVolumeHeader($anchor, $tocEntry['title']);
                        flog(LEVEL_DEBUG, "Extracted volume header for: {$tocEntry['title']}, length: " . strlen($sectionContent));
                    } else {
                        $sectionContent = $this->extractSectionContent($fileContent, $anchor, $anchorPattern);
                        $cleanedContent = trim(strip_tags($sectionContent));
                        flog(LEVEL_DEBUG, "Section extraction for '{$tocEntry['title']}': length=" . strlen($sectionContent) . ", cleaned_length=" . strlen($cleanedContent));

                        if (strlen($cleanedContent) < 50) {
                            // Section extraction failed — fall back to full content
                            if (!$this->shouldExtractSections($fileContent, $structure)) {
                                $sectionContent = $fileContent;
                                flog(LEVEL_DEBUG, "Using full file content for: {$tocEntry['title']} (section extraction failed)");
                            }
                        }
                    }
                }
            } else {
                // No anchor, use full file content (common for one-file-per-chapter)
                $sectionContent = $fileContent;
            }

            // Process anchors - different handling for different EPUB types
            if (!$this->shouldExtractSections($fileContent, $structure)) {
                // For full-file content (like Gutenberg EPUBs), we need careful anchor processing
                // The issue may be in how anchors are mapped to chapters, not whether to process them
                flog(LEVEL_DEBUG, "Processing anchors for full-file content: $file, chapter: $chapterNumber");
                $sectionContent = $this->anchorProcessor->processAnchors($sectionContent, $file, $chapterNumber);
            } else {
                // Standard anchor processing for section-based content
                $sectionContent = $this->anchorProcessor->processAnchors($sectionContent, $file, $chapterNumber);
            }

            // Handle media
            $sourceDir = dirname($file);
            $sectionContent = $this->mediaHandler->processImages($sectionContent, $sourceDir);
            $sectionContent = $this->mediaHandler->processVideoTags($sectionContent, $sourceDir);
            $sectionContent = $this->mediaHandler->processAudioTags($sectionContent, $sourceDir);
            $sectionContent = $this->mediaHandler->extractBase64Images($sectionContent);

            // Normalize HTML
            $sectionContent = $this->normalizer->normalize($sectionContent);

            // Extract page breaks from HTML before adding anchors
            $pageBreaks = $this->extractPageBreaks($sectionContent);
            $pageRanges = $this->buildPageRanges($pageBreaks, $sectionContent);

            if (!empty($pageRanges)) {
                flog(LEVEL_DEBUG, sprintf(
                    "Chapter %d: Found %d pages (page %d-%d)",
                    $chapterNumber,
                    count($pageRanges),
                    $pageRanges[0]['page'],
                    $pageRanges[count($pageRanges) - 1]['page']
                ), 'parsing');
            }

            // Add chapter anchor and preserve original anchor
            $chapterAnchor = '<a id="chapter-anchor-' . $chapterNumber . '" class="chapter-anchor"></a>';
            if (!empty($anchor)) {
                $chapterAnchor .= '<a id="' . $anchor . '" name="' . $anchor . '"></a>';
            }
            $sectionContent = $chapterAnchor . $sectionContent;

            // OKULAR ENHANCEMENT: Use improved title extraction from actual content
            $chapterTitle = $tocEntry['title'];

            // Always try to extract a better title from actual section content
            $extractedTitle = $this->extractTitleFromContent($sectionContent, $chapterNumber, count($processedChapters) + 1);

            // Use extracted title if it's more descriptive than TOC title
            if ($extractedTitle && !$this->isGenericTitle($extractedTitle)) {
                // Check if extracted title is actually better than TOC title
                if ($this->isGenericTitle($chapterTitle) || strlen($extractedTitle) > strlen($chapterTitle)) {
                    flog(LEVEL_DEBUG, "Enhanced title for chapter $chapterNumber: '$chapterTitle' -> '$extractedTitle'");
                    $chapterTitle = $extractedTitle;
                }
            } elseif ($this->isGenericTitle($chapterTitle)) {
                // Fallback: use file-based extraction if content extraction failed
                $betterTitle = $this->findTitleForFile($file);
                if ($betterTitle && strlen($betterTitle) > strlen($chapterTitle)) {
                    flog(LEVEL_DEBUG, "Enhanced title for chapter $chapterNumber: '$chapterTitle' -> '$betterTitle' (file-based)");
                    $chapterTitle = $betterTitle;
                } else {
                    // Final fallback: generate descriptive placeholder
                    $chapterTitle = $this->generateDescriptivePlaceholder($chapterNumber, count($processedChapters) + 1, $file);
                    flog(LEVEL_DEBUG, "Generated placeholder title for chapter $chapterNumber: '$chapterTitle'");
                }
            }

            // Store processed chapter
            $processedChapters[] = [
                'chapter_number' => $chapterNumber,
                'chapter_title' => $chapterTitle,
                'content' => $sectionContent,
                'level' => $tocEntry['level'],
                'source_file' => $file,
                'anchors' => $this->anchorProcessor->getAnchorsForSection($file),
                'page_ranges' => $pageRanges  // NEW: Page break data for annotation matching
            ];

            flog(LEVEL_DEBUG, "Processed TOC-based chapter $chapterNumber: {$tocEntry['title']} (anchor: $anchor)");
        }

        // Process spine files that weren't referenced by any TOC entry
        // Bug Fix (Feature 042): Detect chapter continuation files and merge them
        foreach ($allSpineFiles as $spineFile) {
            // Skip files already processed as TOC entries
            if (in_array($spineFile, $tocReferencedFiles)) {
                continue;
            }

            // Bug Fix (Feature 042): Check if this is a continuation file (e.g., chapter002.xhtml after chapter001.xhtml)
            // Pattern: chapterXXX.xhtml where XXX > 001
            $isContinuation = false;
            $parentChapterIndex = null;

            if (preg_match('/^(.+\/)?chapter(\d+)\.(xhtml?|html)$/i', $spineFile, $matches)) {
                $chapterNum = (int)$matches[2];
                if ($chapterNum > 1) {
                    // This might be a continuation - check if chapter001 exists in TOC
                    $baseChapterFile = ($matches[1] ?? '') . 'chapter001.' . $matches[3];
                    if (in_array($baseChapterFile, $tocReferencedFiles)) {
                        // Find the chapter that contains chapter001
                        foreach ($processedChapters as $idx => $chapter) {
                            if ($chapter['source_file'] === $baseChapterFile) {
                                $isContinuation = true;
                                $parentChapterIndex = $idx;
                                flog(LEVEL_DEBUG, "Detected continuation file: $spineFile is part of chapter {$chapter['chapter_number']} ({$chapter['chapter_title']})");
                                break;
                            }
                        }
                    }
                }
            }

            // Bug Fix: Detect Calibre split files (e.g., part0009_split_001.html after part0009_split_000.html)
            // Calibre splits large chapters into multiple files with _split_NNN suffix
            // The TOC typically references only _split_000, content is in _split_001+
            if (!$isContinuation && preg_match('/^(.+\/)?part(\d+)_split_(\d+)\.(xhtml?|html)$/i', $spineFile, $matches)) {
                $partNum = $matches[2];
                $splitNum = (int)$matches[3];
                $extension = $matches[4];
                $pathPrefix = $matches[1] ?? '';

                // Only process split files > 000 (000 is referenced by TOC, 001+ are continuations)
                if ($splitNum > 0) {
                    // Look for the base split_000 file in TOC-referenced files
                    $baseFile = $pathPrefix . 'part' . $partNum . '_split_000.' . $extension;

                    // Find the chapter that contains the _split_000 file
                    foreach ($processedChapters as $idx => $chapter) {
                        if (isset($chapter['source_file']) && $chapter['source_file'] === $baseFile) {
                            $isContinuation = true;
                            $parentChapterIndex = $idx;
                            flog(LEVEL_DEBUG, "Detected Calibre split continuation: $spineFile is part of chapter {$chapter['chapter_number']} ({$chapter['chapter_title']})");
                            break;
                        }
                    }
                }
            }

            // Only process if it's a continuation file
            // Files not in NAVMAP and not continuations (like nav.xhtml, story_page.xhtml) are skipped
            if (!$isContinuation) {
                flog(LEVEL_DEBUG, "Skipping spine file not in NAVMAP and not a continuation: $spineFile");
                continue;
            }

            // Get file content
            if (!isset($fileContentCache[$spineFile])) {
                $fileContent = $this->analyzer->getContent($spineFile);
                if (!$fileContent) {
                    continue;
                }
                $fileContentCache[$spineFile] = $fileContent;
            } else {
                $fileContent = $fileContentCache[$spineFile];
            }

            // Process anchors for comprehensive coverage
            $tempChapterNum = $processedChapters[$parentChapterIndex]['chapter_number'];
            $sectionContent = $this->anchorProcessor->processAnchors($fileContent, $spineFile, $tempChapterNum);

            // Handle media
            $sourceDir = dirname($spineFile);
            $sectionContent = $this->mediaHandler->processImages($sectionContent, $sourceDir);
            $sectionContent = $this->mediaHandler->processVideoTags($sectionContent, $sourceDir);
            $sectionContent = $this->mediaHandler->processAudioTags($sectionContent, $sourceDir);
            $sectionContent = $this->mediaHandler->extractBase64Images($sectionContent);

            // Normalize HTML
            $sectionContent = $this->normalizer->normalize($sectionContent);

            // Merge content into existing chapter
            $processedChapters[$parentChapterIndex]['content'] .= "\n" . $sectionContent;
            flog(LEVEL_DEBUG, "Merged continuation file $spineFile into chapter {$processedChapters[$parentChapterIndex]['chapter_number']}");
        }

        // Debug: Log chapter numbers before returning
        $chapterNums = array_map(function($ch) { return $ch['chapter_number']; }, $processedChapters);
        flog(LEVEL_DEBUG, "processChaptersFromTOC returning chapters: " . json_encode($chapterNums));

        return $processedChapters;
    }

    /**
     * Determine if we should extract sections from a file or use the full file content
     * For Gutenberg EPUBs and similar structures, each file is typically a complete chapter
     */
    private function shouldExtractSections(string $fileContent, array $structure): bool
    {
        // For Gutenberg EPUBs, typically each XHTML file is a complete chapter
        if (isset($structure['special_case']) && $structure['special_case'] === EPUBStructureAnalyzer::SPECIAL_CASE_GUTENBERG) {
            return false;
        }

        // If the file content is relatively small (< 100KB), it's likely a complete chapter
        if (strlen($fileContent) < 100000) {
            return false;
        }

        // If there are very few anchor tags in the content, section extraction may not be meaningful
        $anchorCount = preg_match_all('/<[^>]*(?:id|name)=["\'][^"\']+["\'][^>]*>/i', $fileContent);
        if ($anchorCount < 3) {
            return false;
        }

        return true;
    }

    /**
     * Detect anchor pattern from TOC entries
     */
    private function detectAnchorPattern(array $tocEntries): string
    {
        // Collect all anchors from TOC entries
        $anchors = [];
        foreach ($tocEntries as $entry) {
            if (!empty($entry['original_href']) && strpos($entry['original_href'], '#') !== false) {
                $anchor = explode('#', $entry['original_href'])[1];
                if (!empty($anchor)) {
                    $anchors[] = $anchor;
                }
            }
        }

        if (empty($anchors)) {
            return '[^"\']+';
        }

        // Try to detect common patterns
        $patterns = [];
        foreach ($anchors as $anchor) {
            // Extract pattern - look for common prefixes followed by numbers
            if (preg_match('/^([a-z]+)([0-9]+)$/i', $anchor, $matches)) {
                $prefix = $matches[1];
                $patterns[$prefix] = ($patterns[$prefix] ?? 0) + 1;
            }
        }

        if (!empty($patterns)) {
            // Find most common pattern
            $mostCommon = array_keys($patterns, max($patterns))[0];
            return $mostCommon . '\\d+';
        }

        // Fallback: match any anchor
        return '[^"\']+';
    }

    /**
     * Extract content for a specific section based on anchor
     */
    private function extractSectionContent(string $content, string $anchor, string $anchorPattern = null): string
    {
        // Look for the anchor in the content
        $findAnchorPattern = '/(<[^>]*(?:id|name)=["\']' . preg_quote($anchor, '/') . '["\'][^>]*>)/i';

        if (preg_match($findAnchorPattern, $content, $matches, PREG_OFFSET_CAPTURE)) {
            $startPos = $matches[0][1];

            // Find the next anchor or significant heading to determine section end
            // Use the detected pattern or generic fallback
            $patternToUse = $anchorPattern ?: '[^"\']+';
            $nextAnchorPattern = '/(<(?!span[^>]*epub:type=["\']pagebreak)(?!span[^>]*role=["\']doc-pagebreak)[^>]*(?:id|name)=["\'](?!pg_\d+["\'])(?!fig\d+["\'])(?!fn_?\d+["\'])' . $patternToUse . '["\'][^>]*>|<h[1-6][^>]*>)/i';

            // Search for next section starting after current anchor
            $searchStart = $startPos + strlen($matches[0][0]);
            if (preg_match($nextAnchorPattern, $content, $nextMatches, PREG_OFFSET_CAPTURE, $searchStart)) {
                $endPos = $nextMatches[0][1];
                $sectionContent = substr($content, $startPos, $endPos - $startPos);
            } else {
                // No next anchor found, take rest of content
                $sectionContent = substr($content, $startPos);
            }

            // Also include some content before the anchor for context (previous paragraph)
            $contextPattern = '/(<p[^>]*>.*?<\/p>)\\s*' . preg_quote($matches[0][0], '/') . '/is';
            if (preg_match($contextPattern, $content, $contextMatches)) {
                $contextStart = strpos($content, $contextMatches[1]);
                $sectionContent = substr($content, $contextStart, (strlen($sectionContent) + $startPos - $contextStart));
            }

            return $sectionContent;
        }

        // Fallback: return full content if anchor not found
        flog(LEVEL_WARNING, "Anchor '$anchor' not found in content, returning full content");
        return $content;
    }

    /**
     * Extract just the volume/part header content, not the full chapter
     */
    private function extractVolumeHeader(string $anchor, string $title): string
    {
        // Use the title parameter from TOC entry
        if (!empty($title)) {
            $volumeTitle = $title;
        } else {
            // Fallback: create title from anchor or generate based on common patterns
            if (preg_match('/vol(\d+)/i', $anchor, $matches)) {
                $volumeNumber = $matches[1];
                $volumeTitle = "VOLUME " . strtoupper($this->numberToRoman($volumeNumber));
            } else {
                $volumeTitle = ucwords(str_replace(['_', '-'], ' ', $anchor));
            }
        }

        // Add anchor tag for navigation
        $anchorTag = '<a id="chapter-anchor-' . htmlspecialchars($anchor) . '" class="chapter-anchor"></a>';

        // Create simple, clean volume header without duplicating title or adding unwanted text
        $volumeContent = $anchorTag . '<div class="volume-header" style="text-align: center; margin: 40px 0; padding: 20px;">';
        $volumeContent .= '<h1 style="font-size: 2.5em; margin: 0; color: #333; font-weight: bold;">' . htmlspecialchars($volumeTitle) . '</h1>';
        $volumeContent .= '</div>';

        flog(LEVEL_DEBUG, "Created volume header for: $volumeTitle (anchor: $anchor)");
        return $volumeContent;
    }

    /**
     * Convert number to Roman numerals
     */
    private function numberToRoman(int $number): string
    {
        $map = [
            1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V',
            6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X'
        ];
        return $map[$number] ?? (string)$number;
    }

    /**
     * Unicode-aware word counting function
     * Fixes issue with str_word_count not supporting Cyrillic and other Unicode scripts
     */
    private function countWords(string $text): int {
        // Remove extra whitespace and trim
        $text = preg_replace('/\s+/', ' ', trim($text));

        // Handle empty text
        if (empty($text)) {
            return 0;
        }

        // Use Unicode-aware word boundary splitting
        // This supports all Unicode scripts including Cyrillic, Arabic, Chinese, etc.
        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);

        return count($words);
    }

    /**
     * Find a meaningful title for a file from TOC entries or content
     */
    private function findTitleForFile(string $file): ?string
    {
        // Try to find a TOC entry that references this file
        $tocEntries = $this->tocBuilder->getEntries();
        foreach ($tocEntries as $entry) {
            if (strpos($entry['original_href'], $file) !== false) {
                return $entry['title'];
            }
        }

        // Extract chapter titles from file content
        if ($content = $this->analyzer->getContent($file)) {
            // Look for chapter headings in various formats
            $patterns = [
                '/>\s*Chapter\s+([IVXLC]+)\.\s*([^<\n]+)/i',           // "Chapter XV. Tom as King"
                '/>\s*Chapter\s+(\d+)\.\s*([^<\n]+)/i',                // "Chapter 15. Tom as King"
                '/>\s*(Chapter\s+[IVXLC]+[^<\n]*)/i',                  // "Chapter XV Tom as King"
                '/>\s*(Chapter\s+\d+[^<\n]*)/i',                       // "Chapter 15 Tom as King"
                '/<h[1-6][^>]*>\s*([^<]+)\s*<\/h[1-6]>/i',            // Any heading tag
                '/>\s*([IVX]+\.\s*[^<\n.]{10,})/i',                   // Roman numerals with description
                '/>\s*(\d+\.\s*[^<\n.]{10,})/i'                       // Arabic numerals with description
            ];

            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $content, $matches)) {
                    $title = isset($matches[2]) ? trim($matches[1] . '. ' . $matches[2]) : trim($matches[1]);
                    $title = strip_tags($title);
                    $title = preg_replace('/\s+/', ' ', $title);

                    // Skip generic titles
                    if (!empty($title) &&
                        !preg_match('/project gutenberg|ebook|the complete|full text/i', $title) &&
                        strlen($title) > 5 && strlen($title) < 100) {
                        flog(LEVEL_DEBUG, "Extracted chapter title from $file: $title");
                        return $title;
                    }
                }
            }

            // Fallback: extract title from <title> tag if nothing else found
            if (preg_match('/<title[^>]*>([^<]+)<\/title>/i', $content, $matches)) {
                $title = trim(strip_tags($matches[1]));
                if (!empty($title) && !preg_match('/project gutenberg|ebook|complete/i', $title)) {
                    return $title;
                }
            }
        }

        return null;
    }

    /**
     * Extract title from actual chapter content (HTML)
     * Looks for headings in the content to get the real chapter title
     */
    private function extractTitleFromContent(string $content, int $chapterNumber, int $totalChapters): ?string
    {
        // Strip out anchor tags to avoid matching them
        $cleanContent = preg_replace('/<a[^>]*class="chapter-anchor"[^>]*>.*?<\/a>/is', '', $content);

        // Try multiple heading patterns in order of preference
        $patterns = [
            // Pattern 1: h1/h2/h3 tags with substantial content
            '/<h[123][^>]*>\s*([^<]{5,}?)\s*<\/h[123]>/i',
            // Pattern 2: Strong/bold text that looks like a title (at start of content)
            '/^[^a-zA-Z]*<(?:strong|b)[^>]*>\s*([^<]{10,100}?)\s*<\/(?:strong|b)>/is',
            // Pattern 3: First paragraph if it's short and title-like (with bold)
            '/<p[^>]*>\s*<(?:strong|b)[^>]*>\s*([^<]{10,80}?)\s*<\/(?:strong|b)>\s*<\/p>/is',
            // Pattern 4: First short paragraph as fallback (author names, intro text)
            '/<p[^>]*>\s*([^<]{10,60}?)\s*<\/p>/is',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $cleanContent, $matches)) {
                $title = trim(strip_tags($matches[1]));
                $title = preg_replace('/\s+/', ' ', $title);

                // Skip if it's just numbers or too generic
                if (strlen($title) >= 5 &&
                    strlen($title) <= 150 &&
                    !preg_match('/^[\d\s\.\-_]+$/', $title) &&
                    !preg_match('/^(chapter|section|part|book|volume)\s*$/i', $title)) {

                    flog(LEVEL_DEBUG, "Extracted title from content for chapter $chapterNumber: '$title'");
                    return $title;
                }
            }
        }

        return null;
    }

    /**
     * Check if a title is generic/placeholder
     * Public static so TOCBuilder can reuse this logic
     */
    public static function isGenericTitle(string $title): bool
    {
        $title = trim($title);

        // Check for very short titles
        if (strlen($title) < 5) {
            return true;
        }

        // Check for placeholder patterns
        $genericPatterns = [
            '/^chapter\s*$/i',                          // Just "Chapter"
            '/^chapter\s+\d+\s*$/i',                    // "Chapter 1", "Chapter 2"
            '/^section\s*$/i',                          // Just "Section"
            '/^section\s+\d+\s*$/i',                    // "Section 1"
            '/^part\s+\d+\s*$/i',                       // "Part 1"
            '/^book\s+\d+\s*$/i',                       // "Book 1"
            '/^volume\s+[ivxlc]+\s*$/i',               // "Volume I"
            '/^[ivxlc]+\s*$/i',                         // Just "I", "II", "III"
            '/^\d+\s*$/i',                              // Just "1", "2", "3"
            '/^untitled\s*$/i',                         // "Untitled"
            '/^content\s*(block|section)?\s*\d*$/i',    // "Content", "Content Block 5"
            '/split[_\s]+\d+\s*$/i',                    // "xxx Split 000", "Styled Split 001"
            '/^[a-z]+\s+styled\s+split\s+\d+$/i',       // "Comprehension Styled Split 000"
        ];

        foreach ($genericPatterns as $pattern) {
            if (preg_match($pattern, $title)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Generate descriptive placeholder title based on position and context
     */
    private function generateDescriptivePlaceholder(int $chapterNumber, int $totalChapters, string $sourceFile): string
    {
        // Determine if this is front matter, main content, or back matter
        $position = $chapterNumber / $totalChapters;

        // Analyze filename for clues
        $filename = basename($sourceFile);
        $filenameLower = strtolower($filename);

        // Front matter detection (first 10% of book)
        if ($position < 0.1) {
            if (preg_match('/(cover|title|copyright|dedication|preface|foreword|intro)/i', $filenameLower)) {
                if (strpos($filenameLower, 'cover') !== false) {
                    return '[Cover]';
                } elseif (strpos($filenameLower, 'title') !== false) {
                    return '[Title Page]';
                } elseif (strpos($filenameLower, 'copyright') !== false) {
                    return '[Copyright]';
                } elseif (strpos($filenameLower, 'dedication') !== false) {
                    return '[Dedication]';
                } elseif (strpos($filenameLower, 'preface') !== false) {
                    return '[Preface]';
                } elseif (strpos($filenameLower, 'foreword') !== false) {
                    return '[Foreword]';
                } elseif (preg_match('/(intro|introduction)/i', $filenameLower)) {
                    return '[Introduction]';
                }
            }
            return '[Front Matter - Section ' . $chapterNumber . ']';
        }

        // Back matter detection (last 10% of book)
        if ($position > 0.9) {
            if (preg_match('/(epilogue|afterword|appendix|glossary|index|bibliography|license|gutenberg)/i', $filenameLower)) {
                if (strpos($filenameLower, 'epilogue') !== false) {
                    return '[Epilogue]';
                } elseif (strpos($filenameLower, 'afterword') !== false) {
                    return '[Afterword]';
                } elseif (strpos($filenameLower, 'appendix') !== false) {
                    return '[Appendix]';
                } elseif (strpos($filenameLower, 'glossary') !== false) {
                    return '[Glossary]';
                } elseif (strpos($filenameLower, 'index') !== false) {
                    return '[Index]';
                } elseif (strpos($filenameLower, 'bibliography') !== false) {
                    return '[Bibliography]';
                } elseif (preg_match('/(license|gutenberg)/i', $filenameLower)) {
                    return '[License Information]';
                }
            }
            return '[Back Matter - Section ' . $chapterNumber . ']';
        }

        // Main content - show relative position
        // Calculate which "third" of main content this is in
        $mainContentPosition = ($position - 0.1) / 0.8; // Normalize to 0-1 within main content

        if ($mainContentPosition < 0.33) {
            return '[Content - Early Section ' . $chapterNumber . ']';
        } elseif ($mainContentPosition < 0.67) {
            return '[Content - Middle Section ' . $chapterNumber . ']';
        } else {
            return '[Content - Later Section ' . $chapterNumber . ']';
        }
    }

    /**
     * Extract page breaks from EPUB HTML content
     *
     * Searches for EPUB 3 standard page break markers and common variations
     * to build a map of page numbers to character positions.
     *
     * @param string $htmlContent HTML chapter content
     * @return array Page breaks with page numbers and positions
     */
    private function extractPageBreaks(string $htmlContent): array
    {
        $pageBreaks = [];

        // EPUB 3 standard and common page break patterns
        $patterns = [
            // EPUB 3 standard: <span epub:type="pagebreak" title="123"/>
            '/<span[^>]*epub:type=["\']pagebreak["\'][^>]*title=["\'](\d+)["\'][^>]*>/i',

            // Alternative attribute order
            '/<span[^>]*title=["\'](\d+)["\'][^>]*epub:type=["\']pagebreak["\'][^>]*>/i',

            // Class-based with data attribute
            '/<span[^>]*class=["\'][^"\']*pagebreak[^"\']*["\'][^>]*data-page=["\'](\d+)["\'][^>]*>/i',

            // Anchor-based pagebreaks (common in older EPUBs)
            '/<a[^>]*id=["\']page(\d+)["\'][^>]*class=["\'][^"\']*pagebreak[^"\']*["\'][^>]*>/i',

            // Calibre format
            '/<div[^>]*class=["\'][^"\']*calibre_pb[^"\']*["\'][^>]*title=["\'](\d+)["\'][^>]*>/i',

            // Simple id-based anchors
            '/<a[^>]*id=["\']page[_-]?(\d+)["\'][^>]*>/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $htmlContent, $matches, PREG_OFFSET_CAPTURE)) {
                foreach ($matches[1] as $match) {
                    $pageNumber = (int)$match[0];
                    $position = $match[1];

                    // Only add if not already found (avoid duplicates from multiple patterns)
                    $exists = false;
                    foreach ($pageBreaks as $existing) {
                        if ($existing['page_number'] === $pageNumber) {
                            $exists = true;
                            break;
                        }
                    }

                    if (!$exists && $pageNumber > 0) {
                        $pageBreaks[] = [
                            'page_number' => $pageNumber,
                            'character_position' => $position,
                        ];
                    }
                }
            }
        }

        // Sort by character position
        usort($pageBreaks, function($a, $b) {
            return $a['character_position'] <=> $b['character_position'];
        });

        return $pageBreaks;
    }

    /**
     * Build page ranges with start/end positions and sample text
     *
     * Takes page break positions and creates ranges showing which text
     * belongs to each page. This is used for page-based annotation matching.
     *
     * @param array $pageBreaks Page breaks from extractPageBreaks()
     * @param string $htmlContent Full HTML content of chapter
     * @return array Page ranges with positions and sample text
     */
    private function buildPageRanges(array $pageBreaks, string $htmlContent): array
    {
        if (empty($pageBreaks)) {
            return [];
        }

        $ranges = [];
        $textContent = strip_tags($htmlContent);
        $textLength = strlen($textContent);

        for ($i = 0; $i < count($pageBreaks); $i++) {
            $currentPage = $pageBreaks[$i]['page_number'];
            $startPos = $pageBreaks[$i]['character_position'];

            // End position is start of next page, or end of chapter
            $endPos = isset($pageBreaks[$i + 1])
                ? $pageBreaks[$i + 1]['character_position']
                : $textLength;

            // Clamp to text boundaries
            $startPos = max(0, min($startPos, $textLength));
            $endPos = max($startPos, min($endPos, $textLength));

            // Extract sample text for debugging (first 50 and last 50 chars)
            $sampleLength = 50;
            $startText = '';
            $endText = '';

            if ($startPos < $textLength) {
                $startText = substr($textContent, $startPos, $sampleLength);
                $startText = trim(preg_replace('/\s+/', ' ', $startText));
            }

            if ($endPos > $sampleLength) {
                $endText = substr($textContent, max(0, $endPos - $sampleLength), $sampleLength);
                $endText = trim(preg_replace('/\s+/', ' ', $endText));
            }

            $ranges[] = [
                'page' => $currentPage,
                'start_pos' => $startPos,
                'end_pos' => $endPos,
                'start_text' => $startText,
                'end_text' => $endText,
            ];
        }

        return $ranges;
    }

    /**
     * Extract page ranges from AnchorProcessor after content processing
     * This method leverages the page anchors detected during anchor processing
     * and creates a comprehensive page range structure for annotation matching.
     *
     * @param AnchorProcessor $anchorProcessor The processor that detected page anchors
     * @param array $chapters Processed chapters array
     * @param string $combinedContent Full combined content for position calculation
     * @return array|null Page ranges data structure or null if no pages detected
     */
    private function extractPageRangesFromAnchors(AnchorProcessor $anchorProcessor, array $chapters, string $combinedContent): ?array
    {
        $pageAnchors = $anchorProcessor->getPageAnchors();

        if (empty($pageAnchors)) {
            flog(LEVEL_INFO, "No page anchors detected in EPUB (no print page numbers)", 'parsing');
            return null;
        }

        flog(LEVEL_INFO, "Found " . count($pageAnchors) . " page anchors", 'parsing');

        // Check if this is a filepos EPUB (needs INDEX mapping)
        if ($anchorProcessor->hasFilePosPattern()) {
            flog(LEVEL_INFO, "Detected filepos pattern - will attempt INDEX mapping", 'parsing');
            $pageAnchors = $this->mapFilePosToPages($pageAnchors, $chapters);

            if (empty($pageAnchors)) {
                flog(LEVEL_WARNING, "FilePos mapping failed - no INDEX found or no valid mappings", 'parsing');
                return null;
            }

            flog(LEVEL_DEBUG, "After mapping, first page anchor: " . json_encode($pageAnchors[0] ?? []), 'parsing');
        }

        // Extract text context around each page marker for context-based matching
        // This approach is more reliable than positions due to page numbering offsets
        // between different EPUB editions/platforms (e.g., Google Play Books vs EPUB internal numbering)
        $textOnlyContent = strip_tags($combinedContent);
        $contextWords = 15; // Number of words to capture before/after page marker

        foreach ($pageAnchors as &$page) {
            // Find position of this page anchor in HTML
            $searchValue = isset($page['filepos_original']) ? $page['filepos_original'] : $page['page_number'];
            $anchorPattern = 'data-page-number="' . $searchValue . '"';
            $htmlPosition = strpos($combinedContent, $anchorPattern);

            if ($htmlPosition !== false) {
                // Convert to text position
                $htmlBeforeAnchor = substr($combinedContent, 0, $htmlPosition);
                $textBeforeAnchor = strip_tags($htmlBeforeAnchor);
                $textPosition = strlen($textBeforeAnchor);

                // Extract context: N words before and after page marker
                $words = preg_split('/\s+/', $textOnlyContent, -1, PREG_SPLIT_NO_EMPTY);

                // Find word index at this position
                $currentPos = 0;
                $wordIndex = 0;
                foreach ($words as $idx => $word) {
                    if ($currentPos >= $textPosition) {
                        $wordIndex = $idx;
                        break;
                    }
                    $currentPos += strlen($word) + 1; // +1 for space
                }

                // Extract start_context (N words before marker)
                $startIndex = max(0, $wordIndex - $contextWords);
                $startWords = array_slice($words, $startIndex, $contextWords);
                $page['start_context'] = implode(' ', $startWords);

                // Extract end_context (N words after marker)
                $endWords = array_slice($words, $wordIndex, $contextWords);
                $page['end_context'] = implode(' ', $endWords);

                // Keep positions for backward compatibility
                $page['start_pos'] = $textPosition;

                flog(LEVEL_DEBUG, sprintf(
                    "Page %d context: start='%s...' end='%s...'",
                    $page['page_number'],
                    substr($page['start_context'], 0, 30),
                    substr($page['end_context'], 0, 30)
                ), 'parsing');
            } else {
                flog(LEVEL_WARNING, "Could not find position for page {$page['page_number']}", 'parsing');
                $page['start_pos'] = 0;
                $page['start_context'] = '';
                $page['end_context'] = '';
            }
        }
        unset($page);

        // Sort by page number
        usort($pageAnchors, function($a, $b) {
            return $a['page_number'] <=> $b['page_number'];
        });

        // Calculate end_pos for backward compatibility (will be deprecated in favor of contexts)
        for ($i = 0; $i < count($pageAnchors) - 1; $i++) {
            $pageAnchors[$i]['end_pos'] = $pageAnchors[$i + 1]['start_pos'];
        }
        if (count($pageAnchors) > 0) {
            $pageAnchors[count($pageAnchors) - 1]['end_pos'] = strlen($textOnlyContent);
        }

        // Simplify: Group page numbers by chapter for storage
        // Format: ['chapter_number' => [page1, page2, page3, ...]]
        $pagesByChapter = [];
        foreach ($pageAnchors as $page) {
            $chapterNum = $page['chapter'];
            if (!isset($pagesByChapter[$chapterNum])) {
                $pagesByChapter[$chapterNum] = [];
            }
            $pagesByChapter[$chapterNum][] = $page['page_number'];
        }

        // Sort page numbers within each chapter
        foreach ($pagesByChapter as $chapterNum => &$pages) {
            sort($pages, SORT_NUMERIC);
        }
        unset($pages);

        flog(LEVEL_INFO, sprintf(
            "Detected %d pages across %d chapters",
            count($pageAnchors),
            count($pagesByChapter)
        ), 'parsing');

        return [
            'pages_by_chapter' => $pagesByChapter,
            'total_pages' => count($pageAnchors),
            'pattern_detected' => $pageAnchors[0]['pattern'] ?? 'unknown',
            'has_print_pages' => true
        ];
    }

    /**
     * Convert book-level (combined content) positions to chapter-relative positions
     *
     * Page boundaries are initially calculated from combined content positions,
     * but annotation matching works with individual chapter HTML files.
     * This method converts the positions to be relative to each chapter's start.
     *
     * @param array $pageAnchors Page anchors with book-level positions
     * @param array $chapters Processed chapters array
     * @param string $combinedContent Full combined content
     * @return array Page anchors with chapter-relative positions
     */
    private function convertToChapterRelativePositions(array $pageAnchors, array $chapters, string $combinedContent): array
    {
        // Build chapter offset map (position where each chapter starts in text-only combined content)
        // IMPORTANT: Use text-only content to match the coordinate system used in page positions
        $chapterOffsets = [];
        $currentOffset = 0;

        foreach ($chapters as $chapter) {
            $chapterNum = $chapter['chapter_number'];
            $chapterOffsets[$chapterNum] = $currentOffset;

            // Add this chapter's TEXT-ONLY content length to offset
            // Use strip_tags() to match the coordinate system used for page boundaries
            $chapterContent = $chapter['content'];
            $chapterTextOnly = strip_tags($chapterContent);
            $currentOffset += strlen($chapterTextOnly);

            // No need to account for HTML separators since we're using text-only positions

            flog(LEVEL_DEBUG, "Chapter {$chapterNum} text-only offset: {$chapterOffsets[$chapterNum]}", 'parsing');
        }

        // Convert each page's positions to chapter-relative
        foreach ($pageAnchors as &$page) {
            $chapterNum = $page['chapter'];

            if (!isset($chapterOffsets[$chapterNum])) {
                flog(LEVEL_WARNING, "Cannot find offset for chapter {$chapterNum} when converting page {$page['page_number']} positions", 'parsing');
                continue;
            }

            $chapterOffset = $chapterOffsets[$chapterNum];

            // Convert: chapter-relative = book-level - chapter-offset
            $originalStart = $page['start_pos'];
            $originalEnd = $page['end_pos'];

            $page['start_pos'] = max(0, $originalStart - $chapterOffset);
            $page['end_pos'] = max(0, $originalEnd - $chapterOffset);

            flog(LEVEL_DEBUG, sprintf(
                "Page %d (ch %d): Converted positions [%d, %d] -> [%d, %d] (offset: %d)",
                $page['page_number'],
                $chapterNum,
                $originalStart,
                $originalEnd,
                $page['start_pos'],
                $page['end_pos'],
                $chapterOffset
            ), 'parsing');
        }
        unset($page);

        return $pageAnchors;
    }

    /**
     * Map filepos anchors to actual page numbers using INDEX
     * For Google Play Books EPUBs that use filepos markers instead of direct page numbers
     *
     * @param array $pageAnchors Page anchors with filepos IDs
     * @param array $chapters All processed chapters to search for INDEX
     * @return array Updated page anchors with mapped page numbers
     */
    private function mapFilePosToPages(array $pageAnchors, array $chapters): array
    {
        // Find the INDEX chapter (usually at the end, titled "Index")
        $indexChapter = null;
        flog(LEVEL_DEBUG, "Searching for INDEX chapter among " . count($chapters) . " chapters", 'parsing');
        foreach ($chapters as $chapter) {
            $title = strtolower($chapter['chapter_title'] ?? '');
            flog(LEVEL_DEBUG, "Checking chapter: '$title'", 'parsing');
            if (strpos($title, 'index') !== false) {
                $indexChapter = $chapter;
                flog(LEVEL_INFO, "Found INDEX chapter: '{$chapter['chapter_title']}'", 'parsing');
                break;
            }
        }

        if (!$indexChapter) {
            flog(LEVEL_WARNING, "FilePos pattern detected but no INDEX chapter found", 'parsing');
            return [];
        }

        flog(LEVEL_DEBUG, "Found INDEX chapter: " . $indexChapter['chapter_title'], 'parsing');

        // Parse INDEX to extract filepos -> page number mappings
        // After AnchorProcessor, links are rewritten with data-anchor attribute
        // Original: <a href="chapter.html#filepos19627">9</a>
        // Processed: <a href="#chapter-anchor-X" data-anchor="filepos19627">9</a>
        $indexContent = $indexChapter['content'];
        $filePosMap = [];

        // Extract all links with data-anchor="filepos..." and page numbers
        preg_match_all(
            '/<a[^>]*data-anchor="filepos(\d+)"[^>]*>(\d+)<\/a>/i',
            $indexContent,
            $matches,
            PREG_SET_ORDER
        );

        flog(LEVEL_DEBUG, "Found " . count($matches) . " filepos->page mappings in INDEX", 'parsing');

        foreach ($matches as $match) {
            $filepos = $match[1];
            $pageNumber = (int)$match[2];
            $filePosMap[$filepos] = $pageNumber;
        }

        if (empty($filePosMap)) {
            flog(LEVEL_WARNING, "No valid filepos mappings found in INDEX", 'parsing');
            return [];
        }

        // Update page anchors with mapped page numbers
        $mappedAnchors = [];
        foreach ($pageAnchors as $anchor) {
            // Extract filepos number from anchor_id (e.g., "filepos19627" -> "19627")
            if (preg_match('/filepos(\d+)/', $anchor['anchor_id'], $m)) {
                $filepos = $m[1];
                if (isset($filePosMap[$filepos])) {
                    $anchor['page_number'] = $filePosMap[$filepos];
                    $anchor['filepos_original'] = $filepos;
                    $mappedAnchors[] = $anchor;
                } else {
                    flog(LEVEL_DEBUG, "No mapping found for filepos {$filepos}", 'parsing');
                }
            }
        }

        flog(LEVEL_INFO, "Mapped " . count($mappedAnchors) . " filepos anchors to page numbers", 'parsing');

        return $mappedAnchors;
    }
}