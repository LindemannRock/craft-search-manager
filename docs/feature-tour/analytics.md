# Analytics

See exactly what your visitors search for, where they come up empty, and how fast results come back. Search Manager tracks every query and turns it into an analytics dashboard — no separate analytics service required.

The eight-tab analytics workspace, analytics collection, and dashboard widgets require Pro. Standard keeps analytics-data export and permanent purge available from the Utilities page so retained data can still be managed after a downgrade.

## What you'll use it for

- See top and trending queries, and how search volume changes over time
- Find zero-result content gaps — searches that came up empty, clustered by similarity
- Track performance: cache hit rate, response times, fastest and slowest queries
- Break down traffic by device, browser, OS, and (optionally) geography
- Export any section as CSV, JSON, or Excel

## View your analytics (Pro)

Go to **Search Manager > Analytics**. Analytics is on by default — toggle it in the CP under Search Manager > Settings > Analytics, or set `enableAnalytics` in config. The dashboard is organized into tabs:

Every report, count, export, and row action is limited to sites the current user can edit. Administrators retain all-site access; a user with no editable sites sees no analytics rows and cannot delete any.

### Overview

Summary statistics and trends:
- Total searches, hits vs. zero-hit split, and success rate
- Search trends over time
- Intent and source breakdown charts
- Top queries
- **API Key Usage** — searches grouped by the API key that made them, with each key's share of traffic. Only shown when there is keyed traffic (see [API key attribution](#api-key-attribution) below)

### Recent searches

Detailed log of individual searches with columns for:
- Date, query, site, hits
- Rules, synonyms, redirect-rule matches, and promotions
- Source, device, location
- Filterable and exportable

### Query rules

Only shown when query rules exist:
- Top triggered rules and frequency
- Rules by action type
- Queries that triggered each rule

### Promotions

Only shown when promotions exist:
- Top promoted elements and impression counts
- Impressions by position
- Queries that triggered promotions

### Content gaps

Identifies searches that returned no results:
- Zero-hit query clusters (grouped by similarity)
- Recent failed queries
- Helps you identify missing content

### Performance

Cache and speed metrics:
- Cache hit rate
- Response time trends
- Fastest and slowest queries

### Traffic & devices

Visitor breakdown:
- Device type (desktop, mobile, tablet)
- Browser distribution
- Operating system distribution
- Peak search hours

### Geographic

Only shown when geo-detection is enabled:
- Country breakdown
- City breakdown
- Regional search patterns

### Recover from a report error

Each analytics panel loads independently. If one request fails, that panel shows an error with **Retry** while panels that loaded successfully remain available. Select **Retry** to reload only the failed panel. Changing the site or date range starts a fresh set of requests, and a slower response from the previous selection cannot overwrite the newer report.

If retrying continues to fail, confirm the browser session is still active, check that the user can edit the selected site, and review the Search Manager logs for the failed analytics request.

## What gets tracked

Every search records:

| Data | Description |
|------|-------------|
| Query | The search terms |
| Hits | Backend-native number of matches for that index response |
| Execution time | How long the search took |
| Source | Deterministic entry point (`widget-modal`, `twig`, `rest`, `graphql`, `cp-test`, etc.) or a custom override |
| Device, browser, OS | Parsed from user-agent (via Matomo DeviceDetector) |
| Country, city | Geographic location (when geo-detection enabled) |
| IP hash | Anonymized visitor identifier |
| Rules | How many query-rule patterns matched, including synonym, boost, and redirect actions. A match does not mean that every rule visibly changed the results. |
| Synonyms | Whether synonym expansion was used |
| Redirect | Whether a redirect query rule matched on the server. This does not indicate that the browser or API client navigated. |
| Promotions | How many promotions were actually presented |
| Referrer | The page that triggered the search |
| Platform, app version | For mobile app tracking |
| API key | The key that made the request, when [API key enforcement](api-keys.md) is enabled (anonymous otherwise) |

## How searches are counted @since(5.46.0)

A single user search may hit one index or several. To preserve per-index detail without inflating totals, Search Manager stores analytics like this:

- A **multi-index search** writes **one row per index**. All those rows share a generated `sessionId` UUID.
- A **single-index search** writes one row with `sessionId` null.

Dashboards count user search actions where that's the right unit, and per-index calls where that's more useful:

