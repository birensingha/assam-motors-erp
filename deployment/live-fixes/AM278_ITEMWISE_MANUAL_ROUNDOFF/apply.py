#!/usr/bin/env python3
"""AM278 STAGING: manual signed Round Off per original Purchase Bill for the
Item-wise Purchase Return / Supplier Credit Note entry.

Existing purchase, stock, return documents, payment allocations and database
rows are NOT changed by this installer. Only the next user-authorized return
posting will use manually entered round-off (up to 99 paise each bill).
Existing bill-first Purchase Return remains automatically rounded.

Fail closed on source drift; PHP + Blade lint before write, backups, rollback.
"""
import argparse
from datetime import datetime, timezone
from pathlib import Path
import os
import shutil
import subprocess
import sys
import tempfile

MARK = "AM278_ITEMWISE_MANUAL_ROUNDOFF_20261204"
WEB = "app/Http/Controllers/Web/AdminPurchaseReturnItemwiseController.php"
POSTER = "app/Http/Controllers/Web/AdminPurchaseReturnController.php"
VIEW = "resources/views/purchase-returns/itemwise.blade.php"
FILES = (WEB, POSTER, VIEW)

def once(text, old, new, label):
    n = text.count(old)
    if n != 1:
        raise RuntimeError("Unexpected STAGING source for "+label+"; match count="+str(n))
    return text.replace(old, new, 1)

def checked(cmd, root):
    p = subprocess.run(cmd, cwd=str(root), stdout=subprocess.PIPE,
                       stderr=subprocess.STDOUT, text=True,
                       errors="surrogateescape", timeout=90)
    if p.returncode != 0:
        raise RuntimeError("Failed preflight "+str(cmd[:2])+": "+p.stdout[-600:])
    return p.stdout

