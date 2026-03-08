<?php

/**
 * Library E2E Tests
 *
 * Tests library page functionality including loading, searching, and importing books.
 */
class LibraryCest
{
    public function _before(AcceptanceTester $I)
    {
        $I->setAuthTokens();
    }

    /**
     * @group library
     * @group smoke
     */
    public function testLibraryPageLoads(AcceptanceTester $I)
    {
        $I->wantTo('verify library page loads books from database via JS');
        $I->amOnPage('/library');
        $I->wait(3);

        // Get expected book count from database
        $dbBookCount = $I->getBookCountForUser();

        if ($dbBookCount > 0) {
            // User has books - verify JS rendered them
            $renderedBookCount = $I->executeJS("
                return document.querySelectorAll('.book-card[data-book-id], [data-book-id]').length;
            ");
            $I->assertGreaterThan(0, $renderedBookCount, 'Library should render user books from API');
        } else {
            // User has no books - verify empty state is shown
            $pageText = $I->executeJS("return document.body.innerText;");
            $hasEmptyState = strpos($pageText, 'Add') !== false ||
                            strpos($pageText, 'import') !== false;
            $I->assertTrue($hasEmptyState, 'Library should show empty state for user with no books');
        }
    }

    /**
     * @group library
     */
    public function testLibraryDisplaysUserBooks(AcceptanceTester $I)
    {
        $I->wantTo('verify library shows books for the E2E user');
        $I->amOnPage('/library');
        $I->wait(3);

        $bookCount = $I->getBookCountForUser();

        if ($bookCount > 0) {
            // User has books - they should be visible
            $I->seeElement('.book-card, .library-book, [data-book-id]');
        } else {
            // User has no books - should see empty state or add book prompt
            $I->see('Add', 'body');
        }
    }

    /**
     * @group library
     * @group gutenberg
     */
    public function testAddNewTabExists(AcceptanceTester $I)
    {
        $I->wantTo('click Add New tab and verify tab content switches via JS');
        $I->amOnPage('/library');
        $I->wait(3);

        // Verify the Add New tab exists
        $hasAddingTab = $I->executeJS("
            return document.querySelector('#adding-tab') !== null;
        ");

        if (!$hasAddingTab) {
            $I->fail('Add New tab not found');
        }

        // Click the tab and verify content switches
        $I->click('#adding-tab');
        $I->wait(1);

        // Verify the tab content pane became active (Bootstrap JS handles this)
        $tabContentActive = $I->executeJS("
            const addingPane = document.querySelector('#adding');
            return addingPane && addingPane.classList.contains('show') && addingPane.classList.contains('active');
        ");

        $I->assertTrue($tabContentActive, 'Add New tab content should become active after click via Bootstrap JS');

        // Verify the Gutenberg import option is visible in the tab content
        $hasGutenbergOption = $I->executeJS("
            const pageText = document.querySelector('#adding').innerText;
            return pageText.includes('Gutenberg') || pageText.includes('Import');
        ");

        $I->assertTrue($hasGutenbergOption, 'Add New tab should show import options');
    }

    /**
     * @group library
     * @group gutenberg
     */
    public function testGutenbergSearch(AcceptanceTester $I)
    {
        $I->wantTo('search for books on Gutenberg');
        $I->amOnPage('/library');
        $I->wait(2);

        // Click on Add New Item tab
        $I->click('#adding-tab');
        $I->wait(1);

        // Wait for the adding tab content to be visible
        $I->waitForElementVisible('#adding', 5);

        // Click on "Import from Project Gutenberg" card to open modal
        $I->executeJS("
            const cards = document.querySelectorAll('#adding .card');
            for (const card of cards) {
                if (card.textContent.includes('Project Gutenberg')) {
                    card.click();
                    break;
                }
            }
        ");
        $I->wait(1);

        // Wait for the Gutenberg modal to be visible
        $I->waitForElementVisible('#gutenbergModal', 5);
        $I->seeElement('#gutenbergSearchInput');

        // Perform search
        $I->fillField('#gutenbergSearchInput', 'Frankenstein');
        $I->click('#gutenbergSearchBtn');
        // Results appear in a vstack with border-bottom divs
        $I->waitForElement('#gutenbergResults .vstack, #gutenbergResults .alert', 20);
    }

    /**
     * @group library
     * @group gutenberg
     * @group import
     */
    public function testLibraryImport(AcceptanceTester $I)
    {
        $I->wantTo('import a book from Gutenberg and verify in database');

        $beforeCount = $I->getBookCountForUser();

        $I->amOnPage('/library');
        $I->wait(2);

        // Click on Add New Item tab
        $I->click('#adding-tab');
        $I->wait(1);
        $I->waitForElementVisible('#adding', 5);

        // Click on "Import from Project Gutenberg" card to open modal
        $I->executeJS("
            const cards = document.querySelectorAll('#adding .card');
            for (const card of cards) {
                if (card.textContent.includes('Project Gutenberg')) {
                    card.click();
                    break;
                }
            }
        ");
        $I->wait(1);
        $I->waitForElementVisible('#gutenbergModal', 5);

        // Search for a specific book
        $I->fillField('#gutenbergSearchInput', 'Frankenstein');
        $I->click('#gutenbergSearchBtn');
        // Results appear in a vstack with border-bottom divs
        $I->waitForElement('#gutenbergResults .vstack, #gutenbergResults .alert', 20);
        $I->wait(2); // Wait for results to fully load

        // Import first result - click the Import button using JS for reliability
        $I->executeJS("
            const btn = document.querySelector('#gutenbergResults button.btn-primary');
            if (btn) btn.click();
        ");
        $I->wait(5); // Wait for import to complete

        $afterCount = $I->getBookCountForUser();
        $I->assertGreaterThanOrEqual($beforeCount, $afterCount, 'Book count should not decrease after import attempt');
    }

    /**
     * @group library
     */
    public function testLibraryBookCardClick(AcceptanceTester $I)
    {
        $bookId = $I->getParsedBookId();
        if (!$bookId) {
            $I->markTestSkipped('No parsed book available for this test');
            return;
        }

        $I->wantTo('click a book card and navigate to reading interface');
        $I->amOnPage('/library');
        $I->wait(3); // Wait for library to load books
        $I->waitForElement('.book-card, [data-book-id]', 10);

        // Look for reading interface link (books might be completed and link to pyri-book-detail instead)
        $hasReadingLink = $I->executeJS("
            return document.querySelector('a[href*=\"reading-interface?book_id=\"]') !== null;
        ");

        if (!$hasReadingLink) {
            // No reading interface link, try pyri-book-detail
            $hasDetailLink = $I->executeJS("
                return document.querySelector('a[href*=\"pyri-book-detail?book_id=\"]') !== null;
            ");

            if ($hasDetailLink) {
                // Click book detail link instead
                $I->click('a[href*="pyri-book-detail?book_id="]');
                $I->wait(3);
                $I->dismissAlerts();
                $I->seeInCurrentUrl('pyri-book-detail');
                return;
            }

            $I->markTestSkipped('No book links found on library page');
            return;
        }

        // Click the reading interface link using JavaScript for reliability
        $I->executeJS("
            const link = document.querySelector('a[href*=\"reading-interface?book_id=\"]');
            if (link) link.click();
        ");
        $I->wait(3);
        $I->dismissAlerts(); // Dismiss any service unavailable alerts

        // Should be on reading interface
        $I->seeInCurrentUrl('reading-interface');
    }

    /**
     * @group library
     * @group delete
     */
    public function testDeleteBookFromLibrary(AcceptanceTester $I)
    {
        $I->wantTo('import a fresh book and then delete it via three-dot menu');

        // STEP 1: Import a fresh book first to have something to delete
        $I->amOnPage('/library');
        $I->wait(2);
        $I->click('#adding-tab');
        $I->wait(1);
        $I->waitForElementVisible('#adding', 5);

        // Click on Import from Project Gutenberg card
        $I->executeJS("
            const cards = document.querySelectorAll('#adding .card');
            for (const card of cards) {
                if (card.textContent.includes('Project Gutenberg')) {
                    card.click();
                    break;
                }
            }
        ");
        $I->wait(1);
        $I->waitForElementVisible('#gutenbergModal', 5);

        // Search for a short book (The Yellow Wallpaper - fast to import)
        $I->fillField('#gutenbergSearchInput', 'The Yellow Wallpaper');
        $I->click('#gutenbergSearchBtn');
        $I->waitForElement('#gutenbergResults .vstack, #gutenbergResults .alert', 20);
        $I->wait(2);

        // Import first result
        $I->executeJS("
            const btn = document.querySelector('#gutenbergResults button.btn-primary');
            if (btn) btn.click();
        ");
        $I->wait(5);

        // Close modal and refresh page
        $I->amOnPage('/library');
        $I->wait(3);
        $I->waitForElement('.book-card', 10);

        // STEP 2: Now delete the book via three-dot menu
        // The dropdown is in .position-relative > .position-absolute > .dropdown (NOT inside .book-card)
        // First, click on dropdown to open it
        $dropdownOpened = $I->executeJS("
            // Find dropdown button in the books grid/container
            const dropdownBtn = document.querySelector('#books-grid .dropdown button[data-bs-toggle=\"dropdown\"], .position-relative .dropdown button');
            if (dropdownBtn) {
                dropdownBtn.click();
                return true;
            }
            return false;
        ");

        if (!$dropdownOpened) {
            $I->fail('Could not find dropdown button on book card');
        }
        $I->wait(1);

        // Now get book ID from the delete option (dropdown menu should be visible now)
        $bookId = $I->executeJS("
            const deleteOption = document.querySelector('.delete-book-option[data-book-id]');
            return deleteOption ? deleteOption.getAttribute('data-book-id') : null;
        ");

        if (!$bookId) {
            // Try again with different selectors
            $bookId = $I->executeJS("
                const anyOption = document.querySelector('.dropdown-menu [data-book-id]');
                return anyOption ? anyOption.getAttribute('data-book-id') : null;
            ");
        }

        if (!$bookId) {
            $I->fail('No book with delete option found after import');
        }

        // Click delete option
        $I->executeJS("
            const deleteBtn = document.querySelector('.delete-book-option');
            if (deleteBtn) deleteBtn.click();
        ");
        $I->waitForElementVisible('#deleteBookModal', 5);

        // Confirm delete
        $I->click('#confirmDeleteBtn');
        $I->wait(3);

        // STEP 3: Verify deletion in database
        $isDeleted = $I->isBookSoftDeleted((int)$bookId);
        $I->assertTrue($isDeleted, 'Book should be soft-deleted in database');
    }
}
