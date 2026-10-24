# CargoFlow Intelligence — Roadmap

Every item is delivered as a vertical slice: migration → model → action/service → policy →
request → UI (mobile-first) → tests (incl. tenant isolation) → seed data → verified workflow.
No slice starts while tests / static analysis / migrations are red.

## Phase 0 — Foundation

| # | Slice | Status |
|---|---|---|
| 0.1 | Docker Compose (app, web, mysql, redis, queue, scheduler, mailpit), Laravel 13, quality toolchain (PHPUnit on MySQL, Larastan, Pint) | ✅ |
| 0.2 | Multi-tenancy: companies, memberships, `TenantContext`, fail-closed `CompanyScope`, `ResolveTenant` middleware, company switch, queue context propagation, isolation tests | ✅ |
| 0.3 | Tamper-evident audit: hash-chained `audit_logs`, `AuditLogger`, `Auditable` trait, DB immutability triggers, `cargoflow:audit-verify` (scheduled daily) | ✅ |
| 0.4 | Auth (Fortify): register (creates company + owner), login/logout, forgot/reset, email verification, profile, password change, TOTP 2FA + recovery codes; EN/TR localization + locale resolution; mobile-first layout | ✅ |
| 0.5 | Roles & permissions: permission catalog, system roles, custom role CRUD with anti-escalation, per-company assignment, policies, permission-gated audit log viewer, tests | ✅ |
| 0.6 | Currency / unit foundations (`TimezoneResolver` + `DisplayTime` shipped in 0.5): currencies reference data, `Money`/`ExchangeRate`/`CurrencyConverter`, `Quantity`/`UnitOfMeasure`, company regional settings UI | ✅ |

**Phase 0 complete.** Verified: 150 tests / 1,850 assertions on MySQL, Larastan level 8, Pint,
clean `migrate:fresh --seed` and full rollback, audit chain verification, headless Chrome checks
at 375–1440 px.

## Phase 1 — Core operation

| # | Slice | Status |
|---|---|---|
| 1.1 | Members: email invitations (signed token, new & existing accounts), member list/search, role assignment with anti-escalation, suspend/reactivate, "administration always retained" invariant | ✅ |
| 1.2 | Counterparties (multi-type, contacts, no forced logins), tenant-safe search/autocomplete endpoint, KVKK/GDPR personal-data groundwork | ✅ |
| 1.3 | Ports (UN/LOCODE, IANA timezone, global reference + tenant-defined) and vessels (IMO validation, `VesselDataProviderInterface` + null provider) | ✅ |
| 1.4 | Commodity-agnostic cargo: `CargoType`, `PrimaryMeasure`, `ToleranceProfile`; reconciliation interfaces, `MeasurementEvent`/`TransportLeg` enums and `ReconciliationResult` committed | ✅ |
| 1.5 | Operations: vessel call for a cargo between ports, BL quantity, explicit status machine with audited transitions, exception-first list | ✅ |
| 1.6 | Contracts (structured terms, laycan, time-bar days, price formula field) and documents (private disk, SHA-256, authorized download, cross-tenant download tests) | ✅ |

**Phase 1 complete.** Verified: 254 tests / 3,491 assertions on MySQL, Larastan level 8, Pint, clean
rollback + `migrate:fresh --seed`, audit verification, headless Chrome checks at 375–1440 px, e2e
invitation email via Redis worker and document upload/download hash equality on the Docker stack.

## Phase 2 — Port operation

| # | Slice | Status |
|---|---|---|
| 2.1 | Statement of facts: system + company event types (milestones reserved to system types), point and period events per port side, port-local entry stored in UTC, confidence + source document, revisions with mandatory reason, soft delete with reason, chronology warnings, mobile-first timeline | ✅ |
| 2.2 | Discharge progress derived from SOF (state, key times, stoppages, net working time), status suggestions for the operation, "SOF ahead of status" attention rule | ✅ |
| 2.3 | `LiquidVolumeReconciliation` behind the strategy interface: liquid measurement inputs contract, not registered with the engine | ✅ |

**Phase 2 complete.** Verified: 272 tests on MySQL, Larastan level 8, Pint, clean `migrate:fresh --seed`,
audit verification, headless Chrome checks of SOF timeline, event types and port-call cards.

## Phase 3 — Logistics

