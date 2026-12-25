<?php
declare(strict_types=1);
/**
 * AM292 read-only forensic check: GRN inward vs Parts Master vs inventory_movements
 * and issue blocked on JC-20261207-00079. NO DB writes, no personal/customer data.
 */
$root=realpath($argv[1]??'');
if(!$root || basename($root)!=='assam-erp-staging' || !is_file($root.'/artisan')){fwrite(STDERR,"AM292_BAD_ROOT\n");exit(2);}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
$grn='GRN-261216210225-PWOAGZD';
$jc='JC-20261207-00079';
function pick($row,array $cols) {
  return array_intersect_key((array)$row,array_flip($cols));
}
function probe(string $table,array $columns,array $filters):void{
  if(!Schema::hasTable($table)){echo "AM292_TABLE_MISSING $table\n";return;}
  $have=Schema::getColumnListing($table);
  $sel=array_values(array_intersect($have,$columns));
  if(!$sel)return;
  $q=DB::table($table);$f=[];
  foreach($filters as $key=>$val){
    if(!in_array($key,$have,true))continue;
    $q->orWhere($key,$val);
    $f[]=$key;
  }
  if(!$f){echo "AM292_NO_FILTER $table\n";return;}
  $data=$q->limit(35)->get($sel)->all();
  echo "AM292_FOUND $table via ".implode(',',$f)." ".json_encode($data,JSON_THROW_ON_ERROR)."\n";
}
$part=DB::table('parts_master')->where('part_code','AM-0486')->first();
if(!$part) $part=DB::table('parts_master')->where('part_code','0486')->first();
if(!$part){echo "AM292_MASTER_PART_NOT_FOUND\n";}else{
 $id=(int)$part->id;
 echo "AM292_MASTER_PART ".json_encode(pick($part,['id','part_code','part_name','stock_qty','active','is_active','updated_at']),JSON_THROW_ON_ERROR)."\n";
 $all=DB::table('inventory_movements')->where('part_master_id',$id)->orderBy('created_at')->orderBy('id')->get([
   'id','created_at','movement_type','qty_in','qty_out','balance_after','reference_no','job_card_id','note'
 ]);
 $first=$all->first();
 $initial=$first?(float)$first->balance_after-(float)$first->qty_in+(float)$first->qty_out:(float)$part->stock_qty;
 $in=$all->sum(fn($x)=>(float)$x->qty_in);
 $out=$all->sum(fn($x)=>(float)$x->qty_out);
 echo "AM292_FILTER_STOCK_SUMMARY ".json_encode([
  'part_id'=>$id,'count'=>$all->count(),'opening_derived'=>$initial,
  'qty_in'=>$in,'qty_out'=>$out,'movement_reconstructed'=>$initial+$in-$out,
  'current_master'=>(float)$part->stock_qty,
  'variance_master_minus_movements'=>(float)$part->stock_qty-($initial+$in-$out)
 ],JSON_THROW_ON_ERROR)."\n";
 echo "AM292_MOVEMENT_BY_TYPE ".json_encode($all->groupBy('movement_type')->map(fn($rows)=>[
   'count'=>$rows->count(),'qty_in'=>$rows->sum(fn($m)=>(float)$m->qty_in),
   'qty_out'=>$rows->sum(fn($m)=>(float)$m->qty_out)
  ])->all(),JSON_THROW_ON_ERROR)."\n";
 echo "AM292_MOVEMENT_FIRST ".json_encode($all->take(6)->map(fn($m)=>pick($m,['id','created_at','movement_type','qty_in','qty_out','balance_after','reference_no','job_card_id']))->all(),JSON_THROW_ON_ERROR)."\n";
 echo "AM292_MOVEMENT_LAST ".json_encode($all->take(-35)->map(fn($m)=>pick($m,['id','created_at','movement_type','qty_in','qty_out','balance_after','reference_no','job_card_id']))->all(),JSON_THROW_ON_ERROR)."\n";
 $p=DB::table('workshop_purchases')->where('part_master_id',$id)->get();
 echo "AM292_PURCHASE_MATCHES ".json_encode($p->map(fn($r)=>pick($r,['id','purchase_no','purchase_batch_no','purchase_date','qty','record_status','part_master_id','job_card_id','grn_id','grn_no','supplier_invoice']))->all(),JSON_THROW_ON_ERROR)."\n";
}
$schema=DB::select('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND (TABLE_NAME LIKE ? OR TABLE_NAME LIKE ?) ORDER BY TABLE_NAME',['%grn%','%goods_receipt%']);
echo "AM292_GRN_TABLE_NAMES ".json_encode(array_map(fn($x)=>$x->TABLE_NAME,$schema),JSON_THROW_ON_ERROR)."\n";
foreach($schema as $t){
 $name=$t->TABLE_NAME;
 if(!preg_match('/^[a-z0-9_]+$/i',$name))continue;
 $cols=Schema::getColumnListing($name);
 $matches=array_values(array_filter($cols,fn($c)=>preg_match('/grn(_number|_no|_code)?$|receipt_no|receipt_number|reference_no|grn_ref|grn_id|goods_receipt_no/i',$c)));
 if(!$matches){echo "AM292_GRN_COLUMNS ".$name." ".json_encode(array_values(array_filter($cols,fn($c)=>preg_match('/part|qty|quantity|receipt|stock|reference|grn|item/i',$c))),JSON_THROW_ON_ERROR)."\n";continue;}
 $q=DB::table($name);
 $q->where(function($w)use($matches,$grn){foreach($matches as $col){if($col==='grn_id')continue;$w->orWhere($col,$grn);}});
 $data=$q->limit(35)->get();
 $allowed=['id','grn_no','grn_number','grn_code','receipt_no','receipt_number','reference_no','part_master_id','part_id','part_code','part_name','item_name','qty','quantity','received_qty','accepted_qty','stock_qty','purchase_id','purchase_batch_no','job_card_id','created_at','updated_at','stock_movement_id','movement_id','movement_type','record_status','status'];
 echo "AM292_GRN_TABLE ".$name." ".json_encode(array_map(fn($r)=>pick($r,$allowed),$data->all()),JSON_THROW_ON_ERROR)."\n";
}
if(Schema::hasTable('job_cards')){
 $job=DB::table('job_cards')->where('job_no',$jc)->first();
 if($job){
  echo "AM292_JOB_CARD ".json_encode(pick($job,['id','job_no','status','invoice_id']),JSON_THROW_ON_ERROR)."\n";
  $lines=DB::table('job_card_parts')->where('job_card_id',$job->id)->get();
  echo "AM292_JOB_PART_LINES ".json_encode($lines->map(fn($r)=>pick($r,['id','part_master_id','part_code','part_name','description','qty','issue_status','created_at']))->all(),JSON_THROW_ON_ERROR)."\n";
 }
}
echo "AM292_READ_ONLY_GRN_STOCK_DIAGNOSTIC_COMPLETE\n";