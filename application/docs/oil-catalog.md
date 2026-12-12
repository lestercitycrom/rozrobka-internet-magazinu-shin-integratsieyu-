# Offline car and oil-capacity import

An operator can import a trusted review ZIP without contacting a supplier or exposing the source to the website. Run from the Laravel application directory with the intended database configuration. Keep archives in private storage **outside the web root and repository**. Deploy the migration first. PHP CLI requires ZipArchive and a PDO SQLite driver with support for read-only open flags, trusted-schema mode and SQLite JSON checks.

```sh
php artisan easytire:import-oil-catalog /private/eni-review-YYYYMMDDTHHMMSSZ.zip --dry-run
php artisan easytire:import-oil-catalog /private/eni-review-YYYYMMDDTHHMMSSZ.zip
```

Dry run validates the complete source and reports incoming vehicles with known/unknown quantities; it does not need an application database. The real command publishes to `oil_catalog_vehicles` in a single transaction and reports rows changed. A matching replay reports zero changes. Only the operator should run this command; it neither uploads the archive nor makes network requests.

## Accepted input

The review folder inside the ZIP must be named `eni-review-YYYYMMDDTHHMMSSZ` and contain `eni.sqlite3`, `manifest.json` and `SHA256SUMS.txt`. The checksum list must match both the SQLite file and manifest; checksums protect against corruption, **not** against a malicious or untrusted publisher. Archive scripts, SQL dumps, views, raw response bodies, supplier URLs and images are not imported or executed. The reader checks format 1/schema 2, the single configured English Cars scope, integrity, foreign keys and declared vehicle/response counts.

The reader streams only the SQLite member to a randomly named mode-0700 directory in the system temp path, opens it read-only with trusted schema disabled and removes it after success or failure. Use a private CLI temp location (and private directory ACLs on Windows); after a hard process kill check that location for abandoned `oil-catalog-*` directories. Both the ZIP and expanded SQLite file are limited to 1,024 MiB by default. For a larger trusted archive, pass e.g. `--max-mib=4096` on **both** commands; the maximum is 16,384 MiB. The temp volume must have space for the complete expanded SQLite member plus 256 MiB. Leave room on the database volume for the transaction too. More than 500,000 vehicles or responses, a different scope, or a schema change require review before import.

## Update rules

- Vehicle key = source scope + type ID. Selector timestamps and latest response timestamps are tracked independently (UTC, to microseconds; response ID breaks ties). A newer card replaces older facts, including replacing a quantity with unknown if the latest evidence is ambiguous, not OK or fails identity checks.
- This is a **merge**, not a full replacement. Missing vehicles are preserved. A missing response in a partial snapshot cannot erase an earlier response. Selector-only vehicles remain eligible for selection; without a verified quantity the booking must use manual confirmation.
- Quoteable millilitres require exactly one ordinary Engine (category 1), a matching make/model/type, a successful card, and exactly one positive, scalar Capacity / Service fill in liter, litre or l. Whitespace/case and decimal comma are accepted. No rounding to a guessed millilitre. Reject ranges, multiple qualifying rows (even identical), blank or competing variant conditions, composite engine/transaxle and other components. A separately identified filter, dry/initial fill or overhaul quantity is never added. A capacity without a condition is **not** an oil-change fill.

## Reference verification

The model selector includes the source generation code (when supplied) and the model's own production years, e.g. `Q7, SQ7 · 4M (2015–…)`. These years describe the model generation, not the selected engine variant. This distinguishes all 598 model IDs in this review, including 274 whose plain names would otherwise be duplicates within a make.

For the 2026-12-11 19:44:50 UTC archive: 6,372 selectors, 1,948 verified quantities and 4,424 unknown (including 14 without cards). The source quality report counts 1,963 cards with a numeric service-fill row; 15 also have a competing engine capacity (cooler/intercooler variant or unlabeled). Those 15 need confirmation. Audi (EU) Q7 2.0 TFSI quattro, type 115441, CYMC/CYRB, 185 kW, 2015–2018 resolves to **5,200 ml**. Counts will change for future archives; do not use these figures as global completeness claims. To audit any result against the private ZIP use the scope/type ID and stored source response ID/time.
