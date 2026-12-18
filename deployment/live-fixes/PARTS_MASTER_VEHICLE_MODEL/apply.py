#!/usr/bin/env python3
"""Guarded, read-only-data staging Parts Master vehicle compatibility column."""
from pathlib import Path
import sys, re, os, tempfile, shutil, subprocess
root=Path(sys.argv[1]).resolve()
assert root.name.endswith('staging') and (root/'artisan').is_file(), 'Staging only'
view=root/'resources/views/admin/native/parts.blade.php'
partial=view.with_name('parts-results.blade.php')
assert partial.is_file() and "@include('admin.native.parts-results')" in view.read_text(), 'Expected active paginated Parts Master partial'
source=partial.read_text()
marker='AM_PARTS_MASTER_VEHICLE_FITMENT_V1'
php_verify=Path(__file__).with_name('verify.php')
def run(*a): subprocess.run(a,cwd=root,check=True)
def atomic(path,data):
    fd,tmp=tempfile.mkstemp(dir=path.parent)
    try:
        with os.fdopen(fd,'w') as f:f.write(data)
        os.chmod(tmp,path.stat().st_mode & 0o777)
        os.replace(tmp,path)
    finally:
        if os.path.exists(tmp):os.unlink(tmp)
if marker in source:
    assert source.count(marker)==1 and 'data-am-vehicle-fitment' in source
    run('php',str(php_verify))
    print('PARTS_VEHICLE_ALREADY_INSTALLED_VERIFIED')
    sys.exit(0)
assert 'AM_PARTS_MASTER_FAST_SEARCH_V1' in source and '@forelse($rows as $r)' in source
head=re.search(r'<thead\b[^>]*>.*?</thead>',source,re.S|re.I)
assert head, 'Missing Parts Master table heading'
headers=re.findall(r'<th\b[^>]*>',head.group(),re.I)
assert len(headers)==7, 'Unexpected column count: '+str(len(headers))
category=re.search(r'<th\b[^>]*>\s*Category\s*</th>',head.group(),re.I)
assert category, 'Category header changed'
header_at=head.start()+category.start()
part='<div>{{ $r->part_name }}</div>'
assert source.count(part)==1, 'Part name cell changed'
part_at=source.index(part)
end=source.index('</td>',part_at)+len('</td>')
assert re.match(r'\s*<td\b[^>]*>[^<]*\$r->category\b',source[end:],re.S), 'Unexpected next cell: expected category'
# Separate, visible column. Use exact stored master values, not vehicle text inferred from part names.
cell="""
<td data-am-vehicle-fitment style="min-width:120px">
    {{-- AM_PARTS_MASTER_VEHICLE_FITMENT_V1 --}}
    @php
        $amVehicleMake=trim((string)($r->vehicle_make ?? ''));
        $amVehicleModel=trim((string)($r->vehicle_model ?? ''));
    @endphp
    @if($amVehicleMake!=='' || $amVehicleModel!=='')
        <div style="font-weight:600;white-space:normal;overflow-wrap:anywhere">{{ $amVehicleMake!=='' ? $amVehicleMake : 'Make not set' }}</div>
        <div style="white-space:normal;overflow-wrap:anywhere">{{ $amVehicleModel!=='' ? $amVehicleModel : 'Model not set' }}</div>
    @else
        <span class="muted">Not assigned</span>
    @endif
</td>
"""
candidate=source[:end]+cell+source[end:]
candidate=candidate[:header_at]+'<th style="min-width:120px">Vehicle Make / Model</th>'+candidate[header_at:]
# Expand any existing full-width rows (empty result/edit row) by one.
candidate=re.sub(r'(\bcolspan\s*=\s*["\'])7(["\'])',r'\g<1>8\2',candidate,flags=re.I)
assert candidate.count(marker)==1 and candidate.count('data-am-vehicle-fitment')==1
assert candidate.count('<th style="min-width:120px">Vehicle Make / Model</th>')==1
# Preflight compiles the modified partial before touching the active view.
with tempfile.TemporaryDirectory() as td:
    blade=Path(td)/'candidate.blade.php'
    compiled=Path(td)/'compiled.php'
    blade.write_text(candidate)
    run('php','-r',r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));",str(blade),str(compiled))
    run('php','-l',str(compiled))
bk=root/'storage/app/am-backups'/marker
bk.mkdir(parents=True,exist_ok=False)
shutil.copy2(partial,bk/partial.name)
try:
    atomic(partial,candidate)
    run('php','artisan','view:clear')
    run('php',str(php_verify))
except BaseException:
    atomic(partial,source)
    subprocess.run(['php','artisan','view:clear'],cwd=root)
    print('PARTS_VEHICLE_ROLLED_BACK')
    raise
print('PARTS_VEHICLE_STAGING_DEPLOY_PASS; NO_DATABASE_WRITES')
