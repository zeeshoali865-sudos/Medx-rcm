<?php
declare(strict_types=1);
require_once __DIR__.'/portal2-shared.php';
function p3Installed(): bool {
    return (bool)p2Query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='medx_portal_access_requests'")->fetchColumn();
}
function p3LoginName(string $name): string {
    $name=strtolower(trim($name));
    if(!preg_match('/^[a-z0-9][a-z0-9._-]{3,47}$/D',$name))throw new DomainException('Username must have 4–48 letters, numbers, dots, underscores or hyphens.');
    return $name;
}
function p3AdultDob(string $date): string {
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('UTC'));
    $today=new DateTimeImmutable('today',new DateTimeZone('UTC'));
    if(!$d||$d->format('Y-m-d')!==$date||$d<$today->modify('-130 years')||$d>$today)throw new DomainException('Enter a valid date of birth.');
    if($d->diff($today)->y<18)throw new DomainException('This self-registration demo is for adults. Contact the practice for guardian-assisted registration.');
    return $date;
}
function p3PracticePublic(): array {
    // Only active clinic names are exposed to the local registration form.
    return p2Query("SELECT p.id,p.organization_id,p.practice_name FROM practices p JOIN organizations o ON o.id=p.organization_id AND o.status='active' WHERE p.status='active' ORDER BY p.practice_name,p.id LIMIT 200")->fetchAll();
}
function p3PracticeById(int $id): array {
    $p=p2Query("SELECT p.id,p.organization_id,p.practice_name,p.country FROM practices p JOIN organizations o ON o.id=p.organization_id AND o.status='active' WHERE p.id=? AND p.status='active'",[$id])->fetch();
    if(!$p)throw new DomainException('Select an available practice.');return $p;
}
function p3ReceiptHash(string $receipt): string {return hash('sha256',strtoupper(trim($receipt)));}
function p3NewReceipt(): string {return 'MEDX-'.strtoupper(bin2hex(random_bytes(20)));}
