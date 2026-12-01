# D01–D20 fixed domain fixtures

`golden.json` records the v0.2.9 business baseline at
`8639dd37fe58bc808cb0a290b5dab6a190f5bab3`. Money is integer IRR and all wire
quantities/money use decimal strings. The FEFO business day is fixed at
`2026-11-30`; no assertion depends on the wall clock or a real customer database.
All contacts, documents and stock are synthetic.

## Executable checks

```sh
php backend/tests/domain.php
node --test tests/saas-domain-fixtures.test.mjs
```

The PHP suite runs exact-arithmetic, quantity, deterministic FEFO, return-share
and cheque-matrix goldens with PHP 8.4 and `ext-bcmath`. The JavaScript suite runs
compatible pure helpers and selected existing transactions against the repository's
`MemoryDb` harness. It never opens the user's IndexedDB. The harness is **not**
evidence of MySQL constraints, row locks, transaction isolation or concurrency.

`php_domain` and `legacy_domain` mark which runtime executes each pure fixture.
`scenario` supplies fixed inputs to legacy transaction tests or an explicit future
acceptance case. `remaining_mysql_acceptance` is a checklist, not a passed test.
Registering all twenty IDs does not mean all twenty PHP services exist.

| Rules | Current executable evidence in these files | Still requires service/database evidence |
|---|---|---|
| D01–D04 | PHP and legacy quantity, unit, rounding and invalid-input cases | Server-owned unit lookup and document snapshots |
| D05 | PHP margin limits; legacy price seed and manual-price preservation | Transactional seed with tenant authorization |
| D06 | PHP exact proportional historical cost; repeated thirds stay 33/33/33 | Coherent inventory reconciliation and final policy on cost rounding |
| D07 | PHP expiry/creation/ID allocation order, today allowed, shortage and invalid date | Locked duplicate-line aggregation, concurrent sale and rollback |
| D08–D10 | Legacy batch rollback, single cheque, immutable contact/unit snapshots | Posted MySQL documents, invoice reservation and audit |
| D11–D12 | PHP remaining/credit arithmetic; legacy payment constraints/unallocated credit | Concurrent collection and composite customer ownership constraints |
| D13 | PHP and legacy complete 4×4 status matrix | Append-only events, permissions and concurrent transition handling |
| D14 | PHP residual sharing and legacy 33/33/34 return sequence | Locked quantity/amount caps and original-line/lot references |
| D15–D17 | Legacy stock-vs-credit, opening stock and price-history goldens | Tenant-scoped atomic persistence and source ledger links |
| D18 | Legacy settings boundaries 0/30/3650 and rejected values | Alert-query boundary cases, including pending cheque day 7/day 8 |
| D19 | Legacy report arithmetic and deterministic ledger ordering | Consistent database snapshot and approved void/correction policy |
| D20 | Legacy malformed backup rejection before replacement | SaaS route boundary; no legacy import, database open or deletion |

## Explicit compatibility decisions

- **D06 remains independent rounded allocation cost.** A lot of 3 units costing
  100 IRR produces costs 33, 33, 33 when sold individually. The suite does not
  pretend this is exact total cost conservation. Changing to 33, 33, 34 for sales
  requires a separate business decision. Return credits already absorb their
  remaining amount on the final return (D14).
- FEFO adds the planned stable lot-ID tie-break after expiry and creation time.
  Undated lots sort after every dated lot, including `9999-12-31`.
- SaaS also caps stored input thousandths. The legacy package/piece parser only
  checked the base result in one path, so the explicitly marked overflow case is
  a new rejection, not claimed legacy parity.
- The persisted margin cap is 50,000 bps. The standalone legacy suggestion
  function permits 100,000 bps; PHP exposes that separate function limit only when
  `settingsBound` is false.
- `Quantity` consumes a **server-loaded or frozen** unit definition. It does not
  authorize a product or trust the browser's factor. `Fefo` consumes locked rows
  for one already-authorized tenant/product and does not perform database access.
- D13 preserves the documented domain matrix. Validation alone does not authorize
  a financial action or replace an append-only cheque event.

## Recorded execution

On 2026-11-30, local PHP **8.4.28** executed **63/63** pure-domain goldens and Node
**24.22.3** executed **39/39** fixture/source tests. These are local checks; they
say nothing about the hosting account's PHP extensions, production state or
staging readiness. The combined project evidence records subsequent MySQL runs
separately.
