// Goal 5: the same draft always renders the same HTML. The model's output varies; the renderer must not,
// so a wrong email can be traced to its draft, and the email a reviewer approves is the email that is sent.
const test = require('node:test');
const assert = require('node:assert/strict');
const { spawnSync } = require('node:child_process');
const { ROOT } = require('../scripts/lib/paths');

// Renders every recipe (with its preview data) and one hand-built nodes draft, and prints a fingerprint of each.
const RENDER_ALL = `
const { renderDraft } = require('./scripts/lib/drafts');
const { createBuilder } = require('./scripts/lib/recipes');
const hash = (html) => require('node:crypto').createHash('sha256').update(html).digest('hex');
(async () => {
  const drafts = [...createBuilder().recipes.keys()].map((name) => ({
    title: 'Same HTML', brand: 'placeholder', recipe: name, data: require('./recipes/' + name).previewData,
  }));
  drafts.push({ title: 'Same HTML', brand: 'placeholder', nodes: [
    { component: 'email/header' },
    { component: 'hero/text-only', data: { headline: 'Water monitoring update' } },
    { component: 'email/footer' },
  ] });
  const out = {};
  for (const draft of drafts) out[draft.recipe || 'nodes'] = hash((await renderDraft(draft)).html);
  process.stdout.write(JSON.stringify(out));
})().catch((e) => { console.error(e.message); process.exit(1); });
`;

function renderInFreshProcess() {
  const run = spawnSync(process.execPath, ['-e', RENDER_ALL], { cwd: ROOT, encoding: 'utf8' });
  assert.equal(run.status, 0, run.stderr);
  return JSON.parse(run.stdout);
}

test('the same draft renders the same HTML in two separate runs', () => {
  const first = renderInFreshProcess();
  const second = renderInFreshProcess();
  assert.ok(Object.keys(first).length > 1, 'expected recipes to render');
  assert.deepEqual(second, first);
});
