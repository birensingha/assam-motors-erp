<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('am265_pdi_templates')) {
            Schema::create('am265_pdi_templates', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->string('code', 30)->unique();
                $t->string('name', 120);
                $t->string('fuel_group', 30);
                $t->unsignedInteger('version')->default(1);
                $t->boolean('is_active')->default(true);
                $t->json('checklist_json');
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('am265_pdi_orders')) {
            Schema::create('am265_pdi_orders', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->string('order_no', 40)->unique();
                $t->unsignedBigInteger('customer_id')->nullable();
                $t->unsignedBigInteger('vehicle_id')->nullable();
                $t->unsignedBigInteger('source_sale_id')->nullable();
                $t->enum('delivery_condition', ['NEW', 'USED']);
                $t->unsignedBigInteger('template_id');
                $t->string('template_code', 30);
                $t->unsignedInteger('template_version');
                $t->string('vehicle_fuel_snapshot', 30);
                $t->string('vehicle_label_snapshot', 240)->nullable();
                $t->string('transmission_snapshot', 40)->nullable();
                $t->text('override_reason')->nullable();
                $t->unsignedBigInteger('override_by')->nullable();
                $t->timestamp('override_at')->nullable();
                $t->string('status', 25)->default('DRAFT');
                $t->unsignedBigInteger('inspector_id')->nullable();
                $t->timestamp('started_at')->nullable();
                $t->timestamp('submitted_at')->nullable();
                $t->unsignedBigInteger('reviewed_by')->nullable();
                $t->timestamp('reviewed_at')->nullable();
                $t->text('review_notes')->nullable();
                $t->string('recommendation', 30)->nullable();
                $t->char('report_hash', 64)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['vehicle_id', 'status']);
                $t->index(['customer_id', 'created_at']);
            });
        }
        if (!Schema::hasTable('am265_pdi_answers')) {
            Schema::create('am265_pdi_answers', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('pdi_order_id');
                $t->string('point_key', 80);
                $t->string('point_label', 240);
                $t->string('category', 100)->nullable();
                $t->boolean('required')->default(true);
                $t->string('status', 25)->default('NOT_TESTED');
                $t->string('reading', 240)->nullable();
                $t->text('remarks')->nullable();
                $t->json('point_snapshot')->nullable();
                $t->timestamps();
                $t->unique(['pdi_order_id', 'point_key']);
                $t->index(['pdi_order_id', 'status']);
            });
        }
        if (!Schema::hasTable('am265_pdi_photos')) {
            Schema::create('am265_pdi_photos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('pdi_order_id');
                $t->string('point_key', 80)->nullable();
                $t->string('path', 500);
                $t->string('caption', 240)->nullable();
                $t->unsignedBigInteger('uploaded_by')->nullable();
                $t->timestamps();
                $t->index(['pdi_order_id', 'point_key']);
            });
        }
        if (!Schema::hasTable('am265_pdi_template_audit')) {
            Schema::create('am265_pdi_template_audit', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('pdi_order_id');
                $t->string('event', 40);
                $t->string('from_template_code', 30)->nullable();
                $t->string('to_template_code', 30)->nullable();
                $t->text('reason')->nullable();
                $t->unsignedBigInteger('actor_id')->nullable();
                $t->json('context_json')->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->index(['pdi_order_id', 'created_at']);
            });
        }

        $templates = self::templates();
        foreach ($templates as $template) {
            if (!DB::table('am265_pdi_templates')->where('code', $template['code'])->exists()) {
                DB::table('am265_pdi_templates')->insert(array_merge($template, [
                    'created_at' => now(), 'updated_at' => now(),
                ]));
            }
        }
    }

    private static function point(string $key, string $label, string $category, bool $required = true, ?string $condition = null): array
    {
        return array_filter([
            'key' => $key, 'label' => $label, 'category' => $category,
            'required' => $required, 'condition' => $condition,
        ], static fn ($v) => $v !== null);
    }

    private static function templates(): array
    {
        $diesel = [
            self::point('documents_identity', 'VIN, registration, model and delivery documents', 'Identity & Documents'),
            self::point('body_panels', 'Body panels, paint, dents, scratches and rust', 'Body & Exterior'),
            self::point('glass_lamps', 'Glass, mirrors, lamps and indicators', 'Body & Exterior'),
            self::point('tyres_wheels', 'Tyres, wheels, spare wheel and tools', 'Tyres, Brakes & Ride'),
            self::point('underbody_chassis', 'Underbody, chassis and visible leakage', 'Body & Exterior'),
            self::point('interior_trim', 'Interior trim, seats, dashboard and controls', 'Cabin & Comfort'),
            self::point('seatbelts_airbags', 'Seat belts, airbags and warning lamps', 'Safety'),
            self::point('ac_heater', 'Air-conditioning, heater and blower', 'Cabin & Comfort'),
            self::point('battery_charging', '12V battery, terminals and charging voltage', 'Electrical'),
            self::point('lighting_controls', 'Wipers, horn, switches and electrical accessories', 'Electrical'),
            self::point('engine_oil', 'Engine oil level, quality and leaks', 'Diesel Engine'),
            self::point('coolant', 'Coolant level, hoses and cooling system leaks', 'Diesel Engine'),
            self::point('common_rail', 'Common-rail fuel system and high-pressure leakage signs', 'Diesel Engine'),
            self::point('injectors', 'Injector correction/noise/smoke observations', 'Diesel Engine'),
            self::point('turbo', 'Turbocharger boost response, hoses and oil seepage', 'Diesel Engine'),
            self::point('glow_system', 'Glow plugs, preheat operation and cold start', 'Diesel Engine'),
            self::point('egr', 'EGR operation and carbon/leak symptoms', 'Emissions'),
            self::point('dpf', 'DPF loading/regeneration evidence where fitted', 'Emissions', false),
            self::point('scr_adblue', 'SCR/AdBlue system where fitted', 'Emissions', false),
            self::point('exhaust_smoke', 'Exhaust smoke, odour and abnormal noise', 'Emissions'),
            self::point('engine_mounts', 'Engine mounts and abnormal vibration', 'Diesel Engine'),
            self::point('pickup_acceleration', 'Pickup and acceleration under load', 'Road Test'),
            self::point('gearbox', 'Gearbox operation and gear engagement', 'Transmission'),
            self::point('clutch', 'Clutch pedal, bite point, slip and judder', 'Transmission', false),
            self::point('automatic_transmission', 'Automatic/AMT/CVT shifting where fitted', 'Transmission', false),
            self::point('driveshaft', 'Driveshafts, CV joints and differential noise', 'Transmission'),
            self::point('brake_pedal', 'Brake pedal, braking balance and ABS', 'Brakes'),
            self::point('steering', 'Steering play, alignment and power assistance', 'Steering'),
            self::point('suspension', 'Suspension, shocks, bushes and wheel bearings', 'Suspension'),
            self::point('diagnostic_scan', 'Diagnostic scan and stored fault codes', 'Diagnostics'),
            self::point('road_test', 'Road test: noise, vibration, braking and handling', 'Road Test'),
        ];
        $petrolCng = [
            self::point('documents_identity', 'VIN, registration, model and delivery documents', 'Identity & Documents'),
            self::point('body_panels', 'Body panels, paint, dents, scratches and rust', 'Body & Exterior'),
            self::point('glass_lamps', 'Glass, mirrors, lamps and indicators', 'Body & Exterior'),
            self::point('tyres_wheels', 'Tyres, wheels, spare wheel and tools', 'Tyres, Brakes & Ride'),
            self::point('underbody_chassis', 'Underbody, chassis and visible leakage', 'Body & Exterior'),
            self::point('interior_trim', 'Interior trim, seats, dashboard and controls', 'Cabin & Comfort'),
            self::point('seatbelts_airbags', 'Seat belts, airbags and warning lamps', 'Safety'),
            self::point('ac_heater', 'Air-conditioning, heater and blower', 'Cabin & Comfort'),
            self::point('battery_charging', '12V battery, terminals and charging voltage', 'Electrical'),
            self::point('lighting_controls', 'Wipers, horn, switches and electrical accessories', 'Electrical'),
            self::point('engine_oil', 'Engine oil level, quality and leaks', 'Petrol Engine'),
            self::point('coolant', 'Coolant level, hoses and cooling system leaks', 'Petrol Engine'),
            self::point('ignition', 'Spark plugs, coils and ignition quality', 'Petrol Engine'),
            self::point('fuel_system', 'Fuel pump, injectors and fuel leakage signs', 'Petrol Engine'),
            self::point('throttle_idle', 'Throttle response, idle stability and misfire', 'Petrol Engine'),
            self::point('emissions_catalyst', 'Emission readings and catalytic converter evidence', 'Emissions'),
            self::point('gas_tank_cylinder', 'CNG/LPG tank or cylinder condition and mounting', 'CNG/LPG', true, 'gas_only'),
            self::point('gas_certificate', 'CNG/LPG certificate, installation approval and expiry', 'CNG/LPG', true, 'gas_only'),
            self::point('gas_regulator', 'Gas regulator, shut-off valve and pressure evidence', 'CNG/LPG', true, 'gas_only'),
            self::point('gas_piping_leak', 'Gas piping, joints and leak-test evidence', 'CNG/LPG', true, 'gas_only'),
            self::point('engine_mounts', 'Engine mounts and abnormal vibration', 'Petrol Engine'),
            self::point('pickup_acceleration', 'Pickup and acceleration under load', 'Road Test'),
            self::point('gearbox', 'Gearbox operation and gear engagement', 'Transmission'),
            self::point('clutch', 'Clutch pedal, bite point, slip and judder', 'Transmission', false),
            self::point('automatic_transmission', 'Automatic/AMT/CVT shifting where fitted', 'Transmission', false),
            self::point('driveshaft', 'Driveshafts, CV joints and differential noise', 'Transmission'),
            self::point('brake_pedal', 'Brake pedal, braking balance and ABS', 'Brakes'),
            self::point('steering', 'Steering play, alignment and power assistance', 'Steering'),
            self::point('suspension', 'Suspension, shocks, bushes and wheel bearings', 'Suspension'),
            self::point('diagnostic_scan', 'Diagnostic scan and stored fault codes', 'Diagnostics'),
            self::point('road_test', 'Road test: noise, vibration, braking and handling', 'Road Test'),
        ];
        $evLabels = [
            ['identity_documents', 'VIN, registration, variant and delivery documents', 'Identity & Documents'],
            ['body_panels', 'Body panels, paint, dents, scratches and rust', 'Body & Exterior'],
            ['glass_lamps', 'Glass, mirrors, lamps and indicators', 'Body & Exterior'],
            ['tyres_wheels', 'Tyres, wheels, spare wheel and tools', 'Tyres, Brakes & Ride'],
            ['underbody', 'Underbody, chassis and visible leakage', 'Body & Exterior'],
            ['interior_controls', 'Interior trim, seats, dashboard and controls', 'Cabin & Comfort'],
            ['seatbelts_airbags', 'Seat belts, airbags and warning lamps', 'Safety'],
            ['ac_heater', 'Air-conditioning, heater and blower', 'Cabin & Comfort'],
            ['12v_battery', '12V battery condition and terminals', 'Low Voltage Electrical'],
            ['12v_charging', '12V charging/DC-DC converter operation', 'Low Voltage Electrical'],
            ['hv_warning_labels', 'HV warning labels, covers and safety markings', 'HV Safety'],
            ['hv_cables_connectors', 'High-voltage cables, connectors and insulation condition', 'HV Safety'],
            ['service_disconnect', 'Service disconnect and interlock condition', 'HV Safety'],
            ['isolation_test', 'HV isolation test recorded by qualified person', 'HV Safety'],
            ['battery_pack_visual', 'Battery pack casing, mounts and visible damage', 'Battery & BMS'],
            ['battery_soc', 'State of charge (SOC) reading if measurable', 'Battery & BMS'],
            ['battery_soh', 'State of health (SOH) reading if measurable', 'Battery & BMS'],
            ['battery_balance', 'Cell/module balance or BMS imbalance evidence', 'Battery & BMS'],
            ['battery_faults', 'Battery/BMS stored faults and warning history', 'Battery & BMS'],
            ['battery_thermal', 'Battery temperature and thermal event evidence', 'Battery & BMS'],
            ['thermal_cooling', 'Battery/motor/inverter cooling system and leaks', 'Thermal Management'],
            ['charging_port', 'Charging port, pins, seal and locking mechanism', 'Charging'),
            ['ac_charging', 'AC charging test and charge initiation', 'Charging'),
            ['dc_fast_charging', 'DC fast-charging test where supported', 'Charging', false],
            ['charger_cable', 'Portable charger/cable/adapter condition', 'Charging'),
            ['charge_time', 'Observed charging time/rate recorded without estimation', 'Charging'),
            ['inverter', 'Inverter operation and diagnostic evidence', 'Power Electronics'),
            ['motor', 'Traction motor noise, response and diagnostic evidence', 'Power Electronics'),
            ['reduction_gear', 'Reduction gearbox/transaxle operation and leaks', 'Transmission'),
            ['regen_braking', 'Regenerative braking response and settings', 'Brakes'),
            ['brake_pedal', 'Friction brake pedal, braking balance and ABS', 'Brakes'),
            ['parking_brake', 'Electronic/mechanical parking brake operation', 'Brakes'),
            ['steering', 'Steering play, alignment and power assistance', 'Steering'),
            ['suspension', 'Suspension, shocks, bushes and wheel bearings', 'Suspension'),
            ['pickup_acceleration', 'Pickup and acceleration under load', 'Road Test'),
            ['drive_modes', 'Drive modes, creep and one-pedal functions', 'Road Test'),
            ['reverse_operation', 'Reverse operation and camera/sensor assistance', 'Road Test'),
            ['adas_sensors', 'ADAS/camera/radar sensors and warnings where fitted', 'Safety', false],
            ['abs_esc', 'ABS, ESC and traction-control operation', 'Safety'),
            ['airbags', 'Airbag system scan and warning lamps', 'Safety'),
            ['diagnostic_scan', 'Full diagnostic scan with no manufactured values', 'Diagnostics'),
            ['software_updates', 'Vehicle software/firmware update status', 'Diagnostics'),
            ['warning_messages', 'Dashboard warning messages and event logs', 'Diagnostics'),
            ['lights_wipers_horn', 'Lights, wipers, horn and electrical accessories', 'Electrical'),
            ['infotainment', 'Infotainment, display, Bluetooth and controls', 'Electrical'),
            ['windows_locks', 'Windows, central locking and key functions', 'Electrical'),
            ['charging_safety', 'Charging safety interlocks and emergency release', 'HV Safety'),
            ['road_noise_vibration', 'Road-test noise, vibration and harshness', 'Road Test'),
            ['road_handling', 'Road-test handling, steering and stability', 'Road Test'),
            ['road_braking', 'Road-test braking and regenerative blending', 'Road Test'),
        ];
        $ev = array_map(static fn ($row, $i) => self::point($row[0], $row[1], $row[2], $row[3] ?? true), $evLabels, array_keys($evLabels));

        return [
            ['code' => 'DIESEL', 'name' => 'Diesel Vehicle PDI', 'fuel_group' => 'DIESEL', 'version' => 1, 'is_active' => 1, 'checklist_json' => json_encode($diesel, JSON_UNESCAPED_UNICODE)],
            ['code' => 'PETROL_CNG', 'name' => 'Petrol / CNG Vehicle PDI', 'fuel_group' => 'PETROL_CNG', 'version' => 1, 'is_active' => 1, 'checklist_json' => json_encode($petrolCng, JSON_UNESCAPED_UNICODE)],
            ['code' => 'EV', 'name' => 'Electric Vehicle PDI', 'fuel_group' => 'EV', 'version' => 1, 'is_active' => 1, 'checklist_json' => json_encode($ev, JSON_UNESCAPED_UNICODE)],
        ];
    }

    public function down(): void
    {
        // Deliberately retain PDI sale evidence and reports. Removal requires audited archival.
    }
};
