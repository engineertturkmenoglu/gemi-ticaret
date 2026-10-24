# Demo guide

Everything below exists after `php artisan migrate:fresh --seed`. Nothing is configured against a third party:
no AI key, no rate feed, no sanctions list, no AIS provider, no mail domain, no ERP endpoint. That is deliberate
— it is the state a customer starts in, and the screens are supposed to be worth opening anyway.

## Accounts

One company, **Atlas Commodities**, a dry bulk trader moving Italian steam coal into Iskenderun. Every account
uses the password **`password`**.

| Role | E-mail | What they are for in a demo |
|---|---|---|
| Owner | `owner@atlas-commodities.test` | Everything, including integrations and sanctions clearing |
| Administrator | `admin@atlas-commodities.test` | Everything except integrations — useful to show a right being withheld |
| Operations manager | `operations@atlas-commodities.test` | Trips, SOF, exceptions, the operation screens |
| Commercial manager | `commercial@atlas-commodities.test` | Contracts, claims, laytime, AI proposals |
| Finance manager | `finance@atlas-commodities.test` | Costs, invoices, the P&L, exchange rates |
| Executive | `executive@atlas-commodities.test` | The executive view and its reading, read-only elsewhere |
| Logistics coordinator | `logistics@atlas-commodities.test` | Carriers, vehicles, trip imports |
| Port operator | `port@atlas-commodities.test` | Statement of facts at the berth |
| Field operator | `field@atlas-commodities.test` | The phone capture screen, offline |
| Auditor | `auditor@atlas-commodities.test` | Read-only plus the audit log |

`merve.tan@atlas-commodities.test` has a pending invitation into the company's own "Chartering desk" role (Settings →
Members); it has no account until somebody accepts it.

## What is in the data

Fourteen operations: those under way, the ones coming up, and a year of finished voyages behind them. The finished ones were
recorded on the days they happened, so their status changes, invoices and audit entries carry those dates and the
home page's twelve months, the vessel records and "detected → recovered" all have a history to show.

**MV Aurora — OP-2026-0001, discharging.** 18,500 t of steam coal from Taranto, about half ashore, 300 truck trips.
On demurrage with roughly $28k running (one hour of shifting taken out under charter party clause 6 — the override
and its reason are on the laytime page), a handful of open exceptions, a quantity variance inside tolerance, a claim
against a carrier with its time bar nine days out, and a haulage invoice billing 6.4 % above the carrier's own
tariff. One SOF line was corrected once the agent's signed copy arrived (the revision keeps the old value), and a
late spreadsheet from Hatay Nakliyat waits on its preview screen with two rows it refuses. Bought FOB stowed and
trimmed (the supplier loads), chartered FIOS (the discharge is ours) and sold CFR with inland delivery to the
stockyard agreed with the buyer — so the trucks are ours, which is what the cost-responsibility panel says.

**MV Levant Star — OP-2026-0002, discharging since this morning.** 30,250 t of steam coal, berthed about 14 hours
ago. Load-port SOF, the bill of lading and the surveyor's figure 41 t above it, about 50 trips — the last four hours
arrived as a carrier spreadsheet with two refused rows — a two-hour stop when the steel works' stockyard was full (a
company-defined SOF event type), an unregistered plate and one short truck. Still inside laytime, but the trucks are
moving well under the 7,000 t a day the charter party expects. An AI reading of the agent's running SOF proposes
five lines for the port operator to confirm (one of them is already on the timeline). Same CFR-plus-inland-delivery
sale as the Aurora, but bought plain FOB under a FIOS charter: the trimmers at Taranto were on our account, and that
cost is booked.

