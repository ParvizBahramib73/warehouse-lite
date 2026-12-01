# PHP/MySQL foundation · G2-A

This directory is an **isolated implementation and synthetic test environment** for the approved SaaS design in `docs/saas/`. It is not the deployed application. No legacy IndexedDB reader/importer is included. The production business database must start empty.

## What is implemented

- PHP 8.4, native PDO prepared statements, nonpersistent connections, UTC SQL sessions and exact IRR/base-quantity arithmetic with `bcmath`.
- Six additive schema migrations: 65 application tables and two migration metadata tables, all explicitly InnoDB even when the server defaults to MyISAM.
- Composite tenant/customer/product/lot constraints, migration locking, checksums, schema fingerprints and explicit recovery boundaries.
- Internal tenant context and current membership/permission/entitlement/cloud-state checks. A context accepts an already authenticated user; **it does not authenticate a request**. There is no body/header tenant fallback.
- Internal purchase batch and sale posting proof: exact totals, frozen document units/customer data, lots, FEFO, initial receipt or batch cheque, inventory/customer journals, projections, idempotency, audit and change counter in the same transaction.
- Per-tenant serialization, bounded deadlock retries, deterministic product/lot locking, and read-only reconciliation from a consistent database snapshot. A detected stock mismatch rejects new stock commands; automatic repair is not provided.
- A limited runtime grant template that protects posted records from UPDATE/DELETE and separates platform MFA/session storage. Tests use a real restricted account rather than assuming the template is sufficient.
- CLI runtime probe with no `phpinfo`, environment dump, secret output, network call or DB connection. Its private marker test requires explicit opt-in and all public roots.
- Disabled-by-default temporary Web SAPI probe template: webserver authentication, HTTPS, a short-lived independent token, private configuration/reporting and explicit cleanup. Local tests use synthetic server state; actual cPanel authentication/TLS remain unverified.

The HTTP entrypoint serves liveness, database readiness, account registration and recovery, customer sessions, tenant selection and onboarding, owner membership listing/revocation, and device management. The identity database account has its own grants and requires a configured HTTPS origin. A pre-tenant session carries no active tenant. Tenant creation gives the caller owner membership and leaves entitlement unassigned. See the [staging review status](../docs/saas/STAGING_RELEASE_STATUS.md) for API coverage and deployment gates.

## Runtime and private configuration

