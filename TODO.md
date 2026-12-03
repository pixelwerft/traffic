# TODO

Tactical inbox. Strategic view: [ROADMAP.md](ROADMAP.md).

## Open

### Before 1.0.0

- [ ] Verify the current user agents with each provider before building the bot list
- [ ] Check which GA4 Data API dimensions exist for downloads, screen resolutions and exit pages
- [ ] Match GA4 page paths to element URLs (language prefixes, trailing slashes)
- [ ] Check the licences of the flag and browser / OS logo sets
- [ ] Legal review of the legal text suggestions (de, fr, it, en)
- [ ] Decide the release channel: Plugin Store at 1.0.0 or private first
- [ ] Test in throwaway DDEV installs (MySQL, MariaDB, PostgreSQL)

### Deferred to 1.x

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
