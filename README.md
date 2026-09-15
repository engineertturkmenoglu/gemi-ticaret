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

Demo login after seeding: `owner@atlas-commodities.test` / `password`.

Documentation lives in [`docs/`](docs): specification, architecture, domain model, roadmap, decisions.
