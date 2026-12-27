#!/usr/bin/env python3
"""Offline contract checks for AM265 package source."""
import json, re
from pathlib import Path

HERE = Path(__file__).resolve().parent
migration = (HERE / 'files/database/migrations/2026_12_27_120000_create_am265_fuel_specific_pdi.php').read_text()
job_migration = (HERE / 'files/database/migrations/2026_12_27_130000_add_job_card_id_to_am265_pdi_orders.php').read_text()
service = (HERE / 'files/app/Services/Am265PdiTemplateService.php').read_text()
controller = (HERE / 'files/app/Http/Controllers/Web/Am265PdiSaleController.php').read_text()
api = (HERE / 'files/app/Http/Controllers/Api/V1/Am265PdiStaffController.php').read_text()
routes = (HERE / 'files/routes/am265-pdi-web.php').read_text()
api_routes = (HERE / 'files/routes/am265-pdi-api.php').read_text()
installer_php = (HERE / 'apply.php').read_text()
installer_py = (HERE / 'apply.py').read_text()

assert migration.count("'code' => 'DIESEL'") == 1
assert migration.count("'code' => 'PETROL_CNG'") == 1
assert migration.count("'code' => 'EV'") == 1
assert migration[migration.index('$evLabels = ['):migration.index('$ev = array_map')].count("['") == 50
assert 'job_card_inspection' not in migration
assert 'job_card_inspection' not in service
assert 'job_card_inspection' not in controller
assert 'am265_pdi_orders' in controller and 'am265_pdi_answers' in api
assert 'job_card_id' in job_migration and "'job_card_id'" in controller
assert "'job_card_id' => ['required'" in controller
assert 'job_card_id' in (HERE / 'files/resources/views/pdi-sale/create.blade.php').read_text()
assert 'Job Card No.' in (HERE / 'files/resources/views/pdi-sale/index.blade.php').read_text()
assert 'am265_pdi_photos' in api and 'Storage::disk' in api
assert "template_override" in controller and "override_reason" in controller
assert "prefix('staff/pdi')" in api_routes
assert "'photos'" in api_routes
assert 'erp.am265.pdi-sale.index' in installer_php and 'erp.am265.pdi-sale.index' in installer_py
assert 'ADMIN_NAV_SALES_ANCHOR_MISSING' in installer_php and 'ADMIN_NAV_SALES_ANCHOR_MISSING' in installer_py
assert 'erp.attendance' not in installer_php and 'erp.attendance' not in installer_py
for name in ['index', 'create', 'preview', 'store', 'show', 'assign', 'review', 'print']:
    assert f"'{name}'" in routes, name
print('AM265_OFFLINE_CONTRACT_PASS')
print('AM265_EXACTLY_THREE_TEMPLATES=PASS')
print('AM265_EV_POINTS=50')
print('AM265_LEGACY_INSPECTION_TABLE_TOUCH=NONE')
