{{-- AM245 Job Card action: Admin-only, fail-closed until scoped customer opt-in is configured.
     The disabled state prevents confusing 404/503 pages on incomplete installations.
     Customer-specific consent is independently rechecked on every POST. --}}
@can('manage-customer-engagement')
    @if(config('am245.verified_single_company_scope', false) === true
        && (config('am245.verified_customer_opt_in_column') === 'whatsapp_opt_in_at'
            || config('am245.verified_whatsapp_consent_source') === 'audited_events'))
        <form method="post" action="{{ route('am.feedback.invitations.open') }}"
              style="display:inline-flex;align-items:center;gap:.55rem;flex-wrap:wrap">
            @csrf
            <input type="hidden" name="job_card_id" value="{{ (int)$jobCardId }}">
            <label style="display:inline-flex;align-items:center;gap:.3rem">
                <input type="checkbox" name="consent" value="1" required>
                Customer permits WhatsApp contact
            </label>
            <button type="submit" class="btn btn-success">
                Send Feedback on WhatsApp
            </button>
        </form>
        <small>Opens WhatsApp for manual send only; customer opt-in is verified separately.</small>
        @if(config('am245.verified_whatsapp_consent_source') === 'audited_events'
            && \Illuminate\Support\Facades\Route::has('am.feedback.invitations.consent'))
            <details style="display:inline-block;max-width:450px">
                <summary>Record / Revoke Customer WhatsApp Permission</summary>
                <form method="post" action="{{ route('am.feedback.invitations.consent') }}"
                      style="display:grid;gap:.4rem;max-width:400px;padding:.5rem">
                    @csrf
                    <input type="hidden" name="job_card_id" value="{{ (int)$jobCardId }}">
                    <label>Action
                      <select name="action" required>
                        <option value="grant">Record permission</option>
                        <option value="revoke">Revoke permission</option>
                      </select>
                    </label>
                    <label>Customer consent evidence method
                      <select name="method">
                        <option value="">Select method</option>
                        <option value="signed_form">Signed consent form</option>
                        <option value="customer_message">Customer's message</option>
                        <option value="recorded_call">Recorded customer call</option>
                        <option value="in_person">Customer confirmed in person</option>
                      </select>
                    </label>
                    <label>Proof reference (required for permission)
                      <input type="text" name="evidence_reference" maxlength="200"
                             placeholder="e.g., signed form number / consent record ID">
                    </label>
                    <label><input type="checkbox" name="customer_confirmed" value="1">
                      I checked the customer's explicit permission; this is not only my own checkbox</label>
                    <button type="submit">Save Permission Audit</button>
                </form>
            </details>
        @endif
    @else
        <span class="am75-action" aria-disabled="true" role="status"
              style="display:inline-flex;opacity:.65;cursor:not-allowed">
            Send Feedback on WhatsApp — Setup Pending
        </span>
        <small>WhatsApp feedback is not configured yet. No message was sent.</small>
    @endif
@endcan
