# Traffic for Craft CMS

[![Craft CMS](https://img.shields.io/badge/Craft%20CMS-%5E5.1-orange.svg)](https://craftcms.com/)
[![PHP](https://img.shields.io/badge/PHP-%3E%3D8.2-777bb4.svg)](https://php.net/)
[![License](https://img.shields.io/badge/license-Craft-blue.svg)](LICENSE.md)

Google Analytics 4 in the Craft control panel – dashboard widgets and the figures of every page right in its edit
screen – plus a clear view of how AI services use your site, and control over what they may do: which AI bots read
which pages, how many visitors come from ChatGPT, Perplexity and others, and robots.txt and 403 rules per bot and
category.

## Editions

| | Lite (free) | Pro (USD 19, then USD 5 per year for updates) |
| --- | --- | --- |
| AI watch: AI bots by category, visits from AI services, «AI» page, AI figures per page | ✓ | ✓ |
| Google Analytics 4 dashboard widgets | ✓ | ✓ |
| Page performance in the sidebar of the edit screen | ✓ | ✓ |
| Request log: time and IP address of each bot request | ✓ | ✓ |
| All sites of the installation | ✓ | ✓ |
| Flag for bots that ignore robots.txt | ✓ | ✓ |
| AI rules: robots.txt and an answer (403, copyright notice, source note) per bot and category | – | ✓ |
| Source notes in variants with a reference, «Traces» | – | ✓ |
| Exceptions for partners (key or IP address) | – | ✓ |
| Server rules for Apache, Nginx and Cloudflare | – | ✓ |

Every figure is free: Pro adds the measures, not the insight. Switching back to Lite keeps the AI rules in the
database; they are just no longer applied. Both editions can be tried for free on development and staging
environments.

## Google Analytics 4

- Reports from the **GA4 Data API** with a service account. No Google client library, no tracking code needed from the
  plugin – your site keeps its own GA4 snippet (or consent tool).
- **Dashboard widgets**, each with its own site and date range:
  - **Traffic overview** – users, sessions, views, engagement rate and session duration compared with the period
    before, users per day, and the AI figures with a link to the AI page
  - **Traffic report** – one metric as counter, line, bars or pie
  - **Traffic ranking** – top pages, entry pages, sources, referrals, search engines, campaigns, countries (with
    flags), regions, cities, languages, browsers, operating systems, devices, screen resolutions, new vs returning,
    downloads, key events
- **Page performance in the sidebar**: the edit screen of every published element with a URL (entries, categories,
  others) shows the AI bots that read the page and the visits AI services sent over the last 30 days, and below them
  its views, users, engagement, trend and top sources from GA4. Without GA4 the block shows the AI figures only.
  Loaded after the edit screen, so editing never waits for GA4. Choose the sections and category groups in the
  settings.
- Colour schemes, compact lists and slim bars.

### Setup

1. In Google Cloud, create a service account and enable the «Google Analytics Data API».
2. Download the service account's JSON key and store it outside the web root (or put the JSON into an environment
   variable).
3. In GA4, add the service account's email address as «Viewer» to the property.
4. In the plugin settings, set the key (e.g. `$TRAFFIC_GA4_CREDENTIALS`) and the property ID per site, then click
   «Check the connection» – or run `php craft traffic/ga4/check`.

Reports are cached (one hour by default).

## AI watch

- **AI bots** are recognised by their user agent, in three categories:
  - **Training** – automated: collects pages to train models (GPTBot, ClaudeBot, CCBot, Bytespider,
    Meta-ExternalAgent, …)
  - **AI search** – automated: builds the index AI answers are based on (OAI-SearchBot, Claude-SearchBot,
    PerplexityBot, …)
  - **Live fetch** – triggered by a person: fetches a page because someone asked a chatbot about it (ChatGPT-User,
    Claude-User, Perplexity-User, …)
  - **Scraper tools** – automated, purpose unknown: the default user agent of a general tool or library (python-requests,
    Scrapy, curl, Wget, Go-http-client, axios, Guzzle, Headless Chrome, …). Often used to copy content or data in
    bulk, but your own scripts, monitoring and cache warmers show up here too. Requests from the server itself are not
    counted. These tools do not read robots.txt; Pro answers them with a 403, a notice or a source note.

  Hovering over a category explains it.
- **Visits referred by AI services** are recognised by the Referer header or `utm_source` (chatgpt.com, perplexity.ai,
  claude.ai, gemini.google.com, copilot.microsoft.com and others).
- Everything is stored as **daily counters** per site, bot, page and status code, and as **hourly counters** per site
  and bot (without pages). No IP addresses, no cookies, no personal data.
- The **«AI» page** shows the requests per day and category, the split into automated requests and requests triggered
  by people, the **time of day** (a bar per hour and a grid of weekday and hour), every bot with its rhythm, the most
  read pages, the status codes bots get (e.g. 404s) and the visits from AI services with their landing pages.
- **Filters** on the «AI» page and the page of a bot: site, a search (bot, vendor, service or part of a path – «OpenAI»
  finds GPTBot, ChatGPT-User and OAI-SearchBot), a date range from/to with presets (this month, last month, last 90
  days, this year) and **CSV export** of the rows behind the figures (per day, site, bot or service, page and status
  code).
- The **rhythm** of a bot says whether it comes regularly around the same hour («Regular, mostly 04:00–05:00 – on 27 of
  30 days»), all day long or now and then. The page of a bot shows its time of day, rhythm, last request and the
  pages it read.
- Hours are counted from version 1.2.0 on; earlier requests are counted per day only.

## AI rules (Pro)

Per site, per category and per bot – stored in the database, so they can be changed on a live server where the project
config is locked:

- **Disallow in robots.txt** – asks the bot to stay away. Includes `Google-Extended` and `Applebot-Extended`, which
  refuse AI training without touching Google or Apple search.
- **Answer** – what a bot gets from Craft:
  - **The page as usual**
  - **Block (403)** – refuses the request.
  - **Notice instead of the page** – a short page saying the content is protected by copyright and may not be copied
    or used for AI, with a link to the original. Meant for the bot and whoever runs it.
  - **Page with source note** – the page as usual, with a plain paragraph at the end of the main content (`<main>`,
    else `<article>`, else `<body>`), e.g. «This text was copied from {domain}. Its publication on this platform was
    not authorized by {domain}. The original is available at {url}.» Whoever copies the page copies the note, and the
    visitors of the copying site read where the text comes from.

    The note comes in variants (eleven examples, or your own separated by a line `---`): a bot always gets the same
    one on the same page, different pages get different ones. A reference follows (`Ref. 4K7Q-92XM`, or `{code}`
    where you want it): one for the whole Craft installation, the same on every site and page and for good, so one
    web search shows every place a copied text turns up. Optionally the same reference is hidden in invisible
    characters as well. **Traffic → Traces** shows the reference with a Google and Bing search, lists where source
    notes went (bot, page, first and last day), and tells whether a text pasted from another site carries the
    reference, visible or hidden.

  The answer of a single bot can also be changed on its page (AI → bot), next to its figures.

  Both texts can be changed per site (placeholders `{domain}`, `{url}`, `{site}`, `{date}`, `{code}`); the examples come in the
  language of the site. People visiting the site never get either answer, and both are sent with
  `Cache-Control: no-store` (and Blitz and Cache Booster switched off for that request), so no cache keeps them.
  They work for requests that reach Craft – see [Static caches](#static-caches-blitz-cache-booster).
- **Request log** (free, off by default) – time, IP address, page, answer and user agent of every request of a bot or
  scraper tool, one file per day in `storage/logs/traffic-bots-<date>.log` next to Craft's logs, deleted after a set
  number of days (30 by default; also on Craft's garbage collection). The page of a bot shows the newest 100 requests.
  People visiting the site are never logged. IP addresses are personal data, so mention the log in the privacy policy.
- **Exceptions** – let a partner through whatever the rules say, on every site of the installation: with a secret key the plugin makes (sent in the
  header `X-Traffic-Key`, or added to a link as `?traffic_key=…`) or by IP address or range (`203.0.113.0/24`, IPv6
  too). A user agent alone proves nothing, so neither relies on it. The exceptions are part of the Apache, Nginx and
  Cloudflare rules. The rules page shows when each was last used and how often, and the request log names it – also
  for visits the rules would have let through anyway, so you see every visit of the partner.
  The link is for fetchers whose headers only their vendor controls, such as a chatbot fetching a link pasted into
  it. Such a key ends up in chat histories and server logs, so give it an exception of its own and remove it when it
  has leaked. It only gets a bot past the 403, the notice and the source note: robots.txt is read without the key, so
  a disallow there still applies, and a link the bot follows from the page no longer carries it.
- **«Disallowed, but still crawling»** – the AI page flags bots that keep coming although robots.txt disallows them.

The plugin can serve `/robots.txt` for a site (a base text plus the AI rules, with an optional comment linking to the
imprint). Sites that build robots.txt themselves add the AI part with `{{ trafficAiRobots() }}`. A static
`web/robots.txt` wins over Craft; the rules page warns about it.

Everything is off until someone switches it on. Search engines are never affected.

### Block on the server

The 403 rules of a site are also shown as configuration for the web server or the CDN in front of Craft, ready to
copy: an Apache block for `.htaccess`, an Nginx `map` with two lines for the server block, and an expression for a
Cloudflare WAF custom rule. Blocking there also covers pages from a static cache or a CDN and costs no PHP. The
snippets are built from the saved rules, so copy them again after a change; requests blocked there are not counted by
Traffic. `/robots.txt` stays open in all of them.

Each snippet carries the state of the rules (e.g. `rules 24682573`): in its first line for Apache and Nginx, in the
rule name for Cloudflare. Traffic reads `web/.htaccess` and warns on every control panel page when the block there no
longer matches the rules. After saving changed 403 rules, the rules page reminds you to copy the snippets again – the
plugin cannot see the Nginx or Cloudflare configuration.

### Limits

- User agents can be faked. A bot that ignores robots.txt may also hide who it is.
- AI browsers and agents that act in a normal browser look like human visitors.
- Pages answered by a cache or CDN never reach Craft – they are neither counted nor blocked by the plugin, unless
  bots are sent past the cache ([Static caches](#static-caches-blitz-cache-booster)). The server rules above block them
  in front of Craft.


## Static caches (Blitz, Cache Booster)

Traffic sees a request only when it reaches Craft. A static cache answers most pages without Craft – that is its
point – so those requests are neither counted nor answered by the AI rules. Bots can be sent past the cache: they
then get a page rendered by Craft (counted, with the answer of the rules), and people keep getting the cached copy.

| Setup | Without anything else | What to do |
|---|---|---|
| Blitz, cached pages served through PHP (no server rewrite) | handled | Nothing: `staticCacheBypass` (on by default) tells Blitz to skip its cache for bots and visits from AI services |
| Blitz with the server rewrite (`.htaccess` / Nginx) | not counted | Add the conditions from **Settings → Traffic → Static cache** to Blitz's rewrite |
| Cache Booster | not counted | Add the `bypass*` settings from the same place to `config/cache-booster.php`, run `php craft cache-booster/cache/rules` and update the server rules |
| CDN or proxy that caches HTML (Cloudflare «Cache Everything», Varnish) | not counted | A cache rule that bypasses the cache for the same user agents, or block there with the Cloudflare rule of Traffic Pro |

The patterns are built from the bots and AI services the installed version knows: copy them again after an update.

**What a developer should know**

- **Bot answers never end up in a cache.** The notice and pages with the source note are sent with
  `Cache-Control: no-store, private`, Blitz is switched off for the request, and Cache Booster is told to skip it
  (Cache Booster writes every 200 page of a guest and does not read `Cache-Control`). A 403 is never cached. A CDN
  rule that overrides `Cache-Control` for HTML (an edge TTL for everything) would still keep them: exclude the bots
  there, or let the CDN respect the origin's headers.
- **Order of the server rules:** the 403 block of Traffic Pro first, then the static cache rules, then Craft's
  rewrite. Blocked bots are then stopped before the cache answers them.
- **Cost:** with the bypass, every bot request is rendered by PHP. Bots that come in bulk are cheaper blocked on the
  server than counted.
- **Visits from AI services:** the bypass covers the landing page (the Referer header of chatgpt.com, perplexity.ai …
  or `utm_source=chatgpt.com`); the pages after it come from the cache as usual. Only landing pages are counted
  anyway. Without the bypass, Google Analytics (see above) still sees those visits, where consent allows it.
- **Cache warmers are not counted.** Blitz's local generator makes no HTTP requests, Cache Booster refreshes with its
  own user agent, and a scraper tool (Guzzle, curl …) from the server itself is the site's own job. Warmers on
  another machine with such a user agent are counted as scraper tools.
- **Templates:** per-visitor or per-bot output must not be rendered into a cached page. If you build your own output
  for bots, switch the cache off for that request as Traffic does (`{% do craft.cacheBooster.skip() %}`, or
  `{% do craft.blitz.options({ cachingEnabled: false }) %}`).
- **Testing:** `curl -A "GPTBot" -I https://example.com/` should not carry the cache's header (Cache Booster:
  `X-Cache-Booster: HIT`; Blitz: the `Served by Blitz` comment in the HTML), and the request shows up on the AI page.


## Permissions

- **View traffic data** – the plugin's pages and widgets, and the item in the navigation
- **Manage AI rules and robots.txt**

The item in the navigation is off by default (setting «Show in the navigation»).

## Requirements

- Craft CMS 5.1 or later
- PHP 8.2 or later
- MySQL, MariaDB or PostgreSQL

## Installation

```bash
composer require pixelwerft/traffic
php craft plugin/install traffic
```

## Settings

All settings can be set in `config/traffic.php`:

```php
return [
    'showInNav' => false,
    'aiWatch' => true,      // count AI bots
    'aiReferrals' => true,  // count visits referred by AI services
    'aiControl' => true,    // apply the AI rules (all rules are off by default)
    'requestLog' => false,  // log each bot request with time and IP address to storage/logs
    'requestLogDays' => 30, // days the request log is kept
    'staticCacheBypass' => true, // bots and visits from AI services skip Blitz's cache when Blitz serves through PHP
    'ga4Credentials' => '$TRAFFIC_GA4_CREDENTIALS', // path to the JSON key, or the JSON itself
    'ga4PropertyIds' => ['default' => '$GA4_PROPERTY_ID'], // per site handle
    'cacheDuration' => 3600,
    'sidebarSources' => ['*'], // or ['section:<uid>', 'group:<uid>']
    'colourScheme' => 'blue', // blue, ocean, forest, sunset, mono
    'compact' => false,
    'slimBars' => false,
];
```

## Licence

Traffic is licensed under the [Craft License](LICENSE.md). Pro is bought in the Plugin Store in the control panel.

## Support

Questions and issues: [GitHub issues](https://github.com/pixelwerft/traffic/issues) or ahoi@pixelwerft.ch.

---

Made by [pixelwerft](https://pixelwerft.ch).
