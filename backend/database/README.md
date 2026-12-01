# MySQL foundation and recovery contract

These are additive migrations for a **dedicated, initially empty MySQL 8.0 database**, minimum 8.0.22. CHECK constraints require 8.0.16; SELECT-only `FOR SHARE` locking requires 8.0.22. `FOR UPDATE` still requires a write/locking privilege, so read-only policy/document queries use `FOR SHARE` rather than widening permissions. See the [MySQL locking-read privilege contract](https://dev.mysql.com/doc/refman/8.0/en/innodb-locking-reads.html). All 58 application tables and both migration bookkeeping tables explicitly use InnoDB, regardless of the hosting account's MyISAM default. The migration credential must be separate from runtime credentials. No user, tenant, subscription, business row, password or production secret is seeded.

The shipped schema is a foundation, not a claim that every table's application workflow is enabled. Authentication, support grants, billing, adjustments, returns, exports, notifications and synchronization require their own authorization/transaction tests before an external API may expose them. G2-A internal transaction services implement only the scope stated in the backend README.

Migration `005_web_identity` adds two InnoDB tables for identity-session activity and request rate limits. It preserves the first four migration checksums. The identity account uses `identity-grants.example.sql` and the business account retains its separate limited authority. Readiness reads only migration version, checksum and state using the business account.

Migration `006_account_lifecycle` adds five tables for verified identity profiles, one-time challenge digests, encrypted identity email outbox, security events and idempotent tenant creation. User password changes, challenge consumption, session revocation and email outbox writes share a transaction. The business runtime still has no access to password hashes. The identity account cannot read posted business invoices or platform MFA secrets.

## Physical choices

- UUIDs use `CHAR(36) CHARACTER SET ascii COLLATE ascii_bin` instead of G1's suggested `BINARY(16)`. This preserves opaque identifiers and byte-exact equality, makes CLI evidence inspectable without implicit binary conversion, and leaves the wire format unchanged. It costs more index space; capacity still requires staging measurement.
- Business primary keys and foreign keys contain `tenant_id`. Product-specific lot/allocation FKs also contain `product_id`. Receipt-to-invoice FKs include `customer_id`. Return allocations bind the original sale, product and lot, not just an existing lot ID.
- All amounts are signed integer `BIGINT` in IRR and all base quantities are integer gram/piece. Enforced `CHECK` limits match `9007199254740991`. Aggregate caps, exact rounding, balance checks, complete receipt allocation and cumulative return limits require the transaction service; column checks alone cannot enforce a sum over rows.
- Ledger movement source columns are mutually exclusive and reference a purchase line in that lot, a sale allocation for that lot/product, a return allocation, or an approved adjustment line. Direction is checked. Source quantity equality and posting state are checked within the command transaction, not inferred from the existence of an FK.
- One warehouse per tenant is implemented by tenant-scoped balances; multi-warehouse UI is not enabled.
- Customer account events are an operational, rebuildable journal. This schema is not a double-entry general ledger.
- `identity_sessions` are global pre-tenant authentication sessions. They have no tenant authority. A tenant session additionally requires the composite membership and device owner FKs. Platform sessions and MFA are separate tables.
- Financial adjustment tables are reserved structures. No production adjustment/void/refund command is enabled by their presence.
- Dates are UTC `DATETIME(6)` except explicit business calendar dates. Application day calculations use Asia/Tehran.

## Execution and checkpoints

Use the backend migration CLI with a private configuration file outside the project and web document root. It must point at the dedicated staging/test database, never a personal-site database. `status` is read-only.

`MigrationRunner` takes a database-scoped `GET_LOCK` on the same PDO connection for the entire run. It verifies MySQL version, InnoDB, the database's known table/version set, migration source SHA-256, statement SHA-256 and the recorded `SHOW CREATE TABLE` SHA-256 for each already completed table. Schema drift is a hard failure. SQL files are committed with LF endings so source checksums are stable across platforms.

DDL in MySQL implicitly commits. The runner **does not wrap DDL in a fake transaction** and offers no automatic destructive `down` command. Each `CREATE TABLE` completes before its checkpoint is stored. After a failure:

1. Stop application writes. Keep the failed database and private CLI diagnostics.
2. Run read-only `status` using the exact same release.
3. If all existing tables have matching checkpoints and the next table is absent, rerun `migrate`; completed steps are verified and skipped.
4. If `CREATE TABLE` succeeded but the process died before checkpoint insertion, the existing table has no trusted checkpoint. The runner stops. Compare `SHOW CREATE TABLE`, constraints, engine and release SQL. An operator must explicitly authorize a documented repair after inspection; the runner never silently accepts an arbitrary pre-existing table through `IF NOT EXISTS`.
5. If migration source or actual schema differs from its recorded hash, investigate the release mismatch or unexpected DDL. Do not edit stored checksums to suppress evidence. Forward fixes are preferred.

The bookkeeping tables use `IF NOT EXISTS` only for bootstrap and are checked for exact columns/types/collations/primary keys and InnoDB before use. Application tables never use it. A successful table checkpoint is not a backup. MySQL server upgrades can affect `SHOW CREATE TABLE` formatting; rehearse version changes on a restored copy and review the fingerprint difference before upgrading a real database.

The current runner supports initial create-only schema evolution. Future `ALTER` migrations must add an explicit introspection/recovery contract, not relax this runner's parser or rewrite an applied migration.

## Runtime permissions

`runtime-grants.example.sql` is an operator-reviewed **template**, never executed automatically. Replace its database and pre-existing runtime account placeholders in a private staging session. It does not create a user or carry a password. Keep credentials outside the web root and repository.

The template describes the limited G2-A internal purchase/sale service. The migration/test credential must not be reused as the runtime credential. Posted business documents, allocations, movements, customer events, idempotency results and audit records receive only SELECT/INSERT. Lot/balance projection updates, purchase price seeding, tenant-version locking and sale draft posting receive narrowly scoped UPDATE privileges. There are no DELETE, ALTER, DROP, CREATE, GRANT OPTION or global privileges. Authentication and admin workflows need separately reviewed grants before implementation; do not grant broad privileges just to bypass an error.

Database privileges do not replace object-level tenant authorization or the current entitlement/cloud policy. No MySQL account can express the entire per-tenant session policy, so every repository operation still needs a verified tenant context.

The business runtime can read only `users.id`, `users.email_verified_at` and `users.disabled_at`, which are the fields used by `TenantPolicy` and its identity join. It cannot read email addresses or password hashes; an eventual authentication component needs a separately reviewed credential policy. Applying a narrower `GRANT` does not revoke an older broader grant: inspect the existing account's effective grants before staging use. The permission test starts with a fresh synthetic account and explicitly checks both sensitive columns are denied.

`backend/tests/privileges.php` tests the template on a separate empty `anbar_test_privileges` database with an ephemeral restricted account. It checks that purchase/cheque and sale/receipt transactions work and that posted-record rewrites, deletion, DDL, policy rewrites and platform-secret reads fail with permission errors. Its root test connection creates and removes only that synthetic account; it is not a hosting provisioning script. Execution evidence belongs in the G2 test report, not this template.

## Independent recovery

The host's reported weekly, two-version, whole-account restore is not this application's restore procedure. It can replace the personal site as well. The proposed daily/weekly independent off-account backups, encryption/key custody, retention and restore targets still require implementation, destination confirmation and an executed restore drill. No RPO/RTO or host restore is marked passed by these migrations.
