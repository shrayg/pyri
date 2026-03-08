#!/usr/bin/env node

// Dependency check with helpful error messages
let JSDOM;
try {
    const jsdom = require('jsdom');
    JSDOM = jsdom.JSDOM;
} catch (error) {
    console.log(JSON.stringify({
        success: false,
        error: "JSDOM dependency missing. Please run 'npm install' to install required dependencies.",
        details: "The jsdom package is required for HTML parsing in the annotation text matching system.",
        installCommand: "npm install jsdom"
    }));
    process.exit(1);
}

/**
 * Character position calculator using TreeWalker identical to NotesManager.js frontend
 * This ensures identical text positioning between frontend and backend for highlight matching
 *
 * Mega-batch character position calculator - processes multiple chapters at once
 * Used as first pass for speed, with fallback to original algorithm for accuracy
 */

/**
 * Get text content by character positions - exact copy of NotesManager.getTextContentByPosition
 */
function getTextContentByPosition(containerNode, startPos, endPos, document) {
    const walker = document.createTreeWalker(
        containerNode,
        document.defaultView.NodeFilter.SHOW_TEXT,
        null,
        false
    );

    let currentPos = 0;
    let result = '';
    let node;

    while (node = walker.nextNode()) {
        const nodeLength = node.textContent.length;
        const nodeStart = currentPos;
        const nodeEnd = currentPos + nodeLength;

        // If this node intersects with our target range
        if (nodeStart < endPos && nodeEnd > startPos) {
            const textStart = Math.max(0, startPos - nodeStart);
            const textEnd = Math.min(nodeLength, endPos - nodeStart);
            result += node.textContent.substring(textStart, textEnd);
        }

        currentPos += nodeLength;

        // If we've passed the end position, we're done
        if (currentPos >= endPos) {
            break;
        }
    }

    return result;
}

/**
 * Create range from character positions - exact copy of NotesManager.createRangeFromCharacterPositions
 */
function createRangeFromCharacterPositions(containerNode, startPos, endPos, document) {
    const walker = document.createTreeWalker(
        containerNode,
        document.defaultView.NodeFilter.SHOW_TEXT,
        null,
        false
    );

    let currentPos = 0;
    let startNode = null, endNode = null;
    let startOffset = 0, endOffset = 0;

    let node;
    while (node = walker.nextNode()) {
        const nodeLength = node.textContent.length;

        // Find start position
        if (!startNode && currentPos + nodeLength > startPos) {
            startNode = node;
            startOffset = startPos - currentPos;
        }

        // Find end position
        if (!endNode && currentPos + nodeLength >= endPos) {
            endNode = node;
            endOffset = endPos - currentPos;
            break;
        }

        currentPos += nodeLength;
    }

    if (!startNode || !endNode) {
        return null;
    }

    const range = document.createRange();
    range.setStart(startNode, startOffset);
    range.setEnd(endNode, endOffset);
    return range;
}

/**
 * Get selection character positions - exact copy of NotesManager.getSelectionCharacterPositions
 */
function getSelectionCharacterPositions(range, container, document) {
    const walker = document.createTreeWalker(
        container,
        document.defaultView.NodeFilter.SHOW_TEXT,
        null,
        false
    );

    let currentPosition = 0;
    let startPos = 0;
    let endPos = 0;

    let textNode;
    while (textNode = walker.nextNode()) {
        if (textNode === range.startContainer) {
            startPos = currentPosition + range.startOffset;
        }
        
        if (textNode === range.endContainer) {
            endPos = currentPosition + range.endOffset;
            break;
        }

        currentPosition += textNode.textContent.length;
    }

    return { startPos, endPos };
}

/**
 * Extract full text using TreeWalker with position-aware normalization
 * Returns both normalized text for matching and position mapping for correct positioning
 */
