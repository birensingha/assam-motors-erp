<?php
namespace App\Http\Controllers\Admin;

use App\Contracts\AmFeedbackInvitationSource;
use App\Http\Controllers\Controller;
use App\Support\Am245WhatsAppContact;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * Explicit consent events — separate from the operator checkbox on "Send".
 * Never imports a historical WhatsApp permission or silently opts customers in.
 */
final class Am245WhatsAppConsentController extends Controller
{
    public function store(Request $request, AmFeedbackInvitationSource $source)
    {
        abort_unless(config('am245.verified_single_company_scope', false) === true
            && config('am245.verified_whatsapp_consent_source') === 'audited_events'
            && Schema::hasTable('am245_whatsapp_consent_events'),
            503, 'Customer WhatsApp consent recording is not configured');

        $v = $request->validate([
            'job_card_id' => ['required', 'integer', 'min:1'],
            'action' => ['required', Rule::in(['grant', 'revoke'])],
            'method' => ['required_if:action,grant', 'nullable', Rule::in([
                'signed_form', 'customer_message', 'recorded_call', 'in_person'
            ])],
            'evidence_reference' => ['required_if:action,grant', 'nullable', 'string', 'min:8', 'max:200'],
            'customer_confirmed' => ['required_if:action,grant', 'nullable', 'accepted'],
        ]);
        $context = $source->forJobCard((int) $v['job_card_id']);
        abort_unless(is_array($context)
            && (int) ($context['job_card_id'] ?? 0) === (int) $v['job_card_id']
            && (int) ($context['customer_id'] ?? 0) > 0, 404,
            'Verified Customer and Job Card link required');

        $phone = Am245WhatsAppContact::normalise((string) ($context['phone'] ?? ''));
        abort_unless($phone !== null, 422, 'Customer phone must be a valid Indian WhatsApp number');
        $action = $v['action'];

        DB::table('am245_whatsapp_consent_events')->insert([
            'customer_id' => (int) $context['customer_id'],
            'job_card_id' => (int) $context['job_card_id'],
            'channel' => 'service_feedback',
            'action' => $action,
            'method' => $action === 'grant' ? $v['method'] : null,
            'evidence_reference' => $action === 'grant'
                ? trim((string) $v['evidence_reference']) : null,
            'phone_fingerprint' => Am245WhatsAppContact::fingerprint($phone),
            'recorded_by' => (int) $request->user()->id,
            'created_at' => now(),
        ]);

        return back()->with('success', $action === 'grant'
            ? 'Customer WhatsApp feedback permission recorded with audit evidence'
            : 'Customer WhatsApp feedback permission revoked');
    }
}
