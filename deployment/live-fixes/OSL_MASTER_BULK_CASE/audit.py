#!/usr/bin/env python3
from pathlib import Path
import sys,re,subprocess
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
p=root/'resources/views/osl-masters/index.blade.php'
print('OSL_MASTER_VIEW_EXISTS',p.is_file())
if p.is_file():print(p.read_text(errors='replace'))
for i,l in enumerate((root/'routes/web.php').read_text(errors='replace').splitlines(),1):
 if 245<=i<=275:print('ROUTE',i,l)
code=r"""
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try{
 $db=\Illuminate\Support\Facades\DB::table('workshop_osl_master');
 echo 'OSL_COLUMNS='.json_encode(\Illuminate\Support\Facades\Schema::getColumnListing('workshop_osl_master')).PHP_EOL;
 echo 'OSL_COUNT='.$db->count().PHP_EOL;
 $user=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
 $req=\Illuminate\Http\Request::create('/erp/osl-masters','GET');$req->setUserResolver(fn()=>$user);
 $app['session']->driver()->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());
 $app['auth']->setUser($user);
 $view=$app->make(\App\Http\Controllers\Web\AdminOslQuickMasterController::class)->index($req);
 echo 'OSL_CONTROLLER_PASS'.PHP_EOL;
 echo 'OSL_RENDER_BYTES='.strlen($view->render()).PHP_EOL;
}catch(\Throwable $e){echo 'OSL_REPRO_ERROR '.get_class($e).' '.mb_substr($e->getMessage(),0,900).PHP_EOL;}
"""
subprocess.run(['php','-r',code],cwd=root,check=True)
for p in [root/'resources/views/job-cards/show.blade.php',root/'resources/views/purchases/osl-create.blade.php']:
 print('CASE_UI',p.relative_to(root))
 for i,l in enumerate(p.read_text(errors='replace').splitlines(),1):
  if re.search(r'text-transform\s*:\s*uppercase|\.toUpperCase\(',l,re.I) and re.search(r'osl|description|name|master|input|value',l,re.I):print(i,l[:500])
print('OSL_MASTER_DEEP_AUDIT_COMPLETE_NO_WRITES')
