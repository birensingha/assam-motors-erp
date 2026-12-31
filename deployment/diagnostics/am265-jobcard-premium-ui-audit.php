<?php
declare(strict_types=1);
$root=isset($argv[1])?realpath($argv[1]):false;
if(!$root || basename($root)!=='assam-erp-staging' || !is_file($root.'/artisan')){
 fwrite(STDERR,"STOP_NOT_STAGING_ROOT\n"); exit(2);
}
$files=[
 'resources/views/job-cards/show.blade.php',
 'resources/views/job-cards/lifecycle-panel.blade.php',
 'resources/views/layouts/erp.blade.php',
];
$out=[];
foreach($files as $relative){
 $path=$root.'/'.$relative;
 if(!is_file($path)){ $out[$relative]=['exists'=>false]; continue; }
 $source=file_get_contents($path);
 $lines=explode("\n",$source);
 $out[$relative]=[
  'exists'=>true,'bytes'=>strlen($source),'line_count'=>count($lines),'sha256'=>hash('sha256',$source),
  'section_markers'=>array_values(array_filter($lines,fn($line)=>preg_match('/^\\s*@(?:extends|section|endsection|push|endpush|include|yield)/',$line))),
  'headings'=>array_values(array_filter($lines,fn($line)=>preg_match("~<h[1-4]\\\\b|class=.{0,2}(?:section-title|page-title|topline|toolbar|summary)~i",$line))),
  'class_lines'=>array_values(array_filter($lines,fn($line)=>str_contains($line,'class='))),
  'route_lines'=>array_values(array_filter($lines,fn($line)=>str_contains($line,'route('))),
  'form_lines'=>array_values(array_filter($lines,fn($line)=>str_contains($line,'<form') || str_contains($line,'@csrf') || str_contains($line,'<button'))),
  'first_500_lines'=>array_slice($lines,0,500),
 ];
}
echo "AM265_JOBCARD_PREMIUM_UI_AUDIT\n".json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_PARTIAL_OUTPUT_ON_ERROR)."\n";
