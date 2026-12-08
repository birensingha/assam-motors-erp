#!/usr/bin/env python3
"""Synchronize the verified 2026-12-07 staging controller fix; no DB mutations."""
import argparse, pathlib, subprocess, tempfile, shutil, os
p=argparse.ArgumentParser()
p.add_argument("root",type=pathlib.Path)
p.add_argument("--apply",action="store_true")
a=p.parse_args()
root=a.root.resolve()
if not (root/"artisan").is_file() or "staging" not in str(root).lower():
    raise SystemExit("STOP: staging Laravel root required")
f=root/"app/Http/Controllers/Web/AdminJobCardLifecyclePageController.php"
src=f.read_bytes()
start=src.index(b"public function markWip(")
end=src.index(b"public function markWorkComplete(",start)
method=src[start:end]
for guard in (b"$this->admin($request)",b"lockForUpdate()",b"$this->assertNotLocked($card)",b"acknowledge_qc_repeat",b"mb_strlen",b"Invoice-linked Job Card locked",b"RETURN_TO_WIP_CORRECTION",b"$this->audit("):
    if guard not in method: raise SystemExit("STOP: missing existing safeguard "+str(guard))
old=b"""if(strtolower((string)$card->diagnosis_status)!=='completed'
                || strtolower((string)($card->decision_status ?? 'pending'))!=='completed'){"""
new=b"""if($status==='open' && (
                strtolower((string)$card->diagnosis_status)!=='completed'
                || strtolower((string)($card->decision_status ?? 'pending'))!=='completed'
            )){"""
if method.count(new)==1 and method.count(old)==0:
    subprocess.run(["php","-l",str(f)],check=True)
    print("ALREADY_PATCHED: verified existing controller fix; no runtime test claimed.")
    raise SystemExit(0)
if method.count(old)!=1 or method.count(new): raise SystemExit("STOP: source mismatch")
updated=src[:start]+method.replace(old,new,1)+src[end:]
with tempfile.TemporaryDirectory() as d:
    test=pathlib.Path(d)/"controller.php"
    test.write_bytes(updated)
    subprocess.run(["php","-l",str(test)],check=True)
print("PASS: exact controller anchor and PHP syntax")
if not a.apply: raise SystemExit(0)
backup=pathlib.Path(tempfile.mkdtemp(prefix="am-wip-backup-",dir=str(root/"storage/app")))/f.name
shutil.copy2(f,backup)
with tempfile.NamedTemporaryFile(dir=f.parent,delete=False) as tmp:
    tmp.write(updated)
    temp=pathlib.Path(tmp.name)
try:
    shutil.copymode(f,temp)
    if f.read_bytes()!=src: raise RuntimeError("Controller changed during preflight")
    os.replace(temp,f)
    try: subprocess.run(["php","-l",str(f)],check=True)
    except BaseException:
        shutil.copy2(backup,f)
        raise
finally:
    if temp.exists(): temp.unlink()
print("RETURN_TO_WIP_FIX_PASS; backup:",backup)
