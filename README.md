![Search Manager](docs/images/hero.webp)

# Search Manager for Craft CMS

[![Latest Version](https://img.shields.io/packagist/v/lindemannrock/craft-search-manager.svg)](https://packagist.org/packages/lindemannrock/craft-search-manager)
[![Craft CMS](https://img.shields.io/badge/Craft%20CMS-5.12.7%2B-orange.svg)](https://craftcms.com/)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-blue.svg)](https://php.net/)
[![Logging Library](https://img.shields.io/badge/Logging%20Library-5.21.3%2B-green.svg)](https://github.com/LindemannRock/craft-logging-library)
[![License](https://img.shields.io/packagist/l/lindemannrock/craft-search-manager.svg)](LICENSE.md)

Advanced multi-backend search management for Craft CMS with BM25 ranking, analytics, caching, query rules, promotions, and a frontend search widget.

## Features

- **Search playgrounds** — Run the search, comparison, and widget examples as standalone pages or embed them in a Twig layout.
- **Standard and Pro Editions** — Standard includes the complete search engine and developer toolkit; Pro adds analytics, search optimization, editorial controls, operations, and reusable widget styling
- **7 Search Backends** — MySQL, PostgreSQL, Redis, File (built-in), plus Algolia, Meilisearch, Typesense
- **Config Index Readiness** — Setup reports per-index configuration errors and warnings, and rebuild preflight blocks unsafe clears
- **BM25 Ranking** — Industry-standard relevance scoring with configurable parameters
- **Search Operators** — Phrase search, NOT, wildcards, field-specific, per-term boosting, boolean operators
- **Fuzzy Matching** — Typo tolerance with n-gram similarity
- **Multi-Language** — Stop words and localized boolean operators in 12 languages (EN, PT, IT, ES, FR, NO, NL, SV, DE, DA, JA, AR)
- **Commerce Indexing** — Index Craft Commerce Products and Variants when Commerce is installed
- **Link Manager Indexing** — Index SmartLink Manager and ShortLink Manager links when either plugin is installed
- **Section Search** — SourceDoc and AutoTransformer-family indices can opt into flat intro/heading section hits with unique backend IDs
- **Highlighting & Snippets** — Highlight matched terms, show contextual excerpts, and add widget-free destination-page highlighting
- **Autocomplete** — Search-as-you-type suggestions with separate caching
- **Query Rules** — Synonyms, section/category/element boosting, redirects
- **Promotions** — Pin elements to fixed positions in search results
- **Analytics** — Track queries, devices, geo-location, performance, content gaps
- **Caching** — Multi-layer caching with cache warming after rebuilds
- **Frontend Widget** — CMD+K search modal (WCAG 2.1 AA, keyboard navigation, theming)
- **Native Search Replacement** — Optionally enhance front-end template `.search()` queries while Control Panel search stays native
- **REST API** — Search and autocomplete endpoints for headless/mobile apps, including configured retrievable custom field values under each hit's `fields` object
- **GraphQL** — Read-only search and autocomplete queries for SPA/headless frontends, with typed `fields { handle value values }` hit data for configured retrievable custom fields
- **Twig API** — Search, autocomplete, highlighting, and usable configured-index lists directly from templates
- **Breadcrumb Metadata** — Structure Entries, Categories, and public Assets can expose source-backed `ancestors`, `level`, and `folderPath` context in search hits
- **Pending Syncs CP** — Operator surface for the sync buffer: triage failures, retry, purge, and watch the queue drain live from the Control Panel
- **API Keys** — Generate scoped keys (per-index, per-referrer, expiry, hit caps, rate limits) for the public search, autocomplete, and analytics tracking endpoints. Plaintext shown once; only the HMAC-SHA256 hash is stored. Enable **Require API Key** to enforce keys via the `X-Search-Manager-Key` header; per-key rate limiting returns `429` when a key exceeds its search/autocomplete requests-per-minute cap
- **Privacy-First** — IP hashing, subnet masking, async geo-lookup, GDPR-friendly

## Requirements

- Craft CMS 5.12.7+
- PHP 8.2+
- [LindemannRock Plugin Base](https://github.com/LindemannRock/craft-plugin-base) 5.43.0+ (required by Composer)
- [Logging Library](https://github.com/LindemannRock/craft-logging-library) 5.21.3+ (required by Composer; install in CP for log viewing)

## Installation

### Via Composer

```bash
composer require lindemannrock/craft-search-manager && php craft plugin/install search-manager && php craft search-manager/security/generate-salt
```

### Using DDEV

```bash
ddev composer require lindemannrock/craft-search-manager && ddev craft plugin/install search-manager && ddev craft search-manager/security/generate-salt
```

## Documentation

Full documentation is available in the [docs](docs/) folder.

- [Postman collection](resources/postman/README.md) — import, scope, Analytics, optional developer validation, and safety
- [Example templates](resources/example-templates/README.md) — copyable Twig search, native-comparison, and real-widget playgrounds

## Support

- **Issues**: [GitHub Issues](https://github.com/LindemannRock/craft-search-manager/issues)
- **Email**: [support@lindemannrock.com](mailto:support@lindemannrock.com)

## License

This plugin is licensed under the [Craft License](https://craftcms.github.io/license/). See [LICENSE.md](LICENSE.md) for details.

---

Developed by [LindemannRock](https://lindemannrock.com)
