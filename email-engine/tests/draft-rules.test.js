// Draft-level checks that run before rendering, and the structured issues they return.
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const { checkDraft, renderDraft } = require('../scripts/lib/drafts');
const { ROOT } = require('../scripts/lib/paths');

const draft = (nodes) => ({ title: 'Rules test', brand: 'placeholder', nodes });

test('checkDraft reports every bad block in one pass, each naming its block and field path', () => {
  const issues = checkDraft(draft([
    { component: 'email/header' },
    { component: 'hero/text-only', data: {} },
    { component: 'layout/section', data: { content: [{ component: 'content/text', data: { text: 5 } }] } },
    { component: 'nope' },
  ]));
  assert.deepEqual(issues.map(i => [i.block.index, i.block.component, i.path, i.rule]), [
    [1, 'hero/text-only', 'data.headline', 'required'],
    [2, 'layout/section', 'data.content[0].data.text', 'type'],
    [3, 'nope', 'component', 'unknown-component'],
  ]);
  for (const i of issues) for (const key of ['message', 'expected', 'text']) assert.equal(typeof i[key], 'string', key);
});

test('recipe drafts with bad data point at the recipe data, not a block', () => {
  const [first] = checkDraft({ title: 'Rules test', brand: 'placeholder', recipe: 'welcome', data: { hero: {} } });
  assert.deepEqual(first.block, { recipe: 'welcome' });
  assert.equal(first.path, 'hero.headline');
  assert.equal(first.rule, 'required');
});

test('renderDraft refuses before rendering, with a plain message and the structured issues', async () => {
  const error = await renderDraft(draft([{ component: 'hero/text-only', data: {} }])).catch(e => e);
  assert.equal(error.message, 'nodes[0] (hero/text-only): data.headline is required');
  assert.equal(error.issues[0].rule, 'required');
});

test('the bridge returns the issues next to the message', (t) => {
  const id = 'draft-rules-test-bad-block';
  const file = path.join(ROOT, 'drafts', `${id}.json`);
  fs.mkdirSync(path.dirname(file), { recursive: true });
  fs.writeFileSync(file, JSON.stringify(draft([{ component: 'hero/text-only', data: {} }])));
  t.after(() => fs.rmSync(file, { force: true }));
  const run = spawnSync(process.execPath, ['scripts/bridge.js'], { cwd: ROOT, input: JSON.stringify({ operation: 'render', kind: 'draft', id }) });
  const response = JSON.parse(run.stdout);
  assert.equal(response.ok, false);
  assert.equal(response.error.status, 422);
  assert.match(response.error.message, /data\.headline is required/);
  assert.deepEqual(response.error.issues[0].block, { index: 0, component: 'hero/text-only' });
});
