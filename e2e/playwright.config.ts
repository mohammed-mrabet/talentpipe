import { defineConfig, devices } from '@playwright/test';

/**
 * Browser tests on a running stack (docker compose, or the dev servers).
 *   BACKOFFICE_URL  default http://localhost:8080
 *   CAREERS_URL     default http://localhost:3001
 *   ADMIN_EMAIL / ADMIN_PASSWORD  the seeded administrator
 */
export default defineConfig({
  testDir: './browser',
  timeout: 30_000,
  expect: { timeout: 8_000 },
  fullyParallel: false,
  workers: 1,
  retries: process.env.CI ? 1 : 0,
  reporter: [['list'], ['html', { open: 'never', outputFolder: 'playwright-report' }], ['junit', { outputFile: 'playwright-junit.xml' }]],
  use: {
    ...devices['Desktop Chrome'],
    locale: 'fr-FR',
    timezoneId: 'Europe/Paris',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
});
