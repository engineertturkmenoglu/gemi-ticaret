# Architecture Decision Records

Format: context → decision → consequences. Status: Accepted unless noted. Newest at the bottom.

---

## ADR-001 — `docs/SPEC.md` is the build prompt; the detailed product spec it references is absent

**Context.** `docs/SPEC.md` contains the "CargoFlow Intelligence — Claude Code build prompt". It
refers to a separate, fuller product specification (initial roles & permissions, UX acceptance
test details, exact screens) as `docs/SPEC.md` itself. That fuller document is not in the repo.

**Decision.** Treat the present `docs/SPEC.md` as authoritative. Where it relies on detail that
is missing (initial role list, permission matrix, screen-level UX), make explicit, documented
assumptions (ADR-008, ADR-009) rather than stall. If the fuller spec is added later, reconcile it
against these ADRs and record every change.

## ADR-002 — Start implementation immediately (overrides SPEC §8 "propose before coding")

**Context.** SPEC §8 asks to stop after inspection and propose the Phase 0 breakdown for approval.
The repository owner explicitly instructed: inspect briefly, write the design docs, then implement
Phase 0 directly.

**Decision.** The owner's direct instruction wins. The Phase 0 slice breakdown is recorded in
`docs/roadmap.md` instead of being submitted for approval first.

## ADR-003 — Single database, row-level tenancy on `company_id`

**Context.** Options: database-per-tenant, schema-per-tenant, shared schema with row scoping.

**Decision.** Shared schema with `company_id` on every tenant-owned table, enforced by a
fail-closed global scope (`CompanyScope`), creation stamping, and cross-tenant tests.

**Consequences.** Simple ops/migrations, enables anonymized cross-tenant benchmarking later.
Isolation relies on code discipline → mitigated by fail-closed scope (ADR-005), mandatory
isolation tests per module, and composite indexes starting with `company_id`. A large tenant can
later be moved to a dedicated DB connection because all access goes through the scope.

## ADR-004 — Global user identity + company memberships; tenant chosen server-side

**Decision.** `users` are global; `company_memberships` link users to companies. The active
company is kept in the session and on `users.current_company_id`, **re-validated against an active
membership on every request** by `ResolveTenant`. No `company_id` from request input is used for
authorization or scoping. Switching company is an explicit POST that is validated and audited.

## ADR-005 — Tenant scope fails closed

**Decision.** Querying a tenant-scoped model with no tenant context throws
`TenantContextMissing`. Platform code must call `TenantContext::runAsSystem()` explicitly.
Creating a tenant record whose `company_id` differs from the context throws
`CrossTenantWriteAttempt`. Foreign-tenant ids resolve to 404.

**Consequences.** Bugs surface as exceptions in tests instead of silent data leaks. Seeders,
console commands and platform jobs must opt out explicitly (greppable).

## ADR-006 — Internal bigint `id` + external `ulid`

**Decision.** Tables keep an auto-increment bigint primary key for joins and Spatie compatibility,
plus a unique `ulid` column. Routes, API payloads, exports and URLs only ever expose the ULID
(`getRouteKeyName() = 'ulid'`).

## ADR-007 — Spatie teams for per-company roles; system roles global and immutable

**Decision.** Spatie Laravel Permission v8 with `teams = true`, `team_foreign_key = company_id`,
and a custom `TenantPermissionTeamResolver` that reads `TenantContext` (single source of truth).
System roles: `company_id = NULL`, `is_system = true`, permissions defined in code and synced by
`cargoflow:sync-permissions`; tenants cannot edit/delete them. Custom roles are tenant rows.
A user can only create/edit a custom role with permissions they themselves hold. Custom role
names may not collide with system role names. Code checks permissions, never role names.

## ADR-008 — Initial system roles (assumption, see ADR-001)

| Key | Intent |
|---|---|
| `owner` | Company owner. All permissions. |
| `administrator` | Company settings, users, roles, audit; all operational modules. |
| `operations_manager` | Runs operations end-to-end: operations, cargo, SOF, logistics, reconciliation, laytime, cases. |
| `commercial_manager` | Trader/chartering: counterparties, contracts, claims, finance view, reports. |
| `port_operator` | Port-side: SOF, discharge measurements, documents on their operations. |
| `logistics_coordinator` | Carriers, assets, drivers, transport legs, trip import, measurements. |
| `field_operator` | Mobile capture only: trips and weighbridge tickets. |
| `finance_manager` | Costs, invoices, invoice approval, P&L, FX, claims settlement. |
| `executive` | Read-only dashboards, reports, "Explain this operation". |
| `auditor` | Read-only across modules + audit log. |

Tenants create additional custom roles from the same permission catalog.

## ADR-009 — Auth with Laravel Fortify; Blade + Tailwind v4 + Alpine; no SPA

**Context.** Laravel 13 starter kits target Livewire/React/Vue. The product needs
server-rendered, low-bandwidth, mobile-first screens and fully translated, testable auth flows.

**Decision.** Laravel Fortify (headless) for login, logout, registration, password reset, email
verification, profile update, password change and TOTP two-factor authentication with recovery
codes. Views are our own Blade templates. Alpine.js for small interactions. Livewire may be added
per-screen later if a screen needs it (new ADR). Passkeys (Fortify supports them) are deferred.

## ADR-010 — Tamper-evident audit: per-company HMAC hash chain

**Decision.** `audit_logs` rows are chained per company (platform chain for company-less events):
`hash = HMAC-SHA256(AUDIT_HMAC_KEY, canonical_json(fields) . previous_hash)`, with gapless
`sequence`. The chain head row is locked with `SELECT … FOR UPDATE` inside the business
transaction. Eloquent refuses update/delete; MySQL triggers block `UPDATE`/`DELETE` on
`audit_logs`. `cargoflow:audit-verify` re-verifies chains. Each row stores `key_id` for rotation.

**Consequences.** Audit writes are serialized per company (acceptable at expected write rates;
revisit with batching if needed). An attacker with DB write access but without the key cannot
forge a consistent chain; anchoring chain heads externally is a later hardening step.

## ADR-011 — Quantities in base units with exact decimal factors

**Decision.** Mass stored in kilograms `DECIMAL(20,3)`, volume in litres `DECIMAL(20,3)`, counts
in pieces `DECIMAL(20,0)`. Every stored quantity also keeps the originally captured value and unit
for evidence. Conversions use exact decimal factors via `brick/math`. Wet↔dry (moisture) and
volume↔mass (density/VCF) are domain calculations, not unit conversions.

## ADR-012 — Money as `DECIMAL(20,4)` + ISO currency; `brick/money` in PHP

**Decision.** Four decimal places at rest (covers unit prices and rates finer than minor units);
presentation rounds to the currency's minor units with an explicit rounding mode (HALF_UP unless a
contract says otherwise). Cross-currency operations require an explicit `ExchangeRate`
(rate `DECIMAL(20,10)`, source, date). No implicit conversion anywhere.

## ADR-013 — PHP 8.4 runtime in containers; tests run on MySQL

**Decision.** Docker image uses PHP 8.4-FPM (Composer platform pinned to 8.4). The test suite runs
against MySQL 8.4 (`cargoflow_testing` database) inside the Compose stack to keep decimal, JSON,
collation and trigger behaviour identical to production. No SQLite test shortcut.

## ADR-014 — UTC `datetime` columns

**Decision.** `app.timezone = UTC`, MySQL session `time_zone = '+00:00'`, `datetime` (not
`timestamp`) columns. Display conversion only via `TimezoneResolver` + `DisplayTime`
(port tz for operational events → user override → company default).

## ADR-015 — Registration is self-serve and creates a company

**Decision.** Registering creates the user, a company (with locale, timezone, currency and unit
defaults the user can change later), an active membership and the `owner` role, in one transaction
with audit entries. Joining an existing company happens via invitation (Phase 1).

## ADR-016 — Permission catalog covers all planned modules from day one

**Decision.** The code-defined permission catalog includes permissions for later phases so the
role matrix, system roles and custom-role UI are stable from Phase 0. Permissions for unbuilt
modules gate nothing yet; they are not placeholders for fake features but the authorization
contract later slices implement.

## ADR-017 — Audit writes: explicit semantic events + generic model diffs

**Decision.** `AuditLogger` is the only writer. Models that hold business state use the
`Auditable` trait (created/updated/deleted diffs, redacted attributes). Actions additionally record
semantic events that a diff cannot express (login, company switch, role permissions changed,
overrides with reason). Canonical hashing sorts JSON object keys recursively because MySQL JSON
columns do not preserve key order (verified by test). Timestamps are hashed with microseconds.

**Consequences.** The immutability triggers need `log_bin_trust_function_creators=1` (or SUPER)
on MySQL with binary logging — set in `compose.yaml`; managed MySQL (RDS/Cloud SQL) needs the
equivalent parameter group setting. Audit rows have no cascading foreign keys; users and
companies are deactivated, never hard-deleted, while audit rows reference them.

## ADR-018 — Strict Eloquent, account-enumeration resistance, system fonts

**Decision.**
- `Model::shouldBeStrict()` outside production: lazy loading (N+1), silently discarded
  attributes (e.g. an attempted `company_id` mass assignment) and missing attributes throw.
- The forgot-password endpoint answers identically whether or not the account exists
  (`GenericPasswordResetLinkResponse`); failed logins for unknown emails go to the platform
  audit chain.
- Account-level events (login, password, 2FA, profile) are audited on the chain of the company
  the user is working in (`UserEventCompany`), or on the platform chain if there is none.
- The UI uses the system font stack: no third-party font download on poor port/site links.
- Company switching posts the target ULID in the body; it is only a candidate re-validated
  against an active membership (works without JavaScript).

## ADR-019 — Roles have no global tenant scope; catalog seeded as reference data

**Decision.**
- `Role` deliberately has no global scope. Spatie builds one global permission cache from
  `Permission::with('roles')`; a tenant scope there would cache one tenant's view for everyone.
  Tenant isolation for roles is enforced by `Role::visibleToTenant()` and a tenant-aware
  `resolveRouteBinding()` (foreign custom roles → 404), covered by cross-tenant tests.
- `ResolveTenant` unsets the user's cached `roles`/`permissions` relations after setting the
  tenant, so a relation loaded under another company can never answer a permission check.
- The permission catalog and system roles are applied by a reference-data migration
  (`seed_permission_catalog`) that calls `SyncPermissionCatalog`, and by
  `cargoflow:sync-permissions`, which **must run on every deploy** after `migrate`.
- Anti-escalation: an actor may add/remove only permissions they hold in the current company;
  permissions already on a role that the actor does not hold are preserved. Enforced in the
  FormRequest (message) and again in the Action (exception).
- Custom role names may not equal a system role key or its label in any enabled locale.
- A custom role still assigned to members cannot be deleted.
- `Relation::enforceMorphMap()` gives stable polymorphic names (`user`, `company`, `role`, …) so
  hashed audit rows and role assignments survive class renames.
- Translation keys never contain dots (`audit.events.role_created`), because the translator reads
  dots as nesting; enum values keep their dotted form.

## ADR-020 — Currency reference data, display formatting, owner locale

**Decision.**
- `currencies` holds current ISO 4217 codes from brick/money's dataset; precious metals, SDR,
  bond units, fund and test codes are inactive (real X-currencies such as XOF/XAF stay active).
  `companies.reporting_currency` references it. Localized names come from symfony/intl.
- Money keeps 4 decimals at rest; constructing a Money with more precision throws instead of
  rounding silently. Multiplication rounds HALF_UP explicitly. Display rounds to minor units.
- Mass/volume display units are enums cast on `Company`; storage is always base units.
- Self-registration no longer pins the owner's personal locale, so the owner follows the company
  default (found by the browser check of company settings).
- Company settings changes record one semantic `company.settings_updated` event with a diff;
  the generic model diff is suppressed for that save (`withoutGenericAudit`).
