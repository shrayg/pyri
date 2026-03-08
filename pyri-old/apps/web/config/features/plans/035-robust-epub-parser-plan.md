# Robust EPUB Parser Implementation Plan

## Executive Summary
This plan outlines the implementation of a robust EPUB parser that handles diverse EPUB formats consistently, based on the battle-tested Okular EPUB converter approach. The goal is to create a parser that works reliably across all books (15, 16, 17, and others) without breaking when fixing individual cases.

## Current Problems
1. **Fragile Implementation**: Fixing one book breaks others (books 15, 16, 17)
2. **Inconsistent TOC Generation**: Navigation doesn't always lead to correct positions
3. **Anchor Handling**: Internal links and references break across different EPUB structures
4. **HTML Conversion**: Inconsistent HTML output that doesn't match frontend expectations

## Core Architecture (Based on Okular Reference)

### 1. Iterator-Based Processing
Following Okular's approach, we'll use iterators to traverse EPUB structure in order of priority:
```
Priority Order:
1. NAVMAP (Navigation Map - preferred TOC source)
2. GUIDE (Fallback if no NAVMAP)
3. SPINE (Last resort - raw reading order)
```

### 2. Multi-Pass Processing Strategy
```
Pass 1: Structure Analysis
- Identify EPUB version and structure type
- Map all content files and their relationships
- Build section map for anchor resolution

Pass 2: Content Processing
- Process each content file in iterator order
- Handle anchors and create bidirectional link map
- Track section boundaries for TOC generation

Pass 3: Post-Processing
- Resolve all cross-references
- Apply link replacements
- Generate final TOC with accurate targets
```

## Key Components

### A. EPUBStructureAnalyzer
**Purpose**: Analyze EPUB structure before processing
```php
class EPUBStructureAnalyzer {
    - detectEPUBVersion()
    - identifyNavigationSource() // NAVMAP, GUIDE, or SPINE
    - mapContentFiles()
    - buildManifestIndex()
    - detectSpecialCases() // Gutenberg, calibre, etc.
}
```

### B. ContentIterator
**Purpose**: Unified iteration through EPUB content
```php
class ContentIterator {
    - getIterator($type) // NAVMAP, GUIDE, SPINE
    - getCurrentURL()
    - getNext()
    - hasNext()
    - getCurrentMetadata()
}
```

