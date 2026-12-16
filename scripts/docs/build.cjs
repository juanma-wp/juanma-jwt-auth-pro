const fs = require('node:fs');
const path = require('node:path');
const MarkdownIt = require('markdown-it');
// Sources are trusted repository content; HTML preserves existing callouts,
// accessible tables and copy buttons without maintaining a second content copy.
const md = new MarkdownIt({ html: true });
const defaultFence = md.renderer.rules.fence;
md.renderer.rules.fence = (tokens, index, options, env, renderer) => {
  const token = tokens[index];
  if (!token.info.startsWith('jwt-example ')) return defaultFence(tokens, index, options, env, renderer);
  const meta = JSON.parse(token.info.slice('jwt-example '.length));
  const escape = md.utils.escapeHtml;
  const code = token.content.replace(/\n$/, '');
  return `<div class="term"><div class="term-bar"><span class="title">${escape(meta.title)}</span><button class="copy" type="button" data-copy="${escape(meta.id)}">Copy</button></div><pre id="${escape(meta.id)}">${escape(code)}</pre></div>\n`;
};
const root = path.resolve(__dirname, '../..');
const pages = require('./pages.json');
const args = process.argv.slice(2);
const check = args.includes('--check');
const target = args.find(arg => arg !== '--check');
if (!target) throw new Error('Usage: npm run docs:build -- SITE_DIRECTORY [--check]');
const { renderBlog, blogAssetPaths } = require('./blog.cjs');
const { buildSearch } = require('./search.cjs');
const { buildLlms, pluginVersion } = require('./llms.cjs');
const version = pluginVersion();
let stale = 0;
function writePage(relative, html) {
  const output = path.resolve(target, relative);
  if (check) {
    if (!fs.existsSync(output) || fs.readFileSync(output, 'utf8') !== html) {
      console.error(`Out of date: ${output}`);
      stale++;
    }
  } else {
    fs.mkdirSync(path.dirname(output), { recursive: true });
    fs.writeFileSync(output, html);
  }
}
function writeAsset(relative) {
  const source = path.join(root, 'assets', 'docs', relative);
  const output = path.join(target, 'assets', 'docs', relative);
  if (check) {
    if (!fs.existsSync(output) || !fs.readFileSync(output).equals(fs.readFileSync(source))) {
      console.error(`Out of date: ${output}`);
      stale++;
    }
  } else {
    fs.mkdirSync(path.dirname(output), { recursive: true });
    fs.copyFileSync(source, output);
  }
}
// The Previous/Next pager follows the documentation order declared in pages.json,
// so the Markdown sources stay readable and the links cannot drift from the menu.
const escape = md.utils.escapeHtml;
const docsPath = slug => `docs/${slug === 'overview' ? '' : slug + '/'}`;
const seen = new Set();
for (const page of pages) {
  if (!/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(page.slug || '')) throw new Error(`Invalid documentation slug: ${page.slug}`);
  if (seen.has(page.slug)) throw new Error(`Duplicate documentation page: ${page.slug}`);
  if (typeof page.title !== 'string' || !page.title.trim()) throw new Error(`Missing documentation title: ${page.slug}`);
  seen.add(page.slug);
}
function pager(index) {
  const link = (page, label, attributes) => page
    ? `<a${attributes} href="/${docsPath(page.slug)}"><small>${label}</small>${escape(page.title)}</a>`
    : '<span></span>';
  return `<div class="next-prev">${link(pages[index - 1], 'Previous', '')}${link(pages[index + 1], 'Next', ' class="r"')}</div>\n`;
}
const indexed = [];
pages.forEach((page, index) => {
  const template = fs.readFileSync(path.join(__dirname, 'templates', page.slug + '.html'), 'utf8');
  if (template.split('{{CONTENT}}').length !== 2) throw new Error(`Invalid template: ${page.slug}`);
  const content = fs.readFileSync(path.join(root, 'DOCS', page.slug + '.md'), 'utf8');
  if (content.includes('next-prev')) throw new Error(`Remove the hand-written pager from DOCS/${page.slug}.md; the build generates it`);
  if (template.split('</head>').length !== 2) throw new Error(`Invalid template head: ${page.slug}`);
  // The page header states the plugin version the page was built with, and the structured data
  // carries it too, so a reader or an agent can tell whether the page applies to their install.
  // The Markdown twin repeats it, so copying or fetching the page without the HTML keeps it.
  const lead = template.indexOf('<p class="lead">');
  if (lead === -1 || template.indexOf('<p class="lead">', lead + 1) !== -1) throw new Error(`Invalid template lead: ${page.slug}`);
  const leadEnd = template.indexOf('</p>', lead) + '</p>'.length;
  const about = '"about": {"@type": "SoftwareApplication", "name": "JuanMa JWT Auth Pro"}';
  if (template.split(about).length !== 2) throw new Error(`Invalid template structured data: ${page.slug}`);
  // "View as Markdown" opens the page's Markdown twin and "Copy Markdown" copies the same file;
  // page-actions.js shows the button only when it can work.
  const markdown = `/${docsPath(page.slug)}index.md`;
  const actions = `<div class="page-actions"><a href="${markdown}" type="text/markdown">View as Markdown</a>` +
    `<button type="button" data-copy-markdown="${markdown}" hidden>Copy Markdown</button>` +
    `<span class="page-actions-status sr-only" role="status"></span></div>\n`;
  if (template.split('</body>').length !== 2) throw new Error(`Invalid template body: ${page.slug}`);
  const html = (template.slice(0, leadEnd) + `\n      <p class="doc-version">Plugin version ${escape(version)}</p>` + template.slice(leadEnd))
    .replace(about, () => about.slice(0, -1) + `, "softwareVersion": ${JSON.stringify(version)}}`)
    .replace('</head>', () => `<link rel="alternate" type="text/markdown" href="${markdown}">\n<link rel="stylesheet" href="/assets/page-actions.css">\n</head>`)
    .replace('</body>', () => '<script src="/assets/page-actions.js" defer></script>\n</body>')
    .replace('{{CONTENT}}', () => actions + md.render(content) + pager(index));
  writePage(`${docsPath(page.slug)}index.html`, html);
  indexed.push({ url: `/${docsPath(page.slug)}`, title: page.title, kind: 'Docs', html });
});
const blog = renderBlog(md);
for (const file of blog) {
  writePage(file.relative, file.html);
  if (file.post) indexed.push({ url: `/blog/${file.post.slug}/`, title: file.post.title, kind: 'Guide', category: file.post.category, html: file.html });
}
const search = buildSearch(indexed);
for (const file of search) writePage(file.relative, file.html);
const machine = buildLlms();
for (const file of machine) writePage(file.relative, file.html);
for (const name of ['page-actions.css', 'page-actions.js']) writePage(`assets/${name}`, fs.readFileSync(path.join(__dirname, 'assets', name), 'utf8'));
writeAsset('wordpress-studio-open-in-browser.png');
for (const relative of blogAssetPaths()) {
  const source = path.join(root, relative);
  const output = path.join(target, relative);
  if (check) {
    if (!fs.existsSync(output) || !fs.readFileSync(output).equals(fs.readFileSync(source))) {
      console.error(`Out of date: ${output}`);
      stale++;
    }
  } else {
    fs.mkdirSync(path.dirname(output), { recursive: true });
    fs.copyFileSync(source, output);
  }
}
console.log(`${pages.length} documentation pages, ${blog.length} blog pages, ${search.length} search files and ${machine.length} machine-readable files ${check ? 'checked' : 'built'}; ${stale} stale`);
if (stale) process.exitCode = 1;
