<?php

/**
 * MediaHandler - Process images, videos, and other media in EPUB content
 * Based on Okular's media handling approach
 */
class MediaHandler
{
    private $analyzer;
    private $bookId;
    private $mediaPath;
    private $processedMedia = [];
    private $mediaMap = [];
    
    public function __construct(EPUBStructureAnalyzer $analyzer = null, int $bookId = null)
    {
        $this->analyzer = $analyzer;
        $this->bookId = $bookId;
        
        // Set media storage path
        if ($bookId) {
            $this->mediaPath = __DIR__ . '/../../../books/extracted_content/book_' . $bookId . '/media/';
            if (!file_exists($this->mediaPath)) {
                mkdir($this->mediaPath, 0777, true);
                chmod($this->mediaPath, 0777);
            }
        }
    }
    
    /**
     * Process images in content
     */
    public function processImages(string $content, string $basePath): string
    {
        // Process img tags
        $content = $this->processImgTags($content, $basePath);
        
        // Process SVG tags (convert to img as per Okular)
        $content = $this->handleSVGConversion($content, $basePath);
        
        // Process background images in style attributes
        $content = $this->processBackgroundImages($content, $basePath);
        
        return $content;
    }
    
    /**
     * Process img tags - Convert all images to base64 data URIs
     */
    private function processImgTags(string $content, string $basePath): string
    {
        $pattern = '/<img\s+([^>]*\s+)?src\s*=\s*["\']([^"\']+)["\']([^>]*)>/i';
        
        $content = preg_replace_callback($pattern, function($matches) use ($basePath) {
            $preAttrs = $matches[1] ?? '';
            $src = $matches[2];
            $postAttrs = $matches[3] ?? '';
            
            // Skip if already base64 encoded
            if (strpos($src, 'data:') === 0) {
                return $matches[0];
            }
            
            // Skip external URLs
            if (preg_match('/^https?:\/\//i', $src)) {
                return $matches[0];
            }
            
            // Convert image to base64 data URI
            $base64Src = $this->convertImageToBase64($src, $basePath);
            
            // Rebuild img tag with base64 source
            return '<img ' . $preAttrs . 'src="' . $base64Src . '"' . $postAttrs . '>';
        }, $content);
        
        return $content;
    }
    
    /**
     * Handle SVG conversion (following Okular pattern)
     */
    public function handleSVGConversion(string $content, string $basePath): string
    {
        // Pattern to match SVG tags with image reference
        $pattern = '/<svg\s+[^>]*>.*?<image\s+[^>]*(?:xlink:)?href\s*=\s*["\']([^"\']+)["\'][^>]*>.*?<\/svg>/is';
        
        $content = preg_replace_callback($pattern, function($matches) use ($basePath) {
            $imageSrc = $matches[1];
            
            // Convert image to base64 data URI
            $base64Src = $this->convertImageToBase64($imageSrc, $basePath);
            
            // Convert SVG to img tag (Okular approach)
            return '<img src="' . $base64Src . '" alt="SVG Image" class="converted-svg">';
        }, $content);
        
        // Also handle standalone SVG images
        $pattern = '/<svg\s+[^>]*>.*?<\/svg>/is';
        
        $svgCount = 0;
        $content = preg_replace_callback($pattern, function($matches) use (&$svgCount) {
            $svgContent = $matches[0];
            
            // Check if this SVG has embedded image
            if (strpos($svgContent, '<image') !== false) {
                return $svgContent; // Already handled above
            }
            
            // For inline SVG without image, keep as is but add class
            $svgCount++;
            return str_replace('<svg', '<svg class="inline-svg" data-svg-id="svg_' . $svgCount . '"', $svgContent);
        }, $content);
        
        return $content;
    }
    
    /**
     * Resolve media paths
     */
    public function resolveMediaPaths(string $content, string $sourceDir): string
    {
        // This is called to resolve all relative media paths in content
        return $this->processImages($content, $sourceDir);
    }
    
    /**
     * Extract and optionally store base64 images as files (for cover extraction)
     * Content images remain as base64, but cover images are saved as files
     */
    public function extractBase64Images(string $content): string
    {
        // For content processing, keep images as base64 data URIs
        // Cover extraction is handled separately in extractCoverImage()
        return $content;
    }
    
    /**
     * Store media files for a book
     */
    public function storeMediaFiles(int $bookId): array
    {
        if (!$this->analyzer) {
            return [];
        }
        
        $this->bookId = $bookId;
        $this->mediaPath = __DIR__ . '/../../../books/extracted_content/book_' . $bookId . '/media/';
        
        if (!file_exists($this->mediaPath)) {
            mkdir($this->mediaPath, 0755, true);
        }
        
        $mediaFiles = $this->analyzer->getMediaFiles();
        $stored = [];
        
        foreach ($mediaFiles as $id => $item) {
            $content = $this->analyzer->getContent($item['href']);
            
            if ($content) {
                $filename = basename($item['href']);
                $filepath = $this->mediaPath . $filename;
                
                // Save media file
                file_put_contents($filepath, $content);
                
                // Create web-accessible path
                $webPath = '/books/extracted_content/book_' . $bookId . '/media/' . $filename;
                
                $stored[$item['href']] = $webPath;
                $this->mediaMap[$item['href']] = $webPath;
            }
        }
        
        return $stored;
    }
    
