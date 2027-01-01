# Journal Voucher — Staff Transfer & Bill-wise Adjustment

## Status
- Design/acceptance contract committed on a feature branch.
- **Not a live Laravel implementation.** The repository explicitly records that the live Laravel source is not present; exact controller, model, routes, views and schema must be discovered from the staging source handoff before wiring.
- No staging deployment or database change is authorized by this document.

## Scope
Extend the existing independent PAYMENT → Journal Voucher workflow. Preserve existing customer-to-customer ON ACCOUNT behaviour, register, narration, print/PDF, audited reversal and duplicate protection.

Add:
1. Staff-to-staff ledger transfer with one source staff ledger and multiple destination staff ledgers.
2. Bill-wise reference allocation for supported party ledgers (Customer, Staff and Vendor).
3. Partial/full settlement, outstanding balance display, unmatch/re-adjustment with audit history.
4. Customer, staff, vendor and expense adjustment combinations, subject to valid ledger/accounting rules.

## Example: Mizanur ₹2,000 advance reallocation
Assumption: the earlier ₹2,000 Payment Voucher posted a debit balance (staff advance/receivable) to Mizanur's staff ledger. Reallocate ₹1,500 to three staff members at ₹500 each:

| Ledger | Debit | Credit |
|---|---:|---:|
| Staff 2 — Advance | ₹500 | — |
| Staff 3 — Advance | ₹500 | — |
| Staff 4 — Advance | ₹500 | — |
| Mizanur — Advance | — | ₹1,500 |
| **Total** | **₹1,500** | **₹1,500** |

Expected balances after posting: Mizanur retains ₹500 debit advance; each destination staff receives ₹500 debit advance. This is a ledger transfer only: **no cash/bank posting**. If the source transaction has a different accounting nature or normal balance, the posting direction must follow the actual ledger balance/type rather than blindly applying this example.

## UI contract
- Voucher Type: Journal Voucher.
- Adjustment category: Customer / Staff / Vendor / Expense / Mixed (only valid combinations).
- Source ledger selector with party type and current outstanding/balance.
- Multiple destination rows: party type, ledger, amount, optional reference allocation.
- Add/remove destination row; live debit/credit totals and difference.
- Narration, voucher date, voucher number (server-generated), attachment if supported by existing pattern.
- Save Draft / Post / Cancel or Reverse according to existing voucher lifecycle and permissions.
- Register must show voucher number/date, narration, debit total, credit total, status and drill-down.

## Tally-style bill-wise reference types
For each eligible party ledger line:
- **New Reference** — create a new outstanding reference.
- **Against Reference** — allocate to one or more existing open references; support partial allocation.
- **Advance** — record an advance reference/balance for future adjustment.
- **On Account** — post without a specific bill reference.

Reference allocation rules:
- Show only open references belonging to the selected party ledger and relevant party type.
- Prevent allocation beyond the selected reference's outstanding amount.
- Permit one voucher line to split across multiple references where supported.
- Require allocated total to equal the relevant line amount when reference mode requires full allocation.
- On partial settlement, reduce outstanding by allocated amount and preserve residual.
- Never silently convert an invalid/missing reference into On Account.
- Prevent duplicate allocation on retries and concurrent submissions.

## Accounting and integrity rules
- Debit total must equal credit total before posting; use decimal-safe arithmetic and server-side validation.
- No automatic cash or bank movement from Journal Voucher.
- Do not alter original Payment Voucher or invoice records; create traceable adjustment postings.
- Source balance/advance availability must be revalidated inside a DB transaction at posting time.
- Prevent transferring more than the source's available debit advance unless the selected adjustment type explicitly permits it.
- Destination ledger must be active and eligible for the chosen party type.
- Use row locking / equivalent concurrency control around reference balances and source available balance.
- Idempotency/duplicate protection for repeated submit requests.
- Posted voucher is immutable; corrections use audited reversal and a new voucher, following existing project policy.
- Record created_by, posted_by, timestamps, reversal linkage, reason/narration and reference allocation audit.
- Enforce existing role/permission policy; do not broaden access by default.
- Do not hard-code staff names or IDs.

## Acceptance scenarios
1. Mizanur has ₹2,000 debit staff advance. Post reallocation ₹500 each to three staff. Voucher balances; Mizanur retains ₹500 debit; each recipient has ₹500 debit; no cash/bank ledger changes.
2. Source available balance ₹1,000; attempt transfer ₹1,500. Reject with clear server-side validation.
3. One recipient row ₹500 split against two eligible open references ₹300 + ₹200. Both outstanding balances reduce correctly.
4. Partial allocation ₹300 against a ₹500 reference leaves ₹200 outstanding.
5. New Reference creates a distinct outstanding reference tied to the correct party ledger and voucher line.
6. Advance and On Account are distinct; On Account does not fabricate a bill reference.
7. Reference from another customer/staff/vendor cannot be selected or posted.
8. Duplicate/replayed post does not create duplicate ledger entries or consume references twice.
9. Two concurrent postings cannot over-allocate the same reference or source balance.
10. Reversal restores reference outstanding and ledger balances exactly once and retains audit trail.
11. Existing customer-to-customer ON ACCOUNT journal and existing register/print/reversal remain regression-safe.
12. No cash/bank ledger entry is created for staff transfer.

## Implementation sequence
1. Obtain targeted staging source bundle and inspect existing Journal Voucher controller, routes, Blade/Livewire view, ledger posting service, staff/customer/vendor ledgers, bill-reference tables and migrations.
2. Map this contract to existing schema; reuse existing reference tables where possible. Do not create parallel ledgers or duplicate accounting engines.
3. Implement server-side posting/allocation in a transaction, then UI and register/print integration.
4. Add feature tests for all acceptance scenarios and existing regression paths.
5. Run syntax, automated tests, staging preflight and browser verification.
6. Deploy to staging only after source/schema reconciliation and backup; production rollout requires separate approval.
