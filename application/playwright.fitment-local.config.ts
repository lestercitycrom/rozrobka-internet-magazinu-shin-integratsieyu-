import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
    testDir: './tests/E2E',
    testMatch: 'vehicle-fitment-local.spec.ts',
    workers: 1,
    retries: 0,
    use: { ...devices['Desktop Chrome'], screenshot: 'only-on-failure' },
});