Validated target: **PHP 8.4.x, 64 bit, MySQL 8.0.22+ within the 8.0 series**. MySQL 8.0.22 is required so read-only policy locks can use `FOR SHARE` with SELECT privileges. `FOR UPDATE` is used only where the limited runtime account also has an appropriate column UPDATE grant. See the [official locking-read documentation](https://dev.mysql.com/doc/refman/8.0/en/innodb-locking-reads.html).

The core requires `pdo_mysql` and `bcmath`. The future authentication/crypto/email stack also needs the extensions checked by the hosting probe. `composer.json` declares requirements and PSR-4 metadata; there are no downloaded PHP package dependencies. `bootstrap.php` provides the matching local autoloader.

For CLI/CI, supply `ANBAR_ENV=test` (or `development`/`staging`), `ANBAR_DB_HOST`, `ANBAR_DB_PORT`, `ANBAR_DB_NAME`, `ANBAR_DB_USER`, `ANBAR_DB_PASSWORD` and optionally `ANBAR_DB_SOCKET` from the local execution environment. TCP endpoints are restricted to loopback until a verified remote TLS contract is implemented. `production` is deliberately not accepted in this phase.

Alternatively, copy `config.example.php` to a **0600 private file outside the repository and every document root**, then set:

- `ANBAR_CONFIG_FILE`: the absolute private file path.
- `ANBAR_PUBLIC_ROOTS`: a JSON array of every real document root on the account, including the personal website and staging. Paths are verified with `realpath`; `DOCUMENT_ROOT` is also checked when available. Operators must supply the complete list.

Do not put real credentials in the example, shell history, a public directory, a committed `.env`, CI logs or a PR. No existing host credential is required for the synthetic workflow.

## Account email

Registration, resend, and recovery return generic acceptance. Verification requires the one-time code and the password chosen for that registration attempt. This binds the code to its registration intent, including when a second registration was attempted for the same address. Verification codes expire after 30 minutes and reset codes after 20 minutes. Reset revokes prior customer sessions and queues a password change notice.

In the private settings file, set `mail_key_hex` to a generated 32-byte key encoded as lowercase hex. Supply SMTP `host`, numeric `port`, `tls` (`starttls` or `implicit`), `username`, `password`, and the approved `from` email address. The worker `php backend/bin/identity-mail.php` takes a database lock to prevent overlapping runs, sends via verified TLS, and reports aggregate transport acceptance and retry counts. Mail relay acceptance does not verify inbox delivery. The identity CI suite uses an in-memory fake transport. Real SMTP and staging cron dispatch require independent verification.

New outbox rows use OpenSSL AES-256-GCM with a derived key and bind the envelope to its row and challenge. Keep the configured key until pending mail has been drained. An installation with existing unmarked Secretbox rows can drain them with the same key on the updated worker where sodium is available. If sodium is absent, unexpired unmarked rows are deferred and counted as `legacy_blocked`. Drain the new outbox before rolling the application back to a binary that only understands Secretbox. The database schema is unchanged.

## Migrations

```sh
php backend/bin/migrate.php status
php backend/bin/migrate.php apply
```

Use a dedicated empty development/staging database and a separate migration credential. `status` is read-only. `apply` is additive and uses a database-scoped advisory lock. The runtime credential does not have DDL rights.

MySQL DDL implicitly commits; a migration is not a fictitious all-or-nothing transaction. Completed, fingerprinted steps resume; an object created before its checkpoint is an explicit stop for inspection. Do not erase it or rewrite history to make the check green. See [schema, grants and recovery details](database/README.md). The initial runner supports CREATE TABLE migrations; future ALTER/backfill migrations require a reviewed runner extension.

No production seed command, data migration, rollback-by-drop, account creation wizard or bootstrap gift grant is included. Synthetic seed helpers exist only under `tests/` and require `ANBAR_ENV=test` and an explicitly empty `anbar_test_` database.

## Verification

Run without a database:

```sh
php backend/tests/domain.php
php backend/ops/tests/runtime-probe-test.php
python3 backend/ops/tests/staging-web-probe-test.py --php /absolute/path/to/php
node --test tests/saas-domain-fixtures.test.mjs
npm test
npm run build
npm --prefix preview/v0.2 test
npm --prefix preview/v0.2 run build
```

Run against **separate, initially empty, synthetic MySQL databases**:

```sh
ANBAR_DB_NAME=anbar_test_migrations php backend/tests/migrations.php
ANBAR_DB_NAME=anbar_test_integration php backend/tests/integration.php
ANBAR_DB_NAME=anbar_test_privileges php backend/tests/privileges.php
```

All MySQL suites require `ANBAR_ENV=test` and configured test credentials. They refuse to erase an existing database. The privilege suite additionally needs permission to create and remove its own random, temporary test account. That privilege is never granted to the application runtime account.

The workflow `.github/workflows/backend.yml` supplies disposable MySQL 8.0.46 and PHP 8.4, deliberately changes the **test server's** default engine to MyISAM, runs these suites and performs a consistent dump/restore from `anbar_test_integration` into the separate empty `anbar_test_restore`. Restore comparison covers every table, binary/JSON row data, schema fingerprints and both tenants' inventory reconciliation. The temporary dump is synthetic, private to the CI runner and removed at the end of that step.

This is a database restore rehearsal in CI. It does not establish host recovery, offsite backup, encryption, scheduling, retention, RPO or RTO. Exact executed results belong in [the verification record](../docs/saas/G2_FOUNDATION_VERIFICATION.md), not in an assumed green badge.

## Deliberate boundaries before further integration

1. Browser login, registration/email delivery, password reset, session/CSRF/origin enforcement, MFA and admin support access are **not yet implemented or publicly enabled**. Internal contexts and schema are not substitutes for those features.
2. Product reads/export are internal bounded repository methods. Public export still needs the approved reauthentication and privacy gates.
3. Purchase/sale commands are a limited transaction proof, not implementations of all 87 OpenAPI operations. Sale prices currently come from the catalog. Legacy per-line agreed prices/discount authorization must be specified before API integration; the proof does not claim full D07 UI parity.
4. Later receipt, return, cheque-transition, adjustment/void/refund services, aggregate invoice version/If-Match behavior, catalog mutations, sync cursor/outbox and PWA connection remain separate work. Their schema and golden acceptance cases do not mean their command handlers exist.
5. D06 preserves legacy independently rounded acquisition costs (100/3 gives 33+33+33). The PHP return-share helper preserves the final residual (33+33+34). Neither quietly changes the selected accounting policy.
6. Same-origin Admin, three privacy/processing decisions, provider selection, production bootstrap, independent encrypted offsite backups and real-device behavior must pass their own gates.
7. The current PWA source/build, live cPanel version, personal site, DNS/SSL and old IndexedDB were not changed by this branch. Nothing under `backend/` is added to the PWA build allowlist.

The next hosting-specific work is in [HOSTING_STAGING_RUNBOOK.md](../docs/saas/HOSTING_STAGING_RUNBOOK.md). The support response is recorded as **host-reported**, not runtime-verified, in [HOSTING_EVIDENCE.md](../docs/saas/HOSTING_EVIDENCE.md).