function extractFullTextContent(containerNode, document) {
    const walker = document.createTreeWalker(
        containerNode,
        document.defaultView.NodeFilter.SHOW_TEXT,
        null,
        false
    );

    let originalText = '';
    let node;
    
    // First pass: get original text without any modifications
    while (node = walker.nextNode()) {
        originalText += node.textContent;
    }
    
    // Build position mapping character by character for accurate mapping
    let normalizedText = '';
    const positionMap = []; // Maps each normalized position to original position
    
    let normalizedPos = 0;
    let originalPos = 0;
    
    while (originalPos < originalText.length) {
        const char = originalText[originalPos];
        
        if (char === '\n') {
            // Replace newlines with space, but collapse multiple newlines to single space
            let newlineCount = 0;
            while (originalPos < originalText.length && originalText[originalPos] === '\n') {
                originalPos++;
                newlineCount++;
            }
            // Only add one space for any sequence of newlines
            normalizedText += ' ';
            positionMap[normalizedPos] = originalPos - newlineCount; // Points to start of newline sequence
            normalizedPos++;
        } else if (char === ' ' || char === '\t') {
            // Handle spaces and tabs - collapse multiple whitespace to single space
            let whitespaceCount = 0;
            let startPos = originalPos;
            while (originalPos < originalText.length && /\s/.test(originalText[originalPos])) {
                originalPos++;
                whitespaceCount++;
            }
            // Only add one space for any sequence of whitespace
            normalizedText += ' ';
            positionMap[normalizedPos] = startPos; // Points to start of whitespace sequence
            normalizedPos++;
        } else {
            // Regular character - no modification needed
            normalizedText += char;
            positionMap[normalizedPos] = originalPos;
            normalizedPos++;
            originalPos++;
        }
    }
    
    // Trim and adjust position map
    const finalText = normalizedText.trim();
    const trimStart = normalizedText.length - normalizedText.trimStart().length;
    const trimEnd = normalizedText.length - normalizedText.trimEnd().length;
    
    // Adjust position map for trimming
    const adjustedPositionMap = [];
    for (let i = trimStart; i < normalizedText.length - trimEnd; i++) {
        adjustedPositionMap[i - trimStart] = positionMap[i];
    }
    
    // Store position map for later use
    extractFullTextContent._lastPositionMap = adjustedPositionMap;
    extractFullTextContent._lastOriginalText = originalText;
    
    return finalText;
}

/**
 * Map normalized text position back to original text position
 * @param {number} normalizedPos - Position in normalized text
 * @param {Array} positionMap - Array mapping each normalized position to original position
 * @returns {number} - Corresponding position in original text
 */
function mapNormalizedToOriginalPosition(normalizedPos, positionMap) {
    // Bounds checking
    if (!positionMap || positionMap.length === 0) {
        return normalizedPos; // Fallback to same position if no mapping
    }
    
    if (normalizedPos < 0) {
        return 0;
    }
    
    if (normalizedPos >= positionMap.length) {
        return positionMap[positionMap.length - 1] || normalizedPos;
    }
    
    return positionMap[normalizedPos] || normalizedPos;
}

/**
 * Calculate similarity based on word overlap
 */
function wordBasedSimilarity(str1, str2) {
    const words1 = new Set(str1.split(' '));
    const words2 = str2.split(' ');

    let matches = 0;
    for (const word of words2) {
        if (words1.has(word)) {
            matches++;
        }
    }

    return words2.length > 0 ? matches / words2.length : 0;
}

/**
 * Perform fast fuzzy matching optimized for batch processing
 */
