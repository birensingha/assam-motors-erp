<?php
/** AM285 inspect report method and view render contract, read-only. */
declare(strict_types=1);
if(!is_file(getcwd().'/artisan'))exit(2);
require getcwd().'/vendor/autoload.php';
$app=require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$base=getcwd();
$controller=$base.'/app/Http/Controllers/Web/AdminJobCardPageController.php';
if(is_file($controller)){
 $l=file($controller);foreach($l as $i=>$v) {
  if(preg_match('/function inspectionReport\s*\(/',$v)) {
   echo "METHOD_FILE app/Http/Controllers/Web/AdminJobCardPageController.php\n";
   for($k=$i;$k<min(count($l),$i+135);$k++){
    if(preg_match('/password|secret|smtp|private.key/i',$l[$k]))continue;
    echo 'C'.($k+1).' '.substr(trim($l[$k]),0,300)."\n";
    if($k>$i+8 && preg_match('/^\s*}\s*$/',$l[$k]))break;
   }
  }
 }
}
foreach(glob($base.'/resources/views/**/*.blade.php')?:[] as $p) {
 $t=file_get_contents($p);
 if(str_contains($t,'Edit Inspection Report') && str_contains($t,'Back to Diagnosis')){
   echo 'REPORT_VIEW '.substr($p,strlen($base)+1)."\n";
   $ls=explode("\n",$t);
   foreach($ls as $i=>$line){if(preg_match('/Edit Inspection Report|Back to Diagnosis|@extends|@section|inspectionReport|report|class=|@foreach|<style|<\\/style>/i',$line)) {
    if($i<250)echo 'V'.($i+1).' '.substr(trim($line),0,340)."\n";
   }}
 }
}
$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base.'/resources/views'));
foreach($it as $f)if($f->isFile() && str_ends_with($f->getFilename(),'.blade.php')){
 $path=$f->getPathname();
 if(!str_contains($path,'inspection'))continue;
 $t=file_get_contents($path);
 if(str_contains($t,'Edit Inspection Report')||str_contains($t,'Back to Diagnosis')){
  echo 'MATCH_INSPECTION_VIEW '.substr($path,strlen($base)+1)."\n";
  $l=explode("\n",$t);
  foreach($l as $i=>$line){
   if($i<220) echo 'V'.($i+1).' '.substr(trim($line),0,250)."\n";
  }
 }
}

$reportView=$base.'/resources/views/job-cards/inspection-report.blade.php';
if(is_file($reportView)){
 echo "EXACT_REPORT_VIEW resources/views/job-cards/inspection-report.blade.php\n";
 $ls=file($reportView);
 foreach($ls as $i=>$v){
  if($i>=210)break;
  if(preg_match('/password|secret|smtp|private.key/i',$v))continue;
  echo 'E'.($i+1).' '.substr(trim($v),0,310)."\n";
 }
}
if(is_file($controller)){
 $ls=file($controller);
 for($i=1048;$i<min(1127,count($ls));$i++){
  if(preg_match('/password|secret|smtp|private.key/i',$ls[$i]))continue;
  echo 'R'.($i+1).' '.substr(trim($ls[$i]),0,280)."\n";
 }
}

echo "AM285_DETAIL_READ_ONLY_COMPLETE\n";
