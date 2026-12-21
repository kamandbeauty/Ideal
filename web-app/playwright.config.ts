import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
  testDir: './e2e',
  use: {
    baseURL: process.env.MEDBOOKING_TEST_URL,
    launchOptions: { executablePath: process.env.MEDBOOKING_CHROMIUM },
  },
  projects: [
    { name: 'chromium-mobile', use: { ...devices['Pixel 7'] } },
  ],
});
