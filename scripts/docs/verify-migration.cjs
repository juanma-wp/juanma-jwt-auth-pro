// Compare the generated site with its reviewed pre-migration Git commit.
const fs = require('node:fs');
const cp = require('node:child_process');
const path = require('node:path');
const assert = require('node:assert/strict');
const domino = require('@mixmark-io/domino');
const site = process.argv[2];
const revision = process.argv[3];
if (!site || !revision) throw new Error('Usage: node scripts/docs/verify-migration.cjs SITE_DIRECTORY BASE_COMMIT');
const doc = html => domino.createWindow(html).document;
const normalized = text => text.replace(/\s+/g, '');
for (const { slug } of require('./pages.json')) {
  const file = `docs/${slug === 'overview' ? '' : slug + '/'}index.html`;
  const before = doc(cp.execFileSync('git', ['-C', site, 'show', `${revision}:${file}`], { encoding: 'utf8' }));
  const after = doc(fs.readFileSync(path.join(site, file), 'utf8'));
  assert.equal(normalized(after.querySelector('article').textContent), normalized(before.querySelector('article').textContent), `${slug}: prose`);
  for (const [selector, attribute] of [['[id]', 'id'], ['a[href]', 'href'], ['[data-copy]', 'data-copy']]) {
    const values = d => Array.from(d.querySelectorAll(selector), n => n.getAttribute(attribute)).sort();
    assert.deepEqual(values(after), values(before), `${slug}: ${attribute}`);
  }
  const code = d => Array.from(d.querySelectorAll('pre'), n => n.textContent);
  assert.deepEqual(code(after), code(before), `${slug}: exact code samples`);
  console.log(`PASS ${slug}: prose, anchors, links, copy buttons and exact code samples`);
}
