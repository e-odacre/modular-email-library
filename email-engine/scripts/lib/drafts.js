// Local-agent output is structured composition data, never executable templates.
const fs = require('node:fs');
const path = require('node:path');
const mjml2html = require('mjml');
const { ROOT, listBrands } = require('./paths');
const { loadBrand } = require('./tokens');
const { loadCollection } = require('./brand-collection');
const { listThemes } = require('./themes');
const { createEnv, renderRecipe } = require('./render');
const { runChecks } = require('./checks');
const { loadRegistry } = require('./registry');
const { createBuilder } = require('./recipes');
const { issue, validateFields, isPlainObject } = require('./schema');
const DIRECTORY = path.join(ROOT, 'drafts');
const ID = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;

function readDraft(id) {
  if (!ID.test(id)) throw new Error('Invalid draft ID.');
  const file = path.join(DIRECTORY, `${id}.json`);
  if (!fs.existsSync(file)) throw new Error('Draft file not found.');
  if (fs.statSync(file).size > 256 * 1024) throw new Error('Draft must be smaller than 256 KB.');
  return JSON.parse(fs.readFileSync(file, 'utf8'));
}

function listDrafts() {
  if (!fs.existsSync(DIRECTORY)) return [];
  return fs.readdirSync(DIRECTORY).filter(file => file.endsWith('.json') && ID.test(file.slice(0, -5))).sort().map(file => {
    const id = file.slice(0, -5);
    try {
      const draft = readDraft(id);
      validateDraft(draft);
      return { id, name: draft.title, description: draft.description || 'Local build awaiting review.', category: draft.brand, theme: draft.theme || 'minimal', state: 'review' };
    } catch (error) {
      return { id, name: id, description: error.message, category: 'Needs attention', theme: 'minimal', state: 'invalid' };
    }
  });
}

function validateDraft(draft) {
  if (!draft || typeof draft !== 'object' || Array.isArray(draft)) throw new Error('Draft must be a JSON object.');
  if (typeof draft.title !== 'string' || !draft.title.trim()) throw new Error('Draft needs a title.');
  if (typeof draft.brand !== 'string' || !ID.test(draft.brand)) throw new Error('Draft needs a valid brand ID.');
  if (draft.theme !== undefined && !listThemes().includes(draft.theme)) throw new Error('Unknown draft style.');
  const hasRecipe = typeof draft.recipe === 'string' && !!draft.recipe;
  const hasNodes = Array.isArray(draft.nodes) && draft.nodes.length > 0;
  if (hasRecipe === hasNodes) throw new Error('Provide either a recipe with data or a non-empty nodes array.');
  if (hasRecipe && (!draft.data || typeof draft.data !== 'object' || Array.isArray(draft.data))) throw new Error('Recipe drafts require a data object.');
  return draft;
}

// Checks a draft's content before anything renders, and returns every problem at once (an empty list means it passed).
// Each problem is a schema issue plus `block`, which says where in the draft file to fix it:
//   { index, component }  a nodes draft: draft.nodes[index]. path is inside that node, e.g. "data.headline"
//   { recipe }            a recipe draft whose data failed: path is inside draft.data, e.g. "hero.headline"
// The brand's allowed link hosts, from "links.allowedHosts" in its token file ("a.com, b.com").
// A draft with no brand gets null, and the host rule is skipped (unit tests build drafts without one).
function allowedHostsFor(brand) {
  if (typeof brand !== 'string') return null;
  const { tokens } = listBrands().includes(brand) ? loadBrand(brand) : loadCollection(brand);
  return tokens.links.allowedHosts.split(',').map((host) => host.trim().toLowerCase()).filter(Boolean);
}

function checkFooterLast(nodes) {
  const footerIndex = nodes.findIndex(block => block?.component === 'email/footer');

  if (footerIndex === -1) {
    return [{
      block: { index: nodes.length, component: null },
      ...issue('nodes', 'footer-missing', 'has no email footer', 'an email/footer block as the last block'),
    }];
  }

  if (footerIndex !== nodes.length - 1) {
    return [{
      block: { index: footerIndex, component: 'email/footer' },
      ...issue(`nodes[${footerIndex}]`, 'footer-last', 'is the footer, but it must be the last block', `move this block to nodes[${nodes.length - 1}]`),
    }];
  }

  return [];
}

// For a recipe draft whose data passes, the recipe builds its nodes (data only, nothing renders) and those are
// checked like a nodes draft. Component validate() hooks still run at render time, because they need settings.
function checkDraft(draft, { registry = loadRegistry(), builder = createBuilder(), allowedHosts = allowedHostsFor(draft.brand) } = {}) {
  const issues = [];
  let nodes = draft.nodes;
  if (draft.recipe) {
    const block = { recipe: draft.recipe };
    const recipe = builder.recipes.get(draft.recipe);
    if (!recipe) {
      return [{ block, ...issue('recipe', 'unknown-recipe', `"${draft.recipe}" is not a recipe`, `one of: ${[...builder.recipes.keys()].join(', ')}`) }];
    }
    const { errors } = validateFields(recipe.fields, draft.data, { allowedHosts }, '');
    if (errors.length) return errors.map((e) => ({ block, ...e }));
    nodes = builder.recipe(draft.recipe, draft.data);
  }
  nodes.forEach((node, index) => {
    const block = { index, component: isPlainObject(node) && typeof node.component === 'string' ? node.component : null };
    checkNode(node, '', block, issues, registry, allowedHosts);
  });
  issues.push(...checkFooterLast(nodes));
  return issues;
}