| # | Slice | Status |
|---|---|---|
| 3.1 | Carrier fleet: transport assets (truck, trailer, rail wagon, barge, container with ISO 6346 check digit; normalized identifiers, capacity/tare in base units) and drivers (no logins; national ID kept only as keyed hash + last 4; anonymization) | ✅ |
| 3.2 | Transport legs and measurement events: generic `TransportLeg` (mode, carrier, asset, driver, seals, status) with truck trip capture; weighbridge gross/tare/net at port and destination as `MeasurementEvent`s with confidence, ticket number and source document; operation trips list | ✅ |
| 3.3 | Offline-first mobile capture: installable PWA screen, device-side queue, idempotent sync endpoint (client UUID), sync status | ✅ |
| 3.4 | Ticket photo evidence: EXIF/GPS extraction, distance to port/destination, capture-time vs recorded time, editing-software flags, verification result shown with the measurement | ✅ |
| 3.5 | Spreadsheet import (CSV/XLSX): column mapping → validation → preview → error report → commit via queued job with row fingerprints (idempotent) → counts | ✅ |

**Phase 3 complete.** Verified: 330 tests on MySQL, Larastan level 8, Pint, clean `migrate:fresh --seed`,
migration rollback, audit verification, headless Chrome checks of offline capture (queue offline → sync
online), ticket photo evidence and a 121-row CSV import committed by the real Redis queue worker.

## Phase 4 — Reconciliation (FIRST MAJOR MILESTONE)
Strategy engine · `BulkWeightReconciliation` (three-way BL ≈ draft survey ≈ shore/weighbridge;
moisture → DMT) · `UnitCountReconciliation` · draft survey + independent surveyor outturn ·
tolerance profiles per commodity+route · trip anomaly detection with severity · operation
progress · financial exposure · **Case/Claim with evidence pack and recovered amount** ·
deadfreight detection. Answers: *where did the cargo go, does quantity reconcile?*

| # | Slice | Status |
|---|---|---|
| 4.1 | Vessel quantity evidence: BL figure, load/discharge draft surveys (independent surveyor), ship's figures, moisture — `MeasurementEvent`s with port side, surveyor, source document, confidence, correction by supersede; operation quantities page | ✅ |
| 4.2 | `BulkWeightReconciliation`: three-way BL ≈ draft survey ≈ weighbridge totals, moisture → DMT, tolerance profile, per-leg variance, financial exposure from contract price; persisted `ReconciliationRun` (input hash, fingerprint, history); reconciliation page with drill-down to evidence | ✅ |
| 4.3 | `UnitCountReconciliation`: piece/bag counts with damaged units, weight as secondary; piece-count capture | ✅ |
| 4.4 | Anomaly detection with severity and lifecycle (leg shortage/gain beyond leg tolerance, overdue in transit, unregistered plate, photo evidence review, duplicate ticket, over capacity, deadfreight vs contract); idempotent re-detection job; anomaly list | ✅ |
| 4.5 | Cases/claims from variances or anomalies: type, workflow, detected/claimed/recovered money, evidence pack, correspondence log, counterparty; "detected → recovered" KPI | ✅ |
| 4.6 | Operation progress & exposure panel (discharged vs BL, rate, ETA to completion, variance & exposure, exceptions) and demo data for the whole chain | ✅ |

**Phase 4 complete.** Verified: 361 tests on MySQL (calculator figures cross-checked with bc), Larastan level 8, Pint,
clean `migrate:fresh --seed` with anomaly detection and a demo claim, migration rollbacks, audit verification, headless
Chrome checks of quantities, reconciliation, exceptions, cases and the operation panel at 375/768/1440 px.

## Phase 5 — Laytime / Demurrage
Rules-based laytime engine (audit trail, visible manual overrides) · demurrage/despatch with
calculation history · **claim lifecycle claimed → agreed → settled** · **time-bar countdown,
missing-document checklist, alerts** · deadfreight.

