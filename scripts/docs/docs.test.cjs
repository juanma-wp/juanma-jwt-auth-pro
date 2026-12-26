const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const { execFileSync, spawnSync } = require('node:child_process');
const { filesFrom, validateConnection, remoteCredentials, updateCheckout } = require('./sync-spacefast.cjs');
const root = path.resolve(__dirname, '../..');
const pages = require('./pages.json');
const temporary = t => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'jwt-docs-test-'));
  t.after(() => fs.rmSync(dir, { recursive: true, force: true }));
  return dir;
};
const build = dir => execFileSync(process.execPath, [path.join(__dirname, 'build.cjs'), dir], { encoding: 'utf8' });
const git = (args, cwd) => execFileSync('git', args, { cwd, encoding: 'utf8', stdio: 'pipe' });
const commit = dir => git(['-c', 'user.name=Test', '-c', 'user.email=test@example.test', 'commit', '-m', 'Fixture'], dir);

test('DOCS contains only the published Markdown and its index', () => {
  assert.deepEqual(fs.readdirSync(path.join(root, 'DOCS')).sort(), [...pages.map(page => page.slug + '.md'), 'README.md', 'blog'].sort());
});
test('build is deterministic and check detects a stale or missing page', t => {
  const dir = temporary(t);
  build(dir);
  const files = filesFrom(dir);
  assert.ok(files.some(file => file.relative === 'assets/docs/wordpress-studio-open-in-browser.png'), 'the Open in browser screenshot ships with the documentation');
  build(dir);
  assert.deepEqual(filesFrom(dir), files);
  const check = () => spawnSync(process.execPath, [path.join(__dirname, 'build.cjs'), dir, '--check']);
  assert.equal(check().status, 0);
  fs.appendFileSync(path.join(dir, files[0].relative), 'stale');
  assert.equal(check().status, 1);
  fs.unlinkSync(path.join(dir, files[0].relative));
  assert.equal(check().status, 1);
  assert.throws(() => filesFrom(dir), /ENOENT/);
});
test('every generated copy button points at a unique code block', t => {
  const domino = require('@mixmark-io/domino');
  const dir = temporary(t);
  build(dir);
  for (const file of filesFrom(dir)) {
    const document = domino.createWindow(file.contents.toString()).document;
    const ids = Array.from(document.querySelectorAll('[id]'), n => n.id);
    assert.equal(new Set(ids).size, ids.length, file.relative);
    for (const button of document.querySelectorAll('[data-copy]')) {
      assert.equal(document.getElementById(button.getAttribute('data-copy'))?.tagName, 'PRE');
    }
  }
});
test('synchronization refuses changes to production routing or build settings', () => {
  const good = { connectionType: 'hosted', productionBranch: 'main', autoDeployProduction: true,
    buildSettings: { rootDirectory: '.', outputDirectory: '.', buildCommand: null, installCommand: null } };
  validateConnection(good);
  for (const change of [{ connectionType: 'connected' }, { productionBranch: 'develop' }, { autoDeployProduction: false }, { buildSettings: { outputDirectory: 'dist' } }]) {
    assert.throws(() => validateConnection({ ...good, ...change }), /settings changed/);
  }
});
test('Git credential never remains in the remote URL and unexpected hosts are refused', () => {
  const remote = remoteCredentials('https://t:test-password@git.spacefast.com/example.git');
  assert.equal(remote.url, 'https://git.spacefast.com/example.git');
  assert.equal(remote.password, 'test-password');
  for (const url of ['http://t:fake@git.spacefast.com/a', 'https://t:fake@example.test/a', 'https://git.spacefast.com/a']) {
    assert.throws(() => remoteCredentials(url), /Unexpected/);
  }
});
test('sync changes only generated docs, preserves other source and is idempotent', t => {
  const dir = temporary(t);
  git(['init', '-b', 'main'], dir);
  fs.writeFileSync(path.join(dir, 'index.html'), 'existing home');
  fs.mkdirSync(path.join(dir, 'blog'));
  fs.writeFileSync(path.join(dir, 'blog/index.html'), 'existing blog');
  git(['add', '.'], dir); commit(dir);
  const files = [{ relative: 'docs/index.html', contents: Buffer.from('new docs') }];
  assert.equal(updateCheckout(dir, files, git, 'a'.repeat(40)), true);
  assert.equal(fs.readFileSync(path.join(dir, 'index.html'), 'utf8'), 'existing home');
  assert.equal(fs.readFileSync(path.join(dir, 'blog/index.html'), 'utf8'), 'existing blog');
  assert.equal(git(['diff', '--name-only', 'HEAD~1', 'HEAD'], dir).trim(), 'docs/index.html');
  assert.equal(updateCheckout(dir, files, git, 'b'.repeat(40)), false);
});
test('sync refuses symlinks, including dangling links', t => {
  const dir = temporary(t);
  fs.symlinkSync(path.join(dir, 'missing'), path.join(dir, 'docs'));
  assert.throws(() => updateCheckout(dir, [{ relative: 'docs/index.html', contents: Buffer.from('x') }], git, 'a'.repeat(40)), /Symlink/);
});
test('missing token and non-main invocations fail before contacting Spacefast', t => {
  const dir = temporary(t);
  build(dir);
  const run = env => spawnSync(process.execPath, [path.join(__dirname, 'sync-spacefast.cjs'), dir], {
    env: { ...process.env, SPACEFAST_TOKEN: '', ...env }, encoding: 'utf8'
  });
  assert.match(run({}).stderr, /Set the SPACEFAST_TOKEN/);
  const result = run({ SPACEFAST_TOKEN: 'test-only', GITHUB_SHA: 'a'.repeat(40), GITHUB_REF: 'refs/heads/feature' });
  assert.equal(result.status, 1);
  assert.match(result.stderr, /only runs from main/);
});
test('a concurrent hosted source change rejects a normal push without losing that change', t => {
  const base = temporary(t);
  const remote = path.join(base, 'remote.git');
  git(['init', '--bare', '--initial-branch=main', remote], base);
  const first = path.join(base, 'first');
  git(['clone', remote, first], base);
  fs.writeFileSync(path.join(first, 'index.html'), 'home');
  git(['add', '.'], first); commit(first); git(['push', 'origin', 'main'], first);
  const second = path.join(base, 'second');
  git(['clone', remote, second], base);
  updateCheckout(first, [{ relative: 'docs/index.html', contents: Buffer.from('new docs') }], git, 'a'.repeat(40));
  fs.writeFileSync(path.join(second, 'index.html'), 'newer home');
  git(['add', '.'], second); commit(second); git(['push', 'origin', 'main'], second);
  assert.throws(() => git(['push', 'origin', 'HEAD:refs/heads/main'], first));
  assert.equal(git(['--git-dir', remote, 'show', 'main:index.html'], base), 'newer home');
});

