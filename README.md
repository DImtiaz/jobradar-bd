# JobRadar BD

A searchable job board and job-market analytics app for Bangladesh tech jobs, built with Laravel, MySQL, Redis, Elasticsearch, Kibana and MongoDB, all running in Docker.

> Work in progress. See [jobradar-bd.md](jobradar-bd.md) for the full spec and build phases.

## Run locally

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate:fresh --seed
docker compose exec app php artisan search:create-index
docker compose exec app php artisan jobs:reindex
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

## Caching & rate limiting

- Search results are cached in Redis for 10 minutes under `search:{version}:{md5(query + sorted filters + page)}`. With `APP_DEBUG=true` the search page shows a **cached** / **live** badge; the API returns `meta.cache_hit` and `meta.time_ms`.
- Invalidation: a version key (`search:version`) is bumped after the queue worker has written a change to Elasticsearch (and after `jobs:reindex`), so old keys are never read again and expire on their own. Bumping after indexing (not on save) avoids re-caching stale results in the gap before the worker runs.
- `/api/search` is limited to 60 requests a minute per IP (`429` after that, with `Retry-After`).
- Trending searches: Redis sorted set `trending:searches`, +1 per search on page 1 that found something; top 10 shown on the search page.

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

## Notes

- Built on **Laravel 12** rather than the Laravel 11 named in the spec: Laravel 11 is out of security support and Composer blocks every 11.x release because of open security advisories.
- Seed data (`storage/app/seed/jobs.json`) uses fictional companies and generated descriptions.
