import { test as setup, expect } from '@playwright/test';
import * as fs from 'fs';
import * as path from 'path';

// Ensure .auth directory exists
const authDir = path.join(__dirname, '.auth');
if (!fs.existsSync(authDir)) {
  fs.mkdirSync(authDir, { recursive: true });
}

setup('authenticate', async ({ page }) => {
  await page.goto('/');
  await page.waitForLoadState('domcontentloaded');

  await page.evaluate(() => {
    localStorage.setItem('auth_token', 'test-jwt-token-for-puppeteer');
    localStorage.setItem('user_id', '1');
  });

  // Verify tokens were actually persisted (catches silent redirect/CSP failures)
  const token = await page.evaluate(() => localStorage.getItem('auth_token'));
  if (token !== 'test-jwt-token-for-puppeteer') {
    throw new Error(`Auth token not persisted. Got: ${token}`);
  }

  await page.context().storageState({ path: path.join(authDir, 'user.json') });
});
