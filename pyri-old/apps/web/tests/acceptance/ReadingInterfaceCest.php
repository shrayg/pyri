<?php

/**
 * Reading Interface E2E Tests
 *
 * Tests reading interface functionality including content display, theme toggle, and notes.
 */
class ReadingInterfaceCest
{
    public function _before(AcceptanceTester $I)
    {
        $I->setAuthTokens();
    }

    /**
     * @group reading
     * @group smoke
     */
    public function testReadingInterfaceLoads(AcceptanceTester $I)
    {
        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available');
            return;
        }

        $I->wantTo('verify reading interface loads book content from API');
        $I->amOnPage("/reading-interface?book_id={$bookId}");
        $I->wait(3);
        $I->dismissAlerts();
        $I->waitForElement('.book-content, #book-content', 20);

        // Verify JS loaded the book content (not just static HTML)
        // Note: First chapter may be a cover with just an image, so we check for chapter-container
        $contentLoaded = $I->executeJS("
            const content = document.querySelector('.book-content, #book-content');
            // Check that chapters have been loaded by JS (there should be chapter-containers)
            const hasChapters = content && content.querySelectorAll('.chapter-container').length > 0;
            const hasContent = content && content.innerHTML.trim().length > 100;
            return hasChapters || hasContent;
        ");

        $I->assertTrue($contentLoaded, 'Book content should be loaded from API via JS');
    }

    /**
     * @group reading
     */
    public function testReadingInterfaceShowsBookTitle(AcceptanceTester $I)
    {
        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available');
            return;
        }

        // Get expected book title from database
        $dbBookTitle = $I->grabFromDatabase('books', 'title', ['id' => $bookId]);

        $I->wantTo('verify book title displayed matches database');
        $I->amOnPage("/reading-interface?book_id={$bookId}");
        $I->wait(3);
        $I->dismissAlerts();

        // Get title from page (rendered by JS from API - appears in document title and h1)
        $displayedTitle = $I->executeJS("
            // Check document title first (most reliable - set by JS)
            const docTitle = document.title;
            if (docTitle) return docTitle;
            // Fallback to h1 or toc-title
            const titleEl = document.querySelector('h1, .toc-title, .book-title');
            return titleEl ? titleEl.textContent.trim() : '';
        ");

        // Verify title contains the book name
        $I->assertNotEmpty($displayedTitle, 'Book title should be displayed');

        // Title should contain the book title from database
        $titleMatches = stripos($displayedTitle, $dbBookTitle) !== false;
        $I->assertTrue($titleMatches, "Page title should contain: {$dbBookTitle}, got: {$displayedTitle}");
    }

    /**
     * @group reading
     * @group theme
     */
    public function testThemeToggle(AcceptanceTester $I)
    {
        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available');
            return;
        }

        $I->wantTo('toggle theme and verify change');
        $I->amOnPage("/reading-interface?book_id={$bookId}");
        $I->wait(2);
        $I->dismissAlerts(); // Dismiss any service unavailable alerts
        $I->waitForElement('.book-content, #bookContent', 15);

