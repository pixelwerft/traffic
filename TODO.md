# TODO

Tactical inbox. Strategic view: [ROADMAP.md](ROADMAP.md).

## Open

### Next

- [ ] Test the Cloudflare expression of the server rules in a real zone (Apache and Nginx tested with real servers)
- [ ] Check which GA4 Data API dimensions exist for downloads, screen resolutions and exit pages
- [ ] Match GA4 page paths to element URLs (language prefixes, trailing slashes)
- [ ] Test GA4 with a real property: overview, report, ranking presets (downloads: `fileName`, key events), sidebar block, AI referrals from GA4
- [ ] Browser and OS logos: left out for now (trademarks of their owners). Decide whether to add neutral icons

### Scraping protection (next release)

- [ ] Cloudflare: check the exception parts of the expression (header `any(...)`, `ip.src in {...}`) in a real zone
- [ ] Nginx: check the snippet with exceptions in a real Nginx (Apache is checked)

- [ ] Legal basis in the example texts of the notice and the source note: Art. 2/10 URG, Art. 5 lit. c UWG (BGE 131 III 384), TDM reservation Art. 4(3) DSM directive / § 44b(3) UrhG, Art. 53(1)(c) AI Act. Mind Art. 24d URG (research). Draft texts are ready; legal review before they become the defaults; EU variant for German sites
- [x] Several source notes, separated by `---`; the variant follows from bot and page (stable for one scraper, different across the site)
- [x] Placeholder `{code}`: a unique, harmless-looking reference per bot, page and day; optional invisible copy in zero-width characters
- [x] Traces: every issued code with bot, page and date (no IP); list with a search link per code; a check field that finds visible or invisible codes in pasted text and names the origin
- [x] Exceptions: let a partner through (secret header token, IP/CIDR list), also in the exported server rules

### Deferred to 1.x

- [ ] Fourth category «SEO bots» (AhrefsBot, SemrushBot, MJ12bot, DotBot, BLEXBot, PetalBot, DataForSeoBot, rogerbot): same detection, counting, robots.txt and 403 as the AI bots
- [ ] Legal text suggestions (on branch `feature/legal-texts`): merge when wanted, legal review of de, fr, it, en before release
- [ ] GA4 connection with «Sign in with Google» through a central pixelwerft app and relay: see `docs/ga4-oauth-concept.md`. Decide after watching support requests
- [ ] Realtime widget: active users plus top pages, countries and devices of the last 30 minutes
- [ ] Country drilldown (country → cities and regions)
- [ ] Exit pages, if the GA4 Data API offers a dimension
- [ ] «Open in GA4» links
- [ ] GA4 snippet injection: off by default, skipped in devMode and previews, optional Consent Mode default «denied»
- [ ] Twig variable `craft.traffic`
- [ ] MCP tools for Craft 5.12+ (read-only)
- [ ] AI dashboard widgets
- [ ] Cleanup of old AI counters (default 13 months). Early in 1.x, the table grows every day
- [ ] Protected paths: 403 and `no-store` for paths such as `/api/*`. `no-store` helps only if the hosting cache honours it
- [ ] Access log for protected paths: time, path, user agent, shortened IP, status; kept 30 days; opt-in. Shows scrapers that do not identify as bots (browser user agent): many pages in a short time, same hour every day, HTML only without assets
- [ ] Authenticity check of bots: reverse DNS and published IP ranges

## Done

- [x] Plugin Store approval: listed on plugins.craftcms.com/traffic with Lite and Pro (2026-12-10)
- [x] Server rules (Pro): the 403 rules as Apache, Nginx and Cloudflare configuration on the rules page, with the state of the rules in each snippet and a warning for an outdated `web/.htaccess` (1.1.0)
- [x] Editions Lite (free) and Pro (USD 19, renewal USD 5 per year): `editions()`, Pro checks for AI control (rules page, robots.txt route, 403, `trafficAiRobots()`, «ignores robots.txt» flag) and for sites other than the primary one, Pro notes in Lite. Switching editions keeps the data
- [x] Licence: Craft License (`LICENSE.md`, `"license": "proprietary"`, README)
- [x] Screenshots for the store with made-up data: `docs/screenshots/` (dashboard, AI page, bot, AI rules, sidebar block)
- [x] Bot list checked against the providers' own documentation (December 2026): categories corrected, Mistral, Meta, Amazon and Google agents added, undocumented tokens removed
- [x] Compiled templates cleared once after an update (same fix as Data Keeper 1.6.1)
- [x] Tested in throwaway DDEV installs with MariaDB 10.11, MySQL 8.0 and PostgreSQL 16, Lite and Pro: counting, reports, rules, robots.txt, 403, control panel pages (fixed counting on PostgreSQL)
- [x] AI watch, AI rules with robots.txt and 403, signal for bots that ignore robots.txt
- [x] GA4 connection with service account, connection check (settings and console), AI referrals from GA4
- [x] Page performance block in the sidebar (entries, categories, other elements with a URL)
- [x] Dashboard widgets: overview, report, ranking with presets; date range per widget; colour schemes, compact, slim bars; country flags (emoji, no image files)
- [x] Navigation item on demand with its own permission
- [x] Tested in a throwaway DDEV install (MariaDB): counting, 404, 403, robots.txt, rules form, every CP page, widgets, sidebar block, GA4 error handling
