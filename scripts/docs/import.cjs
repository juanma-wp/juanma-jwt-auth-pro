// One-time import of the reviewed static site. Never run as part of the build.
const fs = require('node:fs');
const path = require('node:path');
const Turndown = require('turndown');
const source = process.argv[2];
if (!source) throw new Error('Usage: node scripts/docs/import.cjs SITE_DIRECTORY');
const td = new Turndown({ headingStyle: 'atx', codeBlockStyle: 'fenced' });
td.addRule('presentation', {
  filter: node => ['DIV', 'TABLE', 'PRE'].includes(node.nodeName) || node.nodeName === 'P' && node.hasAttribute('class'),
  replacement: (_, node) => '\n\n' + node.outerHTML.replace(/<pre\b[^>]*>[\s\S]*?<\/pre>/g, block => block.replace(/\n/g, '&#10;')) + '\n\n'
});
td.addRule('codeExamples', {
  filter: node => node.nodeName === 'DIV' && node.classList.contains('term'),
  replacement: (_, node) => {
    const pre = node.querySelector('pre');
    const title = node.querySelector('.title');
    if (!pre) throw new Error('Code example without pre');
    const meta = JSON.stringify({ id: pre.id, title: title ? title.textContent : 'Code' });
    return '\n\n````jwt-example ' + meta + '\n' + pre.textContent.replace(/\n/g, 'JWT_DOC_NEWLINE') + '\n````\n\n';
  }
});
td.addRule('sections', {
  filter: 'section', replacement: content => '\n\n<section>\n\n' + content.trim() + '\n\n</section>\n\n'
});
td.addRule('anchors', {
  filter: node => /^H[1-6]$/.test(node.nodeName),
  replacement: (content, node) => '\n\n' + (node.id ? `<a id="${node.id}"></a>\n\n` : '') + '#'.repeat(Number(node.nodeName[1])) + ' ' + content + '\n\n'
});
// Page links have no fragment. Section links do, so they do not decide the group.
function groupFor(html, slug) {
  const body = html.match(/<div class="docs-menu-body">([\s\S]*?)<\/div><\/details>/);
  if (!body) return '';
  const wanted = slug === 'overview' ? '/docs/' : `/docs/${slug}/`;
  let group = '';
  for (const part of body[1].split('<p class="dn-label">').slice(1)) {
    const label = part.slice(0, part.indexOf('</p>'));
    if (part.includes(`href="${wanted}"`)) group = label;
  }
  return group;
}
const root = path.resolve(__dirname, '../..');
const entries = fs.readdirSync(path.join(source, 'docs'), { withFileTypes: true });
const pages = ['overview', ...entries.filter(e => e.isDirectory()).map(e => e.name)];
const manifest = [];
for (const slug of pages) {
  const relative = slug === 'overview' ? 'docs/index.html' : `docs/${slug}/index.html`;
  const html = fs.readFileSync(path.join(source, relative), 'utf8');
  const match = html.match(/(<article class="post doc">)([\s\S]*?)(<\/article>)/);
  if (!match) throw new Error(`Missing article: ${relative}`);
  fs.writeFileSync(path.join(root, 'DOCS', slug + '.md'), td.turndown(match[2].replace(/<pre\b[^>]*>[\s\S]*?<\/pre>/g, block => block.replace(/\n/g, '&#10;'))) .replace(/JWT_DOC_NEWLINE/g, '\n') + '\n');
  const template = html.replace(match[0], match[1] + '\n{{CONTENT}}\n    ' + match[3])
    .replace(/<nav class="docs-nav"[\s\S]*?<\/nav>/, '{{NAV}}');
  if (template.split('{{NAV}}').length !== 2 || template.includes('docs-nav')) throw new Error(`Could not replace the sidebar: ${relative}`);
  fs.writeFileSync(path.join(__dirname, 'templates', slug + '.html'), template);
  const title = html.match(/<h1 id="post-title">([\s\S]*?)<\/h1>/);
  if (!title) throw new Error(`Missing page title: ${relative}`);
  const group = groupFor(html, slug);
  if (!group) throw new Error(`No sidebar group for ${slug}`);
  manifest.push({ slug, title: title[1].trim(), group });
}
// Review the order and groups by hand afterwards: they drive the pager and the sidebar.
fs.writeFileSync(path.join(__dirname, 'pages.json'), JSON.stringify(manifest, null, 2) + '\n');
console.log(`Imported ${pages.length} documentation pages`);
