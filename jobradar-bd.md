# JobRadar BD — Project Spec & Build Guide

A searchable job board and job-market analytics app for Bangladesh tech jobs.

**Purpose of this project:** a portfolio project that shows hands-on experience with **Laravel, MySQL, Redis, Elasticsearch, Kibana, MongoDB and Docker**, built as one real, working product.

Use this file as the master brief for your AI coding tool. Work through the phases in order. Finish and commit each phase before starting the next.

---

## 1. What the app does

1. Admins add job posts (manual form, paste-and-parse, or JSON/CSV import).
2. Every job is stored in MySQL and indexed in Elasticsearch.
3. Visitors search jobs with full-text search and filters (skills, salary, location, remote, job type).
4. Popular searches are cached in Redis.
5. Raw imported posts and search activity are logged in MongoDB.
6. Kibana dashboards show market trends: top skills, salary by skill, jobs per week, remote vs on-site.
7. Users can save searches and get an email when a new matching job appears.

---

## 2. Tech stack

| Layer | Technology | Role in the app |
|---|---|---|
| Framework | Laravel 11 (PHP 8.3) | App, auth, routing, queues, scheduler |
| Main DB | MySQL 8 | Users, companies, jobs, skills, saved searches |
| Search | Elasticsearch 8 | Full-text search, filters, aggregations |
| Analytics UI | Kibana 8 | Dashboards on top of Elasticsearch |
| Cache + Queue | Redis 7 | Search cache, rate limiting, queue driver |
| Logs / raw data | MongoDB 7 | Raw imports, search logs, activity events |
| Frontend | Blade + Tailwind CSS (+ Alpine.js) | Simple, server-rendered UI |
| Mail (dev) | Mailpit | Catch outgoing emails locally |
| Dev environment | Docker Compose | One command runs everything |

### Laravel packages

- `laravel/breeze` — auth scaffolding (Blade stack)
- `elasticsearch/elasticsearch` — official PHP client
- `mongodb/laravel-mongodb` — MongoDB Eloquent models
- `predis/predis` or the `phpredis` extension — Redis client
- `laravel/pint` — code style
- `pestphp/pest` — tests

---

## 3. Project structure

```
jobradar-bd/
├── app/
│   ├── Console/Commands/
│   │   ├── ReindexJobs.php            # php artisan jobs:reindex
│   │   └── CreateSearchIndex.php      # php artisan search:create-index
│   ├── Http/Controllers/
│   │   ├── JobController.php          # public list + detail
│   │   ├── SearchController.php       # search page + API
│   │   ├── SavedSearchController.php
│   │   └── Admin/
│   │       ├── JobAdminController.php
│   │       └── ImportController.php
│   ├── Jobs/                          # queued jobs
│   │   ├── IndexJobPost.php
│   │   ├── RemoveJobPostFromIndex.php
│   │   ├── ProcessImport.php
│   │   └── CheckSavedSearches.php
│   ├── Models/
│   │   ├── User.php
│   │   ├── Company.php
│   │   ├── JobPost.php
│   │   ├── Skill.php
│   │   ├── SavedSearch.php
│   │   └── Mongo/
│   │       ├── RawImport.php
│   │       └── SearchLog.php
│   ├── Observers/JobPostObserver.php  # dispatch index jobs on save/delete
│   ├── Services/
│   │   ├── SearchService.php          # builds ES queries, uses Redis cache
│   │   ├── SkillExtractor.php         # finds skills in descriptions
│   │   └── JobParser.php              # turns pasted text into fields
│   └── Mail/NewMatchingJobs.php
├── config/elasticsearch.php
├── database/
│   ├── migrations/
│   └── seeders/ (SkillSeeder, CompanySeeder, JobPostSeeder)
├── docker/
│   ├── php/Dockerfile
│   └── nginx/default.conf
├── resources/views/ (layouts, jobs, search, admin, saved-searches)
├── routes/web.php, routes/api.php
├── storage/app/seed/jobs.json         # sample job data
├── tests/
├── docs/
│   ├── architecture.png
│   └── screenshots/
├── docker-compose.yml
├── .env.example
└── README.md
```

---

## 4. Data model

### MySQL tables

**users** — Breeze default + `is_admin` (boolean).

**companies**
| column | type |
|---|---|
| id | bigint |
| name | string |
| slug | string, unique |
| website | string, nullable |
| location | string, nullable |
| timestamps | |

