# CargoFlow Intelligence — Domain Model

Status: living document. ✅ = implemented, 🧩 = interface/enum committed, ⏳ = planned (phase).

Conventions: every business table has `id` (bigint, internal joins), `ulid` (external identifier,
used in URLs/API), `company_id` (tenant) unless marked **global**, `created_at/updated_at` (UTC).
Money = `DECIMAL(20,4)` + `CHAR(3)` currency. Quantities stored in base units (kg / L / piece).

## 1. Foundation (Phase 0)

| Entity | Scope | Notes |
|---|---|---|
| ✅ `Company` | global (the tenant) | name, slug, country, default locale, timezone, reporting currency, mass/volume unit |
| ✅ `User` | global identity | name, email, password, locale/timezone overrides (nullable), `current_company_id`, 2FA columns |
| ✅ `CompanyMembership` | tenant | user ↔ company, status (active/suspended), joined_at |
| ✅ `CompanyInvitation` | tenant | email, SHA-256 token hash, role ids, inviter, expires/accepted/revoked timestamps |
| ✅ `Role` (Spatie) | global (system) or tenant (custom) | `is_system`, `key` (system), description |
| ✅ `Permission` (Spatie) | global | code catalog `module.action` |
| ✅ `AuditLog` | tenant or platform chain | hash-chained, append-only |
| ✅ `AuditChainHead` | per chain | last sequence + hash; locked on write |
| ✅ `Currency` | global reference | ISO 4217 current codes; metals/funds/test codes inactive; names localized via symfony/intl |
| ✅ Value objects | — | `Money`, `ExchangeRate`, `ConvertedMoney`, `Quantity`, `UnitOfMeasure`, `Dimension` |

```
User ──< CompanyMembership >── Company ──< (all tenant records)
User ──< model_has_roles[company_id] >── Role ──< role_has_permissions >── Permission
Company ──< AuditLog (hash chain) ── AuditChainHead
```

## 2. Core operation (Phase 1)

| Entity | Notes |
|---|---|
| ✅ `Counterparty` | multi-type (supplier, buyer, shipowner, charterer, broker, agent, surveyor, carrier, stevedore, warehouse, bank, insurer, other) via `counterparty_types`; archived not deleted; no login required; KYC/sanctions later |
| ✅ `CounterpartyContact` | person at a counterparty; personal data audited without values; erasable (anonymized) |
| ✅ `Port` | global reference (company_id NULL, curated UN/LOCODE seed) + tenant-defined ports/terminals/jetties; **IANA timezone required**; `SharedOrTenantOwned` |
| ✅ `Vessel` | tenant-scoped; IMO (check digit), MMSI, flag, type, `deadweight_kg` (base unit), gross tonnage; optional enrichment via `VesselDataProviderInterface` (null provider by default, fills empty fields only, source recorded) |
| ✅ `Commodity` | cargo definition: `CargoType`, `PrimaryMeasure`, `secondary_measures[]`, `quality_tracked`, `moisture_governed` (only dry bulk/bagged by weight), default unit; global templates + tenant-defined (`SharedOrTenantOwned`) |
| ✅ `ToleranceProfile` | tenant-owned; commodity/load port/discharge port (NULL = any), scope leg/operation, expected loss %, tolerance %, minimum tolerance in base unit; most specific match wins (commodity 4, discharge 2, load 1) |
| ✅ `Operation` | commodity from load port to discharge port; vessel, supplier/buyer/agent (type-checked); BL quantity in base unit + as captured; laycan; ETA (UTC, entered/shown in discharge port tz); `OP-YYYY-NNNN` per-company gapless reference; implements `ReconciliationSubject` |
| ✅ `OperationVessel` | a vessel on an operation — her parcel of the cargo: sequence (1 = lead), note, her own bill of lading and draft surveys (`measurement_events.operation_vessel_id`) and her own trucks (`transport_legs.operation_vessel_id`); one row per vessel per operation; `operations.vessel_id` is **derived** from it (the lead vessel), never a second truth |
| ✅ `OperationStatusChange` | status history: from, to, reason, user, microsecond timestamp |
| ✅ `CompanySequence` | per-company gapless counters, drawn inside the using transaction |
| ✅ `Contract` | sales / purchase / voyage charter / COA / logistics; counterparty type checked per contract type; quantity ± tolerance (base unit + as captured); fixed price (original currency, 4 dp) or index-linked formula; incoterm; laycan; discharge rate + laytime basis + notice time; demurrage/despatch per day with currency; claim time-bar days (required with demurrage); signed original attached as `Document`; linked to operations (same commodity) |
| ✅ `Document` | polymorphic (operation, contract); typed (BL, charter party, SOF, draft survey, weighbridge ticket, invoice…); private disk path `{company}/{yyyy}/{mm}/{ulid}.bin`; MIME sniffed from bytes; SHA-256 verified on every download; soft delete keeps the file; downloads audited |

