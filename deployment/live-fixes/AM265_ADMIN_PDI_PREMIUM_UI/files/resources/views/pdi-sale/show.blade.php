{{-- AM265_ADMIN_PDI_PREMIUM_UI_20261231 --}}
@php
    $pdiStatus = strtoupper((string) ($pdi->status ?? 'DRAFT'));
    $totalPoints = $answers->count();
    $reviewedPoints = $answers->where('status', '!=', 'NOT_TESTED')->count();
    $pendingPoints = max(0, $totalPoints - $reviewedPoints);
    $passPoints = $answers->where('status', 'PASS')->count();
    $attentionPoints = $answers->where('status', 'ATTENTION')->count();
    $failPoints = $answers->where('status', 'FAIL')->count();
    $progressPercent = $totalPoints > 0 ? (int) round(($reviewedPoints / $totalPoints) * 100) : 0;
    $groupedAnswers = $answers->groupBy(fn ($answer) => trim((string) ($answer->category ?? '')) ?: 'General Inspection');
    $jobCardLabel = $jobCard->job_no ?? (!empty($pdi->job_card_id) ? 'JC #'.$pdi->job_card_id : 'Not linked');
    $assignedInspector = collect($staff)->firstWhere('id', (int) ($pdi->inspector_id ?? 0));
    $assignedInspectorName = $assignedInspector
        ? ($assignedInspector->name ?? $assignedInspector->full_name ?? $assignedInspector->email ?? ('User #'.$assignedInspector->id))
        : 'Not assigned';
    $pointIndex = 0;
    $statusClass = match ($pdiStatus) {
        'APPROVED' => 'approved',
        'SUBMITTED', 'UNDER_REVIEW' => 'review',
        'REJECTED' => 'rejected',
        'ASSIGNED', 'IN_PROGRESS' => 'active',
        default => 'draft',
    };
    $photosByPoint = $photosByPoint ?? collect();
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#071a32">
<title>{{ $pdi->order_no }} · Assam Motors Admin PDI</title>
<style>
:root{
 --navy:#071a32;--navy2:#0b2b50;--navy3:#123d6b;--red:#e31e2f;--redDark:#b81524;
 --blue:#176dcc;--ink:#14243a;--muted:#68788d;--line:#e2e8f0;--canvas:#edf2f8;
 --green:#16845b;--amber:#b96b0b;--danger:#c52c39;--shadow:0 14px 34px rgba(8,28,54,.09)
}
*{box-sizing:border-box}
html{scroll-behavior:smooth}
body{margin:0;background:var(--canvas);color:var(--ink);font:14px/1.45 Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",Arial,sans-serif}
a{color:inherit}button,input,select,textarea{font:inherit}
.am-topbar{min-height:64px;background:linear-gradient(105deg,#06152b 0%,#0b2f58 68%,#071a32 100%);color:#fff;display:flex;align-items:center;justify-content:space-between;padding:0 max(22px,calc((100vw - 1450px)/2));border-bottom:3px solid var(--red)}
.brand-lockup{display:flex;align-items:center;gap:12px;font-weight:900;letter-spacing:.06em}
.brand-mark{width:40px;height:40px;border:2px solid rgba(255,255,255,.72);border-radius:50%;display:grid;place-items:center;font-size:13px;font-weight:950;position:relative;box-shadow:inset 0 0 0 3px rgba(227,30,47,.28)}
.brand-mark:after{content:"";position:absolute;width:16px;height:4px;background:var(--red);right:-5px;bottom:3px;transform:rotate(-38deg);border-radius:3px}
.brand-name{display:block;font-size:13px;line-height:1.1}.brand-sub{display:block;color:#a9c1dd;font-size:9px;letter-spacing:.2em;margin-top:4px}
.topbar-right{display:flex;align-items:center;gap:12px;color:#dbe7f5;font-size:12px}
.top-pill{border:1px solid rgba(255,255,255,.2);border-radius:99px;padding:7px 12px;background:rgba(255,255,255,.06);font-weight:800;letter-spacing:.08em}
.shell{max-width:1450px;margin:0 auto;padding:22px 26px 54px}
.breadcrumb{font-size:12px;color:#77869a;margin:0 0 14px;display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.breadcrumb strong{color:#344b66}.breadcrumb .sep{color:#a7b4c3}
.hero{overflow:hidden;position:relative;border-radius:22px;padding:27px 30px 25px;color:#fff;background:radial-gradient(ellipse at 84% 15%,rgba(44,118,190,.38),transparent 36%),linear-gradient(112deg,#06162c 0%,#0a2e55 58%,#071a32 100%);box-shadow:0 18px 42px rgba(5,24,48,.19);isolation:isolate}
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
.hero-mark{min-width:150px;text-align:right}.hero-mark strong{display:block;font-size:37px;line-height:1;font-weight:1000;letter-spacing:-.07em}.hero-mark span{display:block;color:#b4cae1;letter-spacing:.2em;font-size:9px;font-weight:900;margin-top:7px}
.hero-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:17px}
.button{display:inline-flex;justify-content:center;align-items:center;gap:8px;border:0;border-radius:9px;padding:10px 14px;font-weight:900;font-size:11px;text-decoration:none;cursor:pointer;transition:transform .15s,filter .15s}
.button:hover{transform:translateY(-1px);filter:brightness(1.04)}
.button-primary{color:#fff;background:linear-gradient(100deg,#e31e2f,#b81728);box-shadow:0 6px 16px rgba(209,28,47,.23)}
.button-secondary{color:#153b65;background:#edf5ff;border:1px solid #d9e9fb}
.button-dark{color:#fff;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.22)}
.summary-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:17px 0}
.summary-card{background:#fff;border:1px solid #e3eaf2;border-radius:14px;padding:13px 15px;box-shadow:0 5px 18px rgba(10,33,59,.035);min-width:0;position:relative;overflow:hidden}
.summary-card:before{content:"";position:absolute;left:0;top:12px;bottom:12px;width:3px;border-radius:4px;background:#1a6ec4}
.summary-card.red:before{background:var(--red)}.summary-card.green:before{background:#1c9a69}
.summary-label{display:block;color:#7b899a;font-size:10px;font-weight:900;letter-spacing:.1em;text-transform:uppercase;margin-bottom:5px}
.summary-value{display:block;color:#152b45;font-size:14px;font-weight:900;overflow-wrap:anywhere;line-height:1.25}
.summary-sub{font-size:10px;color:#8794a5;margin-top:4px}
.flash{padding:12px 15px;border-radius:11px;margin:12px 0;font-size:13px;font-weight:700}
.flash.success{color:#116744;background:#e7f8ef;border:1px solid #bcebd0}.flash.error{color:#a91e2c;background:#fff0f1;border:1px solid #f3c5c9}
.error-list{margin:7px 0 0;padding-left:20px}
.status-tag{display:inline-flex;align-items:center;gap:6px;border-radius:99px;padding:6px 10px;font-size:10px;font-weight:950;letter-spacing:.06em}
.status-tag.approved{color:#116744;background:#e7f8ef}.status-tag.review{color:#945a0b;background:#fff4df}.status-tag.rejected{color:#a91e2c;background:#fff0f1}.status-tag.active{color:#155a9f;background:#edf5ff}.status-tag.draft{color:#66788a;background:#f1f4f7}
.workspace{display:grid;grid-template-columns:minmax(0,1fr) 310px;gap:17px;align-items:start}
.main-column{min-width:0}.section-heading{display:flex;justify-content:space-between;align-items:flex-end;gap:14px;margin:4px 2px 12px}
.section-heading h2{font-size:20px;margin:0;color:#102b49;font-weight:950;letter-spacing:-.025em}.section-heading p{font-size:11px;color:#7b8999;margin:4px 0 0}
.live-count{font-size:11px;color:#4d6178;font-weight:800;white-space:nowrap}
.category-nav{display:flex;gap:8px;overflow-x:auto;padding:2px 1px 12px;margin-bottom:1px;scrollbar-width:thin}
.category-nav a{white-space:nowrap;text-decoration:none;background:#fff;border:1px solid #dce5ef;color:#52657a;border-radius:99px;padding:7px 11px;font-size:11px;font-weight:800}
.category-nav a:hover{border-color:#87b6e8;color:#155ba4;background:#f4f9ff}
.category-section{margin-top:13px;scroll-margin-top:18px}
.category-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 15px;background:linear-gradient(105deg,#0b2a4d,#103c68);color:#fff;border-radius:13px 13px 0 0}
.category-title{display:flex;align-items:center;gap:10px;min-width:0}.category-icon{width:29px;height:29px;display:grid;place-items:center;border-radius:9px;background:rgba(255,255,255,.13);font-size:13px;font-weight:900}
.category-title h3{font-size:13px;margin:0;font-weight:900;letter-spacing:.01em}.category-title span{display:block;color:#adc5df;font-size:10px;margin-top:2px}
.category-total{font-size:10px;color:#d9e8f8;white-space:nowrap}
.point-card{background:#fff;border:1px solid #e0e7ef;border-top:0;padding:15px 16px;position:relative}
.point-card:last-child{border-radius:0 0 13px 13px}.point-card+.point-card{border-top:1px solid #edf1f5}
.point-card[data-state="PASS"]{box-shadow:inset 3px 0 #1c9a69}.point-card[data-state="ATTENTION"]{box-shadow:inset 3px 0 #e09a28}.point-card[data-state="FAIL"]{box-shadow:inset 3px 0 #d83c49}
.point-head{display:flex;justify-content:space-between;align-items:flex-start;gap:12px}
.point-title-wrap{display:flex;gap:11px;min-width:0}.point-number{flex:0 0 31px;width:31px;height:31px;border-radius:10px;display:grid;place-items:center;background:#eef4fb;color:#145a9f;font-size:12px;font-weight:950}
.point-heading h4{font-size:13px;line-height:1.35;margin:1px 0 4px;font-weight:900;color:#1c2d43}.point-category{font-size:10px;color:#8795a6}
.required{color:var(--red);font-weight:1000;margin-left:2px}
.point-key{font:10px/1.3 ui-monospace,SFMono-Regular,Consolas,monospace;color:#95a2b1;background:#f5f7fa;border:1px solid #e9edf2;border-radius:6px;padding:5px 7px;white-space:nowrap}
.point-detail-grid{display:grid;grid-template-columns:160px minmax(0,1fr) minmax(0,1.4fr);gap:10px;margin:13px 0 0 42px}
.detail-box{min-width:0;background:#f7f9fc;border:1px solid #e8edf3;border-radius:9px;padding:9px 10px}
.detail-label{display:block;color:#8492a3;font-size:9px;font-weight:900;letter-spacing:.09em;text-transform:uppercase;margin-bottom:5px}
.detail-value{font-size:11px;color:#2a3e56;font-weight:700;overflow-wrap:anywhere;white-space:pre-wrap}
.result-pill{display:inline-flex;align-items:center;border-radius:99px;padding:5px 9px;font-size:9px;font-weight:950;letter-spacing:.06em}
.result-pill.PASS{color:#116744;background:#e7f8ef}.result-pill.ATTENTION{color:#8e570c;background:#fff3dc}.result-pill.FAIL{color:#a91e2c;background:#fff0f1}.result-pill.NOT_TESTED{color:#64748b;background:#eef2f7}.result-pill.NOT_APPLICABLE{color:#475569;background:#e8edf2}
.saved-photos{display:flex;gap:7px;flex-wrap:wrap;margin:11px 0 0 42px}
.saved-photos a{display:inline-flex;align-items:center;gap:6px;text-decoration:none;padding:6px 9px;border-radius:8px;background:#eef6ff;color:#155a9c;font-size:10px;font-weight:800;border:1px solid #d5e8fa}
.saved-photos a:hover{background:#dfefff}.saved-photos img{width:44px;height:34px;object-fit:cover;border-radius:5px}
.side-column{position:sticky;top:16px;display:grid;gap:13px}
.side-card{background:#fff;border:1px solid #e0e7ef;border-radius:15px;padding:16px;box-shadow:0 8px 24px rgba(8,29,54,.05)}
.side-card.dark{color:#fff;background:linear-gradient(145deg,#071a32,#0c3764);border-color:#0c2a4d;box-shadow:0 13px 28px rgba(6,25,48,.17);position:relative;overflow:hidden}
.side-card.dark:after{content:"";position:absolute;right:-40px;top:-55px;width:120px;height:170px;transform:rotate(35deg);background:rgba(227,30,47,.18)}
.side-heading{font-size:12px;font-weight:950;margin:0 0 13px;letter-spacing:.02em}
.progress-row{display:flex;justify-content:space-between;align-items:flex-end;gap:10px}
.progress-big{font-size:33px;font-weight:1000;letter-spacing:-.06em;line-height:1}
.progress-caption{font-size:10px;color:#b5cae0;margin-top:5px}.progress-count{font-size:11px;color:#dceafa;font-weight:800}
.progress-track{height:9px;border-radius:99px;background:rgba(255,255,255,.14);margin:15px 0 13px;overflow:hidden}
.progress-fill{height:100%;width:var(--progress);border-radius:99px;background:linear-gradient(90deg,#e31e2f,#f6a329)}
.progress-breakdown{display:grid;grid-template-columns:repeat(3,1fr);gap:7px}
.progress-stat{padding:9px 7px;border:1px solid rgba(255,255,255,.14);background:rgba(255,255,255,.055);border-radius:9px;text-align:center}
.progress-stat b{display:block;font-size:17px;line-height:1.1}.progress-stat span{display:block;color:#b9cce0;font-size:9px;font-weight:800;margin-top:4px}
.progress-stat.pass b{color:#66d5a2}.progress-stat.attention b{color:#ffc36b}.progress-stat.fail b{color:#ff8790}
.form-field{display:grid;gap:6px;margin-top:10px}.form-field label{display:block;color:#64758a;font-size:10px;font-weight:900;letter-spacing:.06em;text-transform:uppercase}
.form-field select,.form-field textarea{width:100%;border:1px solid #d7e0ea;border-radius:9px;background:#fbfcfe;color:#1a2c43;padding:9px 10px;outline:none}
.form-field select:focus,.form-field textarea:focus{border-color:#6ca7e2;box-shadow:0 0 0 3px rgba(33,116,199,.11);background:#fff}
.form-field textarea{min-height:74px;resize:vertical}
.side-divider{height:1px;background:#e9eef3;margin:14px 0}
.mini-info{font-size:10px;color:#75859a;line-height:1.5;margin:9px 0 0}
.assigned-banner{padding:9px 10px;background:#f2f7fc;border:1px solid #e1ebf5;color:#35526f;border-radius:9px;font-size:10px;line-height:1.45;margin-top:11px}
.review-result{display:grid;gap:8px}.review-result p{margin:0;font-size:11px;color:#52677e;line-height:1.5}.review-result strong{color:#243c56}
.quick-nav{display:grid;gap:6px}.quick-nav a{display:flex;align-items:center;justify-content:space-between;gap:8px;text-decoration:none;padding:8px 9px;border-radius:8px;background:#f6f8fb;color:#52677f;font-size:10px;font-weight:800}
.quick-nav a:hover{background:#edf5ff;color:#145a9f}.quick-nav small{color:#8593a4;font-size:9px}
.footer-note{text-align:center;color:#91a0b1;font-size:10px;margin:27px 0 0}
@media(max-width:1080px){.workspace{grid-template-columns:minmax(0,1fr) 280px}.point-detail-grid{grid-template-columns:140px minmax(0,1fr) minmax(0,1.2fr)}}
@media(max-width:850px){.shell{padding:17px 16px 40px}.workspace{grid-template-columns:1fr}.side-column{position:static;grid-template-columns:repeat(2,minmax(0,1fr))}.side-card.dark{grid-column:1/-1}.summary-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.point-detail-grid{grid-template-columns:1fr 1fr;margin-left:0}.point-detail-grid .remarks{grid-column:1/-1}.saved-photos{margin-left:0}}
@media(max-width:560px){
 .am-topbar{padding:0 14px;min-height:57px}.brand-mark{width:34px;height:34px}.brand-name{font-size:11px}.brand-sub{font-size:8px}.topbar-right{font-size:10px}.top-pill{padding:6px 8px}
 .shell{padding:13px 11px 32px}.hero{padding:21px 18px;border-radius:16px}.hero-content{align-items:flex-start}.hero-mark{min-width:65px}.hero-mark strong{font-size:27px}.hero-mark span{font-size:7px}.hero:after{font-size:125px;right:13px}.hero:before{right:6%;width:130px}
 .hero h1{font-size:25px}.hero-copy{font-size:11px}.hero-meta{gap:6px}.hero-chip{font-size:9px;padding:6px 8px}
 .summary-grid{gap:8px;margin:12px 0}.summary-card{padding:11px 12px}.summary-value{font-size:12px}.summary-label{font-size:9px}
 .section-heading{align-items:flex-start;flex-direction:column;gap:4px}.section-heading h2{font-size:18px}
 .category-head{padding:10px 12px}.point-card{padding:13px 11px}.point-card .point-head{gap:7px}.point-title-wrap{gap:8px}.point-number{width:28px;height:28px;flex-basis:28px}.point-heading h4{font-size:12px}.point-key{font-size:8px;padding:4px 5px}
 .point-detail-grid{grid-template-columns:1fr;margin:11px 0 0}.point-detail-grid .remarks{grid-column:auto}
 .side-column{grid-template-columns:1fr}.side-card.dark{grid-column:auto}.hero-actions .button{flex:1}
}
</style>
</head>
<body>
<header class="am-topbar">
 <div class="brand-lockup"><span class="brand-mark">AM</span><span><span class="brand-name">ASSAM MOTORS</span><span class="brand-sub">WORKSHOP MANAGEMENT ERP</span></span></div>
 <div class="topbar-right"><span class="top-pill">ADMIN WORKSPACE</span><span>Sales / PDI Sale</span></div>
</header>

<main class="shell">
 <div class="breadcrumb"><span>Sales</span><span class="sep">/</span><a href="{{ route('erp.am265.pdi-sale.index') }}">PDI Sale</a><span class="sep">/</span><strong>{{ $pdi->order_no }}</strong></div>

 <section class="hero">
  <div class="hero-content">
   <div>
    <div class="eyebrow">Workshop Operations · Admin Control</div>
    <h1>Customer PDI Review</h1>
    <p class="hero-copy">Review the staff inspection evidence, manage inspector assignment and record the final delivery recommendation for this vehicle.</p>
    <div class="hero-meta">
     <span class="hero-chip"><span class="dot"></span>{{ $pdi->order_no }}</span>
     <span class="hero-chip">{{ $pdi->template_code }} CHECKLIST</span>
     <span class="hero-chip">TEMPLATE SNAPSHOT v{{ $pdi->template_version }}</span>
     <span class="hero-chip"><span class="status-tag {{ $statusClass }}">{{ str_replace('_',' ', $pdiStatus) }}</span></span>
    </div>
    <div class="hero-actions">
     <a class="button button-primary" href="{{ route('erp.am265.pdi-sale.print',$pdi->id) }}" target="_blank" rel="noopener">Print / PDF ↗</a>
     <a class="button button-dark" href="{{ route('erp.am265.pdi-sale.index') }}">← Back to PDI Sale</a>
    </div>
   </div>
   <div class="hero-mark"><strong>PDI</strong><span>ADMIN REVIEW</span></div>
  </div>
 </section>

 @if(session('status'))<div class="flash success">✓ {{ session('status') }}</div>@endif
 @if($errors->any())<div class="flash error"><strong>Please check the following:</strong><ul class="error-list">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

 <section class="summary-grid">
  <div class="summary-card"><span class="summary-label">Customer</span><strong class="summary-value">{{ $pdi->customer_name_snapshot ?? ('Customer #'.$pdi->customer_id) }}</strong><div class="summary-sub">PDI customer</div></div>
  <div class="summary-card red"><span class="summary-label">Job Card</span><strong class="summary-value">{{ $jobCardLabel }}</strong><div class="summary-sub">Linked workshop record</div></div>
  <div class="summary-card"><span class="summary-label">Vehicle</span><strong class="summary-value">{{ $pdi->vehicle_label_snapshot }}</strong><div class="summary-sub">{{ $pdi->delivery_condition }} DELIVERY</div></div>
  <div class="summary-card red"><span class="summary-label">Fuel / Template</span><strong class="summary-value">{{ $pdi->vehicle_fuel_snapshot }} · {{ $pdi->template_code }}</strong><div class="summary-sub">{{ $totalPoints }} checklist points</div></div>
 </section>

 @if($pdi->override_reason)
  <div class="flash" style="background:#fff7e8;border:1px solid #f0ddb4;color:#80520d">Template override: {{ $pdi->override_reason }}</div>
 @endif

 <div class="workspace">
  <section class="main-column">
   <div class="section-heading">
    <div><h2>Staff Inspection Checklist</h2><p>Review the results, actual readings, remarks and photo evidence submitted by the inspector.</p></div>
    <span class="live-count">{{ $reviewedPoints }} / {{ $totalPoints }} reviewed</span>
   </div>

   <nav class="category-nav" aria-label="Checklist categories">
    @foreach($groupedAnswers as $category => $categoryAnswers)
     <a href="#category-{{ $loop->index }}">{{ $category }} <small>({{ $categoryAnswers->count() }})</small></a>
    @endforeach
   </nav>

   @foreach($groupedAnswers as $category => $categoryAnswers)
    <section class="category-section" id="category-{{ $loop->index }}">
     <div class="category-head">
      <div class="category-title"><span class="category-icon">{{ str_pad((string)($loop->index + 1),2,'0',STR_PAD_LEFT) }}</span><div><h3>{{ $category }}</h3><span>Inspection area {{ $loop->index + 1 }}</span></div></div>
      <span class="category-total">{{ $categoryAnswers->count() }} POINTS</span>
     </div>
     @foreach($categoryAnswers as $answer)
      @php($i = $pointIndex++)
      @php($pointPhotos = $photosByPoint->get($answer->point_key, collect()))
      <article class="point-card" data-state="{{ $answer->status }}">
       <div class="point-head">
        <div class="point-title-wrap">
         <span class="point-number">{{ str_pad((string)($i + 1),2,'0',STR_PAD_LEFT) }}</span>
         <div class="point-heading"><h4>{{ $answer->point_label }} @if($answer->required)<span class="required">*</span>@endif</h4><span class="point-category">{{ $answer->category ?: 'General Inspection' }} @if($answer->required) · Required check @endif</span></div>
        </div>
        <span class="point-key">{{ $answer->point_key }}</span>
       </div>
       <div class="point-detail-grid">
        <div class="detail-box"><span class="detail-label">Inspection Result</span><span class="result-pill {{ $answer->status }}">{{ str_replace('_',' ', $answer->status) }}</span></div>
        <div class="detail-box"><span class="detail-label">Reading / Measurement</span><div class="detail-value">{{ filled($answer->reading) ? $answer->reading : 'Not recorded' }}</div></div>
        <div class="detail-box remarks"><span class="detail-label">Remarks / Findings</span><div class="detail-value">{{ filled($answer->remarks) ? $answer->remarks : 'No remarks recorded' }}</div></div>
       </div>
       @if($pointPhotos->isNotEmpty())
        <div class="saved-photos">
         @foreach($pointPhotos as $photo)
          <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($photo->path) }}" target="_blank" rel="noopener">
           <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($photo->path) }}" alt="PDI evidence" loading="lazy">
           <span>View evidence{{ $photo->caption ? ': '.$photo->caption : '' }}</span>
          </a>
         @endforeach
        </div>
       @endif
      </article>
     @endforeach
    </section>
   @endforeach

   @if($pdiStatus === 'APPROVED' || $pdiStatus === 'REJECTED' || $pdiStatus === 'UNDER_REVIEW')
    <section class="side-card" style="margin-top:15px">
     <h3 class="side-heading">Recorded Admin Review</h3>
     <div class="review-result">
      <p><strong>Decision / Status:</strong> {{ str_replace('_',' ', $pdiStatus) }}</p>
      @if($pdi->recommendation)<p><strong>Delivery recommendation:</strong> {{ str_replace('_',' ', $pdi->recommendation) }}</p>@endif
      @if($pdi->reviewed_at)<p><strong>Reviewed at:</strong> {{ $pdi->reviewed_at }}</p>@endif
      @if($pdi->review_notes)<p><strong>Review notes:</strong><br>{{ $pdi->review_notes }}</p>@endif
     </div>
    </section>
   @endif
  </section>

  <aside class="side-column">
   <section class="side-card dark">
    <h3 class="side-heading">Inspection Progress</h3>
    <div class="progress-row"><div><div class="progress-big">{{ $progressPercent }}%</div><div class="progress-caption">Checklist reviewed by staff</div></div><div class="progress-count">{{ $reviewedPoints }} / {{ $totalPoints }} points</div></div>
    <div class="progress-track"><div class="progress-fill" style="--progress:{{ $progressPercent }}%"></div></div>
    <div class="progress-breakdown">
     <div class="progress-stat pass"><b>{{ $passPoints }}</b><span>PASS</span></div>
     <div class="progress-stat attention"><b>{{ $attentionPoints }}</b><span>ATTENTION</span></div>
     <div class="progress-stat fail"><b>{{ $failPoints }}</b><span>FAIL</span></div>
    </div>
   </section>

   <section class="side-card">
    <h3 class="side-heading">Staff Assignment</h3>
    <div class="assigned-banner"><strong>Currently assigned:</strong><br>{{ $assignedInspectorName }}</div>
    <form method="post" action="{{ route('erp.am265.pdi-sale.assign',$pdi->id) }}">
     @csrf
     <div class="form-field"><label for="inspector_id">Assign / Reassign inspector</label>
      <select id="inspector_id" name="inspector_id" required>
       <option value="">Select staff</option>
       @foreach($staff as $person)
        <option value="{{ $person->id }}" @selected((int)$pdi->inspector_id===(int)$person->id)>{{ $person->name ?? $person->full_name ?? $person->email ?? ('User #'.$person->id) }}</option>
       @endforeach
      </select>
     </div>
     <div style="margin-top:11px"><button class="button button-primary" type="submit" style="width:100%">Save Staff Assignment →</button></div>
    </form>
    <p class="mini-info">Staff PDI workflow remains separate from the regular Job Card mechanic inspection.</p>
   </section>

   @if($pdiStatus === 'SUBMITTED')
    <section class="side-card">
     <h3 class="side-heading">Admin Review Decision</h3>
     <p class="mini-info" style="margin-top:-5px">Review the checklist and evidence, then record the final decision.</p>
     <form method="post" action="{{ route('erp.am265.pdi-sale.review',$pdi->id) }}">
      @csrf
      <div class="form-field"><label for="decision">Decision</label>
       <select id="decision" name="decision" required>
        <option value="APPROVED">Approve</option>
        <option value="NEEDS_ATTENTION">Needs attention / rework</option>
        <option value="REJECTED">Reject</option>
       </select>
      </div>
      <div class="form-field"><label for="recommendation">Delivery recommendation</label>
       <select id="recommendation" name="recommendation">
        <option value="READY_FOR_DELIVERY">Ready for delivery</option>
        <option value="DELIVERY_WITH_ATTENTION">Delivery with attention</option>
        <option value="HOLD_FOR_REPAIR">Hold for repair</option>
        <option value="NOT_RECOMMENDED">Not recommended</option>
       </select>
      </div>
      <div class="form-field"><label for="review_notes">Review notes</label><textarea id="review_notes" name="review_notes" rows="4" placeholder="Record review findings, repair instructions or delivery conditions..."></textarea></div>
      <div style="margin-top:12px"><button class="button button-success" type="submit" style="width:100%">Save Admin Review ✓</button></div>
     </form>
    </section>
   @elseif(in_array($pdiStatus,['APPROVED','REJECTED','UNDER_REVIEW'],true))
    <section class="side-card">
     <h3 class="side-heading">Admin Review Status</h3>
     <span class="status-tag {{ $statusClass }}">{{ str_replace('_',' ', $pdiStatus) }}</span>
     @if($pdi->recommendation)<p class="mini-info"><strong>Recommendation:</strong> {{ str_replace('_',' ', $pdi->recommendation) }}</p>@endif
     @if($pdi->review_notes)<p class="mini-info"><strong>Notes:</strong> {{ $pdi->review_notes }}</p>@endif
    </section>
   @else
    <section class="side-card">
     <h3 class="side-heading">Admin Review</h3>
     <p class="mini-info" style="margin-top:0">The review decision becomes available after the assigned inspector submits the PDI checklist.</p>
     <span class="status-tag {{ $statusClass }}">{{ str_replace('_',' ', $pdiStatus) }}</span>
    </section>
   @endif

   <section class="side-card">
    <h3 class="side-heading">Checklist Navigation</h3>
    <div class="quick-nav">
     @foreach($groupedAnswers as $category => $categoryAnswers)
      <a href="#category-{{ $loop->index }}"><span>{{ $category }}</span><small>{{ $categoryAnswers->count() }} pts ↗</small></a>
     @endforeach
    </div>
    <div class="side-divider"></div>
    <a class="button button-secondary" href="{{ route('erp.am265.pdi-sale.print',$pdi->id) }}" target="_blank" rel="noopener" style="width:100%">Print / Download Report ↗</a>
   </section>
  </aside>
 </div>

 <div class="footer-note">ASSAM MOTORS · WORKSHOP MANAGEMENT ERP · CUSTOMER PDI ADMIN RECORD</div>
</main>
</body>
</html>
