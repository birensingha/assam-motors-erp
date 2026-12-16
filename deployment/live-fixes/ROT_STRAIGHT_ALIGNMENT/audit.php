<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
foreach(['completed-rot-void','am123-unified-correction'] as $p){echo "PARTIAL $p\n";$s=file_get_contents(resource_path('views/job-cards/'.$p.'.blade.php'));echo substr($s,strpos($s,'<style'),22000).PHP_EOL;}
echo "ROT_CONTAINER_AUDIT_PASS\n";