- The schema guard test rejects FLOAT/DOUBLE/REAL and `timestamp` columns and requires tenant
  tables to have an index starting with `company_id`.

## ADR-021 — Membership rules are permission-based; invitations carry a hashed secret

**Decision.**
- **Administration retained:** after any role or status change, at least one *active* member must
  hold every administration permission (`users.manage`, `roles.manage`,
  `company.settings.manage`). Checked in SQL inside the transaction; violations roll back. This
  replaces a role-name "last owner" rule.
- **No managing upwards:** an actor may manage (roles, suspension) only members whose permission set
  is a subset of the actor's, and may only grant roles whose permissions they hold. Members cannot
  suspend themselves. Suspension keeps roles so reactivation restores access.
- **Invitations:** a 64-character random token is emailed; only its SHA-256 is stored. Links expire
  (default 7 days, `INVITATION_TTL_HOURS`), are single-use (row lock on accept), are revoked when
  re-inviting the same address, and must be accepted by an account with the invited email.
  Accepting verifies that email. Public invitation routes are throttled and use a reviewed
  system-mode lookup that requires both ULID and token.
- The invitation email is a queued notification dispatched after commit, rendered in the company's
  default language; the plain token exists only in that job payload and the email.

## ADR-022 — Personal data vs. an immutable audit trail (KVKK/GDPR)

**Context.** The audit log is append-only and hash-chained; KVKK art. 7 / GDPR art. 17 require that
personal data can be erased. Both cannot hold if personal values are written into audit rows.

**Decision.**
- Models declare `PERSONAL_DATA` attributes. The `Auditable` trait records that such an attribute
  changed but stores `[personal data]` instead of the value. The audit trail stays verifiable and
  never needs rewriting.
- Erasure is anonymization (`AnonymizeContact`): personal fields cleared, `anonymized_at` set, the
  record and its references kept; anonymized contacts cannot be edited back.
- Counterparties are archived, never deleted, because operational and financial records refer to
  them.
- Every list/search/export endpoint is tenant-scoped through the model scope and bounded
  (pagination, `limit 20` autocomplete, chunked streaming export). CSV cells starting with
  `= + - @` are prefixed to neutralize spreadsheet formula injection.
- Later personal-data holders (drivers in Phase 3) follow the same pattern.

## ADR-023 — Shared reference data with tenant extensions; integrations behind null providers

**Decision.**
- `SharedOrTenantOwned` (ports, later commodities/tolerance templates): rows with `company_id NULL`
  are global reference data visible to every tenant; tenants add their own rows. The scope fails
  closed without a tenant; tenants cannot update global or foreign rows (model guard + policy);
  global rows are written only in system mode (idempotent `ReferencePortsSeeder`, run on deploy).
  UN/LOCODE uniqueness is checked against global + own rows, so tenants cannot shadow a
  reference port but foreign tenants' private codes never collide.
- Vessels are tenant-scoped (what one company knows about a ship is its own data). A shared
  vessel registry may come from providers later without schema changes for tenants.
- `VesselDataProviderInterface` is bound to `NullVesselDataProvider` by default
  (`VESSEL_DATA_PROVIDER`). UI features that need a provider render only when `isAvailable()`.
  Enrichment never overwrites values entered by people and records source and time.
- Deadweight is a mass → `deadweight_kg` via `Quantity`; gross tonnage is a dimensionless index.
- The reference port list is a curated subset with approximate coordinates; a full UN/LOCODE import
  is a Phase 8 integration.

## ADR-024 — Commodity-agnostic core: contracts now, strategies later

**Decision.**
- "Cargo" in SPEC §3.1 is implemented as `Commodity` (the definition of a traded good) plus the
  operation-level quantity (slice 1.5). Each commodity declares `CargoType` and `PrimaryMeasure`;
  allowed combinations are enforced in `SaveCommodity` (e.g. dry bulk → weight only, containerized →
  containers only). Moisture can govern only dry bulk or bagged cargo reconciled by weight.
- Strategy selection is a pure function `ReconciliationStrategyKey::for(type, measure)`; liquid bulk
  reconciled by mass uses the weight strategy. Strategies register through the container tag
  `reconciliation.strategies`; with none registered the engine throws
  `ReconciliationNotAvailable` rather than inventing numbers. Per SPEC §3.5, bodies of
  BulkWeight/UnitCount land in Phase 4 and the LiquidVolume stub in Phase 2; no empty placeholder
  classes are shipped now.
- `ReconciliationResult` enforces: at least one explained line, one dimension throughout, variance %
  at 4 decimals with HALF_UP (zero reference → 0), confidence = weakest line (never stated by the
  strategy), and a SHA-256 fingerprint for persisted runs.
- Tolerance semantics (deterministic, `ToleranceCalculator`): band = max(reference × tolerance %,
  minimum tolerance); allowed shortage = reference × expected loss % + band; allowed excess = band.
  Without a matching profile, variances are reported but never judged "within tolerance".
- `DataConfidence` order (strongest → weakest): confirmed, surveyor, imported, ai_extracted,
  calculated, estimated, disputed, missing.

## ADR-025 — Operation lifecycle, exception-first attention, schema naming

**Decision.**
- The lifecycle is a single explicit table (`OperationStateMachine::nextStatuses`) plus guards that
  return translated blockers; the UI shows blocked next steps with their reasons instead of hiding
  them. There is no generic "set status". `reconciled` stays unreachable until Phase 4 provides a
  reconciliation run — no shortcut. Every status (including open ones) is proven to reach an end
  state by a test.
- Commodity, ports, supplier/buyer and BL quantity/date lock once an operation is completed;
  corrections after that belong to reconciliation/claims with their own trail.
- Attention rules live in `OperationAttention` twice — per model (`reasons()`) and as a SQL scope
  for counts — and a test asserts both select the same operations. Dashboard and list lead with
  the attention count.
- Human references `OP-YYYY-NNNN` come from a per-company, row-locked `company_sequences` counter
  drawn inside the creating transaction (a rollback releases the number).
- Datetime inputs for port events are local to the relevant port and converted to UTC in the
  FormRequest; daylight-saving transitions are covered by tests (Rome, October).
- MySQL identifiers are limited to 64 characters: composite indexes on long table names get
  explicit short names. (A too-long generated name broke a migration mid-way; the failed
  migration then left a lock that made later test runs deadlock — always run migrations with a
  timeout and read the first error.)

## ADR-026 — Documents are evidence: private, fingerprinted, verified on read

**Decision.**
- Files live on the private `documents` disk under a random path (`{company ulid}/{yyyy}/{mm}/{ulid}.bin`);
  no public link exists and Laravel's local-disk file serving is disabled.
- Content type is sniffed from the bytes with `finfo` against an allow-list (PDF, JPEG/PNG/WebP/HEIC,
  DOCX/XLSX, CSV, TXT), max 25 MB. Client names/extensions are never trusted (a PHP payload named
  `invoice.pdf` is rejected — this was caught by a test: the framework's extension-based guess would
  have accepted it).
- SHA-256 is recorded at upload and re-checked on every download; a mismatch returns 409, logs
  critical and writes `document.integrity_failed` to the audit chain. Duplicates (same hash on the
  same record) are refused.
- Access requires the document permission **and** view access to the parent record; parents are
  resolved through their tenant scopes, so foreign documents are 404. Downloads are audited and
  served as attachments with `nosniff`, `no-store` and a sandbox CSP; filenames are sanitized.
- Removal is a soft delete that keeps the stored file.

## ADR-027 — Contract terms are structured data, the signed paper is evidence

**Decision.**
- Terms are typed columns (not free text) because later engines consume them: discharge rate,
  laytime basis and notice time feed laytime (Phase 5); demurrage/despatch rates and currency feed
  demurrage; `claim_time_bar_days` drives the time-bar countdown; price basis/formula and unit
  price feed provisional/final invoicing (Phase 6). The signed original is attached as a
  `Document` and never parsed silently (AI extraction in Phase 7 proposes, humans confirm).
- A demurrage rate without a claim time bar is rejected: an unrecorded time bar is how demurrage
  money is silently lost (SPEC §4).
- Prices keep their original currency at 4 decimals and are only formatted, never converted.
  Index-linked prices are recorded verbatim with `price_basis = formula`.
- Counterparty roles must fit the contract type (sales→buyer, purchase→supplier, charter/COA→
  shipowner or charterer, logistics→carrier). Contracts link only to operations carrying the same
  commodity; links and unlinks are audited.

## ADR-028 — Statement of facts: faithful record first, consistency as warnings

**Decision.**
- Laytime-relevant meaning lives in `SofMilestone` on **system** event types only (arrived, NOR
  tendered/accepted, berthed, commenced/completed cargo, documents on board, sailed). Companies add
  their own vocabulary (inspections, local stoppages) that the laytime engine treats as plain
  events/periods — company naming can never change laytime semantics.
- Stoppages and waiting times are single **period** events (start + optional end) instead of
  start/end pairs, removing a whole class of pairing errors; an open period is "ongoing".
- Hard rules (reject): future times beyond 30 min clock skew, end ≤ start, end time on instant
  types, inactive or foreign types, source documents not attached to the same operation, changes on
  closed/cancelled operations. Soft rules (warn): milestones out of natural order, repeated
  milestones, overlapping periods of the same type, periods open > 24 h. A signed SOF must be
  recordable as signed; its inconsistencies are evidence in laytime disputes.
- Times are entered in the local time of the port on that side (Taranto for load, Iskenderun for
  discharge) and stored in UTC; the timeline groups by the port's local calendar day.
- Corrections require a reason and write a visible `sof_event_revisions` row plus a
  `sof.event_revised` audit entry with the reason (the generic diff is suppressed). Removal is a
  soft delete with a mandatory reason, listed under "removed events".
- Unknown or foreign referenced ULIDs (source documents, types) fail validation explicitly rather
  than being silently dropped by the tenant scope.

## ADR-029 — Port-call progress is derived, suggestions are confirmed by people

**Decision.**
- `PortCallProgress` is a pure function of SOF events and "now": state = highest milestone reached
  (plus "stopped" while a stoppage is open during cargo work); stoppage time is the **union** of
  stoppage periods clipped to the commenced→completed window, so overlapping recorded stoppages are
  never double counted; events after "now" are ignored (snapshots as of a moment). These are
  operational figures; charter-party laytime rules (SHINC/SHEX, notice time, deductions) belong to
  the Phase 5 engine.
- The SOF never changes the operation status by itself. When the discharge SOF implies a later
  status, the operation page proposes the next single transition with a prefilled reason citing
  the SOF event; the attention list flags "status behind SOF". The PHP rule and the SQL rule share
  one mapping (`StatusSuggestion::milestonesAhead()`) and are parity-tested, including removed events
  and load-side events (which never imply a discharge status).
- Evidence first: if an operation keeps a discharge SOF, it cannot be moved to Completed until the
  SOF records completion of cargo operations. Operations without any SOF keep the manual path.

## ADR-030 — Liquid volume reconciliation stays a stub until its maths is proven

