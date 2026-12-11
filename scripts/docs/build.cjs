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
const { renderBlog } = require('./blog.cjs');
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
for (const slug of pages) {
  const template = fs.readFileSync(path.join(__dirname, 'templates', slug + '.html'), 'utf8');
  if (template.split('{{CONTENT}}').length !== 2) throw new Error(`Invalid template: ${slug}`);
  const content = fs.readFileSync(path.join(root, 'DOCS', slug + '.md'), 'utf8');
  const html = template.replace('{{CONTENT}}', () => md.render(content));
  writePage(`docs/${slug === 'overview' ? '' : slug + '/'}index.html`, html);
}
const blog = renderBlog(md);
for (const file of blog) writePage(file.relative, file.html);
console.log(`${pages.length} documentation pages and ${blog.length} blog pages ${check ? 'checked' : 'built'}; ${stale} stale`);
if (stale) process.exitCode = 1;
