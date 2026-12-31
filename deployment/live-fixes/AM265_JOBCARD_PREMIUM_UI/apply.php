<?php
declare(strict_types=1);

/**
 * Premium Assam Motors Job Card detail UI.
 * STAGING ONLY. Existing page markup, routes, forms and JavaScript are preserved.
 * This installer adds a scoped wrapper and CSS only, with exact-source guard,
 * backup, Blade compilation and automatic restore on failure.
 */
$root = isset($argv[1]) ? realpath($argv[1]) : false;
if (!$root || basename($root) !== 'assam-erp-staging' || !is_file($root . '/artisan')) {
    fwrite(STDERR, "AM265_STOP_NOT_EXPECTED_STAGING_ROOT\n");
    exit(2);
}

$relative = 'resources/views/job-cards/show.blade.php';
$viewPath = $root . '/' . $relative;
if (!is_file($viewPath) || !is_writable($viewPath)) {
    fwrite(STDERR, "AM265_STOP_JOB_CARD_SHOW_VIEW_MISSING_OR_NOT_WRITABLE\n");
    exit(2);
}

$source = file_get_contents($viewPath);
if ($source === false) {
    fwrite(STDERR, "AM265_STOP_JOB_CARD_SHOW_VIEW_READ_FAILED\n");
    exit(2);
}

$marker = 'AM265_JOBCARD_PREMIUM_UI_20261231';
$wrapperOpen = '<div class="am-jc-premium-page" data-am-jc-premium-ui="20261231">';
$alreadyInstalled = str_contains($source, $marker) && str_contains($source, $wrapperOpen);
if (str_contains($source, $marker) !== str_contains($source, $wrapperOpen)) {
    fwrite(STDERR, "AM265_STOP_PARTIAL_JOB_CARD_UI_PATCH_REQUIRES_REVIEW\n");
    exit(2);
}

$expectedOriginalSha = 'd75868c0e8c2e717e84624dd1676599c2baa34d92a31b2c23dc2069b91a10792';
$currentSha = hash('sha256', $source);
if (!$alreadyInstalled && !hash_equals($expectedOriginalSha, $currentSha)) {
    fwrite(STDERR, "AM265_STOP_JOB_CARD_VIEW_CHANGED_SINCE_READONLY_AUDIT_" . $currentSha . "\n");
    exit(2);
}

$sectionOpen = "@section('content')";
$sectionClose = '@endsection';
if (!$alreadyInstalled) {
    if (substr_count($source, $sectionOpen) !== 1 || substr_count($source, $sectionClose) !== 1) {
        fwrite(STDERR, "AM265_STOP_JOB_CARD_SECTION_ANCHORS_NOT_UNIQUE\n");
        exit(2);
    }
    foreach ([
        '<div class="page-head">',
        '<div class="summary-grid job-summary">',
        'nav class="am75-quick-actions',
        "@include('job-cards.lifecycle-panel')",
        '<h2 class="section-title">Job & Vehicle</h2>',
        '<h2 class="section-title">Parts</h2>',
        'Labour Item Selection',
    ] as $anchor) {
        if (!str_contains($source, $anchor)) {
            fwrite(STDERR, "AM265_STOP_REQUIRED_JOB_CARD_ANCHOR_MISSING_" . preg_replace('/[^A-Za-z0-9]+/', '_', $anchor) . "\n");
            exit(2);
        }
    }
}

