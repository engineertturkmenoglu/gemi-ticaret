# CargoFlow Intelligence — Architecture

Status: living document. Authoritative inputs: `docs/SPEC.md` → this file → `docs/decisions.md`.

## 1. System shape

A single Laravel 13 modular monolith (PHP 8.4, MySQL 8.4, Redis 7), deployed with Docker Compose.

```
            ┌──────────── web (nginx) ────────────┐
 browser ──▶│  static assets / fastcgi → app      │
            └──────────────┬──────────────────────┘
                           ▼
   app (php-fpm) ── MySQL 8.4 (UTC, InnoDB, utf8mb4)
        │   └────── Redis 7 (cache, sessions, queues, locks)
        ▼
   queue (queue:work redis)   scheduler (schedule:work)   mailpit (dev only)
```

Code layout (domain-first inside the Laravel skeleton):

```
app/
  Domain/<Context>/            pure-ish domain code per bounded context
      Actions/                 one use case = one invokable class (the only place state changes)
      Enums/  ValueObjects/  DTOs/  Events/  Exceptions/  Services/
  Http/Controllers/<Context>/  thin: authorize → validate (FormRequest) → call Action → respond
  Http/Requests/<Context>/     validation only
  Models/                      Eloquent models (persistence + relationships, no business rules)
  Policies/                    permission-based authorization
  Support/Tenancy/             tenant context, scope, middleware, queue propagation
```

Bounded contexts (added as phases land): `Tenancy`, `Identity` (auth/users/roles),
`Audit`, `Localization`, `Measurement` (units/quantities), `Money` (currencies/FX),
`Operations`, `Cargo`, `PortCall` (SOF), `Logistics` (transport legs), `Reconciliation`,
`Laytime`, `Finance`, `Intelligence` (AI), `Integrations`.

Rules: controllers never contain business rules; Blade never computes; Actions are the only
writers of business state and each one is wrapped in a DB transaction together with its audit
entry.

## 2. Tenant model & secure context resolution

**Model:** single database, shared schema, row-level isolation via `company_id`
(tenant = `Company`). Chosen for operational simplicity, cross-tenant anonymized benchmarking
later, and because MySQL row-level scoping with enforced global scopes is well understood.
(ADR-003)

**Identity vs membership:** `users` are global identities. A user joins companies via
`company_memberships` (status: active/suspended). One person may belong to several tenants
(e.g. a surveyor or consultant) without duplicate logins.

**Resolution (per request, server-side only):**

1. `auth` + `verified` middleware authenticate the user.
2. `ResolveTenant` middleware reads the *candidate* company from the session
   (`tenant.company_id`), falling back to `users.current_company_id`, then the first active
   membership. The candidate is **verified against an active membership on every request**.
   Nothing from the request body/query is ever used.
3. `TenantContext` (a request-scoped singleton, `app()->scoped`) is set. It also drives the
   Spatie permission team id through `TenantPermissionTeamResolver`, so permission checks are
   always evaluated for the current company.
4. `ResolveTenant` is registered in the middleware priority list **before**
   `SubstituteBindings`, so route-model binding already runs tenant-scoped.

**Enforcement on models** — `BelongsToCompany` trait:

- Adds `CompanyScope` global scope. With no tenant context the scope **fails closed**
  (throws `TenantContextMissing`) instead of returning all rows. Platform/system code must opt out
  explicitly via `TenantContext::runAsSystem(fn () => …)`, which is greppable and reviewed.
- On `creating`, `company_id` is stamped from the context. A pre-filled `company_id` that differs
  from the context throws `CrossTenantWriteAttempt`. `company_id` is never mass-assignable.
- Lookups by id from a foreign tenant therefore resolve to 404, never 403 (no existence oracle).

**Queues / jobs / notifications:** `TenantContext` writes the company id into Laravel's
`Context` (hidden). Laravel serializes `Context` into every queued payload; on the worker the
`Context::hydrated` hook restores `TenantContext` before the job runs. A job dispatched without a
tenant runs with no tenant and any tenant-scoped query fails closed. Proven by tests that go
through a real queue worker. Gotcha: `Job::dispatch()` returns a `PendingDispatch` that dispatches
on destruct — inside `runForCompany()` use statement form, never `fn () => Job::dispatch()`.

**Caches:** any tenant data cached must include the company id in the key
(`TenantCache::key()`); Spatie's permission cache is global but team-aware.

**Mandatory isolation tests per module:** direct URL access by foreign ULID, list/search,
autocomplete, export, API, document download, notifications, queued jobs.