### C. AnchorProcessor
**Purpose**: Handle all anchor and link processing (mirrors Okular's _handle_anchors)
```php
class AnchorProcessor {
    private $sectionMap = [];     // section_name => block_position
    private $linkMap = [];        // href => [title, target]
    private $anchorRegistry = []; // all anchors for validation
    
    - processAnchors($content, $sourceFile)
    - registerSection($name, $position)
    - resolveInternalLinks($html)
    - generateAnchorTargets()
}
```

### D. TOCBuilder
**Purpose**: Build consistent TOC from multiple sources
```php
class TOCBuilder {
    private $tocEntries = [];
    private $flatTOC = [];      // For database
    private $nestedTOC = [];    // For display
    
    - addEntry($title, $href, $level, $order)
    - buildFromNAVMAP($navmap)
    - buildFromGuide($guide)
    - buildFromSpine($spine)
    - generateDatabaseTOC()
    - generateHTMLTOC()
}
```

### E. MediaHandler
**Purpose**: Process images, videos, and other media
```php
class MediaHandler {
    - processImages($content, $basePath)
    - handleSVGConversion($svgContent)
    - resolveMediaPaths($content, $sourceDir)
    - extractBase64Images($content)
    - storeMediaFiles($bookId)
}
```

### F. HTMLNormalizer
**Purpose**: Ensure consistent HTML output
```php
class HTMLNormalizer {
    - removeProblematicTags() // <section>, custom tags
    - normalizeHeadings()      // Ensure proper h1-h6 hierarchy
    - cleanupWhitespace()
    - ensureValidXHTML()
    - splitIntoChunks($maxSize) // For database storage
}
```

## Processing Pipeline

### Step 1: Initial Analysis
```php
$analyzer = new EPUBStructureAnalyzer($epubPath);
$structure = $analyzer->analyze();
$iterator = new ContentIterator($structure);
```

### Step 2: Content Processing
```php
$anchorProcessor = new AnchorProcessor();
$tocBuilder = new TOCBuilder();
$mediaHandler = new MediaHandler();
$normalizer = new HTMLNormalizer();

$processedChapters = [];
$chapterIndex = 0;

while ($iterator->hasNext()) {
    $url = $iterator->getCurrentURL();
    $content = $iterator->getContent();
    
    // Process anchors first (critical for TOC)
    $content = $anchorProcessor->processAnchors($content, $url);
    
    // Handle media
    $content = $mediaHandler->processImages($content, dirname($url));
    
    // Normalize HTML
    $content = $normalizer->normalize($content);
    
    // Build TOC entry
    $tocBuilder->addEntry(
        title: $iterator->getCurrentTitle(),
        href: "#chapter_" . $chapterIndex,
        level: $iterator->getCurrentLevel(),
        order: $chapterIndex
    );
    
    $processedChapters[] = [
        'index' => $chapterIndex,
        'content' => $content,
        'anchors' => $anchorProcessor->getAnchorsForSection($url)
    ];
    
    $chapterIndex++;
    $iterator->getNext();
}
```

### Step 3: Cross-Reference Resolution
```php
// Resolve all internal links
foreach ($processedChapters as &$chapter) {
    $chapter['content'] = $anchorProcessor->resolveInternalLinks($chapter['content']);
}

// Generate final TOC with resolved anchors
$toc = $tocBuilder->generateDatabaseTOC();
$htmlTOC = $tocBuilder->generateHTMLTOC();
```

### Step 4: Database Integration
```php
class EPUBDatabaseIntegrator {
    public function saveBook($bookData, $processedChapters, $toc) {
        // Save book metadata
        $bookId = $this->saveBookMetadata($bookData);
        
        // Save chapters with proper ordering
        foreach ($processedChapters as $chapter) {
            $this->saveChapter($bookId, $chapter);
        }
        
        // Save TOC with anchor mappings
        $this->saveTOC($bookId, $toc);
        
        // Create search index
        $this->indexContent($bookId, $processedChapters);
    }
}
```

## Special Case Handlers

### 1. Gutenberg Books
- Handle missing NAVMAP
- Generate TOC from h1/h2 tags
- Fix common Gutenberg formatting issues

### 2. Calibre-Generated EPUBs
- Handle calibre-specific metadata
- Process calibre TOC format
- Handle calibre image optimization

### 3. Multi-Volume Books
- Detect volume markers
- Maintain volume hierarchy in TOC
- Handle inter-volume navigation

## Anchor Resolution Strategy

Based on Okular's approach:

1. **Section Mapping**: Create a map of section_name => text_position
2. **Link Preprocessing**: Convert all internal links to use consistent format
3. **Anchor Generation**: Create anchors for all potential link targets
4. **Two-Way Linking**: Maintain both source and target references

```php
// Example anchor processing (following Okular pattern)
$anchorPattern = '/<\s*a\s*(.*)\s*href\s*=\s*"(.*)"\s*[^>]*\s*>([^<]*)/';
if (preg_match_all($anchorPattern, $content, $matches)) {
    foreach ($matches as $match) {
        $href = $match[2];
        $text = $match[3];
        
        if (strpos($href, '#') === 0) {
            // Internal anchor - prepend current file
            $href = $currentFile . $href;
        }
        
        // Create bidirectional link
        $this->linkMap[$href] = [
            'text' => $text,
            'target' => $this->resolveTarget($href),
            'source' => $currentPosition
        ];
    }
}
```

## Image and Media Handling

Following Okular's approach:

1. **SVG to IMG Conversion**: Convert SVG tags to img tags
2. **Path Resolution**: Fix relative paths based on content location
3. **Base64 Extraction**: Extract and store embedded images
4. **Media References**: Convert video/audio tags to accessible links

## TOC Generation Rules

### Primary Strategy (NAVMAP Available)
1. Use NAVMAP structure directly
2. Preserve hierarchy levels
3. Map each entry to processed chapter anchors

### Fallback Strategy (No NAVMAP)
1. Extract headings (h1-h6) from content
2. Build hierarchy based on heading levels
3. Generate anchors for each heading
4. Create synthetic TOC structure

### Database TOC Format
```sql
CREATE TABLE book_toc_entries (
    id INT PRIMARY KEY,
    book_id INT,
    parent_id INT NULL,
    title VARCHAR(255),
    anchor VARCHAR(255),      -- Direct anchor in HTML
    chapter_index INT,        -- Which chapter file
    position_in_chapter INT,  -- Character position in chapter
    level INT,                -- Nesting level
    order_index INT,          -- Display order
    UNIQUE KEY (book_id, anchor)
);
```

## Testing Strategy

### 1. Regression Test Suite
```php
class EPUBParserRegressionTests {
    private $testBooks = [15, 16, 17]; // Known problematic books
    
    public function testAllBooks() {
        foreach ($this->testBooks as $bookId) {
            $this->parseBook($bookId);
            $this->validateTOC($bookId);
            $this->validateAnchors($bookId);
            $this->validateImages($bookId);
        }
    }
}
```

### 2. Anchor Validation
- Verify all TOC links resolve correctly
- Check internal cross-references work
- Validate image paths are accessible

### 3. Content Integrity
- Ensure no content loss during parsing
- Verify chapter ordering maintained
- Check special characters preserved

## Implementation Phases

### Phase 1: Core Parser (Week 1)
- Implement EPUBStructureAnalyzer
- Implement ContentIterator
- Basic content extraction

### Phase 2: Anchor System (Week 2)
- Implement AnchorProcessor
- Build section mapping
- Cross-reference resolution

### Phase 3: TOC Generation (Week 3)
- Implement TOCBuilder
- Handle multiple TOC sources
- Database integration

### Phase 4: Media & Normalization (Week 4)
- Implement MediaHandler
- Implement HTMLNormalizer
- Path resolution

### Phase 5: Testing & Refinement (Week 5)
- Regression testing with books 15, 16, 17
- Performance optimization
- Edge case handling

## Success Criteria

1. **Consistency**: Parser works for books 15, 16, 17 simultaneously
2. **TOC Accuracy**: 100% of TOC links navigate to correct position
3. **Content Integrity**: No content loss or corruption
4. **Performance**: Parse average book in < 5 seconds
5. **Robustness**: Handle malformed EPUBs gracefully

## Integration with NewEpubParser.php

### Current Implementation Analysis
The existing `NewEpubParser.php` uses the `lywzx/php-epub` library with a `SafeEpubParser` fallback. Key issues identified:
1. Relies on external library's TOC parsing which is inconsistent
2. No unified anchor resolution strategy
3. Chapter extraction doesn't maintain cross-references
4. TOC generation is fragmented (three different methods)

### Refactoring Strategy

#### Option 1: Complete Rewrite (Recommended)
Create `RobustEpubParser.php` implementing the Okular-inspired architecture:
```php
class RobustEpubParser implements BookParserInterface {
    private EPUBStructureAnalyzer $analyzer;
    private ContentIterator $iterator;
    private AnchorProcessor $anchorProcessor;
    private TOCBuilder $tocBuilder;
    private MediaHandler $mediaHandler;
    private HTMLNormalizer $normalizer;
    
    public function parse(string $filePath, array $bookInfo): array {
        // Implement the multi-pass strategy
    }
}
```

#### Option 2: Incremental Refactoring
Enhance `NewEpubParser.php` gradually:
1. Replace TOC parsing methods with `TOCBuilder`
2. Add `AnchorProcessor` for link resolution
3. Implement `ContentIterator` wrapper around existing parser
4. Add post-processing pass for cross-references

### Migration Path

1. **Phase 1: Parallel Implementation**
   - Keep `NewEpubParser.php` as is
   - Implement `RobustEpubParser.php` alongside
   - Add parser selection in configuration

2. **Phase 2: A/B Testing**
   ```php
   // In BookParserFactory
   public function getParser($format, $bookId = null) {
       if ($format === 'epub') {
           // Test with specific problematic books first
           if (in_array($bookId, [15, 16, 17])) {
               return new RobustEpubParser();
           }
           return new NewEpubParser();
       }
   }
   ```

3. **Phase 3: Gradual Rollout**
   - Monitor parsing success rates
   - Compare TOC accuracy between parsers
   - Gradually increase books using new parser

4. **Phase 4: Full Migration**
   - Switch all books to `RobustEpubParser`
   - Keep `NewEpubParser` as emergency fallback
   - Remove old parser after 30 days of stability

### Compatibility Layer

To ensure smooth transition, create adapter for existing data structures:
```php
class EPUBParserAdapter {
    public function adaptToLegacyFormat($robustParserOutput) {
        // Convert new parser output to match existing database schema
        return [
            'success' => true,
            'content' => $this->convertContent($robustParserOutput),
            'chapters' => $this->convertChapters($robustParserOutput),
            'metadata' => $robustParserOutput['metadata'],
            'table_of_contents' => $this->convertTOC($robustParserOutput),
            'cover_image' => $robustParserOutput['cover'],
            'html_content_path' => $robustParserOutput['html_path']
        ];
    }
}
```

## Monitoring & Debugging

### Debug Logging
```php
class EPUBParserDebugger {
    - logStructureAnalysis($structure)
    - logAnchorProcessing($anchors)
    - logTOCGeneration($toc)
    - logErrorRecovery($error, $recovery)
    - generateParseReport($bookId)
}
```

### Performance Metrics
- Parse time per book
- Memory usage
- Number of anchor resolutions
- TOC generation accuracy

## Configuration

```php
// config/epub-parser.php
return [
    'max_chapter_size' => 500000,  // 500KB per chapter
    'enable_debug_logging' => true,
    'fallback_to_old_parser' => true,
    'anchor_resolution_timeout' => 30,
    'media_extraction_enabled' => true,
    'toc_generation_strategy' => 'navmap_first', // navmap_first, guide_first, spine_only
];
```

## Conclusion

This plan provides a robust, Okular-inspired EPUB parsing solution that:
1. Handles diverse EPUB formats consistently
2. Generates accurate TOCs with working navigation
3. Properly resolves all internal references
4. Integrates seamlessly with existing database structure
5. Provides debugging and monitoring capabilities

The key insight from Okular is the iterator-based approach with fallback strategies, combined with comprehensive anchor processing and post-processing link resolution. This ensures that fixing one book doesn't break others, as the parser adapts to each book's structure rather than forcing a one-size-fits-all approach.