**Decision.** `LiquidVolumeReconciliation` implements the strategy interface and defines its inputs
(`LiquidVolumeInputs`: ship's figures, shore tank, ROB, OBQ, each with a surveyor-stated VCF), and
the one unambiguous calculation (gross standard volume = gross observed volume × VCF, VCF at 5 dp,
plausibility-checked). It is **not** tagged into `reconciliation.strategies`, and `reconcile()`
throws `ReconciliationNotAvailable`, so liquid cargo is never presented as reconciled. ASTM D1250
table lookups, BS&W, vessel experience factor and volume-to-mass conversion are left for the real
implementation; they map to Phase 3 `MeasurementEvent` points without schema change.

## ADR-031 — Fleet identity and driver data minimisation

**Decision.**
- Asset identifiers are matched on a normalized key (ASCII, upper case, alphanumerics only) so a
  weighbridge ticket "31-abc-123", a spreadsheet "31 ABC 123" and a clerk's "31ABC123" resolve to the
  same truck; uniqueness is per company and asset kind. Containers must pass the ISO 6346 check digit.
- Drivers are records, never users. National ID numbers are not stored: an HMAC-SHA256 fingerprint
  (keyed with `APP_KEY`) detects duplicates and the last four digits help people recognise the
  driver. Name, phone, licence, fingerprint and last four are `PERSONAL_DATA` (audited without
  values) and are wiped by anonymization; the anonymous driver record remains so trips and
  measurements keep their evidence chain. Rotating `APP_KEY` invalidates duplicate detection for
  existing fingerprints (acceptable; noted for key-rotation runbooks).

## ADR-032 — Trips are generic legs; measurements are append-only evidence

**Decision.**
- A truck trip is a `TransportLeg` with mode `truck`; the same tables will carry rail, barge and
  container legs. Measurements are `MeasurementEvent`s keyed by `MeasurementPoint` (weighbridge_port,
  weighbridge_dest, later draft_survey, shore_tank…), so reconciliation strategies read one shape.
- Field reality wins: an unregistered plate is recorded as captured (normalized) and flagged; it is
  matched to the fleet register when known. Carrier is inferred from the matched asset if not given.
- A weighbridge reading is gross + tare (net derived, and a stated net must agree) or a net only;
  the ticket's value and unit are kept next to the base-unit figures.
- Measurements are never edited: a correction writes a new measurement that supersedes the old one
  (reason mandatory, audited); figures and summaries use current rows only. Cancelling a trip keeps
  its measurements but excludes them from totals.
- Offline-ready from the start: loads are idempotent on `client_uuid` (unique per company; reuse on
  another operation is rejected) and a retried arrival on an already delivered leg is a no-op.
- Trips can be recorded from arrival until the operation is closed; weighing times cannot be in
  the future and arrivals cannot precede departures (the same minute is accepted: tickets are
  entered to the minute). Local times use the discharge port's time zone.

## ADR-033 — Offline capture: device queue + idempotent same-origin JSON API

**Context.** Weighbridges and destination yards often have no signal; losing or double-counting a
truck ticket directly distorts reconciliation.

**Decision.**
- The offline screen (`/operations/{op}/trips/offline`) is a normal authenticated Blade page with an
  Alpine component. A service worker (`public/sw.js`) caches only built assets (cache-first,
  content-hashed) and the offline page plus its bootstrap JSON (network-first). Non-GET requests
  and every other page are never cached, so no tenant data leaks into a shared cache beyond the
  screen the user already opened.
- Captures are stored in IndexedDB on the device with a client-generated UUID, then sent
  sequentially (loads before arrivals) on `online`, on an interval and manually. The API
  (`/capture-api/operations/{op}/…`) uses the session and CSRF token — no separate API tokens — and
  is tenant-scoped like the web routes (foreign operations are 404).
- Idempotency: loads on `transport_legs.client_uuid`, arrivals on `measurement_events.client_uuid`
  (unique per company). A replay returns 200 with the same leg; a UUID reused for another
  operation or leg is a 422, never a silent replay.
- An arrival of a truck loaded offline references the load's client UUID; if that load has not
  reached the server yet the API answers `422 leg_unknown` and the device keeps the arrival queued.
  If the load was rejected, the device marks the arrival rejected instead of retrying forever.
- Business-rule failures come back as 422 JSON with a translation key as `code`; the device shows
  them as rejected items the user can retry or remove. 401/419 keep the queue and ask the user to
  sign in again.
- Weighing times are entered as port-local wall-clock time; the device computes its default with
  `Intl` in the port's zone, independent of the phone's own time zone.

**Consequences.** Clearing browser data before sync loses unsent captures (shown as a count on the
screen). Photos/attachments are not queued yet (Slice 3.4).

## ADR-034 — Ticket photo checks are evidence indicators, not gates

**Context.** SPEC asks for geotag + EXIF verification of weighbridge ticket photos to show the leg
was physically where and when it was recorded and to flag edited images. EXIF is easy to strip and
can be forged; phones often omit GPS.

**Decision.**
- A photo creates a `PhotoEvidence` row next to the measurement; the measurement is never edited and
  never rejected because of its photo. The file is an operation document (sniffed MIME, SHA-256) and
  cannot be deleted while it is evidence (same for SOF/measurement source documents).
- Checks are deterministic (`PhotoVerifier`) with thresholds in `config/cargoflow.php`:
  distance to the reference location (the capture device's position when recorded, otherwise the
  discharge port for port tickets) > 1.5 km; capture time vs weighing time > 45 min; capture after
  upload; image-editor `Software` tag; `DateTime` later than `DateTimeOriginal` by > 2 min; the same
  file (hash, within the tenant only) attached to another weighing; a destination ticket
  photographed at the port.
- Findings are split into **inconsistencies** (status `review`) and **limitations** (no EXIF, no GPS,
  no reference location, camera time zone assumed → status `partial`). `consistent` requires both
  place and time to have been checked. Missing data is never presented as fraud.
- EXIF rationals are converted exactly (brick/math); the haversine distance uses floats and is
  stored in whole metres — acceptable because it is an indicator, not a quantity or money figure.
- Destination sites have no coordinates yet, so destination photos can only be compared with the
  device position or flagged as taken at the port; site geofences come with destination master data.
- Only JPEG/TIFF EXIF is read (PHP `exif`); HEIC/WebP/PNG photos are stored and marked `no_metadata`.
  Offline-queued captures do not carry photos yet.

## ADR-035 — Spreadsheet imports: validate everything first, commit through capture actions

**Context.** Carriers and weighbridge operators send trip lists as Excel/CSV with their own headers,
Turkish or English, comma or point decimals and local date formats. A bad import silently distorts
reconciliation; a repeated import doubles quantities.

**Decision.**
- Flow: upload (file stored as an operation `import_file` document, reused when the same bytes are
  uploaded again) → column mapping proposed from EN/TR header synonyms plus guessed date format and
  decimal separator → validation of every row with the same rules as live capture → preview with
  per-row errors/warnings and a CSV error report → commit via a queued job. Nothing touches trips
  before commit; validation can be re-run until then.
- Parsing is exact: numbers become decimals (no floats; XLSX numeric cells use PHP's shortest
  round-trip string), times are wall-clock in the discharge port's zone stored as UTC, formats are
  strict (31.02 is an error, not 03.03). CSV delimiter and Windows-1254 encoding are detected.
  Files are limited to 5,000 data rows; OpenSpout streams them.
- Idempotency: each row's fingerprint (operation, normalized plate, port time, port net, port ticket)
  maps to deterministic UUIDv5 client UUIDs for the leg and destination measurement, reusing the
  offline-capture idempotency (ADR-033). Repeats inside a file, trips already in the operation, job
  retries and two previews of the same file committed one after the other all end as duplicates, never
  as second trips.
- The job calls `RecordTruckLoad` / `RecordTruckArrival` as the uploading user with confidence
  `imported`; rows refused at commit time (e.g. operation closed meanwhile) are `failed` with the
  reason. Unknown carrier/driver names are warnings, not errors (fleet register carrier still applies).
- The error report neutralises spreadsheet formula injection. Import files cannot be deleted while a
  batch refers to them. Permission `trips.import` plus access to the operation; batches are
  tenant-scoped (foreign ULIDs are 404).

## ADR-036 — Vessel quantity figures are measurement events with a port side

**Decision.**
- BL, draft surveys and ship's figures are `MeasurementEvent`s (no transport leg) rather than columns on
  the operation, so reconciliation reads one evidence shape (SPEC §3.2). A fixed `VesselFigureKind`
  maps each business figure to point + method + new `port_side` column; `MeasurementMethod::Declared`
  marks figures stated on a document (BL, ship's figure) rather than measured.
- Several current figures of one kind may coexist (e.g. receiver's and independent draft surveys); the
  reconciliation decides which it uses and shows all.
- Moisture is stored on the wet figure it belongs to (wet basis %) and accepted only for
  moisture-governed commodities; dry quantities are always derived, never stored.
- The operation's `bl_quantity` stays a planning field; the BL figure with its reference/document is the
  reconciliation evidence.
- Recording requires `operations.update` on a non-terminal operation; viewing follows operation access.
  Times are entered in the local time of the figure's port.

## ADR-037 — Bulk weight reconciliation: a quantity chain with an honest headline

**Decision.**
- A strategy = loader (reads current, tenant-scoped evidence) + pure calculator (all mathematics, unit tested
  against independently computed figures). Consumers read `ReconciliationResult` only.
- The result shows the whole chain — load survey vs BL, discharge survey vs load survey, port weighbridge total
  vs discharge survey, destination vs port on delivered legs, ship's figures vs surveys — plus one headline:
  - **final**: outturn − BL, where outturn is the discharge draft survey, or the port weighbridge total once
    discharge is complete (noted); operation-scope tolerance profile;
  - **provisional**: destination − port over delivered trips while no outturn exists; leg-scope profile.
  No verdict is given on the weighbridge total while discharge is in progress.
- Moisture-governed cargo is compared on a dry basis only when both figures carry moisture; otherwise wet, with a
  note — never a silent mix.
- Several current figures of one kind: the strongest confidence, then the latest, is used and the choice is noted.
  A BL taken from the operation record (no figure) is `estimated`.
- Financial exposure = (shortage − expected loss)⁺ × contract unit price, valued at the purchase contract (cost of
  goods lost), else the sales contract (noted); formula prices are not valued. It is shown even within tolerance
  because the loss is real even when not claimable.
- Confidence of the result = weakest line behind the headline.
- Runs are stored append-only with input hash and result fingerprint; saving with unchanged inputs returns the
  latest run. The page always calculates live and flags when the latest saved run is stale. Viewing requires
  `reconciliation.view`, saving `reconciliation.run`.

## ADR-038 — Unit count reconciliation and secondary measures

**Decision.**
- Counted cargo reconciles on pieces: BL count vs discharge tally (headline, operation tolerance profile), load
  tally vs BL, and sound units (tally − damaged) vs BL. Damaged units are recorded on the tally they were found
  in (`damaged_base`, included in the count), never as a separate negative figure.
- Figures may be recorded in any dimension the commodity is measured in (primary + secondary measures); a draft
  survey must be a weight and a tally a count. Weight is compared as information when both BL weight and an
  outturn weight exist; it never overrides the count verdict.
- Exposure values missing units beyond expected loss plus all damaged units (damage is claimable even within
  tolerance), at a contract price per piece. A price per another unit is not converted (no average piece weight
  is guessed) and is noted.
- Without both a BL count and a discharge tally the reconciliation is not possible and says which figure is
  missing; there is no provisional stage for counted cargo yet (partial tallies arrive with leg-level counts).

## ADR-039 — Anomalies: deterministic rules, one record per rule and subject, people decide

**Decision.**
- Rules (v1): trip shortage / gain beyond the leg tolerance profile (shortage severity by % of port net: ≥5
  critical, ≥2 high, ≥1 medium; any gain ≥1 % high); truck overdue in transit (3 × the operation's median
  delivered transit time, at least 2 h, or 24 h until five trips are delivered; > 2 × threshold high);
  vehicle not in the fleet register (low); ticket photo needing review (high for reuse, destination at port,
  editing software or post-capture modification); ticket number reused at the same point (high); net above
  vehicle capacity + 2 % (medium); BL below contract minimum = quantity × (1 − tolerance %) (deadfreight,
  high from 5 % short); reconciliation headline outside tolerance (high when final, medium provisional).
- `SyncAnomalies` is idempotent: one row per (rule, subject) dedupe key; findings refresh open/acknowledged rows
  without audit noise; a vanished condition resolves the row (system), a returning one reopens it; dismissed
  rows stay dismissed (a person decided, reason mandatory, audited as `anomaly.triaged`). People cannot set
  "resolved".
- Detection is triggered by model events on legs, measurements, photo evidence and operation status (queued
  job unique until processing, dispatched after commit), paused for seeders and imports which trigger once at
  the end, and scheduled hourly for time-based rules.
- Context is stored locale-neutral (numbers, rule and flag keys) and formatted in the reader's locale and
  preferred unit.
- New permission `reconciliation.triage` (operations manager, commercial manager, logistics coordinator);
  viewing needs `reconciliation.view`. Deploys must run `cargoflow:sync-permissions`.

## ADR-040 — Cases: from detection to recovered money, with evidence

**Decision.**
- A case can be opened blank, from an exception or from a saved reconciliation run. Drafts are proposals the user
  confirms: type suggested from the rule, counterparty from the trip's carrier / the contract / the supplier, quantity at
  stake from the finding, detected value = quantity × contract price (ContractPriceResolver) or the run's exposure, and
  an evidence pack (exception, trip, current measurements, photos, run and its figures). Open exceptions put into a case
  are acknowledged with the case reference.
- Workflow guards: submitting needs a counterparty and a positive claimed amount; "recovered" needs money actually
  recorded; write-off and reopening need a reason; closed cases are read-only until reopened. Status changes and
  recoveries are audited semantically and written to the case timeline.
- The recovered amount is never typed: it is the sum of recovery entries in the case currency (no FX; the currency is
  locked once money is recorded). KPIs are grouped per currency — detected, claimed, recovered, written off, recovery
  rate — never summed across currencies.
- Evidence must belong to the case's operation; references posted from a draft are resolved inside the tenant, so a
  foreign ULID simply does not resolve. Correspondence files are case documents.
- Timeline and recovery dates are calendar days in the company time zone.
- The time bar date on a case is manual here; Phase 5 derives demurrage time bars from contract terms and completion.

## ADR-041 — Operation progress panel: live, deterministic, labelled estimates

**Decision.**
- The operation page shows a live panel computed on request from current evidence (no cached KPI tables yet):
  discharged = port weighbridge net of non-cancelled trips; progress against the BL figure (or the operation's BL,
  labelled estimated); last-24-hour and average daily rates; the contract discharge rate when present (panel turns
  amber when the last 24 h are below it); estimated completion = remaining ÷ last-24-hour rate, shown only while
  discharging and always labelled *estimated*; trip counts, trucks active in 24 h, average payload; the live
  reconciliation headline and exposure; active exceptions by severity and open cases.
- Every figure shows its confidence (weakest weighing confidence, BL figure confidence).
- Sections follow permissions (trips, reconciliation, exceptions), so an executive sees quantities and risk without trip
  details and a field operator sees progress without commercial figures.
- Laytime remaining and demurrage exposure join the panel in Phase 5.

## ADR-042 — Laytime engine rules (v1)

**Decision.** `LaytimeCalculator` is pure and works in whole minutes on UTC instants; calendar rules use the port's zone.
- Allowance: fixed hours from the contract, else cargo quantity ÷ discharge rate per day (half-up to the minute).
- Commencement: NOR tendered + notice time; if cargo work started earlier, at commencement (time used counts); without a
  NOR, at commencement. "Berth or not berth": waiting for a berth after notice time counts unless an excluded SOF period
  covers it. End: completion of cargo; open calculations run until now and are *provisional* (no despatch).
- Exceptions before expiry: excluded SOF periods (default per event type, overridable per calculation); SHEX and SHEXEIU
  except Sundays and holidays even if used (SHEX is read as "even if used" and noted), SSHEX also Saturdays, SHEXUU only
  while work is stopped (any SOF stoppage period). Days are full local calendar days; holiday calendars are an input (none
  configured yet — noted).
- Once laytime has expired, every minute counts as demurrage regardless of exceptions.
- Demurrage = minutes × rate per day ÷ 1,440; despatch = laytime saved × despatch rate ÷ 1,440, final calculations only.
- Not modelled yet (explicit overrides instead): reversible laytime between ports, half-rate demurrage for specific
  events, WIBON/WIPON variants, working-hour (WWD) clocks.

## ADR-043 — Laytime calculations: live, stored snapshots, overrides never hidden

**Decision.**
- The laytime page always calculates live from the current terms, statement of facts and active overrides; "save" stores an
  append-only `LaytimeCalculation` with the full input snapshot (terms, facts, periods, rates, overrides) and result
  fingerprint. Identical inputs reuse the latest saved calculation; provisional inputs include the calculation minute.
- Terms come from the operation's linked contracts in the order voyage charter, COA, purchase, sales (the first one with a
  laytime basis and an allowance). v1 calculates the discharge port; a contract rate is read as a discharge rate, so
  load-port laytime needs a fixed allowance.
- Manual overrides are separate records (never edits of the SOF or contract): field, previous effective value, new
  value, reason, user and time; revoking needs a reason; a newer override of the same fact replaces the older one, which
  stays in the log. The result, the page and each saved calculation show how many overrides were applied. Adding or
  revoking an override and saving a calculation are audited.
- Permissions: `laytime.view` to see, `laytime.calculate` to save, `laytime.override` (commercial manager, owner,
  administrator) to override.
- The operation panel shows laytime remaining or "on demurrage since" with the demurrage amount.

## ADR-044 — Demurrage claims are cases with a direction and an agreed amount

**Decision.**
- No separate `DemurrageClaim` model: a demurrage or despatch claim is a `CaseFile` of type demurrage, so evidence,
  correspondence, workflow, documents and KPIs are shared with other claims. Cases gain `direction` (receivable: we claim;
  payable: a claim against us), `amount_agreed`/`agreed_on`, and links to the laytime calculation and contract.
- A claim drafted from a saved laytime calculation takes its direction from the terms: under a charter party / COA or a
  purchase contract we pay demurrage (payable), under a sales contract the buyer does (receivable); despatch is the
  reverse. Counterparty, detected amount and currency come from the calculation and contract; the claimed amount is
  prefilled only for receivables (owners' actual claim is entered when received).
- Time bar = local completion date at the port + the contract's claim time-bar days. For receivables it is our deadline,
  for payables the date after which the counterparty's claim can be rejected.
- Claimed → agreed → settled are separate figures. The agreed amount is recorded with a date (later agreements replace the
  figure, all stay in the timeline); settled is the sum of recovery/payment entries.
- Submitting a *receivable* demurrage claim checks the document list (saved laytime calculation, SOF, NOR, charter party
  for charters, demurrage invoice); missing documents block submission unless a reason is given, which is recorded in the
  timeline and audit.
- KPIs are grouped by direction and currency (detected, claimed, agreed, recovered/paid, written off).

## ADR-045 — Time-bar alerts: exceptions for everyone, notifications for the responsible people

**Decision.**
- Deadlines are visible to everyone who sees the operation's exceptions: approaching (≤30 days; ≤14 high, ≤7 critical) and
  missed time bars of receivable claims not yet submitted, receivable demurrage claims without a time bar, and payable claims
  received after their time bar. Days are counted in the company's calendar.
- Once a day `cargoflow:time-bar-alerts` notifies, per company, the case owner (if still an active member) or otherwise every
  member who manages claims or cases. Each case alerts once per threshold (30, 14, 7, 3, 1, 0 days, missed) for a given time-bar
  date — only the tightest threshold reached is sent, so a missed run does not flood inboxes, and moving the time bar re-arms
  alerts.
- Notifications go by mail and to an in-app inbox. Database notifications carry `company_id` (users belong to several
  companies) and the inbox and bell only show the current company's.
- Submitting (or closing) the claim stops alerts and resolves the exceptions.

## ADR-046 — Deadfreight valuation and the Phase 5 demo

**Decision.**
- Deadfreight needs no new rate field: a charter party's fixed unit price is its freight rate (the contract form says so).
  A case drafted from a deadfreight exception is valued at the shortfall × that contract's price; the type and direction
  follow the contract (charter/COA → deadfreight payable to owners; purchase → short-load receivable from the supplier;
  sales → payable to the buyer). Formula prices leave the amount empty.
- Demo data completes the laytime story: MV Aurora's provisional charter laytime (on demurrage), and MV Ege Trader —
  completed 80 local days before seeding under a sales contract with laytime terms, a saved final calculation and a
  demurrage receivable in evidence gathering with SOF/NOR/invoice missing and its time bar ten days away.

## ADR-047 — Stored FX rates: explicit, dated, sourced, and never guessed

**Decision.**
- Rates live in `exchange_rates` with pair, value (10 decimals), date, source and optional note. Platform rows
  (`company_id` NULL) are shared; a company's own row for the same pair, date and source takes precedence, and saving the
  same pair/date/source again replaces that rate (audited) instead of creating a second truth.
- Lookup: the pair on the value date, else the newest rate within `cargoflow.finance.rate_fallback_days` (default 7); the
  inverse pair is derived when only one direction is stored; the result always carries the date and source actually used,
  which is shown next to converted figures. A source can be pinned per conversion.
- `MoneyConverter` converts only with a stored rate and throws `MissingExchangeRate` otherwise (`tryConvert` returns null
  for display). Same-currency conversions need no rate.
- Permissions: `finance.view` to see rates, new `finance.rates_manage` (finance manager, administrator, owner) to add or
  delete company rates; platform rates cannot be deleted by a tenant. Deploys must run `cargoflow:sync-permissions`.

## ADR-048 — Costs: derived lines follow their source, manual lines are free

**Decision.**
- Every cost line keeps its original currency and its own date; conversion happens only for display and totals, with the
  stored rate of that date (lines without a rate are listed, never silently dropped).
- Credits (despatch earned, claim recoveries) are stored positive with a credit category and subtracted in totals, so no
  line ever carries a negative amount.
- `SyncDerivedCosts` rebuilds derived lines idempotently (one per source record and category) and deletes derived lines
  whose source no longer applies; manual lines are untouched and cannot be created as derived. A claim linked to a laytime
  calculation supersedes that calculation's raw figure, so an agreed amount is never double counted.
- Expected inland transport comes from the carrier tariff valid at each trip's departure (per tonne on the port weight, or
  per trip, with any minimum charge), summed per carrier and currency — the basis for checking carrier invoices in 6.4.
- Tariff selection is deterministic: destination > commodity > discharge port > load port, then the newest validity.
- Permissions: `finance.view` to see costs and tariffs, `costs.manage` to write them.

## ADR-049 — Invoices: generated from evidence, never from a guessed price

**Decision.**
- One model for both directions: receivable invoices we issue (numbered `INV-YYYY-NNNN` from a gapless per-company
  sequence) and payable invoices we receive (the counterparty's number, unique per counterparty).
- A generated sales invoice takes its quantity from the stage — provisional from the bill of lading figure, final from the
  outturn (discharge draft survey, else discharge tally, else port weighbridge total) — and records that basis on the line,
  so the invoice says what it was billed on. Value comes only from a fixed contract price in the quantity's dimension;
  formula-priced contracts produce an invoice without a cargo line and the settled amount is added as a priced line with
  its own description (index, period, adjustment). Regenerating the same stage returns the existing draft.
- Totals are always the sum of the lines plus tax; a line may be negative (penalty, credit) but never zero.
- Status flow is direction-specific and guarded: issuing or receiving needs lines with a positive total; rejecting or
  cancelling needs a reason; closed invoices are read-only. Every status change is audited.
- Preparing invoices needs `invoices.manage`; approving or rejecting a received invoice needs `invoices.approve` — a
  different authority from entering it.

## ADR-050 — Invoice reconciliation: the records decide what an invoice should say

**Decision.**
- Only payable invoices are checked, per cost category, against what our own records imply: inland transport from the
  carrier's tariff for the trips it actually carried, demurrage from the agreed claim (else the saved laytime
  calculation), freight from a fixed contract price on the bill of lading quantity. Anything else is shown with no
  expectation rather than an invented one — a missing figure is never treated as agreement.
- An expectation in another currency is dropped instead of converted: an FX rate would decide whether an invoice is
  overbilled, and that is not a decision a display rate should make.
- The tolerance band is `|expected| × cargoflow.finance.invoice_tolerance_pct` (1 % by default). Above it and billed
  higher, the invoice is overbilled; above it and billed lower is shown as such but raises nothing.
- Consequences of being overbilled: an `invoice_overbilling` exception per category (severity by variance — 3 % high,
  10 % critical), and approval that fails unless a reason of at least five characters is recorded with the status change.
  Rejecting still needs a reason, as before; approving one now needs one too.
- Once a payable invoice is approved or paid, its lines are the cost we carry (`CostSource::Invoice`, settled when paid),
  and the tariff-derived expectation for that carrier disappears — actuals replace estimates rather than adding to them.
- A case can be opened straight from the invoice: type `invoice_overbilling`, receivable, claimed amount = the summed
  variance above expectation, with the invoice attached as evidence. `finance_manager` therefore gains `cases.manage`:
  the person who finds the overbilling is the person who claims it back.

## ADR-051 — Operation P&L: two valuations, and the difference is a line of its own

**Decision.**
- The result of an operation is built only from what is recorded: revenue is the receivable invoices we have issued or
  been paid, **net of tax**; costs and credits are the operation's cost lines. A received invoice nobody has approved is
  not a cost — the tariff or contract expectation stands in for it until someone decides.
- The cargo itself becomes a derived cost from the purchase contract's fixed price on the quantity we would invoice, and
  is only `confirmed` when that quantity is a real outturn (draft survey, tally or weighbridge total) — the final stage
  falls back to the bill of lading, and a fallback is an estimate. A formula-priced purchase derives nothing; its
  settlement arrives as an invoice, and an approved cargo invoice replaces the derived line.
- Every line is converted **twice** with stored rates: with the rate of its own date, which is what the result is built
  on, and with the rate of the report date. The difference is reported as a single **FX gain/loss** line rather than
  spread across the categories, so a swing caused by the currency is never read as a trading result. Both the historical
  result and the result at closing rates are shown, and each line keeps the rate (value, pair, source) it was valued
  with — an inverse-derived rate is displayed as the pair it actually is (`1 TRY = 0.0240153698 USD`), not silently
  flipped.
- A line whose currency has no stored rate is listed apart with a link to add the rate, and is left out of every total:
  a missing rate is a gap to close, not a zero.
- Net position per currency is reported next to the FX line, so the exposure behind the number is visible.
- The report date is a company-local calendar day and defaults to today; it can be moved to revalue at any past date.
- Seeing the result needs `finance.view` (the same right as costs), never a role name.

## ADR-052 — AI is a provider behind an interface, and the log is the product

**Decision.**
- `AiProvider` is an interface with three implementations: `NullAiProvider` (the binding whenever
  `ai.enabled` is false, the provider is not Claude, or the key is blank), `ClaudeProvider` and `FakeAiProvider`.
  No key, no call: the container never hands out a provider that would reach the network by accident.
- `AiGateway` is the only way in. It refuses before spending when AI is off, unconfigured, or the month's
  `ai.monthly_budget_usd` is used up, and it records every attempt — succeeded, failed **and** refused — as an
  `AiInteraction` with purpose, model, prompt version, tokens, price, latency and the failure reason. A feature
  going quiet is therefore always explainable from the settings screen.
- The log deliberately stores **no prompt and no answer text**. It is metering and a record of use, not a
  transcript: operational data stays in the records it came from, and a leak of the log leaks no cargo terms.
- Cost is `DECIMAL(20,6)` because a single call can cost a fraction of a cent. It is metering, not a ledger
  amount, which is why it does not use the `Money` value object — and it is still never a float.
- Authorisation belongs to the caller, never to the gateway: the gateway records *who* asked. `ai.use` reads the
  log; `company_settings.manage` may spend on the connection test, which sends a fixed greeting with no tenant
  data in it so "switched off" can be told apart from "misconfigured".
- AI work runs on its own `ai` queue, so a slow provider never delays imports or anomaly detection.
- Prices, model, key, timeout and retries all come from the environment. Nothing about a model is hard-coded, and
  the product is fully functional with AI switched off — the promise the whole phase is built to keep.

## ADR-053 — Explanation is a reading of citable facts, not a second opinion on the arithmetic

**Decision.**
- The model receives a **fact pack** and nothing else: identity, progress, quantity variance, laytime,
  exceptions, claims and the result, each already formatted by the services the screens use, each carrying the
  record's confidence label, each with an id. An explanation therefore cannot disagree with a screen, because
  both read the same figures.
- Figures that do not exist are included as explicit gaps ("(not recorded)") and the prompt forbids treating a
  gap as zero. Saying what is missing is part of the answer, not an omission from it.
- Every claim must cite a fact id. **An answer that cites nothing is refused and never stored** — an uncited
  figure cannot be traced back to a record, which is the whole point. The refused call is still metered,
  because it still cost money.
- The prompt also forbids recalculating, re-deriving or combining the figures: inconsistencies are to be named,
  not resolved. Authoritative arithmetic stays in `app/Domain/*/Services`.
- An interpretation is stored against the **fingerprint of the facts it was written from**, with those facts
  kept next to it. So asking twice for unchanged figures costs nothing, a changed figure makes the reading
  stale by construction rather than by a timer, and anyone can check the reading against what was actually
  given. The cited ids are highlighted in the fact list.
- The screen shows the facts whether or not AI is on. With AI off it is still the fastest summary of an
  operation, which is what keeps "fully functional without AI" true rather than aspirational.

## ADR-054 — Extraction proposes fields with quotes; confirming is a separate right

**Decision.**
- A model may only propose values for a **closed list** of contract terms (`ContractTermSchema`, 21 paths), and
  each proposed value must parse as the type that column really is. A confident "about twelve hours" is dropped
  before anyone sees it, and a path outside the list is dropped even if the model insists on it.
- Every proposed value must carry a **verbatim quote** from the document. A term with no quote is a claim with no
  evidence, so it never reaches the review screen. The prompt forbids inferring a market-standard value, carrying
  a value over from another clause, or converting units and currencies.
- The document goes to the provider as an attachment (PDF, image or plain text) only after its stored SHA-256 is
  verified, so nothing is extracted from a file that has been tampered with. Unsupported types are refused with
  the type named.
- A proposal touches nothing. Each field is accepted as read, accepted **as edited**, or rejected with a reason,
  and the decision records who took responsibility. Editing before confirming is the normal case, so
  `accepted_value` is stored separately from `proposed_value` and it is the accepted one that gets written.
- Applying is refused while any field is still undecided: a proposal is applied when someone has looked at all of
  it. The write goes through `SaveContract`, so a model-sourced change passes exactly the validation and lands in
  exactly the audit chain a hand-typed change does, with `ai_extracted` and the source document on the entry.
- Because the write goes through `SaveContract`, the contract's own rules apply to a confirmed set exactly as they
  do to typing: accepting a demurrage rate while rejecting the claim time bar is refused with that rule's message
  and the proposal stays open, rather than landing a contract that breaks its own invariants.
- Proposing needs `ai.use` + `contracts.manage`; **confirming needs `ai.confirm`** + `contracts.manage`. Reading
  an AI reading and letting AI-sourced values into a contract are deliberately different rights.

## ADR-055 — Extracted SOF entries keep the paper's local time; the system does the timezone arithmetic

**Decision.**
- The model proposes each entry with the **times exactly as the statement of facts writes them**, in the port's
  own local time, and is explicitly forbidden to convert to UTC or shift for a zone. A line that gives only a
  time with no determinable date is left out rather than dated by guesswork.
- Conversion to UTC happens when a person confirms the entry, using the port's own timezone. So the document
  stays the source of what the paper said, and the system stays the source of what instant that was — the two
  are never conflated in a model's arithmetic.
- An entry is only proposable if its event type is one **this company actually records**, its port side is real,
  its times parse, a period has both ends and a moment has none. The prompt is given the usable codes, and
  anything else is dropped before review. Each entry must quote its line verbatim, and identical entries are
  collapsed: the same line read twice is one event.
- Confirming writes through `RecordSofEvent`, so chronology rules, duplicate protection and closed-operation
  checks guard an extracted entry exactly as they guard a typed one — and laytime recalculates from the
  timeline afterwards, never from the document.
- Re-reading the same document is safe: an entry already on the timeline (same type, side and instant) is
  skipped and counted, not written twice.
- `DataConfidence::AiExtracted` is accepted by the domain but **removed from the manual form's options**: that
  confidence is earned by confirming a proposal, so a hand-typed event can never claim a document said it.
- `operations_manager` gains `ai.confirm`: the SOF timeline is theirs to keep, and a right to propose without a
  right to confirm would just move the work to someone with no stake in it. Confirming still needs
  `sof.manage` as well, so an AI reader with no timeline rights cannot write to it.

## ADR-056 — The executive view is a roll-up, never a second opinion

**Decision.**
- Every figure on the executive view is read through the service that owns it: `OperationProgressReport` for the
  operations under way, `OperationPnl` for the finished ones, `InvoiceReconciliation` for overbilling,
  `CaseFile` for claims and their deadlines. The dashboard therefore cannot disagree with the screen it
  summarises — there is no second implementation of any number on it.
- Active operations are read in full but capped at 25. A larger portfolio gets a stated sample rather than a
  page that takes a minute: a slow dashboard is a dashboard nobody opens.
- Cross-currency amounts are converted with the stored rate of each record's own date. What cannot be converted
  is counted and listed as a gap — the total says "these amounts are not in me", never silently absorbs a zero.
- The AI reading is optional and governed by the same rules as "Explain this operation": only the given facts,
  no new arithmetic, every claim cited or the answer is refused, gaps stated. It is told to lead with what is
  time-critical (a time bar, demurrage running, an invoice above the records) rather than what is merely large.
- A portfolio reading belongs to no operation, so `ai_interpretations.operation_id` is nullable and the stored
  answer is keyed by the fingerprint of the portfolio facts. A figure moving anywhere in the portfolio makes the
  reading stale by construction.
- Access is `dashboard.executive`, defined as a Gate rather than a policy because the subject is the company
  itself; the reading additionally needs `ai.use`, so an executive without AI rights still gets every figure.

## ADR-057 — A claim letter is drafted by a model and sent by a person, and its figures are checked

**Decision.**
- The draft is written only from the claim's own facts: what happened, what is claimed, what evidence is
  attached, what the checklist still wants, what has been written so far. The prompt forbids quoting contract
  clauses, legal authorities or market practice — the model has not been given the contract, and an invented
  clause reference is worse than none — and forbids writing around a gap.
- A letter is the one place where an invented figure would leave the building, so the draft is checked
  deterministically before it is kept: **every money or quantity figure in it must appear in the facts**. A
  draft with an unsupported figure is refused and the figure is named. Separators are read both ways (1.240 is
  a thousand in one locale and one and a quarter in another), so an ambiguous figure is accepted and only a
  genuinely absent one is refused; one and two digit integers are ignored, because "within 14 days" is counting,
  not claiming.
- The draft is **not correspondence**. It is stored as an interpretation against the case, and the record is
  created only when a person saves their own edited text, through the same `AddCaseNote` action a hand-written
  letter goes through — direction out, dated in the company's calendar, with the counterparty's reference if
  there is one. What leaves the building is the text a person signed off, never the model's.
- Drafting needs `ai.use` on top of managing the claim; recording correspondence needs neither, because it never
  did.

## ADR-058 — Integrations are off by default, and every call is on the record

**Decision.**
- Each integration is an interface with a **null implementation as the bound default**. Switching one on is a
  configuration change, never a code change, and with none configured the product behaves exactly as it did
  before the integration existed — rates typed by hand, in this case.
- Every outbound call is recorded as an `IntegrationCall`: provider, operation, outcome, how many items came
  back, how long it took and, on failure, the reason. "The figures stopped updating" is then answerable from
  the screen instead of from the server logs. Platform-wide work has no company on the row.
- A day the source published nothing (a weekend, a holiday) is a distinct outcome from a failure. Conflating
  them would either cry wolf every Sunday or hide a real outage.
- Fetched rates keep the **source and date the source published them under** — never today's date for
  yesterday's figure — and are written per pair, date and source, so a corrected bulletin replaces the figure
  rather than creating an ambiguous second rate. They are platform rates; a company's own rate for the same day
  and source still wins, which is the rule finance already relied on.
- A rate quoted per several units (JPY per 100) is divided down to one unit on the way in, so every stored rate
  means the same thing. The selling rate is the one taken, because that is what a company pays.
- Pulling rates on demand needs `integrations.manage`, which is deliberately **not** in the administrator role:
  it reaches beyond this company's own data.

## ADR-059 — Screening records the clean results too, and never blocks

**Decision.**
- A screening is recorded whatever it finds, **including a clean result**. "We checked on this date against this
  list version" is the answer a compliance question needs, and an absent record is not that answer. The list's
  digest is its version, so the same file always identifies itself the same way.
- Matching is deterministic and explainable: identifiers match exactly, names match when they are the same after
  normalising case, punctuation and diacritics, or when one is entirely contained in the other once legal forms
  (`ltd`, `a.ş.`, `gmbh`…) are dropped. **Nothing fuzzy.** A similarity score nobody can reproduce is not an
  explanation, and a near miss is better handled by a person reading the list than by a threshold nobody chose
  deliberately.
- **A match blocks nothing.** It is recorded, shown on the party's own screen, and raised as a critical exception
  on every operation that party is on. Deciding what to do about a name on a list is a legal and commercial
  judgement, not something a cargo system may make by refusing to save a record.
- Clearing a match is a person's decision with a reason, kept alongside the matches as they were seen at the
  time — so "we checked, and this is why we went ahead" survives the people who decided it. The exception
  disappears at the next detection; the record does not.
- The list is a file the operator supplies, not a subscription this system resells: no credentials, no outbound
  call, and no third party deciding what a company may trade. With no file configured the product screens
  nothing and says so, rather than implying a clean result.
- Screening and clearing need `integrations.manage`, which is deliberately outside the administrator role.

## ADR-060 — A position is third-party data, and it is labelled as such everywhere

**Decision.**
- A sighting is stored with **the provider's own timestamp**, not ours, and every screen that shows a position
  shows its age beside it. Past `integrations.position_stale_minutes` (six hours) it is shown as stale rather
  than as current. A position is only as good as its age, so the age is not an optional detail.
- Positions feed **nothing**: no laytime, no quantity, no money, and they are deliberately left out of the AI
  fact packs. The reported destination and ETA are what a vessel broadcast, not an agreed term, and the screen
  says so in those words. Laytime is decided by the statement of facts, as it always was.
- Sightings are kept as history rather than overwritten, keyed by vessel, provider and reported time — so
  polling twice is not two sightings, and "where did we think she was when we made that decision" stays
  answerable.
- A position at exactly 0°, 0° or one without a timestamp is treated as no position at all, because that is
  what those answers mean in practice.
- The vendor is configuration, not code: a URL template with `{imo}` and `{mmsi}`, an auth header, and a map
  from our field names to the vendor's JSON paths. This system is not one vendor's client, and adding a vendor
  does not touch the domain.
- The stored columns are DECIMAL like every other number in this database. Coordinates are floats in memory
  because that is what a provider sends and what a map needs, but nothing here relaxes the rule that no column
  is binary floating point.

## ADR-061 — What arrives by e-mail is not a document until something says which record it belongs to

**Decision.**
- Attachments land on a separate `inbound` disk, not in the document store. Anyone who learns an address can
  post files to it, so nothing an unknown sender sent is a document until an unambiguous reference — or a
  person — files it against a record.
- A message naming **exactly one** of this company's operations files itself; naming none or several does not.
  Two references is not a choice this system may make for anyone, so the queue shows what the message named and
  lets a person decide. What was named and what it was matched to are stored apart, so a wrong match can be
  explained.
- The address carries a 32-character secret token and is matched on that token alone; the readable company slug
  in front of it is a convenience for humans. The token is rotatable, and the screen says plainly that whoever
  knows the address can post to it.
- The webhook is authenticated by a shared secret and nothing else — it is the one door no user opens. **With no
  secret configured it refuses everything**, rather than defaulting open. An address nobody owns gets the same
  bland acceptance as a real one, so a sender learns nothing about which companies exist.
- Files keep the document store's own rules: the bytes are sniffed, the size is checked, and a refused type is
  marked with its reason instead of disappearing. A provider retrying the same message id is not a second
  e-mail.
- A document filed this way has **no uploader**, because nobody in the company uploaded it; it carries a note
  saying which address it arrived from. Inventing a system user to sign for it would be a lie in the audit
  trail.

## ADR-062 — A record leaves for accounting once, and the batch is kept as it was sent

**Decision.**
- Only settled facts leave: invoices that were issued, approved or paid, and cost lines that are confirmed or
  settled. A draft invoice is not a fact an accounting system should be told about.
- Idempotency is a **unique row**, not a flag or a timestamp comparison: `erp_export_items` is unique on
  (company, subject type, subject id), so two people preparing a batch at the same moment cannot send the same
  invoice twice. A period with nothing left to send raises `NothingToExport` — sending an empty batch would
  only teach a receiving system to ignore us.
- The payload is deterministic (ordered, money as the decimal strings it is stored as, dates ISO, one format
  version), so the same records always produce the same bytes and the digest means something. The batch file is
  **kept**, so a dispute about what we sent is settled by reading it rather than by rebuilding it from records
  that have moved on since.
- Re-sending posts **the same bytes with the same signature**, and exports nothing again. A receiver can dedupe
  on the export id and digest, and a failed delivery keeps its reason on the batch so a retry is a decision
  rather than a guess.
- With no endpoint configured the batch is downloaded and carried across by hand — the same work, done the way
  it was done before this existed. With no signing secret the screen says plainly that the signature proves
  nothing, instead of implying security it does not have.
- Seeing what went to accounting is finance work (`finance.view`); sending it is an integration
  (`integrations.manage`).

## ADR-063 — The map is a picture of third-party data, and the fetch stays off the request

**Decision.**
- Recording an IMO or MMSI dispatches a queued position fetch. Nobody waits for a third party while saving a
  form, and a vendor being slow or down cannot fail a vessel edit. Changing anything else on the vessel asks
  nobody anything — identifiers are what a position is looked up by.
- The map draws the **last known position plus the recent track** (up to twelve sightings, oldest first) from
  the sightings already stored; it makes no call of its own. Tiles come from OpenStreetMap with attribution,
  and the map is bundled (Leaflet through Vite), not pulled from a CDN at page load.
- The map changes nothing about what a position *is*: its age is still shown beside it, it still feeds no
  laytime, quantity or money figure, and with no provider configured there is no map — not an empty one.
- The vendor stays configuration: MarineTraffic's paid API is one URL template and a field map away, and so is
  any other. This system is nobody's client, and no page scrapes a provider's website.


## ADR-064 — A vessel on an operation is a parcel, and every truck says which ship it came off

**Context.** A sale is not always one ship. Three vessels can discharge the same cargo into the same yard
for the same buyer, and the question the trader actually asks is *which ship came up short*. Until now an
operation had a single `vessel_id` and a trip knew only its operation, so ship → truck → destination could
only be followed for the whole operation. Putting the logistics "inside the vessel" instead was the other
option, but a truck belongs to a delivery, not to a ship's particulars: the sale, the buyer, the discharge
port and the contract are the operation's, and only the parcel is the ship's.

**Decision.**
- `operation_vessels` is the authoritative list of vessels on an operation. Each row is a **parcel**: her
  sequence at the berth (1 is the lead), a note, her own bill of lading and draft surveys, her own trucks.
- `operations.vessel_id` stays, **derived** from the parcels as the lead vessel, so the port call, the
  statement of facts, laytime and every single-vessel screen keep working unchanged. It is never written
  independently; the actions that add or remove a parcel keep it in line.
- `transport_legs.operation_vessel_id` says which ship a truck was loaded from. Naming it is optional only
  while the operation has one vessel (then it is filled in automatically) and **refused outright once it has
  two** — in the form, in the offline capture app and in a spreadsheet import, where the ship is chosen once
  for the file rather than guessed from a column of names.
- A parcel cannot be taken off an operation once a trip or a figure has been recorded against her: the
  evidence would lose the ship it came from.
- The operation's own vessel figure of a kind becomes the **sum** of each ship's figure of that kind, with the
  weakest confidence of them and every measurement kept as evidence — two bills of lading are 18,500 t, not a
  choice between 12,000 and 6,500. Moisture is not averaged: when the ships report different moisture the
  total carries none, and says so.
- A vessel's record counts the operations she is a parcel of, and on a shared one only her own tonnage. Her
  discharge rate is left out there rather than inferred from a berth she shared.

## ADR-065 — One palette in tokens, not a hex in every view

**Context.** The interface was competent but anonymous: Tailwind's stock slate and a single blue, the same
card and the same shadow on every block. The brief was a corporate, quiet-luxury look, and the obvious way
to get one — repainting sixty Blade files — would have left the next screen out of step with the rest.

**Decision.**
- The theme lives in `resources/css/app.css` as **token overrides of Tailwind's own ramps**. `slate` becomes a
  navy-biased neutral (limestone paper, midnight ink), `brand` a deep marine, and the semantic ramps are
  muted — ochre instead of yellow, sea green instead of emerald, oxblood instead of red. Every screen changed
  together and no view hard-codes a colour.
- A new `brass` ramp is reserved for the marks that carry meaning: the wordmark, the page you are on, the
  eyebrow above a section, a figure that leads. It is never a large surface.
- The navigation is ink, the work area is paper. The page you are on is marked by a brass rule and a lighter
  ground, never a colour swap that shouts.
- Headings and card titles are set in **Source Serif 4**, self-hosted through Vite (a variable font, latin and
  latin-ext) — no CDN, no third-party request, and the offline capture screen keeps working. Running text and
  every control stay on the system sans, which is what a weighbridge phone renders fastest. Figures are
  tabular by default, so columns of tonnes line up.
- Every change is a class in a shared component or the layout; no `data-*` hook moved, which is why the whole
  suite stayed green through the repaint.

## ADR-066 — The operation is the hub, and it says where it stands

**Context.** Everything about a cargo hangs off its operation, but the screens around it were reached
through a row of ten look-alike buttons, and each of those screens offered only a way back. Moving from the
trips to the laytime meant two clicks through the operation, and nothing on the page said how far the work
had got or what was next.

**Decision.**
- One list — `OperationNavigator` — defines what belongs to an operation, in the order the work happens:
  statement of facts, trips, quantities, exceptions, reconciliation, laytime, cases, costs, invoices,
  result, explanation. Each entry is offered only to someone the gate allows, and carries the one number
  worth seeing before clicking (open exceptions, trips, open cases, invoices).
- The same list renders on the operation and on every screen underneath it (`<x-operation-nav>`), so from
  anywhere inside an operation every other part of it is one click away, with a breadcrumb back to the
  operation and its vessel. The ad-hoc "← OP-…" links are gone.
- A lifecycle strip sits at the top of the operation: each status, the date it was reached, the one it is
  on now and the ones ahead, with a fill bar. It states where the work stands; it does not act — moving the
  operation on stays in "Next steps", where its blockers and the reason for cancelling live.
- The vessels' last known positions are shown **inside** the operation, in the chain panel and on one map
  of her ships, instead of only on each vessel's own page. It stays what it was: third-party data, shown
  with its age, feeding no figure.

## ADR-067 — A home page for the owner, one door for settings, one box for search

**Context.** The home page told a member what needed attention and nothing about the business. The
owner's own questions — how much did we finish this month, how much is moving, how much cargo actually
landed — had no screen. Meanwhile the daily navigation carried twenty entries, nine of which are opened
a few times a year, and there was no way to look something up by the thing in your hand: a plate.

**Decision.**
- **A period is a calendar, not an instant.** `ReportingPeriod` bounds this month, quarter, year and the
  last twelve months in the company's own time zone, and compares each with the *same length* of window
  immediately before it — so a month-to-date is compared with the same days of the month before, never
  with a full month.
- `CompanyPulseReport` answers with bounded aggregates over evidence already recorded: operations that
  reached "completed" inside the window (from the status history, not from where they stand now), cargo
  weighed in at the destination, trips run, and what is open right now. Money is gathered only for
  someone with finance rights, and the result of a window reads at most fifty finished operations before
  it says it is a sample.
- **Settings are configured, not operated**, so they live behind one door (`/settings`) grouped into you
  and the company, reference data, connections and trust. The daily navigation keeps the work, with the
  master data under one "Records" heading.
- **One search box**, in the header of every screen and on "/" from the keyboard, over the things people
  hold: a plate, an operation reference, a waybill or ticket number, an invoice, a ship, a company. Each
  kind is searched only if the person may already open it, so search is never a way around a permission.
- **Lists leave as spreadsheets** with their filters applied, through one streamer that quotes any cell
  Excel would read as a formula, and **every screen prints as a document**: the navigation, the bars and
  the forms are left off paper.

## ADR-068 — The rate belongs to the transaction, not to a lookup

**Context.** Every cross-currency figure was converted by looking up a stored rate for the record's date.
That answers "what was the rate that day", which is not the question accounting asks: what did we
actually convert this at? A port bill settled at the bank's rate, a customs value at the customs rate and
an invoice at a rate agreed in the contract are all different numbers on the same day, and the person
entering them knows which one applies.

**Decision.**
- A cost and an invoice each carry the rate they were **booked at**: `exchange_rate`, the currency it
  converts to (`exchange_rate_to`) and where that rate came from (`exchange_rate_source`). A person types
  it at the moment of the transaction; leaving the field empty books the rate stored for that date, and
  keeps that rate's own provenance (TCMB, ECB, a bank quote) rather than flattening it to "stored".
- The quote currency is stored with the rate because a company's reporting currency can change: a booking
  of EUR→USD says nothing about EUR→TRY, and `tryConvertBooked` falls back to the stored table rather than
  applying a rate to the wrong pair.
- The P&L is built on the booked rate as its **historical** value and still values the same line at the
  stored rate of the report date, so the FX gain/loss line keeps its meaning: it now measures the movement
  from what we actually converted at, not from what a table said.
- A rate that is not a positive number is refused by the action, not silently ignored, and the screens
  state what each figure was booked at so a converted number can always be traced back to its rate.
- **Claims and laytime book their rate the same way.** A claim carries the rate it is valued at, chosen
  when it is opened or edited; a laytime calculation carries the rate its demurrage is valued at, chosen
  when the calculation is closed (re-running it with identical inputs can re-value it without recomputing
  anything). A cost derived from either inherits that rate, so the result values the derived line exactly
  as the claim or calculation it came from.
- **Editing never re-values silently.** When the rate field is left empty on a record that already carries
  one for the same pair, the booked rate stays; the stored table is only consulted when there is nothing
  booked yet or the currency changed. Correcting a description can never move a figure.

## ADR-069 — Measured, not guessed: a sweep of every screen at 375 and 768 px

**Context.** The theme and the new screens were checked by eye. Eyes miss a page that is 872 px wider
than the phone it is on, because the browser hides it behind a scrollbar you only find by swiping.

**Decision.** Every screen (42 of them) is walked in a headless browser at 375 and 768 px and measured:
the document's scroll width against the viewport, every element whose right edge crosses it, every
control shorter than a thumb, and the console. What that found, and what it changed:

- **The operation bar pushed three pages sideways** (the trip list and the capture screen by up to
  1,144 px). A `<div>` in a flex row does not shrink below its content unless it is told to, so the
  chip row set the width of the page instead of scrolling inside it. The component is now
  `w-full min-w-0`, and the two screens put the bar above their action row rather than inside it.
- **A trip row was 350 px tall on a phone** because a correction form and two photo-attach disclosures
  sat open on every one of fifty rows. Those are rare; they now live behind one "Actions" button, and
  a row is the height of what it says.
- **A list row was not a target.** On the invoices and claims lists only the reference was a link; the
  rest of the card did nothing. The whole card is the link now.
- **Wide tables wrapped every label into a column of single words** rather than scrolling, because
  `min-w-full` means "at least as wide as the container", not "at least readable". They carry a
  `min-w-[34rem]` floor inside their scroll container.
- Standalone actions that were 17–20 px tall (a download, a back link, the dashboard's watch rows) are
  now at least 44 px.

The markers these fixes hang on are asserted in `tests/Feature/Ui/ResponsiveHooksTest.php`, so the next
change cannot quietly undo them.

## ADR-070 — Premium by restraint: one surface, one rule, figures allowed to be large

**Context.** The quiet-luxury palette was in place, but every screen was still a wall of bordered,
shadowed cards: seven KPI tiles in a ragged grid, a nine-pill stepper in its own box, twelve filled
chips for navigation, and list pages built from floating cards. More containers, not more quality.

**Decision.** What reads as expensive is restraint, so the system now spends its ink deliberately:

- **One surface.** A card is a hairline and a white ground — no shadow. Depth is reserved for the few
  things that genuinely lift off the page.
- **Figures in a band, not a box each.** `.stat-band` is one panel whose figures are separated by
  whitespace rather than borders. Whitespace survives any number of figures; a grid of boxes leaves a
  hole in the last row the moment a permission hides one.
- **Type carries the hierarchy.** A page title at 28 px in the serif, an 11 px tracked label above every
  figure, a 26 px serif figure, and body text at 1.55 line height. The label never competes with the
  number.
- **Navigation reads as navigation.** The operation's sections are tabs with a rule under the current
  one, not filled chips; they wrap on a desk and scroll on a phone. The lifecycle strip is a progress
  line and a row of dated dots rather than a panel of pills.
- **A list is a list.** Operations, invoices and claims are one bordered panel with hairline-separated
  rows, the vessel or reference leading each row. A page of five operations went from five cards and
  ~640 px to one panel and ~320 px, and reads faster.
- **Bone paper, not cold grey.** The neutral ramp warms to a bone stock (#f7f6f3) with marine-dark ink,
  which is what makes the marine green and brass read as chosen rather than default.

Every `data-*` hook the tests hang on survived the repaint, and the 375/768/1440 sweep still reports no
overflow, no console error and no non-200.

## ADR-071 — Corporate and soft: one sans face, a navy frame, Select2 everywhere, a guide on every screen

**Context.** ADR-070's bone-paper, serif and muted-colour reading was judged too editorial for the people
who use the product daily. The owner asked for a softer, more corporate look, aligned layouts, saturated
but readable colour, searchable drop-downs (Select2 by name) and, on every screen, enough explanation of
what each tab holds and what its figures show. This supersedes the visual parts of ADR-070; its structural
choices (one surface, figures in a band, lists as lists) stay.

**Decision.**

- **Type.** Inter (self-hosted through Vite, `@fontsource-variable/inter`) for headings and text alike;
  the serif is gone. Labels above figures are sentence case at 12 px rather than tracked 11 px capitals.
  `--font-serif` now points at the sans so any markup still naming it stays legible.
- **Colour.** A cool canvas (`--color-canvas`), a deep navy sidebar (`navy-*`), one saturated blue for
  every action (`brand-*`) and a cyan accent (`brass-*`, name kept so markup did not churn). The custom
  slate/amber/emerald/red/sky ramps were removed: Tailwind's own full-chroma ramps are used as tinted
  grounds with dark text, so status colour reads at a glance without shouting.
- **Surfaces.** `surface` (a Tailwind `@utility`) is a 2xl radius, hairline and soft shadow; cards, list
  panels, KPI bands and filter bars all use it, so every list page reads filter bar → band → panel in the
  same rhythm. Buttons match input height (46 px on a phone, 42 px from `sm`) so a row of fields and a
  button share one baseline.
- **Select2 on every `<select>`** (`resources/js/select.js`): search appears once a list has more than eight
  options, the placeholder option becomes a clearable placeholder, an invalid select marks its container.
  Select2 reports changes through jQuery only, so each change is re-dispatched as a native `change` event —
  Alpine, `x-model` and plain listeners keep working. The offline capture screen opts out
  (`data-no-select2`): it must stay as light as possible on a phone in a port with no signal. The sidebar
  company switcher opts out too and auto-submits through `data-autosubmit` instead of inline script.
- **"About this screen."** `lang/{en,tr}/guide.php` holds, per route name, a one-line summary plus *what is
  here*, *where the figures come from* and *what you can do*. `<x-screen-guide>` renders it at the top of
  the screen — under the section tabs inside an operation — with the details open on demand and the choice
  remembered per browser. Create/edit screens without their own entry share a form guide. Operation tabs
  carry the same summary as a tooltip.
- **Operation tabs** are a segmented bar: the current section raised on white, wrapping inside the bar on a
  desk and scrolling on a phone. Trips on a desk are one table-like panel with column heads; on a phone each
  trip keeps its own labelled card.

**Consequences.** jQuery (~30 kB gzip) and Select2 join the bundle; acceptable for a desk application and
loaded from our own build, never a CDN. A new screen gets its guide by adding its route name to both guide
files; `TranslationParityTest` keeps the two languages in step.

## ADR-072 — Lists are walked by cursor

**Context.** Every list used offset pagination (`?page=n`): each page counted the whole filtered set and
skipped `n × size` rows, which slows down as trips, audit entries and documents grow into the
thousands, and shows duplicated or missing rows when records arrive while someone is paging.

**Decision.** Every list screen uses `cursorPaginate` — operations, trips, exceptions, invoices, claims,
contracts, counterparties, vessels, ports, commodities, vehicles, drivers, carrier tariffs, exchange
rates, notifications, members, the audit log, inbound mail, accounting batches, import rows and batches,
AI usage — and the documents on an operation or contract, which can be hundreds once ticket photos are
counted, on their own `documents_cursor`.

- **Every sort ends in a unique key** (`id`, or `sequence` then `id`), so a cursor never skips or repeats a
  row that ties on the visible sort.
- **Sort keys are plain, never-null columns.** Four lists sorted on an expression or a nullable column got a
  stored generated key that keeps their order exactly: `operations.eta_sort` (no ETA last),
  `contracts.contract_date_sort` (undated last), `anomalies.severity_rank` (critical → low) and
  `drivers.is_anonymized` — each indexed with the tenant and the tie-breaker.
- **Counts come after the cut.** A `withCount` subselect cannot be a cursor column, so those counts are
  loaded onto the page's models (`loadCount`) once the page is known.
- **No page numbers.** A cursor list says how many records this page holds and offers *previous* and
  *next* (`resources/views/vendor/pagination/simple-tailwind.blade.php`); inside a card the same control is
  a footer row. It is shown even when the list fits on one page, both ways out resting, so every list says
  where it ends. Reference lists (vehicles, drivers, vessels, ports, counterparties, commodities) page by 15,
  working lists by 25–50.

**Consequences.** Totals are no longer shown under a list; where a total matters it already sits in the
screen's own summary band. `CursorPaginationTest` walks the operations list forwards and back across the
ETA/no-ETA boundary.

## ADR-073 — The owner's home page as a company overview; a real date picker; colour that fills the page

**Context.** After ADR-071 the owner found the screens correct but too empty, the home page too thin to
read the company from, and the browser's own date control out of place.

**Decision.**

- **Home page = the company's trajectory.** A gradient banner (who, which window, four live figures: under
  way, open exceptions, deadlines coming, demurrage running); *work of the period* (finished, under way,
  delivered, trips, each against the window before); *money* (period result, last-90-days result, claimed
  and recovered, demurrage running, invoices awaiting a decision); twelve months read three ways (delivered,
  trips, result — a loss draws below the line); what is open by severity; an **operations board** (each ship
  under way with discharge progress, behind-rate warning, estimated completion in port time, exceptions,
  demurrage, then those waiting); deadlines that void a claim; recently finished operations with revenue,
  result and margin. Every figure is read through the service that owns it (`CompanyPulseReport`,
  `PortfolioReport`, new `OperationBoardReport` over `OperationProgressReport`); money is gathered and shown
  only for a reader with finance rights.
- **Flatpickr for every date and date-time field** (`resources/js/datepicker.js`): Turkish locale and
  Monday weeks in Turkish, a readable display format (`d.m.Y` / `d M Y`) over an unchanged submitted value
  (`Y-m-d`, `Y-m-d\TH:i`), so no server code changed. Labels, `aria-*` and `required` follow the visible
  field. The offline capture screen keeps native controls.
- **Colour that fills the page.** A soft blue/cyan wash behind every screen, a gradient accent on card
  titles and along the top of every figure band, coloured icon chips on figures (`<x-stat icon accent>`),
  the current section's icon beside the page title, and tinted status pills.
- **Select2 clear button** pinned right beside the arrow: in Select2 4.1 it is its own element and a flex
  row put it left of the text.

## ADR-074 — Laytime money follows the contract's direction; a finished rate stays finished; doors only for those who may enter; search as you type

**Laytime direction.** `SyncDerivedCosts` booked every laytime calculation as if we were the charterer: demurrage a
cost, despatch a credit. Under a sales contract it is the other way round — the buyer owes us the demurrage and we
owe the buyer the despatch — which claims already respected (`CaseDraftFactory::fromLaytime`). Two categories carry
the direction: `demurrage_receivable` (a credit) and `despatch_payable` (a cost). The live figure "demurrage against
us" (`OperationProgress::demurrageAgainstUs()`, used by the executive view and the operations board) likewise leaves
out laytime counted under a sale. On the demo data this lifts the split cargo by ≈ 22.5k USD to 4.2 %.

**Average discharge rate.** Once an operation is completed, reconciled, closed or cancelled its average per day is
measured from the first to the last port weighing, not to today; a finished operation no longer looks slower every
day after it ended.

**Links.** A link to a record is drawn only for a reader whose policy lets them open it — the vessel in the
breadcrumb and on the operation, parties, the trips behind a reconciliation, the laytime behind a claim, the
carrier-tariff tab, a member they may not manage. Every role was crawled until no page offered a door that answers 403.
On the members list the "may manage" rule is evaluated in the controller per member, each read on its own, because
Spatie loads permissions lazily and lazy loading is disabled across a collection.

**Search as you type** (`resources/js/live-search.js`). Every GET form answers without Enter: text and search
fields after 350 ms (from two characters, or when emptied), selects, checkboxes and dates at once. The same request
the form would send is fetched, only `main#content` (plus the page title and the menu's active section) is swapped,
the typed value and caret survive, Select2 and Flatpickr are re-applied, and the address bar carries the query so
the result can be linked and reloaded. The header box opens the search screen in place (a history step back can
return from). Any failure falls back to an ordinary page load.

## ADR-075 — Analysis reports read the services that own the figures

A Reports area (`reports.index`) offers four analyses: **profitability** (finished operations by commodity, buyer,
route and month, plus a per-tonne waterfall of sale price against cargo, freight, port, inland, laytime and other
costs), a **carrier scorecard** (trips, transit loss, trips beyond leg tolerance, stuck trips, exceptions by rule and
invoices against the carrier's own tariff, with a stated A–D grade rule), **demurrage & claims** (laytime per port call
in the direction of its contract, lost time by SOF cause, the detected → claimed → agreed → recovered funnel,
write-offs and time-barred claims) and **transit loss** (by month, route, carrier and commodity). Every figure comes
from the code that owns it: `OperationPnl`, `InvoiceQuantityResolver`, the anomaly engine's leg findings,
`InvoiceReconciliation`, the latest saved `LaytimeCalculation`. Weighbridge aggregates run in SQL with the tenant
applied explicitly (`LegWeighings`). Caps are stated on screen, never silent; lines without an exchange rate are
listed, never counted as zero. Viewing needs `reports.view`, CSV export also `reports.export`, every amount (screen
and CSV) `finance.view`. Filters are plain GET forms, so they answer as you type.

## ADR-076 — Documents generated from the records; the owner's Monday letter

The voyage close-out report, the laytime statement and the claim pack are rendered on request by dompdf
(`PdfRenderer`: A4, DejaVu Sans, table-based views with embedded CSS, company, title, reference and page numbers on
every page, a footer saying when and how the figures were produced). They are never stored, so each shows the
records as they stand, and every figure is read through the service that owns it. A section prints only when the
reader may open it on screen, money only with `finance.view`; access needs `reports.export` plus view rights on the
subject. Generated documents are readings (like CSV exports) and are not audited; originals leaving inside a
claim-pack ZIP are fingerprint-checked and audited as `DocumentDownloaded`. `cargoflow:weekly-summary` runs hourly
and sends once per company and week, Monday 07:00 in the company's time zone, to active members holding
`dashboard.executive`, each in their own locale, money only for `finance.view`.

## ADR-077 — A live board; production image, nightly backup and CI

**Live board** (`live.show`): every ship under way with route, lifecycle, a discharge progress ring, last-24-hour
rate against the contract, laytime and demurrage, contracts, latest SOF events, trucks, exceptions and last AIS
sighting; a fleet map with ships working in port (blue) and ships at sea or loading (violet); what is coming and what
finished in the last 30 days. Read through `OperationProgressReport`, `OperationAttention` and the extracted
`OperationLifecycle` (shared with the operation screen); refreshes itself every two minutes while visible.

**Production.** `docker/php/Dockerfile` gains `production` (code, `--no-dev` Composer dependencies and built assets
baked in; only `storage` writable) and `web` (nginx with the public directory of the same build) stages;
`compose.prod.yaml` runs app, queue, scheduler, web, MySQL (UTC, utf8mb4, trigger trust) and Redis on one host. The
development compose pins `target: base`. **Backups:** `cargoflow:backup` nightly at 02:40 — a single-transaction
`mysqldump` (triggers included, password via environment, bash `pipefail` so a failed dump fails the command) and an
archive of stored documents, kept 14 days in `storage/backups`; copying them off the host is the operator's step.
**CI:** `.github/workflows/ci.yml` — Pint, Larastan, asset build, migrations up/down/up, the MySQL test suite.

## ADR-078 — A front door and a sign-in that look like the product

`/` was a redirect to the dashboard; a visitor met a bare login card. Now `/` (`welcome`) shows a visitor what
CargoFlow is for — hero with the promise and the ways in, an illustrated sample of a ship under way (labelled as a
sample, never company data), what it adds up to, six features, the ship → port → truck → site → invoice → P&L chain,
the security guarantees and a call to action — and sends a signed-in member straight to the dashboard. Every guest
screen (sign-in, registration, password, two-factor, invitations, errors) uses a split layout on a desk: the brand side
in the navy/blue/cyan gradient with the promise, three proof points and the same sample card; the form side plain and
calm. On a phone the brand side becomes a band above the form. All copy in `lang/{en,tr}/welcome.php`.

## ADR-079 — Who trucks the cargo: the sale decides, and the port's reports measure the discharge

**Context.** The product assumed our own trucks carried every cargo from the port: discharge progress, rate and
ETA were read only from our port weighbridge. A cargo bought FOB Novorossiysk and sold CFR Iskenderun is collected by
its buyer at the port — no trucks of ours — so its discharge showed 0 %, no ETA and a false "below rate" warning.
The Incoterm was stored on contracts but no calculation read it.

**Decision.**
- **Inland logistics on the sale.** `contracts.inland_logistics` (`ours` | `buyer`) states who trucks the cargo
  inland under a sales contract; left empty it follows the Incoterm (`Incoterm::sellerCarriesInland()`: CPT, CIP,
  DAP, DPU, DDP → ours; EXW, FCA, FAS, FOB, CFR, CIF → buyer), and a sale with neither keeps the old assumption.
  Only a sale carries it; anything else stores null.
- **The operation's logistics model** (`OperationLogistics`): ours, buyer or mixed, from its live sales contracts;
  no sale yet → ours. Shown on the operation, its progress panel, the quantities and trips screens and the live board.
- **Discharge reports** (`discharge_reports`, `RecordDischargeReport`, `VoidDischargeReport`): the port's own
  cumulative count — agent, stevedore, surveyor (confidence *surveyor*), terminal, master (confidence *imported*) —
  entered in port time, stored in UTC, per ship once an operation carries several, never decreasing against an earlier
  report or exceeding a later one, never in the future; a wrong one is voided with a reason and stays on record.
- **Progress reads the reports when there are any**, whoever trucks the cargo: discharged = each ship's latest
  cumulative added up; last 24 h = now minus the figure standing 24 h ago; average = growth across the reporting
  window; ETA and "below the required rate" follow (the latter now asks for any discharge, not for trips). Without
  reports the port weighbridge stays the measure. `OperationProgress` says which (`dischargedSource`).
- Unchanged on purpose: reconciliation and invoicing already end at the discharge draft survey or tally when there
  are no trucks; "delivered to site" and transit loss count only our trucks, which is what they mean.

## ADR-080 — Public pages that move, and stay readable when they don't

The welcome and sign-in pages tell the product's story with motion: a rotating headline word, a ship sailing a
route line, waves, a sample card whose ring and bars grow into their values, count-up figures, sections that reveal in
turn, an audit chain that links up. `resources/js/public-motion.js` loads only on pages marked `[data-public-motion]`;
every element's resting state is its finished state, reveal classes are applied only once the script runs, and under
`prefers-reduced-motion: reduce` nothing moves — so the content is complete without JavaScript and without motion.
The welcome page adds where money leaks (illustrative amounts, labelled as such), who it is for, a day with CargoFlow
and an FAQ; the sign-in side cycles product facts, never testimonials attributed to people. No external libraries.

## ADR-081 — Who pays what: the terms read like a desk reads them, against the costs booked

**Context.** Incoterms were stored but only decided the inland logistics (ADR-079). A trader still had to work out
by hand whether freight, insurance, loading, discharge and customs were theirs — and nothing noticed a missing
freight cost under a CFR sale, or a freight cost booked under a CIF purchase where the supplier pays it.

**Decision.**
- Contracts gain the bulk qualifiers a desk writes after a term: an **Incoterm variant** on sales and purchases (ST —
  stowed and trimmed, FO — free out, liner out) and **cargo-handling terms** on charters (liner, FI, FO, FIO, FIOS,
  FIOST). A **time charter** contract type joins voyage charter and COA (`ContractType::isCharter()`).
- `CostResponsibility` decides, per operation, who pays each element from the purchase and sale terms, the charter
  and the logistics model: **freight** (ours under any charter we hold; the supplier's under a C/D purchase; the
  buyer's under E/F sales; ours when we buy E/F and sell C/D), **insurance** (ours and compulsory when we sell
  CIF/CIP over a non-CIF purchase; advisable under D-terms; otherwise the buyer's), **loading** (ours under
  EXW/FCA/FAS, and the trimming under plain FOB on a free-in charter; else the supplier's), **discharge** (ours under
  D-terms; the buyer's under E/F or FO; otherwise the charter's FO/FIO/FIOS/FIOST decide), **inland transport** (the
  logistics model) and **customs** (ours only under DDP).
- Each element is held against the costs recorded in its categories: ours and none booked → *missing* (*pending*
  before the ship arrives), the other side's yet booked → *possibly double*, undecidable for a missing term →
  *term missing*. Loading and discharge share the stevedoring category, so a line is not called double while the
  other side of it is ours. Nothing is booked or removed — it is a reading.
- Shown as "Who pays what" on the costs and P&L screens; the operation overview carries a warning that links there,
  for readers who may open the costs.