def patch(original):
    s = dict(original)

    # The item-wise intake validates one manual adjustment for EACH original
    # supplier bill. Keys are the server-selected anchor purchase IDs, not
    # untrusted browser-supplied bill references.
    w = s[WEB]
    w = once(w,
        "            'lines.*.qty'=>['required','numeric','gt:0','max:9999999'],",
        "            'lines.*.qty'=>['required','numeric','gt:0','max:9999999'],\n"
        "            // "+MARK+": each original bill gets its own two-decimal signed Round Off.\n"
        "            'manual_round_off'=>['required','array','min:1','max:15'],\n"
        "            'manual_round_off.*'=>['required','numeric','between:-0.99,0.99','decimal:0,2'],",
        "itemwise manual field validation")
    w = once(w,
        "        ksort($groups,SORT_STRING);",
        """        // AM278_ITEMWISE_MANUAL_ROUNDOFF_20261204: reject missing / unrelated
        // adjustments before posting any financial document.
        $expectedAnchors=array_map(static fn($g)=>(string)$g['anchor'],array_values($groups));
        $receivedAnchors=array_map('strval',array_keys($data['manual_round_off']));
        sort($expectedAnchors,SORT_STRING);sort($receivedAnchors,SORT_STRING);
        if($expectedAnchors!==$receivedAnchors)
            $this->reject('manual_round_off','Enter Manual Round Off for each selected Purchase Bill. Re-select the items if bills changed.');
        ksort($groups,SORT_STRING);""",
        "itemwise per-bill anchor validation")
    w = once(w,
        "            foreach($groups as $groupName=>$group){\n                // UUID v5 per source bill avoids duplicate posts on form re-submission.",
        """            foreach($groups as $groupName=>$group){
                $manualAdjustment=(string)$data['manual_round_off'][$group['anchor']];
                // UUID v5 per source bill avoids duplicate posts on form re-submission.""",
        "extract one manual adjustment per bill")
    w = once(w,
        """                    foreach($group['items'] as $lineId=>$qty){
                        if(!array_key_exists($lineId,$actual) ||
                           abs((float)$actual[$lineId]-(float)$qty)>0.0001)
                            $this->reject('request_key','Existing return differs from this submission.');
                    }
                    $documents[]""",
        """                    foreach($group['items'] as $lineId=>$qty){
                        if(!array_key_exists($lineId,$actual) ||
                           abs((float)$actual[$lineId]-(float)$qty)>0.0001)
                            $this->reject('request_key','Existing return differs from this submission.');
                    }
                    // AM278: resubmitted UUID cannot silently replace an earlier manual amount.
                    if(abs((float)$prior->round_off-(float)$manualAdjustment)>0.001)
                        $this->reject('request_key','This Purchase Return was already posted with a different Round Off. Open the original document to reconcile.');
                    $documents[]""",
        "duplicate-submission monetary reconciliation")
    w = once(w,
        "                    'items'=>$group['items'],",
        "                    'items'=>$group['items'],\n"
        "                    'manual_round_off'=>$manualAdjustment, // "+MARK,
        "forward manual value to existing guarded posting service")
    s[WEB] = w

    p = s[POSTER]
    p = once(p,
        "            'items.*'=>['nullable','numeric','min:0','max:9999999'],",
        "            'items.*'=>['nullable','numeric','min:0','max:9999999'],\n"
        "            // "+MARK+": optional here; only item-wise entry supplies it.\n"
        "            'manual_round_off'=>['sometimes','required','numeric','between:-0.99,0.99','decimal:0,2'],",
        "existing poster manual field validation")
    p = once(p,
        """            $pre=$grossCents;
            $grand = $type==='PART' ? (int)round($pre/100,0,PHP_ROUND_HALF_UP)*100 : $pre;
            $roundOff=$grand-$pre;
            if ($grand<=0) $this->reject('items','Return amount must be positive.');""",
        """            $pre=$grossCents;
            // AM278_ITEMWISE_MANUAL_ROUNDOFF_20261204: only an explicitly
            // validated manual field overrides automatic bill-first rounding.
            if(array_key_exists('manual_round_off',$data)){
                $roundOff=$this->cents($data['manual_round_off']);
                $grand=$pre+$roundOff;
            } else {
                $grand = $type==='PART' ? (int)round($pre/100,0,PHP_ROUND_HALF_UP)*100 : $pre;
                $roundOff=$grand-$pre;
            }
            if ($grand<=0) $this->reject('manual_round_off','Grand Total must be positive after Round Off.');""",
        "server-authoritative return rounding computation")
    p = once(p,
        """            } else {
                foreach($items as $item) {
                    $p=$byId->get($item['purchase_id']);""",
        """            } else {
                // AM278: do not increase supplier credit beyond outstanding OSL
                // bill liability using a positive manually entered Round Off.
                if(array_key_exists('manual_round_off',$data) && $roundOff>0){
                    $availableCents=0;
                    foreach($source as $purchaseLine){
                        $availableCents += $this->cents($purchaseLine->total_amount)
                            - $this->billPaid('','OSL',(int)$purchaseLine->id)
                            - $this->priorAmount((int)$purchaseLine->id,'total_amount');
                    }
                    if($grand>$availableCents+1)
                        $this->reject('manual_round_off','Manual Round Off would exceed the unpaid OSL supplier balance.');
                }
                foreach($items as $item) {
                    $p=$byId->get($item['purchase_id']);""",
        "OSL positive roundoff unpaid-liability cap")
    s[POSTER] = p

    v = s[VIEW]
    v = once(v,
        """      <div class="am254-foot">
        <div><div class="am254-status">Estimated Return Credit (final GST & round-off server-calculated)</div>""",
        """      {{-- AM278_ITEMWISE_MANUAL_ROUNDOFF_20261204: each source bill = separate credit note. --}}
      <section id="am278-manual-roundoff" style="margin:12px 0;padding:14px;background:#f4f9ff;border:1px solid #c6d8ed;border-radius:9px" hidden>
        <strong style="display:block;margin-bottom:7px">Manual Round Off (₹) — per Purchase Bill / Credit Note</strong>
        <div id="am278-roundoff-fields" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(235px,1fr));gap:10px"></div>
        <small style="display:block;margin-top:8px;color:#58728b">Enter + amount to increase credit or − amount to decrease it (−0.99 to +0.99; max 2 decimals). Default ₹0.00. Each bill is posted separately and verified by server.</small>
      </section>
      <div class="am254-foot">
        <div><div class="am254-status">Estimated Return Credit (manual round-off included; GST and payable rechecked on posting)</div>""",
        "manual roundoff fields after item selection")
    v = once(v,
        "  var selected=new Map(),count=0,timer,controller=null,latest=[];",
        """  var selected=new Map(),count=0,timer,controller=null,latest=[];
  // AM278: adjustments are keyed by the same vendor|type|bill grouping as the server.
  var am278Values=new Map(),am278Subtotal=0;
  var am278Fields=document.getElementById('am278-roundoff-fields');
  var am278Section=document.getElementById('am278-manual-roundoff');""",
        "client roundoff state")
    v = once(v,
        "    selected.clear();tbody.textContent='';",
        "    selected.clear();am278Values.clear();tbody.textContent='';",
        "clear stale adjustments when vendor changes")
    v = once(v,
        """  function update(){
    var sum=0,groups=new Set();""",
        """  function am278RefreshTotal(){
    var cents=Math.round(am278Subtotal*100),valid=true;
    am278Fields.querySelectorAll('input[data-am278-manual]').forEach(function(input){
      var raw=input.value.trim(),val=Number(raw),amount=Math.round(val*100);
      var good=raw!=='' && Number.isFinite(val) && Math.abs(amount)<=99
        && Math.abs(val*100-amount)<0.0000001;
      input.setCustomValidity(good?'':'Round Off must be between -0.99 and +0.99 with maximum two decimal places.');
      if(!good)valid=false;else cents+=amount;
    });
    document.getElementById('am254-total').textContent='₹'+fmt(cents/100);
    submit.disabled=selected.size===0 || !vendorIdInput.value || !valid || cents<=0;
  }
  function update(){
    var sum=0,groups=new Map();""",
        "realtime signed manual total validation")
    v = once(v,
        "      groups.add(String(d.vendor_id)+'|'+d.purchase_type+'|'+d.purchase_bill);",
        """      var billKey=String(d.vendor_id)+'|'+d.purchase_type+'|'+d.purchase_bill;
      if(!groups.has(billKey))groups.set(billKey,{anchor:String(d.purchase_id),ref:d.purchase_bill,type:d.purchase_type});""",
        "group UI per source purchase bill")
    v = once(v,
        """    document.getElementById('am254-item-count').textContent=selected.size+' items selected';
    document.getElementById('am254-total').textContent='₹'+fmt(sum);
    document.getElementById('am254-document-count').textContent=groups.size+
      ' supplier return document(s), each linked to its original Purchase Bill';
    submit.disabled=selected.size===0 || !vendorIdInput.value;
  }""",
        """    document.getElementById('am254-item-count').textContent=selected.size+' items selected';
    am278Subtotal=sum;
    am278Fields.replaceChildren();
    am278Section.hidden=groups.size===0;
    groups.forEach(function(bill,billKey){
      var wrap=document.createElement('label');
      wrap.style.cssText='display:flex;flex-direction:column;gap:6px;color:#264b68;font-weight:750';
      wrap.textContent='Purchase Bill '+bill.ref+' ('+bill.type+') · Round Off ₹';
      var input=document.createElement('input');
      input.type='number';input.min='-0.99';input.max='0.99';input.step='0.01';
      input.name='manual_round_off['+bill.anchor+']';
      input.value=am278Values.has(billKey)?am278Values.get(billKey):'0.00';
      input.required=true;input.dataset.am278Manual='1';
      input.style.cssText='min-height:36px;max-width:190px;padding:8px;border:1px solid #a4c0d8;border-radius:6px;background:#fff;color:#193954';
      input.setAttribute('aria-label','Manual Round Off for purchase bill '+bill.ref);
      input.addEventListener('input',function(){
        am278Values.set(billKey,input.value);am278RefreshTotal();
      });
      wrap.appendChild(input);am278Fields.appendChild(wrap);
    });
    document.getElementById('am254-document-count').textContent=groups.size+
      ' supplier return document(s), each linked to its original Purchase Bill';
    am278RefreshTotal();
  }""",
        "render per-credit-note manual roundoff and total preview")
    s[VIEW] = v
    return s