test('new Markdown articles are discovered, sorted and rendered without a manifest edit', t => {
  const { readPosts, renderBlog } = require('./blog.cjs');
  const dir = temporary(t);
  const metadata = { title: 'A "quoted" <title>', date: '2026-12-11', description: 'Summary & details', cover: '/assets/cover.webp', coverAlt: 'A <cover>' };
  fs.writeFileSync(path.join(dir, 'new-guide.md'), `---\n${JSON.stringify(metadata)}\n---\n\n## Start\n\nExample\n\n## Start\n\nSecond section\n`);
  fs.writeFileSync(path.join(dir, 'older.md'), `---\n${JSON.stringify({ ...metadata, date: '2026-12-01' })}\n---\n\nOlder article\n`);
  const posts = readPosts(dir);
  assert.deepEqual(posts.map(post => post.slug), ['new-guide', 'older']);
  const files = renderBlog(new (require('markdown-it'))({ html: true }), posts);
  assert.deepEqual(files.map(file => file.relative), ['blog/new-guide/index.html', 'blog/older/index.html', 'blog/index.html']);
  const document = require('@mixmark-io/domino').createWindow(files[0].html).document;
  assert.equal(document.querySelector('h1').textContent, metadata.title);
  assert.equal(document.querySelector('meta[name="description"]').content, metadata.description);
  assert.equal(document.querySelector('meta[property="og:description"]').content, metadata.description);
  assert.equal(document.querySelector('link[rel="canonical"]').getAttribute('href'), 'https://jwt-auth-pro.juanma.codes/blog/new-guide/');
  assert.equal(document.querySelector('meta[property="og:image"]').content, 'https://jwt-auth-pro.juanma.codes/assets/cover.webp');
  assert.equal(document.querySelector('.post-hero img').getAttribute('alt'), metadata.coverAlt);
  assert.ok(document.getElementById('start'));
  assert.ok(document.getElementById('start-2'));
  assert.deepEqual(Array.from(document.querySelectorAll('.toc a'), a => a.getAttribute('href')), ['#start', '#start-2']);
  assert.ok(files[2].html.indexOf('/blog/new-guide/') < files[2].html.indexOf('/blog/older/'));
});

