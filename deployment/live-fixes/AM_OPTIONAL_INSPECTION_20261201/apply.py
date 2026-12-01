#!/usr/bin/env python3
"""STAGING: Make 30-point inspection OPTIONAL while preserving technician diagnosis,
estimate approval, customer approval, WIP, parts issue, stock audit and QC.
Modifies existing Laravel source/Blade ONLY. Backup, preflight and rollback.
NO DATABASE WRITES, no new columns, no historical JC changes.
"""
import argparse
import datetime
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile

MARK="AM_OPTIONAL_INSPECTION_20261201"
CONTROLLER="app/Http/Controllers/Web/AdminJobCardPageController.php"
FORM="resources/views/job-cards/form.blade.php"
SHOW="resources/views/job-cards/show.blade.php"
DIAG="app/Http/Controllers/Web/AdminDiagnosisStageController.php"
TECH="app/Http/Controllers/Web/StaffTechnicianDecisionController.php"
STAFF="app/Http/Controllers/Web/StaffPortalController.php"
EST="app/Services/EstimateService.php"
WIP="app/Http/Controllers/Web/AdminJobCardLifecyclePageController.php"
TECH_VIEW="resources/views/staff/inspection-report.blade.php"
EST_VIEW="resources/views/estimates/create.blade.php"
MGR_VIEW="resources/views/inspections/manager-work.blade.php"
PATHS=[CONTROLLER,FORM,SHOW,DIAG,TECH,STAFF,EST,WIP,TECH_VIEW,EST_VIEW,MGR_VIEW]

def exactly(old, needle, replacement, name):
    n=old.count(needle)
    if n!=1:
        raise RuntimeError("Expected exactly one "+name+" marker, found "+str(n))
    return old.replace(needle,replacement)

def rx(old,pattern,replacement,name):
    new,n=re.subn(pattern,replacement,old,count=1,flags=re.S|re.M)
    if n!=1:
        raise RuntimeError("Cannot safely locate "+name)
    return new

def shell(args,cwd,timeout=90):
    p=subprocess.run(args,cwd=str(cwd),stdout=subprocess.PIPE,
                     stderr=subprocess.STDOUT,text=True,errors='surrogateescape',timeout=timeout)
    if p.returncode:
        raise RuntimeError("Command failed "+str(args[:3])+": "+p.stdout[-700:])
    return p.stdout