**job_posts**
| column | type | notes |
|---|---|---|
| id | bigint | |
| company_id | foreign key | |
| title | string | |
| slug | string, unique | |
| description | longText | |
| location | string | e.g. "Dhaka", "Uttara, Dhaka" |
| work_mode | enum | `onsite`, `remote`, `hybrid` |
| job_type | enum | `full_time`, `part_time`, `contract`, `project` |
| salary_min | unsigned int, nullable | monthly, BDT |
| salary_max | unsigned int, nullable | monthly, BDT |
| currency | string | default `BDT` |
| experience_min | tinyint, nullable | years |
| source | string, nullable | `linkedin`, `bdjobs`, `manual`… |
| source_url | string, nullable | |
| posted_at | date | |
| deadline | date, nullable | |
| is_active | boolean | default true |
| timestamps | | |

**skills** — id, name (`Laravel`), slug (`laravel`), category (`backend`, `frontend`, `database`, `devops`, `ai`, `cms`).

**job_post_skill** — job_post_id, skill_id (pivot).

**saved_searches** — id, user_id, name, query (string), filters (json), notify (boolean), last_notified_at (timestamp, nullable), timestamps.

### MongoDB collections

**raw_imports**
```json
{
  "source": "linkedin",
  "raw_text": "full pasted job post...",
  "parsed": { "title": "...", "salary_min": 100000 },
  "job_post_id": 42,
  "status": "parsed | failed",
  "error": null,
  "created_at": "2026-12-05T10:00:00Z"
}
```

**search_logs**
```json
{
  "query": "laravel remote",
  "filters": { "salary_min": 80000, "work_mode": "remote" },
  "results_count": 12,
  "cache_hit": true,
  "took_ms": 8,
  "user_id": null,
  "ip_hash": "sha256...",
  "created_at": "2026-12-05T10:00:00Z"
}
```

### Elasticsearch index: `job_posts`

```json
{
  "settings": {
    "analysis": {
      "analyzer": {
        "job_text": { "type": "custom", "tokenizer": "standard", "filter": ["lowercase", "asciifolding"] }
      }
    }
  },
  "mappings": {
    "properties": {
      "id":            { "type": "integer" },
      "title":         { "type": "text", "analyzer": "job_text", "fields": { "keyword": { "type": "keyword" } } },
      "description":   { "type": "text", "analyzer": "job_text" },
      "company":       { "type": "text", "fields": { "keyword": { "type": "keyword" } } },
      "location":      { "type": "text", "fields": { "keyword": { "type": "keyword" } } },
      "work_mode":     { "type": "keyword" },
      "job_type":      { "type": "keyword" },
      "skills":        { "type": "keyword" },
      "salary_min":    { "type": "integer" },
      "salary_max":    { "type": "integer" },
      "experience_min":{ "type": "integer" },
      "source":        { "type": "keyword" },
      "is_active":     { "type": "boolean" },
      "posted_at":     { "type": "date" }
    }
  }
}
```

---

## 5. Build phases

Each phase lists **what to build** and **done when** (your checklist). Commit at the end of every phase.

### Phase 0 — Docker environment

Build:
- `docker-compose.yml` with services: `app` (PHP-FPM 8.3), `nginx`, `mysql`, `redis`, `elasticsearch` (single node, security off for local dev), `kibana`, `mongodb`, `mailpit`, `queue` (runs `php artisan queue:work`), `scheduler` (runs `php artisan schedule:work`).
- PHP Dockerfile with extensions: `pdo_mysql`, `redis`, `mongodb`, `zip`, `intl`, `bcmath`.
- Elasticsearch: `discovery.type=single-node`, `xpack.security.enabled=false`, `ES_JAVA_OPTS=-Xms512m -Xmx512m`.

Done when:
- [ ] `docker compose up -d` starts everything
- [ ] App opens at http://localhost:8080
- [ ] Kibana opens at http://localhost:5601
- [ ] Mailpit opens at http://localhost:8025
- [ ] `curl localhost:9200` returns Elasticsearch info

### Phase 1 — Laravel core

Build:
- Fresh Laravel 11 app, Breeze auth (Blade), Tailwind.
- Migrations + models for companies, job_posts, skills, pivot, saved_searches.
- Relationships: Company hasMany JobPost; JobPost belongsTo Company; JobPost belongsToMany Skill.
- Admin middleware (`is_admin`), admin CRUD for jobs and companies.
- Public pages: job list (paginated, newest first), job detail page.
- Seeders: 40+ skills, 10+ companies, 50–100 jobs from `storage/app/seed/jobs.json`.

Done when:
- [ ] Admin can create/edit/delete a job with skills
- [ ] Public list and detail pages work
- [ ] `php artisan migrate:fresh --seed` gives a full demo dataset

### Phase 2 — Redis queues

Build:
- `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`, `SESSION_DRIVER=redis`.
- `JobPostObserver`: on `saved` → dispatch `IndexJobPost`; on `deleted` → dispatch `RemoveJobPostFromIndex`.
- Queue worker running in its own container.

