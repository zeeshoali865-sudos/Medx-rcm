<?php
declare(strict_types=1);
require_once __DIR__.'/../config/portal2-patient.php';
p2RequireInstalled();$a=portalAccount();
if(!$a||$a['must_change']){http_response_code(403);exit('Sign in to view released documents.');}
$id=p2Id($_GET['release_id']??0);
$release=p2Query("SELECT * FROM medx_portal_record_releases WHERE organization_id=? AND practice_id=? AND patient_id=? AND id=? AND record_type='document' AND status='released'",[...p2Scope($a),$id])->fetch();
$current=$release?p2ReleaseCurrent(p2Scope($a),$release):null;
if(!$current){http_response_code(404);exit('Document not available.');}
$r=$current['row'];$types=['pdf'=>'application/pdf','jpg'=>'image/jpeg','png'=>'image/png'];
$ext=$r['file_extension'];if(!isset($types[$ext])||$types[$ext]!==$r['mime_type']||!preg_match('/^[a-f0-9]{64}\.(pdf|jpg|png)$/D',$r['stored_filename'])){http_response_code(404);exit('Document not available.');}
$dir=getenv('MEDX_DOCUMENT_PATH')?:(PHP_OS_FAMILY==='Windows'?'C:/xampp/medx-private/patient-documents':dirname(__DIR__,2).'/medx-private/patient-documents');
$root=realpath($dir);$web=realpath($_SERVER['DOCUMENT_ROOT']??'')?:realpath(dirname(__DIR__));
$norm=static fn($s)=>PHP_OS_FAMILY==='Windows'?strtolower(str_replace('\\','/',$s)):str_replace('\\','/',$s);
$path=$root?realpath($root.'/'.$r['stored_filename']):false;
if(!$root||!$web||!$path||$norm($root)===$norm($web)||str_starts_with($norm($root),rtrim($norm($web),'/').'/')||$norm(dirname($path))!==$norm($root)||!is_file($path)||!is_readable($path)||filesize($path)>10485760||(int)$r['file_size']!==filesize($path)||!hash_equals($r['file_hash'],(string)hash_file('sha256',$path))){http_response_code(404);exit('Document unavailable or integrity check failed.');}
portalAudit((int)$a['organization_id'],'portal_document_download',$id);session_write_close();
header('Content-Type: '.$types[$ext]);header('Content-Disposition: attachment; filename="MEDX-record-'.$id.'.'.$ext.'"');header('Content-Length: '.filesize($path));header("Content-Security-Policy: default-src 'none'; sandbox");readfile($path);exit;
