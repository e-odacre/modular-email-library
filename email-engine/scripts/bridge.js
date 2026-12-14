// Laravel boundary: one JSON request on stdin, one JSON response on stdout.
// Repository catalogs remain trusted code. No submitted paths, templates or JavaScript are executed.
const fs = require('node:fs');
const path = require('node:path');
const { ROOT, listBrands, listEmails } = require('./lib/paths');
const { loadRegistry } = require('./lib/registry');
const { loadRecipes, loadSections } = require('./lib/recipes');
const { listThemes } = require('./lib/themes');
const { loadBrand } = require('./lib/tokens');
const { renderEmail, renderComponent, renderRecipe } = require('./lib/render');
const { runChecks } = require('./lib/checks');
const { loadCollection, renderCollectionItem, composeItem } = require('./lib/brand-collection');
const { listDrafts, readDraft, renderDraft, checkDraft } = require('./lib/drafts');

function fail(message, status = 422) {
  throw Object.assign(new Error(message), { status });
}

function collections() {
  return fs.readdirSync(path.join(ROOT, 'brands'), { withFileTypes: true })
    .filter(entry => entry.isDirectory() && /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(entry.name)
      && fs.existsSync(path.join(ROOT, 'brands', entry.name, 'catalog.js')))
    .map(entry => {
      const { catalog, placeholderIssues } = loadCollection(entry.name);
      return { id: entry.name, name: catalog.name, description: catalog.description,
        blocks: catalog.blocks.length, emails: catalog.emails.length, themes: catalog.themes, placeholderIssues };
    });
}

function inventory() {
  return {
    brands: listBrands(), themes: listThemes(), sections: [...loadSections().keys()], drafts: listDrafts(),
    emails: listEmails({ examples: true }).map(id => ({ id, name: id.split('/').pop().replace(/-/g, ' '), category: id.split('/')[0], description: 'Complete email' })),
    recipes: [...loadRecipes()].map(([id, recipe]) => ({ id, name: recipe.name, description: recipe.description, category: recipe.suggestedTheme || 'minimal' })),
    components: loadRegistry().all().map(entry => ({ id: entry.id, category: entry.category, ...entry.meta })),
    collections: collections(),
  };
}

// Agent drafts are flat. Code, not the AI, puts each content-level block in its own layout/section,
// so MJML can render it. One wrapper per top-level node keeps issue indexes pointing at the AI's own block.
const WRAP = 'data.content[0].';
function wrapContent(nodes) {
  const registry = loadRegistry();
  return (Array.isArray(nodes) ? nodes : []).map(node => {
    const meta = node && registry.all().find(entry => entry.id === node.component)?.meta;
    return meta?.level === 'content' ? { component: 'layout/section', data: { content: [node] } } : node;
  });
}
function unwrapIssue(issue, nodes) {
  if (nodes[issue.block?.index]?.component === 'layout/section' || !issue.path?.startsWith(WRAP)) return issue;
  const strip = text => text.startsWith(WRAP) ? text.slice(WRAP.length) : text;
  return { ...issue, block: { ...issue.block, component: nodes[issue.block.index]?.component }, path: strip(issue.path), text: strip(issue.text) };
}