test('invalid article metadata and unsafe slugs or covers fail the build', () => {
  const { parsePost } = require('./blog.cjs');
  const good = { title: 'Guide', date: '2026-12-11', description: 'Summary' };
  const source = meta => `---\n${JSON.stringify(meta)}\n---\n\nBody`;
  for (const meta of [{ ...good, title: '' }, { ...good, description: undefined }, { ...good, date: '2026-02-30' }, { ...good, date: '2026-2-1' }, { ...good, cover: 'javascript:alert(1)' }, { ...good, cover: '/assets/../secret.png' }]) {
    assert.throws(() => parsePost(source(meta), 'guide'));
  }
  assert.throws(() => parsePost(source(good), '../guide'), /slug/);
  assert.throws(() => parsePost('No metadata', 'guide'), /front matter/);
  assert.throws(() => parsePost(source(good).replace('Body', ''), 'guide'), /Empty/);
});

test('blog pages and index are synchronized and missing articles fail validation', t => {
  const dir = temporary(t);
  build(dir);
  const files = filesFrom(dir);
  const blog = files.filter(file => file.relative.startsWith('blog/'));
  assert.equal(blog.length, require('./blog.cjs').readPosts().length + 1);
  assert.ok(blog.some(file => file.relative === 'blog/index.html'));
  fs.unlinkSync(path.join(dir, blog[1].relative));
  assert.throws(() => filesFrom(dir), /ENOENT/);
});

test('the email OTP guide is first on the index and its figures are published', t => {
  const dir = temporary(t);
  build(dir);
  const domino = require('@mixmark-io/domino');
  const index = domino.createWindow(fs.readFileSync(path.join(dir, 'blog/index.html'), 'utf8')).document;
  const cards = Array.from(index.querySelectorAll('.post-card'));
  assert.equal(cards[0].getAttribute('href'), '/blog/sign-in-with-email-otp-and-passkeys-jwt-auth-pro/');
  assert.equal(cards[0].querySelector('h2').textContent, 'Sign in with email codes and passkeys using JWT Auth Pro');
  assert.equal(cards[0].querySelector('p:not(.eyebrow)').textContent, 'Passwordless email one-time codes paired with passkeys in Fieldnote since 1.6.0: enable Email OTP, disable password login on /token, build the two-step React sign-in flow, nudge users to register a passkey, handle rate limits and errors, and wire production email delivery.');
  assert.equal(cards[0].querySelector('.eyebrow').textContent, 'Build a product');
  assert.ok(cards.some(card => card.getAttribute('href') === '/blog/sign-in-with-passkeys-jwt-auth-pro/'), 'the passkeys guide stays on the index');
  assert.ok(cards.some(card => card.getAttribute('href') === '/blog/build-my-account-connected-devices-with-jwt-auth-pro/'), 'Harbor stays on the index');
  assert.ok(index.querySelector('.chip[data-category="Build a product"]'), 'category filters stay');
  const article = fs.readFileSync(path.join(dir, 'blog/sign-in-with-email-otp-and-passkeys-jwt-auth-pro/index.html'), 'utf8');
  assert.ok(article.includes('Applies to JuanMa JWT Auth Pro 1.6.0'));
  const images = [
    'otp-request-form.png',
    'otp-verify-step.png',
    'otp-passkey-prompt.png',
    'otp-account-passkey-added.png'
  ];
  for (const name of images) {
    const relative = `assets/blog/sign-in-with-email-otp-and-passkeys-jwt-auth-pro/${name}`;
    assert.ok(article.includes(`/${relative}`), name);
    assert.ok(fs.readFileSync(path.join(dir, relative)).equals(fs.readFileSync(path.join(root, relative))), name);
    assert.ok(filesFrom(dir).some(file => file.relative === relative), `${name} is not published`);
  }
});

test('the passkeys guide stays on the index and its figures are published', t => {
  const dir = temporary(t);
  build(dir);
  const article = fs.readFileSync(path.join(dir, 'blog/sign-in-with-passkeys-jwt-auth-pro/index.html'), 'utf8');
  assert.ok(article.includes('when it was last used'));
  const images = [
    'signin-passkey-button.png',
    'account-passkeys.png',
    'pages-passkey-explanation.png',
    'session-after-reload.png'
  ];
  for (const name of images) {
    const relative = `assets/blog/sign-in-with-passkeys-jwt-auth-pro/${name}`;
    assert.ok(article.includes(`/${relative}`), name);
    assert.ok(fs.readFileSync(path.join(dir, relative)).equals(fs.readFileSync(path.join(root, relative))), name);
    assert.ok(filesFrom(dir).some(file => file.relative === relative), `${name} is not published`);
  }
  const guide = fs.readFileSync(path.join(dir, 'blog/build-a-course-platform-with-jwt-auth-pro/index.html'), 'utf8');
  assert.ok(guide.includes('README.md#alternative-docker-and-wp-env'));
  assert.ok(!guide.includes('#local-demo-accounts'));
  assert.ok(guide.includes('README.md#quick-start'));
});