function fuzzyMatchInText(searchText, fullText) {
    // Type validation
    if (typeof searchText !== 'string') {
        console.error('fuzzyMatchInText: searchText must be a string, got:', typeof searchText, searchText);
        return null;
    }
    if (typeof fullText !== 'string') {
        console.error('fuzzyMatchInText: fullText must be a string, got:', typeof fullText, fullText);
        return null;
    }

    // Quick variations for common issues (much faster than comprehensive search)
    const variations = [];


    // Add camelCase variation
    const camelCaseSpaced = searchText.replace(/([a-z])([A-Z])/g, '$1 $2');
    if (camelCaseSpaced !== searchText) {
        variations.push(camelCaseSpaced);
    }
    
    // Add Roman numeral variation
    const romanSpaced = searchText.replace(/([a-z])(II|III|IV|V|VI|VII|VIII|IX|X)([a-z]?)/gi, '$1 $2$3');
    if (romanSpaced !== searchText) {
        variations.push(romanSpaced);
    }
    
    // For concatenated words, try simple word boundary insertion
    if (searchText.length > 12 && /^[a-z]+$/.test(searchText)) {
        // Try inserting space at common word patterns
        const commonPatterns = [
            // Look for -al endings followed by consonant (classical + liberalism)
            /([a-z]*al)([bcdfghjklmnpqrstvwxyz][a-z]*)/g,
            // Look for -ic endings followed by consonant (democratic + socialism)
            /([a-z]*ic)([bcdfghjklmnpqrstvwxyz][a-z]*)/g,
            // Look for -ed endings followed by consonant (united + states)
            /([a-z]*ed)([bcdfghjklmnpqrstvwxyz][a-z]*)/g,
            // Look for consonant clusters followed by vowels (world + war)
            /([a-z]*[bcdfghjklmnpqrstvwxyz])([aeiou][a-z]*)/g
        ];
        
        for (const pattern of commonPatterns) {
            let match;
            const patternCopy = new RegExp(pattern.source, pattern.flags);
            while ((match = patternCopy.exec(searchText)) !== null) {
                const spaced = searchText.substring(0, match.index + match[1].length) + ' ' + 
                             searchText.substring(match.index + match[1].length);
                if (!variations.includes(spaced)) {
                    variations.push(spaced);
                    // Limit variations to prevent performance issues
                    if (variations.length >= 15) break;
                }
            }
            if (variations.length >= 15) break;
        }
        
        // If no pattern matches found, fall back to vowel-consonant boundaries
        if (variations.length === 0) {
            for (let i = 4; i < searchText.length - 3; i++) {
                const before = searchText[i-1];
                const current = searchText[i];
                
                // Insert space at likely word boundaries
                if ((/[aeiou]/.test(before) && /[bcdfghjklmnpqrstvwxyz]/.test(current)) ||
                    (/[bcdfghjklmnpqrstvwxyz]/.test(before) && /[aeiou]/.test(current))) {
                    const spaced = searchText.substring(0, i) + ' ' + searchText.substring(i);
                    if (!variations.includes(spaced)) {
                        variations.push(spaced);
                        // Limit variations to prevent performance issues
                        if (variations.length >= 10) break;
                    }
                }
            }
        }
    }
    
    // Test each variation
    for (const variation of variations) {
        const searchIndex = fullText.indexOf(variation);
        if (searchIndex !== -1) {
            return {
                startPos: searchIndex,
                endPos: searchIndex + variation.length,
                confidence: 0.9, // High confidence for pattern-based matches
                matchedText: variation
            };
        }
    }
    
    // If no quick matches found, try matching substrings for longer texts
    if (searchText.length > 50) {
        // For long texts, try matching individual words that might have concatenation issues
        const words = searchText.split(' ');
        for (const word of words) {
            if (word.length > 12 && /^[a-z]+$/.test(word)) {
                // Try the same pattern matching on individual concatenated words
                const wordVariations = [];
                
                // Add -al pattern
                const alPattern = word.match(/([a-z]*al)([bcdfghjklmnpqrstvwxyz][a-z]*)/);
                if (alPattern) {
                    wordVariations.push(alPattern[1] + ' ' + alPattern[2]);
                }
                
                // Add -ic pattern  
                const icPattern = word.match(/([a-z]*ic)([bcdfghjklmnpqrstvwxyz][a-z]*)/);
                if (icPattern) {
                    wordVariations.push(icPattern[1] + ' ' + icPattern[2]);
                }
                
                // Try each variation
                for (const variation of wordVariations) {
                    const modifiedText = searchText.replace(word, variation);
                    const searchIndex = fullText.indexOf(modifiedText);
                    if (searchIndex !== -1) {
                        return {
                            startPos: searchIndex,
                            endPos: searchIndex + modifiedText.length,
                            confidence: 0.85,
                            matchedText: modifiedText
                        };
                    }
                }
            }
        }
        
        return null;
    }
    
    // For medium length texts, use comprehensive matching
    return comprehensiveFuzzyMatch(searchText, fullText);
}

/**
 * Comprehensive fuzzy matching (only for short texts to avoid performance issues)
 */
