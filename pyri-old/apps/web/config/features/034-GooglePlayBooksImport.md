# Feature 034: Google Play Books Annotations Import

## Overview
Enable users to import their existing Google Play Books annotations into Pyri by uploading export files from their local drive.

## Research Findings

### Google Play Books Export Formats
Based on investigation, Google Play Books exports annotations in the following formats:
- **Primary Format**: DOCX files stored in Google Drive under "Play Books Notes" folder
- **Export Options**: TXT, HTML, PDF (via Google Drive download)
- **Alternative**: Google Takeout provides additional format options

### File Structure Analysis
From examining the `t27/highlights-convert` repository (last updated 2020), Google Play Books exports have this structure:

**HTML Format (converted from DOCX via Pandoc):**
```html
<body>
  <h1>Book Title</h1>
  <p>Author Name</p>
  <table>
    <tbody>
      <tr>
        <td>
          <table>
            <tbody>
              <tr class="odd">
                <td>
                  <!-- Chapter info in h2 -->
                  <h2>Chapter Name</h2>
                  <!-- Highlight content -->
                  <p>Highlighted text content</p>
                  <!-- Optional notes -->
                  <p>User's personal note</p>
                  <!-- Date -->
                  <p>Date created</p>
                  <!-- Location with possible link -->
                  <p><a href="...">Location reference</a></p>
                </td>
              </tr>
            </tbody>
          </table>
        </td>
      </tr>
    </tbody>
  </table>
</body>
```

**Data Structure Expected:**
- **Book metadata**: Title, Author(s)
- **Per highlight**:
  - Chapter name/section
  - Highlighted text content
  - Optional user notes
  - Date created
  - Location reference (may include link)

### Available Libraries Assessment

**Existing Solutions Found:**
1. **mammuth/play-books-notes** (2018-2022)
   - Focus: API for accessing notes via Google Drive API
   - Not suitable: Requires OAuth setup, doesn't handle file uploads
   - Status: Last update 2022, moderately maintained

2. **t27/highlights-convert** (2018-2020)
   - Focus: Converting exported files to JSON/Markdown
   - Relevant: Contains GooglePlayConverter.js for parsing HTML
   - Status: Last update 2020, not actively maintained
   - Code quality: Functional but needs modernization

**Recommendation:**
- **No well-maintained, production-ready library exists**
- The t27/highlights-convert code provides good reference for parsing logic
- **Custom implementation recommended** using the parsing patterns from t27's work

## Technical Implementation Plan

### Frontend Requirements
- Add three-dot menu to book cards in Library view
- "Import Annotations" option in menu
- File selector accepting: `.html`, `.htm`, `.md`, `.markdown`, `.docx`
- Progress indicator during processing
- Success/failure feedback with statistics

### Backend Processing Architecture

**Parser Interface Design:**
```php
interface AnnotationParserInterface
{
    /**
     * Determine if the parser can handle the given file
     */
    public function canParse(string $filePath, string $mimeType): bool;
    
    /**
     * Parse the file and extract annotations
     */
    public function parse(string $filePath): AnnotationParseResult;
    
    /**
     * Get the platform name this parser handles
     */
    public function getPlatformName(): string;
    
    /**
     * Get supported file extensions
     */
    public function getSupportedExtensions(): array;
}

class AnnotationParseResult
{
    public string $bookTitle;
    public array $authors;
    public array $annotations;
    public array $errors;
    public string $platformSource;
}

class Annotation
{
    public string $highlightText;
    public ?string $userNote;
    public ?string $chapter;
    public ?string $location;
    public ?DateTime $originalDate;
    public float $confidenceScore = 1.0;
}
```

