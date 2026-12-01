#!/usr/bin/env python3
"""Staging-only Parts Master pagination and lightweight live search."""
from pathlib import Path
import sys,re,os,subprocess,tempfile,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name.endswith('staging') and (root/'artisan').is_file()
controller=root/'app/Http/Controllers/Web/AdminNativeModuleController.php'
view=root/'resources/views/admin/native/parts.blade.php'
partial=view.with_name('parts-results.blade.php')
marker='AM_PARTS_MASTER_FAST_SEARCH_V1'
old={p:p.read_text() for p in (controller,view)}
if all(marker in x for x in old.values()) and partial.is_file() and marker in partial.read_text():
 print('PARTS_FAST_ALREADY_INSTALLED');sys.exit(0)
assert not partial.exists() and not any(marker in x for x in old.values()),'Partial install or existing partial'
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:100]
 return s.replace(a,b,1)
s=old[controller]
a="""    public function parts(Request $request): View { $this->admin($request); $q=trim((string)$request->query('q','')); $rows=collect(); if(Schema::hasTable('parts_master')){$query=DB::table('parts_master')->orderBy('part_code'); if($q!=='')$query->where(function($w)use($q){$like="%{$q}%";foreach(['part_code','part_name','category','vehicle_make','vehicle_model','hsn_code'] as $c)$w->orWhere($c,'like',$like);});$rows=$query->limit(800)->get();} return view('admin.native.parts',compact('rows','q')); }"""
b=r"""    // AM_PARTS_MASTER_FAST_SEARCH_V1
    private function partsMasterSearchQuery(string $q): \Illuminate\Database\Query\Builder
    {
        $query=DB::table('parts_master');
        $words=preg_split('/\s+/u',trim($q),-1,PREG_SPLIT_NO_EMPTY) ?: [];
        foreach(array_unique($words) as $word){
            $like='%'.str_replace(['!','%','_'],['!!','!%','!_'],mb_strtolower($word,'UTF-8')).'%';
            $query->where(function($w)use($like){
                foreach(['part_code','part_name','category','sub_category','vehicle_make','vehicle_model','hsn_code'] as $c){
                    $w->orWhereRaw("LOWER(COALESCE(".$c.",'')) LIKE ? ESCAPE '!'",[$like]);
                }
            });
        }
        return $query->orderBy('part_code')->orderBy('id');
    }

    public function parts(Request $request): View
    {
        $this->admin($request);
        $validated=$request->validate(['q'=>['nullable','string','max:200']]);
        $q=trim((string)($validated['q']??''));
        $rows=Schema::hasTable('parts_master')
            ? $this->partsMasterSearchQuery($q)->simplePaginate(50)->appends(['q'=>$q])
            : new \Illuminate\Pagination\Paginator([],50,1,['path'=>$request->url()]);
        $template=$request->header('X-Requested-With')==='AM220-Live-Master-Search'
            ? 'admin.native.parts-results' : 'admin.native.parts';
        return view($template,compact('rows','q'));
    }"""
s=once(s,a,b)
v=old[view]
start=v.index('<div class="card table-card"><div class="table-scroll"><table')
assert v.count('<div class="card table-card"><div class="table-scroll"><table')==1
m=re.search(r'</tbody>\s*</table>\s*</div>\s*</div>',v[start:])
assert m,'Table end anchor absent'
end=start+m.end()
table=v[start:end]
assert '@forelse($rows as $r)' in table and 'partEdit{{ $r->id }}' in table and '@endforelse' in table
# Keep table and every edit field exactly as before, append navigation inside card.
nav=r"""
<div class="actions" style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:10px 12px;flex-wrap:wrap">
    <span class="muted" data-am-parts-page-label>Showing {{ $rows->firstItem() ?? 0 }}–{{ $rows->lastItem() ?? 0 }} · Page {{ $rows->currentPage() }}</span>
    <div style="display:flex;gap:8px">
        @if($rows->previousPageUrl())<a class="btn small" href="{{ $rows->previousPageUrl() }}">← Previous</a>@endif
        @if($rows->hasMorePages())<a class="btn small" href="{{ $rows->nextPageUrl() }}">Next →</a>@endif
    </div>
</div>
"""
table=table[:table.rfind('</div>')]+nav+table[table.rfind('</div>'):]
table='{{-- '+marker+' --}}\n'+table+'\n'
v=v[:start]+"{{-- "+marker+" --}}\n@include('admin.native.parts-results')"+v[end:]
v=once(v,'<span class="badge">{{ $rows->count() }} shown</span>','<span class="badge" id="am-parts-shown">{{ $rows->count() }} shown</span>')
v=once(v,'placeholder="🔎 Search part code / name / category / vehicle"','maxlength="200" placeholder="🔎 Search any word / code / HSN / vehicle"')
v=once(v,"         const count=records(match);","         const count=records(match);\n         const badge=document.getElementById('am-parts-shown');\n         if(badge)badge.textContent=count+' shown';") if "         const count=records(match);" in v else once(v,"const count=records(match);","const count=records(match);\n         const badge=document.getElementById('am-parts-shown');\n         if(badge)badge.textContent=count+' shown';")
# Preserve standard GET pagination and native no-JS search. Search results are HTML fragments.
assert 'AM220-Live-Master-Search' in v and 'table.innerHTML=match.innerHTML;' in v and "url.searchParams.delete('page')" in v
# Page count message is explicitly per page, not total matched records.
v=once(v,"'Showing '+count+' matching records'","'Showing '+count+' matching records on this page'")
v=once(v,"'Showing '+count+' master records'","'Showing '+count+' master records on this page'")
candidate={controller:s,view:v,partial:table}
with tempfile.TemporaryDirectory() as d:
 t=Path(d);php=t/'controller.php';php.write_text(s)
 subprocess.run(['php','-l',str(php)],cwd=root,check=True)
 for p in (view,partial):
  blade=t/'view.blade.php';compiled=t/'compiled.php';blade.write_text(candidate[p])
  script=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
  subprocess.run(['php','-r',script,str(blade),str(compiled)],cwd=root,check=True)
  subprocess.run(['php','-l',str(compiled)],cwd=root,check=True)
print('PARTS_FAST_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
backup=root/'storage/app/am-backups'/marker
assert not backup.exists()
backup.mkdir(parents=True)
for p in old:shutil.copy2(p,backup/p.name)
def write(p,data):
 fd,tmp=tempfile.mkstemp(dir=p.parent)
 try:
  with os.fdopen(fd,'w') as f:f.write(data)
  os.chmod(tmp,(p.stat().st_mode&0o777) if p.exists() else 0o644);os.replace(tmp,p)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 for p,data in candidate.items():write(p,data)
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 for p,data in candidate.items():assert p.read_text()==data
except BaseException:
 for p,data in old.items():write(p,data)
 if partial.exists():partial.unlink()
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 raise
print('PARTS_FAST_PATCH_APPLIED_SOURCE_VERIFIED_NO_DATA_WRITES')
