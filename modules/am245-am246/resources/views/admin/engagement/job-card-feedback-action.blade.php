{{-- AM245 Job Card action: Admin-only, fail-closed until scoped customer opt-in is configured.
     The disabled state prevents confusing 404/503 pages on incomplete installations.
     Customer-specific consent is independently rechecked on every POST. --}}
@can('manage-customer-engagement')
    @if(config('am245.verified_single_company_scope', false) === true
        && config('am245.verified_customer_opt_in_column') === 'whatsapp_opt_in_at')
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
    @else
        <span class="am75-action" aria-disabled="true" role="status"
              style="display:inline-flex;opacity:.65;cursor:not-allowed">
            Send Feedback on WhatsApp — Setup Pending
        </span>
        <small>WhatsApp feedback is not configured yet. No message was sent.</small>
    @endif
@endcan
