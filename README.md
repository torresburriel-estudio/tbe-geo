# TBE GEO

A free WordPress plugin to see which AI crawlers and assistants read your website, and to give them a clean Markdown version of every post and page.

Most advice about "generative engine optimisation" is guesswork. Before changing anything for language models, we wanted to know whether they read us at all, which pages, and in which format. TBE GEO answers that with data from your own server, without cookies and without storing any personal data.

Made by [Torresburriel Estudio](https://torresburriel.com/), a user experience consultancy based in Zaragoza, Spain.

## What it does

### Counts the visits of AI bots

- Recognises the main AI crawlers and assistants by their user agent: OpenAI, Anthropic, Perplexity, Google, Meta, Apple, Amazon, Mistral AI, Common Crawl and others.
- Groups them by purpose: **model training**, **AI search**, and **asked by a person**, when an assistant fetches a page because someone asked it something.
- Shows a report in **Tools → AI visits**: totals, visits by bot, the most visited pages, how many of those visits went to the Markdown version, and visits by day.
- Stores one row per day, bot, page and format. No IP addresses, no cookies, nothing about people. Old data is deleted after the period you choose (400 days by default).

### Counts static files too

Some files never go through WordPress: `llms.txt`, or folders of static HTML pages. To count AI visits to them, the plugin adds a short block to the `.htaccess` file of the site root. Only requests from AI bots for the paths you list are sent to WordPress, which counts them and serves the same file. Everyone else keeps getting the files straight from the web server, as before.

The block is written at the top of `.htaccess`, between `# BEGIN TBE GEO` and `# END TBE GEO`, and is removed when you deactivate the plugin. If WordPress cannot write in the file, the plugin shows the rules so you can add them by hand.

### Offers a Markdown version of every post and page

Each post and page also answers at its own address ending in `.md`:

- `https://example.com/blog/my-post/` → `https://example.com/blog/my-post.md`

The document starts with front matter (title, address, author, dates, language, categories and description) and then the content converted to Markdown: headings, lists, links, tables, code, quotes and images with their alternative text. The HTML page announces it with `<link rel="alternate" type="text/markdown">`.

It also works with `?format=md`, with Polylang language prefixes, and it respects posts marked as `noindex` in Rank Math, password-protected posts and drafts. The Markdown version is sent with `X-Robots-Tag: noindex` and a canonical link to the HTML page, so it does not compete with it in search engines.

## Page caches

Page caches can serve cached pages before WordPress loads its plugins, and then those visits are not counted. With WP Super Cache, add the bot names to **Settings → WP Super Cache → Advanced → Rejected User Agents**. The plugin checks it and tells you which ones are missing.

Server caches in front of WordPress, such as the reverse proxy of many hosting companies or a CDN, have the same effect, and the plugin cannot see them. If a bot asks for an HTML page that such a cache already holds, the visit never reaches WordPress. Visits to the Markdown version, which is never cached, and to the static files in the list are always counted. To count everything, the cache has to let AI bots through, or you have to read the server access logs.

## Requirements

- WordPress 6.0 or later.
- PHP 7.4 or later, with the DOM extension.
- Apache with `mod_rewrite`, only to count visits to static files.

## Installation

1. Download **tbe-geo.zip** from the [latest release](https://github.com/torresburriel-estudio/tbe-geo/releases/latest). Use that file, not the "Source code" archives or the green "Download ZIP" button: WordPress needs the folder inside the zip to be called `tbe-geo`.
2. In WordPress, go to **Plugins → Add New Plugin → Upload Plugin**, choose the zip and activate it.
3. Go to **Tools → AI visits → Settings**, choose the content types and the static files to count, and save.

## For developers

| Filter | Use |
| --- | --- |
| `tbe_geo_bots` | List of bots: user agent token => [company, category]. |
| `tbe_geo_capability` | Capability needed to see the report. Default: `manage_options`. |
| `tbe_geo_markdown_allowed` | Whether a post has a Markdown version. |
| `tbe_geo_markdown` | The Markdown document of a post. |

| File | What it does |
| --- | --- |
| `includes/class-tbe-geo-bots.php` | Known bots and user agent detection. |
| `includes/class-tbe-geo-log.php` | Table, counting and report queries. |
| `includes/class-tbe-geo-markdown.php` | Markdown addresses, document and alternate link. |
| `includes/class-tbe-geo-html-to-markdown.php` | HTML to Markdown converter, without dependencies. |
| `includes/class-tbe-geo-static.php` | `.htaccess` rules and serving of static files to bots. |
| `includes/class-tbe-geo-admin.php` | Report and settings screens. |

## Limits

- User agents can be imitated, so the figures are an indication, not proof.
- Bots that do not identify themselves are not counted.
- The plugin does not block or allow any bot. That is the job of `robots.txt`.

## Uninstalling

Deleting the plugin removes its table, its settings and its block in `.htaccess`.

## Licence

TBE GEO is free software under the [GNU General Public License version 2 or later](https://www.gnu.org/licenses/old-licenses/gpl-2.0.html), the same licence as WordPress.

If you find a bug or want to suggest an improvement, please [open an issue](https://github.com/torresburriel-estudio/tbe-geo/issues).
