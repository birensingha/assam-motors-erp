<?php
declare(strict_types=1);
namespace App\Http\Controllers\Web;
use App\Http\Controllers\Controller;
use App\Support\WebsitePdiPricing;
use Illuminate\Http\Request;

final class AdminWebsitePdiPricingController extends Controller
{
    private function authorizeAdmin(Request $request): void {
        $u=$request->user();
        abort_unless($u instanceof \App\Models\ErpAuthUser && $u->active && $u->isAdmin() && in_array(strtolower(trim((string)$u->role)),['admin','owner'],true),403);
    }
    public function index(Request $request) {
        $this->authorizeAdmin($request);
        return view('dashboard.website-pdi-pricing',['rate'=>WebsitePdiPricing::forApp()->read()]);
    }
    public function update(Request $request) {
        $this->authorizeAdmin($request);
        $data=$request->validate([
            'regular_price'=>['required','regex:/^\d{1,7}(\.\d{1,2})?$/','numeric','min:1','max:1000000'],
            'discount'=>['required','regex:/^\d{1,2}(\.\d{1,2})?$/','numeric','min:0','max:99.99'],
            'offer_enabled'=>['required','boolean'], 'revision'=>['required','integer','min:0']
        ]);
        try {
            WebsitePdiPricing::forApp()->save(WebsitePdiPricing::parseDecimal((string)$data['regular_price']),
                WebsitePdiPricing::parseDecimal((string)$data['discount']), (bool)$data['offer_enabled'],
                (int)$request->user()->getAuthIdentifier(),(int)$data['revision']);
        } catch (\DomainException|\InvalidArgumentException $e) {
            return back()->withErrors(['pricing'=>$e->getMessage()])->withInput();
        }
        return redirect()->route('erp.website-pdi-pricing.index')->with('status','PDI website pricing saved. New bookings use this price.');
    }
}