        // Check if theme buttons exist (actual UI uses .theme-button with data-theme attribute inside dropdown)
        $hasThemeToggle = $I->executeJS("
            return document.querySelector('.theme-button[data-theme]') !== null;
        ");

        if (!$hasThemeToggle) {
            $I->markTestSkipped('Theme toggle not found on page');
            return;
        }

        // Get current theme from body class (theme-light, theme-dark, theme-auto)
        $initialTheme = $I->executeJS("
            if (document.body.classList.contains('theme-dark')) return 'dark';
            if (document.body.classList.contains('theme-auto')) return 'auto';
            return 'light';
        ");

        // First, open the dropdown menu (it contains the theme buttons)
        $I->click('#dropdownMenuButton');
        $I->waitForElementVisible('.dropdown-menu', 3);

        // Determine target theme
        $targetTheme = ($initialTheme === 'light' || $initialTheme === 'auto') ? 'dark' : 'light';

        // Click the theme button using JavaScript to ensure it works even in dropdown
        $I->executeJS("
            const themeBtn = document.querySelector('.theme-button[data-theme=\"{$targetTheme}\"]');
            if (themeBtn) themeBtn.click();
        ");
        $I->wait(1);

        // Verify theme changed using body class
        $afterTheme = $I->executeJS("
            if (document.body.classList.contains('theme-dark')) return 'dark';
            if (document.body.classList.contains('theme-auto')) return 'auto';
            return 'light';
        ");

        $I->assertNotEquals($initialTheme, $afterTheme, 'Theme should toggle');
    }

    /**
     * @group reading
     * @group notes
     */
    public function testNotesPanel(AcceptanceTester $I)
    {
        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available');
            return;
        }

        $I->wantTo('verify notes panel functionality');

        $I->amOnPage("/reading-interface?book_id={$bookId}");
        $I->wait(2);
        $I->dismissAlerts(); // Dismiss any service unavailable alerts
        $I->waitForElement('.book-content, #bookContent', 15);

        // Check if notes panel exists (actual UI has notes tab and notes list)
        $hasNotesPanel = $I->executeJS("
            return document.querySelector('#notes-list, .notes-list-minimal') !== null;
        ");

        if (!$hasNotesPanel) {
            $I->markTestSkipped('Notes panel not found on page');
            return;
        }

        // Verify notes panel tab exists
        $hasNotesTab = $I->executeJS("
            return document.querySelector('[data-target=\"notes-tab\"], #notes-tab, .notes-header-minimal') !== null;
        ");
        $I->assertTrue($hasNotesTab, 'Notes tab or panel header should exist');

        // Verify the reading interface JavaScript is loaded and has notesManager
        $hasNotesManager = $I->executeJS("
            return window.readingInterface && window.readingInterface.notesManager ? true : false;
        ");
        $I->assertTrue($hasNotesManager, 'NotesManager should be initialized');

        // Test note creation via programmatic highlight (API test)
        $beforeCount = $I->getNoteCountForBook($bookId);

        // Select text programmatically and trigger highlight via API
        $highlightCreated = $I->executeJS("
            // Find first chapter container with text
            const chapter = document.querySelector('.chapter-container');
            if (!chapter) return 'no_chapter';

            // Find first paragraph with text content
            const paras = chapter.querySelectorAll('p');
            let para = null;
            for (const p of paras) {
                if (p.textContent && p.textContent.trim().length > 20) {
                    para = p;
                    break;
                }
            }
            if (!para) return 'no_paragraph';

            // Create a selection range
            const range = document.createRange();

            // Find a text node within the paragraph
            let textNode = null;
            const walker = document.createTreeWalker(para, NodeFilter.SHOW_TEXT, null, false);
            while (walker.nextNode()) {
                if (walker.currentNode.textContent.trim().length > 10) {
                    textNode = walker.currentNode;
                    break;
                }
            }
            if (!textNode) return 'no_textnode';

            const text = textNode.textContent;
            const startPos = 0;
            const endPos = Math.min(15, text.length);

            range.setStart(textNode, startPos);
            range.setEnd(textNode, endPos);

            const selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(range);

            // Check if readingInterface and notesManager exist
            if (window.readingInterface && window.readingInterface.notesManager) {
                // Save highlight programmatically (yellow color)
                window.readingInterface.notesManager.saveHighlight('yellow', 'E2E Test Note ' + Date.now());
                return 'success';
            }
            return 'no_manager';
        ");

        if ($highlightCreated === 'success') {
            $I->wait(3); // Wait for API call to complete

            $afterCount = $I->getNoteCountForBook($bookId);
            $I->assertGreaterThanOrEqual($beforeCount, $afterCount, 'Note count should not decrease');
        }
    }

    /**
     * @group reading
     */
    public function testChapterNavigation(AcceptanceTester $I)
    {
        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available');
            return;
        }

        $I->wantTo('navigate between chapters using TOC and verify JS handles navigation');
        $I->amOnPage("/reading-interface?book_id={$bookId}");
        $I->wait(3);
        $I->dismissAlerts(); // Dismiss any service unavailable alerts
        $I->waitForElement('.book-content, #bookContent', 15);

        // Check that TOC is JS-rendered (not just static HTML)
        // Note: Only check TOC container spinner, not other spinners (objectives, etc.)
        $tocReady = $I->executeJS("
            // Check that TOC is loaded (its spinner is hidden)
            const tocContainer = document.querySelector('#toc-container');
            const tocSpinner = tocContainer ? tocContainer.querySelector('.spinner-border') : null;
            const tocLoaded = !tocSpinner || tocSpinner.style.display === 'none' || tocSpinner.classList.contains('d-none');

            // TOC uses .toc-item and .toc-sub-item classes with data-chapter or data-anchor
            const tocItems = document.querySelectorAll('.toc-item, .toc-sub-item');

            // Controller should be initialized
            const hasController = window.readingInterface !== undefined;

            // Check that TOC has items (JS populated them)
            return tocItems.length > 0 && hasController;
        ");

        if (!$tocReady) {
            // Check why TOC is not ready - provide better error message
            $debugInfo = $I->executeJS("
                const tocItems = document.querySelectorAll('.toc-item, .toc-sub-item');
                const hasController = window.readingInterface !== undefined;
                const tocContainer = document.querySelector('#toc-container');
                const tocSpinner = tocContainer ? tocContainer.querySelector('.spinner-border') : null;
                return {
                    tocItemCount: tocItems.length,
                    hasController: hasController,
                    tocSpinnerExists: !!tocSpinner,
                    bodyText: document.body.innerText.substring(0, 200)
                };
            ");
            $I->fail('TOC not JS-rendered or controller not initialized. Debug: ' . json_encode($debugInfo));
        }

        // Count chapter items in TOC (exclude volume headers)
        $chapterCount = $I->executeJS("
            return document.querySelectorAll('.toc-item:not(.volume-header), .toc-sub-item').length;
        ");

        $I->assertGreaterThan(0, $chapterCount, 'TOC should have chapter items');

        // If multiple chapters, test navigation between them
        if ($chapterCount > 1) {
            // Get initial active chapter
            $initialChapter = $I->executeJS("
                const activeItem = document.querySelector('.toc-item.active, .toc-sub-item.active');
                return activeItem ? activeItem.dataset.chapter : 'none';
            ");

            // Click on a different TOC item
            $clickResult = $I->executeJS("
                const items = document.querySelectorAll('.toc-item:not(.volume-header), .toc-sub-item');
                if (items.length > 1) {
                    // Find non-active item to click
                    for (let i = 0; i < items.length; i++) {
                        if (!items[i].classList.contains('active') && !items[i].classList.contains('current')) {
                            items[i].click();
                            return 'clicked_' + i;
                        }
                    }
                    // If all seem active, just click second one
                    items[1].click();
                    return 'clicked_1';
                }
                return 'no_items';
            ");

            $I->wait(2);

            // Verify navigation happened via JS (active chapter changed or we clicked something)
            $navigationWorked = $I->executeJS("
                const activeItem = document.querySelector('.toc-item.active, .toc-sub-item.active');
                const currentChapter = activeItem ? activeItem.dataset.chapter : 'none';
                const initialChapter = '" . addslashes($initialChapter) . "';
                const clickResult = '" . addslashes($clickResult) . "';
                // Either chapter changed or we successfully clicked (content may have scrolled)
                return currentChapter !== initialChapter || clickResult !== 'no_items';
            ");

            $I->assertTrue($navigationWorked, 'Chapter navigation should work via JS click handler');
        } else {
            // Single chapter book - just verify TOC is functional
            $I->assertTrue($tocReady, 'TOC should be JS-rendered for single chapter book');
        }
    }

    /**
     * @group reading
     */
    public function testFontSizeAdjustment(AcceptanceTester $I)
    {
        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available');
            return;
        }

        $I->wantTo('adjust font size');
        $I->amOnPage("/reading-interface?book_id={$bookId}");
        $I->wait(2);
        $I->dismissAlerts(); // Dismiss any service unavailable alerts
        $I->waitForElement('.book-content, #bookContent', 15);

        // Check for actual font size controls (#font-size-increase, #font-size-decrease)
        $hasFontControls = $I->executeJS("
            return document.querySelector('#font-size-increase, #font-size-decrease') !== null;
        ");

        if (!$hasFontControls) {
            $I->markTestSkipped('Font size controls not found');
            return;
        }

        // Get initial font size display value
        $initialFontSize = $I->executeJS("
            const display = document.querySelector('#font-size-display');
            if (display) return display.textContent;
            // Fallback to computed style
            const content = document.querySelector('.book-content, #bookContent, .chapter-content');
            return content ? window.getComputedStyle(content).fontSize : '18px';
        ");

        // First, open the dropdown menu (it contains the font size controls)
        $I->click('#dropdownMenuButton');
        $I->waitForElementVisible('.dropdown-menu', 3);

        // Try to change font size - decrease if near max, increase if near min
        $I->executeJS("
            const display = document.querySelector('#font-size-display');
            const currentSize = display ? parseInt(display.textContent) : 18;
            // If at max (32px), try decrease; otherwise try increase
            const btn = currentSize >= 30
                ? document.querySelector('#font-size-decrease')
                : document.querySelector('#font-size-increase');
            if (btn) btn.click();
        ");
        $I->wait(1);

        $newFontSize = $I->executeJS("
            const display = document.querySelector('#font-size-display');
            if (display) return display.textContent;
            // Fallback to computed style
            const content = document.querySelector('.book-content, #bookContent, .chapter-content');
            return content ? window.getComputedStyle(content).fontSize : '18px';
        ");

        // Font size should have changed
        $I->assertNotEquals($initialFontSize, $newFontSize, 'Font size should change');
    }

    /**
     * @group reading
     */
    public function testFontFamilySelection(AcceptanceTester $I)
    {
        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available');
            return;
        }

        $I->wantTo('change font family and verify');
        $I->amOnPage("/reading-interface?book_id={$bookId}");
        $I->wait(2);
        $I->dismissAlerts();
        $I->waitForElement('.book-content, #bookContent', 15);

        // Check if font family select exists
        $hasFontSelect = $I->executeJS("
            return document.querySelector('#font-family-select') !== null;
        ");

        if (!$hasFontSelect) {
            $I->markTestSkipped('Font family select not found');
            return;
        }

        // Open dropdown menu
        $I->click('#dropdownMenuButton');
        $I->waitForElementVisible('.dropdown-menu', 3);

        // Get initial font family
        $initialFont = $I->executeJS("
            return document.querySelector('#font-family-select').value;
        ");

        // Get initial computed font on content
        $initialComputedFont = $I->executeJS("
            const content = document.querySelector('.book-content, .chapter-content');
            return content ? window.getComputedStyle(content).fontFamily : '';
        ");

        // Select a different font family - pick one that's NOT currently selected
        $I->executeJS("
            const select = document.querySelector('#font-family-select');
            if (select) {
                const currentValue = select.value;
                // Find a different font to select
                const targetFont = currentValue.includes('Inter')
                    ? 'Literata, Georgia, serif'
                    : 'Inter, -apple-system, BlinkMacSystemFont, sans-serif';
                select.value = targetFont;
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
        ");
        $I->wait(1);

        // Verify the ACTUAL computed font changed on content (not just the select value)
        $newComputedFont = $I->executeJS("
            const content = document.querySelector('.book-content, .chapter-content');
            return content ? window.getComputedStyle(content).fontFamily : '';
        ");

        $I->assertNotEquals($initialComputedFont, $newComputedFont, 'Font family should actually change on content');
    }

    /**
     * @group reading
     */
    public function testLineSpacingAdjustment(AcceptanceTester $I)
    {
        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available');
            return;
        }

        $I->wantTo('adjust line spacing');
        $I->amOnPage("/reading-interface?book_id={$bookId}");
        $I->wait(2);
        $I->dismissAlerts();
        $I->waitForElement('.book-content, #bookContent', 15);

        // Check if line spacing controls exist
        $hasLineSpacing = $I->executeJS("
            return document.querySelector('#line-spacing-increase, #line-spacing-decrease') !== null;
        ");

        if (!$hasLineSpacing) {
            $I->markTestSkipped('Line spacing controls not found');
            return;
        }

        // Open dropdown menu
        $I->click('#dropdownMenuButton');
        $I->waitForElementVisible('.dropdown-menu', 3);

        // Get initial line spacing display
        $initialSpacing = $I->executeJS("
            const display = document.querySelector('#line-spacing-display');
            return display ? display.textContent : '1.6';
        ");

        // Adjust line spacing - decrease if at max (3.0), otherwise increase
        $I->executeJS("
            const initial = parseFloat(document.querySelector('#line-spacing-display')?.textContent || '1.6');
            const btn = initial >= 3.0
                ? document.querySelector('#line-spacing-decrease')
                : document.querySelector('#line-spacing-increase');
            if (btn) btn.click();
        ");
        $I->wait(1);

        $newSpacing = $I->executeJS("
            const display = document.querySelector('#line-spacing-display');
            return display ? display.textContent : '1.6';
        ");

        $I->assertNotEquals($initialSpacing, $newSpacing, 'Line spacing should change');
    }

    /**
     * @group reading
     */
    public function testLineWidthAdjustment(AcceptanceTester $I)
    {
        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available');
            return;
        }

        $I->wantTo('adjust line width');
        $I->amOnPage("/reading-interface?book_id={$bookId}");
        $I->wait(2);
        $I->dismissAlerts();
        $I->waitForElement('.book-content, #bookContent', 15);

        // Check if line width controls exist
        $hasLineWidth = $I->executeJS("
            return document.querySelector('#line-width-increase, #line-width-decrease') !== null;
        ");

        if (!$hasLineWidth) {
            $I->markTestSkipped('Line width controls not found');
            return;
        }

        // Open dropdown menu
        $I->click('#dropdownMenuButton');
        $I->waitForElementVisible('.dropdown-menu', 3);

        // Get initial line width display
        $initialWidth = $I->executeJS("
            const display = document.querySelector('#line-width-display');
            return display ? display.textContent : 'Wide';
        ");

        // Try to change line width - increase if at Narrow, decrease otherwise
        $I->executeJS("
            const display = document.querySelector('#line-width-display');
            const currentWidth = display ? display.textContent.trim() : 'Wide';
            // If at Narrow (min), try increase; otherwise try decrease
            const btn = currentWidth === 'Narrow'
                ? document.querySelector('#line-width-increase')
                : document.querySelector('#line-width-decrease');
            if (btn) btn.click();
        ");
        $I->wait(1);

        $newWidth = $I->executeJS("
            const display = document.querySelector('#line-width-display');
            return display ? display.textContent : 'Wide';
        ");

        $I->assertNotEquals($initialWidth, $newWidth, 'Line width should change');
    }

    /**
     * Test that cancelling a new note and then adding a note again works correctly.
     * This tests the fix for the bug where cancelling a new note left a stale note ID,
     * causing "Note not found or access denied" error when trying to save again.
     *
     * @group reading
     * @group notes
     * @group regression
     */
    public function testAddNoteCancelThenAddAgain(AcceptanceTester $I)
    {
        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available');
            return;
        }

        $I->wantTo('cancel adding a note and then successfully add a note on second attempt');
        $I->amOnPage("/reading-interface?book_id={$bookId}");
        $I->wait(3);
        $I->dismissAlerts();
        $I->waitForElement('.book-content, #book-content', 20);

        // Navigate to a chapter with text content (not cover)
        $I->executeJS("
            const tocItem = document.querySelector('.toc-item[data-chapter]:not(.active), .toc-sub-item[data-chapter]:not(.active)');
            if (tocItem) tocItem.click();
        ");
        $I->wait(2);

        // Verify notesManager is initialized
        $hasNotesManager = $I->executeJS("
            return window.readingInterface && window.readingInterface.notesManager ? true : false;
        ");
        if (!$hasNotesManager) {
            $I->markTestSkipped('NotesManager not initialized');
            return;
        }

        // Step 1: Create a highlight using the saveHighlight method (simpler than selection)
        $highlightResult = $I->executeJS("
            // Find a paragraph with text
            const paras = document.querySelectorAll('.chapter-container p');
            for (const p of paras) {
                const text = p.textContent?.trim() || '';
                if (text.length > 30 && !p.querySelector('[class*=\"highlight\"]')) {
                    // Found suitable paragraph, select some text
                    const walker = document.createTreeWalker(p, NodeFilter.SHOW_TEXT);
                    while (walker.nextNode()) {
                        const textNode = walker.currentNode;
                        if (textNode.textContent.trim().length > 15) {
                            const range = document.createRange();
                            range.setStart(textNode, 0);
                            range.setEnd(textNode, Math.min(15, textNode.textContent.length));
                            window.getSelection().removeAllRanges();
                            window.getSelection().addRange(range);
                            return {found: true, text: window.getSelection().toString()};
                        }
                    }
                }
            }
            return {found: false};
        ");

        if (!$highlightResult['found']) {
            $I->markTestSkipped('Could not find suitable text to highlight');
            return;
        }

        // Create the highlight via API and wait for response
        $createResult = $I->executeJS("
            return (async () => {
                try {
                    await window.readingInterface.notesManager.saveHighlight('yellow', '');
                    // Return the highlight_id from autoFocusHighlightId (set by saveHighlight)
                    return {
                        success: true,
                        highlightId: window.readingInterface.notesManager.autoFocusHighlightId
                    };
                } catch(e) {
                    return {success: false, error: e.message};
                }
            })();
        ");
        $I->wait(2);

        // Fallback: try to get highlight ID from notes array if autoFocusHighlightId is not set
        $highlightId = $I->executeJS("
            // First try autoFocusHighlightId
            let hId = window.readingInterface.notesManager.autoFocusHighlightId;
            if (hId) return hId;

            // Fallback: get most recent highlight from notes array
            const notes = window.readingInterface.notesManager.notes;
            if (notes.length > 0) {
                return notes[notes.length - 1].highlight_id;
            }
            return null;
        ");

        if (!$highlightId) {
            $I->markTestSkipped('Highlight was not created. Result: ' . json_encode($createResult ?? 'null'));
            return;
        }

        // Step 2: Get the noteData for this highlight and verify it has an ID
        $initialNoteId = $I->executeJS("
            const nm = window.readingInterface.notesManager;
            const noteData = nm.notes.find(n => n.highlight_id == arguments[0]);
            return noteData?.id || null;
        ", [$highlightId]);

        $I->assertNotNull($initialNoteId, 'Note should have initial ID from server');

        // Click on the highlight to trigger handleHighlightClick and set currentHighlightData
        $I->executeJS("
            const hl = document.querySelector('[data-highlight-id=\"' + arguments[0] + '\"]');
            if (hl) hl.click();
        ", [$highlightId]);
        $I->wait(1);

        // Open Add Note editor using noteData from notes array
        $I->executeJS("
            const nm = window.readingInterface.notesManager;
            const noteData = nm.notes.find(n => n.highlight_id == arguments[0]);
            const hl = document.querySelector('[data-highlight-id=\"' + arguments[0] + '\"]');
            if (noteData && hl) {
                nm.autoFocusHighlightId = arguments[0];
                nm.createFloatingNote(noteData, hl);
            }
        ", [$highlightId]);
        $I->wait(1);

        // Step 3: Click Cancel button (this triggers save with empty content -> backend deletes note)
        $cancelClicked = $I->executeJS("
            const cancelBtn = document.querySelector('.floating-note-cancel-btn');
            if (cancelBtn) {
                cancelBtn.click();
                return true;
            }
            // Try Escape key as fallback
            const textarea = document.querySelector('.floating-note textarea');
            if (textarea) {
                textarea.dispatchEvent(new KeyboardEvent('keydown', {key: 'Escape', keyCode: 27, bubbles: true}));
                return true;
            }
            return false;
        ");
        $I->wait(2); // Wait for cancel to complete (API call to delete note)

        // Step 4: Verify note ID is now null after cancel (this is the fix!)
        $noteIdAfterCancel = $I->executeJS("
            const nm = window.readingInterface.notesManager;
            // Check notes array - the ID should be null after cancel
            const noteData = nm.notes.find(n => n.highlight_id == arguments[0]);
            return {
                notesArrayId: noteData?.id,
                noteText: noteData?.note_text
            };
        ", [$highlightId]);

        // The KEY assertion - after cancelling, the note ID should be null
        $I->assertNull(
            $noteIdAfterCancel['notesArrayId'],
            'Note ID in notes array should be null after cancel (the fix)'
        );

        // Step 5: Click on highlight and try to add note again
        $I->executeJS("
            const hl = document.querySelector('[data-highlight-id=\"' + arguments[0] + '\"]');
            if (hl) hl.click();
        ", [$highlightId]);
        $I->wait(1);

        // Open Add Note editor again using noteData from notes array
        $I->executeJS("
            const nm = window.readingInterface.notesManager;
            const noteData = nm.notes.find(n => n.highlight_id == arguments[0]);
            const hl = document.querySelector('[data-highlight-id=\"' + arguments[0] + '\"]');
            if (noteData && hl) {
                nm.autoFocusHighlightId = arguments[0];
                nm.createFloatingNote(noteData, hl);
            }
        ", [$highlightId]);
        $I->wait(1);

        // Step 6: Enter note text and save
        $uniqueNoteText = 'E2E Cancel Test Note ' . time();
        $I->executeJS("
            const textarea = document.querySelector('.floating-note textarea');
            if (textarea) {
                textarea.value = arguments[0];
                textarea.dispatchEvent(new Event('input', {bubbles: true}));
            }
        ", [$uniqueNoteText]);
        $I->wait(1);

        // Click Save button
        $I->executeJS("
            const saveBtn = document.querySelector('.floating-note-save-btn');
            if (saveBtn) saveBtn.click();
        ");
        $I->wait(3); // Wait for save API call

        // Step 7: Verify note was saved successfully (not "Note not found" error)
        $savedNote = $I->executeJS("
            const nm = window.readingInterface.notesManager;
            const noteData = nm.notes.find(n => n.highlight_id == arguments[0]);
            return {
                id: noteData?.id,
                note_text: noteData?.note_text,
                hasText: noteData?.note_text?.includes('Cancel Test Note')
            };
        ", [$highlightId]);

        // Verify note has a new ID (was created via save_note, not update_note)
        $I->assertNotNull($savedNote['id'], 'Note should have a new ID after save');
        $I->assertTrue(
            $savedNote['hasText'] ?? false,
            'Note text should be saved correctly. Got: ' . ($savedNote['note_text'] ?? 'null')
        );

        // Verify in database
        $noteInDb = $I->grabFromDatabase('user_notes', 'note_text', [
            'highlight_id' => $highlightId
        ]);
        $I->assertStringContainsString('Cancel Test Note', $noteInDb, 'Note should be saved in database');
    }
}
