#!/usr/bin/env python3
"""AM245 consent audit source-level security checks; no real customer data."""
from pathlib import Path
root = Path(__file__).resolve().parent.parent
def read(p): return (root/p).read_text()

migration = read("database/migrations/2026_12_05_010000_create_am245_whatsapp_consent_events.php")
controller = read("app/Http/Controllers/Admin/Am245WhatsAppConsentController.php")
source = read("app/Support/Am245HostingerFeedbackInvitationSource.php")
routes = read("feedback-invitation-routes.php")
view = read("resources/views/admin/engagement/job-card-feedback-action.blade.php")
config = read("config/am245.php")

assert "Schema::create('am245_whatsapp_consent_events'" in migration
assert "Schema::table('am_customer_master'" not in migration
for field in ("'customer_id'", "'job_card_id'", "'action'", "'method'", "'evidence_reference'", "'phone_fingerprint'", "'recorded_by'"):
    assert field in migration
assert "'verified_whatsapp_consent_source' => null" in config, "Consent feature defaults disabled"
assert "'verified_single_company_scope' => false" in config, "Unverified company scope must default disabled"
assert "Route::post('/consent'" in routes
assert "'can:manage-customer-engagement'" in routes
for s in (
    "'required_if:action,grant'",
    "'customer_confirmed'",
    "'accepted'",
    "'phone_fingerprint' => Am245WhatsAppContact::fingerprint($phone)",
    "$source->forJobCard((int) $v['job_card_id'])",
    "Schema::hasTable('am245_whatsapp_consent_events')",
    "'recorded_by' => (int) $request->user()->id",
):
    assert s in controller, s
assert "phone' =>" not in controller, "Consent events must not store raw recipient"
assert "->orderByDesc('id')" in source, "Revoke/grant must follow latest event"
assert "$latest->action === 'grant'" in source, "Revoked consent must fail closed"
assert "hash_equals(" in source, "Consent must match canonical phone fingerprint"
assert "'audited_events'" in source
assert 'Record / Revoke Customer WhatsApp Permission' in view
assert '@csrf' in view
assert 'name="evidence_reference"' in view
assert 'name="customer_confirmed"' in view
print("AM245 auditable consent security checks PASSED")
