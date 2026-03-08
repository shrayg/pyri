<?php
/**
 * PDF Parser using smalot/pdfparser library
 * Recreated based on git history and improved for current architecture
 */
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../BookParserInterface.php';
require_once __DIR__ . '/../../config/config.inc.php';

use Smalot\PdfParser\Parser;

class PdfParser implements BookParserInterface {
    private $parser;
    
    public function __construct() {
        $this->parser = new Parser();
    }
    
    public function supports(string $format): bool {
        return strtolower($format) === 'pdf';
    }
    
    public function getName(): string {
        return 'PDF Parser (smalot/pdfparser)';
    }
    
    public function parse(string $filePath, array $bookInfo): array {
        try {
            flog(LEVEL_INFO, 'Parsing PDF file: ' . $filePath);
            
            // Check file size and use appropriate parsing strategy
            $fileSize = filesize($filePath);
            flog(LEVEL_INFO, 'PDF file size: ' . number_format($fileSize / 1024 / 1024, 2) . ' MB');
            
            // For very large PDFs (>10MB), log warning but still try to process
            if ($fileSize > 10 * 1024 * 1024) {
                flog(LEVEL_WARNING, 'Large PDF detected (' . number_format($fileSize / 1024 / 1024, 2) . ' MB), processing may take longer');
            }
            
            // Parse PDF with smalot/pdfparser
            $pdf = $this->parser->parseFile($filePath);
            
            // Extract text content
            $content = $pdf->getText();
            
            // If no text content, create a placeholder message
            if (empty(trim($content))) {
                $content = 'This PDF document appears to be image-based or contains non-extractable text. Manual processing may be required.';
                flog(LEVEL_WARNING, 'PDF returned empty text content - may be image-based or encrypted');
            }
            
            // Enhance content with images if we have text content and book ID
            $bookId = $bookInfo['id'] ?? 0;
            if ($bookId > 0 && !empty(trim($content))) {
                $enhancedContent = $this->extractImagesAndCreateHtml($filePath, $content, $bookId);
                if (!empty($enhancedContent)) {
                    $content = $enhancedContent;
                    flog(LEVEL_INFO, 'Enhanced PDF content with HTML and images for book ID: ' . $bookId);
                }
            }
            
            // Extract metadata
            $details = $pdf->getDetails();
            $metadata = [
                'title' => $details['Title'] ?? $bookInfo['title'] ?? '',
                'author' => $details['Author'] ?? $bookInfo['author'] ?? '',
                'subject' => $details['Subject'] ?? '',
                'creator' => $details['Creator'] ?? '',
                'producer' => $details['Producer'] ?? '',
                'creation_date' => $details['CreationDate'] ?? '',
                'modification_date' => $details['ModDate'] ?? '',
                'page_count' => count($pdf->getPages())
            ];
            
            // Extract cover image
            $coverImage = $this->extractCoverImage($pdf, $filePath, $bookId);
            
            // Extract pages with positions (Feature 054: Page-Based Annotation Matching)
            $pages = $pdf->getPages();
            $pageData = $this->extractPages($pages, $content);

            // Split content into chapters/sections
            $chapters = $this->splitIntoChapters($content, $pageData);

            return [
                'success' => true,
                'content' => $content,
                'chapters' => $chapters,
                'metadata' => $metadata,
                'cover_image' => $coverImage,
                'stats' => [
                    'total_pages' => $metadata['page_count'],
                    'total_words' => $this->countWords($content),
                    'total_chapters' => count($chapters),
                    'parsing_method' => 'smalot_pdfparser',
                    'file_size_mb' => round($fileSize / 1024 / 1024, 2)
                ]
            ];
            
        } catch (Exception $e) {
            flog(LEVEL_ERROR, 'PDF parsing failed: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'PDF parsing failed: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Extract page information from PDF (Feature 054: Page-Based Annotation Matching)
     *
     * @param array $pages Array of PDF page objects from smalot/pdfparser
     * @param string $fullContent Full extracted text content
     * @return array Page data with positions and text samples
     */
    private function extractPages(array $pages, string $fullContent): array {
        $pageData = [];
        $currentPosition = 0;

        flog(LEVEL_INFO, "Extracting page data from " . count($pages) . " PDF pages", 'parsing');

        foreach ($pages as $pageNum => $page) {
            try {
                // Extract text from this specific page
                $pageText = $page->getText();
                $pageTextLength = strlen($pageText);

                // Find this page's text in the full content
                // This helps us determine character positions
                $startPos = $currentPosition;
                $endPos = $currentPosition + $pageTextLength;

                // Extract sample text for debugging/validation
                $startText = mb_substr($pageText, 0, 50);
                $endText = mb_substr($pageText, -50);

                $pageData[] = [
                    'page' => $pageNum + 1,  // Page numbers start at 1 for users
                    'start_pos' => $startPos,
                    'end_pos' => $endPos,
                    'start_text' => trim(preg_replace('/\s+/', ' ', $startText)),
                    'end_text' => trim(preg_replace('/\s+/', ' ', $endText)),
                    'char_count' => $pageTextLength
                ];

                $currentPosition = $endPos;

            } catch (Exception $e) {
                flog(LEVEL_WARNING, "Failed to extract page " . ($pageNum + 1) . ": " . $e->getMessage(), 'parsing');
            }
        }

        flog(LEVEL_INFO, "Extracted " . count($pageData) . " pages with position data", 'parsing');

        return $pageData;
    }

    private function splitIntoChapters(string $content, array $pageData = []): array {
        $chapters = [];

        // If content is empty or very short, create a placeholder chapter
        if (empty(trim($content)) || $this->countWords($content) < 10) {
            $chapters[] = [
                'chapter_number' => 1,
                'content' => empty(trim($content)) ?
                    'This PDF document could not be parsed for text content. It may be image-based or contain non-extractable text.' :
                    $content,
                'word_count' => max(1, $this->countWords($content)),
                'page_ranges' => !empty($pageData) ? $pageData : null  // Feature 054
            ];
            return $chapters;
        }
        
        // Try to split by chapter markers
        $chapterPattern = '/(?:^|\n)(?:Chapter|CHAPTER|Ch\.?)\s*\d+/i';
        $parts = preg_split($chapterPattern, $content, -1, PREG_SPLIT_DELIM_CAPTURE);
        
        if (count($parts) > 1) {
            // Found chapter markers
            for ($i = 1; $i < count($parts); $i++) {
                $chapterContent = trim($parts[$i]);
                if (!empty($chapterContent)) {
                    $chapters[] = [
                        'chapter_number' => $i,
                        'content' => $chapterContent,
                        'word_count' => $this->countWords($chapterContent)
                    ];
                }
            }
        } else {
            // No chapters found, split by page breaks or length
            $containsHtml = (strpos($content, '<') !== false && strpos($content, '>') !== false);
            
            if ($containsHtml) {
                // For HTML content, split more carefully to preserve structure
                $wordsPerChapter = 1000;
                $totalWords = $this->countWords($content);
                $numChapters = max(1, ceil($totalWords / $wordsPerChapter));
                
                // Split content into roughly equal parts by character length
                $contentLength = strlen($content);
                $chapterLength = intval($contentLength / $numChapters);
                
                for ($i = 0; $i < $numChapters; $i++) {
                    $start = $i * $chapterLength;
                    $length = ($i == $numChapters - 1) ? null : $chapterLength;
                    
                    $chapterContent = $length ? substr($content, $start, $length) : substr($content, $start);
                    
                    if (!empty(trim($chapterContent))) {
                        $chapters[] = [
                            'chapter_number' => $i + 1,
                            'content' => $chapterContent,
                            'word_count' => $this->countWords($chapterContent)
                        ];
                    }
                }
            } else {
                // For plain text, use word-based splitting
                $words = preg_split('/\s+/u', trim($content), -1, PREG_SPLIT_NO_EMPTY);
                
                // Handle preg_split failure
                if ($words === false) {
                    $words = explode(' ', trim($content));
                }
                
                $wordsPerChapter = 1000;
                $chapterCount = 0;
                
                for ($i = 0; $i < count($words); $i += $wordsPerChapter) {
                    $chapterWords = array_slice($words, $i, $wordsPerChapter);
                    $chapterContent = implode(' ', $chapterWords);
                    
                    if (!empty(trim($chapterContent))) {
                        $chapterCount++;
                        $chapters[] = [
                            'chapter_number' => $chapterCount,
                            'content' => $chapterContent,
                            'word_count' => count($chapterWords)
                        ];
                    }
                }
            }
        }

        // Initialize page_ranges key for all chapters (Feature 054)
        foreach ($chapters as &$chapter) {
            if (!isset($chapter['page_ranges'])) {
                $chapter['page_ranges'] = null;
            }
        }
        unset($chapter);

        // Assign page ranges to chapters (Feature 054)
        if (!empty($pageData) && !empty($chapters)) {
            $chapters = $this->assignPageRangesToChapters($chapters, $pageData, $content);
        }

        return $chapters;
    }

    /**
     * Assign page ranges to chapters based on character positions (Feature 054)
     *
     * @param array $chapters Chapters with content
     * @param array $pageData Page data with positions
     * @param string $fullContent Full PDF content
     * @return array Chapters with page_ranges added
     */
    private function assignPageRangesToChapters(array $chapters, array $pageData, string $fullContent): array {
        flog(LEVEL_INFO, "Assigning page ranges to " . count($chapters) . " chapters", 'parsing');

        $contentLength = strlen($fullContent);
        $cumulativePosition = 0;

        foreach ($chapters as &$chapter) {
            $chapterContent = $chapter['content'];
            $chapterLength = strlen($chapterContent);

            // Try to find exact position first (works for HTML-based or unmodified content)
            $chapterStart = strpos($fullContent, substr($chapterContent, 0, min(100, $chapterLength)));

            if ($chapterStart === false) {
                // For word-split chapters, use cumulative position tracking
                // This assumes chapters are processed in order and represent sequential content
                $chapterStart = $cumulativePosition;
                flog(LEVEL_DEBUG, sprintf(
                    "Chapter %d: using cumulative position %d (exact match failed)",
                    $chapter['chapter_number'],
                    $chapterStart
                ), 'parsing');
            }

            $chapterEnd = $chapterStart + $chapterLength;
            $cumulativePosition = $chapterEnd; // Update for next chapter

            // Find pages that overlap with this chapter
            $chapterPages = [];
            foreach ($pageData as $page) {
                // Check if page overlaps with chapter range
                if ($page['end_pos'] > $chapterStart && $page['start_pos'] < $chapterEnd) {
                    $chapterPages[] = $page;
                }
            }

            if (!empty($chapterPages)) {
                $chapter['page_ranges'] = $chapterPages;

                flog(LEVEL_DEBUG, sprintf(
                    "Chapter %d: pages %d-%d (%d pages) at positions %d-%d",
                    $chapter['chapter_number'],
                    $chapterPages[0]['page'],
                    $chapterPages[count($chapterPages) - 1]['page'],
                    count($chapterPages),
                    $chapterStart,
                    $chapterEnd
                ), 'parsing');
            } else {
                $chapter['page_ranges'] = null;
                flog(LEVEL_WARNING, sprintf(
                    "Chapter %d: no page data found (positions %d-%d, content length %d)",
                    $chapter['chapter_number'],
                    $chapterStart,
                    $chapterEnd,
                    $contentLength
                ), 'parsing');
            }
        }

        return $chapters;
    }

    /**
     * Extract cover image from PDF using smalot parser
     */
    private function extractCoverImage($pdf, $filePath = null, $bookId = 0): ?string {
        try {
            // First try to extract embedded images
            $xObjects = $pdf->getObjectsByType('XObject');
            $bestImage = null;
            $bestSize = 0;
            
            foreach ($xObjects as $xObject) {
                $details = $xObject->getHeader()->getDetails();
                
                // Look for Image XObjects
                if (isset($details['Subtype']) && $details['Subtype'] === 'Image') {
                    $width = $details['Width'] ?? 0;
                    $height = $details['Height'] ?? 0;
                    $size = $width * $height;
                    
                    // Look for reasonably sized images that could be covers
                    if ($size > $bestSize && $width > 50 && $height > 50) {
                        $content = $xObject->getContent();
                        if (!empty($content)) {
                            $mimeType = 'image/jpeg';
                            $extension = 'jpg';
                            
                            // Determine image type from filter
                            if (isset($details['Filter'])) {
                                switch ($details['Filter']) {
                                    case 'DCTDecode':
                                        $mimeType = 'image/jpeg';
                                        $extension = 'jpg';
                                        break;
                                    case 'FlateDecode':
                                        $mimeType = 'image/png';
                                        $extension = 'png';
                                        break;
                                    default:
                                        // Try to detect from content header
                                        $header = substr($content, 0, 10);
                                        if (strpos($header, "\xFF\xD8\xFF") === 0) {
                                            $mimeType = 'image/jpeg';
                                            $extension = 'jpg';
                                        } elseif (strpos($header, "\x89PNG") === 0) {
                                            $mimeType = 'image/png';
                                            $extension = 'png';
                                        }
                                        break;
                                }
                            }
                            
                            // Save the cover image and return path
                            if ($bookId > 0) {
                                $coverPath = $this->saveCoverImageData($content, $extension, $bookId);
                                if ($coverPath) {
                                    return $coverPath;
                                }
                            }
                        }
                    }
                }
            }
            
            // If no embedded image found, generate thumbnail from first page
            if ($filePath && class_exists('Imagick')) {
                return $this->generateFirstPageThumbnail($filePath, $bookId);
            }

            // Poppler fallback (pdftoppm) for environments without Imagick
            if ($filePath) {
                $popplerCover = $this->generateFirstPageThumbnailWithPoppler($filePath, $bookId);
                if ($popplerCover) {
                    return $popplerCover;
                }
            }
            
            return null;
            
        } catch (Exception $e) {
            flog(LEVEL_WARNING, 'Cover extraction failed: ' . $e->getMessage());
        }
        
        return null;
    }
    
    /**
     * Generate first page thumbnail using Imagick
     */
    private function generateFirstPageThumbnail($filePath, $bookId = 0): ?string {
        try {
            if (!class_exists('Imagick')) {
                flog(LEVEL_WARNING, 'Imagick not available for cover generation');
                return null;
            }
            
            // Create Imagick instance for first page
            $imagick = new Imagick($filePath . '[0]'); // [0] = first page
            
            // Set image properties
            $imagick->setImageColorspace(255); // Prevent color inversion
            $imagick->setImageBackgroundColor('white'); // Set white background
            $imagick = $imagick->flattenImages(); // Handle transparency
            $imagick->setImageFormat('jpeg'); // Convert to JPEG
            
            // Create thumbnail (max 400x600 to maintain book proportions)
            $imagick->thumbnailImage(400, 600, true, false);
            
            // Get image data
            $imageData = $imagick->getImageBlob();
            
            // Clean up
            $imagick->clear();
            $imagick->destroy();
            
            if (!empty($imageData) && $bookId > 0) {
                // Save cover image to file system
                return $this->saveCoverImageData($imageData, 'jpg', $bookId);
            }
            
        } catch (Exception $e) {
            flog(LEVEL_WARNING, 'Cover generation failed: ' . $e->getMessage());
        }
        
        return null;
    }

    /**
     * Generate first page thumbnail using Poppler (pdftoppm) when Imagick is unavailable.
     */
    private function generateFirstPageThumbnailWithPoppler($filePath, $bookId = 0): ?string {
        try {
            if (empty($filePath) || $bookId <= 0) {
                return null;
            }

            if (!shell_exec('which pdftoppm')) {
                flog(LEVEL_WARNING, 'pdftoppm not available for cover generation');
                return null;
            }

            $tmpPrefix = rtrim(sys_get_temp_dir(), '/') . "/pyri_pdf_cover_{$bookId}_" . uniqid();
            $cmd = sprintf(
                'pdftoppm -f 1 -l 1 -singlefile -jpeg -scale-to-x 400 %s %s 2>/dev/null',
                escapeshellarg($filePath),
                escapeshellarg($tmpPrefix)
            );
            shell_exec($cmd);

            $jpgPath = $tmpPrefix . '.jpg';
            if (!file_exists($jpgPath) || filesize($jpgPath) <= 0) {
                return null;
            }

            $imageData = file_get_contents($jpgPath);
            if (!unlink($jpgPath)) {
                flog(LEVEL_WARNING, "Failed to delete temp cover file: $jpgPath", 'PARSING');
            }
            if (empty($imageData)) {
                return null;
            }

            return $this->saveCoverImageData($imageData, 'jpg', $bookId);
        } catch (Exception $e) {
            flog(LEVEL_WARNING, 'Poppler cover generation failed: ' . $e->getMessage());
        }

        return null;
    }
    
    /**
     * Save cover image data to file system and return relative path
     */
    private function saveCoverImageData($imageData, $extension, $bookId): ?string {
        try {
            // Create covers directory if it doesn't exist
            $coversDir = BOOKS_BASE_DIR . '/covers';
            if (!is_dir($coversDir)) {
                mkdir($coversDir, 0777, true);
                chmod($coversDir, 0777);
            }
            
            // Generate cover filename
            $filename = "book_{$bookId}_cover.{$extension}";
            $coverPath = $coversDir . '/' . $filename;
            $relativePath = "books/covers/{$filename}";
            
            // Save image data
            if (file_put_contents($coverPath, $imageData)) {
                chmod($coverPath, 0666);
                flog(LEVEL_INFO, "Saved PDF cover image: {$relativePath}");
                return $relativePath;
            }
            
        } catch (Exception $e) {
            flog(LEVEL_ERROR, 'Failed to save cover image: ' . $e->getMessage());
        }
        
        return null;
    }
    
    /**
     * Extract images from PDF and create enhanced HTML content
     */
    private function extractImagesAndCreateHtml(string $filePath, string $textContent, int $bookId): string {
        try {
            // Check if this is a digitized book with scanning artifacts
            if ($this->isDigitizedBook($filePath)) {
                flog(LEVEL_INFO, "Digitized book detected for book ID {$bookId}, skipping image extraction to improve performance");
                return $this->formatTextAsHtml($textContent);
            }
            
            // Create directory for extracted images
            $bookDir = BOOKS_BASE_DIR . "/parsed_content/book_{$bookId}";
            $imageDir = $bookDir . "/images";
            
            if (!is_dir($bookDir)) {
                mkdir($bookDir, 0777, true);
                chmod($bookDir, 0777);
            }
            
            if (!is_dir($imageDir)) {
                mkdir($imageDir, 0777, true);
                chmod($imageDir, 0777);
            }
            
            // Check if pdfimages is available
            if (!shell_exec('which pdfimages')) {
                flog(LEVEL_WARNING, 'pdfimages command not available, returning text only');
                return $this->formatTextAsHtml($textContent);
            }
            
            // Extract images using pdfimages
            $escapedPath = escapeshellarg($filePath);
            $imagePrefix = $imageDir . "/img";
            $escapedPrefix = escapeshellarg($imagePrefix);
            
            // Extract images as PNG format
            $command = "pdfimages -png {$escapedPath} {$escapedPrefix}";
            $output = shell_exec($command);
            
            // Get list of extracted images
            $imageFiles = glob($imageDir . "/img-*.png");
            if (empty($imageFiles)) {
                // Try extracting as JPEG if PNG failed
                $command = "pdfimages -j {$escapedPath} {$escapedPrefix}";
                shell_exec($command);
                $imageFiles = array_merge(
                    glob($imageDir . "/img-*.jpg"),
                    glob($imageDir . "/img-*.jpeg")
                );
            }
            
            flog(LEVEL_INFO, "Extracted " . count($imageFiles) . " images from PDF");
            
            // Convert to web-accessible API paths
            $webImagePaths = [];
            foreach ($imageFiles as $imagePath) {
                $filename = basename($imagePath);
                $apiPath = "/api/book-image?book_id={$bookId}&image=" . urlencode($filename);
                $webImagePaths[] = [
                    'path' => $apiPath,
                    'filename' => $filename,
                    'local_path' => $imagePath
                ];
            }
            
            // Create enhanced HTML with images embedded
            return $this->createEnhancedHtmlWithImages($textContent, $webImagePaths);
            
        } catch (Exception $e) {
            flog(LEVEL_ERROR, 'Image extraction failed: ' . $e->getMessage());
            return $this->formatTextAsHtml($textContent);
        }
    }
    
    /**
     * Format plain text as HTML with proper structure
     */
    private function formatTextAsHtml(string $textContent): string {
        // Clean up the text
        $lines = explode("\n", $textContent);
        $html = '';
        
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) {
                continue;
            }
            
            // Convert URLs to links
            $line = preg_replace(
                '/(https?:\/\/[^\s]+)/',
                '<a href="$1" target="_blank" rel="noopener">$1</a>',
                $line
            );
            
            // Add as paragraph - don't escape if already contains HTML tags
            if (preg_match('/<[^>]+>/', $line)) {
                // Line contains HTML tags, don't escape
                $html .= '<p>' . $line . '</p>' . "\n";
            } else {
                // Plain text, escape for safety
                $html .= '<p>' . htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . '</p>' . "\n";
            }
        }
        
        // Wrap in centered container for proper display
        return '<div style="max-width: 900px; margin: 0 auto;">' . $html . '</div>';
    }
    
    /**
     * Create enhanced HTML with images properly positioned
     */
    private function createEnhancedHtmlWithImages(string $textContent, array $imagePaths): string {
        // Create a simple layout with images interspersed with text
        $lines = explode("\n", $textContent);
        $html = '';
        $imageIndex = 0;
        $lineCount = 0;
        
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) {
                continue;
            }
            
            $lineCount++;
            
            // Convert URLs to links
            $line = preg_replace(
                '/(https?:\/\/[^\s]+)/',
                '<a href="$1" target="_blank" rel="noopener">$1</a>',
                $line
            );
            
            // Add text paragraph
            if (preg_match('/<[^>]+>/', $line)) {
                $html .= '<p>' . $line . '</p>' . "\n";
            } else {
                $html .= '<p>' . htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . '</p>' . "\n";
            }
            
            // Insert images at reasonable intervals (every ~10 lines or so)
            if ($imageIndex < count($imagePaths) && $lineCount % 10 == 0) {
                $image = $imagePaths[$imageIndex];
                $html .= '<div class="pdf-image-container" style="text-align: center; margin: 2rem 0;">' . "\n";
                $html .= '<img src="' . htmlspecialchars($image['path'], ENT_QUOTES, 'UTF-8') . '" alt="Image from PDF" style="max-width: 100%; height: auto; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.1);" />' . "\n";
                $html .= '</div>' . "\n";
                $imageIndex++;
            }
        }
        
