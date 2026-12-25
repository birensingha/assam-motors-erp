<?php
declare(strict_types=1);
$root=realpath($argv[1]??'');
if(!$root||basename($root)!=='assam-erp-staging'||!is_file($root.'/artisan'))throw new RuntimeException('Wrong staging root');
$here=__DIR__;
$map=[
 'AdminCustomerExpenseRecovery.php'=>'app/Http/Controllers/Web/AdminCustomerExpenseRecoveryController.php',
 'ExpenseRecoveryLedger.php'=>'app/Services/ExpenseRecoveryLedger.php',
 'expense-recovery.blade.php'=>'resources/views/customer-journals/expense-recovery.blade.php',
];
$backup=sys_get_temp_dir().'/expense-recovery-'.bin2hex(random_bytes(6));
if(!mkdir($backup,0700,true))throw new RuntimeException('Backup directory failed');
function run_cmd(string $cmd,string $cwd):void{
 $old=getcwd();chdir($cwd);passthru($cmd,$code);chdir($old);
 if($code!==0)throw new RuntimeException('Command failed: '.$cmd);
}
try{
 run_cmd('php '.escapeshellarg($here.'/schema.php'),$root);
 foreach($map as $src=>$dest){
  $from=$here.'/'.$src;$to=$root.'/'.$dest;
  if(!is_file($from))throw new RuntimeException('Missing payload '.$src);
  if(!is_file($to))throw new RuntimeException('Missing active source '.$dest);
  $b=$backup.'/'.$dest;@mkdir(dirname($b),0700,true);
  if(!copy($to,$b))throw new RuntimeException('Backup failed '.$dest);
  @mkdir(dirname($to),0755,true);
  if(!copy($from,$to))throw new RuntimeException('Install failed '.$dest);
 }
 run_cmd('php artisan route:clear && php artisan view:clear',$root);
 run_cmd('php '.escapeshellarg($here.'/verify.php'),$root);
 echo "EXPENSE_RECOVERY_PHP_DEPLOY_PASS; NO_TEST_FINANCIAL_ROWS_RETAINED\n";
}catch(Throwable $e){
 foreach($map as $src=>$dest){
  $b=$backup.'/'.$dest;$to=$root.'/'.$dest;
  if(is_file($b))@copy($b,$to);
 }
 @exec('cd '.escapeshellarg($root).' && php artisan route:clear && php artisan view:clear');
 throw $e;
}
