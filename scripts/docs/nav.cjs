// The documentation sidebar used to be copied into every template, so a new
// section or page could ship while the menu still described an older page.
// The build writes it from pages.json and from the sections of the page itself.
const domino = require('@mixmark-io/domino');
const escape = new (require('markdown-it'))().utils.escapeHtml;

// The guides index is not a documentation page. It stays as the last group,
// the way every docs page has always linked to the articles.
const TRAILING_LINKS = [{ group: 'Tutorials', href: '/blog/', title: 'Guides and articles' }];

const docsPath = slug => `docs/${slug === 'overview' ? '' : slug + '/'}`;
const clean = text => text.replace(/\s+/g, ' ').trim();

function validatePages(pages) {
  if (!Array.isArray(pages) || !pages.length) throw new Error('pages.json has no documentation pages');
  const seen = new Set();
  const groups = new Set();
  let previous = '';
  for (const page of pages) {
    if (!page || typeof page !== 'object') throw new Error('Invalid documentation page entry');
    if (!/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(page.slug || '')) throw new Error(`Invalid documentation slug: ${page.slug}`);
    if (seen.has(page.slug)) throw new Error(`Duplicate documentation page: ${page.slug}`);
    if (typeof page.title !== 'string' || !page.title.trim()) throw new Error(`Missing documentation title: ${page.slug}`);
    if (typeof page.group !== 'string' || !page.group.trim()) throw new Error(`Missing sidebar group: ${page.slug}`);
    if (TRAILING_LINKS.some(link => link.group === page.group)) {
      throw new Error(`Sidebar group "${page.group}" is reserved for the guides index`);
    }
    if (page.group !== previous) {
      if (groups.has(page.group)) throw new Error(`Sidebar group "${page.group}" is split; keep its pages together in pages.json`);
      groups.add(page.group);
      previous = page.group;
    }
    seen.add(page.slug);
  }
  return pages;
}

// Templates keep the header, the hero and the article shell. The sidebar is a
// placeholder so a hand-copied menu cannot survive the next build.
function assertTemplate(template, slug) {
  if (template.split('{{CONTENT}}').length !== 2) throw new Error(`Invalid template: ${slug}`);
  if (template.split('{{NAV}}').length !== 2) throw new Error(`Invalid template nav: ${slug}`);
  if (template.includes('docs-nav') || template.includes('docs-menu') || template.includes('dn-sub') || template.includes('dn-label')) {
    throw new Error(`Remove the hardcoded sidebar from scripts/docs/templates/${slug}.html; the build generates it`);
  }
}

function documentOf(html) {
  return domino.createWindow(html).document;
}

function assertUniqueIds(html, where) {
  const seen = new Set();
  for (const node of Array.from(documentOf(html).querySelectorAll('[id]'))) {
    if (!node.id) continue;
    if (seen.has(node.id)) throw new Error(`Duplicate id "${node.id}" in ${where}`);
    seen.add(node.id);
  }
}

// The fragment lives on an empty anchor immediately before the heading.
// Markdown wraps that anchor in its own paragraph and does not copy the id onto the h2.
function anchorId(heading) {
  if (heading.id) return heading.id;
  let previous = heading.previousElementSibling;
  while (previous && !clean(previous.textContent)) {
    const anchor = previous.tagName === 'A' ? previous : previous.querySelector && previous.querySelector('a[id]');
    if (anchor && anchor.id) return anchor.id;
    previous = previous.previousElementSibling;
  }
  return '';
}

// One sidebar entry per section, in page order. A section that should be in
// the menu has exactly one ## heading and a unique anchor; anything else fails
// the build instead of disappearing from the menu.
function sectionLinks(html, slug) {
  const where = `DOCS/${slug}.md`;
  const article = documentOf(`<!doctype html><html><body><article>${html}</article></body></html>`).querySelector('article');
  const seen = new Set();
  for (const node of Array.from(article.querySelectorAll('[id]'))) {
    if (seen.has(node.id)) throw new Error(`Duplicate anchor "${node.id}" in ${where}`);
    seen.add(node.id);
  }
  const sections = Array.from(article.children).filter(node => node.tagName === 'SECTION');
  const headings = Array.from(article.querySelectorAll('h2'));
  if (!sections.length || headings.length !== sections.length) {
    throw new Error(`Every section needs one heading, and every heading needs a section, in ${where}`);
  }
  const links = [];
  for (const section of sections) {
    const found = Array.from(section.querySelectorAll('h2'));
    if (found.length !== 1) throw new Error(`A section needs one heading in ${where}`);
    const title = clean(found[0].textContent);
    const id = anchorId(found[0]);
    if (!id) throw new Error(`Section "${title}" has no anchor in ${where}`);
    if (!title) throw new Error(`Section #${id} has an empty heading in ${where}`);
    links.push({ id, title });
  }
  return links;
}