        // Add any remaining images at the end
        while ($imageIndex < count($imagePaths)) {
            $image = $imagePaths[$imageIndex];
            $html .= '<div class="pdf-image-container" style="text-align: center; margin: 2rem 0;">' . "\n";
            $html .= '<img src="' . htmlspecialchars($image['path'], ENT_QUOTES, 'UTF-8') . '" alt="Image from PDF" style="max-width: 100%; height: auto; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.1);" />' . "\n";
            $html .= '</div>' . "\n";
            $imageIndex++;
        }
        
        // Wrap in centered container for proper display
        return '<div style="max-width: 900px; margin: 0 auto;">' . $html . '</div>';
    }
    
    /**
     * Detect if PDF is a digitized book with scanning artifacts
     */
    private function isDigitizedBook(string $filePath): bool {
        try {
            // Check if pdfimages is available
            if (!shell_exec('which pdfimages')) {
                return false;
            }
            
            $escapedPath = escapeshellarg($filePath);
            $command = "pdfimages -list {$escapedPath} 2>/dev/null | head -50";
            $output = shell_exec($command);
            
            if (empty($output)) {
                return false;
            }
            
            // Count scanning artifact indicators
            $indicators = 0;
            
            // Look for transparency masks (smask) - strong indicator of scanning artifacts
            if (substr_count($output, 'smask') > 3) {
                $indicators++;
                flog(LEVEL_INFO, 'Detected transparency masks (smask) - scanning artifact indicator');
            }
            
            // Look for JBIG2 compression - used for scanned text documents
            if (strpos($output, 'jbig2') !== false) {
                $indicators++;
                flog(LEVEL_INFO, 'Detected JBIG2 compression - scanning artifact indicator');
            }
            
            // Look for JPX (JPEG2000) compression - common in document scanning
            if (strpos($output, 'jpx') !== false) {
                $indicators++;
                flog(LEVEL_INFO, 'Detected JPX compression - scanning artifact indicator');
            }
            
            // Count total images and check if pattern matches digitized books
            $lines = explode("\n", trim($output));
            $imageCount = count($lines) - 1; // Subtract header line
            
            if ($imageCount > 100) {
                // High image count with consistent patterns suggests digitized book
                $indicators++;
                flog(LEVEL_INFO, "High image count ($imageCount) - digitized book indicator");
            }
            
            // Check for consistent grayscale pattern (all images are grayscale in scanned books)
            $grayscaleCount = substr_count($output, 'gray');
            $totalImages = max(1, $imageCount);
            if (($grayscaleCount / $totalImages) > 0.8) {
                $indicators++;
                flog(LEVEL_INFO, 'High grayscale ratio - scanning artifact indicator');
            }
            
            // If we have 3 or more indicators, it's likely a digitized book
            $isDigitized = $indicators >= 3;
            
            flog(LEVEL_INFO, "Digitized book detection: $indicators/5 indicators found, result: " . ($isDigitized ? 'DIGITIZED' : 'REGULAR'));
            
            return $isDigitized;
            
        } catch (Exception $e) {
            flog(LEVEL_WARNING, 'Error detecting digitized book: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Unicode-aware word counting function
     */
    private function countWords(string $text): int {
        // Remove extra whitespace and trim
        $text = preg_replace('/\s+/', ' ', trim($text));
        
        // Handle empty text
        if (empty($text)) {
            return 0;
        }
        
        // Use Unicode-aware word boundary splitting
        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        
        // Handle preg_split failure
        if ($words === false) {
            // Fallback to str_word_count for ASCII text
            return str_word_count($text);
        }
        
        return count($words);
    }
}
?>
