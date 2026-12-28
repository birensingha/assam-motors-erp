<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ErpAuthUser;
use App\Services\Am265PdiInspectionService as Inspection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class Am265PdiInspectionController extends Controller
{
    private function actor(Request $request): ErpAuthUser
    {
        $user = $request->user();
        abort_unless($user instanceof ErpAuthUser && $user->active && ($user->isAdmin() || $user->isStaff()), 403);
        return $user;
    }

    public function show(Request $request, int $order)
    {
        $user = $this->actor($request);
        $pdi = Inspection::order($order, (int) $user->id, $user->isAdmin());
        $answers = DB::table('am265_pdi_answers')->where('pdi_order_id', $order)->orderBy('id')->get();
        $editable = in_array($pdi->status, Inspection::EDITABLE, true);
        $isAdmin = $user->isAdmin();
        return view('pdi-sale.inspection', compact('pdi', 'answers', 'editable', 'isAdmin'));
    }

    public function save(Request $request, int $order)
    {
        $user = $this->actor($request);
        $data = $request->validate(Inspection::rules() + ['action' => ['required', 'in:save,submit']]);
        Inspection::save($order, (int) $user->id, $user->isAdmin(), $data['answers'], $data['action'] === 'submit');
        return redirect()->route('erp.am265.pdi-sale.inspection', $order)
            ->with('status', $data['action'] === 'submit' ? 'Inspection submitted for Admin Review.' : 'Inspection findings saved.');
    }
}
