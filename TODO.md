# TODO

Tactical inbox. Strategic view: [ROADMAP.md](ROADMAP.md).

## Open

### Before 1.0.0

- [ ] Editions Standard (free) and Pro (USD 19, renewal USD 5 per year): `editions()` in the plugin class, Pro checks for AI control (rules page, robots.txt route, 403, `trafficAiRobots()`, «ignores robots.txt» flag) and for sites other than the primary one; upgrade hints in Standard. Edition handles `standard` and `pro` (`standard` is what Craft already stores for plugins without editions, so existing installs stay on it). Ask Pixel & Tonic first (editions). A free plugin may get a commercial edition later, as long as the free edition keeps its crucial features; still submit with both editions. Switching editions must never lose data (rules stay in the database, Standard only stops applying them). Listing: `docs/store-listing.md`
- [ ] Licence: MIT → Craft License (`LICENSE.md` with «pixelwerft GmbH», `"license": "proprietary"` in `composer.json`, README badge and text)
- [ ] Screenshots for the store: AI page, AI rules, sidebar block, dashboard widgets
- [ ] Verify the current user agents with each provider before building the bot list
- [ ] Check which GA4 Data API dimensions exist for downloads, screen resolutions and exit pages
- [ ] Match GA4 page paths to element URLs (language prefixes, trailing slashes)
- [ ] Test GA4 with a real property: overview, report, ranking presets (downloads: `fileName`, key events), sidebar block, AI referrals from GA4
- [ ] Browser and OS logos: left out for now (trademarks of their owners). Decide whether to add neutral icons
- [ ] Decide the release channel: Plugin Store at 1.0.0 or private first
- [ ] Test in throwaway DDEV installs (MySQL, MariaDB, PostgreSQL)

### Deferred to 1.x

- [ ] Fourth category «SEO bots» (AhrefsBot, SemrushBot, MJ12bot, DotBot, BLEXBot, PetalBot, DataForSeoBot, rogerbot): same detection, counting, robots.txt and 403 as the AI bots
- [ ] Legal text suggestions (on branch `feature/legal-texts`): merge when wanted, legal review of de, fr, it, en before release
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
- [ ] Access log for protected paths: time, path, user agent, shortened IP, status; kept 30 days; opt-in. Shows scrapers that do not identify as bots
- [ ] Authenticity check of bots: reverse DNS and published IP ranges

## Done

- [x] AI watch, AI rules with robots.txt and 403, signal for bots that ignore robots.txt
- [x] GA4 connection with service account, connection check (settings and console), AI referrals from GA4
- [x] Page performance block in the sidebar (entries, categories, other elements with a URL)
- [x] Dashboard widgets: overview, report, ranking with presets; date range per widget; colour schemes, compact, slim bars; country flags (emoji, no image files)
- [x] Navigation item on demand with its own permission
- [x] Tested in a throwaway DDEV install (MariaDB): counting, 404, 403, robots.txt, rules form, every CP page, widgets, sidebar block, GA4 error handling