## 3. Authorization model

- Spatie Laravel Permission with **teams** enabled; `team_foreign_key = company_id`.
- Permissions are a fixed, code-defined catalog (`App\Domain\Identity\Enums\Permission`, string
  backed, `module.action` naming). `cargoflow:sync-permissions` (idempotent) keeps the database in
  sync and is run by migrations/seeders/deploy.
- **System roles** are global rows (`company_id = NULL`, `is_system = true`), identical for every
  tenant, not editable by tenants. Their permission sets live in code
  (`SystemRole::permissions()`), so they evolve with the product.
- **Custom roles** are tenant rows (`company_id = tenant`, `is_system = false`) created by users
  holding `roles.manage`. A user can only grant permissions they themselves hold
  (no privilege escalation).
- Code checks **permissions only** (`$user->can(Permission::RolesManage)` / policies); role names
  never appear in authorization logic.
- Role assignment is per company (Spatie teams pivot), so the same user may be Finance Manager in
  company A and Viewer in company B.

## 4. Deterministic calculation engines

Everything that produces a number someone may be paid, billed or blamed for (quantities,
variances, laytime, demurrage, invoices, P&L, FX) is:

- plain PHP in `app/Domain/*/Services` using `brick/math` / `brick/money` (arbitrary precision,
  explicit rounding mode, never `float`);
- pure (inputs → result object); side effects happen in the calling Action;
- versioned: results persist the engine version + input snapshot hash so a figure can be
  recomputed and explained later;
- unit tested with hand-checked fixtures;
- audited: every persisted result and every manual override (reason, user, timestamp, old, new)
  writes an audit entry.

AI never computes authoritative figures (see §6).

## 5. Commodity-agnostic reconciliation (strategy pattern)

The core never assumes weight, trucks, or weighbridges.

- `Cargo` carries `CargoType` (bulk_dry, bulk_liquid, bagged, breakbulk, containerized, project,
  roro), `primary_measure` (weight/volume/piece/container), secondary measures, `quality_tracked`,
  `moisture_governed`, and a `ToleranceProfile`.
- Every quantity observation is a `MeasurementEvent` (point, method, quantity + unit, confidence,
  source document). New cargo types add points/methods, not columns.
- Transport is a `TransportLeg` (mode: truck, rail, barge, pipeline, container_haul);
  `TruckTrip` is the truck implementation with its own fast mobile UI.
- `ReconciliationEngine` selects a `ReconciliationStrategyInterface` implementation from the
  cargo's type/primary measure and returns a common `ReconciliationResult`
  (variance abs/pct, within tolerance, financial exposure, evidence sources, confidence,
  breakdown). Dashboards, P&L, reports consume only `ReconciliationResult`.
- Implemented fully in Phase 4: `BulkWeightReconciliation` (BL ≈ draft survey ≈ shore/weighbridge,
  moisture → DMT) and `UnitCountReconciliation`. `LiquidVolumeReconciliation` is an interface stub
  (Phase 2); container/project/roro are enum + empty strategy.

## 6. AI architecture

- `AiProviderInterface` (Claude by default; provider/model/keys from config + secrets, never code).
- **Propose / confirm:** AI output is stored as a `Proposal` (source document, extracted fields,
  model, prompt version, confidence). Nothing mutates contracts, weights, laytime, demurrage,
  invoices or financial records until a user with the right permission confirms each field.
  Confirmed values carry confidence `ai_extracted` and a link to the proposal.
- Interpretation ("Explain this operation") receives only deterministic figures + their
  confidence labels as structured input and must cite them; missing data is stated as missing.
- AI jobs run on a dedicated queue with retries, timeouts, cost logging, and tenant context.
- The product is fully functional with AI disabled.

## 7. Integration architecture

- Each external concern is an interface in the domain (`VesselDataProviderInterface`,
  `FxRateProviderInterface`, `WeighbridgeIngestInterface`, `OcrProviderInterface`,
  `SanctionsScreeningInterface`, …) with a `Null*` implementation bound by default.
  **Graceful absence:** no credentials → null adapter → the feature degrades to manual entry.
- Adapters live in `app/Integrations/<Provider>`, are bound via config, run in queued jobs with
  exponential backoff, idempotency keys, and a per-tenant circuit breaker; raw payloads are kept
  for evidence.

## 8. Timezone strategy

- `app.timezone = UTC`; MySQL session time zone forced to `+00:00`; all `datetime` columns hold
  UTC. Columns use `datetime` (not `timestamp`, avoiding the 2038 limit and implicit conversion).
