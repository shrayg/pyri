import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
  testDir: './tests',
  timeout: 60_000,
  expect: {
    timeout: 10_000,
    toHaveScreenshot: {
      maxDiffPixelRatio: 0.01,
    },
  },
  fullyParallel: true,
  retries: 1,
  workers: 3,
  reporter: [['html', { open: 'never' }]],
  use: {
    baseURL: 'http://localhost:8090',
    viewport: { width: 1280, height: 800 },
    screenshot: 'only-on-failure',
    trace: 'on-first-retry',
  },
  projects: [
    {
      name: 'setup',
      testMatch: /.*\.setup\.ts/,
    },
    {
      name: 'chromium',
      use: {
        ...devices['Desktop Chrome'],
        channel: 'chrome',
        storageState: 'tests/.auth/user.json',
      },
      testIgnore: /.*mutation.*\.spec\.ts/,
      dependencies: ['setup'],
    },
    {
      name: 'mutations',
      fullyParallel: false,
      use: {
        ...devices['Desktop Chrome'],
        channel: 'chrome',
        storageState: 'tests/.auth/user.json',
      },
      testMatch: /.*mutation.*\.spec\.ts/,
      dependencies: ['setup'],
    },
  ],
});
