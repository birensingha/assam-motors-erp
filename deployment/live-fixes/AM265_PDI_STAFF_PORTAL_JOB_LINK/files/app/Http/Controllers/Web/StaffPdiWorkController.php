<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ErpAuthUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class StaffPdiWorkController extends Controller
{
    private function actor(Request $request): ErpAuthUser
    {
        $user = $request->user();
        abort_unless(
            $user instanceof ErpAuthUser && $user->active && $user->isStaff() && !$user->isAdmin(),
            403,
            'Active Staff login required.'
        );
        return $user;
    }

    private function ownedOrder(ErpAuthUser $user, int $id): object
    {
        $order = DB::table('am265_pdi_orders')
            ->where('id', $id)
            ->where('inspector_id', (int) $user->id)
            ->first();

        abort_unless($order, 404, 'PDI assignment not found for this staff login.');
        return $order;
    }

    private function assertEditable(object $order): void
    {
        abort_if(in_array($order->status, ['SUBMITTED', 'APPROVED'], true), 422, 'This PDI is already submitted and locked.');
    }

    public function show(Request $request, int $id): View
    {
        $user = $this->actor($request);
        $order = $this->ownedOrder($user, $id);
        $answers = DB::table('am265_pdi_answers')
            ->where('pdi_order_id', $id)
            ->orderBy('id')
            ->get();
        $photos = DB::table('am265_pdi_photos')
            ->where('pdi_order_id', $id)
            ->orderByDesc('id')
            ->get();
        $photosByPoint = $photos->groupBy('point_key');

        $jobCard = null;
        if (!empty($order->job_card_id) && Schema::hasTable('job_cards')) {
            $jobCard = DB::table('job_cards')->where('id', $order->job_card_id)->first();
        }

        $customerName = $order->customer_name_snapshot ?? null;
        if (!$customerName && !empty($order->customer_id) && Schema::hasTable('am_customer_master')) {
            $customerName = DB::table('am_customer_master')->where('id', $order->customer_id)->value('name');
        }

        return view('staff.pdi-work', compact(
            'order',
            'answers',
            'photos',
            'photosByPoint',
            'jobCard',
            'customerName'
        ));
    }

    public function save(Request $request, int $id): RedirectResponse
    {
        $user = $this->actor($request);
        $order = $this->ownedOrder($user, $id);
        $this->assertEditable($order);

        $data = $request->validate([
            'answers' => ['required', 'array', 'min:1'],
            'answers.*.point_key' => ['required', 'string', 'max:80'],
            'answers.*.status' => ['required', 'in:PASS,ATTENTION,FAIL,NOT_TESTED,NOT_APPLICABLE'],
            'answers.*.reading' => ['nullable', 'string', 'max:240'],
            'answers.*.remarks' => ['nullable', 'string', 'max:2000'],
            'photos' => ['sometimes', 'array'],
            'photos.*' => ['nullable', 'image', 'max:10240'],
            'captions' => ['sometimes', 'array'],
            'captions.*' => ['nullable', 'string', 'max:240'],
        ]);

        DB::transaction(function () use ($data, $id): void {
            foreach ($data['answers'] as $answer) {
                $exists = DB::table('am265_pdi_answers')
                    ->where('pdi_order_id', $id)
                    ->where('point_key', $answer['point_key'])
                    ->exists();

                if (!$exists) {
                    throw ValidationException::withMessages([
                        'answers' => 'Unknown PDI checklist point: ' . $answer['point_key'],
                    ]);
                }

                DB::table('am265_pdi_answers')
                    ->where('pdi_order_id', $id)
                    ->where('point_key', $answer['point_key'])
                    ->update([
                        'status' => $answer['status'],
                        'reading' => $answer['reading'] ?? null,
                        'remarks' => $answer['remarks'] ?? null,
                        'updated_at' => now(),
                    ]);
            }

            DB::table('am265_pdi_orders')->where('id', $id)->update([
                'status' => 'IN_PROGRESS',
                'started_at' => DB::raw('COALESCE(started_at, CURRENT_TIMESTAMP)'),
                'updated_at' => now(),
            ]);
        });

        foreach (($request->file('photos') ?? []) as $pointKey => $photo) {
            if (!$photo) {
                continue;
            }

            $pointExists = DB::table('am265_pdi_answers')
                ->where('pdi_order_id', $id)
                ->where('point_key', (string) $pointKey)
                ->exists();

            if (!$pointExists) {
                throw ValidationException::withMessages([
                    'photos' => 'Photo is linked to an unknown checklist point.',
                ]);
            }

            $path = $photo->store('am265-pdi/' . $id, 'public');
            DB::table('am265_pdi_photos')->insert([
                'pdi_order_id' => $id,
                'point_key' => (string) $pointKey,
                'path' => $path,
                'caption' => $data['captions'][$pointKey] ?? null,
                'uploaded_by' => (int) $user->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return redirect()
            ->route('staff.pdi.show', $id)
            ->with('status', 'PDI progress, readings, remarks and photos saved.');
    }

    public function submit(Request $request, int $id): RedirectResponse
    {
        $user = $this->actor($request);
        $order = $this->ownedOrder($user, $id);
        $this->assertEditable($order);

        $missing = DB::table('am265_pdi_answers')
            ->where('pdi_order_id', $id)
            ->where('required', 1)
            ->whereIn('status', ['NOT_TESTED', ''])
            ->pluck('point_label')
            ->all();

        if ($missing) {
            throw ValidationException::withMessages([
                'answers' => [
                    'Required inspection points are still pending.',
                    'Pending: ' . implode(', ', array_slice($missing, 0, 12)),
                ],
            ]);
        }

        DB::table('am265_pdi_orders')->where('id', $id)->update([
            'status' => 'SUBMITTED',
            'submitted_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()
            ->route('staff.portal')
            ->with('status', 'PDI submitted successfully for Admin Review.');
    }
}
