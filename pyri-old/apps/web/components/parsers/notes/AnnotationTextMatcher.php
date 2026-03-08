<?php

require_once __DIR__ . '/../../../api/shared/logging.inc.php';
require_once __DIR__ . '/../../../vendor/autoload.php';
require_once __DIR__ . '/AnnotationParserInterface.php';

use PhpSpellcheck\Spellchecker\Aspell;
use PhpSpellcheck\Utils\CommandLine;

/**
 * Text Matching Engine for finding annotations in book content
 * 
 * This class provides sophisticated text matching algorithms to locate
 * annotation text within book content, supporting both exact and fuzzy matching.
 */
class AnnotationTextMatcher {

    private int $bookId;
    private PDO $pdo;
    private ?string $lastNodeError = null;

    // Performance optimization: Cache chapter content to reduce I/O operations
    private array $chapterContentCache = [];

    // Hybrid approach: Enable mega-batch first pass for speed
    private bool $useMegaBatchFirstPass = true;
    
    /**
     * Initialize the matcher with book ID for database chunked access
     * 
     * @param int $bookId The book ID to search in
     * @param PDO|null $pdo Optional PDO connection, will create if not provided
     */
    public function __construct(int $bookId, ?PDO $pdo = null) {
        $this->bookId = $bookId;
        if ($pdo === null) {
            require_once __DIR__ . '/../../../api/shared/db.inc.php';
            $this->pdo = getDbConnection();
        } else {
            $this->pdo = $pdo;
        }
    }
    
    /**
     * Get the last Node.js error if any occurred
     * 
     * @return string|null The last error message or null
     */
    public function getLastNodeError(): ?string {
        return $this->lastNodeError;
    }
    