**Google Play Books Parser Implementation:**
```php
class GooglePlayBooksParser implements AnnotationParserInterface
{
    public function canParse(string $filePath, string $mimeType): bool
    {
        // Check for Google Play Books specific markers in HTML/DOCX
        return $this->detectGooglePlayBooksFormat($filePath);
    }
    
    public function parse(string $filePath): AnnotationParseResult
    {
        // Parse HTML structure (based on t27/highlights-convert patterns)
        $dom = new DOMDocument();
        $xpath = new DOMXPath($dom);
        
        // Extract book metadata
        $title = $xpath->query('//h1')->item(0)->textContent;
        $author = $xpath->query('//p')->item(0)->textContent;
        
        // Extract highlights from table structure
        $highlights = $xpath->query('//tr[@class="odd"]//table');
        
        $annotations = [];
        foreach ($highlights as $highlight) {
            // Extract chapter (find preceding h2)
            // Extract highlight content
            // Extract optional notes
            // Extract date and location
            $annotations[] = new Annotation(/* ... */);
        }
        
        return new AnnotationParseResult(
            bookTitle: $title,
            authors: [$author],
            annotations: $annotations,
            platformSource: 'google_play_books'
        );
    }
    
    public function getPlatformName(): string
    {
        return 'Google Play Books';
    }
    
    public function getSupportedExtensions(): array
    {
        return ['html', 'htm', 'docx'];
    }
}
```

**Parser Factory:**
```php
class AnnotationParserFactory
{
    private array $parsers = [];
    
    public function __construct()
    {
        $this->registerParser(new GooglePlayBooksParser());
        // Future parsers:
        // $this->registerParser(new KindleParser());
        // $this->registerParser(new AppleBooksParser());
        // $this->registerParser(new KoboParser());
    }
    
    public function registerParser(AnnotationParserInterface $parser): void
    {
        $this->parsers[] = $parser;
    }
    
    public function getParser(string $filePath, string $mimeType): ?AnnotationParserInterface
    {
        foreach ($this->parsers as $parser) {
            if ($parser->canParse($filePath, $mimeType)) {
                return $parser;
            }
        }
        return null;
    }
    
    public function getSupportedPlatforms(): array
    {
        return array_map(fn($p) => $p->getPlatformName(), $this->parsers);
    }
}
```

**Location Matching Strategy:**
1. **Exact text match** against book content (100% confidence)
2. **Fuzzy matching** using similarity algorithms (calculate confidence score)
3. **Confidence threshold**: 80% minimum for auto-import
4. **Manual review queue** for low-confidence matches

### Database Schema
```sql
-- New table for imported annotations
CREATE TABLE imported_annotations (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    book_id INT,
    highlight_text TEXT,
    user_note TEXT,
    chapter_name VARCHAR(255),
    import_date TIMESTAMP,
    original_date TIMESTAMP,
    location_reference VARCHAR(255),
    confidence_score DECIMAL(3,2),
    status ENUM('pending_review', 'approved', 'rejected'),
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (book_id) REFERENCES books(id)
);
```

## Dependencies Required

**PHP Libraries:**
- DOMDocument (built-in) for HTML parsing
- PHPOffice/PhpSpreadsheet or similar for DOCX handling
- String similarity library (e.g., `joshtronic/php-text-diff`)

**Conversion Tools:**
- Pandoc (for DOCX to HTML conversion) - server installation required

**Extensibility for Future Platforms:**
- Parser interface allows easy addition of new platforms
- Each platform parser is self-contained and testable
- Factory pattern enables automatic parser detection
- Standardized annotation format across all platforms

## User Flow
1. User navigates to Library view
2. Click three-dot menu on book card
3. Select "Import Annotations" 
4. Choose file (HTML/Markdown/DOCX)
5. System processes and matches annotations
6. Display import results with confidence scores
7. Option to review low-confidence matches

## Limitations & Considerations
- Publisher restrictions may limit some exported content
- DOCX parsing requires additional server dependencies
- Location matching accuracy depends on text consistency
- Large files may require chunked processing

## Status
- Research completed
- Implementation planning phase
- Requires PHP library evaluation and server dependency setup