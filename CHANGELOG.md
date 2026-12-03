# Release Notes for Traffic

All notable changes to this project are documented in this file. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## Unreleased

### Added
- AI watch: AI bots recognised by their user agent (training, AI search, live fetch) and visits referred by AI
  services (Referer, `utm_source`), counted per day, site, page and status code. No IP addresses, no cookies.
- «AI» page: requests per day and category, bots with the pages they read, most read pages, status codes, visits from
  AI services with their landing pages.
- AI rules per site, category and bot: disallow in robots.txt, block with 403. Stored in the database, so they can be
  changed on a live server. All off by default.
- robots.txt served by the plugin per site (base text, AI rules, optional link to the imprint), or the AI part via
  `{{ trafficAiRobots() }}`. Warning when a static `web/robots.txt` overrides it.
- Flag for bots that are disallowed in robots.txt but keep crawling.
- Suggested legal texts (imprint clause on automated access and AI training, privacy policy paragraph) in German,
  French, Italian and English.
- Permissions «View traffic data» and «Manage AI rules and robots.txt»; navigation item on demand.
- Translations: English, German.
