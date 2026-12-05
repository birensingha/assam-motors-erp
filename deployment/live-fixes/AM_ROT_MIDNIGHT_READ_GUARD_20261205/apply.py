#!/usr/bin/env python3
"""STAGING ROT midnight backstop: show accurate Paused state even if cron missed.

Read-side reconciliation runs only when an IST-prior-day 'Running' ROT exists.
It uses the already audited, transaction-safe midnight pause with exact cutoff,
staff ROT segment/audit event synchronization. No SQL mass updates, no attendance
changes, no extra invoice/ledger writes.

Does not configure production cron. Only verified STAGING, backup and rollback.
"""
import argparse
from datetime import datetime, timezone
from pathlib import Path
import os
import re
import shutil
import subprocess
import sys
import tempfile

MARK = "AM_ROT_MIDNIGHT_READ_GUARD_20261205"
NEW_SERVICE = "app/Services/RotMidnightReadGuard.php"
STAFF_SVC = "app/Services/StaffDashboardService.php"
JOB_CTL = "app/Http/Controllers/Web/AdminJobCardPageController.php"
OWNER_CTL = "app/Http/Controllers/Api/V1/OwnerWorkshopController.php"
SOURCES = (STAFF_SVC, JOB_CTL, OWNER_CTL)

GUARD = r"""<?php

namespace App\Services;

use App\Models\RotSession;
use Carbon\CarbonImmutable;

/**
 * AM_ROT_MIDNIGHT_READ_GUARD_20261205:
 * Midnight scheduled auto-pause stays primary. If Hostinger cron is delayed,
 * reconcile overdue ROT before displaying Running/Pause counts or Job Card.
 * This is an idempotent, auditable write to an overdue ROT only; all current-day
 * running sessions and already Paused/Completed ROTs are untouched.
 */
final class RotMidnightReadGuard
{
    public function reconcile(): void
    {
        // The existing ROT service stores SQL DATETIME in Asia/Kolkata local time.
        $todayStart = CarbonImmutable::now('Asia/Kolkata')->startOfDay()->toDateTimeString();
        // Cheap pre-check: avoid locks/transaction scan during normal workday reads.
        $hasOverdue = RotSession::query()
            ->where('status', 'Running')
            ->whereNotNull('start_time')
            ->where('start_time', '<', $todayStart)
            ->exists();

        if ($hasOverdue) {
            app(RotWorkflowService::class)->pauseMidnightOverdueRot();
        }
    }
}
"""

def replace_once(data, original, replacement, name):
    count = data.count(original)
    if count != 1:
        raise RuntimeError(f"Unexpected STAGING source for {name}; expected 1 got {count}")
    return data.replace(original, replacement, 1)

def cmd(args, root):
    p=subprocess.run(args,cwd=root,stdout=subprocess.PIPE,stderr=subprocess.STDOUT,
                     text=True,errors="surrogateescape",timeout=90)
    if p.returncode:
        raise RuntimeError("Preflight failed "+str(args[:3])+": "+p.stdout[-550:])
    return p.stdout

def patch(before):
    out=dict(before)
    staff=out[STAFF_SVC]
    staff=replace_once(
       staff,
       "    public function dashboard(int $staffId): array\n    {\n        $staff = Staff::query()->findOrFail($staffId);",
       "    public function dashboard(int $staffId): array\n    {\n"
       "        // "+MARK+": reconcile overdue running ROT before staff dashboard reads.\n"
       "        app(RotMidnightReadGuard::class)->reconcile();\n"
       "        $staff = Staff::query()->findOrFail($staffId);",
       "staff dashboard"
    )
    staff=replace_once(
       staff,
       "    public function rots(int $staffId, ?string $status = null): array\n    {\n        $query = $this->rotQuery($staffId);",
       "    public function rots(int $staffId, ?string $status = null): array\n    {\n"
       "        // "+MARK+": reconcile overdue before staff ROT list/status filter.\n"
       "        app(RotMidnightReadGuard::class)->reconcile();\n"
       "        $query = $this->rotQuery($staffId);",
       "staff ROT listing"
    )
    # The staff ROT detail endpoint is used by mobile as well as the list.
    single=re.compile(r'(    public function rot\([^\n]*\)\s*(?::[^{\n]+)?\s*\{\r?\n)')
    staff,count=single.subn(lambda m:m.group(1)+
         '        // '+MARK+': also reconcile overdue on the single-ROT detail API.\n'
         '        app(RotMidnightReadGuard::class)->reconcile();\n',staff,count=1)
    if count!=1:
        raise RuntimeError("Cannot locate single ROT detail method in StaffDashboardService")
    out[STAFF_SVC]=staff
    admin=out[JOB_CTL]
    admin=replace_once(
       admin,
       "        $this->admin($request);\n        $data=$service->detail($job);",
       "        $this->admin($request);\n"
       "        // "+MARK+": Job Card detail cannot display yesterday's overdue ROT as Running.\n"
       "        app(\\App\\Services\\RotMidnightReadGuard::class)->reconcile();\n"
       "        $data=$service->detail($job);",
       "admin JC detail"
    )
    out[JOB_CTL]=admin
    owner=out[OWNER_CTL]
    owner=replace_once(
       owner,
       "    public function dashboard(Request $request): JsonResponse\n    {\n        $this->admin($request);\n        $today=CarbonImmutable::now('Asia/Kolkata')->toDateString();",
       "    public function dashboard(Request $request): JsonResponse\n    {\n        $this->admin($request);\n"
       "        // "+MARK+": owner mobile dashboard ROT counts must reflect midnight pause.\n"
       "        app(\\App\\Services\\RotMidnightReadGuard::class)->reconcile();\n"
       "        $today=CarbonImmutable::now('Asia/Kolkata')->toDateString();",
       "owner mobile dashboard"
    )
    out[OWNER_CTL]=owner
    return out