    /**
     * Process media path to make it web-accessible
     */
    private function processMediaPath(string $path, string $basePath, string $type = 'media'): string
    {
        // Skip external URLs
        if (preg_match('/^https?:\/\//i', $path)) {
            return $path;
        }
        
        // Skip data URLs
        if (strpos($path, 'data:') === 0) {
            return $path;
        }
        
        // Check if already processed
        if (isset($this->processedMedia[$path])) {
            return $this->processedMedia[$path];
        }
        
        // Resolve relative path
        $fullPath = $this->resolveRelativePath($path, $basePath);
        
        // Check if we have this in media map
        if (isset($this->mediaMap[$fullPath])) {
            $webPath = $this->mediaMap[$fullPath];
        } elseif (isset($this->mediaMap[$path])) {
            $webPath = $this->mediaMap[$path];
        } else {
            // Extract and store the media file if analyzer is available
            if ($this->analyzer && $this->bookId) {
                $mediaContent = $this->analyzer->getContent($fullPath);
                
                if ($mediaContent) {
                    $filename = basename($fullPath);
                    $filepath = $this->mediaPath . $filename;
                    
                    file_put_contents($filepath, $mediaContent);
                    
                    // Use API endpoint for serving media files (secure and access-controlled)
                    $webPath = '/api/book-media?book_id=' . $this->bookId . '&type=content&file=' . urlencode($filename);
                    $this->mediaMap[$fullPath] = $webPath;
                } else {
                    // Fallback to original path
                    $webPath = $path;
                }
            } else {
                $webPath = $path;
            }
        }
        
        // Cache the processed path
        $this->processedMedia[$path] = $webPath;
        
        return $webPath;
    }
    
    /**
     * Resolve relative path
     */
    private function resolveRelativePath(string $path, string $basePath): string
    {
        // If path is absolute, return as is
        if (strpos($path, '/') === 0) {
            return substr($path, 1); // Remove leading slash
        }
        
        // Handle parent directory references
        if (strpos($path, '../') === 0) {
            $baseDir = dirname($basePath);
            $path = substr($path, 3);
            
            while (strpos($path, '../') === 0) {
                $baseDir = dirname($baseDir);
                $path = substr($path, 3);
            }
            
            if ($baseDir === '.') {
                return $path;
            }
            
            return $baseDir . '/' . $path;
        }
        
        // Handle current directory reference
        if (strpos($path, './') === 0) {
            $path = substr($path, 2);
        }
        
        // Relative to base path
        $baseDir = dirname($basePath);
        if ($baseDir === '.') {
            return $path;
        }
        
        return $baseDir . '/' . $path;
    }
    
    /**
     * Process background images in style attributes
     */
    private function processBackgroundImages(string $content, string $basePath): string
    {
        $pattern = '/style\s*=\s*["\']([^"\']*background-image\s*:\s*url\([\'"]?([^\'")\s]+)[\'"]?\)[^"\']*)["\'](?=[^>]*>)/i';
        
        $content = preg_replace_callback($pattern, function($matches) use ($basePath) {
            $styleAttr = $matches[1];
            $imageUrl = $matches[2];
            
            // Convert image to base64 data URI
            $base64Url = $this->convertImageToBase64($imageUrl, $basePath);
            
            // Replace in style attribute
            $newStyle = str_replace($imageUrl, $base64Url, $styleAttr);
            
            return 'style="' . $newStyle . '"';
        }, $content);
        
        return $content;
    }
    
    /**
     * Handle video tags (convert to links as per Okular)
     */
    public function processVideoTags(string $content, string $basePath): string
    {
        $pattern = '/<video\s+([^>]*\s+)?src\s*=\s*["\']([^"\']+)["\']([^>]*)>(.*?)<\/video>/is';
        
        $content = preg_replace_callback($pattern, function($matches) use ($basePath) {
            $src = $matches[2];
            $innerContent = $matches[4];
            
            // Extract title if present
            $title = strip_tags($innerContent) ?: 'Video';
            
            // Process video path
            $processedSrc = $this->processMediaPath($src, $basePath, 'video');
            
            // Convert to link (Okular approach)
            return '<a href="' . $processedSrc . '" class="epub-video-link">' . htmlspecialchars($title) . ' [Video]</a>';
        }, $content);
        
        return $content;
    }
    