const SEARCH_FORM = `<form class="docs-search" role="search" action="/search/" method="get">
<label class="sr-only" for="docs-search">Search the documentation and guides</label>
<div class="search-field">
<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="6.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M16 16l4.5 4.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
<input id="docs-search" type="search" name="q" placeholder="Search the docs…" autocomplete="off" spellcheck="false">
</div>
</form>`;

function renderNav(pages, currentSlug, sections) {
  validatePages(pages);
  if (!pages.some(page => page.slug === currentSlug)) throw new Error(`Unknown documentation page: ${currentSlug}`);
  if (!Array.isArray(sections) || !sections.length) throw new Error(`No sidebar sections for ${currentSlug}`);
  const groups = [];
  const add = (label, item) => {
    const last = groups[groups.length - 1];
    if (!last || last.label !== label) groups.push({ label, items: [] });
    groups[groups.length - 1].items.push(item);
  };
  for (const page of pages) {
    add(page.group, { href: `/${docsPath(page.slug)}`, title: page.title, slug: page.slug });
  }
  for (const link of TRAILING_LINKS) add(link.group, link);
  const body = groups.map(group => {
    const items = group.items.map(item => {
      const current = item.slug === currentSlug;
      const link = `<a href="${escape(item.href)}"${current ? ' aria-current="page"' : ''}>${escape(item.title)}</a>`;
      if (!current) return `<li>${link}</li>`;
      const sub = sections.map(section => `<li><a href="${escape(item.href)}#${escape(section.id)}">${escape(section.title)}</a></li>`).join('');
      return `<li>${link}\n<ul class="dn-sub">${sub}</ul>\n</li>`;
    }).join('\n');
    return `<p class="dn-label">${escape(group.label)}</p><ul>\n${items}\n</ul>`;
  }).join('\n');
  return `<nav class="docs-nav" aria-label="Documentation">\n${SEARCH_FORM}\n<details class="docs-menu" open><summary>Docs menu</summary><div class="docs-menu-body">\n${body}\n</div></details></nav>`;
}

// A fragment on a documentation URL, or a bare fragment on a documentation page.
// Links to other parts of the site, and off-site links, are left alone.
function docsFragment(href, pageUrl) {
  if (!href || /^(?:[a-z][a-z0-9+.-]*:|\/\/)/i.test(href)) return null;
  const hashAt = href.indexOf('#');
  if (hashAt === -1) return null;
  let hash = href.slice(hashAt + 1);
  if (!hash) return null;
  try { hash = decodeURIComponent(hash); } catch { /* keep the raw fragment */ }
  let path = href.slice(0, hashAt);
  const query = path.indexOf('?');
  if (query !== -1) path = path.slice(0, query);
  if (!path) path = pageUrl;
  if (!path.startsWith('/docs')) return null;
  if (!path.endsWith('/')) path += '/';
  return { path, hash };
}

function assertDocsAnchors(documents) {
  const byUrl = new Map();
  for (const entry of documents) {
    if (byUrl.has(entry.url)) throw new Error(`Duplicate document URL: ${entry.url}`);
    byUrl.set(entry.url, entry.html);
  }
  const parsed = new Map();
  const documentFor = url => {
    if (!parsed.has(url)) {
      if (!byUrl.has(url)) return null;
      parsed.set(url, documentOf(byUrl.get(url)));
    }
    return parsed.get(url);
  };
  for (const [url] of byUrl) {
    for (const link of Array.from(documentFor(url).querySelectorAll('a[href]'))) {
      const target = docsFragment(link.getAttribute('href'), url);
      if (!target) continue;
      const targetDocument = documentFor(target.path);
      if (!targetDocument) throw new Error(`Link to a missing documentation page ${target.path}#${target.hash} from ${url}`);
      if (!targetDocument.getElementById(target.hash)) {
        throw new Error(`Broken documentation anchor ${target.path}#${target.hash} linked from ${url}`);
      }
    }
  }
}

module.exports = {
  TRAILING_LINKS,
  docsPath,
  validatePages,
  assertTemplate,
  assertUniqueIds,
  sectionLinks,
  renderNav,
  docsFragment,
  assertDocsAnchors
};