test('every generated article table of contents resolves and duplicate IDs are rejected', t => {
  const { articleBody } = require('./blog.cjs');
  const md = new (require('markdown-it'))({ html: true });
  assert.throws(() => articleBody('<h2 id="same">One</h2>\n<h2 id="same">Two</h2>', md), /Duplicate/);
  const dir = temporary(t);
  build(dir);
  for (const file of filesFrom(dir).filter(file => file.relative.startsWith('blog/'))) {
    const document = require('@mixmark-io/domino').createWindow(file.contents.toString()).document;
    for (const a of document.querySelectorAll('.toc a')) {
      assert.ok(document.getElementById(a.getAttribute('href').slice(1)), `${file.relative}: ${a.outerHTML}`);
    }
  }
});

test('the documentation pager follows pages.json and no Markdown carries one', t => {
  const domino = require('@mixmark-io/domino');
  const dir = temporary(t);
  build(dir);
  for (const page of pages) {
    assert.ok(!fs.readFileSync(path.join(root, 'DOCS', page.slug + '.md'), 'utf8').includes('next-prev'), page.slug);
  }
  const pager = slug => {
    const file = path.join(dir, `docs/${slug === 'overview' ? '' : slug + '/'}index.html`);
    const article = domino.createWindow(fs.readFileSync(file, 'utf8')).document.querySelector('article');
    const nav = article.querySelector('.next-prev');
    assert.equal(nav, article.lastElementChild, `${slug}: the pager closes the article`);
    return Array.from(nav.children, node => [node.tagName, node.getAttribute('href'), node.textContent]);
  };
  assert.deepEqual(pager('overview'), [['SPAN', null, ''], ['A', '/docs/try/', 'NextTry it in WordPress Studio']]);
  assert.deepEqual(pager('try'), [['A', '/docs/', 'PreviousOverview'], ['A', '/docs/quick-start/', 'NextQuick start']]);
  assert.deepEqual(pager('hooks'), [['A', '/docs/cors/', 'PreviousCORS'], ['SPAN', null, '']]);
  assert.deepEqual(pager('configuration'),
    [['A', '/docs/sessions/', 'PreviousSessions'], ['A', '/docs/cors/', 'NextCORS']]);
  for (const [index, page] of pages.entries()) {
    const links = pager(page.slug).filter(node => node[0] === 'A');
    for (const [, href] of links) assert.ok(fs.existsSync(path.join(dir, href.replace(/^\//, '') || 'docs/', 'index.html')), `${page.slug} -> ${href}`);
    assert.equal(links.length, [0, pages.length - 1].includes(index) ? 1 : 2, page.slug);
  }
});

test('article related links come from the front matter and are validated', t => {
  const { parsePost, relatedLinks, readPosts } = require('./blog.cjs');
  const good = { title: 'Guide', date: '2026-12-11', description: 'Summary' };
  const source = meta => `---\n${JSON.stringify(meta)}\n---\n\nBody`;
  for (const links of [[], [{}, {}, {}], [{ label: 'Read next' }], [{ label: '', slug: 'other' }],
    [{ label: 'Read next', slug: '../other' }], [{ label: 'Read next', slug: 'guide' }],
    [{ label: 'Read next', slug: 'other', title: 'Unknown field' }]]) {
    assert.throws(() => parsePost(source({ ...good, links }), 'guide'));
  }
  const post = parsePost(source({ ...good, links: [{ label: 'Read next', slug: 'other' }, { label: 'Overview', slug: 'third', text: 'Short title' }] }), 'guide');
  const titles = new Map([['other', 'The <other> article'], ['third', 'The third article']]);
  assert.equal(relatedLinks(post, titles),
    '<div class="next-prev"><a href="/blog/other/"><small>Read next</small>The &lt;other&gt; article</a>' +
    '<a class="r" href="/blog/third/"><small>Overview</small>Short title</a></div>\n');
  assert.throws(() => relatedLinks(post, new Map()), /missing article/);
  assert.equal(relatedLinks(parsePost(source(good), 'guide'), titles), '');
  for (const article of readPosts()) {
    assert.ok(!article.content.includes('next-prev'), article.slug);
    for (const link of article.links || []) assert.ok(readPosts().some(other => other.slug === link.slug), `${article.slug} -> ${link.slug}`);
  }
});

// Runs the published search script against a generated page in a DOM, with the
// generated index served by a stubbed fetch, so the shipped file is the one tested.
function searchPage(dir, relative, { query = '', index = true } = {}) {
  const vm = require('node:vm');
  const domino = require('@mixmark-io/domino');
  const url = `https://jwt-auth-pro.juanma.codes/${relative.replace(/index\.html$/, '')}`;
  const window = domino.createWindow(fs.readFileSync(path.join(dir, relative), 'utf8'), url);
  const data = fs.readFileSync(path.join(dir, 'assets/search-index.json'), 'utf8');
  const sandbox = {
    window, document: window.document, console, URLSearchParams, encodeURIComponent, Promise,
    location: { pathname: `/${relative.replace(/index\.html$/, '')}`, search: query ? `?q=${encodeURIComponent(query)}` : '' },
    history: { replaceState() {} },
    fetch: () => index ? Promise.resolve({ ok: true, json: () => Promise.resolve(JSON.parse(data)) })
      : Promise.resolve({ ok: false, status: 404 })
  };
  sandbox.globalThis = sandbox;
  vm.runInNewContext(fs.readFileSync(path.join(__dirname, 'assets/search.js'), 'utf8'), sandbox);
  const document = window.document;
  const type = (selector, value) => {
    const input = document.querySelector(selector);
    input.value = value;
    const event = document.createEvent('Event');
    event.initEvent('input', true, true);
    input.dispatchEvent(event);
  };
  return { document, type, settled: new Promise(resolve => setImmediate(() => setImmediate(resolve))) };
}

test('site search ranks documentation sections, filters by kind and survives a missing index', async t => {
  const dir = temporary(t);
  build(dir);
  const page = searchPage(dir, 'search/index.html', { query: 'cookie' });
  await page.settled;
  const hits = () => Array.from(page.document.querySelectorAll('#search-results li a'), a => a.getAttribute('href'));
  assert.match(page.document.getElementById('search-count').textContent, /results for “cookie”/);
  assert.ok(hits().length > 5);
  assert.ok(hits()[0].startsWith('/docs/cookies/'), hits()[0]);
  assert.ok(page.document.querySelector('#search-results mark'), 'matches are highlighted');
  page.document.querySelector('.chip[data-kind="Guide"]').click();
  assert.ok(hits().length);
  assert.ok(hits().every(href => href.startsWith('/blog/')), 'the Guides chip keeps only articles');
  page.type('#search-input', 'zzzqqq');
  assert.match(page.document.getElementById('search-count').textContent, /No results/);
  assert.equal(page.document.querySelectorAll('#search-results li').length, 0);

  const broken = searchPage(dir, 'search/index.html', { query: 'cookie', index: false });
  await broken.settled;
  assert.match(broken.document.getElementById('search-count').textContent, /could not be loaded/);
});

test('the guide list filters by words and by topic without leaving the page', async t => {
  const dir = temporary(t);
  build(dir);
  const page = searchPage(dir, 'blog/index.html');
  await page.settled;
  const cards = Array.from(page.document.querySelectorAll('[data-filter-list] > li'));
  const visible = () => cards.filter(card => !card.hidden);
  const count = () => page.document.querySelector('[data-filter-form] .search-count').textContent;
  assert.equal(visible().length, cards.length);
  assert.match(count(), new RegExp(`^${cards.length} guides$`));
  page.type('#guide-filter', 'studio');
  assert.ok(visible().length > 0 && visible().length < cards.length);
  assert.ok(visible().every(card => /studio/i.test(card.getAttribute('data-search'))));
  assert.match(count(), new RegExp(`of ${cards.length}$`));
  page.type('#guide-filter', '');
  const chip = page.document.querySelector('.chip[data-category="Local development"]');
  chip.click();
  assert.equal(chip.getAttribute('aria-pressed'), 'true');
  assert.ok(visible().length);
  assert.ok(visible().every(card => card.getAttribute('data-category') === 'Local development'));
  page.document.querySelector('.chip[data-category=""]').click();
  assert.equal(visible().length, cards.length);
});

test('every search entry points at a generated page and a real anchor', t => {
  const domino = require('@mixmark-io/domino');
  const dir = temporary(t);
  build(dir);
  const { entries } = JSON.parse(fs.readFileSync(path.join(dir, 'assets/search-index.json'), 'utf8'));
  assert.equal(new Set(entries.map(entry => entry.url)).size, entries.length, 'no duplicate sections');
  assert.ok(entries.some(entry => entry.kind === 'Docs') && entries.some(entry => entry.kind === 'Guide'));
  for (const entry of entries) {
    const [pathname, hash] = entry.url.split('#');
    const file = path.join(dir, pathname.replace(/^\//, ''), 'index.html');
    const document = domino.createWindow(fs.readFileSync(file, 'utf8')).document;
    if (hash) assert.ok(document.getElementById(hash), `${entry.url}: missing anchor`);
    assert.ok(entry.text.length > 0 || entry.heading, entry.url);
    assert.ok(!/Read the guide →|Skip to content/.test(entry.text), `${entry.url}: navigation text indexed`);
  }
});
test('the site navigation holds only destinations, Search among them', t => {
  const domino = require('@mixmark-io/domino');
  const dir = temporary(t);
  build(dir);
  for (const { relative, contents } of filesFrom(dir).filter(file => file.relative.endsWith('.html'))) {
    const document = domino.createWindow(contents.toString('utf8')).document;
    const links = [...document.querySelectorAll('.site-nav a')].filter(link => !link.href.includes('wordpress.org'));
    assert.deepEqual(links.map(link => link.getAttribute('href')), ['/docs/', '/blog/', '/search/'], `${relative}: unexpected site navigation`);
    const search = links[2];
    assert.ok(!search.classList.contains('btn') && search.querySelector('svg'), `${relative}: Search should be a text link with a search icon`);
    assert.equal(search.getAttribute('aria-current'), relative === 'search/index.html' ? 'page' : null, relative);
    const footer = [...document.querySelectorAll('footer a')].map(link => link.getAttribute('href'));
    assert.ok(footer.includes('/search/') && footer.includes('/#faq'), `${relative}: Search and FAQ belong in the footer`);
  }
});

// Runs the shipped page-actions.js against a generated page, with fetch and the clipboard stubbed.
function actionsPage(dir, slug, { clipboard = 'writeText', status = 200 } = {}) {
  const vm = require('node:vm');
  const domino = require('@mixmark-io/domino');
  const relative = `docs/${slug === 'overview' ? '' : slug + '/'}index.html`;
  const window = domino.createWindow(fs.readFileSync(path.join(dir, relative), 'utf8'), `https://jwt-auth-pro.juanma.codes/${relative}`);
  const markdown = fs.readFileSync(path.join(dir, relative.replace(/index\.html$/, 'index.md')), 'utf8');
  const calls = { fetched: [], copied: [] };
  const navigator = {};
  if (clipboard === 'writeText') navigator.clipboard = { writeText: text => { calls.copied.push(text); return Promise.resolve(); } };
  if (clipboard === 'write') {
    navigator.clipboard = { write: items => items[0].data['text/plain'].then(blob => blob.text()).then(text => { calls.copied.push(text); }) };
    window.ClipboardItem = function (data) { this.data = data; };
  }
  const sandbox = {
    window, document: window.document, navigator, Blob, Promise, setTimeout: () => 0, clearTimeout() {},
    fetch: url => { calls.fetched.push(url); return Promise.resolve({ ok: status === 200, status, text: () => Promise.resolve(markdown) }); }
  };
  window.fetch = sandbox.fetch;
  vm.runInNewContext(fs.readFileSync(path.join(dir, 'assets/page-actions.js'), 'utf8'), sandbox);
  const settled = () => new Promise(resolve => setImmediate(() => setImmediate(resolve)));
  return { document: window.document, markdown, calls, settled };
}

test('every documentation page offers View as Markdown and a Copy Markdown button that copies the same file', async t => {
  const dir = temporary(t);
  build(dir);
  const files = filesFrom(dir).map(file => file.relative);
  for (const name of ['assets/page-actions.js', 'assets/page-actions.css']) assert.ok(files.includes(name), `${name} is not uploaded`);
  const domino = require('@mixmark-io/domino');
  for (const page of pages) {
    const relative = `docs/${page.slug === 'overview' ? '' : page.slug + '/'}index.html`;
    const document = domino.createDocument(fs.readFileSync(path.join(dir, relative), 'utf8'));
    const href = `/${relative.replace(/index\.html$/, 'index.md')}`;
    const link = document.querySelector('.page-actions a');
    assert.equal(link.getAttribute('href'), href, page.slug);
    assert.equal(link.textContent, 'View as Markdown');
    const button = document.querySelector('.page-actions button');
    assert.equal(button.getAttribute('data-copy-markdown'), href, page.slug);
    assert.ok(button.hasAttribute('hidden'), `${page.slug}: the button is hidden until the script can make it work`);
    assert.ok(document.querySelector('link[href="/assets/page-actions.css"]') && document.querySelector('script[src="/assets/page-actions.js"]'), page.slug);
  }
  for (const clipboard of ['writeText', 'write']) {
    const page = actionsPage(dir, 'endpoints', { clipboard });
    const button = page.document.querySelector('[data-copy-markdown]');
    assert.equal(button.hidden, false);
    button.click();
    await page.settled();
    assert.deepEqual(page.calls.fetched, ['/docs/endpoints/index.md']);
    assert.deepEqual(page.calls.copied, [page.markdown], clipboard);
    assert.equal(button.textContent, 'Copied');
    assert.equal(page.document.querySelector('.page-actions-status').textContent, 'Copied');
  }
  const failed = actionsPage(dir, 'endpoints', { status: 404 });
  failed.document.querySelector('[data-copy-markdown]').click();
  await failed.settled();
  assert.deepEqual(failed.calls.copied, []);
  assert.equal(failed.document.querySelector('[data-copy-markdown]').textContent, 'Copy failed');
  const none = actionsPage(dir, 'endpoints', { clipboard: 'none' });
  assert.ok(none.document.querySelector('[data-copy-markdown]').hidden, 'without clipboard access the button stays hidden');
});

test('documentation templates leave the sidebar to the build', () => {
  const { assertTemplate } = require('./nav.cjs');
  for (const name of fs.readdirSync(path.join(__dirname, 'templates'))) {
    const template = fs.readFileSync(path.join(__dirname, 'templates', name), 'utf8');
    assert.ok(!template.includes('class="docs-nav"'), `${name} still has a hardcoded sidebar`);
  }
  for (const page of pages) {
    assertTemplate(fs.readFileSync(path.join(__dirname, 'templates', page.slug + '.html'), 'utf8'), page.slug);
  }
  assert.throws(() => assertTemplate('<nav class="docs-nav"></nav>\n{{NAV}}\n{{CONTENT}}', 'overview'), /hardcoded sidebar/);
});

test('a section without an anchor, a repeated id, or a split group fails the build', () => {
  const { sectionLinks, validatePages } = require('./nav.cjs');
  const md = new (require('markdown-it'))({ html: true });
  const render = source => sectionLinks(md.render(source), 'example');
  assert.throws(() => render('<section>\n\n## No anchor\n\nText\n\n</section>\n'), /no anchor/);
  assert.throws(() => render('<section>\n\n<a id="same"></a>\n\n## One\n\n</section>\n\n<section>\n\n<a id="same"></a>\n\n## Two\n\n</section>\n'), /Duplicate anchor "same"/);
  assert.deepEqual(render('<section>\n\n<a id="flow"></a>\n\n## The token flow\n\nBody\n\n</section>\n'), [{ id: 'flow', title: 'The token flow' }]);
  assert.deepEqual(sectionLinks('<section><h2 id="direct">Direct</h2><p>Body</p></section>', 'example'), [{ id: 'direct', title: 'Direct' }]);
  assert.throws(() => validatePages([{ slug: 'overview', title: 'Overview' }]), /Missing sidebar group/);
  assert.throws(() => validatePages([
    { slug: 'overview', title: 'Overview', group: 'Start' },
    { slug: 'try', title: 'Try', group: 'Next' },
    { slug: 'agents', title: 'Agents', group: 'Start' }
  ]), /split/);
  assert.throws(() => validatePages([{ slug: 'overview', title: 'Overview', group: 'Tutorials' }]), /reserved/);
});

// Resolves a documentation fragment without using the build helper, so skipping
// the build check still fails this test.
function docsTarget(href, pageUrl) {
  if (!href || /^(?:[a-z][a-z0-9+.-]*:|\/\/)/i.test(href)) return null;
  const hashAt = href.indexOf('#');
  if (hashAt === -1) return null;
  let hash = href.slice(hashAt + 1);
  if (!hash) return null;
  try { hash = decodeURIComponent(hash); } catch { /* keep the raw fragment */ }
  let target = href.slice(0, hashAt);
  const query = target.indexOf('?');
  if (query !== -1) target = target.slice(0, query);
  if (!target) target = pageUrl;
  if (!target.startsWith('/docs')) return null;
  if (!target.endsWith('/')) target += '/';
  return { target, hash };
}

function articleSections(article) {
  const clean = text => text.replace(/\s+/g, ' ').trim();
  return Array.from(article.children).filter(node => node.tagName === 'SECTION').map(section => {
    const headings = Array.from(section.querySelectorAll('h2'));
    assert.equal(headings.length, 1, 'a documentation section has one heading');
    const heading = headings[0];
    let id = heading.id;
    if (!id) {
      let previous = heading.previousElementSibling;
      while (previous && !clean(previous.textContent)) {
        const anchor = previous.tagName === 'A' ? previous : previous.querySelector('a[id]');
        if (anchor && anchor.id) { id = anchor.id; break; }
        previous = previous.previousElementSibling;
      }
    }
    const title = clean(heading.textContent);
    assert.ok(id, `section "${title}" has no anchor`);
    return { id, title };
  });
}

test('the generated sidebar matches pages.json and each page’s own sections', t => {
  const domino = require('@mixmark-io/domino');
  const { docsPath, assertDocsAnchors } = require('./nav.cjs');
  const dir = temporary(t);
  build(dir);
  assert.throws(() => assertDocsAnchors([
    { url: '/docs/', html: '<!doctype html><html><body><a href="/docs/try/#missing">x</a></body></html>' },
    { url: '/docs/try/', html: '<!doctype html><html><body><h1 id="post-title">Try</h1></body></html>' }
  ]), /#missing/);
  const files = filesFrom(dir).filter(file => file.relative.endsWith('.html'));
  const documents = new Map(files.map(file => [
    `/${file.relative.replace(/index\.html$/, '')}`,
    domino.createWindow(file.contents.toString('utf8')).document
  ]));
  for (const [pageUrl, document] of documents) {
    for (const link of Array.from(document.querySelectorAll('a[href]'))) {
      const target = docsTarget(link.getAttribute('href'), pageUrl);
      if (!target) continue;
      assert.ok(documents.has(target.target), `${pageUrl} links to a missing page ${target.target}`);
      assert.ok(documents.get(target.target).getElementById(target.hash), `${pageUrl} -> ${target.target}#${target.hash}`);
    }
  }
  assert.ok(!fs.readFileSync(path.join(dir, 'docs/index.html'), 'utf8').includes('playground-alternative'));
  const expectedGroups = [];
  for (const entry of pages) {
    if (expectedGroups[expectedGroups.length - 1] !== entry.group) expectedGroups.push(entry.group);
  }
  expectedGroups.push('Tutorials');
  for (const page of pages) {
    const document = documents.get(`/${docsPath(page.slug)}`);
    assert.equal(document.querySelectorAll('nav.docs-nav').length, 1, page.slug);
    const nav = document.querySelector('nav.docs-nav');
    assert.equal(nav.getAttribute('aria-label'), 'Documentation', page.slug);
    assert.equal(nav.querySelector('form.docs-search').getAttribute('action'), '/search/', page.slug);
    assert.deepEqual(Array.from(nav.querySelectorAll('.dn-label'), node => node.textContent), expectedGroups, page.slug);
    const pageLinks = Array.from(nav.querySelectorAll('.docs-menu-body > ul > li > a'));
    assert.deepEqual(pageLinks.map(link => [link.getAttribute('href'), link.textContent, link.getAttribute('aria-current')]), [
      ...pages.map(entry => [`/${docsPath(entry.slug)}`, entry.title, entry.slug === page.slug ? 'page' : null]),
      ['/blog/', 'Guides and articles', null]
    ], page.slug);
    const subs = Array.from(nav.querySelectorAll('.dn-sub'));
    assert.equal(subs.length, 1, `${page.slug}: sub-links belong only to the open page`);
    const current = nav.querySelector('a[aria-current="page"]');
    assert.equal(current.parentElement.querySelector('.dn-sub'), subs[0], page.slug);
    const sections = articleSections(document.querySelector('article.doc'));
    const subLinks = Array.from(subs[0].querySelectorAll('a'));
    assert.deepEqual(subLinks.map(link => link.getAttribute('href')), sections.map(section => `/${docsPath(page.slug)}#${section.id}`), page.slug);
    assert.deepEqual(subLinks.map(link => link.textContent), sections.map(section => section.title), page.slug);
    if (page.slug === 'overview') assert.deepEqual(subLinks.map(link => link.getAttribute('href')), ['/docs/#try', '/docs/#flow', '/docs/#tokens', '/docs/#map']);
    if (page.slug === 'try' || page.slug === 'agents') {
      assert.ok(subLinks.every(link => link.getAttribute('href').startsWith(`/${docsPath(page.slug)}#`)), page.slug);
    }
    if (page.slug === 'endpoints') {
      assert.ok(subLinks.some(link => link.getAttribute('href') === '/docs/endpoints/#passkeys' && link.textContent === 'Passkeys'));
      assert.ok(subLinks.some(link => link.getAttribute('href') === '/docs/endpoints/#token' && link.textContent === 'POST /jwt/v1/token'));
    }
  }
});
