# AM280 — Workshop ERP / Payment / Staff Ledger

Status: **Code prepared in a feature branch; not installed on Hostinger staging or live ERP.**

This is **Phase 1, deliberately read-only**. It creates a native Staff Ledger screen using
the existing `layouts.erp`, the existing protected `auth:web + EnsureErpAdmin` group
and a sidebar link under Payment. No standalone Staff portal is created.

## Functional scope

- Select Staff from the authoritative `staff` master with type-to-filter.
- All time or From / To date range.
- Show only `workshop_payment_vouchers` with BOTH `payee_type=STAFF`
  **and the exact `staff_id` foreign key**.
- Display payment mode, narration, status, cumulative payment and recorded total.
- Filter void/draft/cancelled/reversed voucher states when a status column exists.
- Browser Print / Save as PDF; Excel-compatible CSV with formula injection protection.
- Open or Edit links *only if the original Payment Voucher named routes already exist*.
- No in-place financial edits, deletion or voucher posting in this release.

**Do not describe this report as a fully reconciled Staff Ledger until all sources are
linked**. Source-backed staff disbursements in Expenses, Salary, Journal Voucher,
staff-paid purchases, reimbursement, staff advances and historic free-text vouchers
need schema mapping and double-entry reconciliation. Do not match by staff name,
fabricate opening balance, double count upstream/downstream voucher records, or
silently enable the AM230 blocked Staff posting route.

## Read-only staging schema audit (run before installation)

From the original Hostinger staging Laravel root:

```bash
ROOT="$HOME/domains/assammotors.com/assam-erp-staging"
cd "$ROOT"
php "$HOME/assam-motors-deploy/deployment/live-fixes/AM280_STAFF_LEDGER/audit.php"
```

Look for `STAFF_ID_LINKED_VOUCHER_COUNT`, exact voucher columns, and the existing
voucher edit/void routes. The audit prints no records or amounts.

## Safe installation after the finance schema has been reviewed

```bash
cd "$HOME/assam-motors-deploy"
git fetch origin feature/am280-workshop-staff-ledger
git checkout feature/am280-workshop-staff-ledger
ROOT="$HOME/domains/assammotors.com/assam-erp-staging"
PATCH="deployment/live-fixes/AM280_STAFF_LEDGER/apply.py"
python3 "$PATCH" check "$ROOT"   # read-only PHP/Blade/live-layout preflight
python3 "$PATCH" apply "$ROOT"   # only after preflight and explicit staging approval
```

Visit `https://staging.assammotors.com/erp/staff-ledger` as an authenticated ERP
Admin. Link appears under Payment if the existing navigation anchor matches exactly.
Fail-closed checks halt on altered auth or layout contracts. Existing files are backed
up in `storage/app/am-backups/AM280_WORKSHOP_STAFF_LEDGER`.

Rollback, **only if no later edits**:

```bash
python3 "$PATCH" rollback "$ROOT"
```

## Full feature still required

- Staff account ledger from authoritative double-entry bookkeeping across **salary,
  advances, expenses, reimbursements, purchases and journals**.
- Reconcile historic entries to staff IDs with reason and immutable audit.
- Enforce safe voucher **edit / reverse / re-post** with approval, reason, before/after,
  money/stock/reference-allocation consistency and double-entry balancing. Do not
  edit posted voucher amounts by SQL UPDATE.
- Build real opening and closing Dr/Cr balances, staff-wise statement plus staff
  summary, date controls, references, and tested Excel/PDF export.
- Permission tests for Admin, HR, normal staff, unauthenticated request, and CSRF.

## Validation gates

1. Run `python3 -m py_compile apply.py`, PHP lint for PHP files and Blade compilation.
2. Run staging `audit.php` and inspect **source shape without personal data**.
3. Run `apply.py check` and verify it preserves the exact protected admin group.
4. Apply to staging only with rollback backup and verify named routes + sidebar.
5. Verify no financial write behavior and no errors in existing Payment Register.
6. Separately implement Phase 2 with verified staff source-of-truth and audited edit.

Do not deploy this feature branch to production or claim the user's historical
payments are fully represented by its partial dataset.