(Its supplier's provisional invoice is approved, so the result page shows the cargo cost against the provisional sale.)

**Wheat spot cargo — OP-2026-0003, planned.** 8,500 t Novorossiysk → Mersin, bought FOB from Pontus Agri Trading and
sold CIF free out to Çukurova Flour Mills (the sale is still a draft): we insure the cargo to Mersin, the mill
discharges and collects. The broker's freight indication is on file and the costs — freight, insurance, surveys —
are estimates. No vessel, no ETA and no port agent: nobody has fixed a ship yet, and that is what keeps it on the
attention list.

**A split cargo off two ships — OP-2026-0004, completed yesterday.** One sale of 15,000 t, two vessels: the MV
Toros with 9,000 t on her bill of lading and the MV Kilikya with 6,000 t, each with her own load and discharge draft
surveys and her own trucks (the Kilikya's arrived as a spreadsheet tagged with her parcel). The operation screen
shows ship → truck → destination for each vessel and where the shortfall sits — noticeable on the Toros, almost
nothing on the Kilikya. The Toros's worst truck lost 820 kg on the road; the owner has opened a claim against its
carrier. Invoiced on the outturn surveys, with ≈ $11k of demurrage due from the buyer under the sales contract. Try
adding a trip to an operation like this: the form will not let you record one without saying which ship it came off.

**MV Ege Trader — OP-2026-0005, completed about 80 days ago.** 12,000 t; her 384 trips came in as the carrier's
spreadsheet after completion. Reconciled, invoiced on the outturn survey and paid on both sides — and a demurrage
claim of $3,500 against the buyer still being prepared, ten days from its time bar with the NOR and our invoice
missing from its document checklist.

**The live board (`/live`, "Canlı durum")** has a fleet to show: besides the Aurora and the Levant Star alongside
Iskenderun, five more ships are on operations of their own (DemoLiveFleetSeeder — additive, it can be run on an
existing demo database with `php artisan db:seed --class=DemoLiveFleetSeeder` and skips what is already there):

| Reference | Vessel | Status | Where she is |
|---|---|---|---|
| OP-2026-0009 | MV Aegean Pioneer (Malta), 28,000 t steam coal Taranto → Iskenderun | nominated | laden south-west of Gavdos, 12.3 kn, ETA about two days |
| OP-2026-0010 | MV Amanos (Türkiye), 21,500 t iron ore fines Constanța → Iskenderun | arrived | at anchor in Iskenderun roads; NOR tendered, laytime just started |
| OP-2026-0011 | MV Ionian Grace (Greece), 30,000 t steam coal Taranto → Iskenderun | nominated | alongside at Taranto, loading since this morning |
| OP-2026-0012 | MV Pontic Dawn (Liberia), 24,000 t wheat Constanța → Mersin | discharging | alongside at Mersin, the first trucks on the road to the mill at Tarsus |
| OP-2026-0013 | MV Bosphorus Light (Marshall Islands), 25,000 t wheat Novorossiysk → Mersin | planned | in ballast just north of the Bosporus, heading for Novorossiysk |

Each has its purchase and sale (and a voyage charter where Atlas fixed the ship — FIOS for the Aegean Pioneer and the
Amanos, liner terms for the Ionian Grace and the Bosphorus Light), its signed copies, an AIS sighting from a few
minutes to two hours old, and — where she has loaded — her bill of lading, load port survey, freight and insurance.

**Buyer's logistics: MV Euxine Venture — OP-2026-0014, discharging.** 33,000 t of Russian steam coal bought FOB
Novorossiysk from Azov Black Sea Commodities, carried on a Supramax chartered from Aurora Maritime (CP-EUXINE-2026-10)
and sold CFR Iskenderun to Hatay Enerji, a power plant that trucks the coal away with its own haulier. The sale leaves
inland logistics to the Incoterm, so the operation counts as the buyer's logistics and has no trips at all (the charter
is FIOS, so the stevedores at both ends are ours and estimated; the buyer insures from the rail): its
progress comes from the port's discharge reports — the agent's every six hours, a surveyor's tally with its PDF, and a
stevedore figure that counted hold 3 twice and was withdrawn with that reason. About 62 % ashore after two days, around
10 kt a day, finishing in a little over a day, still inside laytime.

**The year before** — finished, reconciled, invoiced and paid:

| Reference | Voyage | Finished | Result | What to look at |
|---|---|---|---|---|
| OP-2025-0001 | MV Kilikya, 6,000 t steam coal | ~300 days ago | ≈ +36.3k USD (4.5 %) | despatch owed to the buyer under the sale |
| OP-2026-0006 | MV Ege Trader, 5,500 t iron ore fines from Constanța | ~215 days ago | ≈ +22.1k USD (3.3 %) | a second commodity on the same berth |
| OP-2026-0007 | MV Toros, 6,500 t steam coal | ~150 days ago | ≈ −7.3k USD (−0.9 %) | sold forward before the market rose; $11,250 demurrage claimed, settled at 85 % and paid — still a small loss |
| OP-2026-0008 | MV Ege Trader, 5,000 t steam coal | ~33 days ago | ≈ +20.6k USD (3.0 %) | a $1,750 demurrage claim still being argued |

The other finished voyages: the MV Ege Trader's Q2 cargo (OP-2026-0005) made ≈ +63.8k USD (3.9 %) and the split cargo
(OP-2026-0004) ≈ +84.5k USD (4.1 %), including ≈ 11.3k USD of demurrage the buyer owes under the sale. The finished cargoes are sold delivered at the steel works (DAP): Atlas ships,
discharges, insures and trucks them, so the price carries freight, port costs, insurance and about 12 USD/t of
haulage on top of the purchase price.

**Around them:** a year of central bank rates (USD/TRY from about 34 to 41) so every lira cost converts at its own
date and the P&L's FX line has something to say; last year's and this year's carrier tariffs; tolerance profiles for
every commodity family; a custom role ("Chartering desk") and a colleague invited into it who has not accepted yet;
two company-defined SOF event types; time-bar notifications for the owner and the commercial manager; sanctions
screenings of every counterparty and vessel (one match cleared with a reason); AI readings of three operations and of
the portfolio; and 64 genuine PDFs — bills of lading, charter parties, survey reports, statements of facts, claim
letters — that open, download and verify their hash.

## The identifiers are real in shape, not in fact

The ships and companies are invented; their identifiers are not sloppy. Every IMO number carries a correct
check digit (`9074729`, `9321483`, `9302152`), every MMSI opens with the flag's own country code (Malta 249,
Panama 371, Türkiye 271), call signs match each flag's series, Turkish tax numbers are ten digits and MERSİS
numbers sixteen, and every counterparty has a legal name, address, telephone and a named contact.

