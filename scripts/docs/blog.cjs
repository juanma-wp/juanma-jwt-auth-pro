const fs = require('node:fs');
const path = require('node:path');
const domino = require('@mixmark-io/domino');
const MarkdownIt = require('markdown-it');
const escape = new MarkdownIt().utils.escapeHtml;
const root = path.resolve(__dirname, '../..');
const base = require('./spacefast.json').url.replace(/\/$/, '');

// JSON front matter is deliberately strict: no implicit dates or executable tags.
function parsePost(source, slug) {
  if (!/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(slug)) throw new Error(`Invalid blog slug: ${slug}`);
  const match = source.match(/^---\r?\n([\s\S]*?)\r?\n---\r?\n([\s\S]*)$/);
  if (!match) throw new Error(`Missing JSON front matter: ${slug}`);
  const meta = JSON.parse(match[1]);
  for (const key of ['title', 'date', 'description']) {
    if (typeof meta[key] !== 'string' || !meta[key].trim()) throw new Error(`Missing ${key}: ${slug}`);
  }
  if (!/^\d{4}-\d{2}-\d{2}$/.test(meta.date) || !Number.isFinite(Date.parse(meta.date)) ||
      new Date(meta.date).toISOString().slice(0, 10) !== meta.date) throw new Error(`Invalid date: ${slug}`);
  for (const key of ['cover', 'coverAlt', 'category', 'lead', 'applies']) {
    if (meta[key] !== undefined && typeof meta[key] !== 'string') throw new Error(`Invalid ${key}: ${slug}`);
  }
  if (meta.cover && !/^\/assets\/[a-zA-Z0-9/_-]+\.(?:png|jpe?g|webp|svg)$/.test(meta.cover)) {
    throw new Error(`Cover must be an existing /assets/ image: ${slug}`);
  }
  if (!match[2].trim()) throw new Error(`Empty article: ${slug}`);
  return { ...meta, slug, content: match[2] };
}

function readPosts(directory = path.join(root, 'DOCS/blog')) {
  return fs.readdirSync(directory).filter(name => name.endsWith('.md')).map(name =>
    parsePost(fs.readFileSync(path.join(directory, name), 'utf8'), name.slice(0, -3))
  ).sort((a, b) => b.date.localeCompare(a.date) || a.slug.localeCompare(b.slug));
}

function fill(template, values) {
  return template.replace(/\{\{([A-Z_]+)\}\}/g, (_, key) => {
    if (!(key in values)) throw new Error(`Unknown blog template field: ${key}`);
    return values[key];
  });
}

function articleBody(content, md) {
  const document = domino.createWindow('<article>' + md.render(content) + '</article>').document;
  const article = document.querySelector('article');
  const used = new Set();
  for (const node of article.querySelectorAll('[id]')) {
    if (used.has(node.id) || ['main', 'post-title', 'site-nav'].includes(node.id)) throw new Error(`Duplicate article ID: ${node.id}`);
    used.add(node.id);
  }
  const links = [];
  for (const heading of article.querySelectorAll('h2, h3')) {
    if (!heading.id) {
      // Imported Markdown keeps original fragment links on the preceding anchor.
      const previous = heading.previousElementSibling;
      if (previous?.tagName === 'A' && previous.id) {
        heading.id = previous.id;
        previous.remove();
      } else {
        const stem = heading.textContent.toLowerCase().normalize('NFKD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'section';
        let id = stem;
        for (let i = 2; used.has(id) || ['main', 'post-title', 'site-nav'].includes(id); i++) id = `${stem}-${i}`;
        heading.id = id;
        used.add(id);
      }
    }
    if (heading.tagName === 'H2') links.push(`<li><a href="#${escape(heading.id)}">${escape(heading.textContent)}</a></li>`);
  }
  return { content: article.innerHTML, toc: links.length ? `<nav class="toc" aria-label="On this page"><p>On this page</p><ol>${links.join('')}</ol></nav>` : '' };
}

function renderBlog(md, posts = readPosts()) {
  const template = fs.readFileSync(path.join(__dirname, 'templates/blog.html'), 'utf8');
  const index = fs.readFileSync(path.join(__dirname, 'templates/blog-index.html'), 'utf8');
  const dateLabel = date => new Intl.DateTimeFormat('en-GB', { dateStyle: 'long', timeZone: 'UTC' }).format(new Date(date));
  const files = posts.map(post => {
    const body = articleBody(post.content, md);
    const url = `${base}/blog/${post.slug}/`;
    const cover = post.cover ? `<img src="${escape(post.cover)}" alt="${escape(post.coverAlt || '')}" style="max-width:100%;height:auto" fetchpriority="high">` : '';
    return { relative: `blog/${post.slug}/index.html`, html: fill(template, {
      TITLE: escape(post.title), DESCRIPTION: escape(post.description), URL: escape(url),
      IMAGE: escape(base + (post.cover || '/assets/og.png')), DATE: escape(post.date), DATE_LABEL: escape(dateLabel(post.date)),
      LEAD: escape(post.lead || post.description), APPLIES: post.applies ? `<span class="sep" aria-hidden="true">·</span><span class="applies" style="white-space:normal">${escape(post.applies)}</span>` : '',
      COVER: cover, CONTENT: body.content, TOC: body.toc
    }) };
  });
  const cards = posts.map(post => `<li><a class="post-card" href="/blog/${post.slug}/"><p class="eyebrow">${escape(post.category || 'Guide')}</p><h2>${escape(post.title)}</h2><time class="card-date" datetime="${escape(post.date)}">${escape(dateLabel(post.date))}</time><p>${escape(post.description)}</p><span class="more">Read the guide →</span></a></li>`).join('\n');
  files.push({ relative: 'blog/index.html', html: fill(index, { POSTS: cards }) });
  return files;
}

module.exports = { parsePost, readPosts, articleBody, renderBlog };
