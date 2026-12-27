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
