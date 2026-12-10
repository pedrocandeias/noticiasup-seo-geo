# Notícias U.Porto SEO + GEO

A standalone WordPress plugin with a Yoast-style editorial workflow, the Portuguese GEO model from `noticiasupv3`, and an optional connection to [every-app/open-seo](https://github.com/every-app/open-seo).

## Install

Requires WordPress 6.4+ and PHP 7.4+. No Composer, Node build, subscription, OpenSEO instance, API key or external service is needed for local SEO/GEO features. The OpenSEO research connector is optional.

1. Place this directory in `wp-content/plugins/noticiasup-seo-geo` and activate **Notícias U.Porto SEO + GEO**.
2. Open **SEO + GEO → Settings** to configure the publisher, logo and title template.
3. Edit an article and use the **Search**, **GEO**, **Social** and **Advanced** tabs in the SEO + GEO meta box. Both the block editor and Classic Editor are supported. In newer WordPress versions, expand the **Meta Boxes** tray at the bottom of the block editor first.
4. Use **Scan all articles** to score existing content. The scan runs in batches of 20 and can be stopped/resumed while the page remains open.

## Build a deployment package

Run `./deploy.sh` from this plugin directory (or invoke it by absolute path from anywhere). Like the NoticiasUP theme release workflow, it creates a versioned ZIP and matching unpacked folder in **wp-content/dist**:

- `noticiasup-seo-geo-1.6.0.zip`
- `noticiasup-seo-geo-1.6.0/noticiasup-seo-geo/`

The ZIP contains a top-level `noticiasup-seo-geo/` directory, ready for WordPress **Plugins → Add New → Upload Plugin**. The unpacked plugin folder can also be copied into `wp-content/plugins/`. The script only builds local files; it does not upload, activate or change the database.

Use `./deploy.sh --output-dir ./dist` to build inside this plugin instead, or `./deploy.sh --help` for usage. Bash, PHP CLI, `zip` and `unzip` are required. The script checks PHP syntax and verifies the plugin header, runtime constant and stable tag agree. Rebuilding replaces only the generated artifacts for that version; older versions are retained. The unpacked copy is extracted from the tested ZIP so removed files cannot linger.

The release manifest in `deploy.sh` includes runtime PHP, CSS/JS, translations, documentation and the license. Tests, previous archives, the script itself, local configuration and development files are excluded. Add any new runtime files to that manifest when extending the plugin.

## Language and authorship

European Portuguese (`pt_PT`) is bundled in `languages/` and loads automatically according to WordPress’s site/user language. In administration the user’s selected language takes precedence; public pages use the site language. The plugin does not change either preference. English remains available when the selected locale has no translation. PHP labels, JavaScript messages, social fields, SEO checks, importer reports and local OpenSEO messages are translated. External OpenSEO results and article content are preserved. The plugin author is **Pedro Candeias**. See `languages/README.md` for catalog maintenance.

## Included

- Focus keyphrase, SEO title, description, keywords, canonical, noindex/nofollow and social overrides per article.
- Independent image/thumbnail, title, description and keywords for Facebook, Instagram, LinkedIn, X, Threads, Bluesky, Mastodon, TikTok and YouTube, with Media Library selectors and copyable publishing details.
- Approximate search preview and debounced live analysis of unsaved editor text.
- Ten SEO checks and all twelve existing Portuguese GEO checks, with stored scores and article-list badges.
- Site overview with the 25 most recently modified articles and local batch scoring.
- A preview-first Yoast importer with protected destinations, saved progress, pause/resume and skipped-field reports.
- Document titles, meta descriptions, Open Graph and Twitter cards on supported singular pages; site metadata on the home/posts page.
- Organization, WebSite, WebPage, NewsArticle/Article and BreadcrumbList JSON-LD. Article authors and publication/modification dates come from WordPress.
- An optional manually written answer summary, visible to readers as “Em resumo” and used as the article's `abstract`.
- Standalone XML sitemap index at `/sitemap_index.xml`, paginated children per public post type (1,000 URLs maximum), featured images and modification dates. `/sitemap.xml` and `/wp-sitemap.xml` redirect to the index. Other active SEO plugins retain sitemap ownership.
- Optional `/llms.txt` with up to 100 recent, public, indexable articles. Draft, private, password-protected, noindex and alternate-canonical articles are excluded. WordPress's site privacy setting is respected.
- Optional OpenSEO project listing, saved keywords, keyword research, AI visibility tracker and stored visibility results.

Scores are transparent editorial heuristics, not measurements or predictions of rankings, AI mentions or citations. The GEO engine is tailored to Portuguese U.Porto journalism. `llms.txt` is experimental and does not guarantee discovery.

This is an initial implementation, not complete Yoast feature parity: there is no redirect manager, taxonomy metadata editor, automatic AI writing, rank-tracking scheduler or Search Console integration. Other archive titles retain WordPress's behavior.

## Existing Yoast and noticiasupv3 data

When Yoast SEO, Rank Math, All in One SEO or The SEO Framework is active, this plugin defers titles, metadata, robots, JSON-LD, sitemap generation and `llms.txt` to the active SEO owner. With Yoast, explicitly saved shared/Facebook and X social overrides are passed to Yoast's existing card renderer, without duplicate tags. Other SEO plugins retain their own social output. Local analysis and the optional visible summary remain available. It never silently deactivates another plugin.

### Social profiles per article

Open the article's **SEO + GEO → Social** tab. Set shared defaults, select a network and enter its image (YouTube thumbnail), title, description and keywords/tags. Choose images from the Media Library or paste HTTP(S) image URLs. Save/update the article normally. Blank overrides inherit shared defaults, then the SEO title, excerpt/description, featured image and article keywords. **Clear override** restores that fallback. Image previews and Yoast cards use the same order: network image → shared social image → post featured image. The featured image remains a dynamic fallback rather than a copied override. **Copy publishing details** copies the currently selected profile, including defaults; it never posts to a network.

Facebook values control the article's single Open Graph card. X values control its separate `twitter:*` card. LinkedIn and other services that read the same article URL receive the Open Graph card, not their saved publishing profile. Instagram, LinkedIn, Threads, Bluesky, Mastodon, TikTok and YouTube profiles are editorial publishing details to copy into their composers. They do not update social posts or YouTube videos automatically. The existing noticiasup-social-poster plugin is not wired to these fields yet.

Keywords are comma-separated editorial topics/tags, not automatic hashtags or search-engine meta keywords. Search-tab keywords are included in Article/NewsArticle JSON-LD when this plugin owns schema output; the original focus keyphrase still controls analysis. Per-network keywords are available in the publishing details.

Developers can read resolved profiles with `NUPSG_Social::data($post_id, 'youtube')`, returning `title`, `description`, `image` and `keywords`. Stored overrides use `_nupsg_social_{network}_{field}` and are registered for WordPress REST editing with `edit_post` permission. This plugin adds no public publishing API or network credentials. Public card output excludes password-protected, private and draft content.

Per-post Yoast title, description, keyphrase, canonical, indexing and social values are read as fallbacks. Saving a field here creates an independent value; explicitly clearing a field overrides its Yoast fallback. Yoast global settings and taxonomy metadata are not imported. Review the site settings and sample front-end pages before switching SEO ownership. Supported title variables are `%%title%%`, `%%sitename%%`, `%%sep%%`, `%%tagline%%` and `%%excerpt%%`; unsupported legacy variables are removed from ordinary title output. The importer handles unsupported templates separately, as described below.

### Import saved Yoast fields

Open **SEO + GEO → Import from Yoast**, click **Preview Yoast import**, review the counts and skipped-field report, then click **Import missing fields**. The importer copies saved per-post fields into `_nupsg_*` metadata; it never deletes Yoast data or deactivates Yoast. It works while Yoast is active or inactive.

| Yoast field | SEO + GEO destination |
| --- | --- |
| SEO title, meta description, focus keyphrase | Title, description, keyword |
| Canonical URL | Canonical URL |
| Explicit noindex/index and nofollow/follow | Indexing and follow controls |
| Open Graph title, description, image URL | Shared social title, description, image |
| Twitter title, description, image URL | X title, description, image |
| Article / NewsArticle / None article schema | Article / NewsArticle / WebPage |

Existing destination fields are always preserved, including explicitly empty strings and false flags. Empty source fields are ignored. Yoast's `noindex=0` means “inherit the post-type setting” and is reported for review; `1` becomes noindex and `2` becomes explicit index. Unsupported schema types, malformed values and unresolved templates are skipped with reasons. Supported title variables remain dynamic. Other templates are resolved to a **text snapshot** through Yoast when available, and the number of resolved fields is reported. Without Yoast, unresolved templates are skipped; they are not silently stripped during import.

Global/post-type settings, taxonomy metadata, redirects, primary categories, advanced robots directives and Yoast scores are **not migrated**. This importer does not by itself reproduce every Yoast configuration. Review these settings before switching public SEO ownership.

Both phases process 20 articles per request. Progress is stored server-side, so **Pause** or closing the page stops after the current request; **Resume** continues even after a reload. One site-wide job is shared by administrators. Concurrent requests are serialized and stale tabs are rejected. Permission to edit each article is checked again. A new preview replaces the previous progress report, but never changes copied fields. Retries and repeated imports preserve existing fields. If a request crashes after copying a field but before recording progress, the retry protects that field and may count it as already present.

The preview fixes an upper article ID boundary. Articles added later are picked up by a new run. Values are rechecked when copied, so edits between preview and import are respected and counts can change. Revised SEO/GEO scores are saved for articles receiving imported fields. Revisions, auto-drafts, trashed posts and attachments are excluded.

The GEO analyzer is adapted from `wp-content/themes/noticiasupv3/includes/core/geo-analysis.php`. Functions and constants have isolated plugin names, so both files can load together. The original weights, thresholds and Portuguese advice are retained. Historical `_noticiasup_geo_score`, `_noticiasup_geo_report` and `_noticiasup_geo_updated` fields are reused. After the theme loads, the plugin removes its duplicate GEO admin, column and save hooks, without editing theme files. Deactivating the plugin restores the theme's UI on the next request.

All public post types except attachments are included. Developers can adjust them with the `nupsg_post_types` filter. GEO extension filters are `nupsg_geo_report` and `nupsg_geo_post_types`; the latter is retained for compatibility with the bundled analyzer, while `nupsg_post_types` controls the plugin UI and scans.

## OpenSEO connection

OpenSEO is an independent TypeScript research application, not a WordPress SEO library. This plugin implements a server-side MCP client against its published tools; it does not bundle or run the OpenSEO application.

1. Use hosted OpenSEO or deploy the open-source application.
2. Create an OpenSEO API key in that application and enter the HTTPS MCP endpoint (default `https://openseo.so/mcp`) and key in this plugin's Settings.
3. Use **Test connection / list projects**, then copy the desired project UUID into Settings.
4. Read saved keywords or existing AI visibility data, or manually research a seed keyword. Research inherits the project's market and language and requires acknowledging credit use. Visibility reads do not start a paid tracking run; configure collection in OpenSEO.

For deployment-managed credentials, define `NUPSG_OPENSEO_API_KEY` in `wp-config.php`; it overrides the saved key. Stored keys are held in a WordPress option and are not encrypted at rest. The settings form never echoes them back. Changing the endpoint clears the stored key; a deployment constant remains under the site's configuration control.

Requests use HTTPS and WordPress's safe HTTP API, do not follow redirects, and accept JSON or SSE MCP replies. The client initializes the connection and allowlists five tools: `list_projects`, `list_saved_keywords`, `research_keywords`, `get_ai_visibility_tracker`, `get_ai_visibility_results`. Successful results are cached for five minutes. It does not automatically retry credit-consuming requests. A network timeout can occur after OpenSEO has processed research; check OpenSEO before retrying.

Only manual administrator requests contact OpenSEO. They transmit authentication, project ID and (for research) the seed keyword. Article bodies are never sent. External data is displayed as text, never executed as HTML. No telemetry or scheduled external requests are added.

API contract reference: [OpenSEO source](https://github.com/every-app/open-seo), reviewed at commit `67c22388ece0ed8a7cdc0ea99120875263459a53`; particularly `src/server/mcp/api-key-auth.ts`, `transport.ts`, and `tools/`. The integration is independently written; no OpenSEO source is vendored.

## Data and removal

Settings use `nupsg_settings`; article fields use `_nupsg_*`; scores also use the historical GEO keys described above. Deactivation and deletion intentionally retain editorial data and settings. There is no destructive uninstall routine. Clear the saved OpenSEO key in Settings before deleting the plugin if it should be removed. Temporary research caches expire after five minutes.

## Verification

```sh
for file in noticiasup-seo-geo.php includes/*.php tests/*.php; do php -l "$file"; done
node --check assets/admin.js
# From the WordPress root; requires an existing administrator and transactional tables:
wp --skip-plugins --skip-themes eval-file wp-content/plugins/noticiasup-seo-geo/tests/integration.php
wp --skip-plugins --skip-themes eval-file wp-content/plugins/noticiasup-seo-geo/tests/importer.php
wp --skip-plugins --skip-themes eval-file wp-content/plugins/noticiasup-seo-geo/tests/social.php
```

The integration suite creates test articles/settings inside a database transaction and rolls them back. Run against a development database. It covers scoring parity with the theme, legacy fallbacks, nonce/capability protections, metadata escaping, structured data, sitemap/privacy exclusions, credential handling and mocked MCP transport. Live OpenSEO verification requires a real account and credentials.

Browser smoke tests are in `tests/browser.cjs` (block editor, dashboard and front end) and `tests/classic.cjs` (Classic Editor). They require a separate disposable WordPress site at `http://127.0.0.1:8091`, this plugin activated, the default post ID 1, a minimal theme that calls `wp_head()`/`the_content()`, and an administrator named `seo-test`. Set `NUPSG_TEST_PASSWORD` to that test account's password and `PLAYWRIGHT_MODULE` to the installed Playwright module. Enable Classic Editor only for the second script. These tests deliberately edit article 1 and plugin settings: never point them at your working site.

Validated on WordPress 7.1.5 / PHP 8.4 with Chromium, plus PHP 8.3 syntax checks. The indexability query was also checked read-only against the existing 120,000+ row article table; selecting 100 entries completed in 0.85 seconds in the local environment.

The importer has 45 additional regression assertions covering preview-only behavior, empty/false destination protection, template handling, unchanged source data, batch boundaries, retries, locks, nonces and permissions. `tests/importer-browser.cjs` exercises the importer UI on a disposable WordPress site at `http://127.0.0.1:8092`, with administrator `import-test` (`NUPSG_IMPORT_TEST_PASSWORD`), 61 draft fixtures each containing a Yoast title, one protected destination title, and one unresolved Open Graph title. It verifies pause/reload/resume in both phases, 60 copied titles, a repeat preview with zero eligible fields, and mobile layout. Never run these fixture-dependent browser scripts against working content.

The social suite adds 72 assertions for all nine profiles, fallbacks, sanitization, permissions, card output, structured keywords, Yoast compatibility and X import mappings. `tests/social-browser.cjs` uses the disposable localhost site on port 8092, administrator `import-test`, post 1, an image named `logo-uporto` in its Media Library and a minimal theme with `wp_head()`. It checks all profiles, image selection, clipboard, persistence, cleared overrides, public cards and mobile layout. Run once with Gutenberg and again with Classic Editor enabled and `NUPSG_TEST_CLASSIC=1`; the latter can also run with Yoast active to check coexistence. Never use these fixture tests on real articles.

License: GPL-2.0-or-later.

## Sitemap implementation and tests

`NUPSG_Sitemaps` owns XML output only when the site is public and no recognized SEO competitor is active. It replaces the core sitemap generator and adds the index to WordPress’s virtual robots.txt. Request paths are matched relative to `home_url()`, including subdirectory sites. Direct query endpoints support plain permalinks. No rewrite flush is required after deactivating Yoast. Static server files and upstream caching remain outside the plugin’s control.

The index caches page manifests for ten minutes and child records for fifteen minutes, using a generation token invalidated by post, term, relevant post-meta and site-configuration changes. SQL reads at most 500 lightweight post records at a time; it does not fetch article bodies to build the index. Candidate URLs are checked against explicit canonical overrides before pagination. Delivery rechecks post visibility, passwords, noindex and canonicals. Post and image caches are primed in batches. Evicted child caches are rebuilt. Database failures return HTTP 503; missing pages and private sites return 404.

The default maximum is 1,000 URLs per child, adjustable downward with `nupsg_sitemap_entries_per_page`. Only public/viewable types selected by `nupsg_post_types` participate; attachments are excluded. Static home pages appear through the page provider, and a posts-based homepage appears in the post sitemap. Images are featured images, not arbitrary images extracted from article HTML. Taxonomy/author archives and News/video extensions are not generated. Yoast’s global indexability settings are not migrated automatically.

Run `tests/sitemaps.php` via WP-CLI with `--skip-plugins --skip-themes` in a disposable InnoDB installation. `tests/sitemaps-http.cjs` requires the disposable database `nupsg_importer_test` at `http://127.0.0.1:8092`, a featured-image attachment, a minimal theme, and Yoast available for activation. It edits only that test site and checks aliases, XML, pagination, robots, privacy and taking over after Yoast is deactivated. Never run fixture tests against real content.

## Contextual field help

`NUPSG_Help` supplies short hints and detailed local guidance from the same translated topic catalog. All editor fields (including the nine social profiles), settings and research inputs use `aria-describedby`. Help links open the relevant guide anchor in a separate tab with an accessible label announcing that behavior. The guide requires `edit_posts`, so authors can use it without settings permissions. It works without JavaScript and does not submit or mutate the editor form.

## Live previews

`NUPSG_Previews` renders local Google and network mockups. `assets/previews.js` resolves unsaved values immediately and accepts the authenticated analysis response for the current text. It uses text nodes for output and only HTTP(S) image URLs. Network fields take priority over shared defaults and current article values. The Google image always follows the featured image.

Featured-image changes are read from the block editor store or the Classic Editor thumbnail panel. Missing media records are fetched through WordPress; results for a previously selected image are ignored. Clearing/removing an image resets the preview, and failed URLs show an unavailable state. This does not query Google or publish to a network.

Run `tests/previews-browser.cjs` on the disposable localhost fixture documented above, with a pt_PT admin, attachment 4 as the featured image of post 1, and matching `NUPSG_TEST_CLASSIC=1/0` and `nupsg_test_classic` option. Optional `NUPSG_PREVIEW_SECOND_MEDIA` tests fetching an uncached attachment. It covers immediate typing with analysis AJAX blocked, nine profiles, device widths, excerpt updates, image priority, removal/replacement, unsafe/broken images, escaped text, noindex and mobile layout.