| # | Slice | Status |
|---|---|---|
| 5.1 | Laytime engine: pure calculator (NOR + notice time or earlier commencement, SOF periods with laytime effect, SHINC/SHEX/SSHEX/SHEXEIU/SHEXUU in port local time, holidays, once on demurrage always on demurrage, demurrage/despatch money); laytime effect on SOF event types; fixed laytime hours on contracts | ✅ |
| 5.2 | Laytime calculations: loader from contract + SOF, stored calculation history (input hash, fingerprint), visible manual overrides (reason, user, old → new), laytime page with timeline, laytime remaining and demurrage exposure on the operation panel | ✅ |
| 5.3 | Demurrage/despatch claims: claim from a calculation with evidence, claimed → agreed → settled amounts, time bar derived from contract days after completion, required-document checklist | ✅ |
| 5.4 | Time-bar alerts: countdown, approaching/missed exceptions, scheduled notifications to case owners and claim managers | ✅ |
| 5.5 | Deadfreight valuation from charter terms and end-to-end demo data (completed operation with a demurrage claim approaching its time bar) | ✅ |

**Phase 5 complete.** Verified: 376 tests on MySQL (laytime scenarios worked by hand and checked with bc), Larastan level 8,
Pint, clean `migrate:fresh --seed` (Aurora on demurrage, Ege Trader demurrage receivable ten days from its time bar),
migration rollbacks, audit verification, headless Chrome checks of the laytime page, claims, time bars and exceptions.

## Phase 6 — Financial
Costs · carrier rates · invoices + logistics invoice reconciliation (overbilling, approve/reject)
· **provisional vs final invoicing** · **price formula / index-linked price + manual final
adjustment** · FX rates (explicit source/date) · **FX gain/loss line** · operation P&L.

| # | Slice | Status |
|---|---|---|
| 6.1 | FX rates: stored rates with source and date (platform + company), lookup with exact date / inverse / fallback window, `MoneyConverter` that refuses to convert without a rate, settings screen | ✅ |
| 6.2 | Costs and carrier rates: cost categories and entries (manual and derived from laytime, claims, trips), carrier tariffs per carrier/route/mode, expected inland cost per trip | ✅ |
| 6.3 | Invoices: payable and receivable, provisional vs final, lines, generated from contract price and reconciled quantities, price-formula manual adjustment | ✅ |
| 6.4 | Logistics invoice reconciliation: expected vs billed per category, overbilling exception, approval needs a written reason, approved invoices become costs and replace the tariff expectation, overbilling case from the invoice | ✅ |
| 6.5 | Operation P&L: cargo cost from the purchase contract, revenue from issued sales invoices net of tax, every line in its own currency and converted with the stored rate of its date, an explicit FX gain/loss line against a chosen report date, currency exposure, demo finance data | ✅ |

**Phase 6 complete.** Verified: 394 tests on MySQL (money and FX figures cross-checked with bc), Larastan level 8,
Pint, `migrate:fresh --seed`, per-slice rollback, `cargoflow:audit-verify`, and the finance screens checked in a
headless browser at 375/768/1440 px. Demo story: MV Aurora sold at 132.50 USD/t against coal invoiced at 96.00,
charter freight and port costs in USD and TRY, a haulage invoice 6.4 % above its tariff waiting for a decision,
and a result of ≈ 106 k USD that loses ≈ 0.8 k to the lira drifting since the port dues were booked.

## Phase 7 — AI
Provider abstraction · contract & SOF extraction (propose/confirm) · "Explain this operation" over
deterministic facts · executive interpretation · AI-drafted claim letters (human-confirmed) ·
natural-language analytics over deterministic figures.

AI proposes, humans confirm. AI never performs authoritative arithmetic and never writes to a
contract, quantity, laytime, invoice or cost line without a person confirming each field. Every
answer cites the deterministic facts it was given; missing data is stated as missing. The product
stays fully functional with AI switched off.

