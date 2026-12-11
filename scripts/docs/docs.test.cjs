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
  assert.deepEqual(fs.readdirSync(path.join(root, 'DOCS')).sort(), [...pages.map(p => p + '.md'), 'README.md'].sort());
});
test('build is deterministic and check detects a stale or missing page', t => {
  const dir = temporary(t);
  build(dir);
  const files = filesFrom(dir);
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
