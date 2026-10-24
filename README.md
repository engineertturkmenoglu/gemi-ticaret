# CargoFlow Intelligence

Multi-tenant SaaS that reconciles bulk & general cargo operations end-to-end
(vessel → port → transport → destination → invoice → P&L → AI interpretation).

## Quick start

```sh
cp .env.example .env            # set DOCKER_UID/GID, AUDIT_HMAC_KEY
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
npm install && npm run build
open http://localhost:8181      # mail: http://localhost:8025
```

Demo logins after seeding (password `password`): `owner@`, `admin@`, `operations@`, `commercial@`,
`port@`, `logistics@`, `field@`, `finance@`, `executive@`, `auditor@` — all `…atlas-commodities.test`.

## Deploy checklist

```sh
php artisan migrate --force
php artisan cargoflow:sync-permissions   # permission catalog + system roles (every deploy)
php artisan db:seed --class=ReferencePortsSeeder --force        # global reference ports (idempotent)
php artisan db:seed --class=ReferenceCommoditiesSeeder --force  # global commodity templates (idempotent)
php artisan db:seed --class=ReferenceSofEventTypesSeeder --force # system SOF event types (idempotent)
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Run a queue worker (`php artisan queue:work redis --queue=ai,default`) and `php artisan queue:restart` after
each deploy — trip imports, anomaly detection and AI work run as queued jobs, AI on its own queue so a slow
provider never delays operations work. The scheduler (`php artisan schedule:work` or cron
`schedule:run`) runs `cargoflow:detect-anomalies` hourly for time-based exceptions, `cargoflow:time-bar-alerts` daily (claim deadline
notifications by mail and in-app), `cargoflow:sync-exchange-rates` daily (when a rate feed is configured),
`cargoflow:screen-sanctions` weekly (when a list is configured), `cargoflow:refresh-positions` hourly (when an
AIS provider is configured), `cargoflow:weekly-summary` hourly (each company's executive readers get last week's
summary at 07:00 on Monday in the company's time zone, once per week; `--now` sends immediately) and the daily audit
check. Mail must be configured for alerts and summaries to leave the system.

Integrations are off until configured: `EXCHANGE_RATE_FEED=tcmb` pulls the Turkish central bank's daily bulletin
into the platform exchange rates (scheduled daily at 06:20, or `php artisan cargoflow:sync-exchange-rates`), and a
company's own rate for the same day and source still wins. `Settings → Exchange rates` shows the feed's state and
its last runs.

`SANCTIONS_LIST_PATH` points at a CSV export (OFAC SDN, the EU consolidated list, an own watch list) with
`name,list,identifier,programme` columns; counterparties and vessels are then screened on demand and weekly
(`cargoflow:screen-sanctions`). A match blocks nothing: it is recorded with the list's digest as its version and
raised as an exception on the operations that party is on, for a person to clear with a reason.

`AIS_POSITION_URL` points at any vendor that answers a URL with JSON (MarineTraffic's paid API among them) (`{imo}` and `{mmsi}` are substituted,
`AIS_AUTH_HEADER` and the `AIS_FIELD_*` mappings do the rest); positions are then fetched when an IMO or MMSI is
first recorded, hourly for vessels on operations under way (`cargoflow:refresh-positions`), and shown on a map
with their age and recent track (map tiles from OpenStreetMap). They locate a ship and feed no
laytime, quantity or money figure.

`INBOUND_MAIL_DOMAIN` and `INBOUND_MAIL_SECRET` switch on documents by e-mail: each company gets an address
(`slug.<token>@domain`), a mail provider posts parsed messages to `POST /webhooks/inbound-mail` with the secret in
`X-Cargoflow-Secret`, and attachments are filed against the operation the message names — everything else waits in
`Documents by e-mail` for a person. With no secret set the webhook refuses everything.

`ERP_EXPORT_SECRET` signs accounting batches (`Accounting export`); `ERP_EXPORT_ENDPOINT` posts them, and without
it they are downloaded and carried across by hand. Each invoice or cost line leaves once, the batch is kept exactly
as it was sent, and re-sending sends the same bytes with the same signature.

AI is off unless `AI_ENABLED=true` and `ANTHROPIC_API_KEY` are set; every screen works without it, and
`Settings → AI` shows the provider, a connection test and the spend to date against `AI_MONTHLY_BUDGET_USD`.

Required secrets: `APP_KEY`, `AUDIT_HMAC_KEY` (+ `AUDIT_KEY_ID`), optionally `ANTHROPIC_API_KEY`. MySQL needs
`log_bin_trust_function_creators=1` (or SUPER) for the audit immutability triggers.

Demo accounts and a walkthrough that shows the whole product in ten screens: [`docs/demo.md`](docs/demo.md).
Every demo account uses the password `password`; `owner@atlas-commodities.test` sees everything.

## Production on one host

```sh
cp .env.example .env    # APP_KEY, AUDIT_HMAC_KEY, DB_* and MAIL_* for this host; APP_ENV=production, APP_DEBUG=false
docker compose -f compose.prod.yaml up -d --build
docker compose -f compose.prod.yaml exec app php artisan migrate --force
docker compose -f compose.prod.yaml exec app php artisan cargoflow:sync-permissions
docker compose -f compose.prod.yaml exec app php artisan config:cache && \
  docker compose -f compose.prod.yaml exec app php artisan route:cache && \
  docker compose -f compose.prod.yaml exec app php artisan view:cache
```

The `production` image bakes in the code, production-only Composer dependencies and the built assets; the `web`
image is nginx with the public directory of the same build, so a deploy never serves assets from an older release.
Only `storage` is writable, on its own volume.

**Backups.** `cargoflow:backup` runs every night at 02:40: a consistent `mysqldump` of the whole database (audit
triggers included) and an archive of every stored document, written to `storage/backups` and kept 14 days
(`--keep=`). Copy that folder off the host — that is the one step this command cannot do for you. Restore with
`gunzip < database-….sql.gz | mysql …` and `tar -xzf files-….tar.gz -C storage/app`, then
`php artisan cargoflow:audit-verify`.

**CI.** `.github/workflows/ci.yml` runs on every push and pull request: Pint, Larastan, the asset build,
migrations up, down and up again, and the MySQL-backed test suite.

## Quality gates

```sh
docker compose exec app php artisan test
docker compose exec app composer analyse
docker compose exec app vendor/bin/pint --test
```

Documentation lives in [`docs/`](docs): specification, architecture, domain model, roadmap, decisions.
