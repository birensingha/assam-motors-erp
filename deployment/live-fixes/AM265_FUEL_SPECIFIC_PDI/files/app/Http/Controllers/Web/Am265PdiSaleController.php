<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ErpAuthUser;
use App\Services\Am265PdiTemplateService;
use App\Services\Am265PdiInspectionService as Inspection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class Am265PdiSaleController extends Controller
{
    private function admin(Request $request): void
    {
        $user = $request->user();
        abort_unless($user instanceof ErpAuthUser && $user->active && $user->isAdmin(), 403, 'Owner/Admin permission required.');
    }

    private function vehicle(int $id): object
    {
        foreach (['customer_vehicles', 'am_customer_vehicles', 'vehicles'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->where('id', $id)->exists()) {
                return DB::table($table)->where('id', $id)->first();
            }
        }
        abort(404, 'Customer vehicle not found.');
    }

    private function vehicleLabel(object $vehicle): string
    {
        return trim(implode(' ', array_filter([
            $vehicle->registration_no ?? $vehicle->vehicle_no ?? $vehicle->reg_no ?? null,
            $vehicle->make ?? $vehicle->brand ?? null,
            $vehicle->model ?? null,
            $vehicle->variant ?? null,
        ]))) ?: 'Vehicle #' . ($vehicle->id ?? '');
    }

    private function staffRows(): array
    {
        $erpStaff = ErpAuthUser::query()->where('active', 1)->get()->filter(static function ($person): bool {
            return $person->isStaff() && !$person->isAdmin();
        })->values()->all();
        if ($erpStaff) {
            return $erpStaff;
        }
        foreach (['users', 'staff'] as $table) {
            if (Schema::hasTable($table)) {
                return DB::table($table)->limit(300)->get()->all();
            }
        }
        return [];
    }

    private function customerRows(): array
    {
        foreach (['customers', 'am_customers', 'am_erp_customers', 'customer_master'] as $table) {
            if (!Schema::hasTable($table)) continue;
            $rows = DB::table($table)->orderByDesc('id')->limit(1000)->get();
            if ($rows->isEmpty()) continue;
            return $rows->map(function ($customer) {
                $customer->am265_label = trim((string) ($customer->name ?? $customer->customer_name ?? $customer->full_name ?? $customer->display_name ?? $customer->phone ?? ('Customer #' . $customer->id)));
                return $customer;
            })->all();
        }
        return [];
    }

    private function customerName(int $id, ?object $job = null): ?string
    {
        $fromJob = $job?->customer_name ?? $job?->customer ?? null;
        if ($fromJob) return (string) $fromJob;
        foreach (['customers', 'am_customers', 'am_erp_customers', 'customer_master'] as $table) {
            if (!Schema::hasTable($table)) continue;
            $row = DB::table($table)->where('id', $id)->first();
            if ($row) return trim((string) ($row->name ?? $row->customer_name ?? $row->full_name ?? $row->display_name ?? $row->phone ?? ('Customer #' . $id)));
        }
        return $id > 0 ? 'Customer #' . $id : null;
    }

    private function jobCardRows(): array
    {
        if (!Schema::hasTable('job_cards')) return [];
        return DB::table('job_cards')->orderByDesc('id')->limit(2000)->get()->map(function ($job) {
            $job->am265_label = trim(implode(' — ', array_filter([
                $job->job_no ?? ('JC #' . $job->id),
                $job->vehicle_reg_no ?? $job->registration_no ?? $job->vehicle_no ?? null,
                $job->customer_name ?? $job->customer ?? null,
            ])));
            $job->am265_customer_id = (int) ($job->customer_id ?? 0);
            $job->am265_vehicle_id = (int) ($job->vehicle_id ?? 0);
            $job->am265_vehicle_reg = (string) ($job->vehicle_reg_no ?? $job->registration_no ?? $job->vehicle_no ?? '');
            return $job;
        })->all();
    }

    public function index(Request $request)
    {
        $this->admin($request);
        $query = DB::table('am265_pdi_orders as p');
        if (Schema::hasTable('job_cards')) {
            $query->leftJoin('job_cards as jc', 'jc.id', '=', 'p.job_card_id')
                ->select('p.*', 'jc.job_no as linked_job_no');
        } else {
            $query->select('p.*');
        }
        $orders = $query->orderByDesc('p.id')->paginate(25);
        return view('pdi-sale.index', compact('orders'));
    }

    public function create(Request $request)
    {
        $this->admin($request);
        $customers = $this->customerRows();
        $vehicles = [];
        foreach (['customer_vehicles', 'am_customer_vehicles', 'vehicles'] as $table) {
            if (Schema::hasTable($table)) {
                $rows = DB::table($table)->orderByDesc('id')->limit(1500)->get();
                if ($rows->isEmpty()) continue;
                $vehicles = $rows->map(function ($vehicle) {
                    $vehicle->am265_label = $this->vehicleLabel($vehicle);
                    $vehicle->am265_fuel = Am265PdiTemplateService::vehicleFuel($vehicle);
                    $vehicle->am265_customer_id = Am265PdiTemplateService::vehicleCustomerId($vehicle);
                    return $vehicle;
                })->all();
                break;
            }
        }
        $jobCards = $this->jobCardRows();
        return view('pdi-sale.create', compact('customers', 'vehicles', 'jobCards'));
    }

    public function preview(Request $request)
    {
        $this->admin($request);
        $vehicle = $this->vehicle((int) $request->query('vehicle_id'));
        $fuel = Am265PdiTemplateService::vehicleFuel($vehicle);
        $code = Am265PdiTemplateService::templateCodeForFuel($fuel);
        $template = $code ? Am265PdiTemplateService::findActive($code) : null;
        return response()->json([
            'fuel' => $fuel,
            'template_code' => $code,
            'template_name' => $template?->name,
            'point_count' => $template ? count(Am265PdiTemplateService::points($template, Am265PdiTemplateService::gasEquipped($vehicle))) : 0,
            'manual_review_required' => !$template,
            'message' => $template ? 'Automatic template selected.' : 'Hybrid/unknown fuel: select an authorized template and record a reason.',
        ]);
    }

    public function store(Request $request)
    {
        $this->admin($request);
        $data = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'vehicle_id' => ['required', 'integer'],
            'job_card_id' => ['required', 'integer', 'exists:job_cards,id'],
            'source_sale_id' => ['nullable', 'integer'],
            'delivery_condition' => ['required', 'in:NEW,USED'],
            'template_override' => ['nullable', 'in:DIESEL,PETROL_CNG,EV'],
            'override_reason' => ['nullable', 'string', 'max:1000'],
            'inspector_id' => ['nullable', 'integer'],
        ]);
        $vehicle = $this->vehicle((int) $data['vehicle_id']);
        $job = DB::table('job_cards')->where('id', (int) $data['job_card_id'])->first();
        abort_unless($job, 422, 'Selected Job Card not found.');
        $vehicleCustomerId = Am265PdiTemplateService::vehicleCustomerId($vehicle);
        $jobCustomerId = (int) ($job->customer_id ?? 0);
        if ($jobCustomerId && !empty($data['customer_id']) && $jobCustomerId !== (int) $data['customer_id']) {
            throw ValidationException::withMessages(['job_card_id' => 'Selected Job Card does not belong to this customer.']);
        }
        if ($vehicleCustomerId && !empty($data['customer_id']) && $vehicleCustomerId !== (int) $data['customer_id']) {
            throw ValidationException::withMessages(['customer_id' => 'Selected vehicle does not belong to this customer.']);
        }
        $customerId = $vehicleCustomerId ?: $jobCustomerId ?: (!empty($data['customer_id']) ? (int) $data['customer_id'] : null);
        $customerName = $this->customerName((int) ($customerId ?? 0), $job);
        $fuel = Am265PdiTemplateService::vehicleFuel($vehicle);
        $automatic = Am265PdiTemplateService::templateCodeForFuel($fuel);
        $code = ($data['template_override'] ?? null) ?: $automatic;
        if (!$code) {
            throw ValidationException::withMessages(['template_override' => 'Hybrid/unknown fuel requires an authorized template override and reason.']);
        }
        if (!empty($data['template_override']) && $data['template_override'] !== $automatic && strlen(trim((string) ($data['override_reason'] ?? ''))) < 10) {
            throw ValidationException::withMessages(['override_reason' => 'Please record why the automatic fuel mapping was overridden.']);
        }
        $template = Am265PdiTemplateService::findActive($code);
        abort_unless($template, 422, 'Selected PDI template is not active.');
        if (!empty($data['inspector_id'])) {
            $inspector = ErpAuthUser::query()->whereKey($data['inspector_id'])->where('active', 1)->first();
            abort_unless($inspector && $inspector->isStaff() && !$inspector->isAdmin(), 422, 'Select an active Staff user.');
        }
        $actor = (int) $request->user()->id;

        $orderId = DB::transaction(function () use ($data, $vehicle, $customerId, $customerName, $fuel, $automatic, $code, $template, $actor) {
            $orderNo = 'PDI-' . now()->format('ymdHis') . '-' . strtoupper(Str::random(4));
            $id = DB::table('am265_pdi_orders')->insertGetId([
                'order_no' => $orderNo,
                'customer_id' => $customerId,
                'customer_name_snapshot' => $customerName,
                'vehicle_id' => $vehicle->id,
                'job_card_id' => (int) $data['job_card_id'],
                'source_sale_id' => $data['source_sale_id'] ?? null,
                'delivery_condition' => $data['delivery_condition'],
                'template_id' => $template->id,
                'template_code' => $code,
                'template_version' => $template->version,
                'vehicle_fuel_snapshot' => $fuel,
                'vehicle_label_snapshot' => $this->vehicleLabel($vehicle),
                'transmission_snapshot' => $vehicle->transmission ?? $vehicle->transmission_type ?? null,
                'override_reason' => ($data['template_override'] ?? null) && $automatic !== $code ? $data['override_reason'] : null,
                'override_by' => ($data['template_override'] ?? null) && $automatic !== $code ? $actor : null,
                'override_at' => ($data['template_override'] ?? null) && $automatic !== $code ? now() : null,
                'status' => $data['inspector_id'] ?? null ? 'ASSIGNED' : 'DRAFT',
                'inspector_id' => $data['inspector_id'] ?? null,
                'created_by' => $actor,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $points = Am265PdiTemplateService::points($template, Am265PdiTemplateService::gasEquipped($vehicle));
            $rows = [];
            foreach ($points as $point) {
                $rows[] = [
                    'pdi_order_id' => $id,
                    'point_key' => $point['key'], 'point_label' => $point['label'],
                    'category' => $point['category'] ?? null, 'required' => $point['required'] ?? true,
                    'status' => 'NOT_TESTED', 'point_snapshot' => json_encode($point, JSON_UNESCAPED_UNICODE),
                    'created_at' => now(), 'updated_at' => now(),
                ];
            }
            DB::table('am265_pdi_answers')->insert($rows);
            DB::table('am265_pdi_template_audit')->insert([
                'pdi_order_id' => $id, 'event' => $automatic === $code ? 'AUTO_SELECTED' : 'OVERRIDE_SELECTED',
                'from_template_code' => $automatic, 'to_template_code' => $code,
                'reason' => ($data['template_override'] ?? null) ? ($data['override_reason'] ?? null) : 'Fuel-based automatic selection',
                'actor_id' => $actor, 'context_json' => json_encode(['fuel' => $fuel]), 'created_at' => now(),
            ]);
            return $id;
        });
        return redirect()->route('erp.am265.pdi-sale.show', $orderId)->with('status', 'PDI Sale order created with automatic checklist.');
    }

    public function show(Request $request, int $order)
    {
        $this->admin($request);
        $pdi = DB::table('am265_pdi_orders')->where('id', $order)->first();
        abort_unless($pdi, 404);
        $answers = DB::table('am265_pdi_answers')->where('pdi_order_id', $order)->orderBy('id')->get();
        $jobCard = Schema::hasTable('job_cards') && $pdi->job_card_id
            ? DB::table('job_cards')->where('id', $pdi->job_card_id)->first()
            : null;
        $staff = $this->staffRows();
        return view('pdi-sale.show', compact('pdi', 'answers', 'staff', 'jobCard'));
    }

    public function assign(Request $request, int $order)
    {
        $this->admin($request);
        $data = $request->validate(['inspector_id' => ['required', 'integer']]);
        $staff = ErpAuthUser::query()->whereKey($data['inspector_id'])->where('active', 1)->first();
        abort_unless($staff && $staff->isStaff() && !$staff->isAdmin(), 422, 'Select an active Staff user.');
        DB::transaction(function () use ($data, $order, $request) {
            $pdi = Inspection::order($order, (int) $request->user()->id, true, true);
            abort_unless(in_array($pdi->status, Inspection::EDITABLE, true), 422, 'Submitted and reviewed PDI reports cannot be reassigned.');
            DB::table('am265_pdi_orders')->where('id', $order)->update([
                'inspector_id' => $data['inspector_id'],
                'status' => $pdi->started_at ? 'IN_PROGRESS' : 'ASSIGNED', 'updated_at' => now(),
            ]);
        });
        return back()->with('status', 'Staff inspector assigned.');
    }

    public function review(Request $request, int $order)
    {
        $this->admin($request);
        $data = $request->validate([
            'decision' => ['required', 'in:APPROVED,REJECTED,NEEDS_ATTENTION'],
            'review_notes' => ['nullable', 'string', 'max:3000'],
            'recommendation' => ['nullable', 'in:READY_FOR_DELIVERY,DELIVERY_WITH_ATTENTION,HOLD_FOR_REPAIR,NOT_RECOMMENDED'],
        ]);
        DB::transaction(function () use ($data, $order, $request) {
            $actor = (int) $request->user()->id;
            $pdi = Inspection::order($order, $actor, true, true);
            abort_if($pdi->status !== 'SUBMITTED', 422, 'Submit the PDI before Admin Review.');
            $answers = DB::table('am265_pdi_answers')->where('pdi_order_id', $order)->get()->all();
            if ($data['decision'] === 'APPROVED' && ($errors = Inspection::submissionErrors($answers, $pdi->template_code))) {
                throw ValidationException::withMessages(['decision' => $errors]);
            }
            if (($data['recommendation'] ?? null) === 'READY_FOR_DELIVERY' && ($data['decision'] !== 'APPROVED' || !Inspection::readyForDelivery($answers))) {
                throw ValidationException::withMessages(['recommendation' => 'Ready for delivery requires approval and no failed, attention or untested points.']);
            }
            DB::table('am265_pdi_orders')->where('id', $order)->update([
                'status' => $data['decision'] === 'APPROVED' ? 'APPROVED' : ($data['decision'] === 'REJECTED' ? 'REJECTED' : 'UNDER_REVIEW'),
                'reviewed_by' => $actor, 'reviewed_at' => now(), 'review_notes' => $data['review_notes'] ?? null,
                'recommendation' => $data['recommendation'] ?? null, 'updated_at' => now(),
            ]);
            DB::table('am265_pdi_template_audit')->insert([
                'pdi_order_id' => $order, 'event' => 'ADMIN_' . $data['decision'],
                'actor_id' => $actor, 'reason' => $data['review_notes'] ?? null, 'created_at' => now(),
            ]);
        });
        return back()->with('status', 'Admin review saved.');
    }

    public function print(Request $request, int $order)
    {
        $this->admin($request);
        $pdi = DB::table('am265_pdi_orders')->where('id', $order)->first();
        abort_unless($pdi, 404);
        $answers = DB::table('am265_pdi_answers')->where('pdi_order_id', $order)->orderBy('id')->get();
        $photos = Schema::hasTable('am265_pdi_photos') ? DB::table('am265_pdi_photos')->where('pdi_order_id', $order)->get() : collect();
        $jobCard = Schema::hasTable('job_cards') && $pdi->job_card_id ? DB::table('job_cards')->where('id', $pdi->job_card_id)->first() : null;
        $data = compact('pdi', 'answers', 'photos', 'jobCard');
        if (class_exists('Barryvdh\\DomPDF\\Facade\\Pdf')) {
            $pdf = app('dompdf.wrapper')->loadView('pdi-sale.print', $data)->setPaper('a4');
            $hash = hash('sha256', $pdf->output());
            DB::table('am265_pdi_orders')->where('id', $order)->update(['report_hash' => $hash, 'updated_at' => now()]);
            return $pdf->download(($pdi->order_no ?? 'PDI') . '.pdf');
        }
        return response()->view('pdi-sale.print', $data)->header('Content-Disposition', 'inline; filename="' . ($pdi->order_no ?? 'PDI') . '.html"');
    }
}
