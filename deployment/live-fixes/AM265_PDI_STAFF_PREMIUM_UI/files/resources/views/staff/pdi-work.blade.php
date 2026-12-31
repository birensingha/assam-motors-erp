{{-- AM265_STAFF_PDI_PREMIUM_UI_20261231 --}}
@php
    $locked = in_array($order->status, ['SUBMITTED', 'APPROVED'], true);
    $totalPoints = $answers->count();
    $reviewedPoints = $answers->where('status', '!=', 'NOT_TESTED')->count();
    $pendingPoints = max(0, $totalPoints - $reviewedPoints);
    $passPoints = $answers->where('status', 'PASS')->count();
    $attentionPoints = $answers->where('status', 'ATTENTION')->count();
    $failPoints = $answers->where('status', 'FAIL')->count();
    $progressPercent = $totalPoints > 0 ? (int) round(($reviewedPoints / $totalPoints) * 100) : 0;
    $groupedAnswers = $answers->groupBy(fn ($answer) => trim((string) ($answer->category ?? '')) ?: 'General Inspection');
    $pointIndex = 0;
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#071a32">
<title>{{ $order->order_no }} · Assam Motors PDI</title>
<style>
:root{
  --navy:#071a32;--navy-2:#0b2b50;--navy-3:#123d6b;--red:#e31e2f;--red-dark:#b81524;
  --blue:#176dcc;--blue-soft:#edf5ff;--ink:#14243a;--muted:#68788d;--line:#e2e8f0;
  --surface:#fff;--canvas:#edf2f8;--green:#16845b;--amber:#b96b0b;--danger:#c52c39;
  --shadow:0 14px 34px rgba(8,28,54,.09);--radius:17px;
}
*{box-sizing:border-box}
html{scroll-behavior:smooth}
body{margin:0;background:var(--canvas);color:var(--ink);font:14px/1.45 Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",Arial,sans-serif}
a{color:inherit}
button,input,select,textarea{font:inherit}
.am-topbar{
  min-height:64px;background:linear-gradient(105deg,#06152b 0%,#0b2f58 68%,#071a32 100%);
  color:#fff;display:flex;align-items:center;justify-content:space-between;padding:0 max(22px,calc((100vw - 1450px)/2));
  border-bottom:3px solid var(--red);position:relative;z-index:5
}
.brand-lockup{display:flex;align-items:center;gap:12px;font-weight:900;letter-spacing:.06em}
.brand-mark{width:40px;height:40px;border:2px solid rgba(255,255,255,.72);border-radius:50%;display:grid;place-items:center;font-size:13px;font-weight:950;position:relative;box-shadow:inset 0 0 0 3px rgba(227,30,47,.28)}
.brand-mark:after{content:"";position:absolute;width:16px;height:4px;background:var(--red);right:-5px;bottom:3px;transform:rotate(-38deg);border-radius:3px}
.brand-name{display:block;font-size:13px;line-height:1.1}
.brand-sub{display:block;color:#a9c1dd;font-size:9px;letter-spacing:.2em;margin-top:4px}
.topbar-right{display:flex;align-items:center;gap:12px;color:#dbe7f5;font-size:12px}
.top-pill{border:1px solid rgba(255,255,255,.2);border-radius:99px;padding:7px 12px;background:rgba(255,255,255,.06);font-weight:800;letter-spacing:.08em}
.shell{max-width:1450px;margin:0 auto;padding:22px 26px 54px}
.breadcrumb{font-size:12px;color:#77869a;margin:0 0 14px;display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.breadcrumb strong{color:#344b66}
.breadcrumb .sep{color:#a7b4c3}
.hero{
  overflow:hidden;position:relative;border-radius:22px;padding:27px 30px 25px;color:#fff;
  background:radial-gradient(ellipse at 84% 15%,rgba(44,118,190,.38),transparent 36%),
    linear-gradient(112deg,#06162c 0%,#0a2e55 58%,#071a32 100%);
  box-shadow:0 18px 42px rgba(5,24,48,.19);isolation:isolate
}
.hero:before{content:"";position:absolute;right:9%;top:-95px;width:245px;height:390px;background:linear-gradient(145deg,rgba(227,30,47,.9),rgba(227,30,47,.1));transform:skewX(-28deg);opacity:.85;z-index:-1}
.hero:after{content:"PDI";position:absolute;right:42px;bottom:-54px;color:rgba(255,255,255,.055);font-size:190px;line-height:1;font-weight:1000;letter-spacing:-.09em;z-index:-1}
.hero-content{position:relative;display:flex;justify-content:space-between;align-items:center;gap:24px}
.eyebrow{display:flex;align-items:center;gap:9px;color:#b8d0e8;font-size:10px;font-weight:900;letter-spacing:.2em;text-transform:uppercase}
.eyebrow:before{content:"";height:3px;width:27px;border-radius:3px;background:var(--red)}
.hero h1{font-size:clamp(25px,3vw,36px);letter-spacing:-.035em;line-height:1.1;margin:10px 0 8px;font-weight:900}
.hero-copy{color:#c1d0e2;font-size:13px;margin:0;max-width:650px}
.hero-meta{display:flex;gap:8px;flex-wrap:wrap;margin-top:16px}
.hero-chip{display:inline-flex;align-items:center;gap:7px;border:1px solid rgba(255,255,255,.18);background:rgba(4,17,34,.27);padding:7px 11px;border-radius:8px;font-size:11px;color:#edf5ff;font-weight:700}
.hero-chip .dot{width:7px;height:7px;border-radius:50%;background:#f4b02b;box-shadow:0 0 0 3px rgba(244,176,43,.16)}
.hero-mark{min-width:150px;text-align:right}
.hero-mark strong{display:block;font-size:37px;line-height:1;font-weight:1000;letter-spacing:-.07em}
.hero-mark span{display:block;color:#b4cae1;letter-spacing:.2em;font-size:9px;font-weight:900;margin-top:7px}
.back-link{display:inline-flex;align-items:center;gap:7px;text-decoration:none;color:#e5eef8;font-size:12px;font-weight:800;margin-top:17px}
.back-link:hover{color:#fff;text-decoration:underline}
.summary-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:17px 0}
.summary-card{background:var(--surface);border:1px solid #e3eaf2;border-radius:14px;padding:13px 15px;box-shadow:0 5px 18px rgba(10,33,59,.035);min-width:0;position:relative;overflow:hidden}
.summary-card:before{content:"";position:absolute;left:0;top:12px;bottom:12px;width:3px;border-radius:4px;background:#1a6ec4}
.summary-card.red:before{background:var(--red)}
.summary-card-label{display:block;color:#7b899a;font-size:10px;font-weight:900;letter-spacing:.1em;text-transform:uppercase;margin-bottom:5px}
.summary-card-value{display:block;color:#152b45;font-size:14px;font-weight:900;overflow-wrap:anywhere;line-height:1.25}
.summary-card-sub{font-size:10px;color:#8794a5;margin-top:4px}
.flash{padding:12px 15px;border-radius:11px;margin:12px 0;font-size:13px;font-weight:700}
.flash.success{color:#116744;background:#e7f8ef;border:1px solid #bcebd0}
.flash.error{color:#a91e2c;background:#fff0f1;border:1px solid #f3c5c9}
.error-list{margin:7px 0 0;padding-left:20px}
.workspace{display:grid;grid-template-columns:minmax(0,1fr) 306px;gap:17px;align-items:start}
.main-column{min-width:0}
.section-heading{display:flex;justify-content:space-between;align-items:flex-end;gap:14px;margin:4px 2px 12px}
.section-heading h2{font-size:20px;margin:0;color:#102b49;font-weight:950;letter-spacing:-.025em}
.section-heading p{font-size:11px;color:#7b8999;margin:4px 0 0}
.live-count{font-size:11px;color:#4d6178;font-weight:800;white-space:nowrap}
.category-nav{display:flex;gap:8px;overflow-x:auto;padding:2px 1px 12px;margin-bottom:1px;scrollbar-width:thin}
.category-nav a{white-space:nowrap;text-decoration:none;background:#fff;border:1px solid #dce5ef;color:#52657a;border-radius:99px;padding:7px 11px;font-size:11px;font-weight:800}
.category-nav a:hover{border-color:#87b6e8;color:#155ba4;background:#f4f9ff}
.category-section{margin-top:13px;scroll-margin-top:18px}
.category-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 15px;background:linear-gradient(105deg,#0b2a4d,#103c68);color:#fff;border-radius:13px 13px 0 0}
.category-title{display:flex;align-items:center;gap:10px;min-width:0}
.category-icon{width:29px;height:29px;display:grid;place-items:center;border-radius:9px;background:rgba(255,255,255,.13);font-size:13px;font-weight:900}
.category-title h3{font-size:13px;margin:0;font-weight:900;letter-spacing:.01em}
.category-title span{display:block;color:#adc5df;font-size:10px;margin-top:2px}
.category-total{font-size:10px;color:#d9e8f8;white-space:nowrap}
.point-card{background:#fff;border:1px solid #e0e7ef;border-top:0;padding:16px 16px 15px;position:relative;transition:border-color .16s,box-shadow .16s}
.point-card:last-child{border-radius:0 0 13px 13px}
.point-card+.point-card{border-top:1px solid #edf1f5}
.point-card[data-state="PASS"]{box-shadow:inset 3px 0 #1c9a69}
.point-card[data-state="ATTENTION"]{box-shadow:inset 3px 0 #e09a28}
.point-card[data-state="FAIL"]{box-shadow:inset 3px 0 #d83c49}
.point-head{display:flex;justify-content:space-between;align-items:flex-start;gap:12px}
.point-title-wrap{display:flex;gap:11px;min-width:0}
.point-number{flex:0 0 31px;width:31px;height:31px;border-radius:10px;display:grid;place-items:center;background:#eef4fb;color:#145a9f;font-size:12px;font-weight:950}
.point-heading h4{font-size:13px;line-height:1.35;margin:1px 0 4px;font-weight:900;color:#1c2d43}
.point-category{font-size:10px;color:#8795a6}
.required{color:var(--red);font-weight:1000;margin-left:2px}
.point-key{font:10px/1.3 ui-monospace,SFMono-Regular,Consolas,monospace;color:#95a2b1;background:#f5f7fa;border:1px solid #e9edf2;border-radius:6px;padding:5px 7px;white-space:nowrap}
.point-fields{display:grid;grid-template-columns:170px minmax(165px,.8fr) minmax(220px,1.5fr);gap:11px;margin:14px 0 0 42px}
.field label{display:block;color:#63748a;font-size:10px;font-weight:900;letter-spacing:.055em;text-transform:uppercase;margin:0 0 6px}
.field select,.field input[type="text"],.field input:not([type]),.field textarea{
  display:block;width:100%;border:1px solid #d7e0ea;border-radius:9px;background:#fbfcfe;color:#1a2c43;
  min-height:39px;padding:9px 10px;outline:none;transition:border-color .15s,box-shadow .15s
}
.field select:focus,.field input:focus,.field textarea:focus{border-color:#6ca7e2;box-shadow:0 0 0 3px rgba(33,116,199,.11);background:#fff}
.field textarea{min-height:65px;resize:vertical;line-height:1.4}
.field select:disabled,.field input:disabled,.field textarea:disabled{background:#f4f6f8;color:#8794a3;cursor:not-allowed}
.photo-tools{display:grid;grid-template-columns:minmax(220px,1fr) minmax(180px,.8fr);gap:11px;margin:12px 0 0 42px;padding-top:11px;border-top:1px dashed #e4eaf1}
.file-picker{display:flex;align-items:center;gap:10px;border:1px dashed #b6c9dc;background:#f7faff;border-radius:9px;padding:8px 10px;min-height:42px}
.file-picker input{min-width:0;width:100%;font-size:10px;color:#6c7c8e}
.file-note{font-size:10px;color:#718198;margin-top:4px}
[hidden]{display:none!important}
.photo-preview{display:flex;align-items:center;gap:10px;margin:10px 0 0 42px;padding:8px;background:#f6f9fc;border-radius:9px}
.photo-preview img{width:64px;height:48px;object-fit:cover;border-radius:6px;border:1px solid #dbe4ee}
.photo-preview span{font-size:11px;color:#50637a;overflow-wrap:anywhere}
.saved-photos{display:flex;gap:7px;flex-wrap:wrap;margin:10px 0 0 42px}
.saved-photos a{display:inline-flex;align-items:center;gap:6px;text-decoration:none;padding:6px 9px;border-radius:8px;background:#eef6ff;color:#155a9c;font-size:10px;font-weight:800;border:1px solid #d5e8fa}
.saved-photos a:hover{background:#dfefff}
.form-dock{display:flex;justify-content:space-between;align-items:center;gap:15px;margin-top:14px;padding:13px 15px;background:#fff;border:1px solid #e1e8f0;border-radius:13px;box-shadow:0 9px 24px rgba(9,31,58,.08);position:sticky;bottom:10px;z-index:4}
.form-dock p{margin:0;color:#718197;font-size:10px}
.button{display:inline-flex;justify-content:center;align-items:center;gap:8px;border:0;border-radius:9px;padding:11px 16px;font-weight:900;font-size:11px;text-decoration:none;cursor:pointer;transition:transform .15s,filter .15s}
.button:hover{transform:translateY(-1px);filter:brightness(1.04)}
.button:disabled{opacity:.55;cursor:not-allowed;transform:none}
.button-primary{color:#fff;background:linear-gradient(100deg,#e31e2f,#b81728);box-shadow:0 6px 16px rgba(209,28,47,.23)}
.button-secondary{color:#153b65;background:#edf5ff;border:1px solid #d9e9fb}
.button-success{color:#fff;background:linear-gradient(105deg,#16885c,#0b6846);box-shadow:0 6px 16px rgba(20,132,91,.2);width:100%}
.side-column{position:sticky;top:16px;display:grid;gap:13px}
.side-card{background:#fff;border:1px solid #e0e7ef;border-radius:15px;padding:16px;box-shadow:0 8px 24px rgba(8,29,54,.05)}
.side-card.dark{color:#fff;background:linear-gradient(145deg,#071a32,#0c3764);border-color:#0c2a4d;box-shadow:0 13px 28px rgba(6,25,48,.17);position:relative;overflow:hidden}
.side-card.dark:after{content:"";position:absolute;right:-40px;top:-55px;width:120px;height:170px;transform:rotate(35deg);background:rgba(227,30,47,.18)}
.side-heading{font-size:12px;font-weight:950;margin:0 0 13px;letter-spacing:.02em}
.progress-row{display:flex;justify-content:space-between;align-items:flex-end;gap:10px}
.progress-big{font-size:33px;font-weight:1000;letter-spacing:-.06em;line-height:1}
.progress-caption{font-size:10px;color:#b5cae0;margin-top:5px}
.progress-count{font-size:11px;color:#dceafa;font-weight:800}
.progress-track{height:9px;border-radius:99px;background:rgba(255,255,255,.14);margin:15px 0 13px;overflow:hidden}
.progress-fill{height:100%;width:var(--progress);border-radius:99px;background:linear-gradient(90deg,#e31e2f,#f6a329);transition:width .2s}
.progress-breakdown{display:grid;grid-template-columns:repeat(3,1fr);gap:7px}
.progress-stat{padding:9px 7px;border:1px solid rgba(255,255,255,.14);background:rgba(255,255,255,.055);border-radius:9px;text-align:center}
.progress-stat b{display:block;font-size:17px;line-height:1.1}
.progress-stat span{display:block;color:#b9cce0;font-size:9px;font-weight:800;margin-top:4px}
.progress-stat.pass b{color:#66d5a2}.progress-stat.attention b{color:#ffc36b}.progress-stat.fail b{color:#ff8790}
.legend{display:grid;gap:9px}
.legend-row{display:flex;align-items:center;justify-content:space-between;gap:10px;font-size:11px;color:#53677f}
.legend-left{display:flex;align-items:center;gap:8px}
.legend-dot{width:8px;height:8px;border-radius:50%}
.legend-dot.pass{background:#1d9b6b}.legend-dot.attention{background:#e3a13c}.legend-dot.fail{background:#d84450}.legend-dot.pending{background:#aab5c2}
.legend-row b{font-size:11px;color:#213951}
.side-divider{height:1px;background:#e9eef3;margin:14px 0}
.quick-nav{display:grid;gap:6px}
.quick-nav a{display:flex;align-items:center;justify-content:space-between;gap:8px;text-decoration:none;padding:8px 9px;border-radius:8px;background:#f6f8fb;color:#52677f;font-size:10px;font-weight:800}
.quick-nav a:hover{background:#edf5ff;color:#145a9f}
.quick-nav small{color:#8593a4;font-size:9px}
.guidance{font-size:11px;color:#65768b;line-height:1.55;margin:0}
.guidance strong{color:#253e59}
.locked-banner{display:flex;align-items:center;gap:10px;padding:13px 15px;border-radius:12px;background:#eaf7f0;border:1px solid #bee8d1;color:#146747;font-weight:800;font-size:12px;margin-bottom:12px}
.footer-note{text-align:center;color:#91a0b1;font-size:10px;margin:27px 0 0}
@media(max-width:1080px){.workspace{grid-template-columns:minmax(0,1fr) 275px}.point-fields{grid-template-columns:150px minmax(145px,.8fr) minmax(190px,1.4fr)}}
@media(max-width:850px){.shell{padding:17px 16px 40px}.workspace{grid-template-columns:1fr}.side-column{position:static;grid-template-columns:repeat(2,minmax(0,1fr))}.side-card.dark{grid-column:1/-1}.summary-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.point-fields{grid-template-columns:1fr 1fr;margin-left:0}.point-fields .remarks{grid-column:1/-1}.photo-tools,.photo-preview,.saved-photos{margin-left:0}}
@media(max-width:560px){
  .am-topbar{padding:0 14px;min-height:57px}.brand-mark{width:34px;height:34px}.brand-name{font-size:11px}.brand-sub{font-size:8px}.topbar-right{font-size:10px}.top-pill{padding:6px 8px}
  .shell{padding:13px 11px 32px}.hero{padding:21px 18px;border-radius:16px}.hero-content{align-items:flex-start}.hero-mark{min-width:65px}.hero-mark strong{font-size:27px}.hero-mark span{font-size:7px}.hero:after{font-size:125px;right:13px}.hero:before{right:6%;width:130px}
  .hero h1{font-size:25px}.hero-copy{font-size:11px}.hero-meta{gap:6px}.hero-chip{font-size:9px;padding:6px 8px}
  .summary-grid{gap:8px;margin:12px 0}.summary-card{padding:11px 12px}.summary-card-value{font-size:12px}.summary-card-label{font-size:9px}
  .section-heading{align-items:flex-start;flex-direction:column;gap:4px}.section-heading h2{font-size:18px}
  .category-head{padding:10px 12px}.point-card{padding:13px 11px}.point-head{gap:7px}.point-title-wrap{gap:8px}.point-number{width:28px;height:28px;flex-basis:28px}.point-heading h4{font-size:12px}.point-key{font-size:8px;padding:4px 5px}
  .point-fields{grid-template-columns:1fr;gap:10px;margin-top:11px}.point-fields .remarks{grid-column:auto}.photo-tools{grid-template-columns:1fr}.side-column{grid-template-columns:1fr}.side-card.dark{grid-column:auto}
  .form-dock{align-items:stretch;flex-direction:column;position:static}.form-dock .button{width:100%}.form-dock p{text-align:center}
}
</style>
</head>
<body>
<header class="am-topbar">
  <div class="brand-lockup">
    <span class="brand-mark">AM</span>
    <span><span class="brand-name">ASSAM MOTORS</span><span class="brand-sub">WORKSHOP MANAGEMENT ERP</span></span>
  </div>
  <div class="topbar-right"><span class="top-pill">STAFF WORKSPACE</span><span>My PDI Work</span></div>
</header>

<main class="shell">
  <div class="breadcrumb"><span>Staff Portal</span><span class="sep">/</span><span>My PDI Work</span><span class="sep">/</span><strong>{{ $order->order_no }}</strong></div>

  <section class="hero">
    <div class="hero-content">
      <div>
        <div class="eyebrow">Workshop Operations · Digital Inspection</div>
        <h1>Vehicle PDI Inspection</h1>
        <p class="hero-copy">Complete the vehicle condition check with actual observations, measurements and photo evidence. Every finding becomes part of the customer PDI report.</p>
        <div class="hero-meta">
          <span class="hero-chip"><span class="dot"></span>{{ $order->order_no }}</span>
          <span class="hero-chip">{{ str_replace('_',' ', $order->status) }}</span>
          <span class="hero-chip">{{ $order->template_code }} CHECKLIST</span>
        </div>
        <a class="back-link" href="{{ route('staff.portal') }}">← Back to Staff Portal</a>
      </div>
      <div class="hero-mark"><strong>PDI</strong><span>QUALITY CHECK</span></div>
    </div>
  </section>

  @if(session('status'))<div class="flash success">✓ {{ session('status') }}</div>@endif
  @if($errors->any())
    <div class="flash error"><strong>Please correct the following:</strong><ul class="error-list">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
  @endif
  @if($locked)
    <div class="locked-banner">✓ This PDI has been submitted and is locked for Admin Review.</div>
  @endif

  <section class="summary-grid">
    <div class="summary-card"><span class="summary-card-label">Customer</span><strong class="summary-card-value">{{ $customerName ?: ('Customer #'.$order->customer_id) }}</strong><div class="summary-card-sub">PDI customer</div></div>
    <div class="summary-card red"><span class="summary-card-label">Job Card</span><strong class="summary-card-value">{{ $jobCard->job_no ?? (!empty($order->job_card_id) ? 'JC #'.$order->job_card_id : 'Not linked') }}</strong><div class="summary-card-sub">Linked workshop record</div></div>
    <div class="summary-card"><span class="summary-card-label">Vehicle</span><strong class="summary-card-value">{{ $order->vehicle_label_snapshot ?: ('Vehicle #'.$order->vehicle_id) }}</strong><div class="summary-card-sub">{{ $order->delivery_condition }} DELIVERY</div></div>
    <div class="summary-card red"><span class="summary-card-label">Fuel / Template</span><strong class="summary-card-value">{{ $order->vehicle_fuel_snapshot }} · {{ $order->template_code }}</strong><div class="summary-card-sub">{{ $totalPoints }} inspection points</div></div>
  </section>

  <div class="workspace">
    <section class="main-column">
      <div class="section-heading">
        <div><h2>Inspection Checklist</h2><p>Inspect each point carefully. Record only actual condition and measured values.</p></div>
        <span class="live-count"><span id="reviewed-count">{{ $reviewedPoints }}</span> / {{ $totalPoints }} reviewed</span>
      </div>

      <nav class="category-nav" aria-label="Checklist categories">
        @foreach($groupedAnswers as $category => $categoryAnswers)
          <a href="#category-{{ $loop->index }}">{{ $category }} <small>({{ $categoryAnswers->count() }})</small></a>
        @endforeach
      </nav>

      <form id="pdi-progress-form" method="post" action="{{ route('staff.pdi.save', $order->id) }}" enctype="multipart/form-data">
        @csrf
        @foreach($groupedAnswers as $category => $categoryAnswers)
          <section class="category-section" id="category-{{ $loop->index }}">
            <div class="category-head">
              <div class="category-title"><span class="category-icon">{{ str_pad((string)($loop->index + 1),2,'0',STR_PAD_LEFT) }}</span><div><h3>{{ $category }}</h3><span>Inspection area {{ $loop->index + 1 }}</span></div></div>
              <span class="category-total">{{ $categoryAnswers->count() }} POINTS</span>
            </div>
            @foreach($categoryAnswers as $answer)
              @php($i = $pointIndex++)
              @php($pointStatus = old("answers.$i.status", $answer->status))
              <article class="point-card" data-point-card data-state="{{ $pointStatus }}">
                <div class="point-head">
                  <div class="point-title-wrap">
                    <span class="point-number">{{ str_pad((string)($i + 1),2,'0',STR_PAD_LEFT) }}</span>
                    <div class="point-heading">
                      <h4>{{ $answer->point_label }} @if($answer->required)<span class="required">*</span>@endif</h4>
                      <span class="point-category">{{ $answer->category ?: 'General Inspection' }} @if($answer->required) · Required check @endif</span>
                    </div>
                  </div>
                  <span class="point-key">{{ $answer->point_key }}</span>
                </div>

                <div class="point-fields">
                  <div class="field">
                    <label for="pdi-status-{{ $i }}">Inspection result</label>
                    <select class="status-select" data-status-select id="pdi-status-{{ $i }}" name="answers[{{ $i }}][status]" {{ $locked?'disabled':'' }}>
                      @foreach(['NOT_TESTED'=>'Not tested','PASS'=>'Pass','ATTENTION'=>'Attention','FAIL'=>'Fail','NOT_APPLICABLE'=>'Not applicable'] as $value=>$label)
                        <option value="{{ $value }}" @selected($pointStatus === $value)>{{ $label }}</option>
                      @endforeach
                    </select>
                  </div>
                  <div class="field">
                    <label for="pdi-reading-{{ $i }}">Reading / measurement</label>
                    <input id="pdi-reading-{{ $i }}" name="answers[{{ $i }}][reading]" value="{{ old("answers.$i.reading", $answer->reading) }}" placeholder="Enter actual reading" {{ $locked?'disabled':'' }}>
                  </div>
                  <div class="field remarks">
                    <label for="pdi-remarks-{{ $i }}">Remarks / findings</label>
                    <textarea id="pdi-remarks-{{ $i }}" name="answers[{{ $i }}][remarks]" placeholder="Condition observed, fault code, measured value or explanation" {{ $locked?'disabled':'' }}>{{ old("answers.$i.remarks", $answer->remarks) }}</textarea>
                  </div>
                </div>

                @if(!$locked)
                  <div class="photo-tools">
                    <div class="field">
                      <label for="pdi-photo-{{ $i }}">Photo evidence · Optional</label>
                      <div class="file-picker"><input class="photo-input" data-photo-input="{{ $i }}" id="pdi-photo-{{ $i }}" type="file" name="photos[{{ $answer->point_key }}]" accept="image/*"></div>
                      <div class="file-note">Attach a clear image for this inspection point.</div>
                    </div>
                    <div class="field">
                      <label for="pdi-caption-{{ $i }}">Photo caption</label>
                      <input id="pdi-caption-{{ $i }}" name="captions[{{ $answer->point_key }}]" maxlength="240" placeholder="Describe the evidence photo">
                    </div>
                  </div>
                  <div class="photo-preview" data-photo-preview="{{ $i }}" hidden><img alt="Selected photo preview" hidden><span></span></div>
                @endif

                @php($pointPhotos = $photosByPoint->get($answer->point_key, collect()))
                @if($pointPhotos->isNotEmpty())
                  <div class="saved-photos">
                    @foreach($pointPhotos as $photo)
                      <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($photo->path) }}" target="_blank" rel="noopener">▧ View saved photo{{ $photo->caption ? ': '.$photo->caption : '' }}</a>
                    @endforeach
                  </div>
                @endif
                <input type="hidden" name="answers[{{ $i }}][point_key]" value="{{ $answer->point_key }}">
              </article>
            @endforeach
          </section>
        @endforeach

        @if(!$locked)
          <div class="form-dock">
            <p>Save your progress at any time. Unsaved changes will not be included in the report.</p>
            <button class="button button-primary" type="submit">Save PDI Progress →</button>
          </div>
        @endif
      </form>
    </section>

    <aside class="side-column">
      <section class="side-card dark">
        <h3 class="side-heading">Inspection Progress</h3>
        <div class="progress-row"><div><div class="progress-big" id="progress-percent">{{ $progressPercent }}%</div><div class="progress-caption">Checklist reviewed</div></div><div class="progress-count"><span id="progress-numerator">{{ $reviewedPoints }}</span> / {{ $totalPoints }} points</div></div>
        <div class="progress-track"><div class="progress-fill" id="progress-fill" style="--progress:{{ $progressPercent }}%"></div></div>
        <div class="progress-breakdown">
          <div class="progress-stat pass"><b id="pass-count">{{ $passPoints }}</b><span>PASS</span></div>
          <div class="progress-stat attention"><b id="attention-count">{{ $attentionPoints }}</b><span>ATTENTION</span></div>
          <div class="progress-stat fail"><b id="fail-count">{{ $failPoints }}</b><span>FAIL</span></div>
        </div>
      </section>

      <section class="side-card">
        <h3 class="side-heading">Result Guide</h3>
        <div class="legend">
          <div class="legend-row"><span class="legend-left"><i class="legend-dot pass"></i>Pass</span><b>Normal condition</b></div>
          <div class="legend-row"><span class="legend-left"><i class="legend-dot attention"></i>Attention</span><b>Needs attention</b></div>
          <div class="legend-row"><span class="legend-left"><i class="legend-dot fail"></i>Fail</span><b>Not acceptable</b></div>
          <div class="legend-row"><span class="legend-left"><i class="legend-dot pending"></i>Not tested</span><b>Still pending</b></div>
        </div>
      </section>

      <section class="side-card">
        <h3 class="side-heading">Quick Navigation</h3>
        <div class="quick-nav">
          @foreach($groupedAnswers as $category => $categoryAnswers)
            <a href="#category-{{ $loop->index }}"><span>{{ $category }}</span><small>{{ $categoryAnswers->count() }} pts ↗</small></a>
          @endforeach
        </div>
      </section>

      <section class="side-card">
        <h3 class="side-heading">Before You Submit</h3>
        <p class="guidance"><strong>Record facts, not assumptions.</strong> Add actual readings wherever applicable. Explain every Attention or Fail finding clearly. Attach photos where they help the Admin Review.</p>
        @if(!$locked)
          <div class="side-divider"></div>
          <button class="button button-secondary" type="submit" form="pdi-progress-form" style="width:100%">Save Progress</button>
          <div style="height:9px"></div>
          <form id="submit-pdi-form" method="post" action="{{ route('staff.pdi.submit', $order->id) }}" onsubmit="return confirm('Submit this PDI for Admin Review? You will not be able to edit it after submission.')">
            @csrf
            <button class="button button-success" type="submit">Submit for Admin Review ✓</button>
          </form>
          <p class="guidance" style="margin-top:9px;font-size:9px">Submission locks the checklist for staff editing.</p>
        @else
          <div class="side-divider"></div>
          <span class="top-pill" style="display:inline-block;background:#eaf7f0;color:#146747;border-color:#bee8d1">SUBMITTED</span>
        @endif
      </section>
    </aside>
  </div>

  <div class="footer-note">ASSAM MOTORS · WORKSHOP MANAGEMENT ERP · DIGITAL PDI RECORD</div>
</main>

<script>
(() => {
  const total = {{ $totalPoints }};
  const statusSelects = Array.from(document.querySelectorAll('[data-status-select]'));
  const reviewedNode = document.getElementById('reviewed-count');
  const numeratorNode = document.getElementById('progress-numerator');
  const percentNode = document.getElementById('progress-percent');
  const fillNode = document.getElementById('progress-fill');
  const passNode = document.getElementById('pass-count');
  const attentionNode = document.getElementById('attention-count');
  const failNode = document.getElementById('fail-count');

  function refreshProgress() {
    const counts = {PASS:0, ATTENTION:0, FAIL:0, NOT_TESTED:0, NOT_APPLICABLE:0};
    statusSelects.forEach(select => {
      const value = counts[select.value] === undefined ? 'NOT_TESTED' : select.value;
      counts[value]++;
      const card = select.closest('[data-point-card]');
      if (card) card.dataset.state = select.value;
    });
    const reviewed = total - counts.NOT_TESTED;
    const percent = total > 0 ? Math.round((reviewed / total) * 100) : 0;
    if (reviewedNode) reviewedNode.textContent = reviewed;
    if (numeratorNode) numeratorNode.textContent = reviewed;
    if (percentNode) percentNode.textContent = percent + '%';
    if (fillNode) fillNode.style.setProperty('--progress', percent + '%');
    if (passNode) passNode.textContent = counts.PASS;
    if (attentionNode) attentionNode.textContent = counts.ATTENTION;
    if (failNode) failNode.textContent = counts.FAIL;
  }
  statusSelects.forEach(select => select.addEventListener('change', refreshProgress));

  document.querySelectorAll('[data-photo-input]').forEach(input => {
    let previousObjectUrl = null;
    input.addEventListener('change', () => {
      const preview = document.querySelector('[data-photo-preview="' + input.dataset.photoInput + '"]');
      if (!preview) return;
      const file = input.files && input.files[0];
      const image = preview.querySelector('img');
      const caption = preview.querySelector('span');

      if (previousObjectUrl) {
        URL.revokeObjectURL(previousObjectUrl);
        previousObjectUrl = null;
      }

      // Keep the preview completely hidden until a real image file is selected.
      preview.hidden = true;
      image.hidden = true;
      image.removeAttribute('src');
      caption.textContent = '';

      if (!file || !file.type || !file.type.startsWith('image/')) return;

      previousObjectUrl = URL.createObjectURL(file);
      image.src = previousObjectUrl;
      image.hidden = false;
      caption.textContent = file.name + ' · ' + Math.max(1, Math.round(file.size / 1024)) + ' KB';
      preview.hidden = false;
    });
  });

  refreshProgress();
})();
</script>
</body>
</html>
