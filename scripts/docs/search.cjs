// Builds the static search index for /search/ from the generated HTML, so the
// index can never describe a page the build did not produce.
const fs = require('node:fs');
const path = require('node:path');
const domino = require('@mixmark-io/domino');

const SKIP = new Set(['SCRIPT', 'STYLE', 'NAV', 'FORM']);
const clean = text => text.replace(/\s+/g, ' ').trim();

// One entry per H2 section: results link to the exact part of a long page.
function sectionsOf(article) {
  const found = [];
  let current = { heading: null, hash: '', parts: [] };
  let anchor = '';
  const flush = () => {
    const text = clean(current.parts.join(' '));
    if (text || current.heading) found.push({ heading: current.heading, hash: current.hash, text });
  };
  const visit = node => {
    for (const child of Array.from(node.children)) {
      if (SKIP.has(child.tagName) || child.classList.contains('next-prev') || child.classList.contains('toc') || child.classList.contains('page-actions')) continue;
      if (child.tagName === 'SECTION') { visit(child); continue; }
      // Documentation pages keep their fragment on an empty anchor before the heading,
      // which Markdown wraps in a paragraph of its own.
      const empty = child.tagName === 'A' ? child : child.querySelector?.('a[id]');
      if (empty?.id && !clean(child.textContent)) { anchor = empty.id; continue; }
      if (child.tagName === 'H2') {
        flush();
        const id = child.id || anchor;
        current = { heading: clean(child.textContent), hash: id ? `#${id}` : '', parts: [] };
        anchor = '';
        continue;
      }
      current.parts.push(child.textContent);
    }
  };
  visit(article);
  flush();
  return found;
}

function entriesFor(html, page) {
  const document = domino.createWindow(html).document;
  const article = document.querySelector('article');
  if (!article) throw new Error(`No article to index: ${page.url}`);
  const lead = clean(document.querySelector('.post-hero .lead')?.textContent || '');
  return sectionsOf(article).map((section, index) => ({
    url: page.url + section.hash,
    title: page.title,
    kind: page.kind,
    ...(page.category ? { category: page.category } : {}),
    ...(section.heading ? { heading: section.heading } : {}),
    text: clean(`${index === 0 ? lead + ' ' : ''}${section.text}`)
  })).filter(entry => entry.text || entry.heading);
}

function buildSearch(pagesWithHtml) {
  const entries = pagesWithHtml.flatMap(page => entriesFor(page.html, page));
  if (!entries.length) throw new Error('Empty search index');
  const assets = ['search.css', 'search.js'].map(name => ({
    relative: `assets/${name}`,
    html: fs.readFileSync(path.join(__dirname, 'assets', name), 'utf8')
  }));
  return [
    { relative: 'assets/search-index.json', html: JSON.stringify({ entries }) + '\n' },
    { relative: 'search/index.html', html: fs.readFileSync(path.join(__dirname, 'templates/search.html'), 'utf8') },
    ...assets
  ];
}

module.exports = { sectionsOf, entriesFor, buildSearch };
