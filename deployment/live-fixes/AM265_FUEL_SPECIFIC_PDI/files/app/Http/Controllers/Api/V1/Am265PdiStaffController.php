<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ErpAuthUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class Am265PdiStaffController extends Controller
{
    private function actor(Request $request): int
    {
        $user = $request->user();
        abort_unless($user instanceof ErpAuthUser && $user->active && $user->isStaff() && !$user->isAdmin(), 401, 'Active Staff login required.');
        return (int) $request->user()->id;
    }

    private function order(Request $request, int $id): object
    {
        $actor = $this->actor($request);
        $order = DB::table('am265_pdi_orders')->where('id', $id)->first();
        abort_unless($order && (int) $order->inspector_id === $actor, 403);
        return $order;
    }

    public function index(Request $request)
    {
        $actor = $this->actor($request);
        return response()->json([
            'data' => DB::table('am265_pdi_orders')->where('inspector_id', $actor)->orderByDesc('id')->get(),
        ]);
    }

    public function show(Request $request, int $id)
    {
        $order = $this->order($request, $id);
        return response()->json([
            'order' => $order,
            'answers' => DB::table('am265_pdi_answers')->where('pdi_order_id', $id)->orderBy('id')->get(),
            'photos' => DB::table('am265_pdi_photos')->where('pdi_order_id', $id)->orderBy('id')->get(),
        ]);
    }

    public function save(Request $request, int $id)
    {
        $order = $this->order($request, $id);
        if (in_array($order->status, ['SUBMITTED', 'APPROVED'], true)) {
            abort(422, 'This PDI is submitted and locked.');
        }
        $data = $request->validate(['answers' => ['required', 'array'], 'answers.*.point_key' => ['required', 'string', 'max:80'], 'answers.*.status' => ['required', 'in:PASS,ATTENTION,FAIL,NOT_TESTED,NOT_APPLICABLE'], 'answers.*.reading' => ['nullable', 'string', 'max:240'], 'answers.*.remarks' => ['nullable', 'string', 'max:2000']]);
        DB::transaction(function () use ($data, $id, $request) {
            foreach ($data['answers'] as $answer) {
                $updated = DB::table('am265_pdi_answers')->where('pdi_order_id', $id)->where('point_key', $answer['point_key'])->update([
                    'status' => $answer['status'], 'reading' => $answer['reading'] ?? null, 'remarks' => $answer['remarks'] ?? null, 'updated_at' => now(),
                ]);
                if ($updated !== 1) {
                    throw ValidationException::withMessages(['answers' => 'Unknown PDI point: ' . $answer['point_key']]);
                }
            }
            DB::table('am265_pdi_orders')->where('id', $id)->update(['status' => 'IN_PROGRESS', 'started_at' => DB::raw('COALESCE(started_at, CURRENT_TIMESTAMP)'), 'updated_at' => now()]);
        });
        return response()->json(['ok' => true, 'message' => 'PDI answers saved.']);
    }

    public function photo(Request $request, int $id)
    {
        $order = $this->order($request, $id);
        if (in_array($order->status, ['SUBMITTED', 'APPROVED'], true)) {
            abort(422, 'This PDI is submitted and locked.');
        }
        $data = $request->validate([
            'photo' => ['required', 'file', 'image', 'max:10240'],
            'point_key' => ['nullable', 'string', 'max:80'],
            'caption' => ['nullable', 'string', 'max:240'],
        ]);
        if (!empty($data['point_key']) && !DB::table('am265_pdi_answers')->where('pdi_order_id', $id)->where('point_key', $data['point_key'])->exists()) {
            throw ValidationException::withMessages(['point_key' => 'Unknown PDI point.']);
        }
        $path = $data['photo']->store('am265-pdi/' . $id, 'public');
        $photoId = DB::table('am265_pdi_photos')->insertGetId([
            'pdi_order_id' => $id,
            'point_key' => $data['point_key'] ?? null,
            'path' => $path,
            'caption' => $data['caption'] ?? null,
            'uploaded_by' => $this->actor($request),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return response()->json(['ok' => true, 'photo_id' => $photoId, 'path' => $path, 'url' => Storage::disk('public')->url($path)]);
    }

    public function submit(Request $request, int $id)
    {
        $order = $this->order($request, $id);
        $missing = DB::table('am265_pdi_answers')->where('pdi_order_id', $id)->where('required', 1)->whereIn('status', ['NOT_TESTED', ''])->pluck('point_label')->all();
        if ($missing) {
            throw ValidationException::withMessages(['answers' => ['Complete every required point before submitting.', 'Missing: ' . implode(', ', array_slice($missing, 0, 10))]]);
        }
        DB::table('am265_pdi_orders')->where('id', $id)->update(['status' => 'SUBMITTED', 'submitted_at' => now(), 'updated_at' => now()]);
        return response()->json(['ok' => true, 'message' => 'PDI submitted for Admin Review.']);
    }
}
