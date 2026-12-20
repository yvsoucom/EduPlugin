<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later
-->

# EduPlugin security and isolation audit

Audit baseline: `feature/rest-api-isolation` at the 2026-12-20 audit.

## Status

**Not safe to activate or load into the Core process.** The legacy application
is retained for later migration, but its provider is deliberately inert.
Do not enable its routes, models, or migrations until the blockers below are
resolved and tested in the actual isolated runtime.

## Confirmed findings

### 1. Legacy models use Laravel's default database connection

The models under `src/Models` declare legacy tables such as
`EduPlugin_domainCourseExam`, `EduPlugin_domainExamScore`,
`EduPlugin_account`, and `EduPlugin_domainquestion`, but do not declare a
plugin-owned connection. Eloquent therefore falls back to the application's
default connection. In a Core-hosted process this can expose Core database
tables and violates the plugin database boundary.

All education-owned records must be stored in an EduPlugin-owned database.
References to Core users must be opaque Core user IDs, not Core table
relationships or joins. Core-owned identity or authorization data must be
obtained through authenticated, narrowly scoped Core REST APIs.

### 2. Provider previously registered legacy migrations in Core

The previous provider called `loadMigrationsFrom()`. This could cause the
Core migration runner to execute plugin migrations against the Core database.
The provider now performs no route, view, or migration registration.

Plugin-owned migrations must be run only by the isolated EduPlugin runtime
against its explicitly configured dedicated database. Never add these
migrations to Core's migration runner.

### 3. Authorization and object ownership are incomplete

The legacy routes only apply `web` and `auth` middleware. Authentication
alone does not authorize access to a course, question, exam, or score.

Examples observed:
- `ExamController::review()` loads a score by route-model binding and does not
  verify that the current user may review that score.
- `ExamController::grade()` updates the bound score without checking an
  examiner/teacher permission or course ownership.
- `QuestionController::update()` and `destroy()` accept an identifier and
  invoke service mutations without checking course ownership or a policy.
- `QuestionController::create()` and `store()` accept a group/course ID from
  the request without proving that the user may create questions there.

Before routes can be enabled, implement server-side policies for every read
and mutation, scope object lookups to authorized course membership, and test
cross-user and cross-course IDOR attempts. Never rely on hidden frontend
controls or a client-supplied group ID.

### 4. Legacy route/provider integration is inconsistent

The provider previously referenced `src/Http/routes.php`, while the
repository route file is `routes/routes.php`. The route file imports
`Edu\\Http\\Controllers\\`, while the controllers declare
`Plugins\\EduPlugin\\Http\\Controllers\\`. These do not resolve to the same
classes. The provider also attempted to register the migration directory at
a path that does not match the repository's `database/migrations` location.

These legacy integration files remain disabled; correcting paths alone would
not make the application safe.

### 5. Migration and model schema do not agree

The existing migration creates only `domain_questions`,
`domain_course_exams`, and `domain_sub_question_choices`, while the models
expect numerous differently named, legacy-prefixed tables. Column names and
primary-key assumptions also differ. For example, the migration uses
`question_id`, while several models/services use `questionid`.

Do not run the legacy migration as a shortcut. Design a new plugin-owned
schema, validate it against the data model, and provide a reviewed,
non-destructive import plan for legacy data.

### 6. Additional correctness risks

- `QuestionService::deleteQuestion()` deletes the question before deleting
  related rows and does not wrap the multi-table operation in a transaction.
- `QuestionService::updateQuestion()` deletes and recreates subquestions
  without a transaction; partial failure can lose data.
- `QuestionService::getQuestion()` accepts `$status` but does not apply it.
- `ExamController::review()` reads an alias from the legacy account table;
  this must be replaced by an appropriately scoped Core REST lookup or a
  plugin-owned display alias, not direct Core account-table access.
- `ExamController::index()` and `filter()` use the authenticated Core
  user's `username` field as an identity join key. The new design must use
  an opaque Core user ID obtained from the trusted request context.
- `QuestionController::update()` route declares both group and question IDs,
  but the method signature accepts only the question ID. Ownership must be
  checked using both values after routing is redesigned.
- The route file nests duplicate `web` and `auth` middleware and contains a
  redundant `/edu/exams` route inside an `edu` prefix.
- The route file uses POST for deletion and mutation endpoints without
  explicit authorization policies. Use appropriate HTTP verbs and CSRF
  protection where browser sessions are used.

## Required architecture before activation

1. Run EduPlugin in the separately isolated runtime. No plugin PHP may execute
   in the Core PHP process.