Done when:
- [ ] Saving a job pushes a job onto the Redis queue (check with `redis-cli LLEN queues:default` or Laravel logs)
- [ ] Queue worker processes it without errors

### Phase 3 — Elasticsearch search

Build:
- `config/elasticsearch.php` (host from `.env`).
- `php artisan search:create-index` — creates `job_posts` with the mapping above (deletes and recreates with `--fresh`).
- `php artisan jobs:reindex` — bulk-indexes all active jobs in chunks of 500.
- `IndexJobPost` — converts a JobPost to an ES document and indexes it.
- `SearchService::search(string $q, array $filters, int $page)`:
  - `multi_match` on `title^3`, `skills^2`, `company`, `description`, with `fuzziness: AUTO`
  - filters: `skills` (terms), `work_mode`, `job_type`, `location.keyword`, salary range (`salary_max >= min`, `salary_min <= max`), `is_active: true`
  - sort: relevance, or `posted_at` desc, or `salary_max` desc
  - aggregations: top skills, work_mode counts, job_type counts (for filter sidebar counts)
  - highlight matches in title and description
- Search page: search box, filter sidebar with counts, result cards with highlights, pagination.
- JSON API: `GET /api/search?q=&skills[]=&work_mode=&salary_min=&page=`

Done when:
- [ ] Searching "larvel" (typo) still finds Laravel jobs
- [ ] Filters combine correctly and show live counts
- [ ] Editing a job updates search results within seconds

### Phase 4 — Redis caching & rate limiting

Build:
- In `SearchService`, cache results with key `search:` + md5(query + sorted filters + page), TTL 10 minutes.
- Track cache hit/miss; show a small "cached" badge when `APP_DEBUG=true`.
- Clear search cache when a job is created/updated/deleted (use a cache tag or a version key, e.g. `search:version` that you increment).
- Rate limit the API: 60 requests/minute per IP using Laravel's `RateLimiter` (Redis-backed).
- "Trending searches" box: Redis sorted set `trending:searches`, increment on each search, show top 10.

Done when:
- [ ] Second identical search is visibly faster and marked as cached
- [ ] Updating a job invalidates old cached results
- [ ] 61st API call in a minute returns HTTP 429
- [ ] Trending searches box shows real data

### Phase 5 — MongoDB logs & raw imports

Build:
- `mongodb/laravel-mongodb` connection named `mongodb`.
- `SearchLog` model — write one document per search (query, filters, results_count, cache_hit, took_ms, hashed IP).
- Admin import page: paste raw job text or upload JSON/CSV.
  - Save each raw item to `raw_imports` first (status `pending`).
  - `ProcessImport` queued job runs `JobParser` → creates JobPost → updates raw_import with `parsed` data, `job_post_id`, status.
  - On failure, store the error and status `failed`; admin can retry.
- Admin "Imports" page listing raw imports with status filters.
- Admin "Search insights" page: top 20 queries this week, queries with zero results (useful for spotting missing jobs), cache hit rate. Use MongoDB aggregation pipelines.

Done when:
- [ ] Every search creates a document in `search_logs`
- [ ] Pasting a raw job post creates a raw_import and then a real job
- [ ] Zero-result queries list works

### Phase 6 — Skill extraction (with optional AI)

Build:
- `SkillExtractor`: match job description against the skills table (case-insensitive, word boundaries, aliases like `js` → JavaScript, `wp` → WordPress, `postgres` → PostgreSQL).
- `JobParser`: extract salary ranges from text (`100000 - 200000`, `80k–150k`, `BDT 40,000`), location, work mode keywords (remote/onsite/hybrid), experience (`at least 5 years`, `4+ years`).
- Optional AI mode: if `AI_API_KEY` is set, send the raw text to an LLM with a strict JSON schema prompt and use its output; fall back to the rule-based parser if it fails. Log which method was used in `raw_imports`.

Done when:
- [ ] Imported posts get correct skills and salary in most cases
- [ ] Unit tests cover at least 10 salary/experience formats

### Phase 7 — Kibana dashboards

Build (in Kibana UI, then export):
- Data view on `job_posts`.
- Visualizations:
  1. Top 15 skills in demand (bar chart, terms on `skills`)
  2. Average `salary_max` by skill (bar chart)
  3. Jobs posted per week (line chart on `posted_at`)
  4. Remote vs on-site vs hybrid (pie/donut)
  5. Jobs by location (table)
- Combine into a dashboard "Bangladesh Tech Job Market".
- Export saved objects to `kibana/dashboard.ndjson` and add an artisan command or README step to import them.
- Optional: also ship search logs to a second index `search_logs` and add a "What people search for" panel.

