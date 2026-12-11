// Compare a generated blog with the public HTML snapshot used for migration.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const domino = require('@mixmark-io/domino');
const { readPosts } = require('./blog.cjs');
const [source, generated] = process.argv.slice(2);
if (!source || !generated) throw new Error('Usage: node scripts/docs/verify-blog-migration.cjs BLOG_SNAPSHOT GENERATED_SITE');
const document = file => domino.createWindow(fs.readFileSync(file, 'utf8')).document;
const normalized = text => text.replace(/\s+/g, '');
for (const post of readPosts()) {
  const before = document(path.join(source, post.slug + '.html'));
  const after = document(path.join(generated, 'blog', post.slug, 'index.html'));
  const article = after.querySelector('article');
  article.querySelector('.post-meta')?.remove();
  assert.equal(normalized(article.textContent), normalized(before.querySelector('article').textContent), `${post.slug}: article text`);
  for (const selector of ['pre', 'h2', 'h3']) {
    assert.deepEqual(Array.from(article.querySelectorAll(selector), el => el.textContent), Array.from(before.querySelectorAll('article ' + selector), el => el.textContent), `${post.slug}: ${selector}`);
  }
  for (const element of before.querySelectorAll('article [id]')) assert.ok(after.getElementById(element.id), `${post.slug}: missing #${element.id}`);
  const hrefs = doc => Array.from(doc.querySelectorAll('article a[href]'), a => a.getAttribute('href')).sort();
  assert.deepEqual(hrefs(after), hrefs(before), `${post.slug}: article links`);
}
console.log(`Verified text, code, headings, IDs and links of ${readPosts().length} migrated articles`);
