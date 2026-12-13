const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const { execFileSync } = require('node:child_process');
const { buildLlms, plain, validate } = require('./llms.cjs');
const { readPosts } = require('./blog.cjs');
const root = path.resolve(__dirname, '../..');
const pages = require('./pages.json');
const manifest = require('./llms.json');
const base = require('./spacefast.json').url.replace(/\/$/, '');
const temporary = t => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'jwt-llms-test-'));
  t.after(() => fs.rmSync(dir, { recursive: true, force: true }));
  return dir;
};
const built = t => {
  const dir = temporary(t);
  execFileSync(process.execPath, [path.join(__dirname, 'build.cjs'), dir], { encoding: 'utf8' });
  return name => fs.readFileSync(path.join(dir, name), 'utf8');
};
const docsUrl = slug => `${base}/docs/${slug === 'overview' ? '' : slug + '/'}`;

test('llms.txt and the sitemap list every published page and guide', t => {
  const read = built(t);
  const index = read('llms.txt');
  const sitemap = read('sitemap.xml');
  for (const page of pages) {
    assert.ok(index.includes(`](${docsUrl(page.slug)})`), `llms.txt is missing ${page.slug}`);
    assert.ok(sitemap.includes(`<loc>${docsUrl(page.slug)}</loc>`), `the sitemap is missing ${page.slug}`);
  }
  for (const post of readPosts()) {
    assert.ok(index.includes(`](${base}/blog/${post.slug}/)`), `llms.txt is missing the guide ${post.slug}`);
    assert.ok(sitemap.includes(`<loc>${base}/blog/${post.slug}/</loc>`), `the sitemap is missing the guide ${post.slug}`);
  }
  assert.ok(sitemap.includes(`<loc>${base}/</loc>`), 'the sitemap keeps the home page');
  assert.ok(!sitemap.includes('<lastmod>'), 'publication dates are not modification dates');
  const locations = sitemap.match(/<loc>[^<]+<\/loc>/g);
  assert.equal(new Set(locations).size, locations.length, 'duplicate sitemap entries');
  assert.equal(locations.length, pages.length + readPosts().length + 2);
});

test('a page without a summary, or a summary without a page, fails the build', () => {
  const posts = readPosts();
  const extra = [...pages, { slug: 'unlisted-page', title: 'Unlisted' }];
  assert.throws(() => validate(posts, extra), /appears in 0 llms.json sections/);
  const described = { ...manifest, pages: { ...manifest.pages, 'absent-page': 'nothing here' } };
  assert.throws(() => validate(posts, pages, described), /describes a page that does not exist/);
  const twice = {
    ...manifest,
    sections: manifest.sections.map(section => section.pages ? { ...section, pages: [...section.pages, 'endpoints'] } : section)
  };
  assert.throws(() => validate(posts, pages, twice), /appears in \d+ llms.json sections/);
  assert.throws(() => validate([]), /No guides to index/);
});

test('llms-full.txt carries the documentation with absolute links and leaves the guides out', t => {
  const read = built(t);
  const full = read('llms-full.txt');
  for (const page of pages) {
    assert.ok(full.includes(`Source: ${docsUrl(page.slug)}`), `llms-full.txt is missing ${page.slug}`);
    assert.ok(full.includes(`# ${page.title}`), `llms-full.txt is missing the title of ${page.slug}`);
  }
  assert.equal(full.match(/\]\((?!https?:|mailto:)/g), null, 'llms-full.txt keeps a link that only resolves on the website');
  assert.ok(!full.includes('<section>') && !/<a id="[^"]+"><\/a>/.test(full), 'layout-only markup reached llms-full.txt');
  for (const post of readPosts()) {
    assert.ok(full.includes(`](${base}/blog/${post.slug}/)`), `llms-full.txt does not point at the guide ${post.slug}`);
    const body = fs.readFileSync(path.join(root, 'DOCS/blog', post.slug + '.md'), 'utf8');
    const paragraph = body.split('\n').find(line => line.length > 120 && !line.startsWith('#') && !line.includes(']('));
    if (paragraph) assert.ok(!full.includes(paragraph.trim()), `the body of the guide ${post.slug} is inside llms-full.txt`);
  }
});

