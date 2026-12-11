# Documentation

This directory is the source of the public website documentation. Edit the Markdown here, then generate the HTML; do not edit the generated article content directly.

## Website pages

- [Overview](overview.md)
- [Quick start](quick-start.md)
- [Endpoints](endpoints.md)
- [Credentials](credentials.md)
- [Errors](errors.md)
- [Cookies](cookies.md)
- [Refresh tokens and rotation](refresh-tokens-and-rotation.md)
- [Sessions](sessions.md)
- [Settings and constants](configuration.md)
- [CORS](cors.md)
- [Hooks and filters](hooks.md)

## Build and check

From the repository root, after `npm ci`:

```sh
npm run docs:build -- /absolute/path/to/site
npm run docs:check -- /absolute/path/to/site
```

The build only writes the 11 `/docs/` pages. It preserves their URLs, navigation, metadata and styling through the templates in `scripts/docs/templates/`. Home and blog articles are outside this build. The site must already contain its CSS, JavaScript and other assets. No command deploys the site.

The page list is explicit in `scripts/docs/pages.json`: only those pages are published. Templates contain layout and metadata; article prose belongs only in Markdown. Update templates when changing page titles, descriptions or navigation.

Markdown supports inline HTML for existing styled tables and callouts. Code examples use fenced `jwt-example` blocks with JSON metadata (`id` and `title`) to preserve copy buttons and anchors. Keep existing IDs stable. Never import untrusted HTML.

For this migration, compare with the reviewed site snapshot:

```sh
node scripts/docs/verify-migration.cjs /absolute/path/to/site c3fc1b4
```

`import.cjs` is a one-time migration utility that overwrites these Markdown files and templates. It is not part of the build and must not be used for routine editing.

## Automatic publication

`.github/workflows/docs.yml` builds and tests changes to `DOCS/`, `scripts/docs/`, the npm manifests and the workflow itself. Pull requests produce an HTML artifact only. Pushes to `main` and manual runs on `main` synchronize those 11 generated HTML files with the existing Spacefast hosted repository. Spacefast already has production auto-deploy enabled for its `main` branch.

The job clones the latest hosted source before editing; it preserves home, blog and assets. It uses a normal fast-forward push, never a force push. Concurrent edits make the job fail rather than overwrite newer source. A source-sync success means deployment was requested, not that the live site has been verified; check the Spacefast build and the live page.

To activate after merging this workflow, configure the GitHub Actions secret `SPACEFAST_TOKEN` with a Spacefast API key scoped to `spc_6bd95a54cd6b49ac88300e9cc9e21598`, permissions `spaces:read` and `spaces:write`. Configure expiry and rotation for that credential. Do not commit the key. A preview-only deploy token does not provide source-write access. The workflow fails clearly if the secret is missing, the branch is not main or Spacefast build settings have changed.

Only rendered `/docs/` pages are synchronized. New pages also need a template and an entry in `scripts/docs/pages.json`; maintain navigation and the site sitemap separately. Removing a page from the list does not delete its old public URL automatically.

The GitHub secret is configured. Publication runs when this workflow is integrated into main; verify its first run and the live site.

References: [Spacefast Git deployment](https://spacefast.com/docs/git/) and [push-remote API](https://spacefast.com/docs/api/reference/git/createspacesourcepushremote/).

## Development and history

Maintainer references, diagrams and historical notes live in [developer-docs](../developer-docs/README.md). This folder contains only the website documentation and this index.
