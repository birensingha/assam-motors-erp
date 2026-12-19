#!/usr/bin/env python3
from pathlib import Path
import sys,re,subprocess
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
files=['routes/web.php','resources/views/layouts/erp.blade.php','app/Models/RotSession.php','app/Services/RotWorkflowService.php','app/Services/StaffDashboardService.php']
for name in files:
 p=root/name
 if not p.is_file():continue
 print('FILE',name)
 lines=p.read_text(errors='replace').splitlines()
 if name.endswith('web.php'):pattern=r"Route::.*(group|job.cards|rot|alert|notification|journal)|middleware|prefix"
 elif name.endswith('erp.blade.php'):pattern=r"@yield\(|@stack\(|</body>|<body|alert|notification|topbar|@include\(|auth\(\)|</script>"
 elif name.endswith('RotSession.php'):pattern=r'.+'
 else:pattern=r"function\s+\w*(start|pause|resume|complete|serialize|clock|elapsed|remaining|actual|rotQuery)\w*\s*\(|total_seconds|start_time|std_hours|productive_seconds|first_start_at"
 ix=set()
 for i,l in enumerate(lines):
  if re.search(pattern,l,re.I):ix.update(range(max(0,i-2),min(len(lines),i+5)))
 for i in sorted(ix)[:500]:print(f'{i+1}: {lines[i][:800]}')
php=r"""require 'vendor/autoload.php';$a=require 'bootstrap/app.php';$a->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach(['rot_sessions','job_cards','erp_auth_users'] as $t){
 echo 'TABLE '.$t.PHP_EOL;
 foreach(\Illuminate\Support\Facades\DB::select('SHOW COLUMNS FROM '.$t) as $c) echo $c->Field.' '.$c->Type.PHP_EOL;
}
echo 'ROT_STATUS_COUNTS '.json_encode(\Illuminate\Support\Facades\DB::table('rot_sessions')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n','status')).PHP_EOL;
echo 'APP_TIMEZONE '.config('app.timezone').PHP_EOL;
echo 'ROT_REMINDER_AUDIT_PASS'.PHP_EOL;"""
subprocess.run(['php','-r',php],cwd=root,check=True)
