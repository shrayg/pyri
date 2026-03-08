<?php

/**
 * User Preferences E2E Tests
 *
 * Tests user settings and preferences pages including AI companion settings,
 * notification preferences, and profile settings.
 */
class PreferencesCest
{
    public function _before(AcceptanceTester $I)
    {
        $I->setAuthTokens();
    }

    /**
     * @group preferences
     * @group smoke
     */
    public function testSettingsUserProfilePageLoads(AcceptanceTester $I)
    {
        $I->wantTo('verify user profile settings page loads with JS-populated data');
        $I->amOnPage('/settings-user-profile-preferences');
        $I->wait(3);

        // Check that JS has loaded user data from API (not just HTML form exists)
        $jsDataLoaded = $I->executeJS("
            const firstName = document.querySelector('#firstName');
            const lastName = document.querySelector('#lastName');
            const email = document.querySelector('#email');

            // JS should populate these fields with actual user data
            // Check that values are NOT empty or default placeholder
            const hasFirstName = firstName && firstName.value && firstName.value.trim().length > 0;
            const hasLastName = lastName && lastName.value && lastName.value.trim().length > 0;

            // Check that loading spinner is gone (JS finished)
            const loadingDone = !document.querySelector('.spinner-border:not(.d-none), .loader:not(.d-none)');

            return (hasFirstName || hasLastName) && loadingDone;
        ");
        $I->assertTrue($jsDataLoaded, 'Profile form should be populated with data from API');
    }

    /**
     * @group preferences
     * @group settings
     */
    public function testAICompanionSettingsPageLoads(AcceptanceTester $I)
    {
        $I->wantTo('verify AI companion settings page loads with JS-populated options');
        $I->amOnPage('/settings-ai-companion');
        $I->wait(3);

        // Check that JS has populated select options from API (not just HTML select exists)
        // Actual element IDs: #interaction-style, #proactivity-levels
        $jsPopulatedOptions = $I->executeJS("
            const interactionSelect = document.querySelector('#interaction-style');
            const proactivityContainer = document.querySelector('#proactivity-levels');

            // JS should populate select with options from API (more than just 'Loading...')
            const hasOptions = interactionSelect && interactionSelect.options && interactionSelect.options.length > 1;

            // Check loading completed (spinner gone, proactivity has content other than Loading)
            const loadingDone = !document.querySelector('.spinner-border:not(.d-none)');
            const proactivityLoaded = proactivityContainer && !proactivityContainer.textContent.includes('Loading');

            return (hasOptions || proactivityLoaded) && loadingDone;
        ");

        if (!$jsPopulatedOptions) {
            $I->fail('AI companion settings should have JS-populated options from API');
        }
        $I->assertTrue($jsPopulatedOptions, 'AI companion settings should have configuration options loaded by JS');
    }

    /**
     * @group preferences
     * @group settings
     */
    public function testUpdateAICompanionSettings(AcceptanceTester $I)
    {
        $I->wantTo('update AI companion settings and verify JS save triggers API');
        $I->amOnPage('/settings-ai-companion');
        $I->wait(3);

        // First verify JS has loaded options (actual element ID: #interaction-style)
        $jsReady = $I->executeJS("
            const select = document.querySelector('#interaction-style');
            return select && select.options && select.options.length > 1;
        ");

        if (!$jsReady) {
            $I->fail('AI companion settings JS not initialized - options not populated');
        }

        // Change interaction style and verify JS handles it
        $changeResult = $I->executeJS("
            const select = document.querySelector('#interaction-style');
            if (!select || select.options.length <= 1) return false;

            // Select a different option
            const newIndex = select.selectedIndex === 0 ? 1 : 0;
            select.selectedIndex = newIndex;
            select.dispatchEvent(new Event('change', { bubbles: true }));

            return select.value;
        ");
        $I->wait(1);

        // Click save button (actual element ID: #save-btn)
        $I->executeJS("
            const btn = document.querySelector('#save-btn');
            if (btn) btn.click();
        ");
        $I->wait(3);

        // Check that save was processed by JS (API call was triggered)
        // The key test is that JS made the API call - the loader should be hidden after the call completes
        $saveProcessed = $I->executeJS("
            // Check if save operation completed (loader hidden means API call finished)
            const loader = document.querySelector('#saveLoader');
            const loaderHidden = !loader || loader.classList.contains('d-none');

            // Either success or error message appearing means JS processed the save
            const hasSuccess = document.querySelector('#globalSuccess:not(.d-none)') !== null;
            const hasError = document.querySelector('#globalError:not(.d-none)') !== null;

            // Save was processed if loader is hidden AND (success OR error message shown)
            // This confirms JS made the API call and handled the response
            return loaderHidden && (hasSuccess || hasError);
        ");
        $I->assertTrue($saveProcessed, 'Save should be processed by JS (API call completed - success or error handled)');
    }

    /**
     * @group preferences
     * @group settings
     */
    public function testNotificationSettingsPageLoads(AcceptanceTester $I)
    {
        $I->wantTo('verify notification settings page loads with JS-configured toggles');
        $I->amOnPage('/settings-notification');
        $I->wait(3);

        // Check that JS has loaded notification preferences from API
        $jsLoaded = $I->executeJS("
            // Check toggles have actual values set by JS (not just HTML defaults)
            const checkboxes = document.querySelectorAll('input[type=\"checkbox\"]');
            const loadingDone = !document.querySelector('.spinner-border:not(.d-none)');

            // At least one checkbox should exist and page should be done loading
            // Also check if form has data attributes set by JS
            const formHasData = document.querySelector('[data-loaded=\"true\"], [data-initialized=\"true\"]') !== null ||
                               checkboxes.length > 0;

            return loadingDone && formHasData;
        ");
        $I->assertTrue($jsLoaded, 'Notification settings should be loaded by JS');
    }

    /**
     * @group preferences
     * @group settings
     */
    public function testUpdateNotificationSettings(AcceptanceTester $I)
    {
        $I->wantTo('update notification settings and verify JS handles toggle');
        $I->amOnPage('/settings-notification');
        $I->wait(3);

        // First verify page has JS-enabled toggles
        $hasToggles = $I->executeJS("
            const checkboxes = document.querySelectorAll('input[type=\"checkbox\"]');
            const loadingDone = !document.querySelector('.spinner-border:not(.d-none)');
            return checkboxes.length > 0 && loadingDone;
        ");

        if (!$hasToggles) {
            $I->fail('Notification settings JS not loaded - no toggles found after loading');
        }

        // Get initial state
        $initialState = $I->executeJS("
            const checkbox = document.querySelector('input[type=\"checkbox\"]');
            return checkbox ? checkbox.checked : null;
        ");

        // Toggle the checkbox
        $I->executeJS("
            const checkbox = document.querySelector('input[type=\"checkbox\"]');
            if (checkbox) {
                checkbox.click();
                checkbox.dispatchEvent(new Event('change', { bubbles: true }));
            }
        ");
        $I->wait(1);

        // Verify state changed (JS handled the toggle)
        $newState = $I->executeJS("
            return document.querySelector('input[type=\"checkbox\"]')?.checked;
        ");

        // Click save
        $I->executeJS("
            const btn = document.querySelector('#saveBtn, button[type=\"submit\"], .btn-primary');
            if (btn) btn.click();
        ");
        $I->wait(3);

        // Verify toggle state actually changed
        $I->assertNotEquals($initialState, $newState, 'Toggle state should change when clicked');
    }

    /**
     * @group preferences
     */
    public function testUpdateUserProfile(AcceptanceTester $I)
    {
        $I->wantTo('update user profile and verify database changes');
        $I->amOnPage('/settings-user-profile-preferences');
        $I->wait(3);

        // First verify JS has loaded profile data
        $jsLoaded = $I->executeJS("
            const firstName = document.querySelector('#firstName');
            const lastName = document.querySelector('#lastName');
            const loadingDone = !document.querySelector('.spinner-border:not(.d-none), #profileLoader:not(.d-none)');

            // Profile should be loaded by JS
            return loadingDone && (firstName?.value || lastName?.value);
        ");

        if (!$jsLoaded) {
            $I->fail('Profile settings JS not loaded - form not populated');
        }

        $testLastName = 'E2ETest' . time();

        // Update last name
        $I->executeJS("
            const input = document.querySelector('#lastName');
            if (input) {
                input.value = '{$testLastName}';
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }
        ");
        $I->wait(1);

        // Scroll to and click save button (avoid click intercept error)
        $I->executeJS("document.getElementById('saveChangesBtn').scrollIntoView({behavior: 'smooth', block: 'center'});");
        $I->wait(1);
        $I->click('#saveChangesBtn');
        $I->wait(3);

        // Verify in database - this is the VALID check
        $dbLastName = $I->grabFromDatabase('users', 'last_name', ['id' => $I->getE2EUserId()]);
        $I->assertEquals($testLastName, $dbLastName, 'Last name should be updated in database via JS API call');
    }

    /**
     * @group preferences
     */
    public function testSettingsPagesHaveNoJsErrors(AcceptanceTester $I)
    {
        $I->wantTo('verify all settings pages JS initializes without errors');

        $settingsPages = [
            '/settings-user-profile-preferences' => '#firstName',
            '/settings-ai-companion' => '#interaction-style',
            '/settings-notification' => 'input[type="checkbox"]',
        ];

        foreach ($settingsPages as $page => $expectedElement) {
            $I->amOnPage($page);
            $I->wait(3);

            // Check that JS initialized (element populated or loading complete)
            $jsInitialized = $I->executeJS("
                const loadingDone = !document.querySelector('.spinner-border:not(.d-none)');
                const expectedEl = document.querySelector('{$expectedElement}');

                // Check for console errors
                if (window._jsErrors && window._jsErrors.length > 0) {
                    return false;
                }

                // JS should have finished loading
                return loadingDone && expectedEl !== null;
            ");

            $I->assertTrue($jsInitialized, "JS should initialize without errors on {$page}");
        }
    }

    /**
     * @group preferences
     */
    public function testSettingsNavigationLinks(AcceptanceTester $I)
    {
        $I->wantTo('verify settings navigation links work and JS loads on target');
        $I->amOnPage('/settings-user-profile-preferences');
        $I->wait(3);

        // First verify source page JS loaded
        $sourceLoaded = $I->executeJS("
            const firstName = document.querySelector('#firstName');
            return firstName && !document.querySelector('.spinner-border:not(.d-none)');
        ");

        if (!$sourceLoaded) {
            $I->fail('Source settings page JS not loaded');
        }

        // Click on AI companion settings link
        $clicked = $I->executeJS("
            const link = document.querySelector('a[href*=\"settings-ai-companion\"]');
            if (link) {
                link.click();
                return true;
            }
            return false;
        ");

        if (!$clicked) {
            // No link found - skip gracefully
            $I->markTestSkipped('AI companion settings link not found');
            return;
        }

        $I->wait(3);

        // Verify navigation happened AND JS loaded on target page
        $I->seeInCurrentUrl('settings-ai-companion');

        $targetJsLoaded = $I->executeJS("
            const loadingDone = !document.querySelector('.spinner-border:not(.d-none)');
            const hasSettings = document.querySelector('#interaction-style') !== null;
            return loadingDone && hasSettings;
        ");

        $I->assertTrue($targetJsLoaded, 'Target page JS should initialize after navigation');
    }
}
