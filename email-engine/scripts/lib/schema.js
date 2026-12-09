// Hand-rolled field validation for component data and settings. No dependencies on purpose.
//
// A spec is a type name ('text') or an object ({ type: 'text', required: true, default: 'x' }).
// Fields are optional unless `required: true`. Objects reject unknown keys so typos fail loudly.
//
// Types
//   text       string, may contain Klaviyo tags. `attr: true` if it lands in an HTML attribute (no double quotes)
//   richtext   string of inline HTML
//   url        http(s), mailto, tel, #anchor, /path or a Klaviyo tag. No double quotes, no javascript:
//   image      { src, alt, decorative?, href?, width? }. alt is required unless decorative: true
//   cta        { label, href }
//   number, boolean
//   enum       { type: 'enum', values: [...] }
//   list       { type: 'list', of: spec, min?, max? }
//   object     { type: 'object', fields: { ... } }
//   slot       MJML string, a component node ({ component, variant, data, settings }), or a list of those.
//              Resolved to a single MJML string. `accepts: 'content' | 'section'` checks what may go inside.
//   color, length, spacing, alignment   value types for settings
//   products, links, logos, ...         named types (NAMED_TYPES below)
//
// Double quotes are rejected wherever a value can end up in an MJML attribute. Use single quotes inside
// Klaviyo tags there, for example {{ first_name|default:'there' }}.

