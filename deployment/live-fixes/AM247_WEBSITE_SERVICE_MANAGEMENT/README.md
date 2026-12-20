# AM247 — Configuration → Website Service Management

## Purpose
Allow Assam Motors Admin/Owner to manage all public website service offerings from ERP, rather than maintaining separate hard-coded prices. Existing PDI pricing remains managed by the already deployed WEBSITE_PDI_PRICE module; its read-only entry is surfaced inside the new master, and the public catalog reads the *same* PDI helper.

## Included
- Compact Laravel Configuration tile and service management screen.
- Create draft, update rates, discounts, visibility and ordering; publish/unpublish and archive (no destructive delete).
- Exact integer-paise calculations (never floating-point amounts for checkout).
- Separate publication controls and per-change audit history.
- Public read-only endpoint on STAGING: /legacy/api/website-services.php.
- Client-side price binder for website templates using data-am247-service and data-am247-field.
- Guarded staging-only installer with backups and additive database migration.
- Synthetic money/discount tests and read-only website source audit.

## Not included / needs live-site source confirmation
- Existing website HTML has not been inspected from the connected GitHub repository; it is maintained separately under the hosting webroot.
- Thus existing service cards, booking forms and checkout endpoints **are not automatically connected yet**.
- The client binder does not change the server's booking/payment calculations. For each website service the server must recalculate the payable amount from the authoritative ERP catalog and reject stale quotes (HTTP 409), as the PDI patch already does for PDI.
- Existing service names/keys must be mapped/imported after inspecting the staging index, JS and get-services API. No fabricated categories/rates are seeded.
- Neither production website nor production ERP is modified by this package.

## Steps

1. Read-only inventory:
   python3 audit.py /home/u956497103/domains/assammotors.com/assam-erp-staging

2. Check (no writes):
   python3 install.py check /home/u956497103/domains/assammotors.com/assam-erp-staging

3. Install staging:
   python3 install.py apply /home/u956497103/domains/assammotors.com/assam-erp-staging

4. Verify:
   python3 install.py verify /home/u956497103/domains/assammotors.com/assam-erp-staging

5. Under staging ERP → Configuration → Website Service Management, create one unpublished service, set its price, publish, and inspect public API response. PDI should appear automatically from the original pricing source.

6. For each existing website service, match the stable service key to the actual HTML/service API identity; include the website-services-client.js file at the staging website root and annotate service cards with data-am247-service="<key>". Child fields may use data-am247-field="regular|payable|name|description|discount". Do not expose booking controls until the server uses the same catalog at checkout.

7. Verify both public display and backend booking/checkout with regular price ₹2,500, discount 10%, payable ₹2,250 for PDI and separately with other services. Preserve historical bookings. Only then consider production deployment with rollback.

## Safety
- Owner/Admin auth required for writes; HTTP GET public catalog contains published non-archived services and omits audit/actor fields.
- PDI is excluded from generic CRUD, preventing divergent pricing.
- Optimistic revision prevents editing/publishing stale records.
- Stage only. Existing confirmed bookings are untouched.
- Public service catalog is **not evidence** that website screens are synchronized; that requires the explicit website frontend and booking backend integration.

## Tests
php -l files/app/Support/WebsiteServiceCatalog.php
php -l files/app/Http/Controllers/Web/AdminWebsiteServiceController.php
php -l files/database/migrations/2026_12_20_010000_create_am247_website_services_tables.php
php verify_synthetic.php
node --check website-services-client.js
