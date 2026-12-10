# Concept: connecting GA4 with «Sign in with Google»

Status: idea, not decided. Researched 2026-12-10.

Today Traffic reads GA4 with a service account: the user creates a JSON key in Google Cloud and adds the service
account as a user of the GA4 property. Robust, but too technical for many site owners. This note looks at an OAuth
connection («Sign in with Google» in the control panel) as a second way.

## Options

| | For the user | For pixelwerft |
| --- | --- | --- |
| **Service account** (today) | Create a key in Google Cloud, add the account to GA4 | Nothing |
| **A: own OAuth client** | Create an OAuth client in Google Cloud, enter ID and secret, then click «Connect» | Little; what other Craft analytics plugins do |
| **B: central pixelwerft app** | Click «Connect with Google», pick the property | Google verification, a relay service on pixelwerft.ch |

A is hardly easier than the service account. Only B removes the Google Cloud step.

## What B needs

### Google verification

- Scope: `https://www.googleapis.com/auth/analytics.readonly` («See and download your Google Analytics data»), the
  narrowest scope for the Data API.
- It is most likely a **sensitive** scope (to confirm in the OAuth consent screen of the Cloud project, where sensitive
  scopes are marked). Sensitive scopes need Google's verification before the app is public: privacy policy, verified
  domain, a justification per scope and why a narrower one does not do, often a demo video. Google names 3 to 5
  business days, its FAQ up to 10.
- Without verification: an «unverified app» warning, and at most **100 users** over the lifetime of the project. The cap
  cannot be reset. Fine for testing, not for a Plugin Store release.
- Testing mode: only listed test users (max. 100), refresh tokens expire after 7 days.

### Relay service

- Google compares redirect URIs exactly; no wildcards. Every Craft site has its own URL, so the app cannot redirect to
  the sites directly. A fixed endpoint on pixelwerft.ch receives the redirect and passes the result back to the site.
- The client secret of the central app must not ship in the plugin (the code is public). So the relay also has to do
  the code exchange **and every token refresh** (access tokens last one hour). Each connected site calls the relay about
  once an hour while the control panel shows GA4 figures.
- Only tokens pass the relay; the analytics data goes straight from Google to the site. The relay stores nothing but a
  site registration.
- Google Site Kit (WordPress) works this way: a central service holds the OAuth client, sites register with their own
  credentials, the service hands out tokens only to verified users of a site.

### Flow

1. Control panel: «Connect with Google». The site registers with the relay once (site ID + secret, stored in the site's
   database) and gets a one-time state.
2. Redirect to Google with the relay as `redirect_uri`, scope `analytics.readonly`, `access_type=offline`.
3. Google → relay: the relay exchanges the code, keeps the refresh token encrypted per site (or hands it to the site
   encrypted with the site secret), and redirects back to the site with the state.
4. The site lists the GA4 properties the account can see (Admin API) and the user picks one.
5. Later requests: the site asks the relay for a fresh access token with its site credentials, then calls the Data API
   itself.

## Risks

- **Dependency:** if the relay is down, GA4 figures stop after at most an hour. Needs monitoring and a clear message in
  the control panel. The service account way keeps working without pixelwerft.
- **Personal account:** the connection belongs to the Google account of one person. If they leave or revoke access, the
  figures stop. The service account does not have this problem; agencies should keep using it.
- **Operations and privacy:** pixelwerft runs a service that holds refresh tokens of client sites. Needs a privacy
  policy for the app, encryption at rest, a way to revoke, and an entry in the processing records.
- **Verification upkeep:** Google may review the app again, e.g. after scope changes.

## Estimate

- Plugin side (connect button, property picker, token handling, fall back to the service account): about 2 days.
- Relay (small PHP or serverless service, registration, exchange, refresh, revoke, monitoring): about 2 to 3 days.
- Google verification: paperwork plus waiting time, 1 to 3 weeks in total.

## Recommendation

Keep the service account as the main way. Build B only if setup is a real hurdle for buyers – watch support requests
after the launch first. Skip A: it is not easier than the service account.

## Sources

- Google: [Sensitive scope verification](https://developers.google.com/identity/protocols/oauth2/production-readiness/sensitive-scope-verification)
- Google: [Manage app audience (100-user cap, testing)](https://support.google.com/cloud/answer/15549945?hl=en)
- Google: [Unverified apps](https://support.google.com/cloud/answer/7454865?hl=en)
- Google: [OAuth 2.0 scopes](https://developers.google.com/identity/protocols/oauth2/scopes/)
- WorkOS: [Google OAuth's strict redirect URI matching](https://workos.com/blog/google-oauths-strict-redirect-uri-matching)
- Felix Arntz (Site Kit): [Accessing APIs using OAuth on the federated WordPress web](https://www.slideshare.net/slideshow/accessing-apis-using-oauth-on-the-federated-wordpress-web/249141318)
- Dukt Analytics: [changelog with oauthClientId / oauthClientSecret](https://plugins.craftcms.com/analytics/changelog)
- Verbb Metrix: [Google Analytics provider setup](https://verbb.io/craft-plugins/metrix/docs/providers/google-analytics)