const KLAVIYO_TAG = /\{\{[^}]*\}\}|\{%[^%]*%\}/;
// Each Klaviyo tag counts as this many characters toward maxLength, whatever it holds at send time.
const TAG_STAND_IN = 12;
// Link text that says nothing to a screen reader reading a list of links.
const VAGUE_LINK = /^\s*(click here|here|link|this link|click)\s*[.!]?\s*$/i;
const URL_OK = /^(https?:\/\/|mailto:|tel:|\{\{|\{%|#)/i;
const HEX = /^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i;
const LENGTH = /^-?\d+(\.\d+)?(px|%|em)?$/;

class ComponentError extends Error {}

const BASE_TYPES = new Set([
  'text', 'richtext', 'url', 'image', 'cta', 'number', 'boolean', 'enum', 'list', 'object', 'slot',
  'color', 'length', 'spacing', 'alignment',
]);

const PRODUCT = {
  type: 'object',
  fields: {
    image: { type: 'image', required: true },
    name: { type: 'text', required: true, maxLength: 40 },
    description: { type: 'text', maxLength: 80 },
    price: 'text',
    salePrice: 'text',
    discount: 'text',
    badge: 'text',
    url: 'url',
    cta: 'cta',
  },
};

// Shared shapes so every component that takes "products" or "links" validates them the same way.
const NAMED_TYPES = {
  product: PRODUCT,
  products: { type: 'list', of: PRODUCT },
  link: { type: 'object', fields: { label: { type: 'text', required: true }, href: { type: 'url', required: true } } },
  links: { type: 'list', of: 'link' },
  logo: { type: 'object', fields: { src: { type: 'url', required: true }, alt: { type: 'text', attr: true, required: true }, href: 'url', width: 'length' } },
  logos: { type: 'list', of: 'logo' },
  stat: { type: 'object', fields: { value: { type: 'text', required: true }, label: { type: 'text', required: true }, note: 'text' } },
  stats: { type: 'list', of: 'stat' },
  feature: {
    type: 'object',
    fields: { title: { type: 'text', required: true }, description: 'text', icon: 'image', number: 'text', cta: 'cta' },
  },
  features: { type: 'list', of: 'feature' },
  article: {
    type: 'object',
    fields: {
      title: { type: 'text', required: true },
      excerpt: 'text',
      image: 'image',
      href: { type: 'url', required: true },
      author: 'text',
      date: 'text',
      category: 'text',
      readTime: 'text',
    },
  },
  articles: { type: 'list', of: 'article' },
  faqItem: { type: 'object', fields: { question: { type: 'text', required: true }, answer: { type: 'richtext', required: true } } },
  faqItems: { type: 'list', of: 'faqItem' },
  listItems: { type: 'list', of: 'text' },
  button: {
    type: 'object',
    fields: { label: { type: 'text', required: true, maxLength: 28 }, href: { type: 'url', required: true }, style: { type: 'enum', values: ['primary', 'secondary'], default: 'primary' } },
  },
  buttons: { type: 'list', of: 'button' },
  socialLink: {
    type: 'object',
    fields: {
      network: { type: 'enum', values: ['facebook', 'instagram', 'x', 'twitter', 'linkedin', 'youtube', 'pinterest', 'tiktok', 'snapchat', 'github', 'medium', 'vimeo', 'tumblr', 'web'], required: true },
      href: { type: 'url', required: true },
      label: { type: 'text', attr: true },
      icon: 'url',
    },
  },
  socialLinks: { type: 'list', of: 'socialLink' },
};

function normalize(spec) {
  const s = typeof spec === 'string' ? { type: spec } : { ...spec };
  const named = NAMED_TYPES[s.type];
  if (named) {
    const { type: _t, ...own } = s;
    return { ...normalize(named), ...own };
  }
  return s;
}

function isPlainObject(v) {
  return v !== null && typeof v === 'object' && !Array.isArray(v);
}

function clone(v) {
  return v === undefined ? v : JSON.parse(JSON.stringify(v));
}

// Problems with the spec itself (used by the registry to validate component metadata).
function specProblems(spec, where) {
  const problems = [];
  const s = normalize(spec);
  if (!isPlainObject(s) || typeof s.type !== 'string') return [`${where}: spec needs a type`];
  if (!BASE_TYPES.has(s.type)) return [`${where}: unknown type "${s.type}"`];
  if (s.maxLength !== undefined) {
    if (s.type !== 'text') problems.push(`${where}: maxLength only works on text`);
    else if (!Number.isInteger(s.maxLength) || s.maxLength < 1) problems.push(`${where}: maxLength must be a positive whole number`);
  }
  if (s.type === 'enum' && (!Array.isArray(s.values) || !s.values.length)) problems.push(`${where}: enum needs values`);
  if (s.type === 'list') {
    if (s.of === undefined) problems.push(`${where}: list needs "of"`);
    else problems.push(...specProblems(s.of, `${where}[]`));
  }
  if (s.type === 'object') {
    if (!isPlainObject(s.fields)) problems.push(`${where}: object needs fields`);
    else for (const [k, v] of Object.entries(s.fields)) problems.push(...specProblems(v, `${where}.${k}`));
  }
  return problems;
}

// Returns null when value fits, or { message, expected } when it is too long.
function checkMaxLength(value, maxLength) {
  const counted = value.replace(new RegExp(KLAVIYO_TAG, 'g'), 'x'.repeat(TAG_STAND_IN));
  if (counted.length <= maxLength) return null;
  return {
    message: `is ${counted.length} characters, limit is ${maxLength} (each Klaviyo tag counts as ${TAG_STAND_IN})`,
    expected: `${maxLength} characters or fewer`,
  };
}

// Returns null when the URL is allowed, or { message, expected } when its host is not on the brand's list.
// allowedHosts is a lowercase list like ['sanecotec.com']. Subdomains pass (shop.sanecotec.com); lookalikes do
// not (evilsanecotec.com, sanecotec.com.evil.biz). mailto:, tel:, # and a link that IS a Klaviyo tag stay allowed.
// A tag later in the link ({{ email }} in the query) does not skip the check: the host is still read.
function checkLinkHost(url, allowedHosts) {
  if (/^(mailto:|tel:|#)/i.test(url) || /^(\{\{|\{%)/.test(url)) return null;
  const expected = `a link on one of: ${allowedHosts.join(', ')}`;
  let host;
  try {
    host = new URL(url).hostname;
  } catch {
    return { message: `has no host that can be read, got "${url}"`, expected };
  }
  if (allowedHosts.some((h) => host === h || host.endsWith('.' + h))) return null;
  return { message: `host "${host}" is not on this brand's allowed list`, expected };
}

function typeName(v) {
  return Array.isArray(v) ? 'a list' : v === null ? 'null' : `a ${typeof v}`;
}

// One validation problem, as plain data a person or a model can act on.
//   path      where in the data, e.g. "hero.cta.href"
//   rule      a stable name for the rule that failed, e.g. "required", "url-scheme"
//   message   what is wrong, without the path
//   expected  what would pass
//   text      the readable line shown today: "<path> <message>"
function issue(path, rule, message, expected) {
  return { path, rule, message, expected, text: `${path} ${message}` };
}

const URL_EXPECTED = 'a URL starting with https://, http://, mailto:, tel:, # or a Klaviyo tag';

/**
 * Validates `value` against `spec`. Pushes issues (see issue() above) to `errors` and returns the coerced value
 * (defaults applied, slots rendered). `ctx.renderSlot(value, accepts)` renders slot content.
 */
function check(spec, value, path, errors, ctx = {}) {
  const s = normalize(spec);

  if (value === undefined || value === null) {
    if (s.default !== undefined) return clone(s.default);
    if (s.required) errors.push(issue(path, 'required', 'is required', `a ${s.type} value`));
    return undefined;
  }

  const bad = (rule, msg, expected) => {
    errors.push(issue(path, rule, msg, expected));
    return undefined;
  };

  switch (s.type) {
    case 'text':
    case 'richtext': {
      if (typeof value !== 'string') return bad('type', `must be text, got ${typeName(value)}`, 'a string');
      if (value.trim() === '' && !s.allowEmpty) return bad('not-empty', 'must not be empty (leave it out instead)', 'non-empty text, or leave the field out');
      if (s.attr && value.includes('"')) {
        return bad('no-double-quote', `contains a double quote, use single quotes (it ends up in an HTML attribute)`, 'the same text with single quotes');
      }
      if (s.maxLength !== undefined) {
        const tooLong = checkMaxLength(value, s.maxLength);
        if (tooLong) return bad('max-length', tooLong.message, tooLong.expected);
      }
      return value;
    }
    case 'url': {
      if (typeof value !== 'string' || value.trim() === '') return bad('type', 'must be a URL', URL_EXPECTED);
      if (value.includes('"')) return bad('no-double-quote', `contains a double quote, use single quotes inside Klaviyo tags`, 'the same URL with single quotes');
      if (/^\s*javascript:/i.test(value)) return bad('url-scheme', 'must not be a javascript: URL', URL_EXPECTED);
      if (!URL_OK.test(value.trim())) {
        const relative = value.trim().startsWith('/') ? ' (a /path link goes nowhere in an inbox, use the full https:// link)' : '';
        return bad('url-scheme', `must start with https://, http://, mailto:, tel:, # or a Klaviyo tag, got "${value}"${relative}`, URL_EXPECTED);
      }
      if (ctx.allowedHosts) {
        const offList = checkLinkHost(value.trim(), ctx.allowedHosts);
        if (offList) return bad('link-host', offList.message, offList.expected);
      }
      return value;
    }
    case 'number': {
      if (typeof value !== 'number' || Number.isNaN(value)) return bad('type', `must be a number, got ${typeName(value)}`, 'a number');
      if (s.min !== undefined && value < s.min) return bad('min', `must be at least ${s.min}`, `a number >= ${s.min}`);
      if (s.max !== undefined && value > s.max) return bad('max', `must be at most ${s.max}`, `a number <= ${s.max}`);
      return value;
    }
    case 'boolean':
      return typeof value === 'boolean' ? value : bad('type', `must be true or false, got ${typeName(value)}`, 'true or false');
    case 'enum':
      return s.values.includes(value) ? value : bad('enum', `must be one of ${s.values.join(', ')}, got "${value}"`, `one of: ${s.values.join(', ')}`);
    case 'alignment':
      return ['left', 'center', 'right'].includes(value) ? value : bad('enum', `must be left, center or right, got "${value}"`, 'one of: left, center, right');
    case 'color': {
      const expected = 'a hex color (#1F2937), rgb(), transparent or a color name';
      if (typeof value !== 'string') return bad('type', 'must be a color', expected);
      if (value.includes('"')) return bad('no-double-quote', 'contains a double quote', expected);
      if (HEX.test(value) || /^rgba?\([\d\s.,%]+\)$/i.test(value) || value === 'transparent' || /^[a-z]{3,20}$/i.test(value)) {
        return value;
      }
      return bad('color', `must be a hex color, rgb(), transparent or a color name, got "${value}"`, expected);
    }
    case 'length':
      return typeof value === 'string' && LENGTH.test(value.trim()) ? value : bad('length', `must be a length like 24px, got ${JSON.stringify(value)}`, 'a length like 24px, 50% or 1.5em');
    case 'spacing': {
      const parts = typeof value === 'string' ? value.trim().split(/\s+/) : [];
      return parts.length >= 1 && parts.length <= 4 && parts.every((p) => LENGTH.test(p))
        ? value
        : bad('spacing', `must be 1-4 lengths like "16px 24px", got ${JSON.stringify(value)}`, '1-4 lengths like "16px 24px"');
    }
    case 'image': {
      if (!isPlainObject(value)) return bad('type', `must be an object { src, alt }, got ${typeName(value)}`, '{ src, alt } or { src, decorative: true }');
      const out = {};
      out.src = check({ type: 'url', required: true }, value.src, `${path}.src`, errors, ctx);
      if (value.decorative === true) {
        out.decorative = true;
        out.alt = '';
      } else {
        const before = errors.length;
        out.alt = check({ type: 'text', attr: true, required: true }, value.alt, `${path}.alt`, errors, ctx);
        if (errors.length > before && value.alt === undefined) {
          errors[errors.length - 1] = issue(`${path}.alt`, 'required', 'is required, describe the image or set decorative: true if it adds no meaning', 'alt text that describes the image, or decorative: true');
        }
      }
      if (value.href !== undefined) out.href = check('url', value.href, `${path}.href`, errors, ctx);
      if (value.width !== undefined) out.width = check('length', value.width, `${path}.width`, errors, ctx);
      const known = new Set(['src', 'alt', 'decorative', 'href', 'width']);
      for (const k of Object.keys(value)) {
        if (!known.has(k)) errors.push(issue(`${path}.${k}`, 'unknown-field', 'is not a known image field', `one of: ${[...known].join(', ')}`));
      }
      return out;
    }
    case 'cta': {
      if (!isPlainObject(value)) return bad('type', `must be an object { label, href }, got ${typeName(value)}`, '{ label, href }');
      if (typeof value.label === 'string' && VAGUE_LINK.test(value.label)) {
        errors.push(issue(`${path}.label`, 'descriptive-link-text', `"${value.label.trim()}" is not descriptive link text, say what the link does ("View your order")`, 'link text that says what the link does, e.g. "View your order"'));
      }
      const out = {
        label: check({ type: 'text', required: true, maxLength: 28 }, value.label, `${path}.label`, errors, ctx),
        href: check({ type: 'url', required: true }, value.href, `${path}.href`, errors, ctx),
      };
      for (const k of Object.keys(value)) {
        if (k !== 'label' && k !== 'href') errors.push(issue(`${path}.${k}`, 'unknown-field', 'is not a known cta field', 'one of: label, href'));
      }
      return out;
    }
    case 'list': {
      if (!Array.isArray(value)) return bad('type', `must be a list, got ${typeName(value)}`, 'a list');
      if (s.min !== undefined && value.length < s.min) return bad('min-items', `needs at least ${s.min} item(s), got ${value.length}`, `at least ${s.min} item(s)`);
      if (s.max !== undefined && value.length > s.max) return bad('max-items', `allows at most ${s.max} item(s), got ${value.length}`, `at most ${s.max} item(s)`);
      return value.map((item, i) => check({ ...normalize(s.of), required: true }, item, `${path}[${i}]`, errors, ctx));
    }
    case 'object': {
      if (!isPlainObject(value)) return bad('type', `must be an object, got ${typeName(value)}`, 'an object');
      const out = {};
      for (const [k, sub] of Object.entries(s.fields)) {
        const v = check(sub, value[k], path ? `${path}.${k}` : k, errors, ctx);
        if (v !== undefined) out[k] = v;
      }
      const known = Object.keys(s.fields);
      for (const k of Object.keys(value)) {
        if (!(k in s.fields)) {
          errors.push(issue(`${path ? `${path}.` : ''}${k}`, 'unknown-field', `is not a known field (known: ${known.join(', ') || 'none'})`, known.length ? `one of: ${known.join(', ')}` : 'no fields'));
        }
      }
      return out;
    }
    case 'slot': {
      if (!ctx.renderSlot) return bad('slot', 'slots need a renderer', 'a slot renderer (engine bug, not a data problem)');
      return ctx.renderSlot(value, s.accepts, path);
    }
    default:
      return bad('spec', `has unknown type "${s.type}"`, 'a known field type (engine bug, not a data problem)');
  }
}

// Validates a whole `fields` map (a plain object of specs). Returns { value, errors }.
function validateFields(fields, data, ctx = {}, label = '') {
  const errors = [];
  const value = check({ type: 'object', fields }, data === undefined ? {} : data, label, errors, ctx);
  return { value, errors };
}

module.exports = { ComponentError, TAG_STAND_IN, checkMaxLength, checkLinkHost, NAMED_TYPES, KLAVIYO_TAG, VAGUE_LINK, issue, check, validateFields, specProblems, normalize, isPlainObject, clone };
