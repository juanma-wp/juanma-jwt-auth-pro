// Builds the machine-readable companions of the HTML site — llms.txt, llms-full.txt,
// the OpenAPI description and sitemap.xml — from the same sources as the pages, so a new
// page cannot reach production while staying absent from the files agents and crawlers read.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const base = require('./spacefast.json').url.replace(/\/$/, '');
const pages = require('./pages.json');
const manifest = require('./llms.json');
const { readPosts } = require('./blog.cjs');
const domino = require('@mixmark-io/domino');

const docsPath = slug => `docs/${slug === 'overview' ? '' : slug + '/'}`;
const docsUrl = slug => `${base}/${docsPath(slug)}`;
const postUrl = slug => `${base}/blog/${slug}/`;

// The published version is the plugin header, not package.json: it is what a reader installs.
function pluginVersion() {
  const file = path.join(root, 'plugin/juanma-jwt-auth-pro/juanma-jwt-auth-pro.php');
  const match = fs.readFileSync(file, 'utf8').match(/^\s*\*\s*Version:\s*([0-9]+\.[0-9]+(?:\.[0-9]+)?)\s*$/m);
  if (!match) throw new Error('No plugin version in the plugin header');
  return match[1];
}

// A single OpenAPI document: the repository copy and the copy the plugin ships must not drift.
function openapiSource() {
  const source = fs.readFileSync(path.join(root, 'openapi.yml'), 'utf8');
  const shipped = fs.readFileSync(path.join(root, 'plugin/juanma-jwt-auth-pro/openapi.yml'), 'utf8');
  if (source !== shipped) throw new Error('openapi.yml differs from the copy shipped in plugin/; publish one document');
  if (!/^openapi:\s*3\./m.test(source)) throw new Error('openapi.yml is not an OpenAPI 3 document');
  for (const route of ['/token', '/refresh', '/verify', '/logout', '/sessions']) {
    if (!source.includes(`  ${route}:`)) throw new Error(`openapi.yml does not describe ${route}`);
  }
  return source;
}

// The plugin keeps the relative server URL: class-openapi-spec.php swaps it for rest_url('jwt/v1')
// of the installation that serves it. A static copy on the documentation domain has no such
// substitution, so a relative URL would resolve against this site and send credentials here.
// The published copy names the server as a variable the client must set to its own WordPress.
const RELATIVE_SERVER = '  - url: /wp-json/jwt/v1\n    description: WordPress REST API - JWT Auth Pro\n';
const STATIC_SERVER = [
  "  - url: '{site}/wp-json/jwt/v1'",
  '    description: >-',
  '      Your own WordPress site. Set the site variable to its address before sending',
  '      any request; this documentation domain does not run the API. The path differs',
  '      on sites without pretty permalinks (?rest_route=/jwt/v1). An installed plugin',
  '      serves this document with its own server URL at /wp-json/jwt/v1/openapi.',
  '    variables:',
  '      site:',
  '        default: https://example.invalid',
  '        description: >-',
  '          Scheme and host of your WordPress site, plus its subdirectory if it has one,',
  '          without a trailing slash. example.invalid is a reserved placeholder that never resolves.',
  ''
].join('\n');

