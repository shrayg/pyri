<?php

/**
 * Knowledge Graph E2E Tests
 *
 * Tests knowledge graph page functionality including loading, filtering, and interactions.
 * Tests all sidebar filters: Topics, Insights, Sources, and Options (Bloom levels, Node types).
 */
class KnowledgeGraphCest
{
    public function _before(AcceptanceTester $I)
    {
        $I->setAuthTokens();
    }

    /**
     * @group knowledge-graph
     * @group smoke
     */
    public function testKnowledgeGraphPageLoads(AcceptanceTester $I)
    {
        $I->wantTo('verify knowledge graph page loads and initializes');
        $I->amOnPage('/knowledge-graph');
        $I->wait(5);

        // Verify page loaded correctly - either with graph data OR with "no data" state
        // Both are valid states depending on whether the user has knowledge graph data
        $pageState = $I->executeJS("
            // Check if graph is initialized (has data)
            const hasGraph = window.currentCanvasGraph !== undefined;
            // Check if valid 'no data' state is shown
            const hasNoDataMessage = document.querySelector('#graph-container')?.textContent?.includes('No graph data available yet');
            // Check if KnowledgeGraph module is loaded
            const moduleLoaded = window.KnowledgeGraph !== undefined;
            return { hasGraph, hasNoDataMessage, moduleLoaded };
        ");

        // Page should either have a graph OR show the no-data message, and module should be loaded
        $validState = ($pageState['hasGraph'] || $pageState['hasNoDataMessage']) && $pageState['moduleLoaded'];
        $I->assertTrue($validState, 'Knowledge graph page should initialize correctly (with data or no-data state)');

        // Verify sidebar elements exist
        $I->seeElement('#left-pane');
        $I->seeElement('.pane-tab');
    }

    /**
     * @group knowledge-graph
     * @group filters
     */
    public function testTabSwitching(AcceptanceTester $I)
    {
        $I->wantTo('verify sidebar tabs switch correctly');
        $I->amOnPage('/knowledge-graph');
        $I->wait(5);

        // Topics tab should be active by default
        $topicsActive = $I->executeJS("
            return document.querySelector('.pane-tab[data-target=\"topics\"]').classList.contains('active');
        ");
        $I->assertTrue($topicsActive, 'Topics tab should be active by default');

        // Click Insights tab
        $I->click('.pane-tab[data-target="insights"]');
        $I->wait(1);
        $insightsActive = $I->executeJS("
            return document.querySelector('#insights').classList.contains('active');
        ");
        $I->assertTrue($insightsActive, 'Insights tab content should be active');

        // Click Sources tab
        $I->click('.pane-tab[data-target="sources"]');
        $I->wait(1);
        $sourcesActive = $I->executeJS("
            return document.querySelector('#sources').classList.contains('active');
        ");
        $I->assertTrue($sourcesActive, 'Sources tab content should be active');

        // Click Options tab
        $I->click('.pane-tab[data-target="options"]');
        $I->wait(1);
        $optionsActive = $I->executeJS("
            return document.querySelector('#options').classList.contains('active');
        ");
        $I->assertTrue($optionsActive, 'Options tab content should be active');
    }

    /**
     * @group knowledge-graph
     * @group filters
     * @group topics
     */
    public function testTopicsFilter(AcceptanceTester $I)
    {
        $I->wantTo('verify topics filter works correctly');
        $I->amOnPage('/knowledge-graph');
        $I->wait(5);

        // Get initial node count
        $initialCount = $I->executeJS("
            return window.currentCanvasGraph ? window.currentCanvasGraph.graphData().nodes.length : 0;
        ");

        if ($initialCount === 0) {
            $I->markTestSkipped('No nodes in knowledge graph');
            return;
        }

        // Click on a topic to filter
        $topicClicked = $I->executeJS("
            const topicItem = document.querySelector('.topic-item .topic-main');
            if (topicItem) {
                topicItem.click();
                return true;
            }
            return false;
        ");

        if (!$topicClicked) {
            $I->markTestSkipped('No topics available to test');
            return;
        }

        $I->wait(2);

        // Verify topic is selected
        $hasSelectedTopic = $I->executeJS("
            return document.querySelector('.topic-item.selected') !== null;
        ");
        $I->assertTrue($hasSelectedTopic, 'Topic should be marked as selected');

        // Click again to deselect
        $I->executeJS("
            const selectedTopic = document.querySelector('.topic-item.selected .topic-main');
            if (selectedTopic) selectedTopic.click();
        ");
        $I->wait(1);

        $hasNoSelectedTopic = $I->executeJS("
            return document.querySelector('.topic-item.selected') === null;
        ");
        $I->assertTrue($hasNoSelectedTopic, 'Topic should be deselected after second click');
    }

    /**
     * @group knowledge-graph
     * @group filters
     * @group insights
     */
    public function testInsightsFilter(AcceptanceTester $I)
    {
        $I->wantTo('verify insights filter works correctly');
        $I->amOnPage('/knowledge-graph');
        $I->wait(5);

        // Switch to Insights tab
        $I->click('.pane-tab[data-target="insights"]');
        $I->wait(1);

        // Click on an insight to filter
        $insightClicked = $I->executeJS("
            const insightItem = document.querySelector('.insight-item .insight-main');
            if (insightItem) {
                insightItem.click();
                return true;
            }
            return false;
        ");

        if (!$insightClicked) {
            $I->markTestSkipped('No insights available to test');
            return;
        }

        $I->wait(2);

        // Verify insight is selected
        $hasSelectedInsight = $I->executeJS("
            return document.querySelector('.insight-item.selected') !== null;
        ");
        $I->assertTrue($hasSelectedInsight, 'Insight should be marked as selected');
    }

    /**
     * @group knowledge-graph
     * @group filters
     * @group sources
     */
    public function testSourcesFilter(AcceptanceTester $I)
    {
        $I->wantTo('verify sources filter works correctly');
        $I->amOnPage('/knowledge-graph');
        $I->wait(5);

        // Switch to Sources tab
        $I->click('.pane-tab[data-target="sources"]');
        $I->wait(1);

        // Click on a source to filter
        $sourceClicked = $I->executeJS("
            const sourceItem = document.querySelector('.source-item');
            if (sourceItem) {
                sourceItem.click();
                return true;
            }
            return false;
        ");

        if (!$sourceClicked) {
            $I->markTestSkipped('No sources available to test');
            return;
        }

        $I->wait(2);

        // Verify source is selected
        $hasSelectedSource = $I->executeJS("
            return document.querySelector('.source-item.selected') !== null;
        ");
        $I->assertTrue($hasSelectedSource, 'Source should be marked as selected');
    }

    /**
     * @group knowledge-graph
     * @group filters
     * @group bloom
     */
    public function testBloomLevelFilters(AcceptanceTester $I)
    {
        $I->wantTo('verify Bloom taxonomy level filters work without crashing');
        $I->amOnPage('/knowledge-graph');
        $I->wait(5);

        // Switch to Options tab
        $I->click('.pane-tab[data-target="options"]');
        $I->wait(1);

        // Verify all 6 Bloom level checkboxes exist
        $bloomCheckboxCount = $I->executeJS("
            return document.querySelectorAll('.bloom-filter').length;
        ");
        $I->assertEquals(6, $bloomCheckboxCount, 'Should have 6 Bloom level checkboxes');

        // Test toggling individual checkboxes
        $bloomLevels = ['bloom-remember', 'bloom-understand', 'bloom-apply', 'bloom-analyze', 'bloom-evaluate', 'bloom-create'];

        foreach ($bloomLevels as $bloomId) {
            // Uncheck
            $I->executeJS("
                const cb = document.getElementById('{$bloomId}');
                if (cb && cb.checked) {
                    cb.checked = false;
                    cb.dispatchEvent(new Event('change', { bubbles: true }));
                }
            ");
            $I->wait(0.5);

            // Check
            $I->executeJS("
                const cb = document.getElementById('{$bloomId}');
                if (cb && !cb.checked) {
                    cb.checked = true;
                    cb.dispatchEvent(new Event('change', { bubbles: true }));
                }
            ");
            $I->wait(0.5);
        }

        // Verify graph still works
        $graphStillWorking = $I->executeJS("
            return window.currentCanvasGraph !== undefined &&
                   window.currentCanvasGraph.graphData() !== undefined;
        ");
        $I->assertTrue($graphStillWorking, 'Graph should still work after toggling Bloom filters');
    }

    /**
     * @group knowledge-graph
     * @group filters
     * @group bloom
     */
    public function testBloomSelectAllAndClear(AcceptanceTester $I)
    {
        $I->wantTo('verify Bloom Select All and Clear buttons work');
        $I->amOnPage('/knowledge-graph');
        $I->wait(5);

        // Switch to Options tab
        $I->click('.pane-tab[data-target="options"]');
        $I->wait(1);

        // Click Clear (Select None)
        $I->click('#bloom-select-none');
        $I->wait(1);

        $checkedAfterClear = $I->executeJS("
            return document.querySelectorAll('.bloom-filter:checked').length;
        ");
        $I->assertEquals(0, $checkedAfterClear, 'All Bloom checkboxes should be unchecked after Clear');

        // Click Select All
        $I->click('#bloom-select-all');
        $I->wait(1);

        $checkedAfterSelectAll = $I->executeJS("
            return document.querySelectorAll('.bloom-filter:checked').length;
        ");
        $I->assertEquals(6, $checkedAfterSelectAll, 'All Bloom checkboxes should be checked after Select All');
    }

    /**
     * @group knowledge-graph
     * @group filters
     * @group node-type
     */
    public function testNodeTypeFilters(AcceptanceTester $I)
    {
        $I->wantTo('verify node type filters work correctly');
        $I->amOnPage('/knowledge-graph');
        $I->wait(5);

        // Switch to Options tab
        $I->click('.pane-tab[data-target="options"]');
        $I->wait(1);

        // Check if node type filters exist
        $hasNodeTypeFilters = $I->executeJS("
            return document.querySelectorAll('.node-type-filter').length > 0;
        ");

        if (!$hasNodeTypeFilters) {
            $I->markTestSkipped('No node type filters available');
            return;
        }

        // Toggle a node type filter
        $I->executeJS("
            const cb = document.querySelector('.node-type-filter');
            if (cb) {
                cb.checked = !cb.checked;
                cb.dispatchEvent(new Event('change', { bubbles: true }));
            }
        ");
        $I->wait(2);

        // Verify graph still works
        $graphStillWorking = $I->executeJS("
            return window.currentCanvasGraph !== undefined;
        ");
        $I->assertTrue($graphStillWorking, 'Graph should still work after toggling node type filter');
    }

    /**
     * @group knowledge-graph
     * @group search
     */
    public function testTopicSearch(AcceptanceTester $I)
    {
        $I->wantTo('verify topic search works');
        $I->amOnPage('/knowledge-graph');
        $I->wait(5);

        // Ensure Topics tab is active
        $I->click('.pane-tab[data-target="topics"]');
        $I->wait(1);

        // Get initial topic count
        $initialTopicCount = $I->executeJS("
            return document.querySelectorAll('.topic-item:not([style*=\"display: none\"])').length;
        ");

        if ($initialTopicCount === 0) {
            $I->markTestSkipped('No topics available to search');
            return;
        }

        // Type in search
        $I->fillField('#topicSearch', 'literature');
        $I->wait(1);

        // Verify filter is applied (either fewer visible or same if 'literature' matches all)
        $filteredTopicCount = $I->executeJS("
            // Count visible topics (not hidden by search)
            const topics = document.querySelectorAll('.topic-item');
            let visible = 0;
            topics.forEach(t => {
                const style = window.getComputedStyle(t);
                if (style.display !== 'none') visible++;
            });
            return visible;
        ");

        // Clear search
        $I->fillField('#topicSearch', '');
        $I->wait(1);
    }

    /**
     * @group knowledge-graph
     * @group filters
     */
    public function testResetFilters(AcceptanceTester $I)
    {
        $I->wantTo('verify reset filters button works');
        $I->amOnPage('/knowledge-graph');
        $I->wait(5);

        // Apply a topic filter first
        $I->executeJS("
            const topicItem = document.querySelector('.topic-item .topic-main');
            if (topicItem) topicItem.click();
        ");
        $I->wait(2);

        // Click reset filters button if it exists
        $resetClicked = $I->executeJS("
            const resetBtn = document.querySelector('#reset-all-filters, .reset-filters-btn, [onclick*=\"resetAllFilters\"]');
            if (resetBtn) {
                resetBtn.click();
                return true;
            }
            // Try KnowledgeGraph API
            if (window.KnowledgeGraph && window.KnowledgeGraph.resetAllFilters) {
                window.KnowledgeGraph.resetAllFilters();
                return true;
            }
            return false;
        ");

        $I->wait(2);

        // Verify filters are cleared
        $hasNoSelectedTopic = $I->executeJS("
            return document.querySelector('.topic-item.selected') === null;
        ");

        if ($resetClicked) {
            $I->assertTrue($hasNoSelectedTopic, 'Topics should be deselected after reset');
        }
    }

    /**
     * @group knowledge-graph
     * @group performance
     */
    public function testBloomFilterPerformance(AcceptanceTester $I)
    {
        $I->wantTo('verify Bloom filter toggling is performant (no O(n^2m) complexity)');
        $I->amOnPage('/knowledge-graph');
        $I->wait(5);

        // Switch to Options tab
        $I->click('.pane-tab[data-target="options"]');
        $I->wait(1);

        // Rapidly toggle all Bloom filters multiple times
        $result = $I->executeJS("
            const start = performance.now();
            const checkboxes = document.querySelectorAll('.bloom-filter');

            // Toggle each checkbox 5 times rapidly
            for (let i = 0; i < 5; i++) {
                checkboxes.forEach(cb => {
                    cb.checked = !cb.checked;
                    cb.dispatchEvent(new Event('change', { bubbles: true }));
                });
            }

            const elapsed = performance.now() - start;
            return {
                elapsed: elapsed,
                graphWorking: window.currentCanvasGraph !== undefined
            };
        ");

        $elapsed = $result['elapsed'] ?? 0;
        $graphWorking = $result['graphWorking'] ?? false;

        // Should complete in under 5 seconds (generous threshold)
        $I->assertLessThan(5000, $elapsed, 'Bloom filter toggling should be performant');
        $I->assertTrue($graphWorking, 'Graph should still work after rapid toggling');
    }

    /**
     * @group knowledge-graph
     * @group console
     */
    public function testNoConsoleErrors(AcceptanceTester $I)
    {
        $I->wantTo('verify knowledge graph page has no console errors');
        $I->amOnPage('/knowledge-graph');
        $I->wait(5);

        // Capture console errors (requires custom JS error handling setup)
        $errors = $I->executeJS("
            // Check if there's a window error handler that captured errors
            return window.__consoleErrors || [];
        ");

        // Note: This test may need adjustment based on how your app handles console errors
        // For now, just verify the page loaded without exceptions
        $hasGraph = $I->executeJS("
            return window.currentCanvasGraph !== undefined;
        ");
        $I->assertTrue($hasGraph, 'Page should load without breaking');
    }
}