async function execute(request) {
  if (!request || typeof request !== 'object' || Array.isArray(request)) fail('Request must be an object.');
  const allowed = ['operation', 'kind', 'id', 'brand', 'theme', 'variant', 'mode', 'draft'];
  if (Object.keys(request).some(key => !allowed.includes(key))) fail('Unexpected request field.');
  if (request.draft !== undefined && !['check-draft', 'preview-draft'].includes(request.operation)) fail('Unexpected request field.');
  if (request.operation === 'inventory') return inventory();
  // Checks submitted draft data with the stage 2 validator. Nothing renders and nothing is saved.
  if (request.operation === 'check-draft') {
    const { draft } = request;
    if (!draft || typeof draft !== 'object' || Array.isArray(draft) || !Array.isArray(draft.nodes)) fail('check-draft needs a draft with a nodes array.');
    if (!listBrands().includes(draft.brand) && !collections().some(collection => collection.id === draft.brand)) fail('Unknown brand.', 404);
    return { issues: checkDraft({ brand: draft.brand, nodes: wrapContent(draft.nodes) }).map(issue => unwrapIssue(issue, draft.nodes)) };
  }
  // Renders submitted draft data for a person to look at. renderDraft re-runs every rule first.
  if (request.operation === 'preview-draft') {
    const { draft } = request;
    if (!draft || typeof draft !== 'object' || Array.isArray(draft)) fail('preview-draft needs a draft.');
    if (!listBrands().includes(draft.brand) && !collections().some(collection => collection.id === draft.brand)) fail('Unknown brand.', 404);
    return renderDraft({ title: draft.title, brand: draft.brand, nodes: wrapContent(draft.nodes) }, { mode: 'draft' });
  }
  if (request.operation === 'collection') {
    if (!collections().some(collection => collection.id === request.brand)) fail('Unknown collection.', 404);
    const { catalog, placeholderIssues } = loadCollection(request.brand);
    return { ...catalog, brand: request.brand, placeholderIssues };
  }
  if (request.operation === 'collection-render') {
    const collection = loadCollection(request.brand);
    const { item } = composeItem(collection, request.kind, request.id);
    const result = await renderCollectionItem(collection, request.kind, request.id, request.theme);
    return { ...result, brand: request.brand, theme: request.theme, mode: 'draft',
      diagnostics: { errors: [], warnings: [...collection.placeholderIssues, ...result.warnings] },
      composition: request.kind === 'blocks' ? { brand: request.brand, nodes: item.nodes } : { brand: request.brand, blockIds: item.blockIds },
      sources: item.sources || [] };
  }
  if (request.operation === 'gallery') {
    if (!collections().some(collection => collection.id === request.brand)) fail('Unknown collection.', 404);
    const { buildGallery } = require('./brand-gallery');
    await buildGallery(request.brand);
    return { built: true };
  }
  if (request.operation !== 'render') fail('Unknown operation.');
  const { kind, id, brand = 'placeholder', theme = 'minimal', variant, mode = 'draft' } = request;
  if (kind === 'draft') {
    if (!listDrafts().some(draft => draft.id === id)) fail('Unknown draft.', 404);
    return renderDraft(readDraft(id), { theme: request.theme, mode });
  }
  if (!['email', 'recipe', 'component'].includes(kind)) fail('Unknown design type.', 404);
  if (typeof id !== 'string') fail('A design ID is required.');
  if (!listBrands().includes(brand)) fail('Unknown production token brand.', 404);
  if (!listThemes().includes(theme)) fail('Unknown style.');
  if (!['draft', 'production'].includes(mode)) fail('Unknown export mode.');
  const registry = loadRegistry();
  if (kind === 'email' && !listEmails({ examples: brand === 'placeholder' }).includes(id)) fail('Unknown email.', 404);
  if (kind === 'recipe' && !loadRecipes().has(id)) fail('Unknown recipe.', 404);
  if (kind === 'component' && !registry.has(id)) fail('Unknown component.', 404);
  if (variant !== undefined && (kind !== 'component' || !Object.hasOwn(registry.get(id).meta.variants, variant))) fail('Unknown component variant.');
  const { tokens, errors, placeholderIssues } = loadBrand(brand);
  if (errors.length) fail(errors.join('\n'));
  if (mode === 'production' && (brand === 'placeholder' || placeholderIssues.length)) {
    fail(`Production export requires complete real brand tokens. ${placeholderIssues.join(' ')}`);
  }
  const options = { theme, variant, registry };
  const result = kind === 'email' ? await renderEmail(`${id}.mjml`, tokens, options)
    : kind === 'recipe' ? await renderRecipe(id, undefined, tokens, options)
      : await renderComponent(id, tokens, options);
  const checks = runChecks(result.html, brand, result.mjml);
  const diagnostics = {
    errors: [...result.mjmlErrors.map(error => error.formattedMessage || error.message), ...checks.errors],
    warnings: [...placeholderIssues, ...checks.warnings],
  };
  // Standalone component previews are fragments, so report their missing email frame as guidance.
  if (kind === 'component' && mode === 'draft') {
    const frameIssues = diagnostics.errors.filter(error => error.startsWith('no {% unsubscribe') || error.startsWith('no {{ organization.'));
    diagnostics.errors = diagnostics.errors.filter(error => !frameIssues.includes(error));
    diagnostics.warnings.push(...frameIssues);
  }
  if (mode === 'production' && diagnostics.errors.length) fail(diagnostics.errors.join('\n'));
  return { html: result.html, mjml: result.mjml, bytes: Buffer.byteLength(result.html), diagnostics, mode, brand, theme };
}

if (require.main === module) {
  console.log = (...args) => console.error(...args);
  (async () => {
    let input = '';
    for await (const chunk of process.stdin) {
      input += chunk;
      if (Buffer.byteLength(input) > 16384) fail('Request is too large.');
    }
    const data = await execute(JSON.parse(input));
    process.stdout.write(JSON.stringify({ ok: true, data }));
  })().catch(error => {
    // issues: structured draft problems (see checkDraft), for tools that fix drafts. Laravel reads only message.
    process.stdout.write(JSON.stringify({ ok: false, error: { message: error.message, status: error.status || 422, ...(error.issues ? { issues: error.issues } : {}) } }));
    process.exitCode = 1;
  });
}

module.exports = { execute, inventory };