function openapi() {
  const source = openapiSource();
  if (source.split(RELATIVE_SERVER).length !== 2) throw new Error('openapi.yml no longer has the single relative server the static copy replaces');
  const published = source.replace(RELATIVE_SERVER, () => STATIC_SERVER);
  if (/^\s*- url:\s*['"]?\//m.test(published)) throw new Error('The published OpenAPI document still has a relative server URL');
  return published;
}

// Every documentation page belongs to exactly one llms.txt section and carries a summary,
// so adding a page to pages.json without describing it fails the build instead of the page
// disappearing from the index, which is how /docs/try/ and /docs/agents/ left the sitemap.
function validate(posts, catalog = pages, index = manifest) {
  const slugs = catalog.map(page => page.slug);
  const listed = index.sections.flatMap(section => section.pages || []);
  for (const slug of listed) {
    if (!slugs.includes(slug)) throw new Error(`llms.json lists a page that does not exist: ${slug}`);
    if (typeof index.pages[slug] !== 'string' || !index.pages[slug].trim()) throw new Error(`llms.json has no summary for ${slug}`);
  }
  for (const slug of slugs) {
    const count = listed.filter(entry => entry === slug).length;
    if (count !== 1) throw new Error(`${slug} appears in ${count} llms.json sections; it must appear in exactly one`);
  }
  for (const key of Object.keys(index.pages)) {
    if (!slugs.includes(key)) throw new Error(`llms.json describes a page that does not exist: ${key}`);
  }
  if (index.sections.filter(section => section.posts).length !== 1) throw new Error('Exactly one llms.json section must carry the guides');
  for (const section of index.sections) {
    if (typeof section.heading !== 'string' || !section.heading.trim()) throw new Error('A llms.json section has no heading');
    for (const extra of section.extras || []) {
      for (const key of ['title', 'path', 'summary']) {
        if (typeof extra[key] !== 'string' || !extra[key].trim()) throw new Error(`A llms.json extra entry has no ${key}`);
      }
      if (!extra.path.startsWith('/')) throw new Error(`A llms.json extra entry is not a site path: ${extra.path}`);
    }
  }
  if (!posts.length) throw new Error('No guides to index');
  for (const key of ['title', 'summary']) {
    if (typeof manifest[key] !== 'string' || !manifest[key].trim()) throw new Error(`llms.json has no ${key}`);
  }
}

// The Markdown sources embed HTML for accessible tables, callouts and the source footer.
// A text file for machine readers gets the same information as Markdown: GFM tables instead
// of table markup, and quotes instead of callout containers, at about a third of the tokens.
function href(target, where, pageUrl) {
  if (/^(?:https?:|mailto:)/.test(target)) return target;
  if (target.startsWith('#')) {
    if (!pageUrl) throw new Error(`Fragment link "${target}" in ${where} has no page to resolve against`);
    return pageUrl + target;
  }
  if (target.startsWith('/')) return base + target;
  throw new Error(`Link "${target}" in ${where} is neither absolute nor a site path`);
}

function inline(node, where, pageUrl) {
  if (node.nodeType === 3) return node.textContent.replace(/\s+/g, ' ');
  const text = Array.from(node.childNodes, child => inline(child, where, pageUrl)).join('');
  switch (node.tagName) {
    case 'CODE': {
      // A linked path renders as <code><a>…</a></code>; Markdown needs the link outside the code span.
      const link = node.children.length === 1 && node.children[0].tagName === 'A' && node.children[0].getAttribute('href');
      if (link && node.textContent.trim() === node.children[0].textContent.trim()) {
        return `[\`${node.textContent.trim()}\`](${href(link, where, pageUrl)})`;
      }
      return text.trim() ? '`' + node.textContent.trim() + '`' : '';
    }
    case 'SPAN': return node.classList.contains('verb') ? `${text.trim()} ` : text;
    case 'A': {
      const target = node.getAttribute('href');
      if (!target) return text;
      return text.trim() ? `[${text.trim()}](${href(target, where, pageUrl)})` : '';
    }
    case 'STRONG': case 'B': return text.trim() ? `**${text.trim()}**` : '';
    case 'EM': case 'I': return text.trim() ? `*${text.trim()}*` : '';
    case 'BR': return ' ';
    default: return text;
  }
}

function cells(row, where, pageUrl) {
  return Array.from(row.querySelectorAll('th, td'), cell => inline(cell, where, pageUrl).replace(/\s+/g, ' ').replace(/\|/g, '\\|').trim());
}

function table(node, where, pageUrl) {
  const head = node.querySelector('thead tr');
  const body = Array.from(node.querySelectorAll('tbody tr'), row => cells(row, where, pageUrl));
  const rows = head ? [cells(head, where, pageUrl), ...body] : body;
  if (!rows.length) throw new Error(`Empty table in ${where}`);
  const width = Math.max(...rows.map(row => row.length));
  const line = row => `| ${Array.from({ length: width }, (_, i) => row[i] || '').join(' | ')} |`;
  const header = head ? rows[0] : Array.from({ length: width }, (_, i) => `Column ${i + 1}`);
  const rest = head ? rows.slice(1) : rows;
  return [line(header), `|${' --- |'.repeat(width)}`, ...rest.map(line)].join('\n');
}

function htmlBlock(html, where, pageUrl) {
  const document = domino.createWindow(`<div id="llms-root">${html}</div>`).document;
  const root = document.getElementById('llms-root');
  const parts = [];
  const visit = node => {
    for (const child of Array.from(node.childNodes)) {
      if (child.nodeType === 3) {
        const text = child.textContent.replace(/\s+/g, ' ').trim();
        if (text) parts.push(text);
        continue;
      }
      if (child.nodeType !== 1) continue;
      if (child.tagName === 'TABLE') { parts.push(table(child, where, pageUrl)); continue; }
      if (child.tagName === 'PRE') { parts.push('```', child.textContent.replace(/\n$/, ''), '```'); continue; }
      if (child.tagName === 'DIV' && child.classList.contains('callout')) {
        const label = child.querySelector('.label');
        const text = Array.from(child.childNodes)
          .filter(part => part !== label)
          .map(part => inline(part, where, pageUrl)).join(' ').replace(/\s+/g, ' ').trim();
        parts.push(`> ${label ? `**${label.textContent.trim()}** ` : ''}${text}`);
        continue;
      }
      if (['DIV', 'SECTION', 'UL', 'OL'].includes(child.tagName)) { visit(child); continue; }
      if (child.tagName === 'LI') { parts.push(`- ${inline(child, where, pageUrl).replace(/\s+/g, ' ').trim()}`); continue; }
      const text = inline(child, where, pageUrl).replace(/\s+/g, ' ').trim();
      if (text) parts.push(text);
    }
  };
  visit(root);
  return parts.filter(Boolean).join('\n\n');
}

const FENCE = /^(`{3,})(.*)$/;

// Keeps the Markdown a reader sees on the site: drops the layout-only markup, turns the
// titled terminal blocks into a title and a plain fence, and refuses a link that would not
// resolve outside the website.
function plain(markdown, where, pageUrl = '') {
  const out = [];
  let fence = null;
  for (const line of markdown.split('\n')) {
    const match = line.match(FENCE);
    if (fence) {
      if (match && match[1].length >= fence.length && !match[2].trim()) {
        fence = null;
        out.push(match[1]);
      } else {
        out.push(line);
      }
      continue;
    }
    if (match) {
      fence = match[1];
      const info = match[2].trim();
      if (info.startsWith('jwt-example ')) {
        const meta = JSON.parse(info.slice('jwt-example '.length));
        if (!meta.title) throw new Error(`A titled example has no title: ${where}`);
        out.push(`**${meta.title}**`, '', match[1]);
      } else {
        out.push(line);
      }
      continue;
    }
    const trimmed = line.trim();
    if (/^<\/?section>$/.test(trimmed)) continue;
    if (/^<a id="[^"]+"><\/a>$/.test(trimmed)) continue;
    if (trimmed.startsWith('<') && trimmed.endsWith('>')) {
      const converted = htmlBlock(trimmed, where, pageUrl);
      if (converted) out.push(converted);
      continue;
    }
    out.push(line.replace(/\]\((\S+?)((?:\s+"[^"]*")?)\)/g, (whole, target, title) =>
      `](${href(target, where, pageUrl)}${title})`));
  }
  if (fence) throw new Error(`Unclosed code fence in ${where}`);
  return out.join('\n').replace(/\n{3,}/g, '\n\n').trim() + '\n';
}

// One Markdown file per documentation page, next to its HTML: docs/<slug>/index.md.
const markdownPath = slug => `${docsPath(slug)}index.md`;

function pageMarkdown(page) {
  const source = fs.readFileSync(path.join(root, 'DOCS', page.slug + '.md'), 'utf8');
  return [`# ${page.title}`, '', `Source: ${docsUrl(page.slug)}`, `Plugin version: ${pluginVersion()}.`, '',
    plain(source, `DOCS/${page.slug}.md`, docsUrl(page.slug))].join('\n');
}