    /**
     * Handle audio tags
     */
    public function processAudioTags(string $content, string $basePath): string
    {
        $pattern = '/<audio\s+([^>]*\s+)?src\s*=\s*["\']([^"\']+)["\']([^>]*)>(.*?)<\/audio>/is';
        
        $content = preg_replace_callback($pattern, function($matches) use ($basePath) {
            $src = $matches[2];
            $innerContent = $matches[4];
            
            // Extract title if present
            $title = strip_tags($innerContent) ?: 'Audio';
            
            // Process audio path
            $processedSrc = $this->processMediaPath($src, $basePath, 'audio');
            
            // Convert to link
            return '<a href="' . $processedSrc . '" class="epub-audio-link">' . htmlspecialchars($title) . ' [Audio]</a>';
        }, $content);
        
        return $content;
    }
    
    /**
     * Get processed media map
     */
    public function getMediaMap(): array
    {
        return $this->mediaMap;
    }
    
    /**
     * Set book ID
     */
    public function setBookId(int $bookId): void
    {
        $this->bookId = $bookId;
        $this->mediaPath = __DIR__ . '/../../../books/extracted_content/book_' . $bookId . '/media/';
        
        if (!file_exists($this->mediaPath)) {
            mkdir($this->mediaPath, 0755, true);
        }
    }
    
    /**
     * Extract cover image and save as file (separate from content processing)
     */
    public function extractCoverImageFile(string $imagePath): ?string
    {
        try {
            if (!$this->analyzer || !$this->bookId) {
                return null;
            }
            
            // Get image content from analyzer
            $imageContent = $this->analyzer->getContent($imagePath);
            
            if (!$imageContent) {
                return null;
            }
            
            // Detect MIME type and extension
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_buffer($finfo, $imageContent);
            finfo_close($finfo);
            
            // Map MIME type to extension
            $extension = 'jpg'; // default
            if (strpos($mimeType, 'png') !== false) {
                $extension = 'png';
            } elseif (strpos($mimeType, 'gif') !== false) {
                $extension = 'gif';
            } elseif (strpos($mimeType, 'webp') !== false) {
                $extension = 'webp';
            }
            
            // Create covers directory
            $coverPath = __DIR__ . '/../../../books/covers/';
            if (!file_exists($coverPath)) {
                mkdir($coverPath, 0777, true);
                chmod($coverPath, 0777);
            }
            
            // Save cover file
            $coverFile = $coverPath . 'cover_book_' . $this->bookId . '.' . $extension;
            file_put_contents($coverFile, $imageContent);
            chmod($coverFile, 0666);
            
            // Also save to extracted_content for backwards compatibility
            $extractedPath = __DIR__ . '/../../../books/extracted_content/book_' . $this->bookId . '/';
            if (!file_exists($extractedPath)) {
                mkdir($extractedPath, 0777, true);
                chmod($extractedPath, 0777);
            }
            $legacyCoverFile = $extractedPath . 'cover.' . $extension;
            file_put_contents($legacyCoverFile, $imageContent);
            chmod($legacyCoverFile, 0666);
            
            flog(LEVEL_INFO, "Saved cover image for book {$this->bookId}: " . $coverFile);
            
            // Return the new consolidated path
            return 'books/covers/cover_book_' . $this->bookId . '.' . $extension;
            
        } catch (Exception $e) {
            flog(LEVEL_WARNING, "Failed to extract cover image file: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Convert image to base64 data URI
     */
    public function convertImageToBase64(string $src, string $basePath): string
    {
        try {
            // Resolve relative path
            $fullPath = $this->resolveRelativePath($src, $basePath);
            
            // Get image content from analyzer
            if ($this->analyzer) {
                $imageContent = $this->analyzer->getContent($fullPath);
                
                if ($imageContent) {
                    // Detect MIME type
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $mimeType = finfo_buffer($finfo, $imageContent);
                    finfo_close($finfo);
                    
                    // Fallback MIME type detection from file extension
                    if (!$mimeType || $mimeType === 'application/octet-stream') {
                        $extension = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
                        $mimeTypes = [
                            'jpg' => 'image/jpeg',
                            'jpeg' => 'image/jpeg',
                            'png' => 'image/png',
                            'gif' => 'image/gif',
                            'webp' => 'image/webp',
                            'svg' => 'image/svg+xml',
                            'bmp' => 'image/bmp'
                        ];
                        $mimeType = $mimeTypes[$extension] ?? 'image/jpeg';
                    }
                    
                    // Convert to base64
                    $base64Data = base64_encode($imageContent);
                    
                    // Create data URI
                    return 'data:' . $mimeType . ';base64,' . $base64Data;
                }
            }
            
            // Fallback: return original source if conversion fails
            flog(LEVEL_WARNING, "Failed to convert image to base64: $fullPath");
            return $src;
            
        } catch (Exception $e) {
            flog(LEVEL_WARNING, "Error converting image to base64: " . $e->getMessage());
            return $src;
        }
    }
}