    /**
     * Use FULLTEXT search to pre-filter chapters for unmatched annotations (3rd, 4th, 5th passes only)
     * Only called for annotations that failed the first two passes
     *
     * @param array $annotations Array of unmatched annotations
     * @return array Mapping of annotation_id => [chapter_numbers]
     */
    private function getFulltextCandidateChapters(array $annotations): array {
        $chapterMap = [];

        echo "Using FULLTEXT search to pre-filter " . count($annotations) . " unmatched annotations for whole-book passes...\n";
        flog(LEVEL_INFO, "FULLTEXT pre-filtering for " . count($annotations) . " unmatched annotations (passes 3-5)", 'api');

        foreach ($annotations as $id => $annotation) {
            $annotationText = $annotation['highlighted_text'] ?? '';

            // Skip very short annotations (likely to match everywhere)
            if (strlen($annotationText) < 15) {
                $chapterMap[$id] = null; // null means search all chapters
                continue;
            }

            // Clean the annotation text for FULLTEXT search
            $searchText = $this->prepareTextForFulltextSearch($annotationText);

            // Use FULLTEXT search to find candidate chapters
            $stmt = $this->pdo->prepare("
                SELECT chapter_number, MATCH(content_text) AGAINST(? IN BOOLEAN MODE) as relevance
                FROM book_content
                WHERE book_id = ?
                AND content_type = 'chapter'
                AND MATCH(content_text) AGAINST(? IN BOOLEAN MODE)
                ORDER BY relevance DESC
                LIMIT 3
            ");
            $stmt->execute([$searchText, $this->bookId, $searchText]);
            $candidates = $stmt->fetchAll();

            if (empty($candidates)) {
                // Fallback: try with individual words
                $words = explode(' ', $searchText);
                if (count($words) >= 2) {
                    $wordSearch = '+' . implode(' +', array_slice($words, 0, 2)); // Use first 2 words
                    $stmt->execute([$wordSearch, $this->bookId, $wordSearch]);
                    $candidates = $stmt->fetchAll();
                }
            }

            if (!empty($candidates)) {
                $chapterMap[$id] = array_column($candidates, 'chapter_number');
                echo "  Annotation ID:$id (" . substr($annotationText, 0, 30) . "...) -> chapters " . implode(',', $chapterMap[$id]) . "\n";
            } else {
                $chapterMap[$id] = null; // Search all chapters as fallback
                echo "  Annotation ID:$id (" . substr($annotationText, 0, 30) . "...) -> all chapters (no FULLTEXT match)\n";
            }
        }

        return $chapterMap;
    }

    /**
     * Prepare annotation text for FULLTEXT search
     *
     * @param string $text The annotation text
     * @return string Cleaned text suitable for FULLTEXT search
     */
    private function prepareTextForFulltextSearch(string $text): string {
        // Remove quotes and special characters that interfere with BOOLEAN mode
        $text = preg_replace('/["""\'\'`]/', '', $text);

        // Remove other problematic characters for FULLTEXT
        $text = preg_replace('/[+\-<>()~*@]/', ' ', $text);

        // Normalize whitespace
        $text = preg_replace('/\s+/', ' ', trim($text));

        // For boolean mode, use quotes around the phrase for exact matching
        return '"' . $text . '"';
    }

    /**
     * Process multiple annotations in batch - iterate chapters once and find all matches
     *
     * @param array $annotations Array of annotations with 'highlighted_text' and optional 'id'
     * @param AnnotationParserInterface|null $parser Optional parser for section-aware matching
     * @param string|null $originalContent Original content from parser (MD file, etc.)
     * @param bool $disableSectionFiltering Whether to disable section filtering for this batch
     * @return array Array of matches keyed by annotation id/index
     */
    public function findBatchTextMatches(array $annotations, ?AnnotationParserInterface $parser = null, ?string $originalContent = null, bool $disableSectionFiltering = false): array {
        // Preserve original annotations for third pass
        $originalAnnotations = [];
        foreach ($annotations as $index => $annotation) {
            $id = isset($annotation['id']) ? $annotation['id'] : $index;
            $originalAnnotations[$id] = $annotation;
        }
        
        $results = [];
        
        // Initialize all annotations as not found
        foreach ($annotations as $index => $annotation) {
            $id = isset($annotation['id']) ? $annotation['id'] : $index;
            $results[$id] = null;
        }
        
        // HYBRID OPTIMIZATION: Try mega-batch first pass for speed
        if ($this->useMegaBatchFirstPass && count($annotations) > 5) {
            echo "Mega-batch first pass: processing " . count($annotations) . " annotations...\n";
            $megaBatchResults = $this->megaBatchFirstPass($annotations);
            $megaBatchMatches = count(array_filter($megaBatchResults));
            echo "Mega-batch found $megaBatchMatches/" . count($annotations) . " matches\n";

            // Apply mega-batch results
            foreach ($megaBatchResults as $id => $result) {
                if ($result !== null) {
                    $results[$id] = $result;
                }
            }

            // Filter out found annotations for remaining passes
            $remainingAnnotations = [];
            foreach ($annotations as $index => $annotation) {
                $id = isset($annotation['id']) ? $annotation['id'] : $index;
                if ($results[$id] === null) {
                    $remainingAnnotations[] = $annotation;
                }
            }

            echo "Remaining for detailed passes: " . count($remainingAnnotations) . " annotations\n";

            // If we found most annotations, continue with remaining
            if (count($remainingAnnotations) < count($annotations)) {
                $annotations = $remainingAnnotations;
            }
        }

        // Normalize all search texts
        $normalizedSearches = [];
        foreach ($annotations as $index => $annotation) {
            $id = isset($annotation['id']) ? $annotation['id'] : $index;
            $normalized = $this->normalizeText($annotation['highlighted_text']);
            $normalizedSearches[] = [
                'id' => $id,
                'text' => $normalized,
                'original' => $annotation['highlighted_text']
            ];
            flog(LEVEL_DEBUG, "Normalized annotation ID:$id text:'{$annotation['highlighted_text']}' -> '{$normalized}'", 'api');

            // Special tracking for the problematic annotation
            if (strpos($annotation['highlighted_text'], 'On closer look') !== false) {
                flog(LEVEL_INFO, "*** TRACKING TARGET ANNOTATION ID:$id: '{$annotation['highlighted_text']}'", 'api');
                echo "*** TRACKING TARGET ANNOTATION ID:$id: Start of processing\n";
            }
        }
        
        flog(LEVEL_DEBUG, "Starting batch text match search for " . count($annotations) . " annotations", 'api');

        
        // SECTION-AWARE OPTIMIZATION: Get section ranges and build annotation-specific chapter maps
        $annotationChapterMap = [];
        $chapterFilter = null; // Initialize to avoid undefined variable warning

        // Section filtering can be disabled via parameter for passes that need all chapters
        if ($disableSectionFiltering) {
            flog(LEVEL_INFO, "Section-aware filtering disabled via parameter", 'api');
        } else if ($parser && $originalContent) {
            $sectionRanges = $parser->getSectionRanges($originalContent, $this->bookId, $this->pdo);
            if (!empty($sectionRanges)) {
                flog(LEVEL_DEBUG, "Building annotation-specific chapter maps for " . count($normalizedSearches) . " annotations", 'api');

                // For each annotation, find which chapters it's allowed to search
                foreach ($normalizedSearches as $search) {
                    $section = $parser->findAnnotationSection($search['original'], $originalContent, $sectionRanges);
                    if ($section) {
                        // Build allowed chapter IDs for this annotation
                        $allowedChapterIds = range($section['start_id'], $section['end_id']);
                        $annotationChapterMap[$search['id']] = $allowedChapterIds;
                        flog(LEVEL_DEBUG, "Annotation {$search['id']} ('{$search['original']}') -> section '{$section['section_title']}' -> chapters " . implode(',', $allowedChapterIds), 'api');
                    } else {
                        // No section found, allow all chapters
                        $annotationChapterMap[$search['id']] = null;
                    }
                }

                // Build a set of all chapters we need to search
                $chapterIds = [];
                foreach ($annotationChapterMap as $allowedChapters) {
                    if ($allowedChapters) {
                        foreach ($allowedChapters as $chapterId) {
                            $chapterIds[$chapterId] = true;
                        }
                    }
                }
                $chapterFilter = !empty($chapterIds) ? array_keys($chapterIds) : null;
                flog(LEVEL_DEBUG, "Section-aware filtering: will search " . ($chapterFilter ? count($chapterFilter) : 'all') . " chapters total", 'api');
            } else {
                // PERFORMANCE OPTIMIZATION: Use FULLTEXT pre-filtering for first pass when no section ranges
                echo "No section ranges found. Using FULLTEXT pre-filtering for first pass...\n";
                $fulltextChapterMap = $this->getFulltextCandidateChapters($annotations);
                $annotationChapterMap = $fulltextChapterMap;
                flog(LEVEL_INFO, "Using FULLTEXT pre-filtering for first pass", 'api');
            }
        } else {
            // PERFORMANCE OPTIMIZATION: Use FULLTEXT pre-filtering when parser/content not available
            echo "Parser/content not available. Using FULLTEXT pre-filtering for first pass...\n";
            $fulltextChapterMap = $this->getFulltextCandidateChapters($annotations);
            $annotationChapterMap = $fulltextChapterMap;
            flog(LEVEL_INFO, "Using FULLTEXT pre-filtering for first pass (no parser)", 'api');
        }
        
        // Get chapters to search (filtered by sections if available)
        if ($chapterFilter) {
            $placeholders = str_repeat('?,', count($chapterFilter) - 1) . '?';
            $stmt = $this->pdo->prepare("
                SELECT id, chapter_number, chapter_title, html_content_path 
                FROM book_content 
                WHERE book_id = ? AND id IN ($placeholders)
                ORDER BY chapter_number
            ");
            $stmt->execute(array_merge([$this->bookId], $chapterFilter));
        } else {
            // Original behavior: search all chapters
            $stmt = $this->pdo->prepare("
                SELECT id, chapter_number, chapter_title, html_content_path 
                FROM book_content 
                WHERE book_id = ? 
                ORDER BY chapter_number
            ");
            $stmt->execute([$this->bookId]);
        }
        
        $chaptersProcessed = 0;
        $totalFound = 0;
        
        // Process each chapter with original efficient batch algorithm
        while ($chapter = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $chaptersProcessed++;
            
            // Load HTML content once for this chapter
            $htmlContent = $this->loadHtmlContent($chapter['html_content_path']);
            if ($htmlContent === null) {
                continue;
            }
            
            // Find remaining unfound annotations that are allowed to search in this chapter
            $searchesToFind = [];
            $remainingUnfound = 0;
            foreach ($normalizedSearches as $searchIndex => $search) {
                $searchId = $search['id'] ?? $searchIndex;
                if ($results[$searchId] === null) {
                    $remainingUnfound++;
                    // Check if this annotation is allowed to search in this chapter
                    $allowedChapters = $annotationChapterMap[$searchId] ?? null;

                    if ($allowedChapters === null || in_array($chapter['id'], $allowedChapters)) {
                        $searchesToFind[] = $search;
                    }
                }
            }

            // Early exit if all annotations are found
            if ($remainingUnfound === 0) {
                flog(LEVEL_DEBUG, "All annotations found, stopping early at chapter {$chapter['chapter_number']}", 'api');
                break;
            }

            // Skip chapter if no annotations can be searched here
            if (empty($searchesToFind)) {
                continue;
            }
            
            // ORIGINAL EFFICIENT BATCH PROCESSING using searchMultipleInChapter
            $matches = $this->searchMultipleInChapter($searchesToFind, $chapter['chapter_number'], $htmlContent);

            // DEBUG: Log chapter processing results (count only non-null matches)
            $actualMatches = array_filter($matches, function($match) { return $match !== null; });
            if ($chaptersProcessed <= 5 || count($actualMatches) > 0) {
                echo "Chapter {$chapter['chapter_number']}: searched " . count($searchesToFind) . " annotations, found " . count($actualMatches) . " matches\n";
            }

            // Store found matches
            foreach ($matches as $id => $match) {
                if ($match !== null) {
                    $results[$id] = $match;
                    $totalFound++;

                }
            }

            // Progress update every 5 chapters
            if ($chaptersProcessed % 5 == 0) {
                flog(LEVEL_DEBUG, "Batch search progress: processed {$chaptersProcessed} chapters, found {$totalFound}/" . count($annotations), 'api');
            }
        }
        
        flog(LEVEL_DEBUG, "Batch text match search completed. Processed {$chaptersProcessed} chapters, found {$totalFound}/" . count($annotations), 'api');

        echo "FIRST PASS COMPLETE: found {$totalFound}/" . count($annotations) . " annotations (processed {$chaptersProcessed} chapters)\n";

        // For unmatched annotations, collect them and do spell-check + second pass
        $unmatchedAnnotations = [];
        foreach ($annotations as $index => $annotation) {
            $id = isset($annotation['id']) ? $annotation['id'] : $index;

            // Special tracking for target annotation before spell-checking
            if (strpos($annotation['highlighted_text'], 'On closer look') !== false) {
                echo "*** TRACKING TARGET ANNOTATION ID:$id: Before spell-checking check\n";
                echo "    Result: " . ($results[$id] === null ? "NULL (unmatched)" : "FOUND") . "\n";
                if ($results[$id] !== null) {
                    echo "    Match details: " . json_encode($results[$id]) . "\n";
                }
                flog(LEVEL_INFO, "*** TARGET ANNOTATION ID:$id: Before spell-checking, result=" . ($results[$id] === null ? "NULL" : json_encode($results[$id])), 'api');
            }

            if ($results[$id] === null) {
                // Preserve the original ID/index for result merging
                if (!isset($annotation['id'])) {
                    $annotation['id'] = $index;
                }
                $unmatchedAnnotations[] = $annotation;

                // Special tracking for target annotation
                if (strpos($annotation['highlighted_text'], 'On closer look') !== false) {
                    echo "*** TRACKING TARGET ANNOTATION ID:$id: Added to spell-checking queue\n";
                    flog(LEVEL_INFO, "*** TARGET ANNOTATION ID:$id: Added to spell-checking queue", 'api');
                }
            }
        }
        
        if (!empty($unmatchedAnnotations)) {
            echo "Starting spell-checking for " . count($unmatchedAnnotations) . " unmatched annotations...\n";
            flog(LEVEL_INFO, "Attempting spell-checking for " . count($unmatchedAnnotations) . " unmatched annotations", 'api');

            // Spell-check all unmatched annotations and create corrected versions
            $correctedAnnotations = $this->spellCheckAnnotations($unmatchedAnnotations);

            if (!empty($correctedAnnotations)) {
                echo "Running second pass batch matching for " . count($correctedAnnotations) . " spell-corrected annotations...\n";
                flog(LEVEL_INFO, "Running second pass with " . count($correctedAnnotations) . " spell-corrected annotations", 'api');

                // Run second batch matching pass with corrected annotations
                $secondPassResults = $this->runSecondPassMatching($correctedAnnotations);

                // Merge second pass results
                $secondPassMatches = 0;
                foreach ($secondPassResults as $id => $secondResult) {
                    if ($secondResult !== null && $results[$id] === null) {
                        $results[$id] = $secondResult;
                        $totalFound++;
                        $secondPassMatches++;
                    }
                }

                echo "Spell-check second pass found {$secondPassMatches} additional matches!\n";
                flog(LEVEL_INFO, "After spell-check second pass: found {$totalFound}/" . count($annotations) . " total", 'api');
            } else {
                echo "No spell corrections were made - skipping second pass.\n";
            }
        }
        
        // Third pass: Whitespace-agnostic matching for remaining unmatched annotations
        // Use original annotations (not spell-corrected) for the third pass
        $stillUnmatchedAnnotations = [];
        foreach ($originalAnnotations as $id => $originalAnnotation) {
            if ($results[$id] === null) {
                // Preserve the original ID/index for result merging
                if (!isset($originalAnnotation['id'])) {
                    $originalAnnotation['id'] = $id;
                }
                $stillUnmatchedAnnotations[] = $originalAnnotation;
            }
        }

        if (!empty($stillUnmatchedAnnotations)) {
            echo "Starting whitespace-agnostic matching for " . count($stillUnmatchedAnnotations) . " remaining unmatched annotations...\n";
            flog(LEVEL_INFO, "Attempting whitespace-agnostic matching for " . count($stillUnmatchedAnnotations) . " remaining annotations", 'api');

            // Use FULLTEXT to pre-filter chapters for unmatched annotations
            $fulltextChapterMap = $this->getFulltextCandidateChapters($stillUnmatchedAnnotations);

            // Create modified chapter map that combines section-aware + FULLTEXT filtering
            $combinedChapterMap = [];
            foreach ($stillUnmatchedAnnotations as $annotation) {
                $id = $annotation['id'] ?? array_search($annotation, $stillUnmatchedAnnotations);
                $sectionChapters = $annotationChapterMap[$id] ?? null;
                $fulltextChapters = $fulltextChapterMap[$id] ?? null;

                if ($sectionChapters && $fulltextChapters) {
                    // Intersect both filters
                    $combinedChapterMap[$id] = array_intersect($sectionChapters, $fulltextChapters);
                } elseif ($fulltextChapters) {
                    // Use FULLTEXT chapters only
                    $combinedChapterMap[$id] = $fulltextChapters;
                } else {
                    // Use section chapters or null (all chapters)
                    $combinedChapterMap[$id] = $sectionChapters;
                }
            }

            $thirdPassResults = $this->runWhitespaceAgnosticMatching($stillUnmatchedAnnotations, $combinedChapterMap);

            // Merge third pass results
            $thirdPassMatches = 0;
            foreach ($thirdPassResults as $id => $thirdResult) {
                if ($thirdResult !== null && $results[$id] === null) {
                    $results[$id] = $thirdResult;
                    $totalFound++;
                    $thirdPassMatches++;
                }
            }

            echo "Whitespace-agnostic third pass found {$thirdPassMatches} additional matches!\n";
            flog(LEVEL_INFO, "After whitespace-agnostic third pass: found {$totalFound}/" . count($annotations) . " total", 'api');
        }

        // Fourth pass: Iterative matching with different strategies until unmatched ≤ 3
        // This catches annotations that were incorrectly mapped to wrong sections in the first pass
        // IMPORTANT: Only run fourth pass if we're not already in a recursive call (to prevent infinite recursion)
        if (!$disableSectionFiltering) {
            $fourthPassIteration = 0;
            $maxIterations = 3; // Reduced: 10 iterations is excessive, 3 is sufficient
            $targetUnmatched = 3; // Goal: reduce unmatched to 3 or fewer

            while ($fourthPassIteration < $maxIterations) {
                $fourthPassUnmatched = [];
                foreach ($originalAnnotations as $id => $originalAnnotation) {
                    if ($results[$id] === null) {
                        $fourthPassUnmatched[] = $originalAnnotation;
                    }
                }

                $unmatchedCount = count($fourthPassUnmatched);

                // Stop if we've reached our target or no unmatched annotations remain
                if ($unmatchedCount <= $targetUnmatched || $unmatchedCount == 0) {
                    if ($fourthPassIteration > 0) {
                        echo "Fourth pass target achieved: $unmatchedCount unmatched annotations remaining (≤$targetUnmatched)\n";
                        flog(LEVEL_INFO, "Fourth pass target achieved: $unmatchedCount unmatched annotations remaining", 'api');
                    }
                    break;
                }

                $fourthPassIteration++;
                echo "Starting fourth pass iteration $fourthPassIteration (standard matching without section filtering) for $unmatchedCount unmatched annotations...\n";
                flog(LEVEL_INFO, "Fourth pass iteration $fourthPassIteration: attempting standard matching without section filtering for $unmatchedCount annotations", 'api');

                $fourthPassResults = $this->findBatchTextMatches($fourthPassUnmatched, $parser, $originalContent, true); // true = disable section filtering

                // Merge fourth pass results
                $fourthPassMatches = 0;
                foreach ($fourthPassResults as $id => $fourthResult) {
                    if ($fourthResult !== null && $results[$id] === null) {
                        $results[$id] = $fourthResult;
                        $totalFound++;
                        $fourthPassMatches++;
                    }
                }

                echo "Fourth pass iteration $fourthPassIteration found {$fourthPassMatches} additional matches!\n";
                flog(LEVEL_INFO, "After fourth pass iteration $fourthPassIteration: found {$totalFound}/" . count($annotations) . " total", 'api');

                // If no new matches found in this iteration, break to avoid infinite loop
                if ($fourthPassMatches == 0) {
                    echo "Fourth pass iteration $fourthPassIteration found no new matches, stopping iterations.\n";
                    flog(LEVEL_INFO, "Fourth pass iteration $fourthPassIteration found no new matches, stopping iterations", 'api');
                    break;
                }
            }

            if ($fourthPassIteration >= $maxIterations) {
                echo "Fourth pass reached maximum iterations ($maxIterations), stopping.\n";
                flog(LEVEL_WARNING, "Fourth pass reached maximum iterations ($maxIterations), stopping", 'api');
            }
        }

        // Fifth pass: Whole-book whitespace-agnostic search for unique longer annotations
        // Use original annotations (not spell-corrected) for the fifth pass
        $wholeBookUnmatchedAnnotations = [];
        foreach ($originalAnnotations as $id => $originalAnnotation) {
            if ($results[$id] === null) {
                // Only include annotations that are long enough and unique
                $text = $originalAnnotation['highlighted_text'];
                $wordCount = str_word_count($text);
                $charCount = mb_strlen(trim($text), 'UTF-8');

                // Special tracking for target annotation
                if (strpos($text, 'On closer look') !== false) {
                    echo "*** TRACKING TARGET ANNOTATION ID:$id: 5th pass qualification check\n";
                    echo "    Text: '$text'\n";
                    echo "    Words: $wordCount, Chars: $charCount\n";
                    echo "    Qualifies (3+ words OR 15+ chars): " . (($wordCount >= 3 || $charCount >= 15) ? "YES" : "NO") . "\n";
                    flog(LEVEL_INFO, "*** TARGET ANNOTATION ID:$id 5th pass: words=$wordCount chars=$charCount qualifies=" . (($wordCount >= 3 || $charCount >= 15) ? "YES" : "NO"), 'api');
                }

                // Include if: 3+ words OR 15+ characters (to catch short phrases like "embodied experience", "ego depletion")
                // Further lowered thresholds to catch meaningful short annotations and citations
                if ($wordCount >= 3 || $charCount >= 15) {
                    // Preserve the original ID/index for result merging
                    if (!isset($originalAnnotation['id'])) {
                        $originalAnnotation['id'] = $id;
                    }
                    $wholeBookUnmatchedAnnotations[] = $originalAnnotation;

                    // Special tracking for target annotation
                    if (strpos($text, 'On closer look') !== false) {
                        echo "*** TRACKING TARGET ANNOTATION ID:$id: Added to 5th pass queue\n";
                        flog(LEVEL_INFO, "*** TARGET ANNOTATION ID:$id: Added to 5th pass queue", 'api');
                    }
                }
            } else {
                // Special tracking for target annotation - why not included
                if (strpos($originalAnnotation['highlighted_text'], 'On closer look') !== false) {
                    echo "*** TRACKING TARGET ANNOTATION ID:$id: Already matched, skipping 5th pass\n";
                    flog(LEVEL_INFO, "*** TARGET ANNOTATION ID:$id: Already matched in earlier pass, result: " . json_encode($results[$id]), 'api');
                }
            }
        }

        if (!empty($wholeBookUnmatchedAnnotations)) {
            echo "Starting fifth pass (whole-book whitespace-agnostic) for " . count($wholeBookUnmatchedAnnotations) . " unique longer annotations...\n";
            flog(LEVEL_INFO, "Fifth pass: attempting whole-book whitespace-agnostic matching for " . count($wholeBookUnmatchedAnnotations) . " unique annotations", 'api');

            // Debug: Show first few annotations being processed
            echo "5th pass processing " . count($wholeBookUnmatchedAnnotations) . " qualified annotations (3+ words OR 15+ chars)...\n";
            if (count($wholeBookUnmatchedAnnotations) > 0) {
                echo "Sample annotations: " . substr($wholeBookUnmatchedAnnotations[0]['highlighted_text'], 0, 30) . "...";
                if (count($wholeBookUnmatchedAnnotations) > 1) {
                    echo ", " . substr($wholeBookUnmatchedAnnotations[1]['highlighted_text'], 0, 30) . "...";
                }
                echo "\n";
            }

            // Use FULLTEXT to pre-filter chapters for fifth pass
            $fifthPassChapterMap = $this->getFulltextCandidateChapters($wholeBookUnmatchedAnnotations);

            $fifthPassResults = $this->runFifthPassWhitespaceAgnosticMatching($wholeBookUnmatchedAnnotations, $fifthPassChapterMap);

            // Merge fifth pass results
            $fifthPassMatches = 0;
            foreach ($fifthPassResults as $id => $fifthResult) {
                // Special debug for target annotation
                if (strpos($id, '119') !== false || strpos($id, '120') !== false) {
                    echo "*** MERGE DEBUG: Processing 5th pass result for ID $id\n";
                    echo "    Fifth result is null: " . ($fifthResult === null ? 'YES' : 'NO') . "\n";
                    echo "    Main result is null: " . ($results[$id] === null ? 'YES' : 'NO') . "\n";
                    if ($results[$id] !== null) {
                        echo "    Main result exists: " . json_encode($results[$id]) . "\n";
                    }
                }

                if ($fifthResult !== null && $results[$id] === null) {
                    $results[$id] = $fifthResult;
                    $totalFound++;
                    $fifthPassMatches++;

                    // Special debug for target annotation
                    if (strpos($id, '119') !== false || strpos($id, '120') !== false) {
                        echo "*** MERGE DEBUG: Successfully merged result for ID $id\n";
                    }
                } else if ($fifthResult !== null && $results[$id] !== null) {
                    // Debug case: 5th pass found something but main result already exists
                    if (strpos($id, '119') !== false || strpos($id, '120') !== false) {
                        echo "*** MERGE DEBUG: SKIPPED merge for ID $id - main result already exists\n";
                    }
                }
            }

            echo "Fifth pass (whole-book whitespace-agnostic) found {$fifthPassMatches} additional matches!\n";
            flog(LEVEL_INFO, "After fifth pass: found {$totalFound}/" . count($annotations) . " total", 'api');
        }

        return $results;
    }
    
    /**
     * Spell-check all unmatched annotations and return corrected versions
     * 
     * @param array $unmatchedAnnotations Array of unmatched annotations
     * @return array Array of corrected annotations ready for second pass matching
     */
    private function spellCheckAnnotations(array $unmatchedAnnotations): array {
        $correctedAnnotations = [];
        
        try {
            echo "Initializing Aspell spell checker...\n";
            // Initialize spell checker
            $commandLine = new CommandLine(['aspell']);
            $spellchecker = new Aspell($commandLine);
            
            $processed = 0;
            foreach ($unmatchedAnnotations as $index => $annotation) {
                $processed++;
                if ($processed % 10 == 0 || $processed <= 5) {
                    echo "Spell-checking annotation {$processed}/" . count($unmatchedAnnotations) . "...\n";
                }
                $id = isset($annotation['id']) ? $annotation['id'] : $index;
                $originalText = $annotation['highlighted_text'];

                // PERFORMANCE: Skip very short texts (< 10 chars) - unlikely to benefit from spell-check
                if (strlen($originalText) < 10) {
                    continue;
                }

                // PERFORMANCE: Skip texts that are mostly numbers/punctuation
                if (preg_match('/^[0-9.,;:\s\-]+$/', $originalText)) {
                    continue;
                }

                // Check spelling
                $misspellings = $spellchecker->check($originalText, ['en_US']);
                
                if (empty($misspellings)) {
                    flog(LEVEL_DEBUG, "No misspellings found in: " . mb_substr($originalText, 0, 50, 'UTF-8'), 'api');
                    continue;
                }
                
                // Apply spell corrections
                $correctedText = $originalText;
                $hadCorrections = false;
                
                foreach ($misspellings as $misspelling) {
                    $suggestions = $misspelling->getSuggestions();
                    if (!empty($suggestions)) {
                        $word = $misspelling->getWord();
                        
                        // PRIORITIZE COMPOUND WORD SPLITS: Look for suggestions with spaces
                        $bestSuggestion = $suggestions[0]; // Default to first suggestion
                        
                        foreach ($suggestions as $suggestion) {
                            // Prefer suggestions that contain spaces (compound word splits)
                            if (strpos($suggestion, ' ') !== false) {
                                $bestSuggestion = $suggestion;
                                break; // Use the first space-containing suggestion
                            }
                        }
                        
                        $correctedText = str_replace($word, $bestSuggestion, $correctedText);
                        $hadCorrections = true;
                        
                        flog(LEVEL_DEBUG, "Spell correction: '{$word}' -> '{$bestSuggestion}'", 'api');
                    }
                }
                
                // Only include if we made meaningful corrections
                if ($hadCorrections && $correctedText !== $originalText) {
                    $correctedAnnotations[] = [
                        'id' => $id,
                        'highlighted_text' => $correctedText,
                        'note_text' => $annotation['note_text'] ?? '',
                        'date' => $annotation['date'] ?? null
                    ];
                    
                    echo "  ✓ Corrected annotation {$id}: " . mb_substr($correctedText, 0, 80, 'UTF-8') . "...\n";
                    flog(LEVEL_INFO, "Spell-corrected annotation {$id}: " . mb_substr($correctedText, 0, 100, 'UTF-8'), 'api');
                }
            }
            
        } catch (Exception $e) {
            echo "ERROR: Spell-checking failed: " . $e->getMessage() . "\n";
            flog(LEVEL_WARNING, "Spell-checking failed: " . $e->getMessage(), 'api');
        }
        
        echo "Spell-checking complete: " . count($correctedAnnotations) . " annotations were corrected.\n";
        return $correctedAnnotations;
    }
    
    /**
     * Run second pass matching with spell-corrected annotations (without spell-checking)
     * 
     * @param array $correctedAnnotations Array of spell-corrected annotations
     * @return array Array of matches keyed by annotation id
     */
    private function runSecondPassMatching(array $correctedAnnotations): array {
        // Use the core matching logic without spell-checking to avoid recursion
        $results = [];
        
        // Initialize all annotations as not found
        foreach ($correctedAnnotations as $index => $annotation) {
            $id = isset($annotation['id']) ? $annotation['id'] : $index;
            $results[$id] = null;
        }
        
        // Normalize all search texts
        $normalizedSearches = [];
        foreach ($correctedAnnotations as $index => $annotation) {
            $id = isset($annotation['id']) ? $annotation['id'] : $index;
            $normalized = $this->normalizeText($annotation['highlighted_text']);
            $normalizedSearches[] = [
                'id' => $id,
                'text' => $normalized,
                'original' => $annotation['highlighted_text']
            ];
        }
        
        flog(LEVEL_DEBUG, "Starting second pass batch matching for " . count($correctedAnnotations) . " spell-corrected annotations", 'api');
        
        // Get all chapters
        $stmt = $this->pdo->prepare("
            SELECT chapter_number, chapter_title, html_content_path 
            FROM book_content 
            WHERE book_id = ? 
            ORDER BY chapter_number
        ");
        $stmt->execute([$this->bookId]);
        
        $chaptersProcessed = 0;
        $totalFound = 0;
        
        // Process each chapter once
        while ($chapter = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $chaptersProcessed++;
            
            // Load HTML content once for this chapter
            $htmlContent = $this->loadHtmlContent($chapter['html_content_path']);
            if ($htmlContent === null) {
                continue;
            }
            
            // Find remaining unfound annotations in this chapter
            $searchesToFind = [];
            foreach ($normalizedSearches as $search) {
                if ($results[$search['id']] === null) {
                    $searchesToFind[] = $search;
                }
            }
            
            if (empty($searchesToFind)) {
                flog(LEVEL_DEBUG, "All spell-corrected annotations found, stopping early at chapter {$chapter['chapter_number']}", 'api');
                break; // All found, no need to continue
            }
            
            // Batch process all searches for this chapter using Node.js
            $matches = $this->searchMultipleInChapter($searchesToFind, $chapter['chapter_number'], $htmlContent);
            
            // Store found matches
            foreach ($matches as $id => $match) {
                if ($match !== null) {
                    $results[$id] = $match;
                    $totalFound++;
                }
            }
        }
        
        flog(LEVEL_DEBUG, "Second pass matching completed. Found {$totalFound}/" . count($correctedAnnotations) . " spell-corrected annotations", 'api');
        
        return $results;
    }
    
    /**
     * Third pass: Whitespace-agnostic matching for compound word variations
     *
     * @param array $unmatchedAnnotations Array of annotations that still need matching
     * @return array Array of results with found matches
     */
    private function runWhitespaceAgnosticMatching(array $unmatchedAnnotations, array $annotationChapterMap = []): array {
        $results = [];

        // Initialize all annotations as not found
        foreach ($unmatchedAnnotations as $index => $annotation) {
            $id = isset($annotation['id']) ? $annotation['id'] : $index;
            $results[$id] = null;
        }

        flog(LEVEL_DEBUG, "Starting optimized whitespace-agnostic matching for " . count($unmatchedAnnotations) . " annotations", 'api');

        // OPTIMIZATION: Pre-process all annotations once
        $processedAnnotations = [];
        foreach ($unmatchedAnnotations as $index => $annotation) {
            $id = isset($annotation['id']) ? $annotation['id'] : $index;
            $searchText = $this->normalizeText($annotation['highlighted_text']);
            $compressedSearch = $this->removeAllWhitespace($searchText);

            // Generate all dash variants once
            $dashVariants = $this->generateDashVariants($compressedSearch);

            $processedAnnotations[$id] = [
                'original' => $annotation,
                'normalized' => $searchText,
                'compressed' => $compressedSearch,
                'dashVariants' => $dashVariants,
                'allowedChapters' => $annotationChapterMap[$id] ?? null
            ];
        }
        
        // Build list of chapter IDs that need to be searched (section-aware filtering)
        $chapterIdsToSearch = [];
        if (!empty($annotationChapterMap)) {
            foreach ($annotationChapterMap as $allowedChapters) {
                if ($allowedChapters) {
                    foreach ($allowedChapters as $chapterId) {
                        $chapterIdsToSearch[$chapterId] = true;
                    }
                }
            }
        }
        
        // OPTIMIZED: Use database content_text directly, filtered by allowed chapters
        if (!empty($chapterIdsToSearch)) {
            $chapterNumbers = array_keys($chapterIdsToSearch);
            $placeholders = implode(',', array_fill(0, count($chapterNumbers), '?'));
            $stmt = $this->pdo->prepare("
                SELECT id, chapter_number, content_text
                FROM book_content
                WHERE book_id = ? AND chapter_number IN ($placeholders) AND content_text IS NOT NULL AND content_text != ''
                ORDER BY chapter_number
            ");
            $params = array_merge([$this->bookId], $chapterNumbers);
            $stmt->execute($params);
            flog(LEVEL_DEBUG, "Section-aware whitespace matching: will search " . count($chapterNumbers) . " chapters", 'api');
        } else {
            // No section filtering, search all chapters (fallback)
            $stmt = $this->pdo->prepare("
                SELECT id, chapter_number, content_text
                FROM book_content 
                WHERE book_id = ? AND content_text IS NOT NULL AND content_text != ''
                ORDER BY chapter_number
            ");
            $stmt->execute([$this->bookId]);
            flog(LEVEL_DEBUG, "No section filtering: searching all chapters", 'api');
        }
        
        $totalFound = 0;
        $chaptersProcessed = 0;

        // Process each chapter
        while ($chapter = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $chaptersProcessed++;
            $chapterNum = $chapter['chapter_number'];
            $rawText = $chapter['content_text'];

            // Skip chapters with null chapter number or empty content
            if ($chapterNum === null || empty($rawText)) {
                continue;
            }

            // OPTIMIZATION: Check if all annotations are already found
            $remainingCount = 0;
            foreach ($results as $result) {
                if ($result === null) {
                    $remainingCount++;
                }
            }
            if ($remainingCount === 0) {
                echo "Third pass: All annotations found, stopping early at chapter {$chapterNum}\n";
                flog(LEVEL_DEBUG, "Third pass early exit at chapter {$chapterNum} - all found", 'api');
                break;
            }

            // Normalize and compress chapter content once
            $normalizedText = $this->normalizeText($rawText);
            $compressedContent = $this->removeAllWhitespace($normalizedText);

            // OPTIMIZED: Check pre-processed annotations against this chapter
            foreach ($processedAnnotations as $id => $processedAnnotation) {
                if ($results[$id] !== null) {
                    continue; // Already found
                }

                // Section-aware filtering: only search annotations allowed in this chapter
                if ($processedAnnotation['allowedChapters'] !== null && !in_array($chapter['id'], $processedAnnotation['allowedChapters'])) {
                    continue; // This annotation is not allowed to search in this chapter
                }

                // Use pre-computed values
                $annotation = $processedAnnotation['original'];
                $searchText = $processedAnnotation['normalized'];
                $compressedSearch = $processedAnnotation['compressed'];
                $searchVariants = $processedAnnotation['dashVariants'];
                
                $match = null;
                // OPTIMIZATION: Limit variant checking for performance
                $maxVariantsToCheck = min(2, count($searchVariants)); // Check at most 2 variants
                for ($vi = 0; $vi < $maxVariantsToCheck; $vi++) {
                    $variant = $searchVariants[$vi];
                    $pos = mb_strpos($compressedContent, $variant, 0, 'UTF-8');
                    if ($pos !== false) {
                        // Found match! Convert positions back
                        $originalStart = $this->findOriginalPosition($pos, $normalizedText);
                        $originalEnd = $this->findOriginalPosition($pos + mb_strlen($variant, 'UTF-8'), $normalizedText);

                        if ($originalStart !== false && $originalEnd !== false) {
                            $matchedText = mb_substr($normalizedText, $originalStart, $originalEnd - $originalStart, 'UTF-8');
                            
                            // Apply position adjustments for dash normalization issues
                            $totalAdjustment = 0;
                            
                            // Em dash adjustment: — becomes -- but affects positions differently
                            $emDashCount = substr_count($annotation['highlighted_text'], '—');
                            if ($emDashCount == 1) {
                                // Single em dash cases typically need +1 for end positions
                                $emDashAdjustment = 1;
                                $totalAdjustment += $emDashAdjustment;
                                echo "Em dash adjustment: Found {$emDashCount} em dash, applying +{$emDashAdjustment} offset\n";
                            } else if ($emDashCount > 1) {
                                // Multiple em dash cases typically don't need adjustment for start positions
                                echo "Em dash adjustment: Found {$emDashCount} em dashes, no adjustment needed\n";
                            }
                            
                            // Single dash + space adjustment: - followed by space becomes "- " (adds 1 character)
                            $singleDashSpaceCount = substr_count($annotation['highlighted_text'], '- ');
                            if ($singleDashSpaceCount > 0) {
                                $totalAdjustment += $singleDashSpaceCount;
                                echo "Single dash+space adjustment: Found {$singleDashSpaceCount} instances\n";
                            }
                            
                            if ($totalAdjustment > 0) {
                                echo "Position adjustment for annotation {$id}:\n";
                                echo "  BEFORE adjustment: {$originalStart}-{$originalEnd}\n";
                                $originalStart = $originalStart + $totalAdjustment;
                                $originalEnd = $originalEnd + $totalAdjustment;
                                echo "  AFTER adjustment: {$originalStart}-{$originalEnd} (+{$totalAdjustment})\n";
                                
                                // When we have position adjustments, use the original search text instead of extracted text
                                // because the positions are likely from compressed content, not readable text
                                $originalSearchText = $this->normalizeText($annotation['highlighted_text']);
                                $matchedText = $originalSearchText;
                                echo "  Using original search text: " . substr($matchedText, 0, 50) . "...\n";
                            }
                            
                            $match = [
                                'chapter_number' => $chapterNum,
                                'character_start' => $originalStart,
                                'character_end' => $originalEnd,
                                'confidence' => 0.9,
                                'normalized_text' => $matchedText
                            ];
                            
                            if ($variant !== $compressedSearch) {
                                flog(LEVEL_DEBUG, "Found match using flexible dash conversion for annotation {$id}", 'annotation_match');
                            }
                            break;
                        }
                    }
                }
                
                // If exact match failed, try fuzzy matching for long texts (> 400 chars)
                if ($match === null && strlen($annotation['highlighted_text']) > 400) {
                    $match = $this->tryFuzzyMatch($annotation['highlighted_text'], $compressedContent, $normalizedText, $chapterNum);
                }
                
                if ($match !== null) {
                    $results[$id] = $match;
                    $totalFound++;
                }
            }
            
            // Progress reporting every 5 chapters
            if ($chaptersProcessed % 5 == 0) {
                echo "Third pass progress: chapter {$chapterNum}, found {$totalFound}/" . count($unmatchedAnnotations) . ", remaining: {$remainingCount}\n";
                flog(LEVEL_DEBUG, "Third pass progress: chapter {$chapterNum}, found {$totalFound}, remaining: {$remainingCount}", 'api');
            }

            // Early exit if all found
            if ($totalFound >= count($unmatchedAnnotations)) {
                echo "Third pass: All " . count($unmatchedAnnotations) . " annotations found, stopping early\n";
                break;
            }
        }

        flog(LEVEL_DEBUG, "Optimized whitespace-agnostic matching completed: found {$totalFound}/" . count($unmatchedAnnotations) . " after {$chaptersProcessed} chapters", 'api');
        
        return $results;
    }
    
    /**
     * Search for multiple texts within a specific chapter using Node.js TreeWalker batch mode
     * 
     * @param array $searchItems Array of search items with 'id', 'text', and 'original'
     * @param int $chapterNum Chapter number
     * @param string $htmlContent HTML content of the chapter
     * @return array Array of matches keyed by search id
     */
    private function searchMultipleInChapter(array $searchItems, int $chapterNum, string $htmlContent): array {
        $results = [];
        
        // Prepare JSON for batch processing
        $searchTexts = [];
        foreach ($searchItems as $item) {
            $searchTexts[] = [
                'id' => $item['id'],
                'text' => $item['text']
            ];
        }
        
        // Optimization: Use hash-based caching to avoid rewriting identical HTML files
        $htmlHash = md5($htmlContent);
        $htmlFile = sys_get_temp_dir() . '/html_batch_' . $htmlHash . '.tmp';
        $searchFile = tempnam(sys_get_temp_dir(), 'search_batch_');

        // Only write HTML if it doesn't exist (cache hit)
        if (!file_exists($htmlFile)) {
            file_put_contents($htmlFile, $htmlContent);
        }
        file_put_contents($searchFile, json_encode($searchTexts));

        try {
            // Capture stderr for debugging Node.js issues (changed from 2>/dev/null to 2>&1)
            $command = "cd /var/www/html && node scripts/calculate-text-positions.js " .
                       escapeshellarg($htmlFile) . " --batch " . escapeshellarg($searchFile) . " 2>&1";

            // Debug logging: Log file details before Node.js call
            $searchFileSize = filesize($searchFile);
            $htmlFileSize = filesize($htmlFile);
            flog(LEVEL_DEBUG, sprintf(
                "Node.js call for chapter %d: search file=%s (%d bytes, %d items), html file=%s (%d bytes)",
                $chapterNum,
                basename($searchFile),
                $searchFileSize,
                count($searchTexts),
                basename($htmlFile),
                $htmlFileSize
            ), 'annotation_match');

            $output = shell_exec($command);

            if ($output === null || empty($output)) {
                $errorMsg = "Node.js text matching script failed. Please check: " .
                           "1) Node.js is installed ('node --version'), " .
                           "2) Dependencies are installed ('npm install'), " .
                           "3) Script exists at '/var/www/html/scripts/calculate-text-positions.js'";
                
                flog(LEVEL_ERROR, "Node.js script failed to execute for chapter {$chapterNum} - no output returned", 'annotation_match');
                
                // Print to console for immediate feedback during import
                echo "WARNING: $errorMsg\n";
                
                // Store error for potential exception but continue with null results
                $this->lastNodeError = $errorMsg;
                
                foreach ($searchItems as $item) {
                    $results[$item['id']] = null;
                }
                return $results;
            }
            
            $result = json_decode(trim($output), true);
            if ($result === null) {
                $errorMsg = "Node.js script returned invalid JSON. Raw output: " . substr($output, 0, 200);
                flog(LEVEL_ERROR, "Node.js script returned invalid JSON for chapter {$chapterNum}: " . substr($output, 0, 200), 'annotation_match');
                
                echo "WARNING: $errorMsg\n";
                $this->lastNodeError = $errorMsg;
                
                foreach ($searchItems as $item) {
                    $results[$item['id']] = null;
                }
                return $results;
            }
            
            if (!$result['success']) {
                $errorMsg = $result['error'] ?? 'Unknown error';
                $details = $result['details'] ?? '';
                $installCmd = $result['installCommand'] ?? '';

                // Build comprehensive error message
                $fullErrorMsg = "Node.js text matching failed - {$errorMsg}";
                if ($details) {
                    $fullErrorMsg .= " Details: {$details}";
                }
                if ($installCmd) {
                    $fullErrorMsg .= " Fix: Run '{$installCmd}' to install missing dependencies.";
                }

                // Enhanced logging: Include file details for debugging
                flog(LEVEL_ERROR, sprintf(
                    "Node.js script error for chapter %d: %s | Search file: %s (%d bytes) | HTML file: %s (%d bytes) | Full output: %s",
                    $chapterNum,
                    $errorMsg,
                    basename($searchFile),
                    $searchFileSize,
                    basename($htmlFile),
                    $htmlFileSize,
                    substr(json_encode($result), 0, 500)
                ), 'annotation_match');
                
                // Critical errors should stop the import
                if (strpos($errorMsg, 'JSDOM dependency missing') !== false || 
                    strpos($errorMsg, 'Node.js fs module not available') !== false) {
                    // Throw exception for critical configuration errors
                    throw new \Exception($fullErrorMsg);
                }
                
                // Non-critical errors: continue with null results but log warning
                echo "WARNING: $fullErrorMsg\n";
                $this->lastNodeError = $fullErrorMsg;
                
                foreach ($searchItems as $item) {
                    $results[$item['id']] = null;
                }
                return $results;
            }
            
            // Process results
            foreach ($result['results'] as $searchResult) {
                if ($searchResult['success']) {
                    // Find the normalized text for this search result
                    $normalizedText = null;
                    foreach ($searchItems as $item) {
                        if ($item['id'] == $searchResult['id']) {
                            $normalizedText = $item['text'];
                            break;
                        }
                    }
                    
                    // Node.js returns positions based on the normalized text found in HTML content
                    // Adjust positions for em dash normalization
                    $startPos = $searchResult['startPos'];
                    $endPos = $searchResult['endPos'];
                    
                    // If the original text contains em dashes, adjust positions
                    $originalText = null;
                    foreach ($searchItems as $item) {
                        if ($item['id'] == $searchResult['id']) {
                            $originalText = $item['original'] ?? $item['text'];
                            break;
                        }
                    }
                    
                    // Apply position adjustments for dash normalization issues in main search phase
                    if ($originalText) {
                        $totalAdjustment = 0;
                        
                        // Em dash adjustment: — becomes --, each em dash reduces text length by 1 but affects positions differently
                        if (strpos($originalText, '—') !== false) {
                            $emDashCount = substr_count($originalText, '—');
                            // No adjustment needed - the raw positions are usually correct
                            // Only apply adjustment for specific cases that need end position correction
                            if ($emDashCount == 1) {
                                // Single em dash cases typically need +1 for end positions
                                $totalAdjustment += 1;
                            }
                            // Multiple em dash cases typically don't need adjustment for start positions
                        }
                        
                        // Single dash + space adjustment: - followed by space
                        if (strpos($originalText, '- ') !== false) {
                            $singleDashSpaceCount = substr_count($originalText, '- ');
                            $totalAdjustment += $singleDashSpaceCount;
                        }
                        
                        if ($totalAdjustment > 0) {
                            // Capture original positions before adjustment for logging
                            $originalStartPos = $startPos;
                            $originalEndPos = $endPos;

                            $startPos += $totalAdjustment;
                            $endPos += $totalAdjustment;

                            // Log the adjustment for debugging
                            echo "Final position adjustment for annotation {$searchResult['id']}: startPos={$startPos}, endPos={$endPos}, totalAdjustment={$totalAdjustment}\n";

                            // Special logging for the specific annotation
                            if (strpos($originalText, 'The solutions that worked in 1945') !== false) {
                                echo "*** SPECIAL LOG FOR BRETTON WOODS ANNOTATION ***\n";
                                echo "  Annotation text: '{$originalText}'\n";
                                echo "  Em dash count: " . substr_count($originalText, '—') . "\n";
                                echo "  Before adjustment: startPos was {$originalStartPos}, endPos was {$originalEndPos}\n";
                                echo "  Total adjustment applied: {$totalAdjustment}\n";
                                echo "  After adjustment: startPos={$startPos}, endPos={$endPos}\n";
                                echo "  Expected startPos: 11764\n";
                                echo "  Difference from expected: " . ($startPos - 11764) . "\n";
                                echo "*** END SPECIAL LOG ***\n";
                            }

                            // Ensure positions don't go negative
                            $startPos = max(0, $startPos);
                            $endPos = max(0, $endPos);
                        }
                    }
                    
                    $results[$searchResult['id']] = [
                        'chapter_number' => $chapterNum,
                        'character_start' => $startPos,
                        'character_end' => $endPos,
                        'normalized_text' => $normalizedText,
                        'confidence' => 1.0
                    ];
                    
                    
                    flog(LEVEL_DEBUG, "Found match in chapter {$chapterNum} for id {$searchResult['id']}", 'annotation_match');
                } else {
                    $results[$searchResult['id']] = null;
                }
            }
            
        } finally {
            unlink($htmlFile);
            unlink($searchFile);
        }
        
        return $results;
    }
    
    /**
     * Find the best match for search text in book content
     * 
     * @param string $searchText The text to search for
     * @param string|null $preferredChapter Optional preferred chapter to search first
     * @return array|null Match result with chapter, positions, and confidence
     */
    public function findTextMatch(string $searchText, ?string $preferredChapter = null): ?array {
        $searchText = $this->normalizeText($searchText);
        $bestMatch = null;
        $bestConfidence = 0;
        
        flog(LEVEL_DEBUG, "Starting text match search for: " . mb_substr($searchText, 0, 50, 'UTF-8') . "...", 'api');
        
        // If a preferred chapter is specified, ONLY search in that chapter
        if ($preferredChapter) {
            flog(LEVEL_DEBUG, "Searching ONLY in chapter: {$preferredChapter}", 'api');
            $match = $this->searchInPreferredChapter($searchText, $preferredChapter);
            
            if ($match) {
                flog(LEVEL_DEBUG, "Found match in chapter {$preferredChapter} with confidence {$match['confidence']}", 'api');
                return $match;
            } else {
                flog(LEVEL_DEBUG, "No match found in chapter {$preferredChapter}, returning null", 'api');
                // Return null - we don't search other chapters when a specific chapter is provided
                return null;
            }
        }
        
        // Only search all chapters if no preferred chapter was specified
        flog(LEVEL_DEBUG, "No preferred chapter specified, searching all chapters", 'api');
        $totalChapters = $this->getTotalChapterCount();
        
        // Search all chapters using chunked database access
        $chunkSize = 5; // Process 5 chapters at a time to manage memory
        $offset = 0;
        $chaptersProcessed = 0;
        
        while ($chaptersProcessed < $totalChapters) {
            $chapters = $this->getChapterChunk($offset, $chunkSize);
            if (empty($chapters)) {
                break; // No more chapters to process
            }
            
            foreach ($chapters as $chapter) {
                // Skip chapters with missing chapter_number
                if (is_null($chapter['chapter_number'])) {
                    continue;
                }
                
                // searchInChapter now loads HTML content and uses Node.js TreeWalker internally
                $match = $this->searchInChapter($searchText, $chapter['chapter_number']);
                if ($match && $match['confidence'] > $bestConfidence) {
                    $bestMatch = $match;
                    $bestConfidence = $match['confidence'];
                    
                    flog(LEVEL_DEBUG, "Better match found in chapter {$chapter['chapter_number']}: confidence {$bestConfidence}", 'api');
                    
                    // Early exit for excellent matches
                    if ($bestConfidence >= 0.98) {
                        flog(LEVEL_DEBUG, "Excellent match found, stopping search early", 'api');
                        return $bestMatch;
                    }
                }
                $chaptersProcessed++;
            }
            
            $offset += $chunkSize;
        }
        
        flog(LEVEL_DEBUG, "Text match search completed. Processed {$chaptersProcessed}/{$totalChapters} chapters. Best confidence: {$bestConfidence}", 'api');
        
        return $bestMatch;
    }
    
    /**
     * Search for text within a specific chapter using Node.js TreeWalker
     * 
     * @param string $searchText Normalized search text
     * @param int $chapterNum Chapter number
     * @return array|null Match result or null if no match
     */
    private function searchInChapter(string $searchText, int $chapterNum): ?array {
        // Get the original HTML content for this chapter
        $chapter = $this->getChapterByNumber($chapterNum);
        if (!$chapter || !$chapter['html_content_path']) {
            return null;
        }
        
        $htmlContent = $this->loadHtmlContent($chapter['html_content_path']);
        if ($htmlContent === null) {
            return null;
        }
        
        // Use Node.js TreeWalker to find exact character positions
        $tempFile = tempnam(sys_get_temp_dir(), 'html_search_');
        file_put_contents($tempFile, $htmlContent);
        
        try {
            // Use batch mode for Node.js script
            $searchTexts = [['id' => 'single', 'text' => $searchText]];
            $searchFile = tempnam(sys_get_temp_dir(), 'search_single_');
            file_put_contents($searchFile, json_encode($searchTexts));

            // Capture stderr for debugging (changed from 2>/dev/null to 2>&1)
            $command = "cd /var/www/html && node scripts/calculate-text-positions.js " .
                       escapeshellarg($tempFile) . " --batch " . escapeshellarg($searchFile) . " 2>&1";
            $output = shell_exec($command);

            if ($output === null || empty($output)) {
                flog(LEVEL_WARNING, sprintf(
                    "Failed to calculate positions using Node.js TreeWalker for chapter %d | Search file: %s | HTML file: %s",
                    $chapterNum,
                    basename($searchFile),
                    basename($tempFile)
                ), 'annotation_match');
                return null;
            }

            $result = json_decode(trim($output), true);
            if ($result === null) {
                flog(LEVEL_WARNING, sprintf(
                    "Invalid JSON response from Node.js position calculator for chapter %d | Raw output (first 500 chars): %s",
                    $chapterNum,
                    substr(trim($output), 0, 500)
                ), 'annotation_match');
                return null;
            }

            if (!$result['success']) {
                // Log detailed error if available
                $errorMsg = $result['error'] ?? 'Unknown error';
                $details = $result['details'] ?? '';
                flog(LEVEL_WARNING, sprintf(
                    "Node.js position calculator failed for chapter %d: %s. %s | Full response: %s",
                    $chapterNum,
                    $errorMsg,
                    $details,
                    substr(json_encode($result), 0, 500)
                ), 'annotation_match');
                // Regular matching failed, try whitespace-agnostic matching as fallback
                flog(LEVEL_DEBUG, "Regular matching failed, trying whitespace-agnostic matching for chapter {$chapterNum}", 'annotation_match');
                return $this->searchInChapterWhitespaceAgnostic($searchText, $chapterNum, $htmlContent);
            }

            // Extract single result from batch format
            if (isset($result['results']) && !empty($result['results'])) {
                $singleResult = $result['results'][0];
                if ($singleResult['success']) {
                    // Convert batch result back to single result format
                    $result = $singleResult;
                } else {
                    flog(LEVEL_DEBUG, "Node.js batch result failed for single search", 'annotation_match');
                    return $this->searchInChapterWhitespaceAgnostic($searchText, $chapterNum, $htmlContent);
                }
            } else {
                flog(LEVEL_WARNING, "No results in Node.js batch response", 'annotation_match');
                return null;
            }
            
            flog(LEVEL_DEBUG, "Found match using Node.js TreeWalker in chapter {$chapterNum}: start={$result['startPos']}, end={$result['endPos']}", 'annotation_match');

            return [
                'chapter_number' => $chapterNum,
                'character_start' => $result['startPos'],
                'character_end' => $result['endPos'],
                'normalized_text' => $result['matchedText'] ?? $searchText,
                'confidence' => $result['confidence'] ?? 1.0
            ];
            
        } finally {
            unlink($tempFile);
            if (isset($searchFile)) {
                unlink($searchFile);
            }
        }
    }
    
    /**
     * Whitespace-agnostic matching fallback for compound word variations
     * Removes all whitespace from both texts and finds matches, then reconstructs positions
     * 
     * @param string $searchText The normalized search text
     * @param int $chapterNum Chapter number
     * @param string $htmlContent HTML content to search in
     * @return array|null Match result or null if no match
     */
    private function searchInChapterWhitespaceAgnostic(string $searchText, int $chapterNum, string $htmlContent): ?array {
        // Extract text content using PHP's DOMDocument (faster than Node.js call)
        $textContent = $this->extractTextFromHtml($htmlContent);
        if ($textContent === null || empty($textContent)) {
            return null;
        }

        // Normalize both texts
        $normalizedTextContent = $this->normalizeText($textContent);
        $normalizedSearchText = $this->normalizeText($searchText);

        // Create flexible version with dash normalization (for flexible matching fallback)
        $normalizedFlexibleSearchText = str_replace('--', '-', $normalizedSearchText);

        // Create compressed versions (no whitespace)
        $compressedSearch = $this->removeAllWhitespace($normalizedSearchText);
        $compressedContent = $this->removeAllWhitespace($normalizedTextContent);

        // DEBUG: Log compression for troubleshooting
        static $debugCount = 0;
        if ($debugCount < 3 && (strpos($normalizedSearchText, 'aspossible') !== false || strpos($normalizedSearchText, 'writingcan') !== false)) {
            flog(LEVEL_INFO, "Whitespace-agnostic search - Original: " . substr($normalizedSearchText, 0, 80), 'annotation_match');
            flog(LEVEL_INFO, "Whitespace-agnostic search - Compressed: " . substr($compressedSearch, 0, 80), 'annotation_match');
            $debugCount++;
        }

        // Find match in compressed versions
        $compressedPos = mb_strpos($compressedContent, $compressedSearch, 0, 'UTF-8');
        
        // If still no match, try flexible dash matching (-- vs -)
        if ($compressedPos === false && mb_strpos($compressedSearch, '--', 0, 'UTF-8') !== false) {
            // Convert double dashes to single dashes for flexible matching
            $flexibleSearch = str_replace('--', '-', $compressedSearch);
            $compressedPos = mb_strpos($compressedContent, $flexibleSearch, 0, 'UTF-8');
            
            if ($compressedPos !== false) {
                flog(LEVEL_DEBUG, "Found match using flexible dash conversion (-- → -)", 'annotation_match');
                // Update search term for position reconstruction
                $compressedSearch = $flexibleSearch;
            }
        }
        
        if ($compressedPos === false) {
            return null;
        }
        flog(LEVEL_DEBUG, "Found whitespace-agnostic match at compressed position {$compressedPos} in chapter {$chapterNum}", 'annotation_match');
        // GLOBAL FIX: Instead of reconstructing from compressed positions,
        // find the exact match in normalized content directly
        $normalizedSearchText = $this->normalizeText($searchText);
        
        
        // Try exact match first
        $exactPos = strpos($normalizedTextContent, $normalizedSearchText);
        // GLOBAL FIX: If exact match fails, search for the most distinctive beginning portion
        if ($exactPos === false) {
            // Extract the first sentence or meaningful phrase (up to first period + next few words)
            if (preg_match('/^(.{1,50}?\.\s+\S+(?:\s+\S+){0,2})/', $normalizedSearchText, $matches)) {
                $distinctiveStart = trim($matches[1]);
                $beginPos = strpos($normalizedTextContent, $distinctiveStart);
                
                if ($beginPos !== false) {
                    $exactPos = $beginPos;
                    flog(LEVEL_DEBUG, "Found distinctive start '{$distinctiveStart}' at position {$beginPos}", 'annotation_match');
                }
            }
        }
        
        if ($exactPos !== false) {
            // Found exact match (or beginning portion) - determine correct end position
            $originalStart = $exactPos;
            
            // Try to use the flexible version length if word variations are needed
            $flexiblePos = strpos($normalizedTextContent, $normalizedFlexibleSearchText);
            if ($flexiblePos !== false && $flexiblePos == $exactPos) {
                // The exact position matches the flexible version, use flexible length
                $originalEnd = $exactPos + mb_strlen($normalizedFlexibleSearchText, 'UTF-8');
                flog(LEVEL_DEBUG, "Using flexible text length for end position calculation", 'annotation_match');
            } else {
                // Use original search text length
                $originalEnd = $exactPos + mb_strlen($normalizedSearchText, 'UTF-8');
                flog(LEVEL_DEBUG, "Using original text length for end position calculation", 'annotation_match');
            }
            
            flog(LEVEL_DEBUG, "Found exact normalized text match at position {$exactPos}", 'annotation_match');
        } else {
            // Try flexible match directly
            $flexiblePos = strpos($normalizedTextContent, $normalizedFlexibleSearchText);
            
            if ($flexiblePos !== false) {
                // Found flexible match - use it
                $originalStart = $flexiblePos;
                $originalEnd = $flexiblePos + mb_strlen($normalizedFlexibleSearchText, 'UTF-8');
                
                flog(LEVEL_DEBUG, "Found flexible word variation match at position {$flexiblePos}", 'annotation_match');
            } else {
                // Final fallback: Use compressed position reconstruction (original method)
                $originalStart = $this->findOriginalPosition($compressedPos, $normalizedTextContent);
                $compressedEnd = $compressedPos + mb_strlen($compressedSearch, 'UTF-8');
                $originalEnd = $this->findOriginalPosition($compressedEnd, $normalizedTextContent);
                
                flog(LEVEL_DEBUG, "Using compressed position reconstruction fallback: start={$originalStart}, end={$originalEnd}", 'annotation_match');
            }
        }
        if ($originalStart === false || $originalEnd === false) {
            return null;
        }
        
        // Extract the actual text from normalized content (with proper spacing)
        $actualText = mb_substr($normalizedTextContent, $originalStart, $originalEnd - $originalStart, 'UTF-8');

        flog(LEVEL_DEBUG, "Reconstructed positions: start={$originalStart}, end={$originalEnd}, text=\"{$actualText}\"", 'annotation_match');

        // CRITICAL FIX: Return the exact positions we calculated instead of re-searching with getHtmlPositionsForText
        // which can introduce additional position drift
        return [
            'chapter_number' => $chapterNum,
            'character_start' => $originalStart,
            'character_end' => $originalEnd,
            'normalized_text' => $actualText,
            'confidence' => 0.9
        ];
    }
    
    
    /**
     * Extract plain text content from HTML using DOMDocument
     * 
     * @param string $htmlContent HTML content to extract from
     * @return string|null Plain text content or null on error
     */
    private function extractTextFromHtml(string $htmlContent): ?string {
        try {
            $doc = new DOMDocument();
            // Suppress warnings for malformed HTML
            libxml_use_internal_errors(true);
            $doc->loadHTML('<?xml encoding="UTF-8">' . $htmlContent);
            libxml_clear_errors();
            
            // Get text content from body
            $body = $doc->getElementsByTagName('body')->item(0);
            if ($body) {
                return $body->textContent;
            }
            
            // Fallback: get text from entire document
            return $doc->textContent;
            
        } catch (Exception $e) {
            flog(LEVEL_WARNING, "Failed to extract text from HTML: " . $e->getMessage(), 'annotation_match');
            return null;
        }
    }
    
    /**
     * Remove all whitespace characters from text
     * 
     * @param string $text Text to compress
     * @return string Text with all whitespace removed
     */
    private function removeAllWhitespace(?string $text): string {
        if ($text === null) {
            return '';
        }
        
        // Increase PCRE limits for large texts
        $originalBacktrackLimit = ini_get('pcre.backtrack_limit');
        $originalRecursionLimit = ini_get('pcre.recursion_limit');
        
        if (strlen($text) > 100000) { // Lower threshold since 41k chars is failing
            ini_set('pcre.backtrack_limit', '10000000');
            ini_set('pcre.recursion_limit', '500000');
        }
        
        // Use simpler, more efficient regex pattern for whitespace removal
        $result = preg_replace('/\s+/', '', $text);
        
        // Restore original limits
        if (strlen($text) > 100000) {
            ini_set('pcre.backtrack_limit', $originalBacktrackLimit);
            ini_set('pcre.recursion_limit', $originalRecursionLimit);
        }
        
        if ($result === null) {
            $error = preg_last_error();
            flog(LEVEL_ERROR, "preg_replace failed with error code: $error for text length: " . strlen($text), 'api');
            throw new Exception("Failed to remove whitespace from large text. PCRE error: $error");
        }
        
        return $result;
    }
    
    /**
     * Find original position from compressed position using on-demand calculation
     *
     * @param int $compressedPos Position in compressed (no whitespace) text
     * @param string $originalText Original text with whitespace
     * @return int|false Original position or false if not found
     */
    private function findOriginalPosition(int $compressedPos, string $originalText): int|false {
        $originalPos = 0;
        $currentCompressedPos = 0;
        $textLen = mb_strlen($originalText, 'UTF-8');

        // Build a map of compressed to original positions for better accuracy
        $positionMap = [];

        while ($originalPos < $textLen) {
            $char = mb_substr($originalText, $originalPos, 1, 'UTF-8');
            if (!preg_match('/\s/u', $char)) {
                $positionMap[$currentCompressedPos] = $originalPos;
                if ($currentCompressedPos == $compressedPos) {
                    return $originalPos;
                }
                $currentCompressedPos++;
            }
            $originalPos++;
        }

        // If exact position not found, try to interpolate
        if (isset($positionMap[$compressedPos - 1]) && isset($positionMap[$compressedPos + 1])) {
            return $positionMap[$compressedPos - 1];
        }

        return false;
    }


    /**
     * Process text search using Node.js script (same as 1st pass)
     *
     * @param string $htmlContent HTML content to search in
     * @param array $searchTexts Array of search items with id and text
     * @return array|null Results or null if failed
     */
    private function processWithNodeJs(string $htmlContent, array $searchTexts): ?array {
        // Optimization: Use hash-based caching to avoid rewriting identical HTML files
        $htmlHash = md5($htmlContent);
        $htmlFile = sys_get_temp_dir() . '/html_batch_' . $htmlHash . '.tmp';
        $searchFile = tempnam(sys_get_temp_dir(), 'search_batch_');

        // Only write HTML if it doesn't exist (cache hit)
        if (!file_exists($htmlFile)) {
            file_put_contents($htmlFile, $htmlContent);
        }
        file_put_contents($searchFile, json_encode($searchTexts));

        try {
            // Capture stderr for debugging (changed from 2>/dev/null to 2>&1)
            $command = "cd /var/www/html && node scripts/calculate-text-positions.js " .
                       escapeshellarg($htmlFile) . " --batch " . escapeshellarg($searchFile) . " 2>&1";

            // Debug logging for this Node.js call
            flog(LEVEL_DEBUG, sprintf(
                "processWithNodeJs: search file=%s (%d bytes, %d items), html file=%s",
                basename($searchFile),
                filesize($searchFile),
                count($searchTexts),
                basename($htmlFile)
            ), 'annotation_match');

            $output = shell_exec($command);

            if ($output === null || empty($output)) {
                flog(LEVEL_DEBUG, sprintf(
                    "processWithNodeJs failed: no output | Search file: %s | HTML file: %s",
                    basename($searchFile),
                    basename($htmlFile)
                ), 'annotation_match');
                return null;
            }

            $result = json_decode(trim($output), true);
            if ($result === null || !$result['success'] || empty($result['results'])) {
                flog(LEVEL_DEBUG, sprintf(
                    "processWithNodeJs failed: invalid result | Output (first 500 chars): %s",
                    substr(trim($output), 0, 500)
                ), 'annotation_match');
                return null;
            }

            // Return successful results
            $successfulResults = [];
            foreach ($result['results'] as $item) {
                if ($item['success']) {
                    $successfulResults[] = $item;
                }
            }

            return $successfulResults;

        } finally {
            // Clean up temp files
            if (file_exists($htmlFile)) {
                unlink($htmlFile);
            }
            if (file_exists($searchFile)) {
                unlink($searchFile);
            }
        }
    }

    /**
     * Normalize text for consistent comparison
     * 
     * @param string $text Text to normalize
     * @return string Normalized text
     */
    private function normalizeText(string $text): string {
        // Normalize common character encoding issues
        $normalized = $text;
        
        
        // Handle UTF-8 encoding issues first
        $normalized = mb_convert_encoding($normalized, 'UTF-8', 'UTF-8');
        
        // Convert HTML entities to regular characters
        $normalized = html_entity_decode($normalized, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        
        // ENHANCED: Handle escaped characters first (like \!)
        $normalized = str_replace(['\\!', '\\?', '\\.', '\\,', '\\:', '\\;'], ['!', '?', '.', ',', ':', ';'], $normalized);
        
        // ENHANCED: Convert smart quotes to regular quotes (comprehensive list)
        $normalized = str_replace(["\u{201C}", "\u{201D}", "\u{2018}", "\u{2019}"], ['"', '"', "'", "'"], $normalized);
        $normalized = str_replace([chr(226).chr(128).chr(153), chr(226).chr(128).chr(152)], ["'", "'"], $normalized);
        $normalized = str_replace([chr(226).chr(128).chr(156), chr(226).chr(128).chr(157)], ['"', '"'], $normalized);
        // Additional smart quote variations
        $normalized = str_replace([chr(226).chr(128).chr(156), chr(226).chr(128).chr(157), chr(226).chr(128).chr(152), chr(226).chr(128).chr(153)], ['"', '"', "'", "'"], $normalized);
        $normalized = str_replace([chr(226).chr(128).chr(154), chr(226).chr(128).chr(158), chr(226).chr(128).chr(185), chr(226).chr(128).chr(186), chr(194).chr(171), chr(194).chr(187)], ["'", '"', "'", "'", '"', '"'], $normalized);
        
        // ENHANCED: Convert em dash and en dash to double dash (all variations)
        $normalized = str_replace(["\u{2014}", "\u{2013}", "—", "–", '—', '–'], ['--', '--', '--', '--', '--', '--'], $normalized);
        
        // ENHANCED: Normalize spacing around dashes to handle inconsistencies
        // Convert "-- after" to "--after" and "--after" to "-- after" variants
        $normalized = preg_replace('/--\s+/', '-- ', $normalized); // Normalize multiple spaces after -- to single space
        $normalized = preg_replace('/\s+--/', ' --', $normalized); // Normalize multiple spaces before -- to single space
        
        // ENHANCED: Handle apostrophe variations (key for "Roosevelt's")
        $normalized = str_replace([chr(202).chr(188), chr(226).chr(128).chr(153), chr(194).chr(180), '`', chr(226).chr(128).chr(152)], ["'", "'", "'", "'", "'"], $normalized);
        
        // Additional character normalizations for common issues
        $normalized = str_replace(['…', '•', '·'], ['...', '*', '.'], $normalized);
        // Don't normalize fraction symbols - preserve them as they appear in HTML
        // $normalized = str_replace(['½', '¼', '¾'], ['1/2', '1/4', '3/4'], $normalized);
        $normalized = str_replace(['©', '®', '™'], ['(c)', '(r)', '(tm)'], $normalized);
        
        // Don't normalize legitimate diacritics that may be preserved in HTML
        // $normalized = str_replace(['â', 'ï', 'ë', 'ü', 'ö', 'ä'], ['a', 'i', 'e', 'u', 'o', 'a'], $normalized);
        // $normalized = str_replace(['Â', 'À', 'Á', 'Ä', 'É', 'È'], ['A', 'A', 'A', 'A', 'E', 'E'], $normalized);
        $normalized = str_replace(['ñ', 'ç', 'ø'], ['n', 'c', 'o'], $normalized);
        
        // Remove invisible characters and normalize quotes
        $normalized = preg_replace('/[\x00-\x1F\x7F-\x9F]/', '', $normalized);
        $normalized = str_replace(['`', '´'], ["'", "'"], $normalized);
        $normalized = str_replace([chr(226).chr(128).chr(152), chr(226).chr(128).chr(153)], ["'", "'"], $normalized);
        
        // Remove extra punctuation that might cause issues
        $normalized = str_replace([chr(226).chr(128).chr(166), chr(226).chr(128).chr(147), chr(226).chr(128).chr(148)], ['...', '-', '-'], $normalized);
        
        
        // ADDITIONAL FIX: Handle partial text and truncated quotations
        // Remove trailing punctuation that might indicate truncation
        $normalized = preg_replace('/[.]{2,}$/', '', $normalized); // Remove trailing ellipsis
        $normalized = preg_replace('/[,;]$/', '', $normalized); // Remove trailing comma/semicolon
        
        // Handle partial quotations by removing unmatched quotes at start/end
        if ((substr($normalized, 0, 1) === '"' && substr($normalized, -1) !== '"') ||
            (substr($normalized, 0, 1) !== '"' && substr($normalized, -1) === '"')) {
            $normalized = trim($normalized, '"\'');
        }
        
        // Handle apostrophe contractions consistency
        $normalized = str_replace(["\u{2019}s", "\u{2019}t", "\u{2019}re", "\u{2019}ll"], ["'s", "'t", "'re", "'ll"], $normalized);
        
        // ENHANCED: Fix missing spaces around common punctuation patterns
        // Handle cases where punctuation is immediately followed by letters
        $normalized = preg_replace('/([a-z])([A-Z])/', '$1 $2', $normalized); // Insert space before capital letters
        // Space after sentence punctuation - but only for actual sentence endings
        // Don't add space after periods in abbreviations (period followed by uppercase letter)
        $normalized = preg_replace('/([!?])([A-Za-z])/', '$1 $2', $normalized); // Space after ! and ?
        $normalized = preg_replace('/([.])([A-Z][a-z])/', '$1 $2', $normalized); // Space after period only if followed by sentence case
        // Skip this pattern as it interferes with abbreviations like U.S.
        // $normalized = preg_replace('/([a-zA-Z])([.!?][A-Za-z])/', '$1 $2', $normalized); // Space before punctuation+letter
        
        
        // ENHANCED: Normalize whitespace (handle multiple spaces around punctuation)
        $normalized = preg_replace('/\s+/', ' ', $normalized);
        // Note: Preserve spaces between punctuation and quotes as they may be significant
        // $normalized = preg_replace('/([,.;:!?])\s+(["\'])/', '$1$2', $normalized);
        $normalized = trim($normalized);
        
        // Log what we're searching for (first time only to avoid spam)
        static $loggedCount = 0;
        if ($loggedCount < 3) {
            flog(LEVEL_INFO, "Normalizing search text: '" . mb_substr($text, 0, 100, 'UTF-8') . "...'", 'api');
            if ($normalized !== $text) {
                flog(LEVEL_INFO, "Normalized to: '" . mb_substr($normalized, 0, 100, 'UTF-8') . "...'", 'api');
            }
            $loggedCount++;
        }
        
        return $normalized;
    }
    
    
    /**
     * Get chapter data by chapter number
     * 
     * @param int $chapterNum Chapter number
     * @return array|null Chapter data or null if not found
     */
    private function getChapterByNumber(int $chapterNum): ?array {
        $stmt = $this->pdo->prepare("
            SELECT chapter_number, chapter_title, html_content_path, content_text 
            FROM book_content 
            WHERE book_id = ? AND chapter_number = ?
        ");
        $stmt->execute([$this->bookId, $chapterNum]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    /**
     * Get total chapter count for the book from database
     * 
     * @return int Total number of chapters
     */
    private function getTotalChapterCount(): int {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) as total FROM book_content WHERE book_id = ?");
        $stmt->execute([$this->bookId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int)$result['total'];
    }

    /**
     * Find chapters that contain a specific page number (Feature 054: Page-Based Annotation Matching)
     *
     * Uses the page_ranges JSON column to quickly identify which chapters contain
     * a given page number, dramatically reducing search scope for annotation matching.
     *
     * @param int $pageNumber The page number to search for
     * @return array Array of chapter numbers that contain this page
     */
    private function findChaptersContainingPage(int $pageNumber): array {
        // Query chapters where page_ranges JSON contains the specified page number
        // FIXED: Use JSON_TABLE to expand the pages array and match on integer page_number
        // JSON_SEARCH doesn't work because page_number is stored as INT, not STRING
        $stmt = $this->pdo->prepare("
            SELECT DISTINCT bc.chapter_number
            FROM book_content bc
            CROSS JOIN JSON_TABLE(
                bc.page_ranges,
                '$.pages[*]' COLUMNS(
                    page_number INT PATH '$.page_number'
                )
            ) jt
            WHERE bc.book_id = ?
            AND bc.content_type = 'chapter'
            AND bc.page_ranges IS NOT NULL
            AND jt.page_number = ?
            ORDER BY bc.chapter_number
        ");

        $stmt->execute([$this->bookId, $pageNumber]);
        $chapters = $stmt->fetchAll(PDO::FETCH_COLUMN);

        if (!empty($chapters)) {
            flog(LEVEL_DEBUG, sprintf(
                "Page %d found in chapters: %s",
                $pageNumber,
                implode(', ', $chapters)
            ), 'annotation_match');
        }

        return $chapters;
    }

    /**
     * Get page context (start_context, end_context) for context-based matching (Feature 054)
     *
     * Extracts text context around page markers to enable matching across different
     * EPUB editions with different page numbering offsets.
     *
     * @param int $pageNumber The page number to find context for
     * @param int $chapterNumber The chapter containing this page
     * @return array|null ['start_context' => string, 'end_context' => string] or null if not found
     */
    private function getPageContext(int $pageNumber, int $chapterNumber): ?array {
        $stmt = $this->pdo->prepare("
            SELECT page_ranges
            FROM book_content
            WHERE book_id = ?
            AND chapter_number = ?
            AND content_type = 'chapter'
            AND page_ranges IS NOT NULL
        ");

        $stmt->execute([$this->bookId, $chapterNumber]);
        $pageRangesJson = $stmt->fetchColumn();

        if (!$pageRangesJson) {
            return null;
        }

        $pageRanges = json_decode($pageRangesJson, true);
        if (!$pageRanges || !isset($pageRanges['pages'])) {
            return null;
        }

        // Find the page with matching page_number
        foreach ($pageRanges['pages'] as $page) {
            if (isset($page['page_number']) && $page['page_number'] == $pageNumber) {
                if (isset($page['start_context']) && isset($page['end_context'])) {
                    flog(LEVEL_DEBUG, sprintf(
                        "Page %d context in chapter %d: start='%s...' end='%s...'",
                        $pageNumber,
                        $chapterNumber,
                        substr($page['start_context'], 0, 30),
                        substr($page['end_context'], 0, 30)
                    ), 'annotation_match');

                    return [
                        'start_context' => $page['start_context'],
                        'end_context' => $page['end_context'],
                        'pattern' => $page['pattern'] ?? 'unknown'
                    ];
                }
            }
        }

        return null;
    }

    /**
     * @deprecated Use getPageContext() instead for context-based matching
     * Get page boundaries (start_pos, end_pos) for a specific page in a chapter (Feature 054)
     *
     * This extracts the character position boundaries from the page_ranges JSON column,
     * allowing us to search only within the exact text range of the page.
     *
     * @param int $pageNumber The page number to find boundaries for
     * @param int $chapterNumber The chapter containing this page
     * @return array|null ['start_pos' => int, 'end_pos' => int] or null if not found
     */
    private function getPageBoundaries(int $pageNumber, int $chapterNumber): ?array {
        // Query the page_ranges JSON to extract start_pos and end_pos for this specific page
        $stmt = $this->pdo->prepare("
            SELECT page_ranges
            FROM book_content
            WHERE book_id = ?
            AND chapter_number = ?
            AND content_type = 'chapter'
            AND page_ranges IS NOT NULL
        ");

        $stmt->execute([$this->bookId, $chapterNumber]);
        $pageRangesJson = $stmt->fetchColumn();

        if (!$pageRangesJson) {
            return null;
        }

        $pageRanges = json_decode($pageRangesJson, true);
        if (!$pageRanges || !isset($pageRanges['pages'])) {
            return null;
        }

        // Find the page with matching page_number
        foreach ($pageRanges['pages'] as $page) {
            if (isset($page['page_number']) && $page['page_number'] == $pageNumber) {
                // Found the page! Extract boundaries
                if (isset($page['start_pos']) && isset($page['end_pos'])) {
                    flog(LEVEL_DEBUG, sprintf(
                        "Page %d boundaries in chapter %d: [%d, %d]",
                        $pageNumber,
                        $chapterNumber,
                        $page['start_pos'],
                        $page['end_pos']
                    ), 'annotation_match');

                    return [
                        'start_pos' => $page['start_pos'],
                        'end_pos' => $page['end_pos'],
                        'pattern' => $page['pattern'] ?? 'unknown',
                        'anchor_id' => $page['anchor_id'] ?? null
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Match annotation text and validate it's on the correct page (Feature 054 - Simplified)
     *
     * SIMPLIFIED APPROACH:
     * 1. Search all chapters for the text (normal search)
     * 2. If found, validate the page number is in that chapter's page array
     * 3. This avoids complex page offset calculations between EPUB editions
     *
     * @param string $searchText The annotation text to search for
     * @param int $pageNumber The page number from annotation source (e.g., Google Play Books)
     * @return array|null Match result if found AND page is valid for that chapter, null otherwise
     */
    private function matchAnnotationInPage(string $searchText, int $pageNumber): ?array {
        // Search for text across all chapters (normal search)
        $match = $this->findTextMatch($searchText);

        if ($match === null) {
            flog(LEVEL_DEBUG, sprintf(
                "No match found for text (page %d hint)",
                $pageNumber
            ), 'annotation_match');
            return null;
        }

        // Match found! Now validate: is page $pageNumber in this chapter's page array?
        $chapterNum = $match['chapter_number'];

        if ($this->isPageInChapter($pageNumber, $chapterNum)) {
            flog(LEVEL_INFO, sprintf(
                "Match found in chapter %d AND validated: page %d exists in this chapter",
                $chapterNum,
                $pageNumber
            ), 'annotation_match');

            $match['page_validated'] = true;
            $match['page_number'] = $pageNumber;
            return $match;
        } else {
            flog(LEVEL_WARNING, sprintf(
                "Match found in chapter %d but page %d NOT in this chapter's pages - likely wrong match",
                $chapterNum,
                $pageNumber
            ), 'annotation_match');
            return null; // Reject - page number doesn't match chapter
        }
    }

    /**
     * Check if a page number exists in a chapter's page_ranges (Feature 054 - Simplified)
     *
     * @param int $pageNumber The page number to check
     * @param int $chapterNumber The chapter to check in
     * @return bool True if page exists in this chapter
     */
    private function isPageInChapter(int $pageNumber, int $chapterNumber): bool {
        $stmt = $this->pdo->prepare("
            SELECT page_ranges
            FROM book_content
            WHERE book_id = ?
            AND chapter_number = ?
            AND content_type = 'chapter'
            AND page_ranges IS NOT NULL
        ");

        $stmt->execute([$this->bookId, $chapterNumber]);
        $pageRangesJson = $stmt->fetchColumn();

        if (!$pageRangesJson) {
            // No page data - can't validate
            flog(LEVEL_DEBUG, sprintf(
                "Chapter %d has no page_ranges data",
                $chapterNumber
            ), 'annotation_match');
            return false;
        }

        $pages = json_decode($pageRangesJson, true);

        // page_ranges is now just an array of page numbers: [67, 68, 69, ...]
        if (is_array($pages) && in_array($pageNumber, $pages, true)) {
            return true;
        }

        flog(LEVEL_DEBUG, sprintf(
            "Page %d not found in chapter %d (has pages: %s)",
            $pageNumber,
            $chapterNumber,
            implode(', ', array_slice($pages, 0, 5)) . '...'
        ), 'annotation_match');

        return false;
    }

    /**
     * Search for annotation text within page context boundaries (Feature 054 - Context-Based)
     *
     * This method searches for text between start_context and end_context markers,
     * solving the page numbering offset problem between different EPUB editions.
     *
     * @param string $searchText The annotation text to find
     * @param int $chapterNum The chapter number to search in
     * @param array $pageContext Context boundaries ['start_context' => string, 'end_context' => string]
     * @return array|null Match result or null if not found
     */
    private function searchInPageContext(string $searchText, int $chapterNum, array $pageContext): ?array {
        // Load chapter HTML content
        $stmt = $this->pdo->prepare("
            SELECT html_content_path
            FROM book_content
            WHERE book_id = ?
            AND chapter_number = ?
            AND content_type = 'chapter'
        ");
        $stmt->execute([$this->bookId, $chapterNum]);
        $htmlPath = $stmt->fetchColumn();

        if (!$htmlPath) {
            return null;
        }

        $fullPath = BOOKS_BASE_DIR . '/' . $htmlPath;
        if (!file_exists($fullPath)) {
            return null;
        }

        $htmlContent = file_get_contents($fullPath);
        $textContent = strip_tags($htmlContent);

        // Find start and end context positions
        $startContext = $pageContext['start_context'];
        $endContext = $pageContext['end_context'];

        $startPos = strpos($textContent, $startContext);
        $endPos = strpos($textContent, $endContext);

        if ($startPos === false || $endPos === false) {
            flog(LEVEL_DEBUG, "Could not find context boundaries in chapter content", 'annotation_match');
            return null;
        }

        // Extract text between contexts
        $contextStart = $startPos;
        $contextEnd = $endPos + strlen($endContext);
        $pageText = substr($textContent, $contextStart, $contextEnd - $contextStart);

        // Search for annotation text within this page text
        $searchNormalized = $this->normalizeText($searchText);
        $pageNormalized = $this->normalizeText($pageText);

        $matchPos = strpos($pageNormalized, $searchNormalized);

        if ($matchPos !== false) {
            // Calculate absolute positions in full chapter text
            $absoluteStart = $contextStart + $matchPos;
            $absoluteEnd = $absoluteStart + strlen($searchNormalized);

            flog(LEVEL_DEBUG, sprintf(
                "Context match: found '%s' at [%d, %d] within page boundaries",
                substr($searchText, 0, 50),
                $absoluteStart,
                $absoluteEnd
            ), 'annotation_match');

            return [
                'chapter_number' => $chapterNum,
                'character_start' => $absoluteStart,
                'character_end' => $absoluteEnd,
                'normalized_text' => substr($textContent, $absoluteStart, $absoluteEnd - $absoluteStart),
                'confidence' => 1.0
            ];
        }

        return null;
    }

    /**
     * Find batch text matches with page-based optimization (Feature 054)
     *
     * This is the new page-aware orchestration method that uses page numbers
     * to dramatically reduce search scope and improve accuracy.
     *
     * Flow:
     * 1. For annotations with page numbers: use page-based matching (fast & accurate)
     * 2. For annotations without pages: fallback to existing full-chapter search
     * 3. Unmatched annotations go through spell-check passes
     *
     * @param array $annotations Annotations with 'highlighted_text' and optional 'page_ref'
     * @param AnnotationParserInterface|null $parser Optional parser for section filtering
     * @param string|null $originalContent Original content for section parsing
     * @param bool $disableSectionFiltering Disable section-aware filtering
     * @return array Results indexed by annotation ID
     */
    public function findBatchTextMatchesWithPages(
        array $annotations,
        ?AnnotationParserInterface $parser = null,
        ?string $originalContent = null,
        bool $disableSectionFiltering = false
    ): array {
        $results = [];
        $pageBasedMatches = 0;
        $fallbackMatches = 0;

        // Initialize results
        foreach ($annotations as $index => $annotation) {
            $id = $annotation['id'] ?? $index;
            $results[$id] = null;
        }

        flog(LEVEL_INFO, sprintf(
            "Starting page-based batch matching for %d annotations",
            count($annotations)
        ), 'annotation_match');

        // Separate annotations with and without page numbers
        $annotationsWithPages = [];
        $annotationsWithoutPages = [];

        foreach ($annotations as $index => $annotation) {
            $id = $annotation['id'] ?? $index;
            $pageRef = $annotation['page_ref'] ?? null;

            if ($pageRef !== null && is_numeric($pageRef) && $pageRef > 0) {
                $annotationsWithPages[$id] = $annotation;
            } else {
                $annotationsWithoutPages[$id] = $annotation;
            }
        }

        echo sprintf(
            "Page-based matching: %d with pages, %d without pages\n",
            count($annotationsWithPages),
            count($annotationsWithoutPages)
        );

        // PHASE 1: Batch matching + page validation for annotations with page numbers
        // Strategy: Use fast batch matching, then validate page numbers to disambiguate duplicates
        if (!empty($annotationsWithPages)) {
            echo "Phase 1: Batch matching with page validation for " . count($annotationsWithPages) . " annotations...\n";

            // Step 1: Use existing fast batch matching (searches all chapters normally)
            $batchResults = $this->findBatchTextMatches(
                array_values($annotationsWithPages),
                $parser,
                $originalContent,
                $disableSectionFiltering
            );

            // Step 2: Validate each match - check if page number exists in matched chapter
            foreach ($annotationsWithPages as $id => $annotation) {
                $pageNumber = (int)$annotation['page_ref'];

                // Look up this annotation's match result by ID
                $match = $batchResults[$id] ?? null;

                if ($match !== null) {
                    // Found a match! Now validate: is page $pageNumber in this chapter?
                    $chapterNum = $match['chapter_number'];

                    if ($this->isPageInChapter($pageNumber, $chapterNum)) {
                        // Page validated! Accept this match
                        $match['page_validated'] = true;
                        $match['page_number'] = $pageNumber;
                        $results[$id] = $match;
                        $pageBasedMatches++;

                        flog(LEVEL_DEBUG, sprintf(
                            "Annotation ID=%s matched in chapter %d AND page %d validated",
                            $id,
                            $chapterNum,
                            $pageNumber
                        ), 'annotation_match');
                    } else {
                        // Page validation failed - reject this match (likely duplicate/wrong chapter)
                        flog(LEVEL_WARNING, sprintf(
                            "Annotation ID=%s: Match found in chapter %d but page %d NOT in that chapter - rejecting (likely wrong match)",
                            $id,
                            $chapterNum,
                            $pageNumber
                        ), 'annotation_match');
                        // Leave $results[$id] as null to trigger Phase 2 fallback
                    }
                } else {
                    // No match found at all
                    flog(LEVEL_DEBUG, sprintf(
                        "Annotation ID=%s: No match found for text with page %d hint",
                        $id,
                        $pageNumber
                    ), 'annotation_match');
                }
            }

            echo sprintf(
                "Phase 1 complete: %d/%d matches validated using page numbers\n",
                $pageBasedMatches,
                count($annotationsWithPages)
            );

            flog(LEVEL_INFO, sprintf(
                "Page-based validation: %d/%d matches passed validation",
                $pageBasedMatches,
                count($annotationsWithPages)
            ), 'annotation_match');
        }

        // Collect unmatched annotations from Phase 1
        $unmatchedFromPhase1 = [];
        foreach ($annotationsWithPages as $id => $annotation) {
            if ($results[$id] === null) {
                $unmatchedFromPhase1[$id] = $annotation;
            }
        }

        // PHASE 2: Fallback to full-chapter search for annotations without pages
        // or that failed page-based matching
        $fallbackAnnotations = array_merge($annotationsWithoutPages, $unmatchedFromPhase1);

        if (!empty($fallbackAnnotations)) {
            echo sprintf(
                "Phase 2: Full-chapter matching for %d annotations (%d without pages + %d unmatched from phase 1)...\n",
                count($fallbackAnnotations),
                count($annotationsWithoutPages),
                count($unmatchedFromPhase1)
            );

            // Use existing findBatchTextMatches for fallback
            $fallbackResults = $this->findBatchTextMatches(
                array_values($fallbackAnnotations),
                $parser,
                $originalContent,
                $disableSectionFiltering
            );

            // Merge fallback results
            foreach ($fallbackResults as $id => $result) {
                if ($result !== null && $results[$id] === null) {
                    $results[$id] = $result;
                    $fallbackMatches++;
                }
            }

            echo sprintf(
                "Phase 2 complete: %d matches using full-chapter search\n",
                $fallbackMatches
            );
        }

        // Summary
        $totalMatches = $pageBasedMatches + $fallbackMatches;
        $successRate = count($annotations) > 0
            ? round(($totalMatches / count($annotations)) * 100, 1)
            : 0;

        echo sprintf(
            "\n=== Page-Based Matching Summary ===\n" .
            "Total annotations: %d\n" .
            "Page-based matches: %d (%.1f%%)\n" .
            "Fallback matches: %d (%.1f%%)\n" .
            "Total matched: %d (%.1f%%)\n" .
            "Unmatched: %d\n",
            count($annotations),
            $pageBasedMatches,
            count($annotationsWithPages) > 0 ? ($pageBasedMatches / count($annotationsWithPages)) * 100 : 0,
            $fallbackMatches,
            count($fallbackAnnotations) > 0 ? ($fallbackMatches / count($fallbackAnnotations)) * 100 : 0,
            $totalMatches,
            $successRate,
            count($annotations) - $totalMatches
        );

        flog(LEVEL_INFO, sprintf(
            "Page-based matching complete: %d/%d matched (%.1f%% success) - %d via pages, %d via fallback",
            $totalMatches,
            count($annotations),
            $successRate,
            $pageBasedMatches,
            $fallbackMatches
        ), 'annotation_match');

        return $results;
    }

    /**
     * Load HTML content from file path
     * 
     * @param string|null $htmlPath Path to HTML file
     * @return string|null HTML content or null if not found
     */
    private function loadHtmlContent(?string $htmlPath): ?string {
        if (empty($htmlPath)) {
            return null;
        }

        // Performance optimization: Check cache first to avoid repeated file I/O
        $cacheKey = md5($htmlPath);
        if (isset($this->chapterContentCache[$cacheKey])) {
            return $this->chapterContentCache[$cacheKey];
        }

        $basePath = "/var/www/html/books/";
        $content = null;

        // Try the path as-is first
        if (file_exists($htmlPath)) {
            $content = file_get_contents($htmlPath);
        } else {
            // Try with the correct base path for books
            $fullPath = $basePath . ltrim($htmlPath, '/');
            if (file_exists($fullPath)) {
                $content = file_get_contents($fullPath);
            }
        }

        // Cache the result (both successful and null results to avoid repeated failed lookups)
        $this->chapterContentCache[$cacheKey] = $content;

        return $content;
    }

    /**
     * Mega-batch first pass for speed optimization
     * Attempts to quickly find annotations using simple matching across multiple chapters
     *
     * @param array $annotations Array of annotations to search for
     * @return array Results array with found matches, null for unmatched
     */
    private function megaBatchFirstPass(array $annotations): array {
        $results = [];

        // Initialize results
        foreach ($annotations as $index => $annotation) {
            $id = isset($annotation['id']) ? $annotation['id'] : $index;
            $results[$id] = null;
        }

        try {
            // Get relevant chapters for this book
            $chapterNumbers = $this->getMegaBatchChapters();

            if (empty($chapterNumbers)) {
                return $results;
            }

            // Load chapter content efficiently
            $chapterContents = $this->bulkLoadChapterContent($chapterNumbers);

            if (empty($chapterContents)) {
                return $results;
            }

            // Create mega batch structure for Node.js
            $megaBatch = [];
            $tempFiles = []; // Track temp files for cleanup

            foreach ($chapterContents as $chapterNum => $htmlContent) {
                // Write chapter HTML to temp file
                $htmlFile = sys_get_temp_dir() . "/chapter_{$chapterNum}_" . uniqid() . ".html";
                file_put_contents($htmlFile, $htmlContent);
                $tempFiles[] = $htmlFile;

                // Prepare all searches for this chapter
                $chapterSearches = [];
                foreach ($annotations as $index => $annotation) {
                    $id = isset($annotation['id']) ? $annotation['id'] : $index;
                    $text = $annotation['highlighted_text'] ?? '';
                    $normalized = $this->normalizeText($text);

                    $chapterSearches[] = [
                        'id' => $id,
                        'text' => $normalized,
                        'original' => $text
                    ];
                }

                $megaBatch[] = [
                    'chapter_num' => $chapterNum,
                    'html_file' => $htmlFile,
                    'searches' => $chapterSearches
                ];
            }

            // Create batch JSON file
            $batchFile = sys_get_temp_dir() . "/mega_batch_" . uniqid() . ".json";

            // Encode with error checking and memory limit increase
            ini_set('memory_limit', '512M'); // Increase memory for large JSON encoding

            // Sanitize data for JSON encoding - ensure valid UTF-8
            foreach ($megaBatch as &$chapter) {
                foreach ($chapter['searches'] as &$search) {
                    $search['text'] = mb_convert_encoding($search['text'], 'UTF-8', 'UTF-8');
                    $search['original'] = mb_convert_encoding($search['original'], 'UTF-8', 'UTF-8');
                }
            }
            unset($chapter, $search);

            $jsonEncoded = json_encode($megaBatch, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

            if ($jsonEncoded === false) {
                $jsonError = json_last_error_msg();
                flog(LEVEL_ERROR, sprintf(
                    "Mega-batch JSON encoding failed: %s | Chapters: %d | Annotations: %d",
                    $jsonError,
                    count($megaBatch),
                    count($annotations)
                ), 'annotation_match');

                // Cleanup temp files
                foreach ($tempFiles as $tempFile) {
                    if (file_exists($tempFile)) {
                        if (!unlink($tempFile)) {
                            flog(LEVEL_WARNING, "Failed to delete temp file: $tempFile", 'annotation_match');
                        }
                    }
                }

                return $results; // Return empty results
            }

            $bytesWritten = file_put_contents($batchFile, $jsonEncoded);
            if ($bytesWritten === false || $bytesWritten === 0) {
                flog(LEVEL_ERROR, sprintf(
                    "Mega-batch file write failed: %s | JSON size: %d bytes",
                    $batchFile,
                    strlen($jsonEncoded)
                ), 'annotation_match');

                // Cleanup temp files
                foreach ($tempFiles as $tempFile) {
                    if (file_exists($tempFile)) {
                        if (!unlink($tempFile)) {
                            flog(LEVEL_WARNING, "Failed to delete temp file: $tempFile", 'annotation_match');
                        }
                    }
                }

                return $results;
            }

            $tempFiles[] = $batchFile;

            // Debug logging for mega-batch
            flog(LEVEL_DEBUG, sprintf(
                "Mega-batch: batch file=%s (%d bytes, %d chapters, %d total annotations)",
                basename($batchFile),
                $bytesWritten,
                count($megaBatch),
                count($annotations)
            ), 'annotation_match');

            // Single Node.js call for everything using unified script (capture stderr)
            $command = "cd /var/www/html && node scripts/calculate-text-positions.js " .
                       escapeshellarg($batchFile) . " 2>&1";

            $output = shell_exec($command);

            if ($output !== null && !empty($output)) {
                $batchResults = json_decode(trim($output), true);

                if ($batchResults === null) {
                    flog(LEVEL_WARNING, sprintf(
                        "Mega-batch failed: invalid JSON response | Batch file: %s | Output (first 500 chars): %s",
                        basename($batchFile),
                        substr(trim($output), 0, 500)
                    ), 'annotation_match');
                }

                if ($batchResults !== null && isset($batchResults['success']) && $batchResults['success']) {
                    // Process mega-batch results
                    foreach ($batchResults['results'] as $chapterResult) {
                        $chapterNum = $chapterResult['chapter_num'];
                        foreach ($chapterResult['matches'] as $match) {
                            $id = $match['id'];
                            if (isset($match['startPos']) && isset($match['endPos'])) {
                                $results[$id] = [
                                    'chapter_number' => $chapterNum,
                                    'character_start' => $match['startPos'],
                                    'character_end' => $match['endPos'],
                                    'normalized_text' => $match['foundText'] ?? '',
                                    'confidence' => 1.0  // High confidence for exact matches
                                ];
                            }
                        }
                    }
                } elseif ($batchResults !== null) {
                    // Log failure details
                    $errorMsg = $batchResults['error'] ?? 'Unknown error';
                    $details = $batchResults['details'] ?? '';
                    flog(LEVEL_WARNING, sprintf(
                        "Mega-batch failed: %s | Details: %s | Response: %s",
                        $errorMsg,
                        $details,
                        substr(json_encode($batchResults), 0, 500)
                    ), 'annotation_match');
                }
            } else {
                flog(LEVEL_WARNING, "Mega-batch: Node.js returned no output", 'annotation_match');
            }

            // Cleanup temp files
            foreach ($tempFiles as $tempFile) {
                if (file_exists($tempFile)) {
                    if (!unlink($tempFile)) {
                        flog(LEVEL_WARNING, "Failed to delete temp file: $tempFile", 'annotation_match');
                    }
                }
            }

        } catch (Exception $e) {
            flog(LEVEL_WARNING, "Mega-batch first pass failed: " . $e->getMessage(), 'annotation_match');
        }

        return $results;
    }

    /**
     * Get chapter numbers for mega-batch processing
     * Enhanced to cover more chapters for better annotation coverage
     */
    private function getMegaBatchChapters(): array {
        // Get ALL chapters for maximum coverage
        // Speed is still maintained through mega-batch processing
        $stmt = $this->pdo->prepare("
            SELECT chapter_number
            FROM book_content
            WHERE book_id = ?
            ORDER BY chapter_number
        ");
        $stmt->execute([$this->bookId]);

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Bulk load chapter content for mega-batch processing
     */
    private function bulkLoadChapterContent(array $chapterNumbers): array {
        if (empty($chapterNumbers)) {
            return [];
        }

        $placeholders = str_repeat('?,', count($chapterNumbers) - 1) . '?';
        $params = array_merge([$this->bookId], $chapterNumbers);

        $stmt = $this->pdo->prepare("
            SELECT chapter_number, html_content_path
            FROM book_content
            WHERE book_id = ? AND chapter_number IN ($placeholders)
            ORDER BY chapter_number
        ");

        $stmt->execute($params);
        $contents = [];

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $htmlContent = $this->loadHtmlContent($row['html_content_path']);
            if ($htmlContent) {
                $contents[$row['chapter_number']] = $htmlContent;
            }
        }

        return $contents;
    }

    /**
     * Get a chunk of chapters from database
     * 
     * @param int $offset Starting offset
     * @param int $limit Number of chapters to fetch
     * @return array Array of chapter data
     */
    private function getChapterChunk(int $offset, int $limit): array {
        $stmt = $this->pdo->prepare("
            SELECT chapter_number, chapter_title, html_content_path 
            FROM book_content 
            WHERE book_id = ? 
            ORDER BY chapter_number 
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([$this->bookId, $limit, $offset]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * Search in a specific preferred chapter and subsequent chapters
     * 
     * @param string $searchText Normalized search text
     * @param string $preferredChapter Preferred chapter identifier (name or number)
     * @return array|null Match result or null if no match
     */
    private function searchInPreferredChapter(string $searchText, string $preferredChapter): ?array {
        $startChapterNumber = null;
        
        // Try numeric chapter lookup first
        if (is_numeric($preferredChapter)) {
            $stmt = $this->pdo->prepare("
                SELECT chapter_number, content_text 
                FROM book_content 
                WHERE book_id = ? AND chapter_number = ?
            ");
            $stmt->execute([$this->bookId, intval($preferredChapter)]);
            $chapter = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($chapter) {
                flog(LEVEL_DEBUG, "Found chapter by number: {$preferredChapter}", 'api');
                $startChapterNumber = $chapter['chapter_number'];
            }
        }
        
        // Try exact chapter title matching first
        if (!$startChapterNumber) {
            $stmt = $this->pdo->prepare("
                SELECT chapter_number, chapter_title, content_text 
                FROM book_content 
                WHERE book_id = ? AND chapter_title = ?
            ");
            $stmt->execute([$this->bookId, $preferredChapter]);
            $chapter = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($chapter) {
                flog(LEVEL_DEBUG, "Found chapter by exact title match: {$preferredChapter}", 'api');
                $startChapterNumber = $chapter['chapter_number'];
            }
        }
        
        // Fallback: Try fuzzy matching on chapter title only (not content)
        if (!$startChapterNumber) {
            $normalizedPreferred = $this->normalizeText($preferredChapter);
            $stmt = $this->pdo->prepare("
                SELECT chapter_number, chapter_title, content_text 
                FROM book_content 
                WHERE book_id = ?
                ORDER BY chapter_number
            ");
            $stmt->execute([$this->bookId]);
            
            while ($chapter = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $normalizedTitle = $this->normalizeText($chapter['chapter_title'] ?? '');
                
                // Only match on title, not content
                if (!empty($normalizedTitle) && mb_strpos($normalizedTitle, $normalizedPreferred, 0, 'UTF-8') !== false) {
                    flog(LEVEL_DEBUG, "Found chapter by fuzzy title match: '{$chapter['chapter_title']}' matches '{$preferredChapter}'", 'api');
                    $startChapterNumber = $chapter['chapter_number'];
                    break;
                }
            }
        }
        
        if (!$startChapterNumber) {
            flog(LEVEL_WARNING, "Could not find chapter matching: {$preferredChapter}", 'api');
            return null;
        }
        
        // Now search from the preferred chapter onwards
        flog(LEVEL_DEBUG, "Searching from chapter {$startChapterNumber} onwards", 'api');
        return $this->searchFromChapterOnwards($searchText, $startChapterNumber);
    }
    
    /**
     * Search from a starting chapter onwards until a match is found
     * 
     * @param string $searchText Normalized search text
     * @param int $startChapterNumber Chapter number to start from
     * @return array|null Match result or null if no match
     */
    private function searchFromChapterOnwards(string $searchText, int $startChapterNumber): ?array {
        // Get all chapters from start chapter onwards
        $stmt = $this->pdo->prepare("
            SELECT chapter_number, chapter_title, html_content_path 
            FROM book_content 
            WHERE book_id = ? AND chapter_number >= ?
            ORDER BY chapter_number
        ");
        $stmt->execute([$this->bookId, $startChapterNumber]);
        
        $chaptersProcessed = 0;
        $bestMatch = null;
        $bestConfidence = 0;
        
        while ($chapter = $stmt->fetch(PDO::FETCH_ASSOC)) {
            // searchInChapter now loads HTML content internally
            $match = $this->searchInChapter($searchText, $chapter['chapter_number'], '');
            
            if ($match && $match['confidence'] > $bestConfidence) {
                $bestMatch = $match;
                $bestConfidence = $match['confidence'];
                
                flog(LEVEL_DEBUG, "Better match found in chapter {$chapter['chapter_number']}: confidence {$bestConfidence}", 'api');
                
                // Early exit for excellent matches
                if ($bestConfidence >= 0.98) {
                    flog(LEVEL_DEBUG, "Excellent match found, stopping search early", 'api');
                    return $bestMatch;
                }
            }
            $chaptersProcessed++;
        }
        
        if ($bestMatch) {
            flog(LEVEL_DEBUG, "Search from chapter {$startChapterNumber} onwards completed. Processed {$chaptersProcessed} chapters. Best confidence: {$bestConfidence}", 'api');
        } else {
            flog(LEVEL_DEBUG, "No match found searching from chapter {$startChapterNumber} onwards. Processed {$chaptersProcessed} chapters", 'api');
        }
        
        return $bestMatch;
    }
    
    /**
     * Try fuzzy matching for long texts that may have minor differences
     * 
     * @param string $searchText Original search text
     * @param string $compressedContent Compressed book content  
     * @param string $normalizedText Normalized book text
     * @param int $chapterNum Chapter number
     * @return array|null Match result or null
     */
    private function tryFuzzyMatch(string $searchText, string $compressedContent, string $normalizedText, int $chapterNum): ?array {
        $normalizedSearch = $this->normalizeText($searchText);
        $compressedSearch = $this->removeAllWhitespace($normalizedSearch);
        
        
        // For very long texts, try matching progressively smaller portions
        $searchLength = mb_strlen($compressedSearch, 'UTF-8');
        $minMatchLength = max(200, (int)($searchLength * 0.7)); // At least 70% or 200 chars
        
        // Optimize: Use dynamic decrement based on search length
        $decrement = max(25, (int)($searchLength * 0.05)); // 5% of search length, minimum 25
        for ($length = $searchLength; $length >= $minMatchLength; $length -= $decrement) {
            $searchSubstring = mb_substr($compressedSearch, 0, $length, 'UTF-8');
            $pos = mb_strpos($compressedContent, $searchSubstring, 0, 'UTF-8');
            
            if ($pos !== false) {
                // Found a match! Now try to extend it as much as possible
                $bestEndPos = $pos + $length;
                $remainingSearch = mb_substr($compressedSearch, $length, null, 'UTF-8');
                $remainingContent = mb_substr($compressedContent, $bestEndPos, 300, 'UTF-8'); // Look ahead 300 chars
                
                // Try to match more of the remaining text
                $additionalMatch = $this->findBestOverlap($remainingSearch, $remainingContent);
                if ($additionalMatch > 0) {
                    $bestEndPos += $additionalMatch;
                }
                
                // Convert back to original positions
                $originalStart = $this->findOriginalPosition($pos, $normalizedText);
                $originalEnd = $this->findOriginalPosition($bestEndPos, $normalizedText);

                if ($originalStart !== false && $originalEnd !== false) {
                    $matchedText = mb_substr($normalizedText, $originalStart, $originalEnd - $originalStart, 'UTF-8');
                    $confidence = ($bestEndPos - $pos) / $searchLength; // Confidence based on how much matched
                    
                    return [
                        'chapter_number' => $chapterNum,
                        'character_start' => $originalStart,
                        'character_end' => $originalEnd,
                        'confidence' => min(0.95, $confidence), // Cap at 0.95 since it's fuzzy
                        'normalized_text' => $matchedText
                    ];
                }
            }
        }
        
        return null;
    }
    
    /**
     * Find the best overlap between search text and content
     * 
     * @param string $searchText Remaining search text
     * @param string $content Content to search in
     * @return int Number of additional characters matched
     */
    private function findBestOverlap(string $searchText, string $content): int {
        $searchLen = mb_strlen($searchText, 'UTF-8');
        $contentLen = mb_strlen($content, 'UTF-8');
        
        // Optimize: Use larger decrements for long texts
        $maxLen = min($searchLen, $contentLen);
        $step = $maxLen > 100 ? max(5, (int)($maxLen * 0.05)) : 1; // 5% steps for long texts
        for ($i = $maxLen; $i >= 10; $i -= $step) {
            $searchPrefix = mb_substr($searchText, 0, $i, 'UTF-8');
            if (mb_strpos($content, $searchPrefix, 0, 'UTF-8') === 0) {
                return $i;
            }
        }
        
        return 0;
    }

    /**
     * Fifth pass: Whole-book whitespace-agnostic matching for unique longer annotations
     * Searches across ALL chapters without section restrictions for annotations likely to be unique
     *
     * @param array $unmatchedAnnotations Array of annotations that still need matching
     * @return array Array of results with found matches
     */
    private function runFifthPassWhitespaceAgnosticMatching(array $unmatchedAnnotations, ?array $chapterMap = null): array {
        $results = [];

        // Initialize all annotations as not found
        foreach ($unmatchedAnnotations as $index => $annotation) {
            // CRITICAL: Use the preserved original ID, not the local array index
            $id = isset($annotation['id']) ? $annotation['id'] : $index;
            $results[$id] = null;

            // Special tracking for target annotation
            if (strpos($annotation['highlighted_text'], 'On closer look') !== false) {
                echo "*** TRACKING TARGET ANNOTATION ID:$id: Entering 5th pass processing (INIT LOOP: index=$index, calculated_id=$id)\n";
                flog(LEVEL_INFO, "*** TARGET ANNOTATION ID:$id: Entering 5th pass processing (INIT LOOP: index=$index, calculated_id=$id)", 'api');
            }
        }

        flog(LEVEL_DEBUG, "Starting whole-book whitespace-agnostic matching for " . count($unmatchedAnnotations) . " annotations", 'api');

        // Get chapters from the book - filtered by FULLTEXT results if available
        if ($chapterMap) {
            // Build list of unique chapters from FULLTEXT filtering
            $targetChapters = [];
            $hasNullChapters = false; // Track if any annotation needs all chapters
            foreach ($chapterMap as $chapters) {
                if ($chapters === null) {
                    // null means search all chapters
                    $hasNullChapters = true;
                } else {
                    foreach ($chapters as $chapterNum) {
                        $targetChapters[$chapterNum] = true;
                    }
                }
            }

            // If any annotation needs all chapters OR no specific chapters found, search all chapters
            if ($hasNullChapters || empty($targetChapters)) {
                $stmt = $this->pdo->prepare("
                    SELECT chapter_number, content_text, html_content_path
                    FROM book_content
                    WHERE book_id = ? AND content_text IS NOT NULL AND content_text != ''
                    ORDER BY chapter_number
                ");
                $stmt->execute([$this->bookId]);
                echo "5th pass: Searching ALL chapters (hasNull=$hasNullChapters, targetCount=" . count($targetChapters) . ")\n";
            } else {
                // Only search specific chapters from FULLTEXT filtering
                $chapterNumbers = array_keys($targetChapters);
                $placeholders = str_repeat('?,', count($chapterNumbers) - 1) . '?';
                $stmt = $this->pdo->prepare("
                    SELECT chapter_number, content_text, html_content_path
                    FROM book_content
                    WHERE book_id = ? AND chapter_number IN ($placeholders)
                    AND content_text IS NOT NULL AND content_text != ''
                    ORDER BY chapter_number
                ");
                $stmt->execute(array_merge([$this->bookId], $chapterNumbers));
                echo "5th pass: FULLTEXT filtering - searching only " . count($chapterNumbers) . " chapters (" . implode(',', $chapterNumbers) . ")\n";
            }
        } else {
            // No chapter map provided, search all chapters (fallback)
            $stmt = $this->pdo->prepare("
                SELECT chapter_number, content_text, html_content_path
                FROM book_content
                WHERE book_id = ? AND content_text IS NOT NULL AND content_text != ''
                ORDER BY chapter_number
            ");
            $stmt->execute([$this->bookId]);
            echo "5th pass: No chapter map provided - searching all chapters\n";
        }

        $chapters = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // OPTIMIZATION: Pre-load all HTML content once
        $chapterHtmlCache = [];
        foreach ($chapters as $chapter) {
            $htmlContent = $this->loadHtmlContent($chapter['html_content_path']);
            if ($htmlContent !== null && !empty($htmlContent)) {
                $chapterHtmlCache[$chapter['chapter_number']] = $htmlContent;
            }
        }
        echo "5th pass: Pre-loaded HTML for " . count($chapterHtmlCache) . " chapters (FULLTEXT filtered)\n";

        $totalFound = 0;
        $processedCount = 0;

        // OPTIMIZATION: Batch process all annotations per chapter instead of chapter per annotation
        // This reduces Node.js calls from (annotations × chapters) to just (chapters)
        echo "5th pass: Using optimized batch processing for " . count($unmatchedAnnotations) . " annotations\n";

        // Build search texts for all unmatched annotations
        $remainingSearches = [];
        foreach ($unmatchedAnnotations as $index => $annotation) {
            $id = isset($annotation['id']) ? $annotation['id'] : $index;
            if ($results[$id] === null) {
                $remainingSearches[] = [
                    'id' => $id,
                    'text' => $annotation['highlighted_text'],
                    'annotation' => $annotation
                ];
            }
        }

        // Process each chapter once with all remaining annotations
        foreach ($chapterHtmlCache as $chapterNum => $htmlContent) {
            // Skip if all annotations found
            if (empty($remainingSearches)) {
                echo "5th pass: All annotations found, stopping early at chapter {$chapterNum}\n";
                break;
            }

            // Batch process all remaining annotations for this chapter
            $searchTexts = array_map(function($s) { return ['id' => $s['id'], 'text' => $s['text']]; }, $remainingSearches);
            $nodeJsResults = $this->processWithNodeJs($htmlContent, $searchTexts);

            if ($nodeJsResults && !empty($nodeJsResults)) {
                foreach ($nodeJsResults as $nodeResult) {
                    $annotationId = $nodeResult['id'];

                    // Find the original annotation data
                    $originalAnnotation = null;
                    foreach ($remainingSearches as $key => $search) {
                        if ($search['id'] == $annotationId) {
                            $originalAnnotation = $search;
                            break;
                        }
                    }

                    if ($originalAnnotation && $nodeResult['success']) {
                        $results[$annotationId] = [
                            'chapter_number' => $chapterNum,
                            'character_start' => $nodeResult['startPos'],
                            'character_end' => $nodeResult['endPos'],
                            'confidence' => $nodeResult['confidence'] ?? 0.90,
                            'normalized_text' => $nodeResult['matchedText']
                        ];

                        echo "  ✓ 5th pass match for annotation {$annotationId} in chapter {$chapterNum}: " . substr($originalAnnotation['text'], 0, 50) . "...\n";
                        flog(LEVEL_INFO, "Whole-book batch match found for annotation {$annotationId} in chapter {$chapterNum}", 'api');
                        $totalFound++;

                        // Remove from remaining searches
                        $remainingSearches = array_filter($remainingSearches, function($s) use ($annotationId) {
                            return $s['id'] != $annotationId;
                        });
                        $remainingSearches = array_values($remainingSearches); // Re-index
                    }
                }
            }

            // Progress update every 10 chapters
            if ($chapterNum % 10 == 0) {
                echo "5th pass progress: Processed chapter {$chapterNum}, found {$totalFound} matches, " . count($remainingSearches) . " remaining\n";
            }
        }

        flog(LEVEL_DEBUG, "Whole-book whitespace-agnostic matching completed: found {$totalFound} matches across " . count($chapterHtmlCache) . " chapters", 'api');
        echo "5th pass completed: {$totalFound} matches found across " . count($chapterHtmlCache) . " chapters\n";
        return $results;
    }

    /**
     * Generate dash variants for whitespace-agnostic matching
     * Pre-computes all possible dash and spacing variations
     *
     * @param string $compressedText The compressed text without whitespace
     * @return array Array of compressed text variants
     */
    private function generateDashVariants(string $compressedText): array {
        $variants = [$compressedText];

        // Double to single dash variant
        if (mb_strpos($compressedText, '--', 0, 'UTF-8') !== false) {
            $variants[] = str_replace('--', '-', $compressedText);
        }

        // Single to double dash variant
        if (mb_strpos($compressedText, '-', 0, 'UTF-8') !== false && mb_strpos($compressedText, '--', 0, 'UTF-8') === false) {
            $variants[] = str_replace('-', '--', $compressedText);
        }

        return array_unique($variants);
    }
}
