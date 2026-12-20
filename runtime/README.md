# EduPlugin standalone development runtime

This is an isolated process/database smoke-test scaffold, not the completed EduPlugin application API.

## Start

```sh
docker compose -f docker-compose.dev.yml up --build -d
curl http://127.0.0.1:8081/healthz
```

The app container is a separate PHP process and PostgreSQL runs in its own named volume. No Core database connection is configured or mounted.

## Stop

```sh
docker compose -f docker-compose.dev.yml down
```

Add `-v` only when intentionally deleting the local development database.

## Current boundary

Only `/healthz` and `/api/health` are exposed. All other routes return 404. The endpoint reports process and database readiness only. Course, lesson, question and exam APIs are not enabled yet; they must be registered behind Core-issued, short-lived plugin delegation before user data is exposed. Do not pass a browser's personal Core bearer token to this container.

This scaffold is for local development only. Do not publish it directly to the Internet or reuse its sample database password in a shared environment.
