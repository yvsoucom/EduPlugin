# EduPlugin standalone development runtime

EduPlugin runs as an isolated PHP service with its own PostgreSQL database. It has no Core database connection. The Core gateway sends a short-lived, audience-bound delegation token; the runtime introspects it with Core for every request and uses the returned Core subject ID for owner-scoped data access.

## Start

```sh
CORE_API_BASE_URL=https://core.example.com docker compose -f docker-compose.dev.yml up --build -d
curl http://127.0.0.1:8081/healthz
```

Set `CORE_API_BASE_URL` to the HTTPS Core origin. TLS peer and hostname verification are enabled. The development database password must be overridden outside local development.

## Implemented REST operations

- `POST /api/v1/core/shortcodes/render` requires `shortcodes.render`.
  - `tag: course-list` returns the authenticated Core user's own courses.
  - Course titles are HTML-escaped. The query is owner-scoped and capped at 100 records.
- `POST /api/v1/core/filters/apply` requires `filters.apply`.
  - `tag: course-count` returns the authenticated Core user's own course count.
- Both operations reject unknown tags, wrong audiences, missing scopes, invalid JSON, and oversized requests.
- The runtime creates the minimal `edu_courses` table if it is absent, allowing the read-only handler to start in a fresh isolated database.

The Core subject ID comes only from successful Core introspection. It is never accepted from shortcode attributes or the request body.

## Not enabled yet

Course creation, editing, sharing, Core domain membership-dependent operations, exam authoring, question banks, attempts, grading, and score reporting remain disabled. Those require the separate plugin-to-Core delegation contract and full authorization tests. The legacy Laravel services still contain Core-session assumptions and are not loaded by this standalone runtime.

Keep the Core EduPlugin instance disabled until the deployment's HTTPS endpoint is configured and the complete Core-to-plugin-to-Core identity flow is tested.

## Stop

```sh
docker compose -f docker-compose.dev.yml down
```

Add `-v` only when intentionally deleting the local development database.
