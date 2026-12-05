# JobRadar BD

[![CI](https://github.com/DImtiaz/jobradar-bd/actions/workflows/ci.yml/badge.svg)](https://github.com/DImtiaz/jobradar-bd/actions/workflows/ci.yml)

A searchable job board and job-market analytics app for Bangladesh tech jobs, built with Laravel, MySQL, Redis, Elasticsearch, Kibana and MongoDB, all running in Docker.

See [jobradar-bd.md](jobradar-bd.md) for the full spec and build phases.

## Run locally

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate:fresh --seed
docker compose exec app php artisan search:create-index
docker compose exec app php artisan jobs:reindex
docker compose exec app php artisan kibana:import
npm install && npm run build
```

| Service | URL |
|---|---|
| App | http://localhost:8080 |
| Kibana | http://localhost:5601 |
| Mailpit | http://localhost:8025 |
| Elasticsearch | http://localhost:9200 |

Demo logins (password `password`): `admin@jobradar.test` (admin), `user@jobradar.test`.

## Search

- Page: http://localhost:8080/search: full-text search (typo tolerant), filters with live counts, sorting, highlighted matches.
- API: `GET /api/search?q=laravel&skills[]=Redis&work_mode=remote&job_type=full_time&location=Dhaka&salary_min=80000&salary_max=200000&sort=relevance|newest|salary&page=1`
- Selected skills combine with AND; each other filter's counts ignore its own selection so you can see what switching would give.
- `php artisan search:create-index [--fresh]` creates the `job_posts` index; `php artisan jobs:reindex [--fresh]` bulk-indexes all active jobs (chunks of 500). Saving a job re-indexes it through the queue within about a second.

## Kibana dashboard

![Bangladesh Tech Job Market dashboard](docs/screenshots/kibana-dashboard.png)

`php artisan kibana:import` loads [kibana/dashboard.ndjson](kibana/dashboard.ndjson) into Kibana (it overwrites, so it is safe to run again) and opens at http://localhost:5601/app/dashboards#/view/jobradar-bd-market. It contains:

- Data views on `job_posts` (time field `posted_at`) and `search_logs` (time field `created_at`)
- Top 15 skills in demand, average max salary by skill, jobs posted per week, remote vs on-site vs hybrid, jobs by location (with average salary)
- What people search for, and searches with zero results: every search is also copied into the `search_logs` Elasticsearch index by a queued `ShipSearchLog` job (no IP or user id)

To change the dashboard, edit it in Kibana, then export it again:

```bash
curl -s -X POST localhost:5601/api/saved_objects/_export -H 'kbn-xsrf: true' -H 'Content-Type: application/json' \
  -d '{"objects":[{"type":"dashboard","id":"jobradar-bd-market"}],"includeReferencesDeep":true,"excludeExportDetails":true}' \
  > kibana/dashboard.ndjson
```

## Caching & rate limiting

- Search results are cached in Redis for 10 minutes under `search:{version}:{md5(query + sorted filters + page)}`. With `APP_DEBUG=true` the search page shows a **cached** / **live** badge; the API returns `meta.cache_hit` and `meta.time_ms`.
- Invalidation: a version key (`search:version`) is bumped after the queue worker has written a change to Elasticsearch (and after `jobs:reindex`), so old keys are never read again and expire on their own. Bumping after indexing (not on save) avoids re-caching stale results in the gap before the worker runs.
- `/api/search` is limited to 60 requests a minute per IP (`429` after that, with `Retry-After`).
- Trending searches: Redis sorted set `trending:searches`, +1 per search on page 1 that found something; top 10 shown on the search page.

## MongoDB: search logs & imports

- **Search logs** (`search_logs`): one document per search, from the page or the API: query, filters, page, result count, cache hit, response time, user id, channel and an HMAC-hashed IP. A MongoDB outage is reported but never breaks search.
- **Imports** (Admin → Imports): paste job text (several posts separated by a `---` line) or upload a JSON/CSV file (up to 500 items). Each item is saved to `raw_imports` as `pending`, then the queued `ProcessImport` job runs `JobParser`, creates the job post and stores the parsed fields, the job id and the status (`parsed` / `failed` + error). Failed items can be retried, optionally with a default company. Items already imported or still in the queue are skipped as duplicates. Skills not in the skills table are listed but not attached.
- **Search insights** (Admin → Insights): top 20 queries, zero-result queries and cache hit rate over the last 24 hours, 7 days or 30 days, computed with MongoDB aggregation pipelines.

```bash
docker compose exec mongodb mongosh jobradar --eval 'db.search_logs.find().sort({created_at:-1}).limit(5)'
```

## Parsing & skill extraction

- **`SkillExtractor`** matches text against the skills table: case-insensitive, on word boundaries, with aliases (`js` → JavaScript, `wp` → WordPress, `postgres` → PostgreSQL, `k8s` → Kubernetes, `golang` → Go and more). Overlapping matches keep the longest (`React Native` is not also React). Words that double as English (Go, Swift, Dart, React) need their usual capitals and are skipped in phrases like "go live" or "react quickly".
- **`JobParser`** reads pasted posts: title and company (`Title at Company`, hiring lead-ins removed), labelled lines, work mode (partial work-from-home counts as hybrid), location (Dhaka areas and other cities), deadline, monthly salary (`100000 - 200000`, `80k–150k`, `BDT 40,000`, `Tk. 50,000-70,000/month`, `1.5 lakh`, `6-9 LPA`, `up to 90k`, `50k+`, yearly ÷ 12) and minimum experience (`at least 5 years`, `4+ years`, `3-5 years`, `two years`, freshers = 0).
- **Optional AI mode:** set `AI_API_KEY` (an Anthropic API key) and pasted posts are parsed by Claude (`AI_MODEL`, default `claude-opus-5-5`) through the official PHP SDK. The output is constrained to a JSON schema, and server-side refusal fallbacks are on. If the call fails, is declined or returns nothing usable, the rule-based parser is used instead. `raw_imports.parse_method` records `ai`, `rules` or `structured`, and `ai_error` records why the AI result wasn't used. JSON/CSV rows always use the structured mapper.

## Saved searches & email alerts

Logged-in users can save any search (query + filters) from the search page and manage them at `/saved-searches`. With alerts on, the hourly scheduled job `CheckSavedSearches` emails one digest per search listing active jobs added since the last check that match it in Elasticsearch. Jobs from the last 2 minutes are left for the next run so they are indexed first. No job is sent twice. Each email has a signed one-click unsubscribe link (also sent as a `List-Unsubscribe` header). Locally, the emails show up in Mailpit at http://localhost:8025. To run the check now:

```bash
docker compose exec app php artisan tinker --execute 'App\Jobs\CheckSavedSearches::dispatch();'
```

## Queue

Saving or deleting a job pushes an `IndexJobPost` / `RemoveJobPostFromIndex` job onto Redis; the `queue` container works them off.

```bash
docker compose exec redis redis-cli LLEN queues:default   # pending jobs
docker compose logs -f queue                               # worker output
docker compose exec app php artisan queue:failed           # failed jobs
docker compose restart queue                               # after changing job code
```

## Tests

```bash
docker compose exec app php artisan test
docker compose exec app ./vendor/bin/pint
```

Locally, tests use in-memory SQLite and separate test indexes, Redis databases and a MongoDB database, so they never touch your dev data. Tests that need Elasticsearch or MongoDB are skipped when those are not running.

GitHub Actions ([.github/workflows/ci.yml](.github/workflows/ci.yml)) runs Pint and the full test suite on every push, against MySQL, Redis, Elasticsearch and MongoDB service containers.

## Resilience & SEO

- **Elasticsearch down:** search (web and API) falls back to a MySQL `LIKE` search. Every word must appear in the title, description, company or a skill. Filters, sorting and facet counts still work, and the page shows a "basic mode" notice (`meta.degraded: true` in the API). Fallback results are never cached, and the client fails fast (no retries, 2 s connect timeout). Saved-search alerts skip the run and retry next hour.
- **SEO:** clean job URLs (`/jobs/{slug}`), page titles and meta descriptions, and a canonical link on every page. Login, admin, profile and saved-search pages are `noindex`, and `robots.txt` disallows `/admin`, `/saved-searches` and `/api/`.

## Notes

- Built on **Laravel 12** rather than the Laravel 11 named in the spec: Laravel 11 is out of security support and Composer blocks every 11.x release because of open security advisories.
- Seed data (`storage/app/seed/jobs.json`) uses fictional companies and generated descriptions.