They stay invented on purpose: this demo hangs a demurrage claim, a sanctions match and an overbilled invoice on
these names, and none of that belongs on a real ship or a real owner.

**Three blanks are deliberate**, because they are what puts an operation on the attention list: the wheat spot
cargo has no vessel, no ETA and no port agent — nobody has fixed it yet. Everything else is filled. Two notices are
deliberate too: the sanctions and vessel-position panels say no list or provider is configured, because none is —
the screenings and positions you see are records of earlier runs.

## A walkthrough that works

1. **The home page** (`owner@`) — how many operations finished this month, how that compares with the same
   days of the month before, what is under way, how much cargo reached the site over how many trips, and
   twelve months of it drawn underneath. Switch the window to the year. Everything money-related is absent
   for a reader without finance rights — sign in as `operations@` and look again.
2. **Search** — type a plate (`31 AL 114`), an operation reference or a ship's name in the box at the top of
   any screen (or press `/`). It finds only what that person may already open.
3. **Executive view** (`executive@`) — the portfolio in one screen: what is under way, open exceptions,
   demurrage running against us, claim deadlines, the invoice above our records, and a reading that cites the
   figures below it. Scroll to the fact list: the ids the reading cites are highlighted.
4. **Operation → MV Aurora** (`operations@`) — the lifecycle strip says which step it is on and what is ahead;
   the bar underneath carries every part of the operation with what is waiting in each. Live progress from
   weighbridge evidence, the exception list, the trip history. Open **Explain this operation** to see the same
   discipline at operation level.