2. Configure a dedicated EduPlugin database connection only inside that
   runtime. It must never point at the Core database.
3. Replace all direct Core identity/account access with authenticated Core
   REST APIs. Do not issue a broad plugin token or expose Core credentials to
   plugin code.
4. Store education-owned courses, questions, exams, submissions, scores, and
   aliases in EduPlugin-owned tables. Store Core user IDs as opaque references
   only; do not create Core foreign keys or cross-database joins.
5. Keep plugin migrations outside Core's migration runner. Execute them only
   in the isolated runtime after validating the dedicated database target.
6. Implement authorization policies and object-level ownership checks for
   every endpoint.
7. Add automated tests for database-connection isolation, route registration
   gates, authorization/IDOR, CSRF, validation, transactions, and migration
   target safety.
8. Keep plugin activation and payment-related functionality disabled until
   runtime isolation and security tests pass.

## Implementation progress

The isolated foundation now includes:
- A Composer PSR-4 package manifest for the separately deployed Laravel 12 service.
- A transitional Core REST client scaffold for identity and domain membership. Its current bearer-forwarding behavior is **not approved for deployment**: the user's original Core bearer token must never be forwarded to plugin code. Replace it with the shared one-time handoff and authenticated plugin-server redemption contract before enabling any route.
- An opaque `CoreUserContext`; Core user IDs are stored only as references in plugin-owned rows.
- An explicit database connection guard that rejects the default/Core connection, same database targets, SQLite in-memory storage, and shared database principals.
- A new isolated-only schema for courses, units, knowledge items, question types, questions, exams, attempts, and answers. All foreign keys are internal to EduPlugin.
- An owner-scoped `CourseService` that resolves identity and domain membership through Core REST before accessing plugin-owned data.
- Owner-scoped `QuestionBankService` operations for question creation, listing, update, publish, and delete. Choice replacement is transactional; exam-referenced questions are protected by an internal restrictive foreign key.
- Owner-scoped `ExamAuthoringService` operations for exam creation, attaching published questions, and publishing only non-empty exams. Exam composition is transactional.
- PHPUnit unit tests and a GitHub Actions workflow for syntax and contract checks.

This is still an incomplete application. It does not yet implement student enrollment, instructor delegation, exam attempts, submissions, grading authorization, runtime deployment/health verification, or legacy data import. The old controllers, models, routes, and migration remain disabled and must not be connected to the new schema without a reviewed conversion.

## Current mitigation

The EduPlugin service provider is intentionally inert. It does not register
legacy routes, views, or migrations. This is a containment measure, not a
completed REST integration or a production-ready plugin runtime.

## Follow-up finding: missing Core domain reference must fail closed

A follow-up review found that owner-scoped course reads previously treated a
missing `core_domain_id` as sufficient to bypass the Core domain-membership
check. Although new course creation requires a Core membership response, a
malformed, imported, or manually altered row could therefore become readable
without an authoritative Core authorization decision.

The course listing and single-course lookup now fail closed:

- Courses with an empty Core domain reference are not returned.
- A Core membership lookup must succeed and return `state=member`.
- A malformed domain identifier or Core API failure does not grant access.
- Single-course lookup returns an authorization failure if membership cannot
  be verified; it does not fall back to local ownership alone.

This is a defense-in-depth correction. Student enrollment and instructor
delegation remain unavailable until Core exposes an explicit role/grant
contract. The isolated runtime and activation gates remain unchanged.


## Follow-up finding: plugin identity delegation is not implemented

The current Core API token model authenticates a user but does not authenticate
which remote plugin server is presenting a token. Forwarding the user's normal
Core bearer token to EduPlugin would expose a credential with a broader trust
boundary and would not distinguish EduPlugin from another plugin server.

The shared contract is now defined in the Core repository at
`docs/plugins/PLUGIN_DELEGATION_AND_IDENTITY.md`:

- Core issues a short-lived, single-use handoff code bound to one eligible
  plugin, user, domain context, and Core-approved scope set.
- The EduPlugin server redeems that code using its own supervisor-provisioned
  server identity (prefer per-plugin mutual TLS).
- Core issues a short-lived Core-API delegation token bound to that plugin
  identity, user subject, audience, scopes, domain, and runtime generation.
- Every Core API request must prove the same plugin-server identity; a
  self-asserted plugin ID header is not authentication.
- Core rechecks user status, membership, scope, and object authorization on
  every request. Background jobs use a separate service identity.

The handoff, redemption, and revocation endpoints are not implemented yet.
Therefore EduPlugin must remain inactive, and the transitional bearer-forwarding
client must not be used in a deployed runtime.
