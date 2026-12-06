# dryfruits-pos-branch-testing — handoff context

Last updated: **2026-11-30**

This file is included in the branch ZIP. In a fresh OpenCode session, attach it with `@PROJECT_CONTEXT.md` and ask to continue.

## Scope and hard rules

- This ZIP is the **branch testing** build only.
- Do **not** overwrite or sync to:
  - `D:\xampp\htdocs\dryfruits-pos`
  - `C:\Users\admin\Downloads\dryfruits-pos.zip`
  - the live production app
- Do **not** apply phase 16–19 migrations to a live/shared database without explicit approval and a backup.
- Production ZIP SHA-256 must remain:
  `76AC80A442D5478A4F1C024FA5F7F29D1D0DB5E5183A6897EE779EDF9EA60CCD`
- The branch ZIP hash changes whenever this package is rebuilt; verify it with `Get-FileHash` after extraction.

## Included feature set

- PHP 8.2+ OOP MVC, PDO prepared statements, Bootstrap 5, JS/AJAX, Composer, `public/` document root.
- GST, stock, accounting, admin, roles, permissions, audit logs, support-mode blocks, own-branch visibility.
- DECIMAL financials, FKs, indexes, soft deletes/reversals.
- Branch operations, cash deposit/bank withdrawal, transfers, branch admin.
- Supplier GSTIN lookup, supplier state from GSTIN, encrypted lookup key in Settings.
- Multi-login control: second login blocked, hub Administrator approves per user, main shop owner/hub Administrator unrestricted.
- Financial year rollover: 1 April–31 March, hub Administrator only, all-branch scope, opening/closing snapshots, idempotent repeat.
- Current pricing rules described below.

## Pricing rules

- Purchase price is **GST-inclusive per kg**.
- Retail price = purchase price × `(1 + hike%)`, rounded to nearest rupee.
- Hike is configurable at **Settings → GST Settings → Retail hike %**, default `25`, range `0–1000`.
- MRP always equals final retail.
- Pack selling prices, all rounded to nearest rupee:
  - `100 g = retail / 10`
  - `50 g = retail / 20 + 5`
  - `25 g = retail / 40 + 5`
  - `20 g = retail / 50 + 5`
  - `250 g = (100 g price − 2) × 2.5`
  - `500 g = (100 g price − 6) × 5`
  - `1 kg = retail − 6%`
- Pack purchase costs stay proportional to inclusive purchase price with two decimals.
- Retail remains editable.
- Manual retail survives when purchase price is **same or lower**.
- Whenever purchase price **increases**, retail is recalculated from the revised purchase price and the manual flag is cleared.
- Applies to product form, quick-item dialog, and received purchase bills.
- Blank SKU is valid and stored as `NULL`; it must not cause a duplicate warning.

## Migrations

Fresh schema and seed already include all changes. Existing databases need these, in order, after a backup:

1. `database/migrations/phase16_pricing_units.sql`
2. `database/migrations/phase17_retail_price_manual.sql`
3. `database/migrations/phase18_25g_unit.sql`
4. `database/migrations/phase19_retail_hike_percent.sql`

The code tolerates a database where phase 17 has not been applied: product saves omit `retail_price_manual` until the column exists. Manual-retail memory requires phase 17.

## Last verified state

- PHP lint: **278 files, 0 failures**
- Product pricing unit: **63 checks, 0 failures**
- Product pricing HTTP: **108 checks, 0 failures**
- Full branch suite: **25 stages, 0 failures**
- ZIP verification: **0 content mismatches, 0 cookie files, 0 lint failures, 0 feature files missing**

Run the full suite before deployment:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File 'C:\Users\admin\AppData\Local\Temp\opencode\pos-work\run_full_tests.ps1' -Mode branch
```

## Deployment checklist — only after explicit approval

1. Back up the target database and app folder.
2. Extract this ZIP to the target web root.
3. Set `config/database.php` for the target database credentials.
4. Apply phase 16–19 migrations in order.
5. Log in as Administrator and verify:
   - Settings → GST Settings → Retail hike % shows `25` or the saved value.
   - Product form auto-fills retail from purchase price.
   - Editing retail manually keeps it until purchase price increases.
   - A higher purchase price reprices retail from the revised cost.
   - Blank SKU updates save without a duplicate warning.
   - Financial Year, GSTIN lookup, multi-login, and branch pages still load.

## Resume prompt example

```text
@PROJECT_CONTEXT.md Continue from the branch-only POS work. Do not touch production and do not apply migrations until I approve.
```
