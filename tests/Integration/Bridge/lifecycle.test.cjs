const { test } = require('node:test');
const assert = require('node:assert/strict');
const { EventEmitter } = require('node:events');
const { LspFraming } = require('../../../bin/lib/core');
const { PlaywrightServer } = require('../../../bin/playwright-server');

test('a page retains its identifier and event listeners when registered again', () => {
  const server = new PlaywrightServer();
  const page = new EventEmitter();
  const id = server.registerPage(page, 'context_1');

  assert.equal(server.registerPage(page, 'context_1'), id);
  assert.equal(server.pages.size, 1);
  assert.equal(server.pageContexts.size, 1);
  assert.equal(page.listenerCount('console'), 1);
  assert.equal(page.listenerCount('close'), 1);
});

test('a newPage command reuses a page already discovered by the bridge', async () => {
  const server = new PlaywrightServer();
  const page = new EventEmitter();
  const firstId = server.registerPage(page, 'context_1');
  const context = { newPage: async () => page };

  const result = await server.contextHandler.createNewPage(context, { contextId: 'context_1' });

  assert.equal(result.pageId, firstId);
  assert.equal(server.pages.size, 1);
  assert.equal(page.listenerCount('close'), 1);
});

test('response identifiers are reused and released with their owning page', () => {
  const server = new PlaywrightServer();
  const page = new EventEmitter();
  const response = { url: () => 'https://example.test', status: () => 200, statusText: () => 'OK', headers: () => ({}), frame: () => ({ page: () => page }) };
  const id = server.registerPage(page, 'context_1');
  const first = server.serializeResponse(response);
  assert.equal(server.serializeResponse(response).responseId, first.responseId);
  assert.equal(server.responses.size, 1);
  const write = process.stdout.write;
  let output = '';
  process.stdout.write = (data, callback) => { output += data; callback?.(); return true; };
  try { page.emit('close'); } finally { process.stdout.write = write; }
  assert.equal(server.responses.size, 0);
  assert.equal(server.responsePages.size, 0);
  assert.equal(server.pages.has(id), false);
  assert.equal(server.pageContexts.has(id), false);
  const events = LspFraming.decode(Buffer.from(output));
  assert.deepEqual(events.messages.map(message => JSON.parse(message).event), ['close', 'pageClosed']);
});

for (const mode of ['page', 'context']) {
  test(`${mode} popup coordination does not register an already closed popup`, async () => {
    const { PopupCoordinator } = require('../../../bin/lib/popup-coordinator');
    const server = new PlaywrightServer();
    server.pageContexts.set('owner', 'context');
    const phases = PopupCoordinator.createPopupPhases(mode, { pageContexts: server.pageContexts, registerPage: server.registerPage.bind(server), generateId: () => 'popup' });
    await assert.rejects(phases[1].handler({ popupPromise: Promise.resolve({ isClosed: () => true }), requestId: 'wait', pageId: 'owner', contextId: 'context' }), /Popup closed/);
    assert.equal(server.pages.size, 0);
    assert.equal(server.pageContexts.size, 1);
  });
}
