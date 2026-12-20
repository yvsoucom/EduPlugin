<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later
-->

# EduPlugin isolated backend foundation

This repository is a plugin package, not an in-process Core extension. The
Core plugin loader must not load this package's provider, routes, models, or
migration files. The package is intended to be mounted into a separately
deployed Laravel 12 service.

## Core API boundary

- Use \`CoreApiClient\` for Core-owned identity and membership lookups.
- **Do not pass the user's original Core bearer token to EduPlugin.** The
  current `CoreApiClient` deliberately fails closed; it does not send HTTP
  requests or accept the browser's personal bearer token. Implement the shared
  Core plugin-delegation flow before enabling any service. The plugin must use
  only a short-lived credential bound to the EduPlugin runtime identity, user
  subject, approved scopes, and request context.
- The Core API URL must be an HTTPS URL configured as
  \`EDUPLUGIN_CORE_API_URL\`; redirects are rejected and requests have short
  connect/overall timeouts.
- \`currentUser()\` calls \`GET /api/v1/auth/me\`. The returned Core user ID is
  represented by \`CoreUserContext\` and stored only as an opaque
  \`core_user_id\` reference in EduPlugin-owned data.
- \`domainMembership()\` calls Core's
  \`GET /api/v1/domains/{domainId}/membership\`. Core remains authoritative
  for domain membership and authorization. Core delegation scopes must permit this
  endpoint; do not work around a denial with direct SQL or a broad plugin token.

Never accept a Core user ID from a browser request as identity. Resolve the
current user through Core using a validated plugin-bound delegation. Do not
forward the browser's original Core bearer token. Service methods must not
accept a user bearer token parameter; the request-scoped CoreApiClient is the
only future identity source.

## Database boundary

Configure a dedicated Laravel connection named \`eduplugin\` in the isolated
service and set \`EDUPLUGIN_DB_CONNECTION=eduplugin\`. The Core connection must
remain the Laravel default. \`EduPluginDatabase\` rejects an absent/default
connection and rejects a plugin connection targeting the same physical
database as Core.

All new data access must obtain a connection through
\`EduPluginDatabase::connection()\`. Do not use an unqualified
\`DB::table()\`, default Eloquent connection, or Core database models.

The new schema is under \`database/migrations/isolated\`; it is not registered
by \`EduServiceProvider\` and must be run manually by the isolated deployment
against its dedicated database. Its rollback intentionally fails closed to
avoid accidental loss of education records. Back up the plugin database before
any schema change.

The migration stores Core domain/user identifiers only as opaque values and
creates no Core foreign keys. All foreign keys are between EduPlugin-owned
tables.

## Current implementation limits

This is an integration foundation, not a complete education application:
legacy controllers, models, routes, and views remain disabled and must not be
re-enabled. The new schema is a clean starting point, not an automatic
conversion of the legacy schema. A reviewed legacy-data mapping/import,
course-level authorization policy, exam attempt workflow, grading workflow,
and automated integration tests are still required before activation.

The initial owner-scoped authoring service layer is scaffolded: course create/list/fetch, question create/list/update/publish/delete, and exam create/attach-published-question/publish. These methods derive identity through CoreApiClient and check domain membership, but CoreApiClient currently fails closed because the plugin-delegation endpoint and isolated runtime identity do not exist yet. The methods are therefore not operational and must not be exposed. They do not accept the browser's bearer token or a caller-supplied Core user ID. Question choice replacement and exam composition use database transactions. Questions referenced by exams cannot be deleted because the internal FK restricts deletion.

A PHPUnit unit test covers the Core identity projection. GitHub Actions checks package metadata, PHP syntax for the new isolated code, and unit tests. The workflow must pass on the current branch head before merge.

The service provider remains deliberately inert. Do not register it in Core.
