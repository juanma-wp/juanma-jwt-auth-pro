# Documentation

This directory is the source of the public website documentation. Edit the Markdown here, then generate the HTML; do not edit the generated article content directly.

## Website pages

- [Overview](overview.md)
- [Try it in WordPress Studio](try.md)
- [Quick start](quick-start.md)
- [Use with an AI agent](agents.md)
- [Endpoints](endpoints.md)
- [Credentials](credentials.md)
- [Errors](errors.md)
- [Cookies](cookies.md)
- [Refresh tokens and rotation](refresh-tokens-and-rotation.md)
- [Sessions](sessions.md)
- [Settings and constants](configuration.md)
- [CORS](cors.md)
- [Hooks and filters](hooks.md)

## Publishing a blog article

Create `DOCS/blog/my-article.md`. The filename becomes `/blog/my-article/`; use lowercase words separated by hyphens and keep it stable after publication.

Start with JSON metadata between `---` lines, followed by Markdown:

````markdown
---
{
  "title": "My new guide",
  "date": "2026-12-11",
  "description": "A short summary for the blog index and search engines.",
  "category": "Tutorial",
  "cover": "/assets/my-cover.webp",
  "coverAlt": "Description of the cover image"
}
---

Opening paragraph.

## First step

Write the article here.
````

To close an article with links to related guides, add `links` with one or two entries. Each needs a `label` (the small uppercase caption) and the `slug` of another article; the second link is aligned right. The link text is that article's title unless `text` shortens it:

```json
"links": [
  { "label": "Read next", "slug": "frontend-wordpress-http-https", "text": "Frontend and WordPress over HTTP and HTTPS" },
  { "label": "Overview", "slug": "modern-jwt-security-best-practices" }
]
```

`title`, `date` (`YYYY-MM-DD`) and `description` are required. `category`, `cover` and `coverAlt` are optional; omit the cover fields when no image is needed. Images placed in `assets/blog/<slug>/` are copied into the site and published with the article. A cover image must already exist on the site under `/assets/`; this workflow does not upload covers. `lead` optionally overrides the introductory summary, and `applies` adds a version note beside the date. JSON strings require double quotes; escape any embedded quotes.

Run the build and tests below, then merge the article into `main`. The same workflow publishes its page and updates the blog index, newest date first. No template or page-list edit is required. Dates control order, not scheduling: every article in this folder is published, even with a future date. Keep drafts outside `DOCS/blog/`.

Use `##` headings for the automatic table of contents. Heading IDs are generated with numeric suffixes for duplicates; existing HTML IDs and fragment links are preserved. Markdown and trusted inline HTML are supported. Existing articles were migrated from the live site with their original URLs and content. Do not rerun `import-blog.cjs` for normal editing.

Renaming or removing a source does not delete the old hosted URL. Remove or redirect it separately when retiring an article. The sitemap is maintained separately.

## Search

`/search/` searches every documentation section and guide in the visitor's browser. The build writes `assets/search-index.json` from the generated HTML, one entry per `##` section with its heading anchor, so a result always links to a section that exists. Nothing is sent to a third party and no external service is involved.

The site navigation carries only destinations — Docs, Guides and Search — on every generated page and on the hosted home page; the home page's own sections, the FAQ included, are reached from the page itself and from the footer. A test fails if a template adds an in-page anchor back to the navigation. The field in the documentation menu and the one above the guide list are plain forms pointing at `/search/`, so they work without JavaScript. On the guide list, `assets/search.js` turns the field and the topic chips into instant filtering of the cards shown; the chips come from the `category` of each article. `assets/search.css` styles both.

Writing affects search only through the content itself: use clear `##` headings, and keep `category` consistent between articles so the chips stay short.

## Build and check

From the repository root, after `npm ci`:

```sh
npm run docs:build -- /absolute/path/to/site
npm run docs:check -- /absolute/path/to/site
```

The build writes every `/docs/` page listed in `scripts/docs/pages.json`, the articles in `blog/`, the `/blog/` index, the `/search/` page and its index and assets. It preserves their URLs, metadata and styling through the templates in `scripts/docs/templates/`. The home page is outside this build. The site must already contain its CSS, JavaScript and other assets. No command deploys the site.

The page list is explicit in `scripts/docs/pages.json`: only those documentation pages are published, in that order and under those titles. Each page has a `group`. That order generates the Previous/Next pager, and the groups generate the sidebar on every documentation page, followed by a link to the guides. The Markdown sources carry no navigation markup. The build rejects a hand-written pager and a hardcoded sidebar in a template.

The sidebar's sub-links are the current page's own sections, in order. Each `<section>` contains one `##` heading. The fragment is that heading's id, or the `<a id="..."></a>` immediately before it, and the link text is the heading. A section with no id, or a repeated id, fails the build. Adding a section, or adding a page to `pages.json` with its group, updates every sidebar on the next build. Keep existing ids stable. An internal link to a `/docs/` fragment that is not on the target page fails the build as well.

Blog articles are discovered automatically. Templates contain layout and metadata; article prose belongs only in Markdown. Update a template when changing that page's title, description or lead. The sidebar title comes from `pages.json`.

Markdown supports inline HTML for existing styled tables and callouts. Code examples use fenced `jwt-example` blocks with JSON metadata (`id` and `title`) to preserve copy buttons and anchors. Keep existing IDs stable. Never import untrusted HTML.

For this migration, compare with the reviewed site snapshot:

```sh
node scripts/docs/verify-migration.cjs /absolute/path/to/site c3fc1b4
```

`import.cjs` is a one-time migration utility that overwrites these Markdown files and templates. It is not part of the build and must not be used for routine editing.

## Automatic publication

`.github/workflows/docs.yml` builds and tests changes to `DOCS/`, `scripts/docs/`, the npm manifests and the workflow itself. Pull requests produce an HTML artifact only. Pushes to `main` and manual runs on `main` synchronize the generated documentation and blog HTML files with the existing Spacefast hosted repository. Spacefast already has production auto-deploy enabled for its `main` branch.

The job clones the latest hosted source before editing; it preserves home, assets and files outside the generated page list. It uses a normal fast-forward push, never a force push. Concurrent edits make the job fail rather than overwrite newer source. A source-sync success means deployment was requested, not that the live site has been verified; check the Spacefast build and the live page.

To activate after merging this workflow, configure the GitHub Actions secret `SPACEFAST_TOKEN` with a Spacefast API key scoped to `spc_6bd95a54cd6b49ac88300e9cc9e21598`, permissions `spaces:read` and `spaces:write`. Configure expiry and rotation for that credential. Do not commit the key. A preview-only deploy token does not provide source-write access. The workflow fails clearly if the secret is missing, the branch is not main or Spacefast build settings have changed.

Rendered `/docs/`, `/blog/` and `/search/` pages are synchronized, together with `assets/search-index.json`, `assets/search.css` and `assets/search.js`. New documentation pages need a template and an entry in `scripts/docs/pages.json` in the right group; the sidebar is generated from that list. The site sitemap is maintained separately. Removing a page from the list does not delete its old public URL automatically.

The GitHub secret is configured. Publication runs when this workflow is integrated into main; verify its first run and the live site.

References: [Spacefast Git deployment](https://spacefast.com/docs/git/) and [push-remote API](https://spacefast.com/docs/api/reference/git/createspacesourcepushremote/).

## Development and history

Maintainer references, diagrams and historical notes live in [developer-docs](../developer-docs/README.md). This folder contains the public documentation, blog articles and this authoring index.