function comprehensiveFuzzyMatch(searchText, fullText) {
    const searchWords = searchText.split(' ');
    const searchWordCount = searchWords.length;
    
    const minWords = Math.max(2, Math.floor(searchWordCount * 0.6));
    const contentWords = fullText.split(' ');
    const contentWordCount = contentWords.length;
    
    // Limit search scope for performance
    const maxIterations = Math.min(contentWordCount - minWords, 1000);
    if (maxIterations <= 0) return null;
    
    let bestMatch = null;
    let bestScore = 0;
    
    for (let i = 0; i <= maxIterations; i++) {
        const window = contentWords.slice(i, i + searchWordCount + 2);
        if (window.length < minWords) break;
        
        const windowText = window.join(' ');
        
        // Quick length check
        const lengthRatio = windowText.length / searchText.length;
        if (lengthRatio < 0.4 || lengthRatio > 2.5) continue;
        
        // Use fast word-based similarity instead of Levenshtein for performance
        const similarity = wordBasedSimilarity(searchText, windowText);
        
        if (similarity > bestScore && similarity >= 0.7) {
            const searchIndex = fullText.indexOf(windowText);
            if (searchIndex !== -1) {
                bestMatch = {
                    startPos: searchIndex,
                    endPos: searchIndex + windowText.length,
                    confidence: similarity,
                    matchedText: windowText
                };
                bestScore = similarity;
            }
        }
        
        // Stop early for good matches
        if (bestScore >= 0.9) break;
    }
    
    return bestMatch;
}



/**
 * Enhanced find text positions with multiple search strategies for better coverage
 */
function findTextPositions(containerNode, searchText, document) {
    // Strategy 1: Exact normalized search
    let results = findTextPositionsExact(containerNode, searchText, document);
    if (results.length > 0) {
        return results;
    }

    // Strategy 2: Whitespace-flexible search
    results = findTextPositionsFlexible(containerNode, searchText, document);
    if (results.length > 0) {
        return results;
    }

    // Strategy 3: Partial word matching for shorter texts
    if (searchText.length < 100) {
        results = findTextPositionsPartial(containerNode, searchText, document);
    }

    return results;
}

/**
 * Exact normalized search (original strategy)
 */
function findTextPositionsExact(containerNode, searchText, document) {
    const normalizedSearchText = normalizeForSearch(searchText);

    if (!normalizedSearchText || normalizedSearchText.length < 1) {
        return [];
    }

    const walker = document.createTreeWalker(
        containerNode,
        document.defaultView.NodeFilter.SHOW_TEXT,
        null,
        false
    );

    let fullText = '';
    let node;

    // Build full text
    while (node = walker.nextNode()) {
        const nodeText = normalizeForSearch(node.textContent);
        fullText += nodeText;
    }

    // Find first occurrence
    const foundIndex = fullText.indexOf(normalizedSearchText);
    if (foundIndex === -1) {
        return [];
    }

    const startPos = foundIndex;
    const endPos = foundIndex + normalizedSearchText.length;

    // Get the actual text content at these positions
    const actualText = getTextContentByPosition(containerNode, startPos, endPos, document);

    return [{
        startPos: startPos,
        endPos: endPos,
        foundText: actualText
    }];
}

/**
 * Flexible whitespace search - more lenient normalization
 */
function findTextPositionsFlexible(containerNode, searchText, document) {
    // Less aggressive normalization - keep more punctuation
    const normalizedSearchText = searchText
        .replace(/\s+/g, ' ')
        .toLowerCase()
        .trim();

    if (!normalizedSearchText || normalizedSearchText.length < 1) {
        return [];
    }

    const walker = document.createTreeWalker(
        containerNode,
        document.defaultView.NodeFilter.SHOW_TEXT,
        null,
        false
    );

    let fullText = '';
    let node;

    // Build full text with minimal normalization
    while (node = walker.nextNode()) {
        const nodeText = node.textContent.replace(/\s+/g, ' ').toLowerCase();
        fullText += nodeText;
    }

    const foundIndex = fullText.indexOf(normalizedSearchText);
    if (foundIndex === -1) {
        return [];
    }

    const startPos = foundIndex;
    const endPos = foundIndex + normalizedSearchText.length;

    const actualText = getTextContentByPosition(containerNode, startPos, endPos, document);

    return [{
        startPos: startPos,
        endPos: endPos,
        foundText: actualText
    }];
}