One operation can carry **several vessels** (a cargo split over three ships is one sale, one buyer, one
discharge port). Each is an `OperationVessel`; every truck names the one it was loaded from, which is optional
only while the operation has a single vessel and refused outright once it has two. A vessel's figures and her
trips stay hers, so ship → truck → destination is followed per parcel (`CargoChainReport`) while the operation's
own figure is every ship's paperwork **added up** (`VesselFigureSelector`), never a choice between them. A parcel
cannot be removed once a trip or a figure has been recorded against her. What stays once per operation is the
port call: the statement of facts and the laytime calculation belong to the lead vessel.

`Operation` status: `draft → planned → nominated → arrived → berthed → discharging → completed →
reconciled → closed`, `cancelled` (with reason) from any status before discharging ends; transitions
only through `TransitionOperation` (row lock, guards in `OperationStateMachine`). Guards: nominated
needs vessel + ETA; arrived needs vessel; discharging/completed need BL quantity; reconciled needs a
reconciliation run (Phase 4). Commercial key data locks from completion.

## 3. Commodity-agnostic core (contracts committed in slice 1.4, strategies implemented in Phase 4)

Implemented in code: `CargoType`, `PrimaryMeasure`, `ToleranceScope`, `MeasurementPoint`,
`MeasurementMethod`, `TransportMode`, `DataConfidence` (with `weakest()`),
`ReconciliationStrategyKey::for(type, measure)`, `ReconciliationSubject`,
`ReconciliationStrategyInterface`, `ReconciliationResult`/`ReconciliationLine`/`EvidenceReference`,
`ReconciliationEngine` (tagged strategies; `ReconciliationNotAvailable` until a strategy exists),
`ToleranceCalculator`, `ToleranceProfileResolver`. In this document "Cargo" is the `Commodity`
model; the quantity carried on an operation is recorded on the operation (slice 1.5).

```
enum CargoType: bulk_dry | bulk_liquid | bagged | breakbulk | containerized | project | roro
enum PrimaryMeasure: weight | volume | piece | container

Cargo
  type: CargoType
  primary_measure: PrimaryMeasure
  secondary_measures: PrimaryMeasure[]
  quality_tracked: bool
  moisture_governed: bool
  tolerance_profile_id → ToleranceProfile (commodity + route → expected loss %, band, basis)

MeasurementEvent
  operation_id, transport_leg_id?  (either operation-level or leg-level)
  point:  origin | draft_survey | shore_tank | ship_figure | gate_in |
          weighbridge_port | weighbridge_dest | tank_gauge_dest | piece_count | container_tally
  method: draft_survey | weighbridge | flow_meter | tank_gauge | ullage | tally | assay
  quantity_base (DECIMAL) + dimension, original_value + original_unit (as captured)
  moisture_pct?, confidence: confirmed | surveyor | imported | estimated | ai_extracted
  measured_at (UTC), location (lat/lng?), source_document_id, captured_by

TransportLeg
  mode: truck | rail | barge | pipeline | container_haul
  carrier_id → Counterparty, asset (plate | wagon | barge | container no), driver_id?
  manifest_type: quantity | piece_list | container_list
  status, departed_at, arrived_at, seal_numbers[]
  measurements → MeasurementEvent[] (load + discharge)
  TruckTrip = TransportLeg where mode = truck (dedicated mobile UI)

interface ReconciliationStrategyInterface
  supports(Cargo): bool
  reconcile(Operation): ReconciliationResult

ReconciliationResult (value object, persisted as ReconciliationRun)
  variance_abs: Quantity, variance_pct: decimal
  within_tolerance: bool, financial_exposure: Money
  evidence_sources: MeasurementEvent refs, confidence: DataConfidence
  breakdown: lines[], engine_version, input_hash

Strategies: BulkWeightReconciliation ✔P4 · UnitCountReconciliation ✔P4 ·
            LiquidVolumeReconciliation ✅ stub (P2: LiquidVolumeInputs contract, VolumeCorrectionFactor
            GOV×VCF=GSV; not registered, refuses to produce figures) · Container/Piece (enum only)
```

