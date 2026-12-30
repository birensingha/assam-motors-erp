<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $order->order_no }} · My PDI Work</title>
<style>
:root{--navy:#0b315b;--blue:#1769aa;--line:#dce5ef;--ink:#172b42;--muted:#66788a;--bg:#f3f6fa}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:14px Arial,sans-serif}
header{background:var(--navy);color:#fff;padding:15px 22px;display:flex;justify-content:space-between;align-items:center;gap:12px}
main{max-width:1240px;margin:20px auto;padding:0 16px}.top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
h1{font-size:23px;margin:4px 0}.muted{color:var(--muted)}.card{background:#fff;border:1px solid var(--line);border-radius:10px;padding:17px;margin-top:14px}
.facts{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.fact{background:#f7f9fc;border-radius:7px;padding:11px;min-width:0}
.fact span{display:block;color:var(--muted);font-size:12px;margin-bottom:5px}.fact b{overflow-wrap:anywhere}
.btn{display:inline-block;background:var(--blue);color:#fff;border:0;border-radius:7px;padding:10px 15px;font-weight:700;text-decoration:none;cursor:pointer}
.btn.secondary{background:#edf2f7;color:#29445f}.btn.submit{background:#18734d}.btn:disabled{opacity:.5;cursor:not-allowed}
.point{border:1px solid var(--line);border-radius:9px;padding:13px;margin:12px 0}.point-head{display:flex;justify-content:space-between;gap:10px;align-items:flex-start}.point h3{margin:0 0 5px;font-size:15px}.required{color:#b42318}
.fields{display:grid;grid-template-columns:180px 1fr 1.5fr;gap:10px;margin-top:11px}
label{display:block;font-weight:700;font-size:12px;color:#42566d;margin-bottom:5px}
select,input,textarea{width:100%;border:1px solid #cbd5e1;border-radius:6px;padding:9px;background:#fff;color:var(--ink);font:inherit}
textarea{min-height:60px;resize:vertical}.photo-row{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:10px}
.photo-list{display:flex;gap:8px;flex-wrap:wrap;margin-top:9px}.photo-list a{font-size:12px;color:#145a93}
.notice{padding:11px;border-radius:7px;background:#eaf3ff;border-left:4px solid var(--blue);margin:12px 0}
.notice.success{background:#eaf8f1;border-color:#1f8a57}.notice.error{background:#fff0ef;border-color:#c43b32}
.actions{display:flex;gap:9px;flex-wrap:wrap;margin-top:14px}.error-list{color:#b42318}
@media(max-width:820px){.facts{grid-template-columns:repeat(2,minmax(0,1fr))}.fields{grid-template-columns:1fr 1fr}.fields .remarks{grid-column:1/-1}}
@media(max-width:540px){header{padding:13px 15px}.facts,.fields,.photo-row{grid-template-columns:1fr}.fields .remarks{grid-column:auto}}
</style>
</head>
<body>
<header><strong>ASSAM MOTORS · STAFF PORTAL</strong><span>My PDI Work</span></header>
<main>
  <div class="top">
    <div>
      <div class="muted">Staff Portal › My PDI Work › {{ $order->order_no }}</div>
      <h1>{{ $order->order_no }}</h1>
      <div class="muted">Fuel-specific customer pre-delivery inspection</div>
    </div>
    <a class="btn secondary" href="{{ route('staff.portal') }}">← Back to Staff Portal</a>
  </div>

  @if(session('status'))<div class="notice success">{{ session('status') }}</div>@endif
  @if($errors->any())
    <div class="notice error"><strong>Please correct the following:</strong><ul class="error-list">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
  @endif

  <section class="card">
    <div class="facts">
      <div class="fact"><span>Customer</span><b>{{ $customerName ?: ('Customer #'.$order->customer_id) }}</b></div>
      <div class="fact"><span>Job Card</span><b>{{ $jobCard->job_no ?? (!empty($order->job_card_id) ? 'JC #'.$order->job_card_id : 'Not linked') }}</b></div>
      <div class="fact"><span>Vehicle</span><b>{{ $order->vehicle_label_snapshot ?: ('Vehicle #'.$order->vehicle_id) }}</b></div>
      <div class="fact"><span>Fuel / Template</span><b>{{ $order->vehicle_fuel_snapshot }} · {{ $order->template_code }}</b></div>
      <div class="fact"><span>Delivery condition</span><b>{{ $order->delivery_condition }}</b></div>
      <div class="fact"><span>Checklist points</span><b>{{ $answers->count() }}</b></div>
      <div class="fact"><span>Current status</span><b>{{ str_replace('_',' ', $order->status) }}</b></div>
      <div class="fact"><span>Assigned inspector</span><b>Your staff login</b></div>
    </div>
  </section>

  @php($locked = in_array($order->status, ['SUBMITTED','APPROVED'], true))
  <section class="card">
    <div class="top"><div><h2 style="margin:0">Inspection checklist</h2><span class="muted">Record actual condition, readings and remarks. Do not estimate or invent values.</span></div><span class="muted">{{ $answers->where('status','!=','NOT_TESTED')->count() }} / {{ $answers->count() }} reviewed</span></div>

    <form method="post" action="{{ route('staff.pdi.save', $order->id) }}" enctype="multipart/form-data">
      @csrf
      @foreach($answers as $i => $answer)
        <article class="point">
          <div class="point-head">
            <div><h3>{{ $i+1 }}. {{ $answer->point_label }} @if($answer->required)<span class="required">*</span>@endif</h3><span class="muted">{{ $answer->category }}</span></div>
            <span class="muted">{{ $answer->point_key }}</span>
          </div>
          <div class="fields">
            <div>
              <label for="pdi-status-{{ $i }}">Inspection result</label>
              <select id="pdi-status-{{ $i }}" name="answers[{{ $i }}][status]" {{ $locked?'disabled':'' }}>
                @foreach(['NOT_TESTED'=>'Not tested','PASS'=>'Pass','ATTENTION'=>'Attention','FAIL'=>'Fail','NOT_APPLICABLE'=>'Not applicable'] as $value=>$label)
                  <option value="{{ $value }}" @selected(old("answers.$i.status", $answer->status)===$value)>{{ $label }}</option>
                @endforeach
              </select>
            </div>
            <div>
              <label for="pdi-reading-{{ $i }}">Reading / measurement</label>
              <input id="pdi-reading-{{ $i }}" name="answers[{{ $i }}][reading]" value="{{ old("answers.$i.reading", $answer->reading) }}" placeholder="Enter actual reading" {{ $locked?'disabled':'' }}>
            </div>
            <div class="remarks">
              <label for="pdi-remarks-{{ $i }}">Remarks / findings</label>
              <textarea id="pdi-remarks-{{ $i }}" name="answers[{{ $i }}][remarks]" placeholder="Condition observed, fault code, measured value or explanation" {{ $locked?'disabled':'' }}>{{ old("answers.$i.remarks", $answer->remarks) }}</textarea>
            </div>
          </div>
          @if(!$locked)
            <div class="photo-row">
              <div><label>Attach photo for this point (optional)</label><input type="file" name="photos[{{ $answer->point_key }}]" accept="image/*"></div>
              <div><label>Photo caption (optional)</label><input name="captions[{{ $answer->point_key }}]" maxlength="240" placeholder="Describe the evidence photo"></div>
            </div>
          @endif
          @php($pointPhotos = $photosByPoint->get($answer->point_key, collect()))
          @if($pointPhotos->isNotEmpty())
            <div class="photo-list">
              @foreach($pointPhotos as $photo)
                <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($photo->path) }}" target="_blank" rel="noopener">View photo{{ $photo->caption ? ': '.$photo->caption : '' }}</a>
              @endforeach
            </div>
          @endif
          <input type="hidden" name="answers[{{ $i }}][point_key]" value="{{ $answer->point_key }}">
        </article>
      @endforeach
      @if(!$locked)
        <div class="actions"><button class="btn" type="submit">Save PDI Progress</button></div>
      @endif
    </form>
  </section>

  @if(!$locked)
    <section class="card">
      <h2 style="margin-top:0">Submit for Admin Review</h2>
      <p class="muted">Complete all required inspection points. Any Attention or Fail finding must be clearly explained in remarks and supported by photos where useful.</p>
      <form method="post" action="{{ route('staff.pdi.submit', $order->id) }}" onsubmit="return confirm('Submit this PDI for Admin Review? You will not be able to edit it after submission.')">
        @csrf
        <button class="btn submit" type="submit">Submit PDI for Admin Review</button>
      </form>
    </section>
  @else
    <div class="notice success">This PDI has been submitted and is now locked for Admin Review.</div>
  @endif
</main>
</body>
</html>
