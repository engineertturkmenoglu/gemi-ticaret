# CargoFlow Intelligence — agent guide

Read first, every session: `docs/SPEC.md` (authoritative) → `docs/architecture.md` →
`docs/domain-model.md` → `docs/roadmap.md` → `docs/decisions.md`.

## Commands (run inside Docker)

```sh
docker compose up -d                                   # app, web(:8181), mysql, redis, queue, scheduler, mailpit(:8025)
docker compose exec app php artisan test               # MySQL-backed test suite (cargoflow_testing)
docker compose exec app composer analyse               # Larastan level 8
docker compose exec app vendor/bin/pint                # code style (use --test in CI)
docker compose exec app php artisan migrate:fresh --seed
docker compose exec app php artisan cargoflow:audit-verify
npm run build                                          # Vite assets (host)
```

## Non-negotiables (summary — see SPEC)

- Tenant-scoped models use `BelongsToCompany`; never trust `company_id` from requests.
  Queries without tenant context throw; platform code uses `TenantContext::runAsSystem()`.
- Authorize with permissions (`App\Domain\Identity\Enums\Permission`), never role names.
- Business logic in `app/Domain/*/Actions|Services`; controllers/Blade stay thin.
- Money: `DECIMAL(20,4)` + currency, `Money` VO; quantities in base units, `Quantity` VO. No floats.
- Store UTC; display through `DisplayTime` / `<x-datetime>`.
- All UI strings via `lang/{en,tr}`; `TranslationParityTest` must stay green.
- State-changing Actions write an audit entry via `AuditLogger` inside the same transaction.
- Every slice: tests → `composer analyse` → `pint --test` → migrations clean → docs → commit.
