#!/usr/bin/env python3
"""Fail-closed staging patch. Default is read-only check; --apply requires explicit staging root."""
import argparse, pathlib, re, subprocess, tempfile, shutil, datetime
p=argparse.ArgumentParser()
p.add_argument("root",type=pathlib.Path)
p.add_argument("--apply",action="store_true")
a=p.parse_args()
root=a.root.resolve()
if not (root/"artisan").is_file() or "staging" not in str(root).lower(): raise SystemExit("STOP: verified staging Laravel root required")
controller=root/"app/Http/Controllers/Web/AdminJobCardLifecyclePageController.php"
views=[]
for candidate in (root/"resources/views").rglob("*.blade.php"):
    raw=candidate.read_bytes()
    if b"FIX46_WEB_JOBCARD_LIFECYCLE_INVOICE" in raw and b"erp.job-cards.lifecycle.wip" in raw:
        views.append(candidate)
if len(views)!=1: raise SystemExit("STOP: lifecycle view not uniquely identified")
view=views[0]
# Surrogate escape preserves original non-UTF-8 bytes and line endings exactly.
def decode_file(path):
    return path.read_bytes().decode("utf-8", errors="surrogateescape")
def encode_file(path, content):
    path.write_bytes(content.encode("utf-8", errors="surrogateescape"))
c=decode_file(controller); v=decode_file(view)
marker="AM_RETURN_WIP_20261205"
if marker in c or marker in v: raise SystemExit("STOP: existing or partial patch; inspect manually")
def once(s,old,new):
    if s.count(old)!=1: raise SystemExit("STOP: source anchor mismatch: "+old[:90])
    return s.replace(old,new,1)
# Reuse existing audited WIP endpoint, only bypass initial admission gates for
# completed work awaiting QC, with no previous QC records (conservative scope).
anchor="""            if(!in_array(strtolower((string)$card->inspection_status),['completed','skipped'],true)){"""
c=once(c,anchor,"""            // AM_RETURN_WIP_20261205
            $returning = $status === 'completed';
            if ($returning) {
                $public = strtolower(trim((string)$card->customer_public_status));
                if (str_contains($public,'quality check') || str_contains($public,'ready for delivery')
                    || !Schema::hasTable('workshop_qc_checks')
                    || DB::table('workshop_qc_checks')->where('job_card_id',$job)->exists()
                    || !Schema::hasTable('invoices')
                    || DB::table('invoices')->where('job_card_id',$job)->whereRaw("LOWER(COALESCE(status,'')) <> 'reversed'")->exists()
                    || !Schema::hasTable('job_card_change_audits')) {
                    throw ValidationException::withMessages(['status'=>'Return to WIP blocked: QC history, invoice or missing audit prerequisites.']);
                }
                if (trim($data['reason']) === '') {
                    throw ValidationException::withMessages(['reason'=>'Correction reason is required.']);
                }
            }
            if(!$returning && !in_array(strtolower((string)$card->inspection_status),['completed','skipped'],true)){""")
c=once(c,"""            if(strtolower((string)$card->diagnosis_status)!=='completed'
                || strtolower((string)($card->decision_status ?? 'pending'))!=='completed'){""","""            if(!$returning && (strtolower((string)$card->diagnosis_status)!=='completed'
                || strtolower((string)($card->decision_status ?? 'pending'))!=='completed')){""")
c=once(c,"'WIP_START',$before","($returning ? 'RETURN_TO_WIP' : 'WIP_START'),$before")
v=once(v,"        @if($amLifeStage==='WORK_COMPLETE')","""        {{-- AM_RETURN_WIP_20261205 --}}
        @if($amLifeStage==='WORK_COMPLETE' && !$amLifeInvoice && !$amLifeQc)
          <details><summary class="btn warning-btn">Return to WIP</summary>
            <form method="post" action="{{ route('erp.job-cards.lifecycle.wip',$job->id) }}" class="am-life-form">
              @csrf
              <label>Reason *<textarea name="reason" required maxlength="1000" rows="2" placeholder="Additional work / correction required"></textarea></label>
              <button class="btn warning-btn">Confirm Return to WIP</button>
            </form>
          </details>
        @endif

        @if($amLifeStage==='WORK_COMPLETE')""")
with tempfile.TemporaryDirectory() as tmp:
    f=pathlib.Path(tmp)/"controller.php"; encode_file(f,c)
    subprocess.run(["php","-l",str(f)],check=True)
print("PASS: source anchors and PHP syntax; no runtime or database test performed.")
if not a.apply: raise SystemExit(0)
backup=pathlib.Path(tempfile.mkdtemp(prefix="am-return-wip-backup-",dir=str(root.parent)))
for f in (controller,view):
    dest=backup/f.relative_to(root); dest.parent.mkdir(parents=True,exist_ok=True); shutil.copy2(f,dest)
try:
    encode_file(controller,c); encode_file(view,v)
    subprocess.run(["php","artisan","view:clear"],cwd=root,check=True)
except BaseException:
    for f in (controller,view): shutil.copy2(backup/f.relative_to(root),f)
    raise
print("PATCH APPLIED; backup:",backup)
print("Manual staging acceptance: authorized return, audit, unchanged totals, unauthorized rejection, invoice/QC rejection, then fresh QC workflow.")