| # | Slice | Status |
|---|---|---|
| 7.1 | Provider abstraction: `AiProvider` with a null, a fake and a Claude provider (keys from config, never code), prompt versions, its own queue, a per-tenant interaction log with tokens/cost/latency including failures, a monthly budget that refuses rather than overspends, settings screen with a connection test and spend to date | ✅ |
| 7.2 | "Explain this operation": a deterministic fact pack (identity, progress, quantities, reconciliation, laytime, exceptions, claims, result) with confidence labels and stated gaps, always on screen; an answer that must cite fact ids or is refused, stored per fact fingerprint so the same figures cost nothing and a changed figure makes the reading stale | ✅ |
| 7.3 | Contract terms extraction: a proposal per field from an uploaded charter party or contract (PDF, image or text sent as an attachment, integrity checked first), each proposed value typed against a closed list of 21 terms and carrying the quote it came from, a review screen with accept/edit/reject per field, applying refused while anything is undecided and otherwise written through `SaveContract` with confidence `ai_extracted`; `ai.confirm` is a separate right from `ai.use` | ✅ |
| 7.4 | Statement of facts extraction: proposed entries (type, port side, times in the port's own local time) from a document, each quoting its line; reviewed and confirmed or corrected one by one, written through `RecordSofEvent` with confidence `ai_extracted` and converted to UTC by the system; re-reading the same document adds nothing twice | ✅ |
| 7.5 | Executive view: deterministic portfolio roll-up (operations under way and cargo in progress, open exceptions by severity, claims and their deadlines, demurrage running, invoices awaiting a decision, result of finished operations) read through the services that own each figure, with an optional AI reading that cites them | ✅ |
| 7.6 | AI-drafted claim letters from the claim's own facts, every money and quantity figure in the draft checked against those facts before it is kept, edited and saved by a person as outgoing correspondence | ✅ |

**Phase 7 complete.** Verified: 426 tests on MySQL, Larastan level 8, Pint, `migrate:fresh --seed`, per-slice
rollback, `cargoflow:audit-verify`, and every AI screen checked in a headless browser at 375/768/1440 px with AI
switched off — which is the state that matters most, since nothing here may depend on a provider being reachable.

## Phase 8 — Integrations
AIS · ERP · weighbridge · email/WhatsApp ingestion · weather · FX · OCR · **sanctions screening
(vessel IMO + counterparties) / KYC** — real providers only with credentials and business need;
core works without them.

Every integration sits behind an interface with a null implementation, is off until configured, and records
what it did. Nothing a customer depends on may break because a third party is unreachable.

| # | Slice | Status |
|---|---|---|
| 8.1 | Integration framework and the first real feed: `ExchangeRateFeed` behind a null default, the Turkish central bank bulletin read per quoted unit, platform rates written with the source and date they were published under, every call recorded (outcome, items, latency, reason), a daily scheduled sync and a throttled manual fetch behind `integrations.manage` | ✅ |
| 8.2 | Sanctions screening: counterparties and vessels against a CSV list the operator supplies, matched by identifier or by name through legal forms and diacritics, every result recorded with the list's digest as its version — a clean one too — and a match raising a critical exception on the operations that party is on, cleared only by a person with a reason | ✅ |
| 8.3 | Vessel positions (AIS): any vendor answering a URL with JSON, mapped by configuration; each sighting kept with the provider's own timestamp and shown with its age and a plain statement that it is not our record; fetched hourly only for vessels on operations under way, and feeding no laytime, quantity or money figure | ✅ |
| 8.4 | Inbound documents: a secret address per company, a webhook authenticated by a shared secret, attachments held apart from the document store until an unambiguous reference — or a person — files them, with retries, unknown addresses and refused file types all handled without telling a sender anything | ✅ |
| 8.5 | Accounting export: settled invoices and cost lines as a deterministic signed JSON batch, each record leaving exactly once, the batch kept as it was sent with its digest, downloadable or posted to an endpoint, and re-sending sending the same bytes rather than re-exporting | ✅ |

| 8.6 | Vessel position on a map: a sighting is asked for as soon as an IMO or MMSI is recorded (on the queue, never in the request), and the vessel page draws the last known position and the recent track on an OpenStreetMap map, still labelled with its age and still feeding no figure | ✅ |

| 8.7 | Vessel record: her voyages with what she carried, how fast she discharged, open exceptions, what her laytime cost and what the voyages made — read through the services that own each figure, with money gathered only for a reader who may see money | ✅ |

**Phase 8 complete.** Verified: 451 tests on MySQL, Larastan level 8, Pint, `migrate:fresh --seed`, per-slice
rollback, `cargoflow:audit-verify`, and every integration screen checked in a headless browser at 375/768/1440 px
**with nothing configured** — the state every customer starts in, and the one that proves the core does not depend
on any third party.

## Phase 9 — the cargo chain per vessel

| # | Slice | Status |
|---|---|---|
| 9.1 | Per-vessel logistics: an operation carries several vessels, each with her own bill of lading and her own trucks; a trip names the ship it was loaded from (compulsory once there are two, in the form, offline and in a spreadsheet import), ship → truck → destination and both differences are followed per vessel and still add up to the operation, and the operation's own figure becomes every ship's papers added up | ✅ |

| 9.2 | The operation as the hub: a lifecycle strip at the top (which step, when each was reached, what is ahead), one bar carrying every part of the operation with what is waiting in each — offered only where the person may go — on the operation and on every screen underneath it, and each vessel's last known position with a map of them, inside the operation | ✅ |

| 10.1 | The owner's own home page: how much work was finished this month, quarter, year or over twelve months, against the same window before it; what is under way and what is waiting; cargo delivered and trips run; what is open right now, with money only where money may be seen — and twelve months of it drawn | ✅ |
| 10.2 | Fewer doors: daily navigation trimmed to the work, records grouped, and nine configuration screens behind one settings page; one search box for a plate, a reference, an invoice number, a ship or a company, finding only what the person may already open | ✅ |
| 10.3 | Lists leave as spreadsheets (operations and trips, filters and all, with cells Excel reads as text) and every screen prints as a document | ✅ |

| 10.5 | The same booking for claims and laytime: a claim is valued at the rate chosen when it is opened, a calculation at the rate chosen when it is closed, derived cost lines inherit it, and leaving the field empty on an edit keeps what was already booked rather than quietly re-valuing it | ✅ |
| 10.4 | The rate is part of the transaction: a cost and an invoice are booked at the rate a person chooses at the moment of entry — the bank's, the customs rate, the one agreed — kept on the record with the currency it converts to and where it came from, used as the historical value in the result, and falling back to the stored rate only when nobody types one | ✅ |
| 10.6 | A corporate reading: Inter, a navy frame and one saturated blue, soft surfaces, Select2 on every drop-down, aligned filter bars and tables, and an "About this screen" guide (what is here, where the figures come from, what you can do) on every screen and operation tab, in English and Turkish | ✅ |
| 10.7 | Cursor pagination on every list (and on documents of an operation or contract): unique tie-breakers, stored sort keys for the lists that sorted on an expression or a nullable column, counts loaded after the page is cut, previous/next with the records on the page | ✅ |
| 10.8 | The owner's home page as a company overview (live banner, work and money bands, three-way twelve-month chart, operations board, deadlines, finished results), Flatpickr on every date field, a fuller colour treatment across every screen | ✅ |
| 10.9 | Laytime money in the contract's direction (demurrage receivable / despatch payable under a sale), a finished operation's average rate measured to its last weighing, record links only for readers who may open them, search and filters that answer as you type | ✅ |
| 11.1 | Reports: profitability (by commodity, buyer, route, month; per-tonne waterfall), carrier scorecard, demurrage & claims funnel, transit loss trend — each with CSV export, money only for finance | ✅ |
| 11.2 | Generated documents: voyage close-out PDF, laytime statement PDF, claim pack (PDF + ZIP of originals); the owner's weekly summary e-mail | ✅ |
| 11.3 | Live board: every ship under way with contracts, lifecycle, progress, laytime, latest events and a fleet map of ships in port and at sea; five more ships in the demo fleet | ✅ |
| 11.4 | Production image and single-host compose, nightly database + document backup, CI on every push | ✅ |
| 11.5 | A welcome page for visitors and a split brand/form layout for every guest screen | ✅ |
| 11.6 | Who trucks the cargo: inland logistics on the sale (stated or from the Incoterm), the operation's logistics model (ours / buyer / mixed), the port's discharge reports as the measure of the discharge, screens that say whose logistics it is | ✅ |
| 11.7 | Who pays what: Incoterm qualifiers (ST, FO, liner out), charter cargo-handling terms (liner … FIOST), time charter; freight, insurance, loading, discharge, inland and customs responsibility from the contracts, held against the costs booked | ✅ |

## Later (moat)
Anonymized cross-tenant benchmarking (aggregate only) · tamper-evident audit anchoring
(external timestamping).

## Demo seed target (grows each phase)
Atlas Commodities · MV Aurora, Italy → Iskenderun, ~18,500 MT · contract · BL · SOF · carriers &
trucks · hundreds of trips · port & destination measurements · intentional anomalies · invoice
mismatch · demurrage scenario · claim approaching time-bar · **a split cargo off two ships**
(MV Toros 14,000 t + MV Kilikya 9,000 t, fourteen trucks, a visible shortfall on one of them).
