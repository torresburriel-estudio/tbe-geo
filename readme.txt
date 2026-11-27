=== TBE GEO ===
Contributors: torresburriel
Tags: ai, llm, markdown, crawlers, geo
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

See which AI crawlers and assistants read your website, and give them a clean Markdown version of every post and page.

== Description ==

* Counts the visits of AI crawlers and assistants (OpenAI, Anthropic, Perplexity, Google, Meta, Apple and others), grouped by purpose: model training, AI search and asked by a person.
* Report in Tools, AI visits: totals, bots, most visited pages, Markdown visits and visits by day.
* Counts visits to static files such as llms.txt, with a small block in .htaccess that only affects AI bots.
* Markdown version of every post and page at its address ending in .md, announced in the head of the HTML page.
* No cookies, no IP addresses, no personal data.

Made by Torresburriel Estudio, a user experience consultancy based in Zaragoza, Spain.

== Installation ==

1. Upload the zip in Plugins, Add New Plugin, Upload Plugin, and activate it.
2. Go to Tools, AI visits, Settings, and save your choices.

== Frequently Asked Questions ==

= Does it block AI bots? =

No. It only counts them. Use robots.txt to block them.

= Why are some visits missing? =

Page caches can serve pages before plugins load. With WP Super Cache, add the bot names to Rejected User Agents. The plugin tells you which ones are missing.

== Changelog ==

= 1.0.0 =
* First release.
