import { defineConfig, devices } from '@playwright/test'

/**
 * End-to-end journeys (D-172) against a real API on its own database (autocanvas_e2e), with the
 * queue running inline and every external provider simulated. Start Laragon first (MySQL, Redis,
 * Mailpit) with MEDIA_DISK=local; `pnpm e2e` starts the API and web servers itself.
 */
const API_PORT = 8010
const WEB_PORT = 5183
export const e2eEnv = {
  APP_ENV: 'local',
  APP_URL: `http://localhost:${API_PORT}`,
  WEB_APP_URL: `http://localhost:${WEB_PORT}`,
  SANCTUM_STATEFUL_DOMAINS: `localhost:${WEB_PORT}`,
  DB_DATABASE: process.env.E2E_DB_DATABASE ?? 'autocanvas_e2e',
  QUEUE_CONNECTION: 'sync',
  MAIL_MAILER: 'log',
  // Let `php artisan serve` fork workers so the single-threaded dev server can handle
  // the SPA's concurrent requests instead of resetting them. Honoured on Linux (CI);
  // ignored on the Windows NTS build, which cannot fork (the client retries there).
  PHP_CLI_SERVER_WORKERS: '4',
  WHATSAPP_PROVIDER: 'simulated',
  WEBSITE_PROVIDERS: 'simulated',
  WEBSITE_PUBLIC_API_URL: `http://localhost:${API_PORT}/api/v1`,
  GBP_POLICY_GATE: 'unresolved',
}

export default defineConfig({
  testDir: './e2e',
  testMatch: '**/*.e2e.ts',
  fullyParallel: false,
  workers: 1, // journeys share one seeded workspace
  // The journeys are idempotent (re-runnable on the same seeded database), so retries
  // absorb the single-threaded Windows PHP dev server's intermittent dropped requests.
  // CI (Linux) runs a concurrent server and rarely needs them; locally they matter more.
  retries: process.env.CI ? 1 : 2,
  timeout: 90_000,
  expect: { timeout: 15_000 },
  reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
  globalSetup: './e2e/globalSetup.ts',
  use: {
    baseURL: `http://localhost:${WEB_PORT}`,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
  webServer: [
    {
      command: `php artisan serve --host=127.0.0.1 --port=${API_PORT}`,
      cwd: '../api',
      url: `http://127.0.0.1:${API_PORT}/api/v1/health/live`,
      env: e2eEnv,
      reuseExistingServer: false,
      timeout: 60_000,
    },
    {
      command: `pnpm exec vite --port ${WEB_PORT} --strictPort`,
      url: `http://localhost:${WEB_PORT}`,
      env: { API_PROXY_TARGET: `http://127.0.0.1:${API_PORT}` },
      reuseExistingServer: false,
      timeout: 120_000,
    },
  ],
})