def edit(source):
    result=dict(source)
    c=result[CONTROLLER]
    previous=r"""    // AMJC_INSPECTION_FIRST_20261201: intake saved, inspection starts before diagnosis/work.
    return redirect()
        ->route('erp.inspection-manager.work',$job->id)
        ->with('success','Job Card created: '.$job->job_no.'. Mandatory next step: Assign and complete 30-point Vehicle Inspection before Diagnosis/Estimate/Work.');"""
    original=r"""    return redirect()
        ->route('erp.job-cards.show',$job->id)
        ->with('success','Job Card created successfully: '.$job->job_no);"""
    next_return="""    // AM_OPTIONAL_INSPECTION_20261201: detailed inspection is optional, JC opens its normal work screen.
    return redirect()
        ->route('erp.job-cards.show',$job->id)
        ->with('success','Job Card created: '.$job->job_no.'. 30-point Inspection is OPTIONAL. Assign Technician and record Diagnosis to prepare Estimate.');"""
    if previous in c:c=exactly(c,previous,next_return,'old mandatory redirect')
    elif original in c:c=exactly(c,original,next_return,'original JC redirect')
    else:raise RuntimeError('Unrecognized JC creation redirect; no modifications')
    c=exactly(c, """            if (!in_array(strtolower((string)$card->inspection_status),['completed','skipped'],true)) {
                throw ValidationException::withMessages(['technician_id'=>'Complete Vehicle Inspection first.']);
            }""",
              """            // AM_OPTIONAL_INSPECTION_20261201: technician assignment does not require 30-point checklist.
            """.rstrip(), 'deciding technician detailed inspection gate')
    c=exactly(c,"'reason'=>'Assigned Deciding Technician and granted read-only Inspection Report access.',",
              "'reason'=>'Assigned Deciding Technician; detailed inspection is optional.',",
              'technician assignment audit reason')
    c=exactly(c,
         "        abort_unless(in_array(strtolower((string)$card->inspection_status),['completed','skipped'],true),422,'Vehicle Inspection is not completed yet.');",
         "        // AM_OPTIONAL_INSPECTION_20261201: read-only report may be empty if checklist not taken.",
         'JC optional inspection report access')
    c=exactly(c, """            if (!in_array(strtolower((string)$card->inspection_status),['completed','skipped'],true)) {
                throw ValidationException::withMessages(['diagnosis'=>'Complete Vehicle Inspection first.']);
            }""",
          "            // AM_OPTIONAL_INSPECTION_20261201: may reopen Diagnosis without detailed checklist.",
          'JC diagnosis reopen inspection prerequisite')
    result[CONTROLLER]=c

    f=result[FORM]
    f=rx(f,r'\{\{-- AMJC_INSPECTION_FIRST_20261201:[^\n]*--\}\}\s*<p>Stage 1 Customer .*?</p>',
        """{{-- AM_OPTIONAL_INSPECTION_20261201: customer intake first, detailed inspection is a choice. --}}
    <p>Stage 1 Customer → Stage 2 Vehicle → Stage 3 Job &amp; Floor Supervisor. <strong>30-point Vehicle Inspection is OPTIONAL.</strong> You can prepare work after Technician Diagnosis &amp; Decision, Estimate approval and other normal permissions. Inspection remains available from Job Card Details.</p>""",
        'mandatory inspection form explanation')
    result[FORM]=f

    d=result[DIAG]
    d=exactly(d, """            if(strtolower(trim((string)$card->inspection_status))!=='completed'
               || !$card->inspection_submitted_at || !$card->inspection_submitted_by){
                throw ValidationException::withMessages(['diagnosis'=>'Manager Vehicle Inspection must be COMPLETED and officially submitted first.']);
            }""",
        """            // AM_OPTIONAL_INSPECTION_20261201: Diagnosis requires assigned technician and clinical detail,
            // but no full 30-point inspection submission. Existing technician identity audit stays mandatory.""",
        'Admin Diagnosis inspection prerequisite')
    d=exactly(d, "'technician_id'=>'Admin must explicitly assign the ACTIVE Deciding Technician after completed Inspection before Final Diagnosis.'",
              "'technician_id'=>'Admin must explicitly assign the ACTIVE Deciding Technician before Final Diagnosis.'",
              'Admin diagnosis tech message')
    d=exactly(d,"'reason'=>'After Manager Inspection; waiting for assigned Technician Decision.',",
              "'reason'=>'After Admin Diagnosis; 30-point inspection optional; awaiting assigned Technician Decision.',",
              'Diagnosis event reason')
    result[DIAG]=d

    t=result[TECH]
    t=exactly(t,"               || strtolower((string)$card->inspection_status)!=='completed'\n","",
              'staff decision inspection status requirement')
    t=exactly(t,"'Manager Inspection and Final Diagnosis must be COMPLETE before a single Technician Decision.'",
              "'Final Diagnosis must be COMPLETE before Technician Decision. Detailed Inspection is optional.'",
              'technician decision failure message')
    result[TECH]=t

    sp=result[STAFF]
    sp=exactly(sp,"            ->where('inspection_status','completed')\n",
               "            // AM_OPTIONAL_INSPECTION_20261201: show pending decisions even with no 30-point inspection.\n",
               'staff pending decision queue inspection filter')
    sp=exactly(sp,"        abort_unless(in_array(strtolower((string)$card->inspection_status),['completed','skipped'],true),422,'Vehicle Inspection is not completed yet.');\n",
               "        // AM_OPTIONAL_INSPECTION_20261201: assigned technician may review diagnosis and decide without checklist.\n",
               'staff inspection report blocker')
    result[STAFF]=sp

    es=result[EST]
    es=exactly(es, """        if (!in_array(strtolower((string)$job->inspection_status), ['completed','skipped'], true)) {
            throw ValidationException::withMessages(['estimate'=>'Complete Vehicle Inspection first.']);
        }""",
               """        // AM_OPTIONAL_INSPECTION_20261201: detailed inspection is not a condition to make an Estimate.
        // Diagnosis, technician decision and estimate_allowed checks below remain mandatory.""",
               'EstimateService inspection prerequisite')
    result[EST]=es

    w=result[WIP]
    w=exactly(w, """            if(!in_array(strtolower((string)$card->inspection_status),['completed','skipped'],true)){
                throw ValidationException::withMessages(['status'=>'Vehicle Inspection complete/skip hone ke baad hi Work In Progress start hoga.']);
            }""",
               """            // AM_OPTIONAL_INSPECTION_20261201: 30-point inspection is optional before WIP.
            // Diagnosis/Decision, invoice locks and QC-repeat safeguards below stay intact.""",
               'WIP detailed inspection prerequisite')
    w=exactly(w, """            // FIX48_WORK_COMPLETE_GUARDS: existing WIP cards must pass the same
            // Inspection/Diagnosis/Decision gate as NEW WIP transitions.
            if(!in_array(strtolower(trim((string)$card->inspection_status)),['completed','skipped'],true)
                || strtolower(trim((string)$card->diagnosis_status))!=='completed'
                || strtolower(trim((string)($card->decision_status ?? 'pending')))!=='completed'){
                throw ValidationException::withMessages(['status'=>'Work Complete blocked: Inspection, Diagnosis and Technician Decision must be completed first.']);
            }""",
           """            // AM_OPTIONAL_INSPECTION_20261201: detailed checklist is optional at Work Complete;
            // final Diagnosis and Technician Decision remain mandatory, as do pending ROT/parts guards.
            if(strtolower(trim((string)$card->diagnosis_status))!=='completed'
                || strtolower(trim((string)($card->decision_status ?? 'pending')))!=='completed'){
                throw ValidationException::withMessages(['status'=>'Work Complete blocked: Diagnosis and Technician Decision must be completed first.']);
            }""",
           'Work Complete inspection prerequisite')
    result[WIP]=w

    show=result[SHOW]
    show=rx(show,
         r'  @if\(!\$inspectionReady\)\s*<div class="workflow-message locked">\s*<strong>[^<]*Vehicle Inspection Pending</strong>\s*<span>.*?</span>\s*</div>\s*@elseif\(\$supplementaryReady\)',
         '  {{-- AM_OPTIONAL_INSPECTION_20261201: do not lock diagnosis for missing 30-point inspection. --}}\n  @if($supplementaryReady)',
         'JC show inspection-first locked panel')
    show=exactly(show,
      '<strong>1. Advisor Assigns Inspection → 2. Inspector Submits Report → 3. Advisor Reviews &amp; Records Diagnosis → 4. Technician Decision → 5. Estimate &amp; Approval</strong>',
      '<strong>1. Assign Deciding Technician → 2. Complete Basic Diagnosis → 3. Technician Decision → 4. Estimate &amp; Customer Approval → 5. Work / QC</strong>',
      'JC workflow guidance')
    show=rx(show,
      r'<span>Service Advisor inspection assign karta hai\..*?</span>',
      '<span>30-point Vehicle Inspection OPTIONAL hai. Technician assign kijiye, Diagnosis record karein, phir Staff Portal par Technician Decision. Approved Estimate ke baad normal WIP/Parts/ROT/QC controls apply honge.</span>',
      'JC inspection-first instructions')
    show=exactly(show,'placeholder="Confirmed diagnosis after Manager Inspection Report..."',
                 'placeholder="Initial technician assessment, fault, tests and proposed repairs..."',
                 'JC diagnosis placeholder')
    show=exactly(show,
        '<div class="muted" style="margin-top:4px">Service Advisor (Admin) assigns inspection and reviews the staff report before diagnosis and estimate.</div>',
        '<div class="muted" style="margin-top:4px">30-point Inspection is optional. Admin can proceed with Technician Diagnosis and Decision without it.</div>',
        'JC inspection status help')
    show=exactly(show, 'Inspection: {{ strtoupper((string)$job->inspection_status) }}',
                 'Inspection (optional): {{ strtoupper((string)$job->inspection_status) }}',
                 'JC optional status badge')
    show=exactly(show,'<nav class="am75-quick-actions" aria-label="Job Card quick actions">',
        """{{-- AM_OPTIONAL_INSPECTION_20261201: visible whenever an existing Job Card is opened. --}}
<section id="am-optional-inspection" style="padding:13px 15px;margin:10px 0;border:1px solid #bdd2e5;border-radius:10px;background:#f0f8ff">
  <strong>30-Point Vehicle Inspection: OPTIONAL — {{ strtoupper((string)$job->inspection_status) }}</strong>
  <div style="font-size:13px;margin:5px 0 9px">Estimate ke liye detailed inspection mandatory nahi hai. Technician Diagnosis/Decision, customer approval, stock controls aur QC alag required hain. Inspection chahiye to assign kijiye.</div>
  @if(strtolower((string)$job->status)==='open' && strtolower((string)$job->diagnosis_status)!=='completed' && strtolower((string)$job->inspection_status)==='pending')
  <a class="btn small" href="{{ route('erp.inspection-manager.work',$job->id) }}">Open Optional 30-Point Inspection</a>
  @else
  <a class="btn small" href="{{ route('erp.job-cards.inspection-report',$job->id) }}">View Inspection Report</a>
  @endif
</section>
<nav class="am75-quick-actions" aria-label="Job Card quick actions">""",
        'visible optional inspection link on JC details')
    result[SHOW]=show

    tv=result[TECH_VIEW]
    tv=exactly(tv,'<small>Technician Inspection Review</small>','<small>Technician Diagnosis / Decision</small>',
               'technician portal header')
    tv=exactly(tv,'<span class="status completed">{{ strtoupper((string)$job->inspection_status) }}</span>',
               '<span class="status">{{ strtoupper((string)$job->inspection_status) }} · Inspection Optional</span>',
               'technician inspection badge')
    tv=exactly(tv,
          '<div class="staff-report-notice">🔍 Aap is Job Card ke <b>Assigned / Deciding Technician</b> hain. Final Diagnosis/Decision se pehle poora Inspection Report review kijiye.</div>',
          """{{-- AM_OPTIONAL_INSPECTION_20261201: don't call missing checklist completed. --}}
  <div class="staff-report-notice">Aap is Job Card ke <b>Assigned / Deciding Technician</b> hain. 30-point Inspection optional hai. Available checklist ho to review karein; Decision ke liye Admin Final Diagnosis zaroori hai.</div>""",
          'technician review note')
    tv=exactly(tv,
           '<p class="empty">Inspection completed, but no item-wise report rows were found.</p>',
           '<p class="empty">30-point Inspection report available nahi hai. Yeh OPTIONAL hai; Technician Diagnosis aur Decision alag record honge.</p>',
           'technician no-inspection state')
    tv=exactly(tv,
           '<p>Inspection and Final Diagnosis are COMPLETE. As the assigned technician, decide the required work. Estimate remains locked until decision is saved.</p>',
           '<p>Final Diagnosis is COMPLETE. Detailed 30-point Inspection optional hai. Required work decide kijiye; Estimate Decision save hone ke baad unlock hoga.</p>',
           'technician decision instruction')
    tv=exactly(tv,'✓ Inspection Reviewed — Back to Dashboard','Back to Dashboard',
               'technician footer')
    result[TECH_VIEW]=tv

    ev=result[EST_VIEW]
    ev=exactly(ev,"@section('content')","""@section('content')
{{-- AM_OPTIONAL_INSPECTION_20261201: estimate screen retains an obvious inspection option. --}}
<div style="padding:12px 14px;background:#edf8f3;border:1px solid #badccf;border-radius:9px;margin:10px 0;font-size:13px">
  <strong>30-Point Vehicle Inspection is OPTIONAL.</strong>
  <span>Technician Diagnosis / Decision ke baad Estimate ban sakta hai; Inspection record separately available hai.</span>
  <a href="{{ route('erp.job-cards.show',$jobCard->id) }}#am-optional-inspection" style="margin-left:8px;font-weight:750">View Job Card Inspection Option</a>
</div>""",
               'Estimate optional inspection link')
    result[EST_VIEW]=ev

    mv=result[MGR_VIEW]
    mv=exactly(mv,
       '<p>Step 1 — Assign Staff → Complete Inspection → Final Diagnosis → Technician Decision → Parts/Labour Estimate</p>',
       '<p>Optional 30-point Inspection: Assign Staff → Complete Checklist (if required). For normal workflow Technician Diagnosis / Decision → Estimate / Approved Work do not require this detailed checklist.</p>',
       'manager inspection optional explanation')
    result[MGR_VIEW]=mv
    return result

