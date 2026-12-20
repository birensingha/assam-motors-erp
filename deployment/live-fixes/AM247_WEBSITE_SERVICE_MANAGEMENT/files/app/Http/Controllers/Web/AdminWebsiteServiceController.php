<?php
declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ErpAuthUser;
use App\Support\WebsiteServiceCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class AdminWebsiteServiceController extends Controller
{
    private function adminId(Request $request): int
    {
        $user = $request->user();
        abort_unless($user instanceof ErpAuthUser && $user->active
            && $user->isAdmin() && in_array(strtolower(trim((string) $user->role)), ['owner', 'admin'], true), 403);
        return (int) $user->getAuthIdentifier();
    }

    public function index(Request $request): View
    {
        $this->adminId($request);
        $services = DB::table('website_services')->orderBy('sort_order')->orderBy('id')->get();
        return view('dashboard.website-services', [
            'services' => $services,
            'pdi' => WebsiteServiceCatalog::pdi(),
        ]);
    }

    private function input(Request $request, bool $create): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:180'],
            'category' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:4000'],
            'price_mode' => ['required', Rule::in(['fixed', 'quote'])],
            'regular_price' => ['exclude_if:price_mode,quote', 'required', 'regex:/^\d{1,7}(?:\.\d{1,2})?$/D', 'numeric', 'min:1', 'max:1000000'],
            'booking_enabled' => ['required', 'boolean'],
            'show_in_banner' => ['required', 'boolean'],
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
            'discount_pct' => ['required', 'regex:/^\d{1,2}(?:\.\d{1,2})?$/D', 'numeric', 'min:0', 'max:99.99'],
            'offer_enabled' => ['required', 'boolean'],
            'is_visible' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
        ];
        if ($create) {
            $rules['service_key'] = [
                'required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',
                'not_in:pdi', Rule::unique('website_services', 'service_key'),
            ];
        } else {
            $rules['revision'] = ['required', 'integer', 'min:1'];
        }
        $data = $request->validate($rules);
        if ($data['price_mode'] === 'fixed') {
            $regular = WebsiteServiceCatalog::decimalToHundredths((string) $data['regular_price']);
            $discount = WebsiteServiceCatalog::decimalToHundredths((string) $data['discount_pct'], 100);
            $payable = WebsiteServiceCatalog::payable($regular, $discount, (bool) $data['offer_enabled']);
            if ($payable < 100) {
                throw ValidationException::withMessages([
                    'regular_price' => 'Final fixed booking price must be at least ₹1 after discount.',
                ]);
            }
        }
        return [
            'name' => trim($data['name']),
            'category' => trim($data['category']),
            'description' => trim((string) ($data['description'] ?? '')),
            'regular_paise' => $data['price_mode'] === 'quote'
                ? 0 : WebsiteServiceCatalog::decimalToHundredths((string) $data['regular_price']), 
            'price_mode' => $data['price_mode'],
            'booking_enabled' => (bool) $data['booking_enabled'],
            'show_in_banner' => (bool) $data['show_in_banner'],
            'discount_bps' => $data['price_mode'] === 'quote'
                ? 0 : WebsiteServiceCatalog::decimalToHundredths((string) $data['discount_pct'], 100),
            'offer_enabled' => $data['price_mode'] === 'fixed' && (bool) $data['offer_enabled'],
            'is_visible' => (bool) $data['is_visible'],
            'sort_order' => (int) $data['sort_order'],
        ] + ($create ? ['service_key' => $data['service_key']] : ['revision' => (int) $data['revision']]);
    }


    /**
     * Store only verified raster images, under a random filename. Never use user filenames.
     * Store directly in the live site's public asset directory so production cards can display it.
     */
    private function imageChanges(Request $request): array
    {
        if (!$request->hasFile('image')) {
            return $request->boolean('remove_image') ? ['image_path' => null] : [];
        }
        $file = $request->file('image');
        if (!$file || !$file->isValid()) {
            abort(422, 'Image upload failed.');
        }
        $mime = $file->getMimeType();
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($extensions[$mime]) || @getimagesize($file->getRealPath()) === false) {
            abort(422, 'Only genuine JPG, PNG or WEBP images are accepted.');
        }
        $publicRoot = dirname(base_path()) . '/public_html';
        abort_unless(is_dir($publicRoot), 503, 'Website uploads unavailable.');
        $dir = $publicRoot . '/uploads/website-services';
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            abort(503, 'Website image directory cannot be created.');
        }
        abort_if(is_link($dir), 503, 'Invalid image upload directory.');
        $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
        $file->move($dir, $filename);
        chmod($dir . '/' . $filename, 0644);
        return ['image_path' => '/uploads/website-services/' . $filename];
    }

    private function audit(int $id, string $action, int $adminId, ?array $before, array $after): void
    {
        DB::table('website_service_change_audits')->insert([
            'website_service_id' => $id,
            'action' => $action,
            'admin_id' => $adminId,
            'before_json' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after_json' => json_encode($after, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $adminId = $this->adminId($request);
        $fields = array_merge($this->input($request, true), $this->imageChanges($request));
        DB::transaction(function () use ($fields, $adminId): void {
            $values = $fields + [
                'revision' => 1, 'is_published' => false, 'is_archived' => false,
                'updated_by' => $adminId, 'created_at' => now(), 'updated_at' => now(),
            ];
            $id = (int) DB::table('website_services')->insertGetId($values);
            $this->audit($id, 'CREATE_DRAFT', $adminId, null, $values);
        });
        return back()->with('status', 'Website service draft created. Publish separately after review.');
    }

    public function update(Request $request, string $service): RedirectResponse
    {
        $adminId = $this->adminId($request);
        abort_if($service === 'pdi', 409, 'Use the existing PDI pricing control.');
        $fields = array_merge($this->input($request, false), $this->imageChanges($request));
        $expected = $fields['revision'];
        unset($fields['revision']);
        DB::transaction(function () use ($service, $adminId, $fields, $expected): void {
            $row = DB::table('website_services')->where('service_key', $service)->lockForUpdate()->first();
            abort_unless($row && !$row->is_archived, 404);
            if ((int) $row->revision !== $expected) {
                abort(409, 'Service was edited in another session. Reload before saving.');
            }
            $before = (array) $row;
            $changes = $fields + [
                'revision' => $expected + 1, 'updated_by' => $adminId, 'updated_at' => now(),
            ];
            DB::table('website_services')->where('id', $row->id)->update($changes);
            $this->audit((int) $row->id, 'UPDATE', $adminId, $before, array_merge($before, $changes));
        });
        return back()->with('status', 'Service saved. If published, the public catalog now has the new rate.');
    }

    public function publish(Request $request, string $service): RedirectResponse
    {
        $adminId = $this->adminId($request);
        abort_if($service === 'pdi', 409);
        $input = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'publish' => ['required', 'boolean'],
        ]);
        DB::transaction(function () use ($service, $adminId, $input): void {
            $row = DB::table('website_services')->where('service_key', $service)->lockForUpdate()->first();
            abort_unless($row && !$row->is_archived, 404);
            if ((int) $row->revision !== (int) $input['revision']) {
                abort(409, 'Service changed. Reload before publishing.');
            }
            if ((bool) $input['publish'] && $row->price_mode === 'fixed' && (int) $row->regular_paise < 100) {
                abort(422, 'Enter a valid fixed price before publishing.');
            }
            $next = [
                'is_published' => (bool) $input['publish'],
                'revision' => (int) $row->revision + 1,
                'updated_by' => $adminId,
                'updated_at' => now(),
            ];
            DB::table('website_services')->where('id', $row->id)->update($next);
            $this->audit((int) $row->id, $next['is_published'] ? 'PUBLISH' : 'UNPUBLISH',
                $adminId, (array) $row, array_merge((array) $row, $next));
        });
        return back()->with('status', 'Website service publishing status updated in ERP.');
    }

    public function archive(Request $request, string $service): RedirectResponse
    {
        $adminId = $this->adminId($request);
        abort_if($service === 'pdi', 409);
        $input = $request->validate(['revision' => ['required', 'integer', 'min:1']]);
        DB::transaction(function () use ($service, $adminId, $input): void {
            $row = DB::table('website_services')->where('service_key', $service)->lockForUpdate()->first();
            abort_unless($row && !$row->is_archived, 404);
            if ((int) $row->revision !== (int) $input['revision']) abort(409, 'Reload before archiving.');
            $next = [
                'is_archived' => true, 'is_published' => false,
                'revision' => (int) $row->revision + 1, 'updated_by' => $adminId, 'updated_at' => now(),
            ];
            DB::table('website_services')->where('id', $row->id)->update($next);
            $this->audit((int) $row->id, 'ARCHIVE', $adminId, (array) $row, array_merge((array) $row, $next));
        });
        return back()->with('status', 'Service archived. Historical records preserved.');
    }

    public function publicIndex(): JsonResponse
    {
        try {
            return response()->json([
                'version' => 1,
                'services' => WebsiteServiceCatalog::publicServices(),
            ])->header('Cache-Control', 'no-store, max-age=0');
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['error' => 'Website service prices temporarily unavailable'], 503)
                ->header('Cache-Control', 'no-store, max-age=0');
        }
    }
}