function llmsIndex(posts) {
  const titles = new Map(pages.map(page => [page.slug, page.title]));
  const lines = [`# ${manifest.title}`, '', `> ${manifest.summary}`, ''];
  lines.push(`Plugin version: ${pluginVersion()}.`, ...manifest.notes,
    `Every documentation page also exists as Markdown: add index.md to its address, for example ${base}/${markdownPath('endpoints')}.`, '');
  for (const section of manifest.sections) {
    lines.push(`## ${section.heading}`, '');
    for (const slug of section.pages || []) {
      lines.push(`- [${titles.get(slug)}](${docsUrl(slug)}): ${manifest.pages[slug]}`);
    }
    if (section.posts) {
      for (const post of posts) lines.push(`- [${post.title}](${postUrl(post.slug)}): ${post.description}`);
    }
    for (const extra of section.extras || []) {
      lines.push(`- [${extra.title}](${base}${extra.path}): ${extra.summary}`);
    }
    lines.push('');
  }
  return lines.join('\n').replace(/\n{3,}/g, '\n\n');
}

function llmsFull(posts) {
  const parts = [
    `# ${manifest.title} — complete documentation`,
    '',
    `> ${manifest.summary}`,
    '',
    `Plugin version: ${pluginVersion()}. Generated from the Markdown sources of ${base}; every link is absolute.`,
    ...manifest.notes,
    ''
  ];
  for (const page of pages) parts.push('---', '', pageMarkdown(page));
  // The guides are long and task-specific: including all of them would triple the file an
  // agent loads to answer an API question. They stay one request away, listed in llms.txt.
  if (manifest.full && manifest.full.guides) {
    for (const post of posts) {
      parts.push('---', '', `# ${post.title}`, '', `Source: ${postUrl(post.slug)}`, `Guide published ${post.date}.`, '', plain(post.content, `DOCS/blog/${post.slug}.md`, postUrl(post.slug)));
    }
  } else {
    parts.push('---', '', '# Guides', '', 'Task-based guides are not included in this file. Each one is a page of its own:', '',
      ...posts.map(post => `- [${post.title}](${postUrl(post.slug)}): ${post.description}`), '');
  }
  return parts.join('\n').replace(/\n{3,}/g, '\n\n');
}

// Generated from pages.json and the articles themselves: the list cannot omit a published page.
function sitemap(posts) {
  const entry = (loc, lastmod) => `  <url><loc>${loc}</loc>${lastmod ? `<lastmod>${lastmod}</lastmod>` : ''}</url>`;
  const urls = [
    entry(`${base}/`),
    ...pages.map(page => entry(docsUrl(page.slug))),
    entry(`${base}/blog/`),
    ...posts.map(post => entry(postUrl(post.slug)))
  ];
  return ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', ...urls, '</urlset>', ''].join('\n');
}

function buildLlms(posts = readPosts()) {
  validate(posts);
  return [
    { relative: 'llms.txt', html: llmsIndex(posts) },
    { relative: 'llms-full.txt', html: llmsFull(posts) },
    { relative: 'openapi.yaml', html: openapi() },
    { relative: 'sitemap.xml', html: sitemap(posts) },
    ...pages.map(page => ({ relative: markdownPath(page.slug), html: pageMarkdown(page) }))
  ];
}

module.exports = { buildLlms, plain, htmlBlock, table, sitemap, llmsIndex, llmsFull, openapi, openapiSource, pluginVersion, validate, markdownPath, pageMarkdown };