`DataConfidence` (all KPIs): confirmed · surveyor · imported · ai_extracted · calculated ·
estimated · missing · disputed.

## 3b. Fleet (Phase 3.1)

✅ `TransportAsset` (kind truck/trailer/rail wagon/barge/container → `TransportMode`; carrier = counterparty of
type carrier or own fleet; normalized `identifier` + display form; ISO 6346 check for containers; capacity
and tare in kg), ✅ `Driver` (no login; carrier; name/phone/licence as personal data; national ID only as
HMAC fingerprint + last 4; anonymizable).

## 3c. Transport legs & measurements (Phase 3.2)

✅ `TransportLeg` (operation, **the operation's vessel the cargo came off** (`operation_vessel_id`), per-operation sequence, `TransportMode`, `LegStatus` in_transit/delivered/cancelled,
carrier, matched asset/trailer/driver, vehicle identifier as captured, waybill, destination, seals, departed/arrived
UTC, cancellation reason, `client_uuid` idempotency key), ✅ `MeasurementEvent` (point, method, dimension, net
`quantity_base`, weighbridge gross/tare, original value + unit, moisture %, confidence, measured_at UTC, ticket
number, source document, coordinates, `client_uuid` of the capturing device; corrections supersede with reason — old rows remain), `TripSummary`
(SQL aggregates over current, non-cancelled figures, whole-operation and split per vessel in two grouped queries), ✅ `PhotoEvidence` (ticket photo of a measurement: operation
document + SHA-256, EXIF capture time UTC with offset-known flag, GPS, camera/software, reference location and source
device/port, distance to reference and to the port, time delta to the weighing, `PhotoVerificationStatus`
consistent/partial/review and `PhotoFlag` list; written once, never edits the measurement), ✅ `ImportBatch`
(operation, source document, kind `truck_trips`, `ImportStatus` uploaded → validated → queued → processing →
completed/failed, headers + sample, column mapping, unit/date format/decimal separator, row counts) and
`ImportRow` (row number, SHA-256 fingerprint, `ImportRowStatus` valid/invalid/duplicate/imported/failed,
normalized data, errors, warnings, created leg).

## 4. Port operation (Phase 2)

✅ `SofEventType` (global system vocabulary with `SofCategory`, optional `SofMilestone` reserved to system
types, instant or period; company-defined types without milestones), ✅ `SofEvent` (operation, port
side load/discharge, `occurred_at`/`ended_at` UTC entered and shown in that port's tz, `DataConfidence`,
source document of the same operation, remarks, soft delete with reason), ✅ `SofEventRevision`
(old/new values, reason, user, time), ✅ `PortCallProgress` → `PortCallSnapshot` per side (state, first time of each milestone, waiting before
berth, gross cargo time, union of stoppages clipped to the cargo window, net working time, time in port,
open stoppages, weakest milestone confidence); `StatusSuggestion` proposes the next operation step when
the discharge SOF is ahead.

## 5. Reconciliation & cases (Phase 4)

✅ Vessel figures (4.1): `MeasurementEvent`s without a leg, typed by `VesselFigureKind` — bill_of_lading
(origin/declared/load), load_draft_survey and discharge_draft_survey (draft_survey/draft_survey/side),
ship_figure_load/discharge (ship_figure/declared/side) — with `port_side`, surveyor (counterparty of type
surveyor), source document of the same operation, report reference, wet-basis `moisture_pct` (moisture-governed
cargo only), confidence and notes; corrections supersede with reason. `MoistureNormalizer`: dry = wet ×
(100 − m) / 100, exact.

