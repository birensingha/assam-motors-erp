# AM265 — Fuel-specific PDI Sale (exactly three templates)

This package adds an independent pre-delivery inspection workflow for customer-requested new/used vehicle delivery checks.

## Templates

The template master contains exactly three selectable templates:

1. Diesel Vehicle PDI
2. Petrol / CNG Vehicle PDI (with conditional CNG/LPG checks)
3. Electric Vehicle PDI (50 points)

`NEW` and `USED` are order conditions, not additional templates. Fuel is read from the selected customer vehicle at order creation. Hybrid and unknown fuel values are held for manual technical review and are never silently mapped to EV or petrol.

## Safety boundary

- Uses only `am265_pdi_*` tables.
- Never writes `job_card_inspection`, existing inspection master/version tables, or existing inspection answers.
- Every order stores a template/version and point-label snapshot, so later master edits do not change historical reports.
- Template overrides require a reason and are written to an audit table.
- The installer stops unless it is run against the expected Laravel staging root.

## Workflow

`Vehicle Configuration → Customer Add Vehicle → PDI Sale → automatic template → Staff Inspection → Admin Review → print/PDF report`

Web routes are under `/erp/pdi-sale`. The guarded installer also adds a `PDI Sale` link in the Admin sidebar beside the existing Attendance link. Native staff routes are under `/api/v1/staff/pdi`, attached inside the existing authenticated native API group; no second auth system is introduced. Staff can save answers, attach point-linked photos and submit; Admin can review and print the report.

## Staging install

```bash
python3 deployment/live-fixes/AM265_FUEL_SPECIFIC_PDI/apply.py check /path/to/assam-erp-staging
python3 deployment/live-fixes/AM265_FUEL_SPECIFIC_PDI/apply.py apply /path/to/assam-erp-staging
```

The installer creates a backup and runs PHP syntax, migration, route and Blade preflight checks. It does not deploy production.

## EV inspection completion (28 December 2026)

PDI Sale → open order → **Fill / View Inspection** provides the saved checklist with per-point result, reading and actual finding. Admin users and the assigned active Staff user (with an existing web login) can save findings and submit for review. The Staff API uses the same validation and locking service. This package does not build or change the native Android APK.

- EV/BEV/Electric selects the dedicated 50-point checklist. An exact `vehicle_variants` ID supplies fuel when a legacy customer vehicle has no readable fuel; no model-name guessing. HEV/PHEV/MHEV/REEV and conflicting fuel categories require technical review.
- SOC/SOH, cell balance, temperature, isolation and charging Pass results require recorded evidence. Unsupported checks remain Not tested with a reason, including in print/PDF. Any untested, failed or attention point blocks Ready for delivery.
- Submitted, approved and rejected reports cannot be overwritten, resubmitted or unlocked through staff assignment. Admin return-for-rework uses the existing review decision. Saves/submission/review serialize on the order row; the existing audit table records the actor.
- Old point snapshots and completed report answers are retained. No new migration is required. The fixed report photo class resolves through Laravel Storage.

### Existing staging installation

Use `bash deploy-ev.sh STAGING_ROOT`. PHP performs file changes only; shell commands run Laravel verification because shared hosting may disable PHP process functions. The updater compares exact baseline/source hashes, backs up changed AM265 files, stops on unrelated edits, and restores the prior files if verification fails. It does not rewind global routes/sidebar, run old migrations or delete tables. The original installers remain available for a fresh installation.

Validation: `php tests/rules.php` executes behavior tests without Laravel. `php tests/staging.php STAGING_ROOT` exercises the installed services and renders real Blade views using synthetic PDI records in an InnoDB transaction that is always rolled back. It does not submit or approve a real customer's inspection. Browser acceptance with a signed-in Admin/Staff session and Android device acceptance are separate from these automated checks.
