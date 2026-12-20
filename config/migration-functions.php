<?php
declare(strict_types=1);
// Fixed application migrations only; no HTTP inputs can supply a SQL statement or filename.
function mxManifest(): array {
    $data=file_get_contents(__DIR__.'/../database/migration-manifest.json');
    if($data===false)throw new RuntimeException('Upgrade manifest unavailable.');
    return json_decode($data,true,512,JSON_THROW_ON_ERROR);
}
function mxMetadata(PDO $db): array {
    $columns=[];
    foreach($db->query('SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()')->fetchAll(PDO::FETCH_ASSOC) as $row)
        $columns[strtolower($row['TABLE_NAME'])][strtolower($row['COLUMN_NAME'])]=true;
    return $columns;
}
function mxCompare(array $metadata,array $contract): array {
    $missing=[];$incompatible=[];
    foreach($contract as $table=>$fields){
        if(!isset($metadata[$table])){$missing[]=$table;continue;}
        foreach($fields as $field)if(!isset($metadata[$table][$field]))$incompatible[]=$table.'.'.$field;
    }
    return [$missing,$incompatible];
}
function mxStageState(PDO $db,array $metadata,array $stage): array {
    [$missing,$incompatible]=mxCompare($metadata,$stage['tables']);
    $actualRoles=$db->query("SELECT role_slug FROM roles")->fetchAll(PDO::FETCH_COLUMN);
    $actualPermissions=$db->query("SELECT permission_slug FROM permissions")->fetchAll(PDO::FETCH_COLUMN);
    $needRoles=array_values(array_diff($stage['roles'],$actualRoles));$needPermissions=array_values(array_diff($stage['permissions'],$actualPermissions));
    $grants=[];
    foreach($db->query("SELECT r.role_slug,p.permission_slug FROM role_permissions rp JOIN roles r ON r.id=rp.role_id JOIN permissions p ON p.id=rp.permission_id")->fetchAll(PDO::FETCH_ASSOC) as $row)$grants[$row['role_slug']][$row['permission_slug']]=true;
    $needGrants=[];
    foreach($stage['required_grants']??[] as $role=>$permissions)foreach($permissions as $perm)if(!isset($grants[$role][$perm]))$needGrants[]=$role.': '.$perm;
    return ['missing'=>$missing,'incompatible'=>$incompatible,'missing_roles'=>$needRoles,'missing_permissions'=>$needPermissions,'missing_grants'=>$needGrants,
        'complete'=>!$missing&&!$incompatible&&!$needRoles&&!$needPermissions&&!$needGrants];
}
function mxStatus(PDO $db): array {
    $manifest=mxManifest();$metadata=mxMetadata($db);
    [$missing,$incompatible]=mxCompare($metadata,$manifest['base']);
    $stages=[];
    if(!$missing&&!$incompatible){
        $applied=isset($metadata['medx_schema_migrations'])?$db->query('SELECT migration_id FROM medx_schema_migrations')->fetchAll(PDO::FETCH_COLUMN):[];
        foreach($manifest['stages'] as $stage)$stages[]=$stage+mxStageState($db,$metadata,$stage)+['recorded'=>in_array($stage['id'],$applied,true)];
    }
    return ['base_missing'=>$missing,'base_incompatible'=>$incompatible,'stages'=>$stages];
}
function mxApply(PDO $db): array {
    $lock='medx_upgrade_'.sha1((string)$db->query('SELECT DATABASE()')->fetchColumn());
    $stmt=$db->prepare('SELECT GET_LOCK(?,10)');$stmt->execute([$lock]);
    if((int)$stmt->fetchColumn()!==1)throw new RuntimeException('Another upgrade is in progress. Try again later.');
    $result=[];
    try{
        $initial=mxStatus($db);
        if($initial['base_missing']||$initial['base_incompatible'])throw new RuntimeException('The existing MEDX baseline schema is missing or incompatible. Restore a compatible backup first.');
        foreach($initial['stages'] as $stage){
            if($stage['incompatible'])throw new RuntimeException('Existing table columns do not match '.$stage['label'].'. Restore or repair the schema before upgrading.');
            if($stage['recorded']&&!$stage['complete'])throw new RuntimeException('A recorded migration is incomplete: '.$stage['label'].'. Review schema or role changes before retrying.');
        }
        $db->exec("CREATE TABLE IF NOT EXISTS medx_schema_migrations (
            migration_id VARCHAR(64) PRIMARY KEY, method VARCHAR(16) NOT NULL, applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $record=$db->prepare("INSERT IGNORE INTO medx_schema_migrations(migration_id,method) VALUES(?,?)");
        foreach(mxManifest()['stages'] as $stage){
            $state=mxStageState($db,mxMetadata($db),$stage);
            if($state['complete']){$record->execute([$stage['id'],'existing']);$result[]=$stage['label'].': already present';continue;}
            if($state['incompatible'])throw new RuntimeException('Incompatible existing schema in '.$stage['label'].'.');
            foreach($stage['statements'] as $sql){
                // All statements are fixed in the shipped manifest. Explicit defense against destructive statement families.
                if(!preg_match('/^(?:CREATE TABLE IF NOT EXISTS\s+`?medx_[a-z0-9_]+`?|INSERT IGNORE INTO\s+`?(?:permissions|roles|role_permissions)`?\s*\()/i',$sql)){
                    throw new LogicException('Unexpected migration statement.');
                }
                $db->exec($sql);
            }
            $after=mxStageState($db,mxMetadata($db),$stage);
            if(!$after['complete'])throw new RuntimeException('Migration did not reach expected schema: '.$stage['label'].'.');
            $record->execute([$stage['id'],'applied']);$result[]=$stage['label'].': applied';
        }
        return $result;
    }finally{
        try{$release=$db->prepare('SELECT RELEASE_LOCK(?)');$release->execute([$lock]);}catch(Throwable $ex){error_log('MEDX upgrade lock release failed.');}
    }
}
