<?php

declare(strict_types=1);
require_once __DIR__.'/environment.php';

$host = getenv('MEDX_DB_HOST') ?: 'localhost';
$dbname = getenv('MEDX_DB_NAME') ?: 'medx_rcm';
$username = getenv('MEDX_DB_USER') ?: 'root';
$password = getenv('MEDX_DB_PASSWORD');
$password = $password === false ? '' : $password;
// Permit the legacy empty-password XAMPP account only on the local Windows developer machine.
// Remote HTTP installations may not use development credentials. Never trust forwarded IP headers.
$medxLocalDev = PHP_OS_FAMILY === 'Windows' && medxLocalRequest();
if (PHP_SAPI !== 'cli' && !$medxLocalDev && (strtolower($username) === 'root' || $password === '')) {
    http_response_code(500); exit('Configure a dedicated database account before remote access.');
}
if(!preg_match('/^[A-Za-z0-9_]+$/D',$dbname)){http_response_code(500);exit('Invalid database name configuration.');}
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$dbname;charset=$charset";

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false
];

try {

    $pdo = new PDO(
        $dsn,
        $username,
        $password,
        $options
    );

    $pdo->exec("SET time_zone = '+00:00'");

} catch (PDOException $e) {

    error_log('MEDX database connection error: '.$e->getCode());

    http_response_code(500);

    exit('Database connection failed.');

}