// Checks one node and, through its slots, every node inside it. `where` is the path to this node inside its block
// ('' for the block itself, 'data.columns[1]' for a child). Child problems keep the top-level block.
function checkNode(node, where, block, issues, registry, allowedHosts, accepts) {
  const at = (field) => (where ? `${where}.${field}` : field);
  if (!isPlainObject(node) || typeof node.component !== 'string') {
    issues.push({ block, ...issue(where || 'node', 'node-shape', 'must be a { component, data } node', '{ "component": "content/text", "data": { ... } }') });
    return;
  }
  if (!registry.has(node.component)) {
    issues.push({ block, ...issue(at('component'), 'unknown-component', `"${node.component}" is not a component`, 'a component id from the inventory, e.g. content/text') });
    return;
  }
  const entry = registry.get(node.component);
  if (accepts && entry.meta.level !== accepts) {
    issues.push({ block, ...issue(at('component'), 'slot-level', `"${entry.id}" is ${entry.meta.level}-level, this slot takes ${accepts}-level components`, `a ${accepts}-level component`) });
    return;
  }
  // Instead of rendering slot content, check each child node and hand back an empty string.
  const renderSlot = (value, childAccepts, path) => {
    const parts = Array.isArray(value) ? value : [value];
    parts.forEach((part, i) => {
      if (typeof part !== 'string') checkNode(part, Array.isArray(value) ? `${path}[${i}]` : path, block, issues, registry, allowedHosts, childAccepts);
    });
    return '';
  };
  const { errors } = validateFields(entry.meta.fields, node.data === undefined ? {} : node.data, { renderSlot, allowedHosts }, at('data'));
  issues.push(...errors.map((e) => ({ block, ...e })));
}

// One readable line per issue, so the thrown message stays plain text for Laravel and the Builds page.
function issueLine({ block, text }) {
  const where = block.recipe ? `recipe "${block.recipe}" data` : `nodes[${block.index}]${block.component ? ` (${block.component})` : ''}`;
  return `${where}: ${text.trim()}`;
}

async function renderDraft(draft, { theme = draft.theme || 'minimal', mode = 'draft' } = {}) {
  validateDraft(draft);
  const issues = checkDraft(draft);
  if (issues.length) throw Object.assign(new Error(issues.map(issueLine).join('\n')), { status: 422, issues });
  if (!listThemes().includes(theme)) throw new Error('Unknown style.');
  if (!['draft', 'production'].includes(mode)) throw new Error('Unknown export mode.');
  const productionBrand = listBrands().includes(draft.brand);
  const loaded = productionBrand ? loadBrand(draft.brand) : loadCollection(draft.brand);
  if (loaded.errors?.length) throw new Error(loaded.errors.join('\n'));
  if (mode === 'production' && (!productionBrand || draft.brand === 'placeholder' || loaded.placeholderIssues.length)) {
    throw new Error('Production export requires complete real brand tokens.');
  }
  let result;
  if (draft.recipe) {
    result = await renderRecipe(draft.recipe, draft.data, loaded.tokens, { theme });
  } else {
    const env = createEnv(loaded.tokens, { theme });
    const mjml = env.renderString('[% extends "layouts/base.mjml" %][% block title %][[ title | escape ]][% endblock %][% block body %][[ cn(nodes) ]][% endblock %]', { title: draft.title, nodes: draft.nodes });
    const { html, errors } = await mjml2html(mjml, { validationLevel: 'strict', minify: false });
    result = { html, mjml, mjmlErrors: errors || [] };
  }
  const checks = runChecks(result.html, draft.brand, result.mjml);
  const errors = [...result.mjmlErrors.map(error => error.formattedMessage || error.message), ...checks.errors];
  // JSON is local source, but executable content is never valid email output.
  if (/<script\b|\son[a-z]+\s*=|(?:javascript|vbscript)\s*:/i.test(result.html)) errors.push('Executable HTML is not allowed in email drafts.');
  const warnings = [...loaded.placeholderIssues, ...checks.warnings];
  if (/\.webp(?:[?"\s]|$)/i.test(result.html)) warnings.push('Uses WebP imagery; review image formats before delivery.');
  return { html: result.html, mjml: result.mjml, bytes: Buffer.byteLength(result.html), brand: draft.brand, theme, mode, diagnostics: { errors, warnings } };
}

module.exports = { listDrafts, readDraft, validateDraft, checkDraft, renderDraft };
