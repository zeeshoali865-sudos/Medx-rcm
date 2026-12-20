<?php
declare(strict_types=1);
$medxBase=getenv('MEDX_BASE_URL');$medxBase=$medxBase===false?'/medx-rcm/':$medxBase;
if(!preg_match('~^/(?:[A-Za-z0-9_-]+/)*$~D',$medxBase)){http_response_code(500);exit('Invalid application base path.');}
define('BASE_URL',$medxBase);
function medxLocalRequest(): bool {
    return in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true)&&
        preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(?::[0-9]{1,5})?$/iD',(string)($_SERVER['HTTP_HOST']??''))===1;
}
function medxHttps(): bool {
    return in_array(strtolower((string)($_SERVER['HTTPS']??'')),['on','1'],true);
}
function medxPublicHostMatches(): bool {
    $configured=strtolower(trim((string)getenv('MEDX_PUBLIC_HOST')));
    // Exact DNS hostname or IPv4; no URL, path, scheme or port is accepted.
    if($configured===''||!preg_match('/^[a-z0-9](?:[a-z0-9.-]{0,251}[a-z0-9])?$/D',$configured))return false;
    $host=strtolower((string)($_SERVER['HTTP_HOST']??''));
    return hash_equals($configured,$host)||hash_equals($configured.':443',$host);
}
function medxPortalRemoteEnabled(): bool { return getenv('MEDX_PORTAL_REMOTE')==='1'; }
if(PHP_SAPI!=='cli'&&!medxLocalRequest()){
    if(!medxPublicHostMatches()||!medxHttps()){
        http_response_code(403);exit('Remote access requires the configured MEDX_PUBLIC_HOST and direct HTTPS.');
    }
    header('Strict-Transport-Security: max-age=86400');
}