test('the published OpenAPI document is the plugin one with a server the client must set', t => {
  const read = built(t);
  const published = read('openapi.yaml');
  const shipped = fs.readFileSync(path.join(root, 'plugin/juanma-jwt-auth-pro/openapi.yml'), 'utf8');
  assert.ok(shipped.includes('  - url: /wp-json/jwt/v1\n'), 'the plugin keeps the relative URL its endpoint rewrites');
  assert.ok(!/^\s*- url:\s*['"]?\//m.test(published), 'a relative server would resolve against the documentation domain');
  assert.ok(published.includes("  - url: '{site}/wp-json/jwt/v1'") && published.includes('default: https://example.invalid'));
  const withoutServers = text => text.replace(/^servers:\n(?:  .*\n|    .*\n)*/m, '');
  assert.equal(withoutServers(published), withoutServers(shipped), 'only the server differs from the shipped document');
});

test('every documentation page has a Markdown twin, linked from its HTML, with the plugin version', t => {
  const read = built(t);
  const { pluginVersion, markdownPath } = require('./llms.cjs');
  const version = pluginVersion();
  for (const page of pages) {
    const markdown = read(markdownPath(page.slug));
    assert.ok(markdown.startsWith(`# ${page.title}\n`), `${page.slug}.md has no title`);
    assert.ok(markdown.includes(`Plugin version: ${version}.`), `${page.slug}.md has no version`);
    assert.ok(!markdown.includes('<section>') && !markdown.includes('jwt-example'), `${page.slug}.md keeps layout markup`);
    const html = read(markdownPath(page.slug).replace(/index\.md$/, 'index.html'));
    const href = `/${markdownPath(page.slug)}`;
    assert.ok(html.includes(`<link rel="alternate" type="text/markdown" href="${href}">`), `${page.slug} has no alternate link`);
    const domino = require('@mixmark-io/domino');
    const document = domino.createDocument(html);
    assert.equal(document.querySelector('.docs-hero .lead + .doc-version').textContent, `Plugin version ${version}`, `${page.slug} does not state its version under the lead`);
    assert.equal(document.querySelectorAll('.doc-version').length, 1, `${page.slug} states its version once`);
    const data = JSON.parse(document.querySelector('script[type="application/ld+json"]').textContent);
    assert.equal(data.about.softwareVersion, version, `${page.slug} has no version in its structured data`);
    assert.ok(document.querySelector('.doc').firstElementChild.classList.contains('page-actions'), `${page.slug}: the Markdown actions open the content`);
  }
});

test('the publisher uploads the machine-readable files but not the sitemap', () => {
  const source = fs.readFileSync(path.join(__dirname, 'sync-spacefast.cjs'), 'utf8');
  const list = source.slice(source.indexOf('const machine'), source.indexOf('return [...documentation'));
  for (const name of ['llms.txt', 'llms-full.txt', 'openapi.yaml', 'index.md']) assert.ok(list.includes(name), `${name} is not uploaded`);
  assert.ok(!list.includes("'sitemap.xml'"), 'the live sitemap is maintained elsewhere');
});

test('a linked route in a table keeps its method and becomes a Markdown link to code', () => {
  const { htmlBlock } = require('./llms.cjs');
  const html = '<table><thead><tr><th>Route</th></tr></thead><tbody><tr><td><span class="verb post">POST</span><code class="path"><a href="#token">/token</a></code></td></tr></tbody></table>';
  assert.ok(htmlBlock(html, 'fixture', `${base}/docs/endpoints/`).includes(`| POST [\`/token\`](${base}/docs/endpoints/#token) |`));
});

test('titled examples become a title and a plain fence, and a broken link fails the build', () => {
  const source = '<section>\n\n<a id="x"></a>\n\n## Heading\n\nSee [errors](/docs/errors/).\n\n````jwt-example {"id":"a","title":"Terminal"}\ncurl -s "$SITE/wp-json/jwt/v1/token"\n````\n\n</section>\n';
  const result = plain(source, 'fixture');
  assert.equal(result, `## Heading\n\nSee [errors](${base}/docs/errors/).\n\n**Terminal**\n\n\`\`\`\`\ncurl -s "$SITE/wp-json/jwt/v1/token"\n\`\`\`\`\n`);
  assert.throws(() => plain('[a](relative.md)\n', 'fixture'), /neither absolute nor a site path/);
  assert.throws(() => plain('```\nunclosed\n', 'fixture'), /Unclosed code fence/);
  assert.ok(plain('```\n[a](relative.md)\n```\n', 'fixture').includes('relative.md'), 'links inside code blocks stay as written');
});

test('the build produces the index files, OpenAPI, the sitemap and one Markdown file per page', () => {
  const { markdownPath } = require('./llms.cjs');
  assert.deepEqual(buildLlms().map(file => file.relative),
    ['llms.txt', 'llms-full.txt', 'openapi.yaml', 'sitemap.xml', ...pages.map(page => markdownPath(page.slug))]);
});