def main():
    p=argparse.ArgumentParser()
    p.add_argument('--root',required=True)
    p.add_argument('--apply',action='store_true')
    args=p.parse_args()
    root=Path(args.root).expanduser().resolve()
    if root.name!='assam-erp-staging' or not (root/'artisan').is_file() or not (root/'vendor/autoload.php').exists():
        raise RuntimeError('Refusing: only verified Laravel STAGING root supported')
    paths={x:root/x for x in PATHS}
    for rel,f in paths.items():
        if not f.exists():raise RuntimeError('Missing staging source '+rel)
    current={x:f.read_text(encoding='utf-8',errors='surrogateescape') for x,f in paths.items()}
    if MARK in current[EST] and MARK in current[SHOW] and MARK in current[DIAG]:
        print('ALREADY_APPLIED_OPTIONAL_INSPECTION')
        return
    if any(MARK in c for c in current.values()):
        raise RuntimeError('Partial previous optional patch; stop for manual review')
    result=edit(current)

    with tempfile.TemporaryDirectory(prefix='am-optional-inspection-preflight-') as temp:
        td=Path(temp)
        for rel,code in result.items():
            if rel.endswith('.php') and not rel.endswith('.blade.php'):
                file=td/(Path(rel).name)
                file.write_text(code,encoding='utf-8',errors='surrogateescape')
                shell(['php','-l',str(file)],root)
                print('PHP_LINT_OK',rel)
            if rel.endswith('.blade.php'):
                infile=td/(Path(rel).name)
                infile.write_text(code,encoding='utf-8',errors='surrogateescape')
                php=(r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';"""
                     r"""$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();"""
                     r"""echo \Illuminate\Support\Facades\Blade::compileString(file_get_contents($argv[1]));""")
                compiled=shell(['php','-r',php,str(infile)],root)
                outfile=td/(Path(rel).stem+'.compiled.php')
                outfile.write_text(compiled,encoding='utf-8',errors='surrogateescape')
                shell(['php','-l',str(outfile)],root)
                print('BLADE_LINT_OK',rel)

    if not args.apply:
        print('OPTIONAL_INSPECTION_DRY_RUN_OK_NO_STAGING_WRITES')
        return
    stamp=datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ')
    backup=root/'storage/app/am_optional_inspection_backups'/stamp
    backup.mkdir(parents=True,exist_ok=False)
    changed=[]
    try:
        for rel,content in result.items():
            file=paths[rel]
            old=backup/rel
            old.parent.mkdir(parents=True,exist_ok=True)
            shutil.copy2(file,old)
            with tempfile.NamedTemporaryFile(mode='w',dir=file.parent,encoding='utf-8',errors='surrogateescape',delete=False,prefix='.am-opt-') as handle:
                handle.write(content)
                staged=Path(handle.name)
            os.chmod(staged,file.stat().st_mode & 0o777)
            os.replace(staged,file)
            changed.append(rel)
        for rel in [CONTROLLER,DIAG,TECH,STAFF,EST,WIP]:
            shell(['php','-l',str(paths[rel])],root)
        print('STAGING_OPTIONAL_INSPECTION_DEPLOYED')
        print('BACKUP_FOLDER',str(backup))
        print('CHANGED_FILES',len(changed))
        print('NO_DATABASE_CHANGES')
    except BaseException:
        for rel in reversed(changed):
            shutil.copy2(backup/rel,paths[rel])
        print('ROLLED_BACK_OPTIONAL_INSPECTION',file=sys.stderr)
        raise

if __name__=='__main__':
    try:main()
    except BaseException as e:
        print('OPTIONAL_INSPECTION_ABORTED',type(e).__name__,str(e)[:800],file=sys.stderr)
        sys.exit(1)