Done when:
- [ ] Dashboard loads with seeded data
- [ ] Screenshots saved in `docs/screenshots/`

### Phase 8 — Saved searches & email alerts

Build:
- Logged-in users can save the current search (query + filters) and toggle email alerts.
- `CheckSavedSearches` scheduled hourly: for each saved search with alerts on, find jobs posted after `last_notified_at`, send `NewMatchingJobs` mail if any, update `last_notified_at`.
- Mail goes to Mailpit in dev.

Done when:
- [ ] Saving a search and adding a matching job triggers an email in Mailpit

### Phase 9 — Quality & polish

Build:
- Pest tests: models, SearchService (with a test index), JobParser, SkillExtractor, API rate limit, saved-search alert.
- `laravel/pint` for code style.
- GitHub Actions: run Pint + tests on every push (MySQL + Redis services; mock or skip ES/Mongo-dependent tests if needed).
- Error handling: if Elasticsearch is down, fall back to a simple MySQL `LIKE` search and show a notice.
- Basic SEO: page titles, meta descriptions, clean URLs (`/jobs/{slug}`).

Done when:
- [ ] `php artisan test` passes
- [ ] CI badge is green in README

---

## 6. Sample data format (`storage/app/seed/jobs.json`)

```json
[
  {
    "title": "Senior PHP Developer (Laravel)",
    "company": "Example Tech Ltd",
    "location": "Uttara, Dhaka",
    "work_mode": "onsite",
    "job_type": "full_time",
    "salary_min": 100000,
    "salary_max": 200000,
    "experience_min": 5,
    "skills": ["PHP", "Laravel", "Redis", "Elasticsearch", "MongoDB"],
    "source": "manual",
    "posted_at": "2026-12-05",
    "description": "We are looking for a senior PHP developer..."
  }
]
```

Use fictional company names in seed data, or anonymize real posts. Don't publish copied job descriptions word for word.

---

## 7. Environment variables (`.env.example`)

```
APP_NAME=JobRadarBD
APP_URL=http://localhost:8080

DB_CONNECTION=mysql
DB_HOST=mysql
DB_DATABASE=jobradar
DB_USERNAME=jobradar
DB_PASSWORD=secret

REDIS_HOST=redis
CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis

ELASTICSEARCH_HOST=http://elasticsearch:9200
ELASTICSEARCH_INDEX=job_posts

MONGODB_URI=mongodb://mongodb:27017
MONGODB_DATABASE=jobradar

MAIL_MAILER=smtp
MAIL_HOST=mailpit
MAIL_PORT=1025

AI_API_KEY=
```

---

## 8. README outline (for GitHub)

1. **JobRadar BD** — one-line description + screenshot of search page
2. Features (bullet list)
3. Architecture diagram (`docs/architecture.png`): Browser → Nginx → Laravel → MySQL / Redis / Elasticsearch / MongoDB, Queue worker, Scheduler, Kibana
4. Why each technology (short table, like section 2)
5. Run locally:
   ```
   git clone ...
   cp .env.example .env
   docker compose up -d
   docker compose exec app composer install
   docker compose exec app php artisan key:generate
   docker compose exec app php artisan migrate --seed
   docker compose exec app php artisan search:create-index
   docker compose exec app php artisan jobs:reindex
   ```
6. URLs: app, Kibana, Mailpit
7. Screenshots: search with filters, admin import, search insights, Kibana dashboard, alert email
8. Tests & CI
9. What I learned (3–5 honest bullets)

---

## 9. Interview prep — be ready to explain

- Why Elasticsearch instead of MySQL `LIKE` or full-text search? (relevance scoring, fuzziness, aggregations, speed at scale)
- How does a job get from MySQL into Elasticsearch? (observer → Redis queue → worker → ES), and what happens if indexing fails (retries, `failed_jobs`, reindex command)
- Why MongoDB for logs and raw imports? (schemaless, high write volume, aggregation pipeline)
- How does cache invalidation work in your search? (version key / tags)
- How does rate limiting work? (Redis counters per IP)
- What would you change to run this in production? (ES security on, managed services, Horizon for queues, backups, HTTPS)

---

## 10. Suggested commit plan

```
chore: docker compose environment
feat: laravel core models, admin crud, seeders
feat: redis queue + job observer
feat: elasticsearch index, reindex command, search page
feat: redis search cache, rate limiting, trending searches
feat: mongodb search logs and raw imports
feat: skill extraction and job parser
feat: kibana dashboard export
feat: saved searches with email alerts
test: pest tests and github actions
docs: readme, architecture diagram, screenshots
```
