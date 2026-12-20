<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit('CLI access only.');}
require_once __DIR__.'/../config/migration-functions.php';
$host=getenv('MEDX_DB_HOST')?:'localhost';$dbName=getenv('MEDX_DB_NAME')?:'medx_rcm';
$user=getenv('MEDX_MIGRATION_DB_USER');$pass=getenv('MEDX_MIGRATION_DB_PASSWORD');
if(!preg_match('/^[A-Za-z0-9_]+$/D',$dbName)||$user===false||$user===''||$pass===false||$pass===''){
    fwrite(STDERR,"Configure MEDX_DB_NAME and separate MEDX_MIGRATION_DB_USER/PASSWORD environment variables.\n");exit(1);
}
try{
    $db=new PDO("mysql:host=$host;dbname=$dbName;charset=utf8mb4",$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    if(in_array('--apply',$argv,true)){
        foreach(mxApply($db) as $message)echo $message.PHP_EOL;
        echo "Upgrade checks complete.\n";
    }else{
        $status=mxStatus($db);if($status['base_missing']||$status['base_incompatible']){echo "Baseline incompatible. Restore or repair first.\n";exit(1);}
        foreach($status['stages'] as $s)echo $s['label'].': '.($s['complete']?'ready':'pending').PHP_EOL;
        echo "Read-only status. Back up the database before using --apply.\n";
    }
}catch(Throwable $ex){fwrite(STDERR,"Upgrade stopped. ".($ex instanceof PDOException?'Database error; verify permissions and logs.':$ex->getMessage()).PHP_EOL);exit(1);}
