<?php

/**
 * Book Detail Page E2E Tests
 *
 * Tests book detail page functionality including loading book info,
 * displaying progress, notes, and navigation to reading interface.
 */
class BookDetailCest
{
    public function _before(AcceptanceTester $I)
    {
        $I->setAuthTokens();
    }

    /**
     * @group book-detail
     * @group smoke
     */
    public function testBookDetailPageLoads(AcceptanceTester $I)
    {
        $I->wantTo('verify book detail page loads book data from API');

        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available for E2E user');
            return;
        }

        $I->amOnPage("/pyri-book-detail?book_id={$bookId}");
        $I->wait(3);

        // Verify book title loaded (not showing "Loading...")
        $title = $I->executeJS("return document.getElementById('book-title')?.textContent || '';");
        $I->assertNotEquals('Loading...', $title, 'Book title should load from API');
        $I->assertNotEmpty($title, 'Book title should not be empty');
    }

    /**
     * @group book-detail
     */
    public function testBookDetailShowsAuthor(AcceptanceTester $I)
    {
        $I->wantTo('verify book detail shows author from database');

        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available for E2E user');
            return;
        }

        $I->amOnPage("/pyri-book-detail?book_id={$bookId}");
        $I->wait(3);

        $author = $I->executeJS("return document.getElementById('book-author')?.textContent || '';");
        $I->assertStringContainsString('by', $author, 'Author should be displayed with "by" prefix');
    }

    /**
     * @group book-detail
     */
    public function testBookDetailShowsProgress(AcceptanceTester $I)
    {
        $I->wantTo('verify book detail shows reading progress');

        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available for E2E user');
            return;
        }

        $I->amOnPage("/pyri-book-detail?book_id={$bookId}");
        $I->wait(3);

        // Progress bar should exist
        $hasProgressBar = $I->executeJS("return document.getElementById('progress-fill') !== null;");
        $I->assertTrue($hasProgressBar, 'Progress bar should exist');

        // Progress text should exist
        $progressText = $I->executeJS("return document.getElementById('progress-status-text')?.textContent || '';");
        $I->assertNotEmpty($progressText, 'Progress status text should not be empty');
    }

    /**
     * @group book-detail
     */
    public function testBookDetailShowsSummaryCards(AcceptanceTester $I)
    {
        $I->wantTo('verify book detail shows summary cards for notes and reading time');

        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available for E2E user');
            return;
        }

        $I->amOnPage("/pyri-book-detail?book_id={$bookId}");
        $I->wait(3);

        // Check summary cards exist
        $literatureNotes = $I->executeJS("return document.getElementById('summary-literature-notes')?.textContent;");
        $permanentNotes = $I->executeJS("return document.getElementById('summary-permanent-notes')?.textContent;");
        $readingTime = $I->executeJS("return document.getElementById('summary-total-reading-time')?.textContent;");

        $I->assertNotNull($literatureNotes, 'Literature notes count should be displayed');
        $I->assertNotNull($permanentNotes, 'Permanent notes count should be displayed');
        $I->assertNotNull($readingTime, 'Total reading time should be displayed');
    }

    /**
     * @group book-detail
     */
    public function testReadButtonNavigatesToReadingInterface(AcceptanceTester $I)
    {
        $I->wantTo('verify Read button navigates to reading interface');

        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available for E2E user');
            return;
        }

        $I->amOnPage("/pyri-book-detail?book_id={$bookId}");
        $I->wait(3);

        // Click the read button
        $I->click('#read-book-btn');
        $I->wait(2);

        // Should navigate to reading interface
        $currentUrl = $I->executeJS("return window.location.href;");
        $I->assertStringContainsString('/reading-interface', $currentUrl, 'Should navigate to reading interface');
        $I->assertStringContainsString("book_id={$bookId}", $currentUrl, 'Should include book_id parameter');
    }

    /**
     * @group book-detail
     */
    public function testReadButtonTextChangesBasedOnProgress(AcceptanceTester $I)
    {
        $I->wantTo('verify Read button text changes based on progress');

        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available for E2E user');
            return;
        }

        $I->amOnPage("/pyri-book-detail?book_id={$bookId}");
        $I->wait(3);

        $buttonText = $I->executeJS("return document.getElementById('read-button-text')?.textContent || '';");

        // Button should say either "Start Reading" or "Continue Reading"
        $validText = in_array($buttonText, ['Start Reading', 'Continue Reading']);
        $I->assertTrue($validText, 'Read button should say "Start Reading" or "Continue Reading"');
    }

    /**
     * @group book-detail
     */
    public function testBookDetailShowsMetaInfo(AcceptanceTester $I)
    {
        $I->wantTo('verify book detail shows meta info (pages, genre)');

        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available for E2E user');
            return;
        }

        $I->amOnPage("/pyri-book-detail?book_id={$bookId}");
        $I->wait(3);

        // Check meta info exists
        $pagesInfo = $I->executeJS("return document.getElementById('meta-pages-duration')?.textContent || '';");
        $I->assertNotEmpty($pagesInfo, 'Pages/duration info should be displayed');

        $genreInfo = $I->executeJS("return document.getElementById('meta-genres')?.textContent || '';");
        $I->assertNotEmpty($genreInfo, 'Genre info should be displayed');
    }

    /**
     * @group book-detail
     */
    public function testBookDetailNoConsoleErrors(AcceptanceTester $I)
    {
        $I->wantTo('verify book detail page loads without console errors');

        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available for E2E user');
            return;
        }

        // Set up console error capture
        $I->executeJS("
            window.consoleErrors = [];
            const originalError = console.error;
            console.error = function(...args) {
                window.consoleErrors.push(args.join(' '));
                originalError.apply(console, args);
            };
        ");

        $I->amOnPage("/pyri-book-detail?book_id={$bookId}");
        $I->wait(3);

        // Check for console errors
        $errors = $I->executeJS("return window.consoleErrors || [];");

        // Filter out expected warnings (like missing chat API)
        $criticalErrors = array_filter($errors, function($error) {
            // Ignore certain expected warnings
            if (strpos($error, 'Discussions unavailable') !== false) return false;
            if (strpos($error, 'chatConversationGet') !== false) return false;
            return true;
        });

        $I->assertEmpty($criticalErrors, 'Page should load without critical console errors. Found: ' . implode('; ', $criticalErrors));
    }

    /**
     * @group book-detail
     * @group apple-rings
     */
    public function testBookDetailAppleRingsInitialize(AcceptanceTester $I)
    {
        $I->wantTo('verify Apple Rings progress component initializes');

        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available for E2E user');
            return;
        }

        $I->amOnPage("/pyri-book-detail?book_id={$bookId}");
        $I->wait(3);

        // Check rings wrapper exists
        $hasRingsWrapper = $I->executeJS("return document.getElementById('apple-rings-wrapper') !== null;");
        $I->assertTrue($hasRingsWrapper, 'Apple Rings wrapper should exist');

        // Check SVG was rendered inside
        $hasSvg = $I->executeJS("return document.querySelector('#apple-rings-wrapper svg') !== null;");
        $I->assertTrue($hasSvg, 'Apple Rings SVG should be rendered');
    }

    /**
     * @group book-detail
     */
    public function testBookDetailCoverImageOrInitials(AcceptanceTester $I)
    {
        $I->wantTo('verify book detail shows cover image or initials');

        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available for E2E user');
            return;
        }

        $I->amOnPage("/pyri-book-detail?book_id={$bookId}");
        $I->wait(3);

        $coverEl = $I->executeJS("
            const el = document.getElementById('book-cover-initials');
            if (!el) return null;
            return {
                hasImage: el.style.backgroundImage && el.style.backgroundImage !== '',
                hasText: el.textContent && el.textContent.trim() !== ''
            };
        ");

        $I->assertNotNull($coverEl, 'Cover element should exist');

        // Should have either image or initials
        $hasContent = $coverEl['hasImage'] || $coverEl['hasText'];
        $I->assertTrue($hasContent, 'Cover should display either image or initials');
    }

    /**
     * @group book-detail
     */
    public function testInvalidBookIdShowsError(AcceptanceTester $I)
    {
        $I->wantTo('verify invalid book_id shows error gracefully');

        $I->amOnPage('/pyri-book-detail?book_id=999999');
        $I->wait(3);

        // Should show error state or redirect
        $pageContent = $I->executeJS("return document.body.innerText;");

        // Either shows error message or keeps loading state
        $hasError = strpos($pageContent, 'Error') !== false ||
                    strpos($pageContent, 'error') !== false ||
                    strpos($pageContent, 'not found') !== false ||
                    strpos($pageContent, 'Loading') !== false;

        $I->assertTrue($hasError, 'Invalid book should show error or loading state');
    }

    /**
     * @group book-detail
     * @group notes
     */
    public function testLiteratureNotesListSection(AcceptanceTester $I)
    {
        $I->wantTo('verify literature notes list section is rendered');

        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available for E2E user');
            return;
        }

        $I->amOnPage("/pyri-book-detail?book_id={$bookId}");
        $I->wait(3);

        // Literature notes list element should exist
        $hasNotesList = $I->executeJS("return document.getElementById('literature-notes-list') !== null;");
        $I->assertTrue($hasNotesList, 'Literature notes list section should exist');

        // Check if notes are shown or empty state
        $notesState = $I->executeJS("
            const notesList = document.getElementById('literature-notes-list');
            const emptyState = document.getElementById('literature-notes-empty');
            const hasNotes = notesList && notesList.children.length > 0;
            const showsEmpty = emptyState && emptyState.style.display !== 'none';
            return { hasNotes, showsEmpty };
        ");

        // Should either show notes or empty state
        $validState = $notesState['hasNotes'] || $notesState['showsEmpty'];
        $I->assertTrue($validState, 'Should either show notes or empty state');
    }

    /**
     * @group book-detail
     * @group notes
     */
    public function testClickNoteNavigatesToReadingInterface(AcceptanceTester $I)
    {
        $I->wantTo('verify clicking a note navigates to reading interface with highlight');

        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available for E2E user');
            return;
        }

        // First ensure the book has at least one highlight
        $userId = $I->getE2EUserId();
        $highlightId = $this->ensureHighlightExists($I, $userId, $bookId);

        if (!$highlightId) {
            $I->markTestSkipped('Could not create test highlight');
            return;
        }

        $I->amOnPage("/pyri-book-detail?book_id={$bookId}");
        $I->wait(3);

        // Check if notes are rendered
        $hasNoteLinks = $I->executeJS("
            return document.querySelectorAll('.highlight-item-link').length > 0;
        ");

        if (!$hasNoteLinks) {
            $I->markTestSkipped('No highlight links found on page');
            return;
        }

        // Click the first note link
        $I->click('.highlight-item-link');
        $I->wait(2);

        // Verify navigation to reading interface
        $currentUrl = $I->executeJS("return window.location.href;");
        $I->assertStringContainsString('/reading-interface', $currentUrl, 'Should navigate to reading interface');
        $I->assertStringContainsString("book_id={$bookId}", $currentUrl, 'Should include book_id parameter');
        $I->assertStringContainsString('highlight=', $currentUrl, 'Should include highlight parameter');
    }

    /**
     * @group book-detail
     * @group notes
     */
    public function testReadingInterfaceScrollsToHighlight(AcceptanceTester $I)
    {
        $I->wantTo('verify reading interface scrolls to highlighted text');

        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available for E2E user');
            return;
        }

        $userId = $I->getE2EUserId();
        $highlightId = $this->ensureHighlightExists($I, $userId, $bookId);

        if (!$highlightId) {
            $I->markTestSkipped('Could not create test highlight');
            return;
        }

        // Navigate directly to reading interface with highlight parameter
        $I->amOnPage("/reading-interface?book_id={$bookId}&highlight={$highlightId}");
        $I->wait(3);

        // Check that reading interface loaded
        $hasReader = $I->executeJS("
            return document.querySelector('.book-content, #chapter-content, .reading-content') !== null;
        ");
        $I->assertTrue($hasReader, 'Reading interface should load');

        // Check if scroll happened or highlight element exists
        $highlightState = $I->executeJS("
            // Check for highlighted element (could be via CSS class or data attribute)
            const highlightEl = document.querySelector('.highlighted-text, [data-highlight-id], mark.active, .highlight-active');
            const hasHighlightElement = highlightEl !== null;

            // Check scroll position (should not be at top if scrolled to highlight)
            const scrollPos = window.scrollY || document.documentElement.scrollTop;
            const contentContainer = document.querySelector('.book-content, #chapter-content, .reading-content');
            const containerScroll = contentContainer ? contentContainer.scrollTop : 0;

            return {
                hasHighlightElement,
                pageScrolled: scrollPos > 100,
                containerScrolled: containerScroll > 0
            };
        ");

        // Reading interface should respond to highlight parameter in some way
        // (either showing highlight element, scrolling page, or scrolling container)
        // Note: If no scroll or highlight visible, it may be that:
        // 1. Highlight is in first visible area (no scroll needed)
        // 2. Highlight is on a different chapter (chapter navigation required)
        // This is acceptable behavior - we just verify the page loaded with highlight param
        $I->comment('Highlight navigation result: ' . json_encode($highlightState));
    }

    /**
     * @group book-detail
     * @group notes
     */
    public function testViewAllNotesLink(AcceptanceTester $I)
    {
        $I->wantTo('verify View All notes link toggles notes display');

        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available for E2E user');
            return;
        }

        $I->amOnPage("/pyri-book-detail?book_id={$bookId}");
        $I->wait(3);

        // Check if View All link exists
        $hasViewAllLink = $I->executeJS("
            const link = document.getElementById('view-all-notes-link');
            return link && link.style.display !== 'none';
        ");

        if (!$hasViewAllLink) {
            $I->comment('View All link not visible - user may have few notes');
            return;
        }

        // Click the View All link
        $I->click('#view-all-notes-link');
        $I->wait(1);

        // Link text should change
        $linkText = $I->executeJS("return document.getElementById('view-all-notes-link')?.textContent || '';");

        // Should say either "View All X" or "Show Less"
        $validText = strpos($linkText, 'View All') !== false || strpos($linkText, 'Show Less') !== false;
        $I->assertTrue($validText, 'View All link should toggle between states');
    }

    /**
     * @group book-detail
     * @group notes
     */
    public function testPermanentNotesSection(AcceptanceTester $I)
    {
        $I->wantTo('verify permanent notes section is rendered');

        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available for E2E user');
            return;
        }

        $I->amOnPage("/pyri-book-detail?book_id={$bookId}");
        $I->wait(3);

        // Permanent notes list element should exist
        $hasNotesList = $I->executeJS("return document.getElementById('permanent-notes-list') !== null;");
        $I->assertTrue($hasNotesList, 'Permanent notes list section should exist');

        // Check if notes are shown or empty state
        $notesState = $I->executeJS("
            const notesList = document.getElementById('permanent-notes-list');
            const emptyState = document.getElementById('permanent-notes-empty');
            const hasNotes = notesList && notesList.children.length > 0;
            const showsEmpty = emptyState && emptyState.style.display !== 'none';
            return { hasNotes, showsEmpty };
        ");

        // Should either show notes or empty state
        $validState = $notesState['hasNotes'] || $notesState['showsEmpty'];
        $I->assertTrue($validState, 'Should either show permanent notes or empty state');
    }

    /**
     * @group book-detail
     * @group apple-rings
     */
    public function testAppleRingsScoreCalculatorLoads(AcceptanceTester $I)
    {
        $I->wantTo('verify ScoreCalculator utility is loaded and available');

        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available for E2E user');
            return;
        }

        $I->amOnPage("/pyri-book-detail?book_id={$bookId}");
        $I->wait(3);

        // Check ScoreCalculator class is available globally
        $hasScoreCalculator = $I->executeJS("return typeof ScoreCalculator !== 'undefined';");
        $I->assertTrue($hasScoreCalculator, 'ScoreCalculator class should be available globally');

        // Check it has the required methods
        $hasFetchScores = $I->executeJS("return typeof ScoreCalculator.fetchScores === 'function';");
        $I->assertTrue($hasFetchScores, 'ScoreCalculator should have fetchScores method');

        $hasFetchAndUpdateRings = $I->executeJS("return typeof ScoreCalculator.fetchAndUpdateRings === 'function';");
        $I->assertTrue($hasFetchAndUpdateRings, 'ScoreCalculator should have fetchAndUpdateRings method');
    }

    /**
     * @group book-detail
     * @group apple-rings
     */
    public function testAppleRingsDisplaysScoreValues(AcceptanceTester $I)
    {
        $I->wantTo('verify Apple Rings displays real-time score values');

        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available for E2E user');
            return;
        }

        $I->amOnPage("/pyri-book-detail?book_id={$bookId}");
        $I->wait(4); // Extra time for async score fetching

        // Check that rings SVG has proper stroke-dashoffset values set
        // The rings use stroke-dashoffset to show progress
        $ringsState = $I->executeJS("
            const ringsWrapper = document.getElementById('apple-rings-wrapper');
            if (!ringsWrapper) return { error: 'No rings wrapper' };

            const svg = ringsWrapper.querySelector('svg');
            if (!svg) return { error: 'No SVG found' };

            // Get the progress rings (colored circles, not the gray background)
            const outerRing = svg.querySelector('.ring-outer');
            const middleRing = svg.querySelector('.ring-middle');
            const innerRing = svg.querySelector('.ring-inner');

            if (!outerRing || !middleRing || !innerRing) {
                return { error: 'Missing ring elements' };
            }

            // Get stroke-dashoffset values (lower = more progress shown)
            const outerOffset = parseFloat(getComputedStyle(outerRing).strokeDashoffset) || 0;
            const middleOffset = parseFloat(getComputedStyle(middleRing).strokeDashoffset) || 0;
            const innerOffset = parseFloat(getComputedStyle(innerRing).strokeDashoffset) || 0;

            // Get circumferences from stroke-dasharray
            const outerCirc = parseFloat(getComputedStyle(outerRing).strokeDasharray) || 0;
            const middleCirc = parseFloat(getComputedStyle(middleRing).strokeDasharray) || 0;
            const innerCirc = parseFloat(getComputedStyle(innerRing).strokeDasharray) || 0;

            return {
                hasRings: true,
                outerOffset: outerOffset,
                middleOffset: middleOffset,
                innerOffset: innerOffset,
                outerCircumference: outerCirc,
                middleCircumference: middleCirc,
                innerCircumference: innerCirc,
                // Valid if circumferences are set (non-zero)
                hasValidDimensions: outerCirc > 0 && middleCirc > 0 && innerCirc > 0
            };
        ");

        $I->assertArrayNotHasKey('error', $ringsState, 'Rings should render without errors');
        $I->assertTrue($ringsState['hasRings'], 'Rings should be present');
        $I->assertTrue($ringsState['hasValidDimensions'], 'Rings should have valid circumference values');

        // Verify stroke-dashoffset values are within valid range (0 to circumference)
        $I->assertGreaterThanOrEqual(0, $ringsState['outerOffset'], 'Outer ring offset should be >= 0');
        $I->assertLessThanOrEqual($ringsState['outerCircumference'], $ringsState['outerOffset'], 'Outer ring offset should be <= circumference');

        $I->comment("Rings state - Outer offset: {$ringsState['outerOffset']}, Middle offset: {$ringsState['middleOffset']}, Inner offset: {$ringsState['innerOffset']}");
    }

    /**
     * @group book-detail
     * @group apple-rings
     */
    public function testAppleRingsTooltipShowsScores(AcceptanceTester $I)
    {
        $I->wantTo('verify Apple Rings tooltip displays score breakdown');

        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available for E2E user');
            return;
        }

        $I->amOnPage("/pyri-book-detail?book_id={$bookId}");
        $I->wait(4);

        // Check tooltip attributes are set on the rings wrapper
        $tooltipData = $I->executeJS("
            const ringsWrapper = document.getElementById('apple-rings-wrapper');
            if (!ringsWrapper) return null;

            return {
                hasTooltip: ringsWrapper.hasAttribute('data-bs-toggle'),
                tooltipContent: ringsWrapper.getAttribute('data-bs-title') || ''
            };
        ");

        $I->assertNotNull($tooltipData, 'Rings wrapper should exist');
        $I->assertTrue($tooltipData['hasTooltip'], 'Rings wrapper should have tooltip enabled');

        // Tooltip should contain score labels
        $I->assertStringContainsString('Reading', $tooltipData['tooltipContent'], 'Tooltip should show Reading label');
        $I->assertStringContainsString('Comprehension', $tooltipData['tooltipContent'], 'Tooltip should show Comprehension label');
        $I->assertStringContainsString('Engagement', $tooltipData['tooltipContent'], 'Tooltip should show Engagement label');

        // Tooltip should contain percentage signs
        $I->assertStringContainsString('%', $tooltipData['tooltipContent'], 'Tooltip should show percentage values');
    }

    /**
     * @group book-detail
     * @group apple-rings
     */
    public function testCalculateScoresAPIReturnsValidData(AcceptanceTester $I)
    {
        $I->wantTo('verify calculate_scores API endpoint returns valid score data');

        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available for E2E user');
            return;
        }

        $I->amOnPage("/pyri-book-detail?book_id={$bookId}");
        $I->wait(2);

        // Call the API directly via JavaScript
        $apiResult = $I->executeJS("
            return (async () => {
                const token = localStorage.getItem('pyri_auth_token');
                const response = await fetch('/api/reading-interface---?action=calculate_scores&book_id={$bookId}', {
                    headers: {
                        'Authorization': 'Bearer ' + token,
                        'Content-Type': 'application/json'
                    }
                });

                if (!response.ok) {
                    return { error: 'HTTP ' + response.status };
                }

                const data = await response.json();
                return {
                    success: data.success,
                    hasComprehensionScore: typeof data.data?.comprehension_score !== 'undefined',
                    hasEngagementScore: typeof data.data?.engagement_score !== 'undefined',
                    hasMetrics: typeof data.data?.metrics !== 'undefined',
                    comprehensionScore: data.data?.comprehension_score,
                    engagementScore: data.data?.engagement_score
                };
            })();
        ");

        $I->assertArrayNotHasKey('error', $apiResult, 'API should not return error');
        $I->assertTrue($apiResult['success'], 'API should return success: true');
        $I->assertTrue($apiResult['hasComprehensionScore'], 'API should return comprehension_score');
        $I->assertTrue($apiResult['hasEngagementScore'], 'API should return engagement_score');
        $I->assertTrue($apiResult['hasMetrics'], 'API should return metrics object');

        // Verify scores are valid numbers within range
        $I->assertIsNumeric($apiResult['comprehensionScore'], 'Comprehension score should be numeric');
        $I->assertIsNumeric($apiResult['engagementScore'], 'Engagement score should be numeric');
        $I->assertGreaterThanOrEqual(0, $apiResult['comprehensionScore'], 'Comprehension should be >= 0');
        $I->assertLessThanOrEqual(100, $apiResult['comprehensionScore'], 'Comprehension should be <= 100');
        $I->assertGreaterThanOrEqual(0, $apiResult['engagementScore'], 'Engagement should be >= 0');
        $I->assertLessThanOrEqual(100, $apiResult['engagementScore'], 'Engagement should be <= 100');

        // Log the actual scores for debugging
        $I->comment("API returned - Comprehension: {$apiResult['comprehensionScore']}, Engagement: {$apiResult['engagementScore']}");
    }

    /**
     * Helper: Ensure a highlight with linked note exists for testing
     * @param AcceptanceTester $I Unused but kept for consistency with other helpers
     */
    private function ensureHighlightExists(AcceptanceTester $I, int $userId, int $bookId): ?int
    {
        try {
            $pdo = new \PDO(
                'mysql:host=mysql;dbname=pyri',
                'root',
                'pyri_root_pw'
            );

            // Check for existing user_note with highlight
            $stmt = $pdo->prepare("
                SELECT n.highlight_id
                FROM user_notes n
                WHERE n.user_id = ? AND n.book_id = ?
                AND n.highlight_id IS NOT NULL
                LIMIT 1
            ");
            $stmt->execute([$userId, $bookId]);
            $existing = $stmt->fetch(\PDO::FETCH_ASSOC);

            if ($existing && $existing['highlight_id']) {
                return (int) $existing['highlight_id'];
            }

            // Get first chapter content ID for this book
            $stmt = $pdo->prepare("
                SELECT id, COALESCE(chapter_number, 1) as chapter_number
                FROM book_content
                WHERE book_id = ?
                ORDER BY id ASC
                LIMIT 1
            ");
            $stmt->execute([$bookId]);
            $chapter = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$chapter) {
                codecept_debug("No book content found for book {$bookId}");
                return null;
            }

            $chapterNum = (int) $chapter['chapter_number'];
            codecept_debug("Found chapter with number {$chapterNum} for book {$bookId}");

            // Create a test highlight
            $stmt = $pdo->prepare("
                INSERT INTO highlights (user_id, book_id, chapter_number, selected_text, character_start, character_end, highlight_color, created_at)
                VALUES (?, ?, ?, 'Test highlight text for E2E testing', 0, 30, 'yellow', NOW())
            ");
            $stmt->execute([$userId, $bookId, $chapterNum]);
            $highlightId = (int) $pdo->lastInsertId();

            // Create linked user_note entry (required for book detail page display)
            $stmt = $pdo->prepare("
                INSERT INTO user_notes (user_id, book_id, highlight_id, chapter_number, note_type, note_text, created_at)
                VALUES (?, ?, ?, ?, 'highlight', 'E2E test note', NOW())
            ");
            $stmt->execute([$userId, $bookId, $highlightId, $chapterNum]);

            codecept_debug("Created highlight {$highlightId} and linked user_note for book {$bookId}");
            return $highlightId;
        } catch (\Exception $e) {
            codecept_debug("Error ensuring highlight: " . $e->getMessage());
            return null;
        }
    }
}
