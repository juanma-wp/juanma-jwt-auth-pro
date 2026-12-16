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
  // Related links are declared here so the Markdown stays free of navigation markup.
  if (meta.links !== undefined) {
    if (!Array.isArray(meta.links) || meta.links.length < 1 || meta.links.length > 2) throw new Error(`links must hold one or two entries: ${slug}`);
    for (const link of meta.links) {
      if (!link || typeof link !== 'object' || Array.isArray(link)) throw new Error(`Invalid link: ${slug}`);
      if (typeof link.label !== 'string' || !link.label.trim()) throw new Error(`Missing link label: ${slug}`);
      if (!/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(link.slug || '')) throw new Error(`Invalid link slug: ${slug}`);
      if (link.slug === slug) throw new Error(`An article cannot link to itself: ${slug}`);
      if (link.text !== undefined && (typeof link.text !== 'string' || !link.text.trim())) throw new Error(`Invalid link text: ${slug}`);
      for (const key of Object.keys(link)) if (!['label', 'slug', 'text'].includes(key)) throw new Error(`Unknown link field "${key}": ${slug}`);
    }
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

// Rendered from the front matter so the links match real articles and their titles.
function relatedLinks(post, titles) {
  if (!post.links) return '';
  const anchors = post.links.map((link, position) => {
    if (!titles.has(link.slug)) throw new Error(`Link to a missing article "${link.slug}": ${post.slug}`);
    const attributes = position === post.links.length - 1 && post.links.length > 1 ? ' class="r"' : '';
    return `<a${attributes} href="/blog/${link.slug}/"><small>${escape(link.label)}</small>${escape(link.text || titles.get(link.slug))}</a>`;
  });
  return `<div class="next-prev">${anchors.join('')}</div>\n`;
}

function renderBlog(md, posts = readPosts()) {
  const template = fs.readFileSync(path.join(__dirname, 'templates/blog.html'), 'utf8');
  const index = fs.readFileSync(path.join(__dirname, 'templates/blog-index.html'), 'utf8');
  const dateLabel = date => new Intl.DateTimeFormat('en-GB', { dateStyle: 'long', timeZone: 'UTC' }).format(new Date(date));
  const titles = new Map(posts.map(post => [post.slug, post.title]));
  const files = posts.map(post => {
    if (post.content.includes('next-prev')) throw new Error(`Remove the hand-written pager from DOCS/blog/${post.slug}.md; declare "links" in the front matter`);
    const body = articleBody(post.content, md);
    const url = `${base}/blog/${post.slug}/`;
    const cover = post.cover ? `<img src="${escape(post.cover)}" alt="${escape(post.coverAlt || '')}" style="max-width:100%;height:auto" fetchpriority="high">` : '';
    return { relative: `blog/${post.slug}/index.html`, post, html: fill(template, {
      TITLE: escape(post.title), DESCRIPTION: escape(post.description), URL: escape(url),
      IMAGE: escape(base + (post.cover || '/assets/og.png')), DATE: escape(post.date), DATE_LABEL: escape(dateLabel(post.date)),
      LEAD: escape(post.lead || post.description), APPLIES: post.applies ? `<span class="sep" aria-hidden="true">·</span><span class="applies" style="white-space:normal">${escape(post.applies)}</span>` : '',
      COVER: cover, CONTENT: body.content + relatedLinks(post, titles), TOC: body.toc
    }) };
  });
  const category = post => post.category || 'Guide';
  const cards = posts.map(post => `<li data-category="${escape(category(post))}" data-search="${escape([post.title, post.description, category(post)].join(' '))}"><a class="post-card" href="/blog/${post.slug}/"><p class="eyebrow">${escape(category(post))}</p><h2>${escape(post.title)}</h2><time class="card-date" datetime="${escape(post.date)}">${escape(dateLabel(post.date))}</time><p>${escape(post.description)}</p><span class="more">Read the guide →</span></a></li>`).join('\n');
  // Topic chips come from the articles themselves, newest category first.
  const chips = [...new Set(posts.map(category))].sort((a, b) => a.localeCompare(b))
    .map(name => `      <button type="button" class="chip" data-category="${escape(name)}" aria-pressed="false">${escape(name)}</button>`).join('\n');
  files.push({ relative: 'blog/index.html', html: fill(index, { POSTS: cards, CATEGORIES: chips }) });
  return files;
}

// Article figures live next to the Markdown, under assets/blog/<slug>/, and ship with the page.
function blogAssetPaths(directory = path.join(root, 'assets/blog')) {
  if (!fs.existsSync(directory)) return [];
  const images = [];
  const walk = current => {
    for (const entry of fs.readdirSync(current, { withFileTypes: true })) {
      const full = path.join(current, entry.name);
      const relative = path.relative(root, full).split(path.sep).join('/');
      if (entry.isSymbolicLink()) throw new Error(`Symlink in blog assets: ${relative}`);
      if (entry.isDirectory()) walk(full);
      else if (entry.isFile()) {
        if (!/\.(?:png|jpe?g|webp|svg)$/.test(entry.name)) throw new Error(`Blog assets must be images: ${relative}`);
        images.push(relative);
      }
    }
  };
  walk(directory);
  return images.sort();
}

module.exports = { parsePost, readPosts, articleBody, relatedLinks, renderBlog, blogAssetPaths };
