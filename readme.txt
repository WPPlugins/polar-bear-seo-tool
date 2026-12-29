=== Polar Bear SEO Tool ===
Contributors: abehnia
Tags: seo, schema, meta description, sitemap, mcp
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Complete SEO toolkit with a modern interface, linked schema, and a REST + MCP interface so AI agents and tools can publish posts with exact SEO data.

== Description ==

Polar Bear SEO Tool handles the SEO of your WordPress site: titles and meta descriptions, robots directives, canonical URLs, Open Graph and X (Twitter) cards, and a linked JSON-LD schema graph.

It is built for automated publishing. Every SEO field can be read and written through the WordPress REST API and through the WordPress Abilities API, which the official MCP Adapter plugin turns into MCP tools for AI clients.

= Features in this version =

* Title and meta description templates for the homepage, every post type, taxonomy, author, date, search and 404 pages, with 30+ variables such as %title%, %sep%, %sitename%, %excerpt% and %focuskw%.
* Per-post, per-term and per-author SEO title, description, focus keywords, canonical URL, robots (noindex, nofollow, noarchive, nosnippet, noimageindex, max-snippet, max-image-preview, max-video-preview), Open Graph and X fields, primary category, breadcrumb title and pillar content flag.
* Open Graph and X (Twitter) card tags, including image size, type and alt text, article times, section and tags, reading time.
* Linked JSON-LD graph: Organization or Person, WebSite with search action, WebPage, BreadcrumbList, primary ImageObject, Article or BlogPosting with author. Add any extra schema.org node (FAQPage, HowTo, Product, Event...) per post.
* XML sitemaps at `/sitemap_index.xml`: posts, pages, custom post types, categories and other taxonomies, and authors, with images and last-modified dates. Noindex content and posts with a canonical URL elsewhere are left out automatically. Split into files of 200 URLs (adjustable), cached, and listed in robots.txt.
* Redirects: 301, 302, 307, 410 and 451, with exact, contains, starts-with, ends-with and regex sources (with $1 groups), several sources per redirect, hit counts, bulk actions, a URL tester, and an optional fallback for missing pages. When the URL of a published post changes, a 301 from the old URL is added automatically and older redirects are pointed at the new URL.
* The same SEO panel (score, snippet preview, robots, social, schema) in the block editor sidebar, as a box in the classic editor, and on category, tag and custom taxonomy edit screens.
* Blocks: FAQ (FAQPage schema), How-to (HowTo schema with steps, images and total time), Table of contents (anchors added to headings automatically, works with any language) and Breadcrumbs (also as the `[pbseo_breadcrumbs]` shortcode for themes).
* Import from Rank Math, Yoast SEO, SEOPress and All in One SEO: per-post, per-term and author SEO data, settings and redirects, in resumable batches. The other plugin can be deactivated first, and nothing is deleted from it.
* 404 monitor (off by default): records addresses that were not found with hit count, last referrer and browser, so you can redirect them in one click. IP addresses are never stored. Size limit, query-string grouping, bot filter and exclusions.
* Instant indexing with IndexNow (off by default): new and updated posts are sent to Bing, Yandex and the other IndexNow search engines when they are published, plus manual submission and a log. The key file is served by WordPress, nothing is written to disk.
* Link counter: internal, external and incoming link counts for every post in a Links column, and a list of orphan pages that no post links to.
* Image SEO (off by default): adds missing ALT and title text to images from templates such as %imagename% or %title%, changes their letter case and gives avatars an ALT text. The media library is not changed.
* Local SEO (off by default): business type, address, coordinates, phone, email, price range and opening hours as LocalBusiness structured data, plus a Business Info block and `[pbseo_business]` shortcode.
* WooCommerce: complete Product structured data (price or price range, currency, stock, sale end date, SKU, GTIN, MPN, brand, category, rating and reviews) in place of WooCommerce's own, MPN and brand fields for products, noindex and sitemap exclusion for hidden products, and the %wc_price%, %wc_sku%, %wc_shortdesc% and %wc_brand% variables.
* Site audit: 20 site-wide checks (search visibility, HTTPS, permalinks, robots.txt, sitemap, home page, noindex mistakes, missing descriptions and keywords, duplicate titles, image ALT, orphan pages, 404s, PHP version) with a score and a fix link for each.
* Setup wizard on first activation: import from another SEO plugin, describe your organization or yourself, add social profiles and pick features.
* robots.txt editor (virtual, nothing written to disk) that starts from the rules WordPress and other plugins already print.
* Role manager: choose which roles may change each part of the SEO settings and which SEO fields they see in the editor.
* Search engine verification tags for Google, Bing, Baidu, Yandex, Pinterest and Norton.
* REST API under `/wp-json/pbseo/v1`: read and update SEO fields, manage redirects, and publish a post with content, categories, tags, featured image and all SEO data in one request.
* Abilities API (WordPress 6.9+): `pbseo/get-status`, `pbseo/get-post-seo`, `pbseo/update-post-seo`, `pbseo/get-term-seo`, `pbseo/update-term-seo`, `pbseo/publish-post`, `pbseo/list-redirects`, `pbseo/create-redirect`, `pbseo/list-404s`, `pbseo/import-seo-data`, `pbseo/get-links`, `pbseo/submit-urls`, `pbseo/site-audit`, `pbseo/search-performance`. With the MCP Adapter plugin these become MCP tools.
* Google Search Console (optional): connect with your own Google Cloud OAuth client to see clicks, impressions, CTR, position, top queries and top pages in the dashboard. Read-only, and your site talks to Google directly.
* Activity log: the last 50 changes made through the publishing API and AI tools, with user and time.
* Bridge mode: when Rank Math, Yoast SEO, SEOPress or All in One SEO is active, this plugin prints nothing on the front end and writes SEO data into that plugin's own fields, so you can automate publishing without changing your SEO plugin.

