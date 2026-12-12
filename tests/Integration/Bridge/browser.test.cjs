const { test } = require('node:test');
const assert = require('node:assert/strict');
const { PlaywrightServer } = require('../../../bin/playwright-server');

test('Chromium arguments leave the sandbox to Playwright', () => {
  const server = new PlaywrightServer();
  const options = server.buildLaunchOptions({ browser: 'chromium', options: { chromiumSandbox: true } });
  assert.equal(options.args.includes('--no-sandbox'), false);
  assert.equal(options.args.includes('--disable-web-security'), true);
  assert.equal(options.chromiumSandbox, true);
});
