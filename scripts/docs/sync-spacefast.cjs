// Update the existing hosted source; its production auto-deploy publishes it.
// Never upload a partial site as a replacement deployment.
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const config = require('./spacefast.json');
const pages = require('./pages.json');
const { readPosts, blogAssetPaths } = require('./blog.cjs');

function filesFrom(directory) {
  const documentation = pages.map(({ slug }) => {
    if (!/^[a-z0-9-]+$/.test(slug)) throw new Error('Invalid documentation slug');
    return `docs/${slug === 'overview' ? '' : slug + '/'}index.html`;
  });
  const blog = ['blog/index.html', ...readPosts().map(post => `blog/${post.slug}/index.html`)];
  const search = ['search/index.html', 'assets/search-index.json', 'assets/search.css', 'assets/search.js'];
  const assets = ['assets/docs/wordpress-studio-open-in-browser.png', 'assets/page-actions.css', 'assets/page-actions.js', ...blogAssetPaths()];
  // sitemap.xml is built and tested but not uploaded: the live sitemap is maintained outside
  // this repository, and replacing it needs its owner and a rollback plan first.
  const machine = ['llms.txt', 'llms-full.txt', 'openapi.yaml',
    ...pages.map(({ slug }) => `docs/${slug === 'overview' ? '' : slug + '/'}index.md`)];
  return [...documentation, ...blog, ...search, ...assets, ...machine].map(relative => {
    const contents = fs.readFileSync(path.join(directory, relative));
    const text = contents.toString('utf8');
    if (relative.endsWith('.html') && !text.includes('<!doctype html>')) throw new Error(`Not an HTML document: ${relative}`);
    if (relative.endsWith('.json') && !Array.isArray(JSON.parse(text).entries)) throw new Error(`Not a search index: ${relative}`);
    if (!contents.length) throw new Error(`Empty file: ${relative}`);
    return { relative, contents };
  });
}

function validateConnection(connection) {
  const settings = connection.buildSettings;
  if (connection.connectionType !== 'hosted' || connection.productionBranch !== config.branch || !connection.autoDeployProduction ||
      settings?.rootDirectory !== '.' || settings?.outputDirectory !== '.' || settings?.buildCommand || settings?.installCommand) {
    throw new Error('Spacefast source/build settings changed; review them before publishing documentation');
  }
}

function remoteCredentials(remote) {
  const url = new URL(remote);
  if (url.protocol !== 'https:' || url.hostname !== 'git.spacefast.com' || url.port || !url.username || !url.password) {
    throw new Error('Unexpected Spacefast Git remote');
  }
  const user = decodeURIComponent(url.username);
  const password = decodeURIComponent(url.password);
  url.username = ''; url.password = ''; url.search = ''; url.hash = '';
  return { url: url.toString(), user, password };
}

function updateCheckout(directory, files, git, sha) {
  for (const { relative, contents } of files) {
    // Refuse source symlinks before writing outside the expected tree.
    let current = directory;
    for (const part of relative.split('/')) {
      current = path.join(current, part);
      try {
        if (fs.lstatSync(current).isSymbolicLink()) throw new Error(`Symlink in source: ${relative}`);
      } catch (error) { if (error.code !== 'ENOENT') throw error; }
    }
    fs.mkdirSync(path.dirname(path.join(directory, relative)), { recursive: true });
    fs.writeFileSync(path.join(directory, relative), contents);
  }
  git(['add', '--', ...files.map(file => file.relative)], directory);
  if (!git(['diff', '--cached', '--name-only'], directory).trim()) return false;
  git(['-c', 'user.name=github-actions[bot]', '-c', 'user.email=41898282+github-actions[bot]@users.noreply.github.com',
    'commit', '-m', `Update documentation from juanma-wp/juanma-jwt-auth-pro@${sha}`], directory);
  return true;
}

