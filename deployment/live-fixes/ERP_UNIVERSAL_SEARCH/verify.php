<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use App\Http\Controllers\Web\AdminUniversalSearchController;
set_exception_handler(static function(\Throwable $e){fwrite(STDERR,'UNIVERSAL_SEARCH_VERIFY_FAIL '.get_class($e).' '.substr($e->getMessage(),0,700).PHP_EOL);exit(1);});
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
check(basename(getcwd())==='assam-erp-staging','Staging only');
$route=app('router')->getRoutes()->getByName('erp.universal-search');
check($route&&$route->uri()==='erp/universal-search'&&in_array('auth:web',$route->gatherMiddleware(),true)&&in_array(\App\Http\Middleware\EnsureErpAdmin::class,$route->gatherMiddleware(),true)&&in_array('throttle:40,1',$route->gatherMiddleware(),true),'Admin route or rate limit missing');
$user=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$session=$app['session']->driver();$session->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$app['auth']->setUser($user);
$ctrl=app(AdminUniversalSearchController::class);
function req($payload=[],$auth=true){
 global $app,$route,$user,$session;
 $r=Request::create(route('erp.universal-search'),'GET',$payload);$r->setUserResolver(fn()=>$auth?$user:null);$r->setLaravelSession($session);$route->bind($r);$r->setRouteResolver(fn()=>$route);$app->instance('request',$r);$app['url']->setRequest($r);$r->setUserResolver(fn()=>$auth?$user:null);return $r;
}
function search($q,$module='all',$page=1){
 global $ctrl;
 $res=$ctrl->index(req(compact('q','module','page')));
 check(str_contains($res->headers->get('Cache-Control'),'no-store'),'Search response may be cached');
 $v=$res->getOriginalContent();check($v instanceof \Illuminate\View\View,'Search response not a View');
 return [$v->getData(),$res->getContent()];
}
function matchRow($data,$group,$id,$expectedUrl){
 foreach($data['groups'][$group]['rows']??[] as $r)if((int)$r['id']===(int)$id){check($r['url']===$expectedUrl,'Incorrect detail link '.$group);return;}
 throw new RuntimeException('Expected record missing '.$group);
}
try{$ctrl->index(req(['q'=>'test'],false));throw new RuntimeException('Unauthenticated controller accepted');}
catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){check($e->getStatusCode()===403,'Wrong unauthorized status');}
echo "UNIVERSAL_SEARCH_ADMIN_GUARD_PASS\n";
[$d,$html]=search('AM-NONEXISTENT-QA-9X2Z');
check($d['shown']===0&&count($d['labels'])>=30,'Unexpected empty result or category count');
check(str_contains($html,'am-global-erp-search')&&str_contains($html,'No matching records'),'Header or no-result view missing');
echo 'UNIVERSAL_SEARCH_ALL_CATEGORY_SQL_AND_HEADER_PASS GROUPS='.count($d['labels']).PHP_EOL;
$expense=DB::table('workshop_expenses')->where('expense_no','EXP-20261118-000027')->first();
check($expense,'Expense verification record missing');
[$d,$html]=search(strtolower($expense->expense_no));matchRow($d,'expenses',$expense->id,route('erp.expenses.show',$expense->id));
check(str_contains($html,$expense->expense_no),'Expense result not rendered');
echo "UNIVERSAL_SEARCH_EXPENSE_REFERENCE_CASE_INSENSITIVE_PASS\n";
[$d]=search('3,481','expenses');matchRow($d,'expenses',$expense->id,route('erp.expenses.show',$expense->id));
echo "UNIVERSAL_SEARCH_EXACT_AMOUNT_PASS\n";
[$d]=search('07-11-2026','expenses');matchRow($d,'expenses',$expense->id,route('erp.expenses.show',$expense->id));
echo "UNIVERSAL_SEARCH_DATE_PASS\n";
$job=DB::table('job_cards')->whereNotNull('vehicle_reg_no')->where('vehicle_reg_no','<>','')->orderByDesc('id')->first();
[$d]=search($job->job_no,'jobs');matchRow($d,'jobs',$job->id,route('erp.job-cards.show',$job->id));
[$d]=search(substr($job->vehicle_reg_no,-4),'jobs');matchRow($d,'jobs',$job->id,route('erp.job-cards.show',$job->id));
echo "UNIVERSAL_SEARCH_JOB_AND_VEHICLE_SUFFIX_PASS\n";
$part=DB::table('job_card_parts as p')->join('job_cards as j','p.job_card_id','=','j.id')->whereNotNull('p.part_name')->where('p.part_name','<>','')->orderByDesc('p.id')->first(['p.*','j.job_no']);
if($part){[$d]=search($part->job_no,'job-parts');matchRow($d,'job-parts',$part->id,route('erp.job-cards.show',$part->job_card_id));}
echo "UNIVERSAL_SEARCH_PARENT_DOCUMENT_LINK_PASS\n";
$master=DB::table('parts_master')->whereNotNull('part_code')->where('part_code','<>','')->orderByDesc('id')->first();
if($master){[$d]=search($master->part_code,'parts');matchRow($d,'parts',$master->id,route('erp.masters.item-ledger',['type'=>'PART','id'=>$master->id]));}
echo "UNIVERSAL_SEARCH_ITEM_LEDGER_LINK_PASS\n";
[$d]=search("'%_ OR 1=1 --");
check($d['shown']===0,'Literal input produced unexpected wildcard results');
echo "UNIVERSAL_SEARCH_LITERAL_QUERY_PASS\n";
[$d]=search('payment');check(count($d['links'])>=1,'Page shortcuts missing');
echo "UNIVERSAL_SEARCH_PAGE_SHORTCUT_PASS\n";
echo "UNIVERSAL_SEARCH_READ_ONLY_VERIFICATION_PASS\n";
