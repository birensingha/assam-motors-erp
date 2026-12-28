<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ErpAuthUser;
use App\Services\Am265PdiInspectionService as Inspection;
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
            'editable' => in_array($order->status, Inspection::EDITABLE, true),
            'web_inspection_url' => route('erp.am265.pdi-sale.inspection', $id),
            'answers' => DB::table('am265_pdi_answers')->where('pdi_order_id', $id)->orderBy('id')->get(),
            'photos' => DB::table('am265_pdi_photos')->where('pdi_order_id', $id)->orderBy('id')->get(),
        ]);
    }

    public function save(Request $request, int $id)
    {
        $actor = $this->actor($request);
        $data = $request->validate(Inspection::rules());
        Inspection::save($id, $actor, false, $data['answers']);
        return response()->json(['ok' => true, 'message' => 'PDI answers saved.']);
    }

    public function photo(Request $request, int $id)
    {
        $order = $this->order($request, $id);
        if (!in_array($order->status, Inspection::EDITABLE, true)) {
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
        $actor = $this->actor($request);
        $path = null;
        try {
            $photoId = DB::transaction(function () use ($id, $actor, $data, &$path) {
                $locked = Inspection::order($id, $actor, false, true);
                abort_unless(in_array($locked->status, Inspection::EDITABLE, true), 422, 'This PDI is locked.');
                $path = $data['photo']->store('am265-pdi/' . $id, 'public');
                return DB::table('am265_pdi_photos')->insertGetId([
                    'pdi_order_id' => $id, 'point_key' => $data['point_key'] ?? null,
                    'path' => $path, 'caption' => $data['caption'] ?? null, 'uploaded_by' => $actor,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            });
        } catch (\Throwable $error) {
            if ($path) Storage::disk('public')->delete($path);
            throw $error;
        }
        return response()->json(['ok' => true, 'photo_id' => $photoId, 'path' => $path, 'url' => Storage::disk('public')->url($path)]);
    }

    public function submit(Request $request, int $id)
    {
        Inspection::save($id, $this->actor($request), false, [], true);
        return response()->json(['ok' => true, 'message' => 'PDI submitted for Admin Review.']);
    }
}
