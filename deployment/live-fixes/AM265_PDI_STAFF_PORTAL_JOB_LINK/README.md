# AM265 — PDI Staff Portal + Job Card / Vehicle Link Fix

This is a guarded staging-only follow-up patch for the existing AM265 Customer PDI Sale module.

## Scope

1. Replaces the PDI form JavaScript so changing Customer filters both dependent lists, selecting a Job Card auto-selects its linked vehicle, and changing Vehicle does not hide or clear the Job Card.
2. Resolves legacy Job Cards with vehicle_id = NULL against am_vehicle_master using the same customer's registration, chassis or engine number.
3. Retains server-side customer ownership checks and changes the Job Card / Vehicle comparison to accept only an exact matching vehicle ID or normalized registration/chassis/engine identity.
4. Adds a browser Staff Portal section named My PDI Work.
5. Adds protected Staff PDI routes and a checklist screen for readings, remarks, photos, save progress and submit for Admin Review.
6. Uses am265_pdi_orders.inspector_id = ErpAuthUser.id (the same identity used by the PDI assignment). It does not use the older Job Card staff_id relation.

## Staging only

The installer refuses any Laravel root whose folder is not assam-erp-staging. It backs up all touched files before writing and provides a checksum-guarded rollback. The migration only adds missing PDI order columns; it does not delete or rewrite PDI evidence.

## Acceptance checks

- Cash Customer / JC-20261229-00100: vehicle resolves by exact chassis/registration identity if a matching am_vehicle_master row exists for customer 65.
- Selecting a vehicle must not remove the chosen Job Card.
- A manually selected vehicle must pass the same server-side customer and vehicle identity validation.
- Only the assigned staff login sees that PDI in My PDI Work.
- Staff can save statuses, readings, remarks and point-linked photos; required points must be completed before submission.
- Admin review, approval and existing Android API routes remain unchanged.

## Commands

Run php apply.php check STAGING_ROOT, then php apply.php apply STAGING_ROOT.
After apply, run php artisan migrate --force, php artisan route:clear, php artisan view:clear.
If preflight or verification fails, run php apply.php rollback STAGING_ROOT before retrying.
