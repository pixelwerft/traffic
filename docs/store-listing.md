# Plugin Store listing

What goes into the form in the Craft Console (*Plugin Store → Plugins → Add a plugin*). The Console reads most of it
from `composer.json`; descriptions and URLs are not synced again afterwards, so change them in the Console too.

| Field | Value |
| --- | --- |
| Repository | `https://github.com/pixelwerft/traffic` |
| Name | Traffic |
| Package name | `pixelwerft/traffic` |
| Handle | `traffic` |
| License | Craft License (`"license": "proprietary"` in `composer.json`; recommended for commercial plugins) |
| Editions | Lite (free), Pro (USD 19, renewal USD 5 per year) |
| Documentation URL | `https://github.com/pixelwerft/traffic/blob/main/README.md` |
| Changelog | `CHANGELOG.md` |
| Icon | `src/icon.svg` |
| Screenshots | `docs/screenshots/dashboard.png`, `ai.png`, `ai-bot.png`, `rules.png`, `sidebar.png` (made-up data) |
| Keywords | analytics, google analytics, ga4, ai, ai crawler, bots, robots.txt, chatgpt, llm, seo |
| Categories | pick what fits best in the form, e.g. analytics, SEO, security |

## Editions

| | Lite | Pro |
| --- | --- | --- |
| Price | Free | USD 19, then USD 5 per year for updates |
| **AI watch** – AI bots by category, visits from AI services, «AI» page, AI figures per page | ✓ | ✓ |
| **Google Analytics 4** – dashboard widgets (overview, report, ranking) | ✓ | ✓ |
| **Page performance** in the sidebar of the edit screen | ✓ | ✓ |
| **Request log** – time and IP address of each bot request (off by default) | ✓ | ✓ |
| Colour schemes, navigation item on demand, permissions | ✓ | ✓ |
| **All sites** of the installation (multi-site analytics) | ✓ | ✓ |
| Flag for bots that ignore robots.txt | ✓ | ✓ |
| **AI control** – robots.txt, 403, copyright notice or source note per bot and category, robots.txt served by the plugin | – | ✓ |
| **Traces** – source notes in variants with a reference that shows where a copy came from | – | ✓ |
| **Exceptions** – let partners through with a secret key or by IP address | – | ✓ |
| **Server rules** – the 403 rules for Apache, Nginx and Cloudflare, also for cached pages | – | ✓ |

Every figure is free. Pro adds the measures against bots and scrapers.

## Short description

See which AI bots read your site and what visitors AI answers send you – next to your Google Analytics 4 figures.

## Long description

Traffic puts Google Analytics 4 into the Craft control panel and shows how AI services use your site: which AI bots
read which pages, and how many visitors come from ChatGPT, Perplexity, Claude, Gemini and Copilot. Pro lets you decide
what AI bots may do – per bot and per category, in robots.txt and with a 403.

### Lite (free)

- **AI watch** – AI bots recognised in three categories: training (GPTBot, ClaudeBot, CCBot, Bytespider, …), AI search
  (OAI-SearchBot, Claude-SearchBot, PerplexityBot, …) and live fetches for a user's question (ChatGPT-User,
  Claude-User, Perplexity-User, …), plus general scraper tools (python-requests, Scrapy, curl, Headless Chrome, …).
  Counted per day, page and status code – no IP addresses, no cookies.
- **When bots come** – time of day, weekday and hour, and the rhythm of each bot (regular around the same hour, all day
  long, now and then).
- **Visits from AI services** – from the Referer header and `utm_source`, and as Google Analytics sees them.
- **«AI» page** – requests per day and category, every bot with the pages it read, the most read pages, status codes.
- **Google Analytics 4** – dashboard widgets: overview with the period before, a report as counter, line, bars or pie,
  and 17 ranked lists (top pages, sources, search engines, countries, devices, downloads, key events, …).
- **Page performance in the edit screen** – views, users, engagement, trend and top sources of the page, plus the AI
  bots that read it. For entries, categories and every element with a URL.
- **Request log** – optional: time, IP address, page, answer and user agent of every bot request, in
  `storage/logs`, deleted after a set number of days. The newest requests show on the page of each bot.
- **Every site** of the installation, and bots that ignore robots.txt are flagged.

### Pro

- **AI control** – disallow AI bots in robots.txt, and answer them with a 403, a copyright notice or the page with a
  source note, per bot and per category, per site – also right on the page of a bot. Refuse AI training without
  leaving Google or Apple search (`Google-Extended`, `Applebot-Extended`). Rules are kept in the database, so they can
  be changed on a live server.
- **Traces** – source notes in variants and with a reference (visible and hidden); paste a text from another site and
  see which bot fetched which page, and when.
- **Exceptions** – let a partner through whatever the rules say, with a secret key in a header or by IP address.
- **Block on the server** – the 403 rules as Apache, Nginx and Cloudflare configuration, so cached pages are covered too.
- **robots.txt** served by the plugin, or the AI part in your own template with `{{ trafficAiRobots() }}`.

### Honest limits

User agents can be faked; AI browsers look like normal visitors; pages answered by a cache or CDN never reach Craft.
The reliable place to block is the CDN or firewall in front of the site – Traffic covers the requests that reach Craft.

### Requirements

Craft CMS 5.1 or later, PHP 8.2 or later, MySQL, MariaDB or PostgreSQL. A Google Cloud service account for the GA4
reports.

## Before the plugin shows up in the store

1. Ask Pixel & Tonic before adding editions (their docs ask plugin developers to get in touch first).
   A plugin submitted as free cannot become commercial later, but it may get a commercial edition as long as the free
   edition keeps its crucial features. Submitting with both editions from the start is still the clearer way.
2. ~~Switch the licence to the Craft License~~ (done).
3. ~~Build the editions in the code~~ (done).
4. Push the code to the GitHub repository (the Console cannot load an empty repository).
5. Add the plugin in the Console, set the edition prices and submit it for approval.
6. Tag the release (`v1.0.0`) and push the tag; the heading in `CHANGELOG.md` must be `## 1.0.0 - YYYY-MM-DD`.
