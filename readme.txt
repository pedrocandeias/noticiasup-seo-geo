=== Notícias U.Porto SEO + GEO ===
Contributors: noticiasup
Tags: seo, geo, structured-data, openseo, news
Requires at least: 6.4
Requires PHP: 7.4
Stable tag: 1.6.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Search metadata, local SEO/GEO editorial analysis, structured data and optional OpenSEO research.

== Description ==

A Yoast-style editor workflow with the Portuguese noticiasupv3 GEO model. See README.md for configuration, compatibility, privacy and limitations.

== External services ==

OpenSEO is optional. Only explicit administrator requests contact the configured HTTPS MCP endpoint. Requests send the account credential and project ID; keyword research also sends the seed keyword and can consume provider credits. Article bodies are never sent. No external calls occur during ordinary editing or local scoring.

Hosted service: https://openseo.so
Terms: https://openseo.so/terms-and-conditions
Source and self-hosting: https://github.com/every-app/open-seo

== Installation ==

Upload this directory to wp-content/plugins, activate the plugin, then open SEO + GEO in WordPress administration.

== Changelog ==

= 1.6.0 =
* Add live mobile/desktop Google and social previews, including network images, shared defaults and featured-image updates in both editors.
* Preview unsaved text immediately, with safe image handling and clear labels for manual publishing mockups.

= 1.5.0 =
* Add contextual field hints and a local, translated filling guide for editors, social profiles, settings and optional research.
* Link each control to its guidance for screen readers; open detailed help separately to preserve unsaved input.

= 1.4.0 =
Added standalone XML sitemaps at sitemap_index.xml, per-post-type pagination, featured images, modification dates, sitemap.xml/wp-sitemap.xml redirects, robots.txt discovery and automatic cache invalidation. Other active SEO plugins retain sitemap ownership.

= 1.3.0 =
Added bundled European Portuguese translations (pt_PT), translated JavaScript messages and importer field labels, and changed the plugin author to Pedro Candeias.

= 1.2.1 =
Use the post featured image when social images are unset, including Yoast cards and editor image previews. Shared social images still take precedence over the featured image.

= 1.2.0 =
Added nine per-network social profiles including YouTube, Media Library image selection, copyable publishing details, article keywords, separate Facebook/X cards, Yoast social-card compatibility and Twitter/X field import.

= 1.1.0 =
Added a resumable Yoast post-metadata importer with preview, protected existing values, template resolution and skipped-field reports. Hardened malformed legacy metadata handling.

= 1.0.0 =
Initial release with local SEO/GEO analysis, metadata, structured data, sitemap filtering, optional llms.txt and OpenSEO MCP integration.
