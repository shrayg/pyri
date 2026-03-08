<?php

/**
 * Authentication E2E Tests
 *
 * Tests authentication setup and token management.
 */
class AuthenticationCest
{
    public function _before(AcceptanceTester $I)
    {
        $I->setAuthTokens();
    }

    /**
     * @group auth
     * @group smoke
     */
    public function testAuthenticationSetup(AcceptanceTester $I)
    {
        $I->wantTo('verify authentication tokens are set correctly');
        $I->amOnPage('/library');
        $I->wait(2);

        $token = $I->executeJS("return localStorage.getItem('pyri_auth_token')");
        $I->assertEquals('test-jwt-token-for-puppeteer', $token, 'Auth token should be set in localStorage');

        $userId = $I->executeJS("return localStorage.getItem('pyri_user_id')");
        $I->assertEquals($I->getE2EUserId(), (int)$userId, 'User ID should match E2E user');

        // Also verify sessionStorage
        $sessionToken = $I->executeJS("return sessionStorage.getItem('pyri_auth_token')");
        $I->assertEquals('test-jwt-token-for-puppeteer', $sessionToken, 'Auth token should be set in sessionStorage');
    }

    /**
     * @group auth
     */
    public function testAuthTokenPersistsAcrossPages(AcceptanceTester $I)
    {
        $I->wantTo('verify auth tokens persist when navigating between pages');

        $I->amOnPage('/library');
        $I->wait(1);

        $tokenBefore = $I->executeJS("return localStorage.getItem('pyri_auth_token')");
        $I->assertEquals('test-jwt-token-for-puppeteer', $tokenBefore);

        $I->amOnPage('/home-app-user');
        $I->wait(1);

        $tokenAfter = $I->executeJS("return localStorage.getItem('pyri_auth_token')");
        $I->assertEquals('test-jwt-token-for-puppeteer', $tokenAfter, 'Token should persist across pages');
    }
}
