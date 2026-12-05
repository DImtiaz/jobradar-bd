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
npm install && npm run build
```

| Service | URL |
|---|---|
| App | http://localhost:8080 |
| Kibana | http://localhost:5601 |
| Mailpit | http://localhost:8025 |
| Elasticsearch | http://localhost:9200 |

Demo logins (password `password`): `admin@jobradar.test` (admin), `user@jobradar.test`.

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