/**
 * Partial word matching for difficult-to-match annotations
 */
function findTextPositionsPartial(containerNode, searchText, document) {
    // Extract significant words (4+ characters)
    const words = searchText.toLowerCase()
        .replace(/[^\w\s]/g, ' ')
        .split(/\s+/)
        .filter(word => word.length >= 4)
        .slice(0, 3); // Use first 3 significant words

    if (words.length === 0) {
        return [];
    }

    const walker = document.createTreeWalker(
        containerNode,
        document.defaultView.NodeFilter.SHOW_TEXT,
        null,
        false
    );

    let fullText = '';
    let node;

    while (node = walker.nextNode()) {
        const nodeText = node.textContent.toLowerCase().replace(/[^\w\s]/g, ' ').replace(/\s+/g, ' ');
        fullText += nodeText;
    }

    // Try to find all words in sequence (flexible matching)
    let searchPattern = words.join('.*?');
    const regex = new RegExp(searchPattern, 'i');
    const match = regex.exec(fullText);

    if (match) {
        const startPos = match.index;
        const endPos = match.index + match[0].length;

        const actualText = getTextContentByPosition(containerNode, startPos, endPos, document);

        return [{
            startPos: startPos,
            endPos: endPos,
            foundText: actualText
        }];
    }

    return [];
}

/**
 * Normalize text for search - exact copy from original script
 */
function normalizeForSearch(text) {
    return text
        .replace(/\s+/g, ' ')
        .replace(/[^\w\s]/g, '')
        .toLowerCase()
        .trim();
}

/**
 * Process mega batch - multiple chapters with multiple searches each
 */
function processMegaBatch(batchData) {
    const results = [];

    for (const chapterBatch of batchData) {
        const chapterNum = chapterBatch.chapter_num;
        const htmlFile = chapterBatch.html_file;
        const searches = chapterBatch.searches;

        let chapterResult = {
            chapter_num: chapterNum,
            matches: []
        };

        try {
            // Read HTML file
            const fs = require('fs');
            if (!fs.existsSync(htmlFile)) {
                continue;
            }

            const htmlContent = fs.readFileSync(htmlFile, 'utf8');
            if (htmlContent.length === 0) {
                continue;
            }

            // Use the SAME parsing logic as findMultipleTextPositions for consistency
            // Parse the HTML content to extract only body content like browser does
            const tempDom = new JSDOM(htmlContent);
            const tempDocument = tempDom.window.document;

            // Extract only the body content if it exists, otherwise use the content as-is
            let processedContent = htmlContent;
            const bodyElement = tempDocument.querySelector('body');
            if (bodyElement) {
                processedContent = bodyElement.innerHTML;
            }

            // Now create DOM with processed content (body only) - SAME as original
            const dom = new JSDOM(`<!DOCTYPE html><html><body><div id="book-content"></div></body></html>`);
            const document = dom.window.document;
            const bookContent = document.getElementById('book-content');

            if (!bookContent) {
                continue;
            }

            // Use processed content (body only) like the browser would render
            // Detect chapter number from HTML file path or content
            let chapterNumber = chapterNum || 1; // Use provided chapter number
            const pathMatch = htmlContent.match(/chapter[_-](\d+)/i);
            if (pathMatch) {
                chapterNumber = parseInt(pathMatch[1]);
            }
            bookContent.innerHTML = `<div class="chapter-container" id="chapter-${chapterNumber}" data-chapter-number="${chapterNumber}">${processedContent}</div>`;

            // Get the chapter container like NotesManager.js does - SAME as original
            const chapterContainer = document.querySelector(`[data-chapter-number="${chapterNumber}"]`);
            if (!chapterContainer) {
                continue;
            }

            // Process ALL searches for this chapter in a SINGLE call (same as original batch mode)
            try {
                const batchResult = findMultipleTextPositions(htmlContent, searches);

                if (batchResult.success && batchResult.results.length > 0) {
                    for (const result of batchResult.results) {
                        if (result.success) {
                            chapterResult.matches.push({
                                id: result.id,
                                startPos: result.startPos,
                                endPos: result.endPos,
                                foundText: result.matchedText
                            });
                        }
                    }
                }
            } catch (batchError) {
                // Skip errors in mega-batch mode for speed
                continue;
            }

        } catch (chapterError) {
            // Skip errors in mega-batch mode for speed
            continue;
        }

        results.push(chapterResult);
    }

    return {
        success: true,
        results: results,
        total_chapters: batchData.length,
        total_matches: results.reduce((sum, r) => sum + r.matches.length, 0)
    };
}