- Display timezone resolution (`TimezoneResolver`):
  operational events at a port → **port timezone**; everything else →
  **user override → company default → UTC**.
- Rendering only through `App\Support\Time\DisplayTime` / `<x-datetime>`; the UI always shows the
  zone abbreviation/offset for operational timestamps.
- User input in local time is converted to UTC in the FormRequest/DTO layer with an explicit zone.
- Laytime and duration math happens on UTC instants (CarbonImmutable), never on wall clock.

## 9. Currency & unit strategy

**Money**
- Amounts stored as `DECIMAL(20,4)` + `CHAR(3)` ISO-4217 currency column side by side; the
  original transaction currency is always preserved.
- In PHP amounts are `App\Domain\Money\ValueObjects\Money` (wrapping `brick/money`), never floats.
- `currencies` is global reference data (code, numeric code, minor units, active flag).
- Cross-currency figures require an `ExchangeRate` value object (base, quote, rate DECIMAL(20,10),
  source, rate date). `CurrencyConverter` refuses to convert without one. Converted amounts store
  the rate, source and date next to the result.
- Company has a reporting currency; users never see a silent conversion.

**Units / quantities**
- `UnitOfMeasure` enum knows its `Dimension` (mass, volume, count) and exact conversion factor to
  the dimension base unit.
- Base units, stored: **mass = kilogram `DECIMAL(20,3)`**, **volume = litre `DECIMAL(20,3)`**,
  **count = piece `DECIMAL(20,0)`**. Conversion factors are exact decimals
  (e.g. long ton = 1016.0469088 kg).
- Calculations happen only on base units via `Quantity` value objects; display converts to the
  company/user preferred unit with explicit scale.
- Moisture normalization (wet → dry metric tonne) and volume ↔ mass (density/VCF) are
  domain services in later phases, never unit conversions.

**Presentation without floats.** `NumberFormatter` only accepts PHP floats under strict types, so
`LocaleDecimalFormatter` takes separators and the currency pattern from ICU and the digits from the
decimal string (verified beyond 2^53). `QuantityFormatter` renders in the company's preferred unit;
changing display units or reporting currency never rewrites stored data.

## 10. Audit (tamper-evident)

- `audit_logs` is append-only. Each row stores actor, company, event, subject (type + id),
  old/new values (sensitive attributes redacted), reason, IP, user agent, `occurred_at` (UTC,
  microseconds).
- Rows form a **hash chain per company** (and one platform chain): `hash =
  HMAC-SHA256(key, canonical_json(row) ‖ previous_hash)`; `sequence` is gapless.
  The chain head is locked (`SELECT … FOR UPDATE` on `audit_chain_heads`) inside the same
  transaction as the business write, so an audit entry exists iff the change committed.
- The Eloquent model refuses update/delete; on MySQL, triggers reject `UPDATE`/`DELETE` at the
  database level.
- `cargoflow:audit-verify` recomputes the chain and reports the first broken link.
- Audit key: `AUDIT_HMAC_KEY` (rotation keeps `key_id` per row).

## 11. Localization

- Translation files only (`lang/{locale}/*.php`); no hardcoded UI strings. English is the fallback.
- Supported locales are configured in `config/cargoflow.php`; adding IT/ES/DE/AR/ZH = add a
  locale entry + translation files (RTL flag already on the locale definition).
- Locale resolution (`LocaleResolver`): user preference → company default → guest session choice →
  `Accept-Language` → `en`. Applied in the web group and re-applied by `ResolveTenant`.
- Framework strings used by notifications/mail are translated through `lang/{locale}.json`.
- A test asserts every key present in `en` exists in all other enabled locales.

## 12. Frontend

- Blade + Tailwind CSS v4 + Alpine.js via Vite; mobile-first. Large tables render as card lists
  under `md`. Breakpoints verified: 375 / 430 / 768 / 1024 / 1440.
- Server-rendered first for field connectivity; offline-first capture uses a small service worker
  plus an IndexedDB queue (`resources/js/offline-capture.js`, ADR-033).
- Long-running work goes through the Redis queue worker (`queue` service), e.g. spreadsheet imports
  (`App\Jobs\CommitTripImport`); jobs inherit the dispatcher's tenant via hidden Context.

## 13. Quality gates

`php artisan test` (MySQL, same engine as prod) · `vendor/bin/phpstan` (Larastan, level 8) ·
`vendor/bin/pint --test` · `php artisan migrate:fresh --seed` clean · docs updated · commit.
