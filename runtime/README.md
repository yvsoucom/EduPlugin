# EduPlugin standalone development runtime

EduPlugin runs as an isolated PHP service with its own PostgreSQL database. It has no Core database connection. The Core gateway sends a short-lived, audience-bound delegation token; the SDK signs an introspection request to Core for every request and the runtime uses the returned Core subject ID for owner-scoped data access.

## Start

```sh
CORE_API_BASE_URL=https://core.example.com \\
PLUGIN_CORE_PUBLIC_KEY='[pinned-base64url-core-public-key]' \\
docker compose -f docker-compose.dev.yml up --build -d
```

Set `CORE_API_BASE_URL` to the HTTPS Core origin and `PLUGIN_CORE_PUBLIC_KEY` to the Core Ed25519 public key provisioned out-of-band. TLS peer and hostname verification are enabled. Override the development database password outside local development. The image installs only the framework-neutral SDK from `runtime/composer.json`; it does not load the legacy Laravel application.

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

## Availability and process ownership

The plugin intentionally exposes no `/healthz`, `/api/health`, or `/internal/healthz` endpoint. Core does not poll or monitor this process. The plugin operator's process manager or infrastructure platform owns restarts, logs, and availability monitoring. A failed delegated request is handled as an individual request failure.

## Stop

```sh
docker compose -f docker-compose.dev.yml down
```

Add `-v` only when intentionally deleting the local development database.

## Core registration identity (new protocol)

The isolated HTTP router and registration CLI both use the versioned public `yvsou/plugin-sdk` package. The router delegates request parsing, scope enforcement, and shortcode/filter dispatch to `PluginApiKernel`; its Core introspection callback uses the SDK's signed Ed25519 request transport. No plugin health endpoint is exposed. Process supervision and availability monitoring belong exclusively to the plugin operator. The runtime-side Core client uses the Ed25519 registration protocol. It is independent of the plugin's HTTP server process and stores its private identity outside the web root.

Configure:

- `CORE_API_BASE_URL`: the HTTPS Core origin (no path, query, or credentials).
- `PLUGIN_CORE_PUBLIC_KEY`: the base64url Ed25519 Core public key, provisioned and pinned out-of-band. Do not trust a key merely because it is returned in a registration response.
- `PLUGIN_IDENTITY_FILE`: absolute path for the durable identity file. The development Compose file mounts a persistent volume at `/opt/plugin/storage` and sets this path; the SDK writes the file with mode `0600`.

The standalone runtime uses `Yvsou\\PluginSdk\\RegistrationClient` to submit a signed registration once, then call `poll()` from its existing scheduler. Polling is outbound and short-lived; a pending request can remain pending for days or months without holding a connection open. The client persists its Ed25519 keypair and registration ID, verifies Core receipts against the pinned Core key, and fails closed if the identity file is corrupt.

After Core has separately approved the registration and an administrator has explicitly enabled it, `issueCredential()` obtains a short-lived registration-bound bearer. `CoreApiClient::identity()` and `CoreApiClient::posts()` use that bearer together with a fresh Ed25519 request signature. The plugin never sends a browser user's bearer token to Core.

Approval does not enable API access. Disabled or revoked identities cannot obtain new credentials, and revocation requires a new keypair and registration. Do not enable plugin activation until the complete three-process integration suite has passed.

### Register and poll

After provisioning the pinned Core public key and HTTPS origin, run the one-time registration command from the plugin repository:

```sh
docker compose -f docker-compose.dev.yml exec app php runtime/register.php register
```

Schedule the following command using the plugin application's existing scheduler while approval is pending:

```sh
docker compose -f docker-compose.dev.yml exec app php runtime/register.php poll
```

The poll command is short-lived and makes one signed outbound request; it does not hold a connection open. Use a persisted scheduler/backoff policy (for example 1 minute, 5 minutes, 15 minutes, then hourly) so pending requests can safely remain pending for long periods. After the HTTPS endpoint is deployed and reachable from Core, set `PLUGIN_PUBLIC_BASE_URL` and publish its signed metadata with `docker compose -f docker-compose.dev.yml exec app php bin/publish-runtime-metadata.php`. Both registration commands print only the registration ID, status, and approved scopes; they never print private keys or bearer credentials.
