# Roadmap

Strategic view by version. Tactical inbox and deferred items: [TODO.md](TODO.md).

## 1.0.0 — planned

Free Craft 5 plugin: Google Analytics 4 reports in the control panel, plus watching and controlling how AI services access the site.

### Base

- Settings, install migration, translations (en, de)
- Permissions: view data and widgets; manage AI rules
- Control panel navigation on demand: a setting shows the nav item (off by default). When on, it is visible to user groups with the view permission. When off, the pages are reachable from the dashboard widgets
- Multi-site: GA4 property and measurement ID per site

### Google Analytics 4

- GA4 Data API with a service account, without the Google client library
- Cached responses; empty results instead of errors when GA4 is unreachable
- Adapter interface, so further sources can be added later
- Connection check in the settings and as a console command

### Dashboard widgets

- Overview: users, sessions, views, engagement, compared with the previous period
- Report: one metric as counter, bar, pie or line chart
- Ranked list with presets: top pages, sources, referrals, search engines, countries, cities, regions, browsers, operating systems, devices, screen resolutions, entry pages, downloads, campaigns, key events, new vs returning
- Date range per widget
- Colour schemes, compact density, slim bars
- Country flags and browser / OS logos as local SVG files

### Page performance in the sidebar

- Block in the right-hand sidebar of the edit screen for every element with a public URL: entries, categories and other element types
- Shown only when the element is live and has a URL
- GA4 figures for that URL: users, views, engagement, trend, top sources
- AI figures for that URL: which bots read it, visits referred by AI services
- Loaded after the edit screen, so a slow GA4 response never blocks editing
- On or off per section and category group; visible to users with the view permission

### AI watch

- Server-side detection by user agent: a maintained list of about 25 bots in three categories (training, AI search, live fetch for a user's question)
- Visits referred by AI services, from the Referer header and `utm_source` (chatgpt.com, perplexity.ai, claude.ai, gemini.google.com, copilot.microsoft.com)
- The same referrals from GA4 sources
- Daily counters per site, bot, path and status code; no IP addresses, no cookies
- Control panel section «AI»: trend, per bot and category, top pages per bot, status codes

### AI control

- Rules per bot and category, per site, stored in the database so they can be changed on production
- robots.txt generated from the same rules, or via a Twig function
  - free base text and an optional comment linking to the imprint
  - robots-only tokens such as `Google-Extended` and `Applebot-Extended` block AI training without touching search
  - warning when a static `web/robots.txt` overrides it
- 403 for blocked bots on requests that reach Craft
- Signal when a bot is disallowed in robots.txt but keeps crawling
- Documented limits: user agents can be faked, AI browsers look like normal browsers, cached pages never reach Craft. The hard block layer is the CDN or WAF

### Legal text suggestions

- Imprint clause on automated access and AI training (search engines exempt, conditions for a permission) and a privacy policy paragraph, in de, fr, it and en
- Texts follow the active settings, e.g. the retention period
- Preview with copy buttons in the control panel, optional Twig output
- Marked as suggestions, without legal guarantee

## 1.x — next

Candidates, not committed. Details in [TODO.md](TODO.md).

- Realtime widget, country drilldown, exit pages, «open in GA4» links
- GA4 snippet injection, Twig variable, MCP tools
- AI dashboard widgets, cleanup of old counters
- Protected paths (e.g. `/api/*`) and an opt-in access log for them
- Authenticity check of bots (reverse DNS, published IP ranges)

## Ideas

- Pixel for cached pages, to count visitors referred by AI services
- Detecting recurring access patterns (same client at the same time every day)
- Adapters for Plausible, Matomo, Fathom, Umami
- Control panel translations fr, it
- Craft 6

## Not planned

- Browser versions (GA4 reports browsers without versions)
- llms.txt and Markdown for bots (covered by other plugins)
- A field for labelling AI-generated content (a Craft lightswitch field does the job)