| Surface | Unit | Why |
|---------|------|-----|
| **Dashboard totals, charts, breakdowns** (devices, browsers, countries, peak hours, top queries, intent, trending, content gaps, etc.) | **User search actions** | A 3-index search counts as one action — operators see what users did, not how the work was split across backends |
| **Raw analytics log and CSV exports** | **Per-index rows** | Operators can inspect each index's result separately when debugging |
| **Performance (response times, cache hit rate, fastest/slowest queries)** | **Per-index search calls** | Each index has its own execution time and cache state — averaging across them would hide the slow index. Labelled "Index searches" in the UI |
| **Top Agents list** | **Per-index calls** | Operational signal: which bots and system agents are hitting search hardest, including agents that fan out across all indices |

This is why the **Total Searches** card may show a smaller number than the row count in the raw analytics log — the card counts user search actions, the log lists individual per-index rows.

The stored `resultsCount` value is the backend-native `total` for that index response. For split-capable SourceDoc and AutoTransformer-family indices, that means matching section hits, not distinct parent elements.

A zero-result *action* is one where **every** row in that action returned no hits, no redirect, and no promotion. A multi-index search that succeeded on at least one of its indices is not a content gap.

For multi-index and all-index searches, Search Manager waits until every selected index has finished and the results have been globally merged and limited before it writes analytics. An unscoped **All indices** search selects only enabled indices that the effective catalogue marks available; retained Config/Error, missing-dependency, missing-backend, and disabled records stay visible for administration but are not ordinary search targets. Each index that produced an actual server search outcome is written once with its backend-native total, actual backend, exact matching rules, cache and synonym outcome, and only the promotions that remain in the final presented results. An index-specific redirect can match only when that index was selected, and its redirect match is attributed only to that index; a global redirect is attributed across the selected indices.

### Widget searches and verified outcomes

The frontend search widget skips per-keystroke analytics to avoid spam — instead, it writes a single row on user intent (Enter, click, or idle). Current widget builds explicitly negotiate telemetry v2 on the search request, so the response supplies one short-lived opaque `searchTelemetry` envelope and no v1 token. The widget forwards that envelope unchanged with the intent. Search Manager verifies that it belongs to the same query, site, exact ordered requested index set, displayed result count, and analytics source, then consumes it once. The requested set remains an integrity binding; only indices with an actual server outcome receive per-index rows. Each such index keeps its own backend-native total, backend, cache, synonym-expansion, matching-rule, redirect-rule-match, and presented-promotion outcome.

The envelope itself contains no backend outcomes, rule or promotion IDs, cache outcomes, or redirect claims. Those values remain in a short-lived server-side record keyed by the envelope's random nonce. Analytics therefore reflects the executed synonym expansion, exact matching-rule snapshots, backend-proposed redirect-rule matches, and promotions represented by the final public hits, including cached searches, without trusting browser-supplied claims or recomputing a potentially different result later. A multi-index or all-index intent preserves per-index attribution.

Only verified telemetry classifies a widget row: genuine cache hits use `executionTime = 0`, while misses use a positive bounded server measurement. Missing, invalid, expired, replayed, mismatched, or otherwise unverifiable v2 telemetry writes `executionTime = NULL` and cannot assert synonyms, rules, redirects, or promotion impressions; those rows still appear in Recent Searches but are intentionally excluded from Performance calculations. Cache Performance therefore describes verified rows and trusted direct server-side searches, not every historical intent row.

Telemetry v1 remains a supported cache-only browser protocol. A v1 request receives only `cacheTelemetry`; its public envelope still exposes only cache classification, while Search Manager keeps exact per-index native totals in the same short-lived server-owned lifecycle for the later analytics write. V1 cannot assert synonyms, matching rules, redirects, promotions, or backend identity. A v2 request receives only `searchTelemetry`. An invalid non-empty v2 token never falls back to a simultaneously supplied v1 token.

During an update from an affected build, an unscoped v1 token that used the previous raw enabled-index scope can be verified only until that token's original five-minute expiry. Search Manager reconstructs that historical scope on the server, applies the same API-key restriction, and then filters analytics persistence through the current effective catalogue. An unavailable index therefore cannot regain a row. Because those earlier tokens have no server-side native-count record, their remaining eligible rows use the signed displayed-count fallback during that short transition.

## Per-index analytics

Analytics can be enabled or disabled per index. This is useful for excluding internal or admin-facing indices from tracking:

```php
// In index configuration
'internal-search' => [
    'enableAnalytics' => false,
    // ...
],
```

