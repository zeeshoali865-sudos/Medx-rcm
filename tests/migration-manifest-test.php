<?php
declare(strict_types=1);
require_once __DIR__.'/../config/migration-functions.php';
function check(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL: ".$name.PHP_EOL);exit(1);}echo "PASS: ".$name.PHP_EOL;}
$m=mxManifest();check(count($m['stages'])===6,'ordered additive migrations');
foreach($m['stages'] as $stage)foreach($stage['statements'] as $sql){
    check((bool)preg_match('/^(?:CREATE TABLE IF NOT EXISTS\s+`?medx_[a-z0-9_]+`?|INSERT IGNORE INTO\s+`?(?:permissions|roles|role_permissions)`?\s*\()/i',$sql),'migration statement family');
    check(!str_contains($sql,'`medx_rcm`.'),'uses configured database');
}
[$missing,$invalid]=mxCompare(['medx_demo'=>['id'=>true]],['medx_demo'=>['id','name'],'medx_other'=>['id']]);
check($missing===['medx_other']&&$invalid===['medx_demo.name'],'detect partial and incompatible schema');
