<?php
namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ErpAuthUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Explicit, read-only ERP business record search. No arbitrary table or column input. */
final class AdminUniversalSearchController extends Controller
{
    private function spec(string $label,string $table,string $title,string $sub,string $fields,string $route,string $link='r.id',string $param='',array $joins=[],string $date='',string $amount='',string $status='',string $anchor='',array $fixed=[]):array
    {
        return compact('label','table','title','sub','fields','route','link','param','joins','date','amount','status','anchor','fixed');
    }
    private function specs():array
    {
        $j=[['job_cards as j','r.job_card_id','j.id']];
        $e=[['job_estimates as e','r.estimate_id','e.id'],['job_cards as j','e.job_card_id','j.id']];
        $i=[['invoices as i','r.invoice_id','i.id']];
        $customer=[['am_customer_master as c','r.customer_id','c.id']];
        return [
            'jobs'=>$this->spec('Job Cards','job_cards','r.job_no','r.customer_name,r.vehicle_reg_no,r.vehicle_make,r.vehicle_model,r.technician,r.service_type','r.job_no,r.customer_name,r.customer_phone,r.vehicle_reg_no,r.vehicle_make,r.vehicle_model,r.vehicle_variant,r.vehicle_chassis_no,r.vehicle_engine_no,r.technician,r.service_type,r.customer_complaint,r.final_diagnosis,r.technician_decision_note,r.odometer_km,r.status','erp.job-cards.show','r.id','job',[],'r.job_date','r.grand_total','r.status'),
            'job-parts'=>$this->spec('Job Card Parts','job_card_parts','r.part_name','j.job_no,j.vehicle_reg_no,r.part_code,r.part_number,r.part_note','r.part_name,r.part_code,r.part_number,r.hsn_code,r.part_note,j.job_no,j.vehicle_reg_no,j.customer_name','erp.job-cards.show','j.id','job',$j,'j.job_date','r.total','r.issue_status'),
            'job-labour'=>$this->spec('Job Card Labour / OSL','job_card_labour','r.description','j.job_no,j.vehicle_reg_no,r.rot_code,r.mechanic_name','r.description,r.rot_code,r.mechanic_name,r.complaint,r.rot_note,r.delay_reason,j.job_no,j.vehicle_reg_no,j.customer_name','erp.job-cards.show','j.id','job',$j,'j.job_date','r.total','r.execution_status'),
            'inspections'=>$this->spec('Vehicle Inspection Findings','job_card_inspection','r.item_name','j.job_no,j.vehicle_reg_no,r.remarks','r.item_name,r.status,r.remarks,j.job_no,j.vehicle_reg_no,j.customer_name','erp.job-cards.inspection-report','j.id','job',$j,'r.created_at','','r.status'),
            'qc'=>$this->spec('Quality Check','workshop_qc_checks','j.job_no','j.vehicle_reg_no,j.customer_name,r.notes','j.job_no,j.vehicle_reg_no,j.customer_name,r.result,r.notes','erp.job-cards.admin-qc-review','j.id','job',$j,'r.checked_at','','r.result'),
            'estimates'=>$this->spec('Estimates','job_estimates','r.estimate_no','j.job_no,j.vehicle_reg_no,j.customer_name,r.estimate_kind','r.estimate_no,j.job_no,j.vehicle_reg_no,j.customer_name,r.status,r.diagnosis_snapshot,r.note,r.customer_note','erp.estimates.show','r.id','estimate',$j,'r.estimate_date','r.grand_total','r.status'),
            'estimate-items'=>$this->spec('Estimate Items','job_estimate_items','r.description','e.estimate_no,j.vehicle_reg_no,r.item_code,r.item_type','r.description,r.item_code,r.hsn_sac,r.line_note,e.estimate_no,j.job_no,j.vehicle_reg_no,j.customer_name','erp.estimates.show','e.id','estimate',$e,'e.estimate_date','r.line_total','e.status'),
            'invoices'=>$this->spec('Sales Invoices','invoices','r.invoice_no','r.customer_name,r.vehicle_reg_no','r.invoice_no,r.customer_name,r.customer_phone,r.vehicle_reg_no,r.status','erp.invoices.show','r.id','invoice',[],'r.invoice_date','r.grand_total','r.status'),
            'direct-parts'=>$this->spec('Counter Parts Sales Items','direct_invoice_lines','r.part_name','i.invoice_no,i.vehicle_reg_no,r.part_code','r.part_name,r.part_code,r.hsn_code,r.note,i.invoice_no,i.vehicle_reg_no,i.customer_name','erp.invoices.show','i.id','invoice',$i,'i.invoice_date','r.total_amount','i.status'),
            'direct-osl'=>$this->spec('Direct OSL Sales Items','direct_osl_invoice_lines','r.osl_name','i.invoice_no,i.vehicle_reg_no,r.osl_code','r.osl_name,r.osl_code,r.sac_code,i.invoice_no,i.vehicle_reg_no,i.customer_name','erp.invoices.show','i.id','invoice',$i,'i.invoice_date','r.total_amount','i.status'),
            'credits'=>$this->spec('Sales Credit Notes','invoice_credit_notes','r.credit_note_no','i.invoice_no,i.customer_name,i.vehicle_reg_no,r.reason','r.credit_note_no,r.reason,i.invoice_no,i.customer_name,i.vehicle_reg_no,r.status','erp.invoice-credit-note.print','r.id','credit',$i,'r.credit_date','r.credit_amount','r.status'),
            'purchases'=>$this->spec('Parts / OSL Purchases','workshop_purchases','r.purchase_no','r.purchase_batch_no,r.supplier_name,r.description,r.supplier_invoice,r.direct_vehicle_reg_no','r.purchase_no,r.purchase_batch_no,r.purchase_type,r.supplier_name,r.supplier_invoice,r.description,r.hsn_code,r.notes,r.direct_vehicle_reg_no,j.vehicle_reg_no,j.job_no','erp.purchases.show','r.id','purchase',[['job_cards as j','r.job_card_id','j.id','left']],'r.purchase_date','r.total_amount','r.record_status'),
            'purchase-returns'=>$this->spec('Purchase Returns','am_purchase_returns','r.return_no','r.vendor_name,r.source_batch_no,r.supplier_credit_note,r.reason','r.return_no,r.vendor_name,r.source_batch_no,r.supplier_credit_note,r.reason,r.purchase_type','erp.purchase-returns.show','r.id','return',[],'r.return_date','r.grand_total','r.record_status'),
            'return-items'=>$this->spec('Purchase Return Items','am_purchase_return_lines','r.item_description','p.return_no,p.vendor_name,p.source_batch_no','r.item_description,r.hsn_code,p.return_no,p.vendor_name,p.source_batch_no','erp.purchase-returns.show','p.id','return',[['am_purchase_returns as p','r.return_id','p.id']],'p.return_date','r.total_amount','p.record_status'),
            'grn'=>$this->spec('Goods Receipt / GRN','am260_grns','r.grn_no','v.vendor_name,r.challan_no,r.notes,j.job_no','r.grn_no,v.vendor_name,r.challan_no,r.notes,j.job_no,j.vehicle_reg_no','erp.procurement.grn.show','r.id','grn',[['workshop_vendors as v','r.vendor_id','v.id'],['job_cards as j','r.job_card_id','j.id','left']],'r.receipt_date','','r.status'),
            'grn-items'=>$this->spec('GRN Parts','am260_grn_lines','p.part_name','g.grn_no,v.vendor_name,p.part_code','p.part_name,p.part_code,g.grn_no,g.challan_no,v.vendor_name','erp.procurement.grn.show','g.id','grn',[['am260_grns as g','r.grn_id','g.id'],['parts_master as p','r.part_master_id','p.id'],['workshop_vendors as v','g.vendor_id','v.id']],'g.receipt_date','','g.status'),
            'expenses'=>$this->spec('Expense Vouchers','workshop_expenses','r.expense_no','r.payee_name,r.expense_category,r.description,r.supplier_invoice','r.expense_no,r.payee_name,r.expense_category,r.description,r.supplier_invoice,r.expense_reference,r.notes,r.payment_status,j.vehicle_reg_no,j.job_no','erp.expenses.show','r.id','expense',[['job_cards as j','r.job_card_id','j.id','left']],'r.expense_date','r.total_amount','r.payment_status'),
            'payments'=>$this->spec('Payment Vouchers','workshop_payment_vouchers','r.voucher_no','r.payee_name,r.source_reference,r.payment_mode,r.notes','r.voucher_no,r.payee_name,r.source_reference,r.source_type,r.payment_mode,r.reference_no,r.notes,r.account_name,j.job_no,j.vehicle_reg_no','erp.payments.show','r.id','payment',[['job_cards as j','r.job_card_id','j.id','left']],'r.payment_date','r.amount','r.record_status'),
            'payment-allocations'=>$this->spec('Payment Bill Allocations','workshop_payment_allocations','p.voucher_no','r.purchase_ref,p.payee_name,p.payment_mode','p.voucher_no,r.purchase_ref,p.payee_name,p.reference_no,p.notes','erp.payments.show','p.id','payment',[['workshop_payment_vouchers as p','r.payment_voucher_id','p.id']],'p.payment_date','r.amount','p.record_status'),
            'receipts'=>$this->spec('Money Receipts','customer_payments','r.receipt_no','c.name,r.reference_no,r.payment_mode,r.notes','r.receipt_no,c.name,c.phone,r.reference_no,r.online_reference,r.notes,r.payment_mode,j.job_no,j.vehicle_reg_no','erp.money-receipts.show','r.id','receipt',[['am_customer_master as c','r.customer_id','c.id','left'],['job_cards as j','r.job_card_id','j.id','left']],'r.receipt_date','r.amount','r.payment_status'),
            'customers'=>$this->spec('Customer Master','am_customer_master','r.name','r.customer_code,r.phone,r.gstin','r.name,r.customer_code,r.phone,r.email,r.gstin,r.address','erp.customers.show','r.id','customer'),
            'vehicles'=>$this->spec('Customer Vehicles','am_vehicle_master','r.registration_no','r.make_name,r.model_name,r.variant_name,c.name','r.registration_no,r.registration_key,r.make_name,r.model_name,r.variant_name,r.chassis_no,r.engine_no,r.nickname,c.name,c.phone','erp.customers.show','c.id','customer',$customer),
            'customer-ledger'=>$this->spec('Customer Ledger Entries','customer_ledger','r.reference_no','c.name,r.entry_type,r.narration','r.reference_no,r.reference_type,r.entry_type,r.narration,r.note,c.name,c.customer_code','erp.customers.show','c.id','customer',$customer,'r.entry_date','r.amount'),
            'vendors'=>$this->spec('Vendor Master / Ledger','workshop_vendors','r.vendor_name','r.vendor_code,r.mobile,r.gstin','r.vendor_name,r.vendor_code,r.mobile,r.gstin,r.contact_person,r.address,r.email','erp.vendors.ledger','r.id','vendor'),
            'parts'=>$this->spec('Parts Master / Item Ledger','parts_master','r.part_name','r.part_code,r.vehicle_make,r.vehicle_model,r.category','r.part_name,r.part_code,r.category,r.sub_category,r.vehicle_make,r.vehicle_model,r.hsn_code','erp.masters.item-ledger','r.id','id',[],'','r.selling_price','','',['type'=>'PART']),
            'labour'=>$this->spec('ROT / Labour Master / Item Ledger','labour_master','r.rot_description','r.rot_code,r.sac_code,r.category','r.rot_description,r.rot_code,r.category,r.sac_code,r.work_procedure','erp.masters.item-ledger','r.id','id',[],'','r.labour_rate','','',['type'=>'LABOUR']),
            'osl'=>$this->spec('OSL Master / Item Ledger','workshop_osl_master','r.osl_name','r.osl_code,r.sac_code,r.category','r.osl_name,r.osl_code,r.category,r.sac_code','erp.masters.item-ledger','r.id','id',[],'','r.default_cost','','',['type'=>'OSL']),
            'rot'=>$this->spec('ROT Work History','rot_sessions','r.rot_desc','r.job_card_no,r.rot_code,r.staff_name,r.staff_code','r.rot_desc,r.job_card_no,r.rot_code,r.staff_name,r.staff_code,r.rot_note,r.status','erp.rot.history','r.id','session',[],'r.start_time','r.amount','r.status'),
            'complaints'=>$this->spec('ROT Work Complaints','am_rot_work_complaints','j.job_no','j.vehicle_reg_no,r.description,r.outcome','j.job_no,j.vehicle_reg_no,r.description,r.outcome,r.investigation_notes,r.status','erp.rot-work-complaints.show','r.id','complaint',$j,'r.reported_at','','r.status'),
            'staff'=>$this->spec('Staff Master / Finance Ledger','staff','r.name','r.staff_code,r.department,r.role','r.name,r.staff_code,r.department,r.role,r.phone,r.email','erp.staff-finance.index','r.id','staff_id',[],'','','r.status'),
            'staff-finance'=>$this->spec('Staff Finance Journals','workshop_staff_finance_journals','r.voucher_no','s.name,s.staff_code,r.entry_type,r.narration','r.voucher_no,s.name,s.staff_code,r.entry_type,r.narration,r.reference_no,r.salary_month','erp.staff-finance.index','s.id','staff_id',[['staff as s','r.staff_id','s.id']],'r.entry_date','r.amount'),
            'attendance'=>$this->spec('Staff Attendance','attendance','r.staff_name','r.staff_code,r.status,r.notes','r.staff_name,r.staff_code,r.status,r.notes','erp.attendance','s.id','staff_id',[['staff as s','r.staff_id','s.id']],'r.date','','r.status'),
        ];
    }
    private function search(array $spec,array $tokens,int $limit,int $offset):array
    {
        $q=DB::table($spec['table'].' as r');
        foreach($spec['joins'] as $join){
            [$t,$l,$r]=$join;
            if(($join[3]??'')==='left')$q->leftJoin($t,$l,'=',$r);else $q->join($t,$l,'=',$r);
        }
        $fields=array_values(array_unique(array_filter(array_merge(explode(',',$spec['fields']),explode(',',$spec['title']),explode(',',$spec['sub']),[$spec['date'],$spec['status']]))));
        foreach($tokens as $token){
            $q->where(function($w)use($fields,$token,$spec){
                foreach($fields as $f){
                    // All identifiers are from this static allowlist; literal user text is bound.
                    $w->orWhereRaw("LOCATE(LOWER(?),LOWER(COALESCE(CAST($f AS CHAR),''))) > 0",[$token]);
                    if(preg_match('/^[a-z0-9-]+$/i',$token)&&str_replace('-','',$token)!==''&&preg_match('/registration_no|vehicle_reg_no/',$f))
                        $w->orWhereRaw("LOCATE(LOWER(?),LOWER(REPLACE(REPLACE(COALESCE($f,''),' ',''),'-',''))) > 0",[str_replace('-','',$token)]);
                }
                if($spec['amount']!==''&&preg_match('/^[0-9]+(?:\.[0-9]{1,2})?$/D',$token))
                    $w->orWhere($spec['amount'],'=',$token);
            });
        }
        $select=['r.id as search_id',$spec['link'].' as link_id',$spec['title'].' as headline'];
        foreach(explode(',',$spec['sub']) as $i=>$f)if($f!=='')$select[]=$f.' as detail_'.$i;
        foreach(['date','amount','status'] as $f)if($spec[$f]!=='')$select[]=$spec[$f].' as record_'.$f;
        $rows=$q->select($select)->whereNotNull($spec['link'])->orderByDesc('r.id')->offset($offset)->limit($limit+1)->get();
        $more=$rows->count()>$limit;
        $rows=$rows->take($limit)->map(function($r)use($spec){
            $parts=[];
            foreach((array)$r as $k=>$v)if(str_starts_with($k,'detail_')&&trim((string)$v)!=='')$parts[]=mb_substr(trim((string)$v),0,170);
            $params=$spec['fixed']+[$spec['param']=>$r->link_id];
            if($spec['route']==='erp.attendance')$params['month']=substr((string)$r->record_date,0,7);
            return [
                'id'=>$r->search_id,'title'=>mb_substr(trim((string)$r->headline),0,180)?:$spec['label'].' #'.$r->search_id,
                'detail'=>implode(' · ',array_unique($parts)),
                'date'=>$r->record_date??null,'amount'=>$r->record_amount??null,'status'=>$r->record_status??null,
                'url'=>route($spec['route'],$params).$spec['anchor'],
            ];
        })->all();
        return ['label'=>$spec['label'],'rows'=>$rows,'more'=>$more];
    }
    private function moduleLinks(string $q):array
    {
        $links=[
            'Live Workshop'=>'erp.workshop','Job Card Register'=>'erp.job-cards.index',
            'Vehicle Inspection'=>'erp.vehicle-inspection','Manage Inspection Work'=>'erp.inspection-manager.index',
            'Estimates'=>'erp.estimates.index','Sales Register'=>'erp.sales-register.index',
            'Direct OSL Sale'=>'erp.direct-osl-sales.create','Counter Sale'=>'erp.counter-sales.create',
            'Purchase Register'=>'erp.purchases.index','Goods Receipt / GRN / Procurement'=>'erp.procurement.index',
            'New Payment Voucher'=>'erp.payments.create','Payment Register'=>'erp.payments.index',
            'Money Receipts'=>'erp.money-receipts.index','Expenses'=>'erp.expenses.index',
            'Customer Master'=>'erp.customers','Vendors'=>'erp.vendors.index','Parts Master'=>'erp.masters.parts',
            'Labour / ROT Master'=>'erp.masters.labour','OSL Master'=>'erp.osl-masters.index',
            'Vehicle Catalog'=>'erp.masters.vehicles','Item Transaction Ledger'=>'erp.masters.item-ledger',
            'Attendance'=>'erp.attendance','Staff Finance'=>'erp.staff-finance.index','ROT Performance'=>'erp.rot-performance',
            'Customer Feedback'=>'am.customer-engagement.index','Configuration / Settings'=>'erp.configuration',
            'Expense Categories'=>'erp.expense-categories.index',
        ];
        $out=[];foreach($links as $name=>$route)if(mb_stripos($name,$q)!==false)$out[]=['name'=>$name,'url'=>route($route)];
        return $out;
    }
    public function index(Request $request)
    {
        $u=$request->user();abort_unless($u instanceof ErpAuthUser&&$u->active&&$u->isAdmin(),403);
        $specs=$this->specs();
        $data=$request->validate(['q'=>['nullable','string','max:120'],'module'=>['nullable','string',\Illuminate\Validation\Rule::in(array_merge(['all'],array_keys($specs)))],'page'=>['nullable','integer','min:1','max:500']]);
        $q=trim((string)($data['q']??''));$module=$data['module']??'all';$page=$module==='all'?1:(int)($data['page']??1);
        $groups=[];$links=[];$shown=0;$more=false;
        $labels=array_map(fn($s)=>$s['label'],$specs);
        if(mb_strlen($q)>=2){
            $needle=$q;
            if(preg_match('/^(\d{2})[\/-](\d{2})[\/-](\d{4})$/D',$needle,$m)&&checkdate((int)$m[2],(int)$m[1],(int)$m[3]))$needle=$m[3].'-'.$m[2].'-'.$m[1];
            if(preg_match('/^₹?\s*[\d,]+(?:\.\d{1,2})?$/uD',$needle))$needle=str_replace(['₹',',',' '],'',$needle);
            $tokens=preg_split('/\s+/u',$needle,-1,PREG_SPLIT_NO_EMPTY);
            if(count($tokens)>8)throw \Illuminate\Validation\ValidationException::withMessages(['q'=>'Search with up to eight words.']);
            $limit=$module==='all'?8:40;
            foreach($specs as $key=>$spec){
                if($module!=='all'&&$module!==$key)continue;
                $g=$this->search($spec,$tokens,$limit,($page-1)*$limit);
                if($g['rows'])$groups[$key]=$g;
                $shown+=count($g['rows']);$more=$more||$g['more'];
            }
            if($module==='all')$links=$this->moduleLinks($q);
        }
        return response()->view('search.universal',compact('q','module','page','groups','labels','links','shown','more'))
            ->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }
}