def main():
    parser=argparse.ArgumentParser()
    parser.add_argument("--root",required=True)
    parser.add_argument("--apply",action="store_true")
    args=parser.parse_args()
    root=Path(args.root).expanduser().resolve()
    if root.name!="assam-erp-staging" or not (root/"artisan").is_file() or not (root/"vendor/autoload.php").is_file():
        raise RuntimeError("STAGING Laravel root verification failed")
    files={name:root/name for name in FILES}
    if any(not p.is_file() or p.is_symlink() for p in files.values()):
        raise RuntimeError("Missing required source or symlink not permitted")
    originals={name:p.read_text(encoding="utf-8",errors="surrogateescape") for name,p in files.items()}
    if all(MARK in txt for txt in originals.values()):
        print("AM278_MANUAL_ROUNDOFF_ALREADY_APPLIED")
        return
    if any(MARK in txt for txt in originals.values()):
        raise RuntimeError("Partial AM278 patch, manual review required")
    updated=patch(originals)

    with tempfile.TemporaryDirectory(prefix="am278-roundoff-preflight-") as td:
        temp=Path(td)
        for name in FILES:
            source=updated[name]
            if name.endswith(".blade.php"):
                inp=temp/"itemwise.blade.php"
                inp.write_text(source,encoding="utf-8",errors="surrogateescape")
                php=(r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';"""
                     r"""$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();"""
                     r"""echo \Illuminate\Support\Facades\Blade::compileString(file_get_contents($argv[1]));""")
                compiled=checked(["php","-r",php,str(inp)],root)
                comp=temp/"itemwise.compiled.php"
                comp.write_text(compiled,encoding="utf-8",errors="surrogateescape")
                checked(["php","-l",str(comp)],root)
                print("AM278_BLADE_COMPILED_AND_LINT_OK")
            else:
                inp=temp/Path(name).name
                inp.write_text(source,encoding="utf-8",errors="surrogateescape")
                checked(["php","-l",str(inp)],root)
                print("AM278_PHP_LINT_OK",name)
    if not args.apply:
        print("AM278_DRY_RUN_OK_NO_STAGING_WRITES")
        return

    stamp=datetime.now(timezone.utc).strftime("%Y%m%dT%H%M%SZ")
    backup=root/"storage/app/am278_manual_roundoff_backups"/stamp
    backup.mkdir(parents=True,exist_ok=False)
    changed=[]
    try:
        for name,source in updated.items():
            path=files[name]
            old=backup/name
            old.parent.mkdir(parents=True,exist_ok=True)
            shutil.copy2(path,old)
            with tempfile.NamedTemporaryFile(mode="w",encoding="utf-8",errors="surrogateescape",
                                             dir=path.parent,prefix=".am278-",delete=False) as fh:
                fh.write(source)
                pending=Path(fh.name)
            os.chmod(pending,path.stat().st_mode & 0o777)
            os.replace(pending,path)
            changed.append(name)
        for name in (WEB,POSTER):
            checked(["php","-l",str(files[name])],root)
        for name in FILES:
            if MARK not in files[name].read_text(encoding="utf-8",errors="surrogateescape"):
                raise RuntimeError("Missing AM278 marker "+name)
        print("AM278_STAGING_MANUAL_ROUNDOFF_DEPLOYED")
        print("BACKUP_FOLDER",backup)
        print("CHANGED_SOURCE_FILES",len(changed))
        print("NO_FINANCIAL_OR_INVENTORY_RECORDS_WRITTEN")
    except BaseException:
        for name in reversed(changed):
            shutil.copy2(backup/name,files[name])
        print("AM278_ROLLED_BACK",file=sys.stderr)
        raise

if __name__=="__main__":
    try:main()
    except BaseException as e:
        print("AM278_ABORTED",type(e).__name__,str(e)[:800],file=sys.stderr)
        sys.exit(1)
