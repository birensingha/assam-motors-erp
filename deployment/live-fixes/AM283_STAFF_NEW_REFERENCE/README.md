# AM283 — Staff New Reference payment

**Requested bug:** In Workshop ERP → PAYMENT → New Payment Voucher, choosing
**Payment To = Staff** and **Payment Against = New Reference** leaves Save disabled.

## Why the old button is disabled

AM230/AM231/AM234/AM237 are vendor-only, fail-closed client form controls.
AM240 later enabled Staff Salary Advance / Against Reference payments, but its
`valid()` explicitly rejects Staff `NEW_REFERENCE`.

Do not remove the old Vendor-only handlers globally. They protect bill,
allocation, supplier and non-vendor payment integrity.

## This change

- Adds a *Staff New Reference* posting button in the existing universal
  Payment Voucher screen, only when Staff Master and New Reference are selected.
- The new button submits a separate, CSRF-authenticated, Staff-specific form
  to the **same existing authenticated Payment Voucher POST route**. It does
  not fake a vendor ID, bypass server validation or change Vendor/Customer flows.
- Adds a new server service that enforces exact Staff Master identity, active
  Admin, payment mode, Cash/Bank account, amount, date, narration and UUID
  idempotence.
- Posts one Staff Payment Voucher + one balanced financial journal atomically:
  `STAFF_UNALLOCATED_ADVANCE Dr / CASH_BANK Cr`. The staff advance is an
  **asset/recoverable**, *not Salary Expense* or a Purchase liability.
- The voucher links `staff_id` and journal `source_id`; the unified
  Staff Ledger displays the active payment once. Existing Staff Salary
  Advance, Salary Payment and Expense Reimbursement flows are unchanged.
- Existing Payment Voucher Void now reverses the linked journal legs within
  one transaction with mandatory reason. Cannot erase source records.
- No data migrations, no write during installer, no production changes.

## Staging-only checks

Run the guard on the actual Hostinger Laravel staging source, not a guess:

```bash
ROOT="$HOME/domains/assammotors.com/assam-erp-staging"
PATCH="$HOME/AM283_PREFLIGHT/apply.py"
python3 "$PATCH" check "$ROOT"
```

When the preflight, finance review and staging deploy approval are satisfied:

```bash
python3 "$PATCH" apply "$ROOT"
```

Rollback only if no later edits:

```bash
python3 "$PATCH" rollback "$ROOT"
```

Check both original Staff modes (Salary Advance + Against Reference) and
Vendor/Customer modes, then a test payment on a safe authorized QA scenario.
Do not use a real financial disbursement as a casual test.

**Accounting limitation:** General New Reference payments are unallocated
staff recoverables. Settling them against future staff-funded purchases,
coupon claims or other expenses requires a separate audited Staff Reference
Allocation workflow, not an unrecorded change of accounting category.
