const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { CommandRegistry } = require('../../../bin/lib/core');
const { LocatorHandler } = require('../../../bin/lib/handlers');

const SRC = path.join(__dirname, '../../../src');

function phpFiles(dir) {
  return fs.readdirSync(dir, { withFileTypes: true }).flatMap(entry => {
    const file = path.join(dir, entry.name);
    if (entry.isDirectory()) return phpFiles(file);
    return entry.name.endsWith('.php') ? [file] : [];
  });
}

// Every 'locator.<action>' string the PHP side can send.
function phpLocatorActions() {
  const actions = new Set();
  for (const file of phpFiles(SRC)) {
    for (const match of fs.readFileSync(file, 'utf8').matchAll(/['"]locator\.(\w+)['"]/g)) {
      actions.add(match[1]);
    }
  }
  return actions;
}

// The actions LocatorHandler registers, read from the registry it builds.
async function bridgeLocatorActions() {
  const create = CommandRegistry.create;
  let actions;
  CommandRegistry.create = handlerMap => {
    actions = new Set(Object.keys(handlerMap));
    return create.call(CommandRegistry, handlerMap);
  };
  try {
    const page = { locator: () => ({}) };
    const handler = new LocatorHandler({ pages: new Map([['page', page]]) });
    await assert.rejects(handler.handle({ pageId: 'page', selector: 'body' }, '__probe__'), /Unknown action/);
  } finally {
    CommandRegistry.create = create;
  }
  return actions;
}

test('every locator action sent by PHP exists in the bridge', async () => {
  const sent = phpLocatorActions();
  const registered = await bridgeLocatorActions();

  assert.ok(sent.size > 0, 'no locator action found in src');
  assert.deepEqual([...sent].filter(action => !registered.has(action)).sort(), []);
});