Polar Bear SEO Tool is an independent plugin. It is not affiliated with, endorsed by or sponsored by Rank Math, Yoast, SEOPress, All in One SEO, WooCommerce, Google or Microsoft. Their names are used only to describe import and compatibility features and belong to their owners.

== Installation ==

1. Install and activate the plugin.
2. To let an MCP client use your site, also install the MCP Adapter plugin and create an Application Password for the user the client signs in as (Users > Profile > Application Passwords).

== Frequently Asked Questions ==

= Where is the source code of the JavaScript and CSS files? =

The human-readable source is included in the plugin, in the `src` folder. The files in `build` are generated from it with `@wordpress/scripts` (webpack); the setup is in `package.json`. To rebuild them, run `npm install` and then `npm run build` in the plugin folder. The plugin bundles no third-party JavaScript library: the build uses only the WordPress packages already shipped with WordPress.

= Can I keep my current SEO plugin? =

Yes. With Rank Math, Yoast SEO, SEOPress or All in One SEO active, the plugin runs in bridge mode: it does not print any tags and writes your SEO data into the other plugin's fields.

= How do I publish a post with SEO data from another app? =

Send a POST request to `/wp-json/pbseo/v1/publish`, signed in with an Application Password, with `title`, `content`, `status` and a `seo` object (for example `title`, `description`, `focus_keywords`, `schema`).

= Who may publish through the API or an AI agent? =

Users with the "Automation (REST / MCP publishing)" permission; by default only administrators. You can give it to other roles in the role manager. The normal WordPress permissions still apply: a user can only create, edit or publish what they could in wp-admin, and can only change the SEO fields their role may edit. New posts are drafts unless the request says otherwise.

= Does the plugin contact external services? =

Only for features you turn on yourself:

* Instant Indexing: each time a post is published or updated (and when you submit URLs by hand), the plugin sends the page addresses, your site's host name and the IndexNow key to the IndexNow API at https://api.indexnow.org/indexnow, which shares them with participating search engines such as Bing and Yandex. No personal data is sent. IndexNow terms: https://www.indexnow.org/terms and privacy information of the operator: https://www.microsoft.com/privacy/privacystatement

* Google Search Console: only after you add your own Google Cloud OAuth client and click "Connect to Google". Your site then talks to Google directly (no server of ours in between): it sends you to Google's sign-in page (https://accounts.google.com), exchanges and refreshes access tokens at https://oauth2.googleapis.com, and reads your Search Console properties and search performance from https://www.googleapis.com/webmasters/v3/ when you open the Search Console screen or an AI agent asks for it. It sends your OAuth client ID and secret, the tokens and the property and date range of each report; access is read-only. When you disconnect, the token is revoked at https://oauth2.googleapis.com/revoke. Reports are cached on your site for up to 6 hours. Google APIs terms: https://developers.google.com/terms and Google privacy policy: https://policies.google.com/privacy

The "Get directions" link of the Business Info block opens Google Maps only when a visitor clicks it; nothing is loaded from Google before that. Everything else works without external requests.

= Where is my sitemap? =

At `/sitemap_index.xml` on your site (with plain permalinks: `/?pbseo_sitemap=index`). Submit it in Google Search Console. When another SEO plugin is active, that plugin's sitemap is used instead.

= What does the 404 monitor store? =