## Source attribution

Search Manager assigns the source at the entry point that started the search. It does not infer source from the request's `Referer` header.

| Entry point | Stored/exported source | Breakdown label |
|-------------|------------------------|-----------------|
| Modal widget | `widget-modal` | Modal Widget |
| Search-page widget | `widget-page` | Page Widget |
| Inline widget | `widget-inline` | Inline Widget |
| Twig `craft.searchManager.search()` / `searchMultiple()` | `twig` | Twig |
| REST search | `rest` | REST |
| GraphQL search | `graphql` | GraphQL |
| Control Panel Test search | `cp-test` | Control Panel Test |
| Direct/internal tracking without an entry-point default | `unknown` | Unknown |

The friendly labels are presentation-only: stored rows and exports keep the raw identifiers. The referrer is still captured as separate analytics metadata when the request supplies one. Existing historical source values such as `frontend`, `cp`, and `api` remain visible as Frontend, Control Panel, and API in breakdowns while retaining their raw values in exports. Custom sources keep their dynamic, title-capitalized fallback label.

You can also pass a custom source for mobile apps or integrations:

```twig
{% set results = craft.searchManager.search('products', 'shoes', {
    analyticsSource: 'android-app',
    platform: 'Android 14',
    appVersion: '1.5.2',
}) %}
```

A non-empty custom source overrides the entry-point default. Search Manager trims and normalizes it to letters, numbers, dashes, and underscores, with a 50-character limit. Missing, empty, or whitespace-only values use the entry-point default.

Or via the REST API:

```text
GET /actions/search-manager/api/search?q=shoes&analyticsSource=ios-app&platform=iOS%2017.2&appVersion=2.1.0
```

## API key attribution

When [API key enforcement](api-keys.md) is enabled, each search and `track-search` analytics row is attributed to the API key that made the request. Three columns are recorded:

- **API Key** — the key's prefix snapshot (e.g. `sm_pub_a1b2c3d4`)
- **API Key Type** — `public` or `server`
- (an internal key id, for correlation)

The prefix and type are **snapshots**, so historical rows stay readable even after a key is revoked or deleted. Anonymous traffic — when enforcement is off, or no key was sent — records empty attribution and is excluded from the API Key Usage breakdown.

Attribution covers the endpoints that record analytics: `/api/search` and the widget's `track-search` intent ping. Autocomplete records no analytics, and `track-click` is log-only, so neither carries attribution.

The **API Key Usage** table on the Overview tab groups keyed searches by key, with each key's share of traffic, and only appears when keyed traffic exists.

## Export

Analytics can be exported as CSV, JSON, or Excel from the Export button in the page toolbar — one export bundles every section (Recent Searches, Trending, Query Rules, Promotions, Performance, Traffic & Devices, Geographic, and Content Gaps). CSV and Excel use translated headings that follow the Recent Searches order (Hits, Rules, Synonyms, Redirect, Promotions, and — when keyed traffic exists — API Key and API Key Type). JSON retains its stable machine-oriented field names and value types.

The Excel workbook has separate sheets for clustered and recent content gaps. Queries, rule names, titles, API key prefixes and versions stay as text on every sheet and in individual downloads. You can sum hits and average execution times directly.

> [!NOTE]
> In Standard, the Analytics workspace is unavailable and new analytics tracking is disabled. Export and permanent purge of retained analytics data remain available under **Search Manager > Utilities > Analytics Data Management**.

## Retention

Configure how long analytics data is kept, in the CP under Search Manager > Settings > Analytics > Data Retention, or in config:

```php
'analyticsRetention' => 90,  // Days (0 = keep forever)
```

An automatic cleanup job removes old records based on this setting. **Clean Up Now** on the same settings screen runs that lifecycle immediately. Both operations apply the global retention policy to primary search, query-rule, and promotion analytics together, while keeping recent rows.

## Bot filtering

Search Manager uses Matomo DeviceDetector to identify bot traffic (GoogleBot, BingBot, etc.). Bot searches are flagged in analytics so you can filter them out.

## Privacy

Analytics is designed with privacy in mind:
- IPs are never stored in plain text — only a salted SHA256 hash
- Optional subnet masking (replace last octet with 0)
- Geo-location is extracted before hashing, then the original IP is discarded
- Async geo-lookup runs via queue job to avoid blocking search responses

See [Privacy & Security](privacy-security.md) for details.
