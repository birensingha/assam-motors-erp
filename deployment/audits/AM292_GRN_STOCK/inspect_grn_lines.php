<?php
declare(strict_types=1);
/** AM292 read-only GRN #31 mapped items, current stock, verified stock-in, issue shortages. */
$root=realpath($argv[1]??'');
if(!$root||basename($root)!=='assam-erp-staging'||!is_file($root.'/artisan')){fwrite(STDERR,"AM292_BAD_ROOT\n");exit(2);}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
$ref='GRN-261216210225-PWOAGZD';
$header=DB::table('am260_grns')->where('grn_no',$ref)->first();
if(!$header){echo "AM292_GRN_NOT_FOUND\n";exit(3);}
echo "AM292_GRN_HEADER ".json_encode(array_intersect_key((array)$header,array_flip(['id','grn_no','job_card_id','status','received_at','created_at'])),JSON_THROW_ON_ERROR)."\n";
$cols=Schema::getColumnListing('am260_grn_lines');
echo "AM292_GRN_LINE_COLUMNS ".json_encode($cols,JSON_THROW_ON_ERROR)."\n";
$query=DB::table('am260_grn_lines');
if(in_array('grn_id',$cols,true)) $query->where('grn_id',$header->id);
elseif(in_array('am260_grn_id',$cols,true))$query->where('am260_grn_id',$header->id);
else{echo "AM292_GRN_LINES_NOT_LINKABLE_WITH_HEADER\n";exit(4);}
$allowed=['id','grn_id','am260_grn_id','part_master_id','part_id','item_name','part_code','description','qty','quantity','received_qty','accepted_qty','unit','stock_movement_id','movement_id','job_card_id','status','created_at'];
$rows=$query->orderBy('id')->get();
echo "AM292_GRN_LINES_COUNT ".$rows->count()."\n";
foreach($rows as $r){
 $data=array_intersect_key((array)$r,array_flip($allowed));
 $partId=(int)($r->part_master_id??$r->part_id??0);
 $master=$partId?DB::table('parts_master')->where('id',$partId)->first():null;
 if($master){
  $data['master_code']=$master->part_code;
  $data['master_name']=$master->part_name;
  $data['current_master_stock']=$master->stock_qty;
  $mv=DB::table('inventory_movements')->where('part_master_id',$partId)->where('reference_no',$ref)
   ->get(['id','movement_type','qty_in','qty_out','balance_after','reference_no','created_at']);
  $data['exact_grn_movements']=$mv->all();
 }
 echo "AM292_GRN_LINE ".json_encode($data,JSON_THROW_ON_ERROR)."\n";
}
$keys=['AC Filter','Engine Oil Filter','Fender Clip','M Clip'];
foreach($keys as $name){
 $parts=DB::table('parts_master')->where('part_name',$name)->get(['id','part_code','part_name','stock_qty']);
 foreach($parts as $p){
  $grn=DB::table('inventory_movements')->where('reference_no',$ref)->where('part_master_id',$p->id)
   ->selectRaw('COALESCE(SUM(qty_in),0) AS qty')->first()->qty;
  $last=DB::table('inventory_movements')->where('part_master_id',$p->id)->orderByDesc('created_at')->orderByDesc('id')->first(['id','movement_type','balance_after','created_at']);
  echo "AM292_REQUIRED_PART ".json_encode(['id'=>$p->id,'code'=>$p->part_code,'name'=>$p->part_name,'master_stock'=>$p->stock_qty,'grn_qty'=>$grn,'last_movement'=>$last],JSON_THROW_ON_ERROR)."\n";
 }
}
if(Schema::hasTable('am262_grn_opening_exceptions')){
 $c=Schema::getColumnListing('am262_grn_opening_exceptions');
 $q=DB::table('am262_grn_opening_exceptions');
 if(in_array('grn_id',$c,true))$q->where('grn_id',$header->id);
 elseif(in_array('grn_no',$c,true))$q->where('grn_no',$ref);
 else $q->where('created_at','like','2026-12-16 21:02:25%');
 $e=$q->get();
 echo "AM292_RECONCILIATION_EXCEPTIONS ".json_encode($e->map(fn($x)=>array_intersect_key((array)$x,array_flip(['id','part_master_id','received_qty','status','created_at','reason'])))->all(),JSON_THROW_ON_ERROR)."\n";
}
echo "AM292_EXACT_GRN_PARTS_READONLY_PASS\n";