/**
 * Find multiple text positions in HTML content - batch processing
 */
function findMultipleTextPositions(htmlContent, searchTexts) {
    try {
        // Parse the HTML content to extract only body content like browser does
        // This handles cases where HTML contains complete document structure with <head><title>
        const tempDom = new JSDOM(htmlContent);
        const tempDocument = tempDom.window.document;
        
        // Extract only the body content if it exists, otherwise use the content as-is
        let processedContent = htmlContent;
        const bodyElement = tempDocument.querySelector('body');
        if (bodyElement) {
            processedContent = bodyElement.innerHTML;
        }
        
        // Now create DOM with processed content (body only)
        const dom = new JSDOM(`<!DOCTYPE html><html><body><div id="book-content"></div></body></html>`);
        const document = dom.window.document;
        const bookContent = document.getElementById('book-content');
        
        if (!bookContent) {
            return {
                success: false,
                error: 'No book-content element found'
            };
        }
        
        // Use processed content (body only) like the browser would render
        // Detect chapter number from HTML file path or content
        let chapterNumber = 1; // Default
        const pathMatch = htmlContent.match(/chapter[_-](\d+)/i);
        if (pathMatch) {
            chapterNumber = parseInt(pathMatch[1]);
        }
        bookContent.innerHTML = `<div class="chapter-container" id="chapter-${chapterNumber}" data-chapter-number="${chapterNumber}">${processedContent}</div>`;
        
        // Get the chapter container like NotesManager.js does
        const chapterContainer = document.querySelector(`[data-chapter-number="${chapterNumber}"]`);
        if (!chapterContainer) {
            return {
                success: false,
                error: 'Chapter container not found'
            };
        }
        
        // Extract full text content from chapter container using TreeWalker (like NotesManager.js)
        const fullText = extractFullTextContent(chapterContainer, document);
        
        // Get position mapping for converting normalized positions back to original positions
        const positionMap = extractFullTextContent._lastPositionMap || [];
        
        // Process all search texts
        const results = [];
        for (const searchItem of searchTexts) {
            // Extract search text - handle both string and object formats
            let searchText;
            if (typeof searchItem === 'string') {
                searchText = searchItem;
            } else if (searchItem && typeof searchItem === 'object') {
                searchText = searchItem.text || '';
            } else {
                searchText = '';
            }

            const searchId = (searchItem && typeof searchItem === 'object' && searchItem.hasOwnProperty('id')) ? searchItem.id : null;

            // Validate searchText is a string
            if (typeof searchText !== 'string') {
                console.error('Invalid searchText type:', typeof searchText, searchText);
                results.push({
                    id: searchId,
                    success: false,
                    searchText: String(searchText),
                    error: 'Invalid searchText type: ' + typeof searchText
                });
                continue;
            }

            // Try exact match first
            let searchIndex = fullText.indexOf(searchText);
            let matchedText = searchText;
            let confidence = 1.0;


            if (searchIndex === -1) {
                // Try whitespace-agnostic matching (removes ALL whitespace for comparison)
                const compressedSearch = searchText.replace(/\s+/g, '');
                const compressedFull = fullText.replace(/\s+/g, '');
                const compressedIndex = compressedFull.indexOf(compressedSearch);

                if (compressedIndex !== -1) {
                    // Found match without whitespace! Now find original position
                    // Count characters before compressed position to get original position
                    let originalPos = 0;
                    let compressedPos = 0;
                    for (let i = 0; i < fullText.length && compressedPos < compressedIndex; i++) {
                        if (!/\s/.test(fullText[i])) {
                            compressedPos++;
                        }
                        originalPos++;
                    }

                    // Find end position
                    let endOriginalPos = originalPos;
                    let matchedChars = 0;
                    for (let i = originalPos; i < fullText.length && matchedChars < compressedSearch.length; i++) {
                        if (!/\s/.test(fullText[i])) {
                            matchedChars++;
                        }
                        endOriginalPos++;
                    }

                    const matchedText = fullText.substring(originalPos, endOriginalPos);
                    const originalStartPos = mapNormalizedToOriginalPosition(originalPos, positionMap);
                    const originalEndPos = mapNormalizedToOriginalPosition(endOriginalPos, positionMap);

                    results.push({
                        id: searchId,
                        success: true,
                        searchText: searchText,
                        matchedText: matchedText,
                        startPos: originalStartPos,
                        endPos: originalEndPos,
                        confidence: 0.95 // High confidence for whitespace-agnostic match
                    });
                    continue;
                }

                // Use comprehensive fuzzy matching (no titleLength needed since we're using chapter container)
                const fuzzyResult = fuzzyMatchInText(searchText, fullText, 0);
                if (fuzzyResult && fuzzyResult.confidence >= 0.85) {
                    // Map normalized positions back to original positions
                    const originalStartPos = mapNormalizedToOriginalPosition(fuzzyResult.startPos, positionMap);
                    const originalEndPos = mapNormalizedToOriginalPosition(fuzzyResult.endPos, positionMap);

                    results.push({
                        id: searchId,
                        success: true,
                        searchText: searchText,
                        matchedText: fuzzyResult.matchedText,
                        startPos: originalStartPos,
                        endPos: originalEndPos,
                        confidence: fuzzyResult.confidence
                    });
                    continue;
                }

                results.push({
                    id: searchId,
                    success: false,
                    searchText: searchText
                });
                continue;
            }
            
            // Map normalized positions back to original positions
            const originalStartPos = mapNormalizedToOriginalPosition(searchIndex, positionMap);
            const originalEndPos = mapNormalizedToOriginalPosition(searchIndex + matchedText.length, positionMap);
            
            results.push({
                id: searchId,
                success: true,
                searchText: searchText,
                matchedText: matchedText,
                startPos: originalStartPos,
                endPos: originalEndPos,
                confidence: confidence
            });
        }
        
        return {
            success: true,
            results: results
        };
        
    } catch (error) {
        return {
            success: false,
            error: error.message
        };
    }
}

