// One-time import of the public blog snapshot. Never run during routine builds.
const fs = require('node:fs');
const path = require('node:path');
const domino = require('@mixmark-io/domino');
const Turndown = require('turndown');
const source = process.argv[2];
if (!source) throw new Error('Usage: node scripts/docs/import-blog.cjs BLOG_SNAPSHOT_DIRECTORY');
const root = path.resolve(__dirname, '../..');
const output = path.join(root, 'DOCS/blog');
fs.mkdirSync(output, { recursive: true });
const td = new Turndown({ headingStyle: 'atx', codeBlockStyle: 'fenced' });
td.addRule('presentation', {
  filter: node => ['DIV', 'TABLE', 'PRE'].includes(node.nodeName) || node.hasAttribute('class') || /^H[1-6]$/.test(node.nodeName) && node.id,
  replacement: (_, node) => '\n\n' + node.outerHTML.replace(/<pre\b[^>]*>[\s\S]*?<\/pre>/g, block => block.replace(/\n/g, '&#10;')) + '\n\n'
});
td.addRule('sections', {
  filter: 'section', replacement: content => '\n\n<section>\n\n' + content.trim() + '\n\n</section>\n\n'
});
const indexHTML = fs.readFileSync(path.join(source, 'index.html'), 'utf8');
const index = domino.createWindow(indexHTML).document;
const cards = Array.from(index.querySelectorAll('.post-card'));
for (const card of cards) {
  const slug = card.getAttribute('href').split('/').filter(Boolean).pop();
  const html = fs.readFileSync(path.join(source, slug + '.html'), 'utf8');
  const document = domino.createWindow(html).document;
  const article = document.querySelector('article.post');
  if (!article) throw new Error(`Missing article: ${slug}`);
  const meta = {
    title: document.querySelector('h1').textContent.trim(),
    date: document.querySelector('.post-byline time').getAttribute('datetime'),
    description: card.querySelector('h2 ~ p').textContent.trim(),
    category: card.querySelector('.eyebrow').textContent.trim(),
    lead: document.querySelector('.lead').textContent.trim(),
    applies: document.querySelector('.applies')?.textContent.trim() || ''
  };
  const details = document.querySelector('.post-meta')?.outerHTML || '';
  const content = td.turndown((details + article.innerHTML).replace(/<pre\b[^>]*>[\s\S]*?<\/pre>/g, block => block.replace(/\n/g, '&#10;')));
  fs.writeFileSync(path.join(output, slug + '.md'), '---\n' + JSON.stringify(meta, null, 2) + '\n---\n\n' + content + '\n');
}
const templateDirectory = path.join(__dirname, 'templates');
// Use the site's existing shell, navigation, typography and theme assets.
const postMain = `<main id="main">
<section class="post-hero" aria-labelledby="post-title"><div class="wrap">
<p class="crumbs"><a href="/">JuanMa JWT Auth Pro</a> / <a href="/blog/">Guides</a></p>
<h1 id="post-title">{{TITLE}}</h1>
<p class="post-byline"><time datetime="{{DATE}}">{{DATE_LABEL}}</time>{{APPLIES}}</p>
<p class="lead">{{LEAD}}</p>{{COVER}}
</div></section>
<div class="wrap post-wrap">{{TOC}}<article class="post">{{CONTENT}}</article></div>
</main>`;
let template = indexHTML.replace(/<main\b[^>]*>[\s\S]*?<\/main>/, postMain)
  .replace(/<title>[\s\S]*?<\/title>/, '<title>{{TITLE}} | JuanMa JWT Auth Pro</title>')
  .replace(/(<meta (?:name="description"|property="og:description") content=")[^"]*/, '$1{{DESCRIPTION}}')
  .replace(/(<meta property="og:description" content=")[^"]*/, '$1{{DESCRIPTION}}')
  .replace(/(<meta property="og:title" content=")[^"]*/, '$1{{TITLE}}')
  .replace(/(<meta property="og:url" content=")[^"]*/, '$1{{URL}}')
  .replace(/(<link rel="canonical" href=")[^"]*/, '$1{{URL}}')
  .replace(/(<meta property="og:image" content=")[^"]*/, '$1{{IMAGE}}')
  .replace('property="og:type" content="website"', 'property="og:type" content="article"');
fs.writeFileSync(path.join(templateDirectory, 'blog.html'), template);
fs.writeFileSync(path.join(templateDirectory, 'blog-index.html'), indexHTML.replace(/(<ul class="post-list">)[\s\S]*?(<\/ul>)/, '$1\n{{POSTS}}\n$2'));
console.log(`Imported ${cards.length} blog articles`);