def main():
    parser=argparse.ArgumentParser()
    parser.add_argument("--root",required=True)
    parser.add_argument("--apply",action="store_true")
    args=parser.parse_args()
    root=Path(args.root).expanduser().resolve()
    if root.name!="assam-erp-staging" or not (root/"artisan").is_file() or not (root/"vendor/autoload.php").is_file():
        raise RuntimeError("Refuse: not verified STAGING Laravel root")
    paths={name:root/name for name in SOURCES}
    if any(not x.is_file() or x.is_symlink() for x in paths.values()):
        raise RuntimeError("Required controller/service missing or symlink")
    newpath=root/NEW_SERVICE
    if newpath.is_symlink():
        raise RuntimeError("New guard path is symlink")
    originals={name:p.read_text(encoding="utf-8",errors="surrogateescape") for name,p in paths.items()}
    if all(MARK in x for x in originals.values()) and newpath.is_file() and MARK in newpath.read_text(encoding="utf-8",errors="surrogateescape"):
        print("AM_ROT_MIDNIGHT_READ_GUARD_ALREADY_APPLIED")
        return
    if any(MARK in x for x in originals.values()) or newpath.exists():
        raise RuntimeError("Existing or partial ROT guard: do not overwrite")
    modified=patch(originals)
    with tempfile.TemporaryDirectory(prefix="am-rot-midnight-readguard-") as tmp:
        folder=Path(tmp)
        for name,php in list(modified.items())+[(NEW_SERVICE,GUARD)]:
            file=folder/Path(name).name
            file.write_text(php,encoding="utf-8",errors="surrogateescape")
            cmd(["php","-l",str(file)],root)
            print("ROT_PHP_LINT_OK",name)
        testcode=r"""require 'vendor/autoload.php';$a=require 'bootstrap/app.php';"""
        testcode+=r"""$a->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();"""
        testcode+=r"""$z=\App\Services\RotWorkflowService::midnightCutoff(\Carbon\CarbonImmutable::parse('2026-12-04 19:45:00','Asia/Kolkata'));"""
        testcode+=r"""if($z->format('Y-m-d H:i:s')!=='2026-12-05 00:00:00')throw new \RuntimeException('cutoff mismatch');"""
        testcode+=r"""echo 'MIDNIGHT_IST_CUTOFF_TEST_OK',PHP_EOL;"""
        output=cmd(["php","-r",testcode],root)
        print(output.strip()[-120:])
    if not args.apply:
        print("ROT_MIDNIGHT_READ_GUARD_DRY_RUN_OK")
        return

    backup=root/"storage/app/rot_midnight_readguard_backups"/datetime.now(timezone.utc).strftime("%Y%m%dT%H%M%SZ")
    backup.mkdir(parents=True,exist_ok=False)
    touched=[]
    try:
        for name,php in list(modified.items())+[(NEW_SERVICE,GUARD)]:
            file=root/name
            existed=file.exists()
            if existed:
                b=backup/name
                b.parent.mkdir(parents=True,exist_ok=True)
                shutil.copy2(file,b)
            file.parent.mkdir(parents=True,exist_ok=True)
            with tempfile.NamedTemporaryFile(mode="w",encoding="utf-8",errors="surrogateescape",
                                             dir=file.parent,prefix=".amrot-",delete=False) as handle:
                handle.write(php)
                prepared=Path(handle.name)
            os.chmod(prepared,(file.stat().st_mode & 0o777) if existed else 0o644)
            os.replace(prepared,file)
            touched.append((name,existed))
        for name in list(SOURCES)+[NEW_SERVICE]:
            cmd(["php","-l",str(root/name)],root)
            if MARK not in (root/name).read_text(encoding="utf-8",errors="surrogateescape"):
                raise RuntimeError("Missing ROT guard marker "+name)
        print("ROT_MIDNIGHT_STAGING_READ_GUARD_DEPLOYED")
        print("BACKUP",backup)
        print("NO_ROT_DATABASE_ROWS_EDITED_BY_INSTALLER")
    except BaseException:
        for name,existed in reversed(touched):
            if existed:
                shutil.copy2(backup/name,root/name)
            else:
                (root/name).unlink(missing_ok=True)
        print("ROT_READ_GUARD_ROLLED_BACK",file=sys.stderr)
        raise

if __name__=="__main__":
    try:main()
    except BaseException as e:
        print("ROT_READ_GUARD_ABORTED",type(e).__name__,str(e)[:720],file=sys.stderr)
        sys.exit(1)
