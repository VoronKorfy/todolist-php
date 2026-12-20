import { defineConfig } from '@playwright/test';

for (const name of ['TEST_DB_HOST', 'TEST_DB_NAME', 'TEST_DB_USER', 'TEST_DB_PASS']) {
    if (process.env[name] === undefined || process.env[name] === '') {
        throw new Error(`Playwright tests require an explicit ${name} for an isolated test database.`);
    }
}
if (!process.env.TEST_DB_NAME.endsWith('_test')) {
    throw new Error('Playwright tests require TEST_DB_NAME to end in _test.');
}

const baseURL = 'http://127.0.0.1:8000';

export default defineConfig({
    testDir: './tests/e2e',
    fullyParallel: false,
    workers: 1,
    reporter: 'list',
    use: {
        baseURL,
        browserName: 'chromium',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        viewport: { width: 1280, height: 900 },
    },
    webServer: {
        command: 'php -S 127.0.0.1:8000 -t .',
        url: `${baseURL}/index.php`,
        reuseExistingServer: !process.env.CI,
        timeout: 30_000,
        env: {
            ...process.env,
            DB_HOST: process.env.TEST_DB_HOST,
            DB_NAME: process.env.TEST_DB_NAME,
            DB_USER: process.env.TEST_DB_USER,
            DB_PASS: process.env.TEST_DB_PASS,
        },
    },
});
