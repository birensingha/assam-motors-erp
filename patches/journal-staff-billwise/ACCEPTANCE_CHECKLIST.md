# Acceptance Checklist — Staff Transfer & Bill-wise Journal

## Source discovery
- [ ] Targeted staging source bundle received and reviewed.
- [ ] Existing Journal Voucher route/controller/view/service mapped.
- [ ] Staff/customer/vendor ledger schema and normal-balance semantics confirmed.
- [ ] Existing bill/reference schema and allocation lifecycle confirmed.
- [ ] Existing permissions, audit and reversal patterns confirmed.

## Staff transfer
- [ ] One source staff ledger + multiple destination staff rows.
- [ ] Live totals and debit/credit balance indicator.
- [ ] Source available advance validated server-side at posting.
- [ ] Correct debit/credit direction based on ledger semantics.
- [ ] No cash/bank movement.
- [ ] Duplicate and concurrent submission protection.

## Bill-wise
- [ ] New Reference.
- [ ] Against Reference with one/multiple open references.
- [ ] Partial settlement and residual outstanding.
- [ ] Advance.
- [ ] On Account.
- [ ] Party isolation and over-allocation prevention.
- [ ] Unmatch/re-adjustment audit trail.

## Regression and release
- [ ] Existing customer-to-customer ON ACCOUNT flow passes.
- [ ] Register, narration, print/PDF pass.
- [ ] Reversal restores balances and references once.
- [ ] Automated tests pass.
- [ ] Staging browser verification passes.
- [ ] Backup and staging deployment verified.
- [ ] Production remains unchanged pending separate approval.