For each address that was not found: the address, how many times it was requested, the first and last time, the last referring page and the last browser user agent. It does not store IP addresses. The monitor is off until you turn it on, and the log is deleted with the plugin's data.

= How do I move from Rank Math or Yoast SEO? =

Go to SEO Tool > Tools > Import SEO data, choose what to import and click Import. By default only empty fields and settings still at their defaults are filled; turn on Overwrite to replace them. Then check a few pages and deactivate the other plugin. Rank Math's automatic Article and WebPage schema is not copied, because this plugin builds those itself; custom schema such as FAQ or HowTo is.

= How do I show breadcrumbs in my theme? =

In a block theme, add the Breadcrumbs (SEO) block to the single post template in the Site Editor. In a classic theme, place `<?php echo do_shortcode( '[pbseo_breadcrumbs]' ); ?>` in your template. The trail matches the BreadcrumbList structured data. Options: `separator` and `show_current="no"`.

= What happens to my FAQ and How-to content if I remove the plugin? =

The FAQ, How-to and Table of contents blocks save normal HTML, so the text stays on the page. Only the structured data and the breadcrumbs stop.

= Is data removed when I delete the plugin? =

Only if you turn on "Remove all data on uninstall". Otherwise your SEO data and redirects are kept.

== Screenshots ==

1. Overview: site score, Search Console clicks and impressions, and the issues to fix first.
2. The SEO panel in the block editor: score, search preview, SEO title and meta description.
3. Search Console report with clicks, impressions, CTR and position over time.
4. Title and meta description templates with live preview.
5. Redirect manager with regex sources, hit counts and bulk actions.
6. Site audit with a score and a fix link for every check.
7. Automation and MCP setup for AI agents and publishing tools.

== Changelog ==

= 1.0.0 =
* First public release on WordPress.org.
* Security: the page builder analysis no longer sends any login cookie; it reads published pages as a visitor, over a verified connection.
* Security: requested addresses and classic editor fields are sanitized when they are read, and lists of posts only show posts the user may read.
* The JavaScript source is included in the `src` folder.
* Tab labels in the settings are readable in the dark and light themes.

= 0.9.2 =
* Security: FAQ, how-to and custom schema, product details and content images of password-protected posts no longer appear in the page source.
* Security: the table of contents block reads headings without running any markup in them.

= 0.9.1 =
* Security: text captured by a regex redirect can no longer change the destination host.
* Security: publishing through the API and the publish ability now needs the "Automation" permission (administrators by default).
* Security: the page builder analysis only requests pages of this site and sends only the login cookie.
* Security: imported redirects are read without PHP objects, and link reports hide posts the user may not read.
* Abilities that can overwrite content are marked as destructive, so AI clients can ask first.
* Fix: updating a post with a form-encoded request no longer turns it into a draft.
* Fix: role manager choices are kept when the plugin is updated.

= 0.9.0 =
* Site audit with score, REST endpoint and `pbseo/site-audit` ability.
* Setup wizard.
* Virtual robots.txt editor.
* Role manager.
* Google Search Console reports and the `pbseo/search-performance` ability.
* Redesigned settings screens with dark and light mode, and an activity log for API and AI changes.

= 0.8.0 =
* Instant indexing with IndexNow: automatic and manual submission, key file, log, `pbseo/submit-urls` ability.
* Link counter with a Links column, orphan pages report and `pbseo/get-links` ability.
* Image SEO: ALT and title templates, letter case, avatar ALT.
* Local SEO: LocalBusiness structured data and the Business Info block.
* WooCommerce: Product structured data, MPN and brand fields, hidden products kept out of search.

= 0.7.0 =
* Importer for All in One SEO: posts, terms (Pro), settings and redirects (Pro), read straight from its tables.

= 0.6.0 =
* FAQ, How-to, Table of contents and Breadcrumbs blocks, with FAQPage and HowTo structured data.

= 0.5.0 =
* SEO box for the classic editor and for term edit screens.

= 0.4.0 =
* Importers for Rank Math, Yoast SEO (including Premium redirects) and SEOPress, with the `pbseo/import-seo-data` ability.

= 0.3.0 =
* 404 monitor with one-click redirects, REST endpoints and the `pbseo/list-404s` ability.

= 0.2.0 =
* XML sitemaps with images, robots.txt entry and automatic cache.
* Redirects manager with regex, hit counts, URL tester, 404 fallback and automatic redirects for changed post URLs.
* REST endpoints and MCP abilities for redirects.

= 0.1.0 =
* First development version: meta model, templates and variables, head output, schema graph, REST API, Abilities/MCP, bridge mode.
