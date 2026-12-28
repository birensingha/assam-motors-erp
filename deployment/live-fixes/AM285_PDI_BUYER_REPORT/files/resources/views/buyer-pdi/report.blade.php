@extends('layouts.erp')
@section('title', 'Buyer PDI & Valuation Report | Assam Motors')
@section('topbar_title', 'Buyer PDI & Valuation Report')
@section('content')
{{-- AM285_BUYER_PDI_REPORT: No photos printed; approved snapshots immutable. --}}
<style>
.am285{font-family:inherit;color:#18334e;max-width:1240px;margin:auto;font-size:13px}
.am285-head,.am285-row{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.am285-head h1{font-size:24px;font-weight:850;margin:0;color:#153a5e;letter-spacing:-.02em}
.am285-sub{color:#667d91;font-size:11px;margin:5px 0}
.am285-btn{display:inline-flex;align-items:center;justify-content:center;border:1px solid #a9c1d5;background:#eff6fb;border-radius:7px;color:#174a73;padding:10px 12px;font-size:12px;font-weight:800;text-decoration:none;cursor:pointer;min-height:37px}
.am285-btn.primary{color:#fff;background:#174c7b;border-color:#174c7b}
.am285-btn.positive{background:#176a54;color:white;border-color:#176a54}
.am285-btn:disabled{opacity:.45}
.am285-actions{display:flex;gap:7px;flex-wrap:wrap}
.am285-banner{background:#f3f8fc;border:1px solid #d1e0ed;border-radius:9px;padding:12px 15px;margin:13px 0;font-size:12px}
.am285-warning{background:#fff9eb;border-color:#ead39b;color:#815922}
.am285-card{background:#fff;border:1px solid #d8e4ee;border-radius:11px;padding:18px;margin-top:13px;box-shadow:0 1px 6px #102b4308}
.am285-report{max-width:960px;margin:18px auto;color:#173954;box-shadow:0 8px 32px #142e4718}
.am285-brand{border-bottom:3px solid #123f63;padding-bottom:13px;display:flex;align-items:flex-start;justify-content:space-between;gap:12px}
.am285-logo{font-size:20px;font-weight:900;letter-spacing:1px}
.am285-brand small{display:block;font-size:10px;color:#5a7186;line-height:1.65}
.am285-brand h2{margin:0;font-size:20px;text-align:right}
.am285-badge{display:inline-flex;align-items:center;padding:5px 9px;border-radius:5px;font-size:10px;font-weight:850;letter-spacing:.04em;background:#e8f2fb;color:#205077}
.am285-badge.approved{background:#e5f5ee;color:#176649}
.am285-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px}
.am285-metric{background:#f5f9fc;border:1px solid #dce6ee;border-radius:7px;padding:11px}
.am285-metric label{display:block;font-size:10px;color:#5b7183;font-weight:750;text-transform:uppercase;margin-bottom:4px}
.am285-metric strong{font-size:15px;color:#163b60;line-height:1.35}
.am285-metric small{display:block;color:#58758d;margin-top:4px}
.am285-score{font-size:42px;color:#12486f;font-weight:900;letter-spacing:-2px}
.am285-bar{height:7px;background:#d8e7f3;border-radius:5px;overflow:hidden;margin:7px 0}
.am285-bar>i{display:block;height:100%;background:#1879ad;border-radius:5px}
.am285-section{margin:17px 0 8px;font-size:13px;font-weight:900;color:#164465;text-transform:uppercase;letter-spacing:.06em;padding-bottom:5px;border-bottom:1px solid #bfcfdd}
.am285-table{width:100%;border-collapse:collapse;font-size:11px}
.am285-table th,.am285-table td{padding:8px 7px;text-align:left;border-bottom:1px solid #e1e9f0;vertical-align:top}
.am285-table th{color:#30556f;background:#edf4f9;font-size:10px;text-transform:uppercase}
.am285-table .num{text-align:right;font-variant-numeric:tabular-nums}
.am285-status{font-weight:850;font-size:10px}
.am285-status.good{color:#186c4a}
.am285-status.fair{color:#9a6721}
.am285-status.poor{color:#a42e2e}
.am285-status.not_tested{color:#63788a}
.am285-fieldgrid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}
.am285-field{display:grid;gap:4px;font-size:11px;font-weight:750;color:#49657a;min-width:0}
.am285-field input,.am285-field select,.am285-field textarea{font:inherit;font-size:12px;color:#143a5b;box-sizing:border-box;width:100%;border:1px solid #b8cddb;border-radius:6px;background:white;padding:9px;min-width:0}
.am285-field textarea{resize:vertical;min-height:74px}
.am285-field.wide{grid-column:span 3}
.am285-foot{border-top:1px solid #b4c8d8;padding-top:8px;color:#526d82;font-size:10px;margin-top:15px;line-height:1.6}
.am285-sign{display:flex;justify-content:space-between;gap:15px;padding-top:15px}
.am285-sign span{min-width:170px;text-align:center;border-top:1px solid #6b8397;font-size:10px;padding-top:5px}
.am285-page-break{page-break-before:always;break-before:page}
.am285-tip{font-size:11px;color:#667b8a}
.am285-valuation{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.am285-valuation>div{background:#f4f9fc;border:1px solid #d1e3ef;border-radius:8px;padding:13px}
.am285-valuation strong{font-size:21px;color:#133d62;display:block;margin-top:6px}
/* AM285_POWERTRAIN_PDI_UI_V1 */
.am285-powertrain{border:1px solid #cbdce8;border-radius:9px;padding:13px;background:#f8fbfd}
.am285-powertrain-head{display:grid;grid-template-columns:minmax(0,2fr) minmax(220px,1fr);gap:12px;align-items:end;margin-bottom:11px}
.am285-powertrain-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px}
.am285-powertrain-card{background:#fff;border:1px solid #d9e5ed;border-radius:8px;padding:10px;display:grid;grid-template-columns:1fr;gap:6px}
.am285-powertrain-card[hidden]{display:none!important}
.am285-powertrain-title{display:flex;align-items:flex-start;justify-content:space-between;gap:6px;color:#173e5f;font-size:11px}
.am285-powertrain-badge{font-size:8px;font-weight:850;letter-spacing:.04em;border-radius:20px;padding:3px 6px;background:#e8f1f7;color:#40657d;white-space:nowrap}
.am285-powertrain-card select,.am285-powertrain-card input{width:100%;box-sizing:border-box;border:1px solid #b8cddb;border-radius:6px;background:#fff;color:#143a5b;padding:8px;font:inherit;font-size:11px}
.am285-powertrain-note.required{border-color:#d18a42;background:#fffaf2}
@media(max-width:900px){.am285-powertrain-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
/* AM285_VEHICLE_HEALTH_VISUAL_V1 */
.am285-vehicle-health{--health:#657b8d;--health-soft:#edf2f6;display:grid;grid-template-columns:minmax(0,1fr) 190px;gap:18px;align-items:center;background:linear-gradient(135deg,#f8fbfd,var(--health-soft));border:1px solid #d6e3ec;border-left:6px solid var(--health);border-radius:11px;padding:15px 18px;margin:8px 0 12px}
.am285-vehicle-health.good{--health:#11845e;--health-soft:#e8f7f1}
.am285-vehicle-health.fair{--health:#b87908;--health-soft:#fff5dd}
.am285-vehicle-health.poor{--health:#c83a3a;--health-soft:#fff0f0}
.am285-car-visual{min-width:0;color:var(--health)}
.am285-car-visual svg{display:block;width:100%;height:auto;max-height:165px}
.am285-car-label{font-size:11px;color:#536d80;font-weight:750;text-align:center;margin-top:3px}
.am285-health-summary{text-align:center}
.am285-health-ring{width:112px;height:112px;margin:auto;border-radius:50%;display:grid;place-items:center;background:conic-gradient(var(--health) calc(var(--score)*1%),#dce6ed 0);position:relative}
.am285-health-ring:before{content:"";position:absolute;inset:10px;border-radius:50%;background:#fff}
.am285-health-ring strong{position:relative;z-index:1;font-size:27px;color:var(--health);line-height:1}
.am285-health-caption{font-size:10px;font-weight:850;color:#526c80;text-transform:uppercase;letter-spacing:.06em;margin-top:7px}
.am285-health-legend{display:flex;justify-content:center;gap:9px;flex-wrap:wrap;margin-top:9px;font-size:9px;font-weight:800;color:#536a7d}
.am285-health-legend span{display:inline-flex;align-items:center;gap:4px}
.am285-health-legend i{width:8px;height:8px;border-radius:50%;display:inline-block}
.am285-health-legend .g{background:#11845e}.am285-health-legend .a{background:#b87908}.am285-health-legend .r{background:#c83a3a}
.am285-score.good{color:#11845e}.am285-score.fair{color:#b87908}.am285-score.poor{color:#c83a3a}
.am285-bar.good>i{background:#11845e}.am285-bar.fair>i{background:#b87908}.am285-bar.poor>i{background:#c83a3a}
@media(max-width:680px){.am285-powertrain-head,.am285-powertrain-grid{grid-template-columns:1fr}}
@media(max-width:680px){.am285-vehicle-health{grid-template-columns:1fr}.am285-health-summary{display:grid;place-items:center}.am285-health-ring{width:102px;height:102px}}
@media(max-width:680px){.am285-grid,.am285-fieldgrid{grid-template-columns:1fr 1fr}.am285-field.wide{grid-column:span 2}.am285-brand h2{font-size:15px}.am285-head h1{font-size:20px}.am285-valuation{grid-template-columns:1fr}}
@media print{
 @page{size:A4 portrait;margin:11mm 12mm}
 html,body{background:#fff!important}
 .am285-no-print,.am285-editor,.am285-head,.am285-banner{display:none!important}
 .am285,.am285-report{max-width:none;box-shadow:none!important;margin:0;padding:0;border:none!important;font-size:10.5px}
 .am285-grid{grid-template-columns:repeat(3,1fr)}
 .am285-card{box-shadow:none!important;border:0!important;padding:0;margin:0}
 .am285-metric{padding:8px}
 .am285-table{font-size:9px}
 .am285-table th,.am285-table td{padding:4px 5px}
 .am285-section{margin:10px 0 6px}
 .am285-page-break{page-break-before:always;break-before:page}
 .am285-brand{margin-bottom:9px}
 .am285-foot{font-size:9px}
 .am285-report{print-color-adjust:exact;-webkit-print-color-adjust:exact}
}
</style>

<div class="am285">
 <div class="am285-head am285-no-print">
  <div>
   <h1>Buyer PDI & Vehicle Valuation Report</h1>
   <p class="am285-sub">WORKSHOP ERP / Vehicle Inspection / Buyer Health Report · {{ $card->job_no }}</p>
  </div>
  <div class="am285-actions">
   {{-- AM285_PRINT_UI_V2: branded report preview and direct browser print. --}}
   @if($print)
    <button type="button" class="am285-btn primary" onclick="window.print()">🖨 Print Now / Save PDF</button>
    <a class="am285-btn" href="{{ route('erp.buyer-pdi.show',$card->id) }}">← Back to Buyer PDI</a>
   @else
    <a class="am285-btn" href="{{ route('erp.job-cards.inspection-report',$card->id) }}">← Original Inspection Report</a>
    @if($report)
     <a class="am285-btn primary" href="{{ route('erp.buyer-pdi.print',['job'=>$card->id,'revision'=>$report->revision]) }}" target="_blank" rel="noopener">🖨 Print / Save PDF</a>
    @else
     <button type="button" class="am285-btn" disabled>Save Draft Before Printing</button>
    @endif
   @endif
  </div>
 </div>
 @if(session('success'))<div class="am285-banner am285-no-print" role="status">{{ session('success') }}</div>@endif
 @if($errors->any())
  <div class="am285-banner am285-warning am285-no-print" role="alert">
   <strong>Please correct:</strong> {{ $errors->first() }}
  </div>
 @endif
 @if(!$approved)
 <div class="am285-banner am285-warning am285-no-print">
  <strong>Draft — NOT approved for customer.</strong>
  Complete the existing vehicle inspection and review all valuation fields. Only authorized Admin approval enables customer-ready printing.
  Observed checklist score is NOT an automatic market valuation.
 </div>
 @endif
 <article class="am285-card am285-report">
  <header class="am285-brand">
   <div style="display:flex;align-items:flex-start;gap:11px">
    <img src="{{ asset('legacy/images/logo.png') }}" alt="Assam Motors" style="width:58px;height:58px;object-fit:contain;flex:0 0 58px">
    <div>
     <div class="am285-logo">ASSAM MOTORS</div>
     <small>Bishnu Rabha Path, Hockey Stadium Rd, Sawkuchi, Guwahati - 781040, Assam</small>
     <small>GSTIN: 18CAHPS7155P1ZQ · MSME: UDYAM-AS-03-0045843</small>
     <small>Phone: 9864043620 · Email: service@assammotors.com</small>
     <small>Independent Vehicle Inspection & Buyer Advisory</small>
    </div>
   </div>
   <div style="text-align:right">
    <h2>VEHICLE HEALTH REPORT</h2>
    <small>Pre-Purchase Inspection • Valuation Assessment</small>
    <span class="am285-badge {{ $approved?'approved':'' }}">{{ $approved?'ADMIN APPROVED':'DRAFT / NOT FOR CUSTOMER' }}</span>
    <small>Report: {{ $card->job_no }} / R{{ $report->revision??'1' }}</small>
    <small>Issued: {{ $approved?date('d M Y',strtotime($report->approved_at)):'Not issued' }}</small>
   </div>
  </header>

  <div class="am285-section">Vehicle & Buyer</div>
  <div class="am285-grid">
   <div class="am285-metric"><label>Vehicle Registration</label><strong>{{ $card->vehicle_reg_no?:'Not recorded' }}</strong></div>
   <div class="am285-metric"><label>Make / Model / Variant</label><strong>{{ $card->vehicle_make }} {{ $card->vehicle_model }}</strong><small>{{ $card->vehicle_variant?:'Variant not recorded' }}</small></div>
   <div class="am285-metric"><label>Model Year / Fuel</label><strong>{{ $card->vehicle_year?:'Not verified' }} · {{ $card->fuel_type?:'Not verified' }}</strong></div>
   <div class="am285-metric"><label>Odometer Reading</label><strong>{{ number_format((float)$card->odometer_km,0) }} km</strong><small>Observed display; mileage authenticity separate</small></div>
   <div class="am285-metric"><label>Requesting Customer</label><strong>{{ $card->customer_name }}</strong></div>
   <div class="am285-metric"><label>Inspection Date / Job No</label><strong>{{ $card->inspection_submitted_at?date('d M Y',strtotime($card->inspection_submitted_at)):'Not submitted' }}</strong><small>{{ $card->job_no }}</small></div>
  </div>

  <div class="am285-section">Condition at a Glance</div>
  @php
   $am285Score=$stats['score'];
   $am285Tone=$am285Score===null?'neutral':($am285Score>=80?'good':($am285Score>=60?'fair':'poor'));
  @endphp
  {{-- AM285_VEHICLE_HEALTH_VISUAL_V1: print-safe vector; not a vehicle photograph. --}}
  <div class="am285-vehicle-health {{ $am285Tone }}">
   <div class="am285-car-visual">
    <svg viewBox="0 0 720 250" role="img" aria-label="Vehicle condition vector">
     <path d="M79 164c13-35 37-53 78-60l94-16 75-62c15-12 32-17 51-17h103c24 0 44 8 61 25l55 55 57 14c29 7 47 29 47 58v18H79z" fill="currentColor" opacity=".18"/>
     <path d="M82 164c12-34 38-52 78-59l91-15 76-63c14-12 31-17 50-17h103c25 0 43 8 61 25l55 55 55 13c30 7 48 28 48 58v18H81" fill="none" stroke="currentColor" stroke-width="9" stroke-linejoin="round"/>
     <path d="M271 87l69-55c10-8 23-12 37-12h43v67zM441 20h36c19 0 32 6 45 19l46 48H441z" fill="#fff" stroke="currentColor" stroke-width="6" opacity=".92"/>
     <path d="M422 21v67M255 90h335M116 151h65M605 133h47" fill="none" stroke="currentColor" stroke-width="6" stroke-linecap="round"/>
     <circle cx="205" cy="177" r="43" fill="#203446" stroke="#fff" stroke-width="8"/><circle cx="205" cy="177" r="17" fill="#b9c9d5"/>
     <circle cx="570" cy="177" r="43" fill="#203446" stroke="#fff" stroke-width="8"/><circle cx="570" cy="177" r="17" fill="#b9c9d5"/>
     <path d="M53 222h620" stroke="#b7c8d5" stroke-width="5" stroke-linecap="round"/>
    </svg>
    <div class="am285-car-label">{{ trim(($card->vehicle_make??'').' '.($card->vehicle_model??'')) ?: 'Inspected Vehicle' }} · {{ $card->vehicle_reg_no ?: 'Registration not recorded' }}</div>
   </div>
   <div class="am285-health-summary">
    <div class="am285-health-ring" style="--score:{{ $am285Score??0 }}"><strong>{{ $am285Score===null?'—':$am285Score.'%' }}</strong></div>
    <div class="am285-health-caption">Observed Vehicle Health</div>
    <div class="am285-health-legend"><span><i class="g"></i>80–100 Green</span><span><i class="a"></i>60–79 Amber</span><span><i class="r"></i>Below 60 Red</span></div>
   </div>
  </div>
  <div class="am285-grid">
   <div class="am285-metric">
    <label>Observed Checklist Score</label>
    @if($stats['score']!==null)
      <div class="am285-score {{ $am285Tone }}">{{ $stats['score'] }}<span style="font-size:17px">%</span></div>
      <div class="am285-bar {{ $am285Tone }}"><i style="width:{{ $stats['score'] }}%"></i></div>
    @else <strong>Not assessed</strong> @endif
    <small>{{ $stats['count'] }} of {{ $stats['total'] }} points scored · Not a resale valuation</small>
   </div>
   <div class="am285-metric"><label>Observed Items Requiring Attention</label>
    <strong>{{ $stats['poor'] }} Poor · {{ $stats['fair'] }} Fair</strong>
    <small>Descriptions and technician findings on page 2</small>
   </div>
   <div class="am285-metric"><label>Buyer Verdict</label>
    <strong>{{ str_replace('_',' ',$report->buyer_verdict??'REVIEW_REQUIRED') }}</strong>
    <small>Authorized assessor judgement; pending checks remain pending</small>
   </div>
  </div>
  <div class="am285-grid" style="margin-top:8px">
   @foreach([
    'Accident / Structural'=>$report->structural_status??'NOT_TESTED',
    'Flood / Water Ingress'=>$report->flood_status??'NOT_TESTED',
    'Odometer Authenticity'=>$report->odometer_status??'NOT_VERIFIED',
    'RC / Service Documents'=>$report->documents_status??'NOT_VERIFIED',
    'Road Test'=>$report->road_test_status??'NOT_TESTED',
   ] as $title=>$val)
   <div class="am285-metric"><label>{{ $title }}</label><strong style="font-size:12px">{{ str_replace('_',' ',$val) }}</strong></div>
   @endforeach
  </div>

  <div class="am285-section">Category-wise Observed Condition</div>
  <table class="am285-table">
   <thead><tr><th>Category</th><th class="num">Tested</th><th class="num">Fair</th><th class="num">Poor</th><th class="num">Observed Score</th></tr></thead>
   <tbody>
    @foreach($categories as $name=>$group)
     <tr>
      <td>{{ $name }}</td>
      <td class="num">{{ $group['stats']['count'] }}</td>
      <td class="num">{{ $group['stats']['fair'] }}</td>
      <td class="num">{{ $group['stats']['poor'] }}</td>
      <td class="num"><strong>{{ $group['stats']['score']===null?'Not tested':$group['stats']['score'].'%' }}</strong></td>
     </tr>
    @endforeach
   </tbody>
  </table>

  @php
   // AM285_DYNAMIC_NARRATIVES_NO_DB_V1: generated defaults remain presentation-only.
   $am285Money=fn($value)=>'₹'.number_format((float)$value,0);
   $am285Vehicle=trim(($card->vehicle_make??'').' '.($card->vehicle_model??''));
   $am285Vehicle.=!empty($card->vehicle_year)?' ('.$card->vehicle_year.')':'';
   $am285MarketLow=$report->market_low??null;$am285MarketHigh=$report->market_high??null;
   $am285Repair=$report->repair_estimate??null;
   $am285ApprovedLow=$report->approved_low??$report->indicative_low??null;
   $am285ApprovedHigh=$report->approved_high??$report->indicative_high??null;
   $am285Date=$report&&$report->updated_at?date('d-m-Y',strtotime($report->updated_at)):date('d-m-Y');
   $am285Attention=collect($rows)->filter(fn($row)=>in_array(strtolower((string)($row['status']??'')),['fair','poor'],true))->map(function($row){
     $text=(string)($row['item']??'Inspection item').' ('.strtoupper((string)($row['status']??'')).')';
     return trim((string)($row['remarks']??''))!==''?$text.': '.trim((string)$row['remarks']):$text;
   })->values()->all();
   $am285AutoBasis=$am285MarketLow!==null&&$am285MarketHigh!==null
     ?'Compared with similar '.($am285Vehicle?:'same make/model').' vehicles available in Guwahati market on '.$am285Date.'. Observed comparable market range: '.$am285Money($am285MarketLow).'–'.$am285Money($am285MarketHigh).'.'
     :'Market comparison pending.';
   $am285Range=$am285ApprovedLow!==null&&$am285ApprovedHigh!==null?$am285Money($am285ApprovedLow).'–'.$am285Money($am285ApprovedHigh):'pending final valuation';
   $am285AutoSummary='Vehicle may be considered after completing the recommended repairs, document verification and satisfactory road test. Recommended buying range: '.$am285Range.'.';
   $am285AutoFindings='Inspection findings requiring attention: '.($am285Attention?implode('; ',$am285Attention):'No Fair/Poor checklist findings are currently recorded').'.'
     .($am285Repair!==null?' Estimated repairs: '.$am285Money($am285Repair).'.':'')
     .' Accident/structural condition, flood history, odometer authenticity and documents must be separately verified wherever marked Not Tested/Not Verified.';
   $am285AutoReason=$am285MarketLow!==null&&$am285MarketHigh!==null&&$am285Repair!==null
     ?'Comparable market range '.$am285Money($am285MarketLow).'–'.$am285Money($am285MarketHigh).' less estimated repairs of '.$am285Money($am285Repair).'. Therefore, the calculated approved valuation range is '.$am285Range.'. Admin may override this range after final inspection and market review.'
     :'Valuation calculation pending.';
  @endphp
  <div class="am285-section">Valuation & Buyer Advisory</div>
  <div class="am285-valuation">
   <div><small>Indicative Adjusted Range · Based on entered comparables minus estimated repairs</small>
    <strong>
     @if($report && $report->indicative_low!==null && $report->indicative_high!==null)
      ₹{{ number_format((float)$report->indicative_low,0) }} – ₹{{ number_format((float)$report->indicative_high,0) }}
     @else Not calculated @endif
    </strong>
   </div>
   <div><small>Admin-Approved Buyer Valuation Range</small>
    <strong>
     @if($approved)
      ₹{{ number_format((float)$report->approved_low,0) }} – ₹{{ number_format((float)$report->approved_high,0) }}
     @else Awaiting approval @endif
    </strong>
   </div>
  </div>
  <p class="am285-tip"><strong>Market Basis:</strong> {{ $report->valuation_basis??$am285AutoBasis }}.
   <strong>Expected Repair Cost:</strong>
   {{ $report && $report->repair_estimate!==null?'₹'.number_format((float)$report->repair_estimate,0):'Not provided' }}.
   <strong>Valuation review:</strong> {{ $report->valuation_reason??$am285AutoReason }}.</p>
  <p style="line-height:1.55"><strong>Independent Buyer Summary:</strong> {{ $report->buyer_summary??$am285AutoSummary }}</p>
  <p style="line-height:1.55"><strong>Critical Findings / Purchase Risks:</strong> {{ $report->critical_findings??$am285AutoFindings }}</p>
  <div class="am285-foot">
   This is a condition assessment limited to inspected and documented checks on the stated date, not a warranty or comprehensive legal/accident-history certificate.
   Untested items must not be treated as passed. Market value is an indicative opinion based on documented comparables and technician-estimated repairs;
   actual sale price depends on location, ownership, demand, records and negotiation.
  </div>

  <div class="am285-page-break"></div>
  <header class="am285-brand">
   <div><div class="am285-logo">ASSAM MOTORS</div><small>Detailed Pre-Purchase Inspection Findings</small></div>
   <div style="text-align:right"><small>{{ $card->job_no }} / R{{ $report->revision??1 }}</small><strong>Checklist & Recommendations</strong></div>
  </header>
  <div class="am285-section">Detailed Condition Checklist (observed points)</div>
  <table class="am285-table">
   <thead><tr><th width="28">#</th><th>Inspection Item</th><th width="76">Result</th><th>Inspector Finding / Remarks</th></tr></thead>
   <tbody>
    @foreach($rows as $i=>$item)
    <tr>
     <td>{{ $i+1 }}</td>
     <td><strong>{{ $item['item'] }}</strong></td>
     <td><span class="am285-status {{ $item['status'] }}">{{ strtoupper(str_replace('_',' ',$item['status'])) }}</span></td>
     <td>{{ $item['remarks']?:'—' }}</td>
    </tr>
    @endforeach
   </tbody>
  </table>
  <div class="am285-foot"><strong>Scoring method:</strong> Good = 100, Fair = 60, Poor = 0.
   Untested/unknown excluded from denominator; {{ $stats['count'] }}/{{ $stats['total'] }} inspected items scored.
   A high score does not prove absence of flood, structural damage, title dispute or odometer tampering.
   No photographs are included in this customer printout.
  </div>
  <div class="am285-sign"><span>Inspected By: {{ $report->inspector_name??'Pending' }}</span><span>Approved By: {{ $approved?'Assam Motors Authorized Admin':'Pending' }}</span></div>
  <div class="am285-foot"><strong>ASSAM MOTORS</strong> · Bishnu Rabha Path, Hockey Stadium Rd, Sawkuchi, Guwahati - 781040, Assam<br>
  GSTIN 18CAHPS7155P1ZQ · UDYAM-AS-03-0045843 · 9864043620 · service@assammotors.com
  — End of Independent Buyer PDI &amp; Valuation Report —</div>
 </article>

 @if(!$print && !$approved)
 <section class="am285-card am285-editor am285-no-print">
  <div class="am285-section">Admin Review, Valuation & Buyer Recommendation</div>
  <p class="am285-tip">A buyer report is issued only after Admin saves this draft and approves it. Never automatically approve based on health score.</p>
  <form method="post" action="{{ route('erp.buyer-pdi.save',$card->id) }}" class="am285-fieldgrid">
   @csrf
   <input type="hidden" name="revision" value="{{ $report->revision??1 }}">
   @foreach([
    'structural_status'=>['Accident / Structural','NOT_TESTED','NO_CONCERN_OBSERVED','CONCERN_OBSERVED'],
    'flood_status'=>['Flood / Water Ingress','NOT_TESTED','NO_CONCERN_OBSERVED','CONCERN_OBSERVED'],
    'odometer_status'=>['Odometer Authenticity','NOT_VERIFIED','CONSISTENT','DISCREPANCY'],
    'documents_status'=>['RC / Service / Ownership','NOT_VERIFIED','VERIFIED','DISCREPANCY'],
    'road_test_status'=>['Road Test','NOT_TESTED','NO_CONCERN_OBSERVED','CONCERN_OBSERVED'],
    'buyer_verdict'=>['Buyer Recommendation','REVIEW_REQUIRED','CONSIDER','NEGOTIATE','AVOID']
   ] as $name=>$options)
   <label class="am285-field">{{ $options[0] }}
    <select name="{{ $name }}">
     @foreach(array_slice($options,1) as $value)
      <option value="{{ $value }}" @selected(old($name,$report->{$name}??$options[1])===$value)>{{ str_replace('_',' ',$value) }}</option>
     @endforeach
    </select>
   </label>
   @endforeach
   {{-- AM285_POWERTRAIN_PDI_UI_V1: buyer-grade transmission and road-test findings. --}}
   <div class="am285-field wide am285-powertrain">
    <div class="am285-powertrain-head">
     <div>
      <div class="am285-section" style="margin:0 0 4px">Powertrain &amp; Road Test Checklist</div>
      <div class="am285-tip">Gearbox, clutch, pickup and acceleration must be tested. Fair/Poor findings require an inspector note.</div>
     </div>
     <label class="am285-field">Transmission Type *
      <select name="transmission_type" id="am285Transmission" required>
       <option value="">Select transmission</option>
       @foreach($transmissionTypes as $type)
        <option value="{{ $type }}" @selected(old('transmission_type',$report->transmission_type??'')===$type)>{{ str_replace('_',' / ',$type) }}</option>
       @endforeach
      </select>
     </label>
    </div>
    <div class="am285-powertrain-grid">
     @foreach($powertrainChecks as $key=>$meta)
      @php($pt=old('powertrain.'.$key,$powertrainValues[$key]??['status'=>'NOT_TESTED','note'=>'']))
      <div class="am285-powertrain-card" data-am285-applicability="{{ $meta[1] }}">
       <div class="am285-powertrain-title">
        <strong>{{ $meta[0] }}</strong>
        <span class="am285-powertrain-badge">{{ $meta[1]==='ALL'?'ALL VEHICLES':($meta[1]==='MANUAL'?'MANUAL':'AUTO / CVT / AMT / DCT') }}</span>
       </div>
       <select name="powertrain[{{ $key }}][status]" data-am285-pt-status required>
        @foreach(['NOT_TESTED','GOOD','FAIR','POOR','NOT_APPLICABLE'] as $status)
         <option value="{{ $status }}" @selected(($pt['status']??'NOT_TESTED')===$status)>{{ str_replace('_',' ',$status) }}</option>
        @endforeach
       </select>
       <input name="powertrain[{{ $key }}][note]" data-am285-pt-note maxlength="500" value="{{ $pt['note']??'' }}" placeholder="Inspector finding / note">
      </div>
     @endforeach
    </div>
   </div>
   @foreach([
    'market_low'=>'Comparable Market Low (₹)','market_high'=>'Comparable Market High (₹)',
    'repair_estimate'=>'Estimated Repairs (₹)','approved_low'=>'Admin Approved Min (₹)',
    'approved_high'=>'Admin Approved Max (₹)',
   ] as $name=>$label)
    <label class="am285-field">{{ $label }}
      <input type="number" name="{{ $name }}" min="0" max="999999999" step=".01" value="{{ old($name,$report->{$name}??'') }}" inputmode="decimal">
    </label>
   @endforeach
   <p class="am285-tip am285-field wide" style="margin:0">Approved Min/Max automatically fills as Comparable Market Low/High minus Estimated Repairs. Admin may edit the final range.</p>
   <label class="am285-field">Inspecting Expert
    <input name="inspector_name" maxlength="160" value="{{ old('inspector_name',$report->inspector_name??'') }}" placeholder="Inspected by">
   </label>
   @foreach([
    'valuation_basis'=>'Market Comparable Source / Model-Year / City / Date',
    'buyer_summary'=>'Buyer Summary / Recommended Next Steps',
    'critical_findings'=>'Critical Findings, Repair & Accident Risks',
    'valuation_reason'=>'Admin Valuation Justification / Overrides',
   ] as $name=>$label)
   <label class="am285-field wide">{{ $label }}
    <textarea name="{{ $name }}" maxlength="3000" placeholder="{{ $label }}">{{ old($name,$report->{$name}??'') }}</textarea>
   </label>
   @endforeach
   <div class="am285-row am285-field wide">
    <button class="am285-btn primary" type="submit">Save Valuation Draft</button>
    <span class="am285-tip">Saving does not publish a report or change the original inspection data.</span>
   </div>
  </form>
  @if($report && $report->status==='DRAFT')
  <form method="post" action="{{ route('erp.buyer-pdi.approve',$card->id) }}" style="border-top:1px solid #d8e5ef;margin-top:17px;padding-top:15px">
   @csrf<input type="hidden" name="revision" value="{{ $report->revision }}">
   <label style="display:flex;gap:7px;align-items:center;margin-bottom:12px">
    <input type="checkbox" name="approval_ack" value="1" required>
    I have inspected the findings, verified comparable market evidence, reviewed the valuation and accept accountability for issuing this buyer report.
   </label>
   <button class="am285-btn positive" type="submit">Approve & Lock Buyer Report</button>
  </form>
  @endif
 </section>
 @elseif(!$print && $approved)
 <div class="am285-card am285-no-print">
  <p>Approved report revision {{ $report->revision }} is locked. The original inspection and previous buyer-facing approval are preserved.</p>
  <form action="{{ route('erp.buyer-pdi.revise',$card->id) }}" method="post" class="am285-row">
   @csrf
   <label class="am285-field" style="flex:1">Reason for new revision
    <input type="text" name="reason" required minlength="12" maxlength="400" placeholder="Explain changed inspection, repair estimate or market valuation">
   </label>
   <button class="am285-btn" type="submit">Create New Draft Revision</button>
  </form>
 </div>
 @endif
 {{-- AM285_AUTO_APPROVED_RANGE_V1 --}}
 {{-- AM285_AUTO_NARRATIVES_V1: default editable buyer advisory text from report data. --}}
 <script>
 (() => {
   const form=document.querySelector('form[action*="/buyer-pdi/save"]');
   if(!form)return;
   const marketLow=form.querySelector('[name="market_low"]');
   const marketHigh=form.querySelector('[name="market_high"]');
   const repairs=form.querySelector('[name="repair_estimate"]');
   const approvedLow=form.querySelector('[name="approved_low"]');
   const approvedHigh=form.querySelector('[name="approved_high"]');
   const verdict=form.querySelector('[name="buyer_verdict"]');
   const transmission=form.querySelector('#am285Transmission');
   const powertrainCards=[...form.querySelectorAll('.am285-powertrain-card')];
   const automaticTypes=['AUTOMATIC','CVT','AMT','DCT_DSG'];
   const refreshPowertrain=()=>{
     const type=transmission?transmission.value:'';
     powertrainCards.forEach(card=>{
       const applies=card.dataset.am285Applicability;
       const relevant=applies==='ALL'||(applies==='MANUAL'&&type==='MANUAL')||(applies==='AUTO'&&automaticTypes.includes(type));
       const status=card.querySelector('[data-am285-pt-status]');
       const note=card.querySelector('[data-am285-pt-note]');
       card.hidden=!relevant;
       if(!relevant&&status)status.value='NOT_APPLICABLE';
       if(relevant&&status&&status.value==='NOT_APPLICABLE')status.value='NOT_TESTED';
       const noteRequired=relevant&&status&&['FAIR','POOR'].includes(status.value);
       if(note){note.required=!!noteRequired;note.classList.toggle('required',!!noteRequired);}
     });
   };
   powertrainCards.forEach(card=>{
     const status=card.querySelector('[data-am285-pt-status]');
     if(status)status.addEventListener('change',refreshPowertrain);
   });
   if(transmission)transmission.addEventListener('change',refreshPowertrain);
   refreshPowertrain();
   const fields={
     basis:form.querySelector('[name="valuation_basis"]'),
     summary:form.querySelector('[name="buyer_summary"]'),
     findings:form.querySelector('[name="critical_findings"]'),
     reason:form.querySelector('[name="valuation_reason"]')
   };
   if(!marketLow||!marketHigh||!repairs||!approvedLow||!approvedHigh)return;
   const inspectionRows=@json($rows);
   const vehicle=@json(trim(($card->vehicle_make??'').' '.($card->vehicle_model??'')));
   const year=@json((string)($card->vehicle_year??''));
   const money=(value)=>new Intl.NumberFormat('en-IN',{
     style:'currency',currency:'INR',maximumFractionDigits:0
   }).format(Number(value)||0);
   const amount=(value)=>{
     const n=Number(value);
     if(!Number.isFinite(n))return '';
     return Number.isInteger(n)?String(n):n.toFixed(2);
   };
   const date=new Date().toLocaleDateString('en-GB',{timeZone:'Asia/Kolkata'}).replaceAll('/','-');
   const prefixes={
     basis:'Compared with similar ',
     summary:'Vehicle may be considered ',
     findings:'Inspection findings requiring attention:',
     reason:'Comparable market range '
   };
   Object.entries(fields).forEach(([key,field])=>{
     if(!field)return;
     if(field.value.trim()===''||field.value.trim().startsWith(prefixes[key]))field.dataset.am285Auto='1';
     field.addEventListener('input',()=>{field.dataset.am285Auto='0'});
   });
   const write=(field,text)=>{
     if(field&&(field.value.trim()===''||field.dataset.am285Auto==='1')){
       field.value=text;field.dataset.am285Auto='1';
     }
   };
   const recalculate=()=>{
     if(marketLow.value!==''&&repairs.value!==''){
       approvedLow.value=amount(Math.max(0,Number(marketLow.value)-Number(repairs.value)));
     }
     if(marketHigh.value!==''&&repairs.value!==''){
       approvedHigh.value=amount(Math.max(0,Number(marketHigh.value)-Number(repairs.value)));
     }
   };
   const generate=()=>{
     recalculate();
     if(marketLow.value===''||marketHigh.value===''||repairs.value==='')return;
     const vehicleText=(vehicle||'same make/model')+(year?' ('+year+')':'');
     const range=money(approvedLow.value)+'–'+money(approvedHigh.value);
     const attention=(Array.isArray(inspectionRows)?inspectionRows:[])
       .filter(row=>['fair','poor'].includes(String(row.status||'').toLowerCase()))
       .map(row=>{
         const condition=String(row.status||'').toUpperCase();
         const remark=String(row.remarks||'').trim();
         return String(row.item||'Inspection item')+' ('+condition+')'+(remark?': '+remark:'');
       });
     const findings=attention.length
       ? 'Inspection findings requiring attention: '+attention.join('; ')+'.'
       : 'Inspection findings requiring attention: No Fair/Poor checklist findings are currently recorded.';
     write(fields.basis,'Compared with similar '+vehicleText+' vehicles available in Guwahati market on '+date+'. Observed comparable market range: '+money(marketLow.value)+'–'+money(marketHigh.value)+'.');
     write(fields.summary,'Vehicle may be considered after completing the recommended repairs, document verification and satisfactory road test. Recommended buying range: '+range+'.');
     write(fields.findings,findings+' Estimated repairs: '+money(repairs.value)+'. Accident/structural condition, flood history, odometer authenticity and documents must be separately verified wherever marked Not Tested/Not Verified.');
     write(fields.reason,'Comparable market range '+money(marketLow.value)+'–'+money(marketHigh.value)+' less estimated repairs of '+money(repairs.value)+'. Therefore, the calculated approved valuation range is '+range+'. Admin may override this range after final inspection and market review.');
   };
   [marketLow,marketHigh,repairs].forEach(input=>input.addEventListener('input',generate));
   if(verdict)verdict.addEventListener('change',generate);
   // Auto-generated prose is presentation-only. Clear it before submit so only
   // manual overrides are stored; inspection findings remain in inspection data.
   form.addEventListener('submit',()=>{
     Object.values(fields).forEach(field=>{
       if(field&&field.dataset.am285Auto==='1')field.value='';
     });
   });
   generate();
 })();
 </script>
</div>
@endsection