async function sync(directory) {
  const files = filesFrom(directory); // Validate every input before any remote mutation.
  const token = process.env.SPACEFAST_TOKEN;
  const sha = process.env.GITHUB_SHA;
  if (!token) throw new Error('Set the SPACEFAST_TOKEN GitHub Actions secret');
  if (!/^[a-f0-9]{40,64}$/.test(sha || '')) throw new Error('Missing Git commit provenance');
  if (process.env.GITHUB_REF !== 'refs/heads/main') throw new Error('Production sync only runs from main');
  const api = async (endpoint, body) => {
    const response = await fetch(`https://api.spacefast.com/v1/spaces/${config.spaceId}${endpoint}`, {
      method: body ? 'POST' : 'GET', redirect: 'error', signal: AbortSignal.timeout(30000),
      headers: { Authorization: `Bearer ${token}`, 'Content-Type': 'application/json' },
      ...(body ? { body: JSON.stringify(body) } : {})
    });
    // Do not log response bodies: the signed remote includes a credential.
    if (!response.ok) throw new Error(`Spacefast ${endpoint}: HTTP ${response.status}`);
    return (await response.json()).data;
  };
  validateConnection(await api('/source/connection?connectionType=hosted'));
  const result = await api('/source/push-remote', { ttlSeconds: 600 });
  validateConnection(result.repositoryConnection);
  const remote = remoteCredentials(result.remote.pushUrl);
  const temporary = fs.mkdtempSync(path.join(os.tmpdir(), 'jwt-docs-'));
  try {
    const askpass = path.join(temporary, 'askpass.sh');
    fs.writeFileSync(askpass, '#!/bin/sh\ncase "$1" in\n*Username*) printf "%s" "$SPACEFAST_GIT_USER";;\n*) printf "%s" "$SPACEFAST_GIT_PASSWORD";;\nesac\n', { mode: 0o700 });
    const env = { ...process.env, GIT_ASKPASS: askpass, GIT_TERMINAL_PROMPT: '0',
      GIT_CONFIG_NOSYSTEM: '1', GIT_CONFIG_GLOBAL: '/dev/null',
      SPACEFAST_GIT_USER: remote.user, SPACEFAST_GIT_PASSWORD: remote.password };
    const git = (args, cwd) => {
      try {
        return execFileSync('git', ['-c', 'credential.helper=', ...args], { cwd, env, encoding: 'utf8', stdio: 'pipe', timeout: 60000 });
      } catch {
        // Git errors may repeat credential-bearing URLs. Keep the error generic.
        throw new Error('Git synchronization failed; check Spacefast access or concurrent source changes. No force push is attempted.');
      }
    };
    const checkout = path.join(temporary, 'site');
    git(['clone', '--single-branch', '--branch', config.branch, '--depth', '1', remote.url, checkout], temporary);
    if (!updateCheckout(checkout, files, git, sha)) {
      console.log('Documentation source is unchanged; no new build requested.');
      return;
    }
    git(['push', 'origin', `HEAD:refs/heads/${config.branch}`], checkout);
    console.log(`Updated ${files.length} documentation and blog pages in Spacefast source. Automatic deployment requested; live publication is not yet verified.`);
    if (process.env.GITHUB_STEP_SUMMARY) fs.appendFileSync(process.env.GITHUB_STEP_SUMMARY,
      `Documentation source synchronized from ${sha}. Spacefast automatic deployment requested.\n\nCheck the build and [live documentation](${config.url}docs/) before considering publication complete.\n`);
  } finally {
    fs.rmSync(temporary, { recursive: true, force: true });
  }
}

module.exports = { filesFrom, validateConnection, remoteCredentials, updateCheckout, sync };
if (require.main === module) {
  const directory = process.argv[2];
  if (!directory) { console.error('Usage: node scripts/docs/sync-spacefast.cjs GENERATED_SITE'); process.exitCode = 1; }
  else sync(directory).catch(error => { console.error(error.message); process.exitCode = 1; });
}