$premiumCss = <<<'CSS'
<style id="AM265_JOBCARD_PREMIUM_UI_20261231">
.am-jc-premium-page{
  --am-jc-navy:#071a32;--am-jc-navy2:#0b2b50;--am-jc-blue:#176dcc;
  --am-jc-red:#e31e2f;--am-jc-ink:#14243a;--am-jc-muted:#718197;
  --am-jc-line:#e2e8f0;
  color:var(--am-jc-ink);
  width:100%;max-width:100%;min-width:0;
  padding:0 0 26px;
}
.am-jc-premium-page .page-head{
  position:relative!important;isolation:isolate;overflow:hidden!important;
  display:flex!important;align-items:center!important;justify-content:space-between!important;
  gap:22px!important;min-height:150px!important;
  margin:8px 0 16px!important;padding:27px 30px!important;
  border:0!important;border-radius:22px!important;
  color:#fff!important;
  background:
    radial-gradient(ellipse at 82% 10%,rgba(52,132,207,.33),transparent 36%),
    linear-gradient(112deg,#06162c 0%,#0a2e55 58%,#071a32 100%)!important;
  box-shadow:0 18px 42px rgba(5,24,48,.18)!important;
}
.am-jc-premium-page .page-head:before{
  content:"";position:absolute;z-index:-1;right:9%;top:-100px;
  width:245px;height:390px;opacity:.82;
  background:linear-gradient(145deg,rgba(227,30,47,.9),rgba(227,30,47,.1));
  transform:skewX(-28deg);pointer-events:none;
}
.am-jc-premium-page .page-head:after{
  content:"JC";position:absolute;z-index:-1;right:38px;bottom:-57px;
  color:rgba(255,255,255,.065);font-size:190px;line-height:1;
  font-weight:1000;letter-spacing:-.09em;pointer-events:none;
}
.am-jc-premium-page .page-head>div{
  position:relative;z-index:1;max-width:88%;
}
.am-jc-premium-page .page-head .breadcrumbs{
  color:#b9cfe6!important;font-size:11px!important;font-weight:750!important;
  letter-spacing:.06em;margin:0 0 9px!important;
}
.am-jc-premium-page .page-head .breadcrumbs a{
  color:#fff!important;text-decoration:none!important;
}
.am-jc-premium-page .page-head h1{
  color:#fff!important;font-size:clamp(24px,2.8vw,35px)!important;
  line-height:1.12!important;font-weight:950!important;letter-spacing:-.035em!important;
  margin:0 0 8px!important;
}
.am-jc-premium-page .page-head h1:before{
  content:"WORKSHOP OPERATIONS  /  JOB CARD CONTROL";
  display:block;color:#b8d0e8;font-size:9px;line-height:1.4;
  font-weight:900;letter-spacing:.2em;margin-bottom:9px;
}
.am-jc-premium-page .page-head p{
  color:#c5d7e9!important;font-size:12px!important;line-height:1.5!important;
  margin:0!important;
}
.am-jc-premium-page .page-head p:after{
  content:"  •  ASSAM MOTORS ERP";color:#f1a6ad;font-weight:800;letter-spacing:.06em;
}
.am-jc-premium-page .summary-grid.job-summary{
  display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr))!important;
  gap:12px!important;margin:16px 0 18px!important;padding:0!important;
}
.am-jc-premium-page .job-summary .metric{
  position:relative!important;min-width:0!important;overflow:hidden!important;
  display:flex!important;flex-direction:column!important;justify-content:center!important;
  gap:5px!important;min-height:84px!important;padding:14px 16px 14px 18px!important;
  background:#fff!important;border:1px solid #e3eaf2!important;border-radius:14px!important;
  box-shadow:0 5px 18px rgba(10,33,59,.045)!important;
}
.am-jc-premium-page .job-summary .metric:before{
  content:"";position:absolute;left:0;top:12px;bottom:12px;width:3px;
  border-radius:4px;background:#1a6ec4;
}
.am-jc-premium-page .job-summary .metric:nth-child(2):before{background:#e31e2f}
.am-jc-premium-page .job-summary .metric:nth-child(3):before{background:#d99122}
.am-jc-premium-page .job-summary .metric:nth-child(4):before{background:#16845b}
.am-jc-premium-page .job-summary .metric span{
  color:#7b899a!important;font-size:9px!important;font-weight:900!important;
  letter-spacing:.11em!important;text-transform:uppercase!important;
}
.am-jc-premium-page .job-summary .metric strong{
  color:#152b45!important;font-size:17px!important;font-weight:950!important;
  line-height:1.22!important;overflow-wrap:anywhere!important;
}
.am-jc-premium-page .job-summary .metric strong.metric-small{font-size:12px!important}
.am-jc-premium-page .card{
  background:#fff!important;border:1px solid #e2e8f0!important;
  border-radius:16px!important;box-shadow:0 8px 24px rgba(8,29,54,.055)!important;
  margin:14px 0!important;padding:18px!important;
}
.am-jc-premium-page .section-head{
  display:flex!important;align-items:center!important;justify-content:space-between!important;
  flex-wrap:wrap!important;gap:12px!important;margin-bottom:12px!important;
}
.am-jc-premium-page .section-title{
  color:#102b49!important;font-size:17px!important;font-weight:950!important;
  letter-spacing:-.02em!important;line-height:1.25!important;margin:0!important;
}
.am-jc-premium-page .muted{color:#718197!important}
.am-jc-premium-page .page-head+.summary-grid{margin-top:16px!important}
.am-jc-premium-page #am-optional-inspection{
  border:1px solid #cfe0f1!important;border-left:4px solid #e31e2f!important;
  border-radius:14px!important;padding:14px 17px!important;
  margin:12px 0 15px!important;
  background:linear-gradient(110deg,#edf6ff,#fff)!important;
  box-shadow:0 6px 19px rgba(10,45,82,.05)!important;
}
.am-jc-premium-page #am-optional-inspection>strong{
  display:block;color:#133e67;font-size:13px;font-weight:950;letter-spacing:.01em;
}
.am-jc-premium-page #am-optional-inspection>div{color:#62778d!important;font-size:11px!important;line-height:1.5}
.am-jc-premium-page #am-optional-inspection .btn{margin:4px 5px 0 0!important}
.am-jc-premium-page nav.am75-quick-actions.am-jc-compact-actions{
  display:flex!important;flex-direction:row!important;flex-wrap:wrap!important;
  align-items:center!important;justify-content:flex-start!important;align-content:flex-start!important;
  gap:7px!important;overflow:visible!important;
  padding:11px 12px!important;margin:2px 0 16px!important;
  min-height:0!important;height:auto!important;
  background:#fff!important;border:1px solid #e0e8f1!important;
  border-left:4px solid #e31e2f!important;border-radius:14px!important;
  box-shadow:0 6px 20px rgba(8,29,54,.055)!important;
}
.am-jc-premium-page nav.am75-quick-actions.am-jc-compact-actions>a.am75-action,
.am-jc-premium-page nav.am75-quick-actions.am-jc-compact-actions>span.am75-action,
.am-jc-premium-page nav.am75-quick-actions.am-jc-compact-actions>button,
.am-jc-premium-page nav.am75-quick-actions.am-jc-compact-actions>details>summary,
.am-jc-premium-page nav.am75-quick-actions.am-jc-compact-actions>form>button{
  display:inline-flex!important;align-items:center!important;justify-content:center!important;
  flex:0 0 auto!important;min-width:0!important;width:auto!important;
  min-height:36px!important;height:auto!important;margin:0!important;
  padding:8px 12px!important;border:1px solid #123d6b!important;border-radius:9px!important;
  background:linear-gradient(105deg,#0b2b50,#164a82)!important;color:#fff!important;
  font-size:10.5px!important;font-weight:850!important;line-height:1.25!important;
  white-space:nowrap!important;text-decoration:none!important;box-shadow:none!important;
}
.am-jc-premium-page nav.am75-quick-actions.am-jc-compact-actions>a:hover,
.am-jc-premium-page nav.am75-quick-actions.am-jc-compact-actions>button:hover,
.am-jc-premium-page nav.am75-quick-actions.am-jc-compact-actions>details>summary:hover{
  background:#1b5c97!important;border-color:#1b5c97!important;color:#fff!important;
}
.am-jc-premium-page nav.am75-quick-actions .am75-credit,
.am-jc-premium-page nav.am75-quick-actions .am199-billing-action{
  background:linear-gradient(100deg,#e31e2f,#b81728)!important;
  border-color:#c51d2b!important;color:#fff!important;
}
.am-jc-premium-page nav.am75-quick-actions .am75-warning,
.am-jc-premium-page nav.am75-quick-actions .am198-review-summary{
  background:#fff4df!important;border-color:#e8ce9d!important;color:#87520d!important;
}
.am-jc-premium-page nav.am75-quick-actions .am194-top-button{
  background:#fff!important;border:1px solid #a9c2dc!important;color:#164a82!important;
}
.am-jc-premium-page .diagnosis-card{
  border-top:4px solid #e31e2f!important;
  background:linear-gradient(180deg,#fff,#fbfdff)!important;
}
.am-jc-premium-page .diagnosis-badges,
.am-jc-premium-page .diagnosis-actions,
.am-jc-premium-page .actions.wrap{
  display:flex!important;flex-wrap:wrap!important;gap:8px!important;align-items:center!important;
}
.am-jc-premium-page .workflow-pill{
  border-radius:999px!important;padding:7px 10px!important;
  font-size:10px!important;font-weight:900!important;letter-spacing:.025em!important;
}
.am-jc-premium-page .info-grid.six{
  display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:9px!important;
}
.am-jc-premium-page .info-grid.six>div,
.am-jc-premium-page .info-grid.six>.info-item{
  min-width:0!important;border:1px solid #e6edf4!important;border-radius:10px!important;
  padding:10px 12px!important;background:#f8fafc!important;
}
.am-jc-premium-page .jc-purchase-block{
  border-radius:16px!important;overflow:hidden!important;
}
.am-jc-premium-page .jc-purchase-block .section-title{font-size:17px!important}
.am-jc-premium-page .jc-purchase-block .line-scroll{
  border:1px solid #dce5ef!important;border-radius:12px!important;overflow:auto!important;
}
.am-jc-premium-page .jc-purchase-block .data-table{
  min-width:850px!important;border-collapse:separate!important;border-spacing:0!important;
}
.am-jc-premium-page .jc-purchase-block .data-table thead th{
  position:sticky!important;top:0!important;background:#0b315b!important;color:#fff!important;
  padding:11px 10px!important;white-space:nowrap!important;
}
.am-jc-premium-page .jc-purchase-block .data-table tbody td{
  padding:11px 10px!important;border-bottom:1px solid #e6edf4!important;
  vertical-align:top!important;
}
.am-jc-premium-page .jc-direct-entry{
  border-top:4px solid #e31e2f!important;
  background:linear-gradient(180deg,#fff,#f8fbff)!important;
}
.am-jc-premium-page .jc-entry-box{
  border:1px solid #d9e4ee!important;border-radius:13px!important;padding:15px!important;
  background:#fff!important;box-shadow:0 5px 17px rgba(8,29,54,.04)!important;
}
.am-jc-premium-page .jc-entry-box h3{color:#12395e!important;font-weight:950!important}
.am-jc-premium-page .jc-entry-form select,
.am-jc-premium-page .jc-entry-form input,
.am-jc-premium-page .am-life-form input,
.am-jc-premium-page .am-life-form select,
.am-jc-premium-page .am-life-form textarea{
  border:1px solid #cfdae6!important;border-radius:9px!important;
  min-height:39px!important;background:#fbfcfe!important;color:#1a2c43!important;padding:9px 10px!important;
}
.am-jc-premium-page .btn{
  border-radius:9px!important;font-weight:850!important;
  transition:transform .15s,filter .15s!important;
}
.am-jc-premium-page .btn:hover{transform:translateY(-1px);filter:brightness(1.04)}
.am-jc-premium-page .am-life-card{
  border:1px solid #dce6f0!important;border-top:4px solid #e31e2f!important;
  border-radius:18px!important;background:linear-gradient(180deg,#fff,#f9fbfe)!important;
  box-shadow:0 10px 28px rgba(8,29,54,.065)!important;
}
.am-jc-premium-page .am-life-card .section-title{font-size:18px!important}
.am-jc-premium-page .am-life-steps{
  display:grid!important;grid-template-columns:repeat(8,minmax(0,1fr))!important;
  gap:7px!important;overflow:visible!important;padding:3px 0 7px!important;
}
.am-jc-premium-page .am-life-step{
  min-width:0!important;border:1px solid #dce5ef!important;border-radius:11px!important;
  padding:11px 10px!important;background:#fff!important;box-shadow:0 3px 9px rgba(8,29,54,.035)!important;
}
.am-jc-premium-page .am-life-step span{font-size:8px!important;letter-spacing:.1em!important;color:#8090a2!important}
.am-jc-premium-page .am-life-step strong{font-size:10px!important;line-height:1.3!important;color:#284662!important}
.am-jc-premium-page .am-life-step.done{
  background:#edf8f1!important;border-color:#b8dfc4!important;
}
.am-jc-premium-page .am-life-step.done strong{color:#176b37!important}
.am-jc-premium-page .am-life-step.current{
  background:linear-gradient(145deg,#0b2b50,#164a82)!important;
  border-color:#e31e2f!important;box-shadow:0 0 0 2px rgba(227,30,47,.12)!important;
}
.am-jc-premium-page .am-life-step.current span,
.am-jc-premium-page .am-life-step.current strong{color:#fff!important}
.am-jc-premium-page .am-life-grid{grid-template-columns:1.15fr .85fr!important;gap:13px!important}
.am-jc-premium-page .am-life-box{
  border:1px solid #dce6f0!important;border-radius:13px!important;padding:15px!important;
  background:#fff!important;
}
.am-jc-premium-page .am-life-box h3{color:#12395e!important;font-size:14px!important;font-weight:950!important}
.am-jc-premium-page .am-life-chip{
  border:1px solid #dce6f0!important;border-radius:999px!important;
  padding:7px 10px!important;font-size:9px!important;font-weight:900!important;
}
.am-jc-premium-page .am-life-form{
  border:1px solid #dce6f0!important;border-radius:12px!important;
  padding:13px!important;box-shadow:0 12px 28px rgba(8,29,54,.09)!important;
}
.am-jc-premium-page .am-life-actions{gap:8px!important}
.am-jc-premium-page .workflow-message{
  border-radius:11px!important;padding:12px 14px!important;
  border:1px solid #dce6f0!important;box-shadow:0 4px 12px rgba(8,29,54,.035)!important;
}
.am-jc-premium-page .diagnosis-summary-grid{
  display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:9px!important;
}
.am-jc-premium-page .diagnosis-summary-grid>div{
  border:1px solid #e3eaf2!important;border-radius:10px!important;
  background:#f8fafc!important;padding:10px 12px!important;
}
.am-jc-premium-page :focus-visible{outline:2px solid #66a7e8!important;outline-offset:2px!important}
@media(max-width:1050px){
  .am-jc-premium-page .am-life-steps{grid-template-columns:repeat(4,minmax(0,1fr))!important}
  .am-jc-premium-page .am-life-grid{grid-template-columns:1fr!important}
}
@media(max-width:760px){
  .am-jc-premium-page .summary-grid.job-summary{grid-template-columns:repeat(2,minmax(0,1fr))!important}
  .am-jc-premium-page .info-grid.six{grid-template-columns:repeat(2,minmax(0,1fr))!important}
  .am-jc-premium-page .page-head{padding:22px 19px!important;border-radius:16px!important;min-height:125px!important}
  .am-jc-premium-page .page-head:after{font-size:130px;right:14px;bottom:-38px}
  .am-jc-premium-page .page-head:before{right:5%;width:130px}
  .am-jc-premium-page .am-life-steps{grid-template-columns:repeat(4,minmax(110px,1fr))!important;overflow-x:auto!important}
}
@media(max-width:520px){
  .am-jc-premium-page .summary-grid.job-summary{gap:8px!important}
  .am-jc-premium-page .job-summary .metric{min-height:78px!important;padding:11px 12px 11px 15px!important}
  .am-jc-premium-page .job-summary .metric strong{font-size:14px!important}
  .am-jc-premium-page .job-summary .metric strong.metric-small{font-size:11px!important}
  .am-jc-premium-page .info-grid.six{grid-template-columns:1fr!important}
  .am-jc-premium-page .page-head h1{font-size:23px!important}
  .am-jc-premium-page nav.am75-quick-actions.am-jc-compact-actions{padding:9px!important;gap:6px!important}
  .am-jc-premium-page nav.am75-quick-actions.am-jc-compact-actions>a,
  .am-jc-premium-page nav.am75-quick-actions.am-jc-compact-actions>button,
  .am-jc-premium-page nav.am75-quick-actions.am-jc-compact-actions>details>summary{white-space:normal!important;text-align:center!important}
  .am-jc-premium-page .am-life-grid{grid-template-columns:1fr!important}
  .am-jc-premium-page .diagnosis-summary-grid{grid-template-columns:1fr!important}
}
@media(prefers-reduced-motion:reduce){
  .am-jc-premium-page *{scroll-behavior:auto!important;transition:none!important;animation:none!important}
}
</style>
CSS;

$backup = null;
$backupDir = $root . '/storage/app/am-backups/AM265_JOBCARD_PREMIUM_UI';
if (!$alreadyInstalled) {
    if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true) && !is_dir($backupDir)) {
        fwrite(STDERR, "AM265_STOP_BACKUP_DIRECTORY_FAILED\n");
        exit(2);
    }
    $backup = $backupDir . '/job-card-show-before-premium-ui-' . date('Ymd-His') . '.bak';
    if (!copy($viewPath, $backup)) {
        fwrite(STDERR, "AM265_STOP_BACKUP_FAILED\n");
        exit(2);
    }

    $updated = str_replace(
        $sectionOpen,
        $sectionOpen . "\n" . $wrapperOpen . "\n",
        $source,
        $openCount
    );
    if ($openCount !== 1) {
        fwrite(STDERR, "AM265_STOP_JOB_CARD_WRAPPER_OPEN_FAILED\n");
        exit(2);
    }

    $closePos = strrpos($updated, $sectionClose);
    if ($closePos === false || substr_count($updated, $sectionClose) !== 1) {
        fwrite(STDERR, "AM265_STOP_JOB_CARD_WRAPPER_CLOSE_FAILED\n");
        exit(2);
    }
    $injection = "\n" . $premiumCss . "\n</div><!-- /am-jc-premium-page -->\n";
    $updated = substr_replace($updated, $injection, $closePos, 0);

    if (file_put_contents($viewPath, $updated, LOCK_EX) === false) {
        @copy($backup, $viewPath);
        fwrite(STDERR, "AM265_STOP_JOB_CARD_VIEW_WRITE_FAILED\n");
        exit(2);
    }
} else {
    $updated = $source;
}

try {
    require_once $root . '/vendor/autoload.php';
    $app = require $root . '/bootstrap/app.php';
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();

    Illuminate\Support\Facades\Artisan::call('view:clear');

    $compiler = app('blade.compiler');
    $compiler->compile($viewPath);
    $compiledPath = $compiler->getCompiledPath($viewPath);
    $compiledSource = file_get_contents($compiledPath);
    if ($compiledSource === false) {
        throw new RuntimeException('Compiled Job Card Blade view could not be read.');
    }
    token_get_all($compiledSource, TOKEN_PARSE);

    // Confirm existing operational POST forms and named routes remain present.
    $checks = [
        'Job Card title' => 'page-head',
        'Summary cards' => 'summary-grid job-summary',
        'Quick actions' => 'am75-quick-actions',
        'Lifecycle panel' => "@include('job-cards.lifecycle-panel')",
        'Parts route' => "route('erp.job-cards.parts",
        'Labour route' => "route('erp.job-cards.labour",
        'Diagnosis route' => "route('erp.job-cards.diagnosis",
        'Inspector assignment route' => "route('erp.inspection-manager.work'",
    ];
    foreach ($checks as $label => $needle) {
        if (!str_contains($updated, $needle)) {
            throw new RuntimeException("Post-deploy content check failed: {$label}");
        }
    }
    echo "AM265_JOBCARD_PREMIUM_UI_VERIFIED\n";
    echo "Source: " . ($alreadyInstalled ? 'ALREADY_INSTALLED' : 'UPDATED') . "\n";
    echo "Compiled Job Card Blade PHP lint: PASS\n";
    echo "Operational route/form presence checks: PASS\n";
    if ($backup) echo "Backup: " . $backup . "\n";
} catch (Throwable $error) {
    if ($backup && is_file($backup)) {
        @copy($backup, $viewPath);
        try { Illuminate\Support\Facades\Artisan::call('view:clear'); } catch (Throwable $ignored) {}
    }
    fwrite(STDERR, "AM265_JOBCARD_PREMIUM_UI_FAILED: " . $error->getMessage() . "\n");
    exit(1);
}
