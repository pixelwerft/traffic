# Release Notes for Traffic

All notable changes to this project are documented in this file. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 1.4.0 - 2026-12-13

### Added
- Pro: the page of a bot has its own answer field (as the category, the page as usual, 403, notice, source note), so a
  bot that gets on your nerves is blocked right where you see it. Needs a site picked and the permission to manage
  the AI rules.
- Pro: the source note comes in variants – eleven examples in English and German, or your own, separated by a line
  `---`. A bot always gets the same variant on the same page, different pages get different ones, so a copier cannot
  filter out one sentence.
- Pro: a reference with the source note (`Ref. XXXX-XXXX`, or `{code}` where you want it): one for the whole Craft
  installation, the same on every site and page, unique enough that one web search shows every copy. Optionally
  hidden as well, in invisible characters that usually survive copy and paste.
- Pro: «Traces» shows the reference with a Google and Bing search, lists where source notes went (bot, page, first
  and last day, no IP), and tells whether a text pasted from another site carries the reference – visible or hidden.
- Pro: exceptions for the whole installation – a partner is let through on every site whatever the rules say, with a secret key in the header
  `X-Traffic-Key` or in a link (`?traffic_key=…`, for a chatbot fetching a pasted link), or by IP address or range.
  They are part of the Apache, Nginx and Cloudflare rules too, and each shows when it was last used and how often –
  also for visits the rules would have let through anyway.

- Request log (free, off by default): time, IP address, page, answer and user agent of every request of a bot or
  scraper tool, one file per day in `storage/logs/traffic-bots-<date>.log`, kept for a set number of days (30 by
  default). The page of a bot lists the newest 100; in Pro, an address becomes an exception with one click.

- Filters on the «AI» page and the page of a bot: a search (bot, vendor, service or page), a date range from/to with
  presets (this month, last month, last 90 days, this year) instead of the fixed ranges, and CSV export of the rows
  behind the figures. Links of older versions (`days=`) still work.
- Static caches: bots and visits from AI services skip Blitz's cache when Blitz serves through PHP
  (`staticCacheBypass`, on), so they are counted and the rules apply. **Settings → Static cache** gives the bypass
  patterns for Cache Booster and for Blitz's Apache and Nginx rewrite. The README explains what to watch for.

### Changed
- Every figure is free now: Lite shows all sites of the installation (AI page, widgets, sidebar) and flags bots that
  keep crawling although robots.txt disallows them. Pro is for the measures: rules, answers, traces, exceptions and
  server rules.
- The help text of «Apply the AI rules» names the new answers.
- «AI» page layout: the charts take three quarters of the width with «Visits referred by AI services» beside them,
  «Bots» spans the full width (vendor and rhythm on one line), and the tables below no longer overlap on narrow
  screens.

### Fixed
- The notice for a bot could be written into Cache Booster's static cache and then served to everybody on that
  page. Bot answers now tell Cache Booster to skip the request, as they already did for Blitz.

## 1.3.0 - 2026-12-11

### Added
- Scraper tools as a fourth category: the default user agents of general tools and libraries (python-requests,
  Python urllib, HTTPX, aiohttp, Scrapy, curl, Wget, Go, Colly, OkHttp, Apache HttpClient, node-fetch, axios, undici,
  Guzzle, libwww-perl, HTTrack, Headless Chrome, PhantomJS). Counted with time of day and rhythm like the AI bots,
  but apart from the AI totals. Requests from the server itself are not counted.
- Pro: a 403 for scraper tools, per category or per tool. They do not read robots.txt, so they never appear there; the
  server rules include them.
- Pro: two more answers to a bot, per category or per bot: «Notice instead of the page» (a copyright notice with a link
  to the original, for the bot and whoever runs it) and «Page with source note» (the page as usual, with a paragraph
  at the end of the main content that names the source – for the visitors of a site that copies it). Both texts can
  be changed per site, with placeholders; the examples come in the language of the site. Never cached, never shown to
  people visiting the site.

### Changed
- Pro: the switch «Block with 403» on the rules page is now the choice «Answer». Existing 403 rules are kept.

## 1.2.0 - 2026-12-11

### Added
- Time of day on the «AI» page and the page of each bot: requests per hour of the day by category, and a grid of
  weekday and hour. AI bots are now also counted per hour (from this version on, without pages).
- Rhythm per bot: regular around the same hour, all day long, or now and then – with the number of days it came. The
  page of a bot also shows its last request.
- The «AI» page splits the requests into automated ones (training, AI search) and ones triggered by people asking a
  chatbot (live fetch).

### Changed
- Hovering over a category (training, AI search, live fetch) explains what it means, on the «AI» page, the page of a
  bot and the rules page.

## 1.1.1 - 2026-12-11

### Changed
- The block in the sidebar of the edit screen shows the AI figures first and the Google Analytics figures below them.
- Without Google Analytics for a site, the sidebar block and the overview widget show the AI figures only, without a
  note. The widgets «Traffic report» and «Traffic ranking» are offered only once Google Analytics is set up.

## 1.1.0 - 2026-12-10

### Added
- Pro: the 403 rules of a site as Apache, Nginx and Cloudflare configuration on the rules page, to block AI bots in
  front of Craft – also for pages from a static cache or a CDN.
- The snippets carry the state of the rules. A control panel alert warns when the block in `web/.htaccess` is out of
  date, and saving changed 403 rules reminds you to copy the snippets again.

## 1.0.0 - 2026-12-09

### Added
- Editions: Lite (free) with AI watch, GA4 widgets and the sidebar block for the primary site; Pro with the AI
  rules (robots.txt, 403, the flag for bots that ignore robots.txt) and every site. AI requests are counted on every
  site in both editions, and switching editions keeps the AI rules.
- Google Analytics 4 through the Data API with a service account (no Google client library), cached reports, adapter
  interface for further sources, connection check in the settings and as `php craft traffic/ga4/check`.
- Dashboard widgets «Traffic overview», «Traffic report» (counter, line, bars, pie) and «Traffic ranking» (17 lists),
  each with its own site and date range, loaded after the dashboard.
- Page performance block in the sidebar of the edit screen of every published element with a URL: GA4 figures, trend,
  top sources, AI bots and visits from AI services. Per section and category group.
- Colour schemes, compact lists, slim bars; country flags.
- Visits from AI services according to GA4 on the «AI» page.
- AI watch: about 30 AI bots recognised by their user agent (training, AI search, live fetch), checked against the
  providers' own documentation, and visits referred by AI services (Referer, `utm_source`), counted per day, site,
  page and status code. No IP addresses, no cookies.
- «AI» page: requests per day and category, bots with the pages they read, most read pages, status codes, visits from
  AI services with their landing pages.
- AI rules per site, category and bot: disallow in robots.txt, block with 403. Stored in the database, so they can be
  changed on a live server. All off by default.
- robots.txt served by the plugin per site (base text, AI rules, optional link to the imprint), or the AI part via
  `{{ trafficAiRobots() }}`. Warning when a static `web/robots.txt` overrides it.
- Flag for bots that are disallowed in robots.txt but keep crawling.
- Permissions «View traffic data» and «Manage AI rules and robots.txt»; navigation item on demand.
- Translations: English, German.
- Compiled templates are cleared once after an update, so the control panel never shows pages of the version
  before.