// Command line usage
if (require.main === module) {
    const args = process.argv.slice(2);
    
    if (args.length < 1) {
        console.log(JSON.stringify({
            success: false,
            error: 'Invalid arguments',
            usage: 'node calculate-text-positions.js <html_file> --batch <json_file> OR node calculate-text-positions.js <batch_json_file>',
            details: 'This script supports both single chapter batch mode and mega-batch mode.'
        }));
        process.exit(1);
    }
    
    let fs;
    try {
        fs = require('fs');
    } catch (error) {
        console.log(JSON.stringify({
            success: false,
            error: "Node.js fs module not available",
            details: "The filesystem module is required for reading input files."
        }));
        process.exit(1);
    }
    
    // Check if this is mega-batch mode (single argument with JSON file)
    if (args.length === 1 && args[0].endsWith('.json')) {
        const batchFile = args[0];

        try {
            // Validate batch file exists
            if (!fs.existsSync(batchFile)) {
                console.log(JSON.stringify({
                    success: false,
                    error: `Batch file not found: ${batchFile}`,
                    details: "The specified batch file does not exist or is not accessible."
                }));
                process.exit(1);
            }

            const batchJson = fs.readFileSync(batchFile, 'utf8');
            const batchData = JSON.parse(batchJson);

            if (!Array.isArray(batchData)) {
                console.log(JSON.stringify({
                    success: false,
                    error: "Invalid batch data format",
                    details: "Batch data must be an array of chapter objects."
                }));
                process.exit(1);
            }

            // Process mega batch
            const results = processMegaBatch(batchData);
            console.log(JSON.stringify(results));

        } catch (error) {
            console.log(JSON.stringify({
                success: false,
                error: error.message,
                details: "Failed to process mega-batch request."
            }));
            process.exit(1);
        }

        return;
    }

    // Standard batch mode with HTML file and searches
    if (args.length < 2) {
        console.log(JSON.stringify({
            success: false,
            error: 'Invalid arguments',
            usage: 'node calculate-text-positions.js <html_file> --batch <json_file> OR node calculate-text-positions.js <batch_json_file>',
            details: 'This script supports both single chapter batch mode and mega-batch mode.'
        }));
        process.exit(1);
    }

    const htmlFile = args[0];

    try {
        // Validate HTML file exists and is readable
        if (!fs.existsSync(htmlFile)) {
            console.log(JSON.stringify({
                success: false,
                error: `HTML file not found: ${htmlFile}`,
                details: "The specified HTML file does not exist or is not accessible."
            }));
            process.exit(1);
        }

        const htmlContent = fs.readFileSync(htmlFile, 'utf8');

        if (htmlContent.length === 0) {
            console.log(JSON.stringify({
                success: false,
                error: "HTML file is empty",
                details: "The HTML file contains no content to search."
            }));
            process.exit(1);
        }

        if (args[1] === '--batch' && args[2]) {
            const jsonFile = args[2];
            
            // Validate JSON file exists and is readable
            if (!fs.existsSync(jsonFile)) {
                console.log(JSON.stringify({
                    success: false,
                    error: `JSON file not found: ${jsonFile}`,
                    details: "The specified JSON file does not exist or is not accessible."
                }));
                process.exit(1);
            }
            
            let searchTexts;
            try {
                const jsonContent = fs.readFileSync(jsonFile, 'utf8');
                searchTexts = JSON.parse(jsonContent);
            } catch (parseError) {
                console.log(JSON.stringify({
                    success: false,
                    error: "Invalid JSON format in search file",
                    details: `Failed to parse JSON: ${parseError.message}`,
                    file: jsonFile
                }));
                process.exit(1);
            }
            
            // Validate JSON structure
            if (!Array.isArray(searchTexts)) {
                console.log(JSON.stringify({
                    success: false,
                    error: "Invalid JSON structure",
                    details: "Search file must contain an array of search objects with 'id' and 'text' properties.",
                    expected: "[{\"id\": 0, \"text\": \"search text\"}, ...]"
                }));
                process.exit(1);
            }
            
            // Validate each search object
            for (let i = 0; i < searchTexts.length; i++) {
                const item = searchTexts[i];
                if (typeof item !== 'object' || item === null) {
                    console.log(JSON.stringify({
                        success: false,
                        error: `Invalid search object at index ${i}`,
                        details: "Each search item must be an object with 'id' and 'text' properties.",
                        received: typeof item
                    }));
                    process.exit(1);
                }
                
                if (!('id' in item)) {
                    console.log(JSON.stringify({
                        success: false,
                        error: `Missing 'id' property at index ${i}`,
                        details: "Each search object must have an 'id' property."
                    }));
                    process.exit(1);
                }
                
                if (!('text' in item)) {
                    console.log(JSON.stringify({
                        success: false,
                        error: `Missing 'text' property at index ${i}`,
                        details: "Each search object must have a 'text' property."
                    }));
                    process.exit(1);
                }
                
                if (typeof item.text !== 'string') {
                    console.log(JSON.stringify({
                        success: false,
                        error: `Invalid 'text' type at index ${i}`,
                        details: "The 'text' property must be a string.",
                        received: typeof item.text
                    }));
                    process.exit(1);
                }
            }
            
            // Process the search
            const result = findMultipleTextPositions(htmlContent, searchTexts);
            console.log(JSON.stringify(result));
        } else {
            console.log(JSON.stringify({
                success: false,
                error: 'Invalid usage mode',
                details: 'Only batch mode is supported. Use --batch flag with a JSON file.',
                usage: 'node calculate-text-positions.js <html_file> --batch <json_file> OR node calculate-text-positions.js <batch_json_file>'
            }));
            process.exit(1);
        }
    } catch (error) {
        console.log(JSON.stringify({
            success: false,
            error: "Unexpected error during processing",
            details: error.message,
            stack: error.stack
        }));
        process.exit(1);
    }
}

module.exports = {
    findMultipleTextPositions,
    processMegaBatch,
    findTextPositions,
    findTextPositionsExact,
    findTextPositionsFlexible,
    findTextPositionsPartial,
    normalizeForSearch,
    getTextContentByPosition,
    createRangeFromCharacterPositions,
    getSelectionCharacterPositions,
    extractFullTextContent,
    mapNormalizedToOriginalPosition
};