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

## What is in the data

**MV Aurora — OP-2026-0001, discharging.** 18,500 t of steam coal from Taranto, about half ashore, 300 truck
trips. On demurrage with roughly $29.8k running, a handful of open exceptions, a quantity variance inside
tolerance, a claim against a carrier with its time bar nine days out, and a haulage invoice billing 6.4 % above
the carrier's own tariff.

**MV Levant Star — OP-2026-0002, nominated**, and a planned wheat cargo — the pipeline.

**A split cargo off two ships — 23,000 t of steam coal, discharging.** One sale, two vessels: the MV Toros
with 14,000 t on her bill of lading and the MV Kilikya with 9,000 t. Fourteen trucks, each recorded against the
ship it was loaded from, so the operation screen shows ship → truck → destination for each vessel and where the
shortfall sits — noticeable on the Toros, almost nothing on the Kilikya. Try adding a trip here: the form will
not let you record one without saying which ship it came off.

**MV Ege Trader — OP-2026-0004, completed.** A finished voyage with a demurrage claim of $3,500 against the
owners, for the claims and time-bar story.

## The identifiers are real in shape, not in fact

The ships and companies are invented; their identifiers are not sloppy. Every IMO number carries a correct
check digit (`9074729`, `9321483`, `9302152`), every MMSI opens with the flag's own country code (Malta 249,
Panama 371, Türkiye 271), call signs match each flag's series, Turkish tax numbers are ten digits and MERSİS
numbers sixteen, and every counterparty has a legal name, address, telephone and a named contact.

They stay invented on purpose: this demo hangs a demurrage claim, a sanctions match and an overbilled invoice on
these names, and none of that belongs on a real ship or a real owner.

**Three blanks are deliberate**, because they are what puts an operation on the attention list: the wheat spot
cargo has no vessel, no ETA and no port agent — nobody has fixed it yet. Everything else is filled.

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
   bill of lading, her own trucks and her own two differences, and both ships' last known positions on one map.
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
    vessel's position with its age.
13. **Audit log** (`auditor@`) — every state change, hash-chained. `php artisan cargoflow:audit-verify` proves
    it has not been edited.
14. **Any list, on paper or in Excel** — the operations list and a trip list both export as CSV with their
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