✅ `BulkWeightReconciliation` (4.2): `BulkWeightInputsLoader` (current figures, non-cancelled legs, operation/leg tolerance
profiles, purchase-then-sales fixed price) → pure `BulkWeightCalculator` → `ReconciliationResult` with `stage`
(provisional/final), `headlineKey`, `comparisons` (`ReconciliationComparison`: reference, observed, variance, %, wet/dry/count
basis, tolerance evaluation, confidence, meta), `notes` and `inputHash`; `LegVarianceReport` drill-down.
✅ `UnitCountReconciliation` (4.3): tally figures (`load_tally`/`discharge_tally` = piece_count/tally/side, whole units,
`damaged_base` damaged units within the tally), BL in pieces, BL weight vs discharge survey (or ship's figure) as secondary
check; `UnitCountCalculator` headline discharge tally − BL, sound outturn, exposure = ((missing − expected loss)⁺ +
damaged) × price per piece. Shared `VesselFigureSelector` and `ContractPriceResolver` (price must be per unit of the
reconciled dimension). `VesselFigureKind::relevantFor(commodity)` offers tallies for counted and surveys for weighed cargo.
✅ `ReconciliationRun` (append-only stored result: strategy, engine version, stage, input hash, fingerprint, headline
figures, verdict, exposure Money, confidence, full result JSON, user; identical inputs reuse the latest run), ✅ `Anomaly` (4.4: operation, `AnomalyRule`, polymorphic subject — transport_leg, measurement_event, photo_evidence,
contract, operation — dedupe key per rule+subject, `AnomalySeverity` low…critical, `AnomalyStatus` open/acknowledged/
dismissed/resolved, locale-neutral context, impact quantity, first/last detected, resolved_at, status reason/user/time;
`AnomalyDetector` rules, `SyncAnomalies`, `TriageAnomaly`, `DetectOperationAnomalies` job), ✅ `CaseFile` (4.5; `Case` is a PHP keyword): operation, `CASE-YYYY-NNNN`, `CaseType` (supplier_short_load, carrier_loss,
cargo_damage, surveyor_error, invoice_overbilling, demurrage, other), `CaseStatus` open → evidence_gathering → submitted →
negotiating → recovered | written_off (reopen → negotiating), counterparty, owner, currency, detected / claimed Money,
recovered = sum of recovery entries, quantity at stake, time bar date, submitted/closed times, documents (HasDocuments);
`CaseEvidence` (anomaly, transport_leg, measurement_event, photo_evidence, reconciliation_run, document of the same
operation); `CaseNote` timeline (note, correspondence in/out with reference, status change, recovery with amount), dated
by company-local calendar day; `CaseDraftFactory` (from anomaly or reconciliation run), `CaseRecoveryKpis` per currency.

✅ `OperationProgressReport` → `OperationProgress` (4.6): discharged port weighbridge net (non-cancelled) vs BL with
confidences, progress %, remaining, last-24 h and average daily rate, contract required rate, estimated completion while
discharging, trips / in transit / delivered / active trucks / average payload, live reconciliation result, active
exceptions by severity, open cases.

## 6. Laytime & demurrage (Phase 5)

✅ Laytime engine (5.1): `LaytimeCalculator` (pure, `laytime@1`) over `LaytimeInputs` (port zone, `LaytimeBasis`, `LaytimeAllowance`
fixed hours or quantity ÷ rate per day, NOR tendered, notice hours, commenced/completed, `LaytimePeriod`s with `LaytimeEffect`
counts/excluded, holidays, demurrage/despatch rates, confidences, overrides) → `LaytimeResult` (stage, commencement, end,
allowed/used/excepted/remaining minutes, expiry, demurrage/despatch minutes and Money, `LaytimeSegment` timeline, notes,
input hash). `SofEventType.laytime_effect` (system defaults: weather, breakdown, shifting, shore holiday, draft surveys
excluded); `Contract.laytime_allowed_hours`.
✅ Laytime calculations (5.2): `LaytimeInputsLoader` (terms from the linked voyage charter / COA / purchase / sales contract
with a laytime basis; first NOR tendered, commenced and completed SOF milestones of the side; SOF periods with type effect;
allowance fixed or BL ÷ discharge rate), `LaytimeOverride` (field nor_tendered_at | notice_hours | commenced_at | completed_at |
allowed_hours | period_effect (SOF event) | extra_period; old → new values, reason, user, revoked with reason; latest wins),
`LaytimeCalculation` (append-only snapshot: contract, stage, input hash, fingerprint, minutes, demurrage/despatch Money,
confidence, inputs incl. overrides, result JSON, user), `LaytimeWorkbench`; laytime on `OperationProgress`.

⏳ `LaytimeCalculation` (contract terms snapshot, SOF snapshot, engine version, allowed / used /
remaining, deductions, manual overrides with reason/user/old/new), ✅ Demurrage/despatch claims (5.3) are `CaseFile`s of type demurrage with `ClaimDirection` receivable/payable, linked
`LaytimeCalculation` and contract, `amount_agreed` + `agreed_on` (claimed → agreed → settled, settled = sum of recoveries or
payments), time bar = completion (port local date) + contract claim time-bar days, `ClaimDocumentChecklist` (laytime
calculation, SOF, NOR, charter party for charters, invoice for receivables). Superseded plan: ⏳ `DemurrageClaim`
(`claimed`, `agreed`, `settled` Money; `completed_at`, `time_bar_days` from contract,
`time_bar_at` = completion + days, required-documents checklist, status, alerts),
✅ Deadfreight (5.5): detected by the 4.4 rule (BL below contract quantity × (1 − tolerance %)); a case drafted from it is
valued at that contract's fixed price — freight rate for a charter party (`deadfreight`, payable), purchase price against the
supplier (`supplier_short_load`, receivable), sales price towards the buyer (other, payable).

✅ Time-bar alerts (5.4): anomaly rules claim_time_bar_approaching (receivable, not submitted, ≤30 days: ≤7 critical, ≤14 high,
else medium), claim_time_bar_missed (critical), claim_time_bar_unknown (receivable demurrage without date),
claim_after_time_bar (payable received late); `SendClaimTimeBarAlerts` + `ClaimTimeBarAlert` (one per case, threshold 30/14/7/3/1/0
or −1 missed, time bar date); `ClaimTimeBarNotification` (mail + tenant-tagged database notification); notifications inbox.

## 7. Financial (Phase 6)

✅ `Cost` (6.2: operation, `CostCategory` (credits: despatch, claim recovery), `CostStatus` estimated/confirmed/settled,
`CostSource` manual/laytime/claim/carrier_rate/invoice with polymorphic source, counterparty, contract, document, amount in its
own currency, optional quantity and unit rate, incurred_on; one derived line per source+category) and ✅ `CarrierRate`
(carrier, mode, optional commodity/route/destination, per tonne or per trip, minimum charge, validity) with
`CarrierRateResolver` (most specific valid tariff), `SyncDerivedCosts` (laytime → demurrage/despatch unless a claim covers it,
claims → payable costs and recovered credits, tariffs → expected inland transport per carrier; stale derived lines removed) and
`OperationCostSummary` (per category, per currency, converted with the rate of each line's day, unconverted lines listed), ✅ `Invoice` (6.3: operation, contract, counterparty, `InvoiceDirection` receivable/payable, `InvoiceStage`
provisional/final, `InvoiceStatus` draft → issued → paid (receivable) / draft → received → approved | rejected → paid
(payable), own number `INV-YYYY-NNNN` for receivables or the counterparty's number, dates, currency, subtotal/tax/total from
its lines, document, status reason) and `InvoiceLine` (cost category, description, quantity, unit, unit price, amount, `basis`
of a generated figure); `InvoiceQuantityResolver` (provisional = BL, final = discharge draft survey → tally → weighbridge
total), `GenerateSalesInvoice` (fixed price only; formula contracts get no cargo line and the settlement is added as a
priced line), `InvoiceTotals`, ✅ `InvoiceReconciliation` (6.4: per cost category, expected from the carrier tariff / agreed claim or
laytime calculation / fixed contract freight, tolerance band `finance.invoice_tolerance_pct`, a foreign-currency expectation
dropped rather than converted; `InvoiceComparison` VO carries billed, expected, variance, variance % and basis) feeding the
`invoice_overbilling` anomaly rule (severity by variance), the approval guard in `TransitionInvoice` (a reason is required to
approve an overbilled invoice), `SyncDerivedCosts` (approved/paid payable invoice lines become costs and suppress that
carrier's tariff expectation) and `CaseDraftFactory::fromInvoice` (receivable `invoice_overbilling` case claiming the variance),
✅ `CurrencyRate` (6.1: stored exchange rate, `exchange_rates` table; platform rates shared with every company, company rates
override them for the same date and source; pair, rate DECIMAL(20,10), date, source, notes, audited; re-entering a pair/date/source
replaces it). `ExchangeRateRepository` (exact date → newest within `finance.rate_fallback_days`, inverse derived, company before
platform, optional source filter) and `MoneyConverter` (throws `MissingExchangeRate` rather than guessing), ✅ `OperationPnl` (6.5: revenue from issued/paid
receivable invoices net of tax, costs and credits from the operation's cost lines — `SyncDerivedCosts` now also derives
`CostCategory::Cargo` from the purchase contract's fixed price on the invoiceable quantity, confirmed only on a real
outturn, and steps aside for an approved cargo invoice; `PnlLine` holds each line converted twice, with the stored rate
of its own date and of the report date, `PnlSection` revenue/cost/credit carries the sign, `OperationPnlResult` sums
revenue/cost/credit, the result, the FX gain/loss between the two valuations, the result at closing rates, margin %,
per-currency exposure and the lines with no rate at all).

## 7b. Reporting (Phase 7)

✅ `PortfolioReport` → `PortfolioSummary` (7.5: operations open by status and how many are under way, cargo in progress
and port weighings of the last seven days, open exceptions by severity, open claims with what is claimed either way and
what has been recovered, the nearest time bars, operations on demurrage with the exposure, received invoices awaiting a
decision and how many are above what the records support, and the result of operations finished in the last 90 days with
their margins). Every figure is read through the service that owns it — `OperationProgressReport` for the active
operations (capped at 25, so a large portfolio degrades into a stated sample rather than a slow page), `OperationPnl` for
the finished ones, `InvoiceReconciliation` for overbilling — so the roll-up cannot disagree with the screen it
summarises. Amounts in another currency are converted with the stored rate of the record's own date; what cannot be
converted is counted and reported as a gap, never as zero. Seeing it needs `dashboard.executive` (a Gate, not a role).

## 7c. Integrations (Phase 8)

✅ `ExchangeRateFeed` (8.1: interface with `NullExchangeRateFeed` — the default, rates then entered by hand — and
`TcmbExchangeRateFeed`, which reads the central bank's daily bulletin, divides each quote by the `Unit` it is
published for (JPY is per 100) and takes the selling rate, saying so in the source). ✅ `SyncExchangeRates` writes
them as **platform** rates under `TenantContext::runAsSystem()`, keyed by pair, date and source so a corrected
bulletin replaces the figure instead of adding a second opinion, and a company's own rate of the same day and
source still wins (ADR-047). A day the source did not publish is `IntegrationOutcome::Empty`, not a failure.
✅ `IntegrationLog` → ✅ `IntegrationCall` (integration, provider, operation, outcome, subject, items, latency,
error key and detail; `company_id` null for platform work) records every call, successful or not.
`cargoflow:sync-exchange-rates` runs daily for the last two days; the manual fetch needs `integrations.manage`,
which is deliberately outside the administrator role because it reaches beyond one company.

✅ `SanctionsList` (8.2: interface with `NullSanctionsList` — the default, which screens nothing and says so —
and `FileSanctionsList`, screening against a CSV the operator supplies (`name,list,identifier,programme`) with the
file's digest as the list version). ✅ `NameMatcher` normalises case, punctuation and diacritics, drops legal forms
(`ltd`, `a.ş.`, `gmbh`…) and matches on an exact name or one name fully contained in the other — nothing fuzzy, so
a result can be explained to the person who has to act on it. ✅ `ScreenForSanctions` records every screening as
✅ `SanctionsScreening` (subject morph, screened name, provider, list version, `ScreeningOutcome`
clear/hit/cleared, the matches with their reason, and — when a person clears a hit — their reason, name and the
time), **including clean results**, because "we checked on this date against this version" is the answer a
compliance question needs. A hit blocks nothing: `AnomalyRule::SanctionsHit` raises a critical exception on every
operation that party is on (vessel, supplier, buyer, carriers) until someone clears it.
`cargoflow:screen-sanctions` re-screens weekly, because a clean result from last week is not a clean result today.
Screening and clearing both need `integrations.manage`.

✅ `VesselPositionProvider` (8.3: interface with `NullVesselPositionProvider` — the default, which tracks nothing
and says so — and `HttpVesselPositionProvider`, which reads any vendor answering a URL with JSON: the URL template
(`{imo}`, `{mmsi}`), the auth header and the field map are configuration, so adding a vendor is not a code change).
✅ `RefreshVesselPosition` stores each sighting as ✅ `VesselPositionReport` (coordinates, speed, course, reported
destination and ETA, navigational status, the provider's own `reported_at` and our `fetched_at`), keyed by vessel,
provider and `reported_at` so polling twice is not two sightings while a later sighting is kept as history.
`ageMinutes()` and `isStale()` (`integrations.position_stale_minutes`, 6 h) travel with the position everywhere it
is shown. Positions are **not** in any AI fact pack and feed no laytime, quantity or money figure.
`cargoflow:refresh-positions` runs hourly for vessels on operations that are under way; fetching needs
`integrations.manage`.

✅ `InboundAddress` (8.4: `slug.<32-char token>@<inbound domain>`, matched on the token alone — the readable half
is a convenience and is never trusted — rotatable per company). ✅ `ReceiveInboundMail` turns a provider's parsed
e-mail into ✅ `InboundMessage` + ✅ `InboundAttachment`: files are sniffed and size-checked like any upload and held
on a separate `inbound` disk, **outside the document store**, until they are filed. A message naming exactly one of
this company's operations files itself through `StoreDocument` (uploader null, a note saying which address it came
from); a message naming none or several keeps what it named in `matched_reference` and waits in the queue, where a
person picks the operation and document type or discards it with a note. A provider retrying the same
`provider_message_id` is not a second e-mail, and a file the document store refuses is marked with the reason
rather than silently dropped. `InboundMessagePolicy` follows document rights (`documents.view` to see the queue,
`documents.upload` to file), and the webhook itself is authenticated only by `integrations.inbound_secret`.

✅ `PrepareErpExport` (8.5: settled records only — invoices issued, approved or paid; cost lines confirmed or
settled — serialised deterministically (ordered, money as the decimal strings they are stored as, dates ISO) into a
batch on the `exports` disk with its SHA-256 digest and an HMAC signature over exactly those bytes) →
✅ `ErpExport` + ✅ `ErpExportItem`, whose unique `(company, subject_type, subject_id)` is what makes a record leave
**once**: two people preparing at the same time cannot send the same invoice twice, and a period with nothing left
raises `NothingToExport` rather than sending an empty batch. ✅ `DeliverErpExport` posts the stored bytes with
`X-Cargoflow-Export`, `X-Cargoflow-Signature` and `X-Cargoflow-Checksum`; re-sending sends the same bytes and
exports nothing again, and a failure is recorded on the batch with its reason. Seeing batches needs `finance.view`;
preparing and sending need `integrations.manage`.

✅ `VesselRecordReport` → `VesselRecord` (8.7: one vessel's last 25 voyages with the bill of lading figure, what
was discharged, the average per day, open exceptions, and — when the reader may see money — demurrage, despatch,
open claims with what is claimed, and the result of the voyages that have figures). Read through
`OperationProgressReport`, the saved `LaytimeCalculation` and `OperationPnl`, so the vessel page cannot tell a
different story from the operation behind it; `cleanShare()` is the share of her voyages with no open exception.
The sailing record needs `operations.view`, the money `finance.view` as well — and what a reader may not see is
**not gathered**, not hidden in the template.

## 8. Intelligence (Phase 7)

✅ `AiProvider` (7.1: interface with `NullAiProvider` — the default whenever the switch is off or no key is set —
`ClaudeProvider` (Anthropic messages API, key/model/base URL/timeout/retries from config) and `FakeAiProvider` for
tests and local work; `AiPrompt` carries purpose, prompt version, system/user text, token ceiling and an optional
subject, `AiCompletion` the text plus the provider's own token counts) behind ✅ `AiGateway`, the only door to a
provider: it refuses when AI is off, unconfigured or past `ai.monthly_budget_usd`, times the call, prices it from
`ai.prices` per million tokens and records ✅ `AiInteraction` (company, user, purpose, status succeeded/failed/refused,
provider, model, prompt version, locale, morph subject, tokens, `cost_usd` DECIMAL(20,6) — metering, not a ledger
amount — latency, error key and detail; no prompt or answer text is stored). Authorisation stays with the caller;
`AiInteractionPolicy` lets anyone with `ai.use` read the log and only `company_settings.manage` spend on a test.

✅ `Fact` / `FactPack` (7.2: a citable id `F1…Fn`, a domain key, label, formatted value or an explicit gap, the
record's `DataConfidence` and a note; the pack fingerprints its facts, renders them for a prompt and can say which
ids an answer cited) built by ✅ `OperationFactPack` from the services the screens already use
(`OperationProgressReport`, the reconciliation result and its headline, the laytime result, open anomalies and their
worst, open claims and the nearest time bar, `OperationPnl`) and read by ✅ `ExplainOperation` (prompt `explain@1`:
use only these facts, never recalculate, cite every claim, treat a missing figure as missing and never as zero;
an answer citing nothing is refused) into ✅ `AiInterpretation` (operation, purpose, fact fingerprint, locale,
prompt version, the facts as given, the answer, the cited ids, the interaction it came from — unique per
company+operation+purpose+fingerprint+locale, so the same figures reuse the answer and changed figures make it
stale by construction). `OperationPolicy::explain` needs `ai.use` on top of seeing the operation.

✅ `AiProposal` / `AiProposalField` (7.3: a proposal about a morph subject, read from a `Document`, with the
prompt version and the interaction that produced it, `ProposalStatus` pending → applied | discarded; each field
carries its `path`, the normalised `proposed_value`, the verbatim `quote` it was read from, the `current_value` at
the time, and — once a person decides — `accepted_value` (which may be an edit), a rejection reason, who decided
and when) written by ✅ `ExtractContractTerms` (prompt `contract-terms@1`: JSON only, a quote per field, no
inference, no unit or currency conversion; the document goes to the provider as an `AiAttachment` — PDF, image or
plain text — after its SHA-256 is verified) against ✅ `ContractTermSchema`, the closed list of 21 proposable terms
with the type each must be (date, int, decimal, currency, unit, enum) and the reader/writer for each. Decisions run
through ✅ `DecideProposalField` (accept, accept-with-edit, reject with a reason; audited per field) and
✅ `ApplyContractProposal`, which refuses while any field is undecided and otherwise writes the accepted values
through `SaveContract` — the same validation and audit trail as a hand-typed change — recording confidence
`ai_extracted` and the document on the audit entry. `ContractPolicy::propose` needs `ai.use` + `contracts.manage`;
`AiProposalPolicy::confirm` needs `ai.confirm` + `contracts.manage`, a separate authority from using AI at all.

✅ `CaseFactPack` + ✅ `DraftClaimLetter` (7.6: prompt `claim-letter@1` returns `{subject, body}` written only from
the claim's own facts — no clause references, no market practice, gaps left out rather than written around — and the
draft is kept only if every money or quantity figure in it appears in those facts (`unsupportedFigures()` reads
separators both ways, so an ambiguous figure is accepted and an invented one is named). A draft is an
`AiInterpretation` with purpose `claim_letter` against the case (`ai_interpretations.case_file_id`), never
correspondence: the record is created when a person saves **their own edited text** through `AddCaseNote` as an
outgoing note. `CaseFilePolicy::draftLetter` needs `ai.use` on top of managing the case; saving correspondence never
needed AI at all.

✅ `PortfolioFactPack` + ✅ `ExplainPortfolio` (7.5: prompt `executive@1`, the same discipline as
`ExplainOperation` — only the given facts, no new arithmetic, every claim cited, gaps stated — leading with what is
time-critical; the stored interpretation has no `operation_id`, so `ai_interpretations.operation_id` became nullable).

✅ `ExtractSofEvents` (7.4: prompt `sof-events@1`, one `AiProposalField` per proposed entry at path `event.N`, the
value canonically encoded as `code|load\|discharge|start|end` in the **port's own local time as the document writes
it** — the model never does timezone arithmetic) against ✅ `SofEventSchema` (the company's own active event types,
real port sides, parsable times, a period needs both ends and a moment may have none; also the prompt's list of
usable codes) with ✅ `ProposedSofEvent` (encode/decode plus `startsAtUtc`/`endsAtUtc` for a zone). ✅ `ApplySofProposal`
converts each confirmed entry to UTC with the port's zone, skips entries already on the timeline (same type, side and
instant) and writes the rest through `RecordSofEvent` with `DataConfidence::AiExtracted` and the source document, so
the SOF rules and laytime recalculation behave exactly as for a typed event. `SofRules::allowedConfidence()` now
admits `ai_extracted` while `manualConfidence()` (the form and the request rules) does not — that confidence is
earned by confirming a proposal, never chosen from a dropdown. `OperationPolicy::proposeSof` needs `ai.use` +
`sof.manage`; `AiProposalPolicy::confirmSof` needs `ai.confirm` + `sof.manage`, and `operations_manager` gained
`ai.confirm` because the SOF timeline is theirs to keep.

## 9. The spec's bulk example on the general model

MV Aurora, Italy → Iskenderun, 18,500 MT coal, delivered by truck:

| Spec wording | General model |
|---|---|
| "coal cargo" | `Cargo{type: bulk_dry, primary_measure: weight, moisture_governed: true}` |
| BL quantity 18,500 MT | `MeasurementEvent{point: origin, method: draft_survey, 18,500,000 kg, confidence: confirmed, doc: BL}` |
| Discharge-port draft survey | `MeasurementEvent{point: draft_survey, method: draft_survey, confidence: surveyor}` |
| Truck loaded at port scale | `TransportLeg{mode: truck, asset: plate}` + `MeasurementEvent{point: weighbridge_port, method: weighbridge}` |
| Destination weight | `MeasurementEvent{point: weighbridge_dest, method: weighbridge}` on the same leg |
| "port vs destination variance" | `BulkWeightReconciliation` → `ReconciliationResult` per leg and per operation |
| "short-delivery exposure" | `financial_exposure` (variance beyond tolerance × contract unit price) |
| Out-of-tolerance truck | `Anomaly` → optional `Case{type: carrier_loss}` with recovered amount |