5. **Vessels and the tonnage chain** — open the split cargo operation: two ships on one sale, each with her own
   bill of lading, draft surveys, trucks and two differences, and both ships' last known positions on one map. Then
   open a vessel — the MV Ege Trader has three voyages on her record.
   The rows always add up to the operation's totals, and the operation's own BL figure is the two ships' papers
   added up rather than one of them.
6. **Exceptions** — a photo reused on two weighings, a truck over capacity, an edited photo, a stuck trip. Open
   one and turn it into a claim: the draft arrives with the amount, counterparty and evidence already filled in.
7. **Laytime** (`commercial@`) — the SOF timeline, the periods that count and the ones excepted, "once on
   demurrage always on demurrage", and the money that falls out of it. Change an override and watch the
   calculation and its audit trail follow.
8. **Invoices** (`finance@`) — open `AL-2026-1184`: expected versus billed per category, the tariff it was
   measured against, and the refusal to approve it without a written reason.
9. **Result (P&L)** — revenue, costs, the explicit FX gain/loss line, and the lines that have no stored rate
   listed rather than silently dropped.
10. **Contracts → charter party** (`commercial@`) — a proposal from the charter party waiting for confirmation:
    five terms, each with the sentence it was read from, each accepted, edited or rejected on its own.
11. **Settings** (`owner@`) — one door for everything that is configured rather than operated: the company, its
    members and roles, exchange rates, the SOF event types, the connections (documents by e-mail, accounting
    export, AI) and the audit log.
12. **Integrations** — `Documents by e-mail` (one filed, one waiting), `Accounting export` (one delivered batch
    and one prepared), a counterparty's sanctions panel with a match somebody cleared and their reason, and a
    vessel's position with its age (the MV Ege Trader's is a month old, and says so).
13. **Imports** (`logistics@`) — the MV Aurora's waiting spreadsheet: the mapping the system guessed from Turkish
    headers, the preview, and the two rows it refuses with their reasons; the Levant Star's committed one with its
    error report.
14. **Audit log** (`auditor@`) — every state change, hash-chained. `php artisan cargoflow:audit-verify` proves
    it has not been edited.
15. **Any list, on paper or in Excel** — the operations list and a trip list both export as CSV with their
    filters applied, and every screen prints without its navigation.

## Turning the switches on

Each of these is configuration, never code, and each is off by default:

```sh
AI_ENABLED=true  ANTHROPIC_API_KEY=…        # readings, extraction, claim letters
EXCHANGE_RATE_FEED=tcmb                     # daily central-bank rates
SANCTIONS_LIST_PATH=/srv/lists/sdn.csv      # screening (name,list,identifier,programme)
AIS_POSITION_URL=…                          # vessel positions
INBOUND_MAIL_DOMAIN=…  INBOUND_MAIL_SECRET=…# documents by e-mail
ERP_EXPORT_SECRET=…    ERP_EXPORT_ENDPOINT=…# accounting batches
```

## Things worth saying out loud

- **Money is DECIMAL everywhere**, quantities are stored in base units, and a schema test fails the build if a
  binary floating-point column ever appears.
- **Every time is stored in UTC** and converted for display; the statement of facts is written in the port's
  own local time, and the conversion happens when a person confirms it.
- **Nothing is cross-tenant by accident**: queries without a tenant fail closed, and the tests try to break in.
- **AI proposes, people confirm.** Every reading cites the deterministic facts it was given, an answer that
  cites nothing is refused, and a claim letter containing a figure the records do not support is not kept.
- **No integration is load-bearing.** Switch them all off — which is how the demo runs — and the product still
  does its job.
