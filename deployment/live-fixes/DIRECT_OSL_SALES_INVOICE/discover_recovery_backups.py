#!/usr/bin/env python3
"""Read-only local backup discovery. Never output customer data or modify backups."""
import gzip,json,os,pathlib,re,sys,hashlib
root=pathlib.Path(sys.argv[1]).resolve()
if root.name!="assam-erp-staging" or not (root/"artisan").is_file():
    raise SystemExit("STOP invalid staging root")
home=pathlib.Path.home()
roots=[root/"storage/app",root/"storage/backups",root/"backups",home/"backups",home/"backup"]
tables=("direct_osl_invoice_details","direct_osl_invoice_lines")
seen=set()
candidates=[]
for base in roots:
    if not base.is_dir():continue
    for directory,dirs,files in os.walk(base,followlinks=False):
        d=pathlib.Path(directory)
        if len(d.relative_to(base).parts)>=5:dirs[:]=[]
        dirs[:]=[x for x in dirs if not x.startswith(".") and x not in ("public","cache","vendor","node_modules","sessions")]
        for name in files:
            p=d/name
            if p.is_symlink() or not p.is_file():continue
            if name in tuple(t+".jsonl" for t in tables) or re.search(r"\.(?:sql(?:\.gz)?|tar(?:\.gz)?|tgz|zip)$",name,re.I):
                if p in seen:continue
                seen.add(p)
                candidates.append(p)
candidates.sort(key=lambda p:p.stat().st_mtime,reverse=True)
print("BACKUP_CANDIDATES",len(candidates))
for p in candidates[:100]:
    # Identifier only: no file paths or data exposed to CI logs.
    tag=hashlib.sha256(str(p).encode()).hexdigest()[:16]
    size=p.stat().st_size
    if p.name.endswith(".jsonl"):
        table=p.name[:-6];count=0
        if size>100*1024*1024:
            print("JSONL_SKIPPED_SIZE",tag,table,size);continue
        try:
            with p.open(encoding="utf-8") as f:
                for line in f:
                    row=json.loads(line)
                    if str(row.get("invoice_id"))=="54":count+=1
            print("JSONL_TARGET_ROWS",tag,table,count)
        except (OSError,ValueError,AttributeError):
            print("JSONL_UNREADABLE",tag,table)
    elif p.name.lower().endswith((".sql",".sql.gz")):
        # Report table presence only; a SQL dump is not a validated restore candidate.
        if size>200*1024*1024:
            print("SQL_SKIPPED_SIZE",tag,size);continue
        try:
            opener=gzip.open if p.name.lower().endswith(".gz") else open
            found=set();total=0;limited=False
            with opener(p,"rb") as f:
                while True:
                    chunk=f.read(1024*1024)
                    if not chunk:break
                    total+=len(chunk)
                    data=tail+chunk if total>len(chunk) else chunk
                    for table in tables:
                        if table.encode() in data:found.add(table)
                    tail=data[-128:]
                    if total>=512*1024*1024:
                        limited=True;break
                    if len(found)==len(tables):break
            print("SQL_TABLE_PRESENCE",tag,",".join(sorted(found)) or "none","scan_limited="+str(limited))
        except (OSError,EOFError):
            print("SQL_UNREADABLE",tag)
    else:
        print("ARCHIVE_REQUIRES_INSPECTION",tag,p.suffix,size)
if len(candidates)>100:print("CANDIDATE_LIMIT_REACHED")
print("DIRECT_OSL_BACKUP_DISCOVERY_COMPLETE; NO_DB_WRITES")
