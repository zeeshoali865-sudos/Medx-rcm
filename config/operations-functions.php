<?php
declare(strict_types=1);
require_once __DIR__ . '/patient-functions.php';
require_once __DIR__.'/provider-availability.php';

function opsQuery(string $sql, array $params = []): PDOStatement {
    global $pdo;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}
function opsText($value, int $max = 1000): string {
    if (!is_string($value)) return '';
    $value = trim($value);
    if (mb_strlen($value) > $max) throw new DomainException('Text is too long.');
    return $value;
}
function opsId($value): int {
    return (int)filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
}
function opsDate($value): string {
    $value = is_string($value) ? $value : '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value)) throw new DomainException('Enter a valid date.');
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$d || $d->format('Y-m-d') !== $value || $value < '1900-01-01' || $value > '2100-12-31') {
        throw new DomainException('Enter a valid date.');
    }
    return $value;
}
function opsTimezone(string $name): DateTimeZone {
    try { return new DateTimeZone($name); }
    catch (Throwable $e) { throw new DomainException('Configure a valid practice timezone in Practices first.'); }
}
function opsNow(): string { return gmdate('Y-m-d H:i:s'); }
function opsToday(array $practice): string {
    return (new DateTimeImmutable('now', opsTimezone($practice['timezone'])))->format('Y-m-d');
}
function opsLocal(array $row, string $column = 'start_at', string $format = 'M j, Y · g:i A'): string {
    return (new DateTimeImmutable($row[$column], new DateTimeZone('UTC')))
        ->setTimezone(opsTimezone($row['practice_timezone']))->format($format);
}
function opsLabel(string $text): string { return ucwords(str_replace('_',' ',$text)); }
function opsNumber(string $prefix): string { return $prefix . '-' . strtoupper(bin2hex(random_bytes(8))); }
function opsInstalled(): bool {
    static $installed = null;
    if ($installed === null) {
        $installed = (int) opsQuery("SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema=DATABASE() AND table_name IN
            ('medx_facilities','medx_appointments','medx_visits','medx_tasks','medx_visit_intake')")->fetchColumn() === 5;
    }
    return $installed;
}
function opsNeedInstall(): void {
    if (!opsInstalled()) {
        http_response_code(503);
        if(hasPermission('settings.manage')){header('Location: '.BASE_URL.'modules/settings/upgrades.php');exit;}
        exit('Practice operations setup is incomplete. Contact your administrator.');
    }
}
function opsRequireAny(array $permissions): void {
    requireLogin();
    foreach ($permissions as $p) if (hasPermission($p)) return;
    http_response_code(403); exit('Access denied.');
}
function opsRequireCsrf(): void {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403); exit('Invalid security token.');
    }
    foreach ($_POST as $value) if (!is_string($value)) { http_response_code(400); exit('Invalid form data.'); }
}
function opsPracticeList(): array {
    $user=requireLogin();
    if(isset($user['provider_account']))return opsQuery("SELECT id,practice_name,timezone FROM practices WHERE organization_id=? AND id=? AND status='active'",[$user['organization_id'],$user['provider_account']['practice_id']])->fetchAll();
    return opsQuery("SELECT p.id,p.practice_name,p.timezone FROM practices p
        WHERE p.organization_id=? AND p.status='active'
        AND (?=1 OR EXISTS (SELECT 1 FROM practice_assignments a
        WHERE a.organization_id=p.organization_id AND a.practice_id=p.id AND a.user_id=?))
        ORDER BY p.practice_name",
        [$user['organization_id'], in_array('admin',array_column(getUserRoles(),'role_slug'),true)?1:0,$user['id']])->fetchAll();
}
function opsContext(): array {
    opsNeedInstall();
    $user=requireLogin();
    $practices=opsPracticeList();
    if (!$practices) { http_response_code(403); exit('No active practice has been assigned to this account.'); }
    $raw=$_POST['practice_id'] ?? $_GET['practice_id'] ?? null;
    $pid=$raw===null?(int)$practices[0]['id']:opsId($raw);
    foreach ($practices as $pr) if ((int)$pr['id']===$pid && canAccessPractice($pid)) return [$user,$practices,$pr];
    http_response_code(403); exit('Practice access denied.');
}
function opsParams(array $user,array $practice): array { return [(int)$user['organization_id'],(int)$practice['id']]; }
function opsPatient(array $user,array $practice,int $id,bool $active=true): array {
    [$filter,$params]=providerCareScope($user,$practice);
    $row=opsQuery("SELECT p.id,p.patient_number,p.first_name,p.last_name,p.status FROM patients p
        WHERE p.organization_id=? AND p.practice_id=? AND p.id=?".$filter,
        [...opsParams($user,$practice),$id,...$params])->fetch();
    if (!$row || ($active && $row['status']!=='active')) throw new DomainException('Select an active patient in this practice.');
    return $row;
}
function opsProvider(array $user,array $practice,int $id): array {
    $row=opsQuery("SELECT id,first_name,last_name,status FROM providers
        WHERE organization_id=? AND practice_id=? AND id=?",
        [...opsParams($user,$practice),$id])->fetch();
    if (!$row || $row['status']!=='active') throw new DomainException('Select an active provider in this practice.');
    return $row;
}
function opsFacilities(array $user,array $practice,bool $active=false): array {
    return opsQuery("SELECT * FROM medx_facilities WHERE organization_id=? AND practice_id=?"
        .($active?" AND status='active'":"")." ORDER BY facility_name",opsParams($user,$practice))->fetchAll();
}
function opsPatients(array $user,array $practice): array {
    [$filter,$params]=providerCareScope($user,$practice);
    return opsQuery("SELECT p.id,p.patient_number,p.first_name,p.last_name FROM patients p
        WHERE p.organization_id=? AND p.practice_id=? AND p.status='active'".$filter." ORDER BY p.last_name,p.first_name",
        [...opsParams($user,$practice),...$params])->fetchAll();
}
function opsProviders(array $user,array $practice): array {
    return opsQuery("SELECT id,first_name,last_name FROM providers
        WHERE organization_id=? AND practice_id=? AND status='active' ORDER BY last_name,first_name",
        opsParams($user,$practice))->fetchAll();
}
function opsAudit(array $user,string $action,string $module,int $id,?int $patientId=null,?int $practiceId=null): void {
    opsQuery("INSERT INTO activity_logs(organization_id,user_id,action,module,record_id,description,ip_address)
        VALUES(?,?,?,?,?,?,?)",[$user['organization_id'],$user['id'],$action,$module,$id,'Operational workflow updated.',$_SERVER['REMOTE_ADDR']??null]);
    if ($patientId && $practiceId) {
        opsQuery("INSERT INTO patient_activity_timeline(organization_id,practice_id,patient_id,activity_type,
            activity_title,activity_description,source_module,source_record_id,performed_by)
            VALUES(?,?,?,'system',?,?,?,?,?)",
            [$user['organization_id'],$practiceId,$patientId,opsLabel($action),'Operational status updated.',$module,$id,$user['id']]);
    }
}
function opsTransaction(callable $fn): string {
    global $pdo;
    try { $pdo->beginTransaction(); $fn(); $pdo->commit(); return ''; }
    catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof DomainException) return $e->getMessage();
        error_log('MEDX Operations: '.get_class($e).' '.$e->getCode());
        return 'Unable to save this record. Please retry or contact your administrator.';
    }
}
function opsRedirect(string $route,int $practiceId,array $extra=[]): void {
    $_SESSION['ops_success']='Changes saved successfully.';
    header('Location: '.BASE_URL.'modules/operations/'.$route.'?'.http_build_query(['practice_id'=>$practiceId]+$extra)); exit;
}
function opsFlash(): string { $msg=$_SESSION['ops_success']??''; unset($_SESSION['ops_success']); return (string)$msg; }
function opsUrl(string $route,int $pid,array $extra=[]): string {
    return BASE_URL.'modules/operations/'.$route.'?'.http_build_query(['practice_id'=>$pid]+$extra);
}
function opsFormToken(array $practice): void {
    echo '<input type="hidden" name="csrf_token" value="'.e($_SESSION['csrf_token']).'">';
    echo '<input type="hidden" name="practice_id" value="'.(int)$practice['id'].'">';
}
function opsAppointments(array $user,array $practice,string $from,string $to,int $patientId=0): array {
    $params=[...opsParams($user,$practice),$from,$to];
    $filter='';
    if ($patientId) { $filter=' AND a.patient_id=?'; $params[]=$patientId; }
    return opsQuery("SELECT a.*,p.patient_number,CONCAT(p.first_name,' ',p.last_name) AS patient_name,
        CONCAT(d.first_name,' ',d.last_name) AS provider_name,f.facility_name,v.id AS visit_id
        FROM medx_appointments a JOIN patients p ON p.id=a.patient_id AND p.organization_id=a.organization_id AND p.practice_id=a.practice_id
        JOIN providers d ON d.id=a.provider_id AND d.organization_id=a.organization_id AND d.practice_id=a.practice_id
        LEFT JOIN medx_facilities f ON f.id=a.facility_id AND f.organization_id=a.organization_id AND f.practice_id=a.practice_id
        LEFT JOIN medx_visits v ON v.appointment_id=a.id AND v.organization_id=a.organization_id AND v.practice_id=a.practice_id
        WHERE a.organization_id=? AND a.practice_id=? AND a.service_date BETWEEN ? AND ?".$filter." ORDER BY a.start_at,a.id LIMIT 500",$params)->fetchAll();
}
function opsAppointment(array $user,array $practice,int $id,bool $lock=false): array {
    $args=[...opsParams($user,$practice),$id];$filter='';
    if(isset($user['provider_account'])){$filter=' AND provider_id=?';$args[]=(int)$user['provider_account']['provider_id'];}
    $a=opsQuery("SELECT * FROM medx_appointments WHERE organization_id=? AND practice_id=? AND id=?".$filter
        .($lock?' FOR UPDATE':''),$args)->fetch();
    if (!$a) throw new DomainException('Appointment not found.');
    return $a;
}
function opsVisitTypes(): array { return ['new_patient'=>'New patient','follow_up'=>'Follow-up','consultation'=>'Consultation','procedure'=>'Procedure','telehealth'=>'Telehealth','other'=>'Other']; }
function opsSaveAppointment(array $user,array $practice,array $post): int {
    requirePermission('appointments.manage');
    $id=opsId($post['appointment_id']??0);
    // Serialize booking operations per practice, including simultaneous requests.
    if (!opsQuery("SELECT id FROM practices WHERE organization_id=? AND id=? AND status='active' FOR UPDATE",opsParams($user,$practice))->fetchColumn()) throw new DomainException('Practice is inactive.');
    $old=$id?opsAppointment($user,$practice,$id,true):null;
    if ($old && !in_array($old['status'],['scheduled','confirmed'],true)) throw new DomainException('Only upcoming scheduled or confirmed appointments can be rescheduled.');
    $patient=$old?(int)$old['patient_id']:opsId($post['patient_id']??0);
    $provider=opsId($post['provider_id']??0);
    $facility=opsId($post['facility_id']??0);
    opsPatient($user,$practice,$patient);
    opsProvider($user,$practice,$provider);
    if ($facility && !opsQuery("SELECT id FROM medx_facilities WHERE organization_id=? AND practice_id=? AND id=? AND status='active'",
        [...opsParams($user,$practice),$facility])->fetchColumn()) throw new DomainException('Select an active service location.');
    $type=opsText($post['visit_type']??'',30);
    if (!isset(opsVisitTypes()[$type])) throw new DomainException('Select an appointment type.');
    $reason=opsText($post['visit_reason']??'',255);
    $raw=opsText($post['start_local']??'',30);
    if(!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D',$raw)) throw new DomainException('Enter a valid local date and time.');
    $tz=opsTimezone($practice['timezone']);
    $start=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$raw,$tz);
    if (!$start || $start->format('Y-m-d\TH:i')!==$raw) throw new DomainException('Enter a valid local time.');
    opsDate($start->format('Y-m-d'));
    $duration=opsId($post['duration_minutes']??0);
    if ($duration<10 || $duration>240 || $duration%5!==0) throw new DomainException('Duration must be 10–240 minutes in 5-minute steps.');
    if ($start->getTimestamp() <= time()) throw new DomainException('Choose a future appointment time.');
    $end=$start->setTimestamp($start->getTimestamp()+$duration*60);
    if ($end->format('Y-m-d')!==$start->format('Y-m-d')) throw new DomainException('Appointment must end on the same local date.');
    paStaffAssertAvailable(opsParams($user,$practice),$provider,$facility,$start,$end);
    $utc=new DateTimeZone('UTC');
    $s=$start->setTimezone($utc)->format('Y-m-d H:i:s');
    $endUtc=$end->setTimezone($utc)->format('Y-m-d H:i:s');
    if (opsQuery("SELECT id FROM medx_appointments WHERE organization_id=? AND practice_id=?
        AND (patient_id=? OR provider_id=?) AND id<>? AND status NOT IN ('cancelled','no_show')
        AND start_at<? AND end_at>? LIMIT 1 FOR UPDATE",
        [...opsParams($user,$practice),$patient,$provider,$id,$endUtc,$s])->fetchColumn()) {
        throw new DomainException('This patient or provider already has an overlapping appointment.');
    }
    if ($old) {
        opsQuery("UPDATE medx_appointments SET provider_id=?,facility_id=?,visit_type=?,visit_reason=?,
            service_date=?,start_at=?,end_at=?,practice_timezone=?,status='scheduled',status_changed_at=?,updated_by=?
            WHERE organization_id=? AND practice_id=? AND id=?",
            [$provider,$facility?:null,$type,$reason?:null,$start->format('Y-m-d'),$s,$endUtc,$tz->getName(),opsNow(),$user['id'],...opsParams($user,$practice),$id]);
    } else {
        opsQuery("INSERT INTO medx_appointments(organization_id,practice_id,patient_id,provider_id,facility_id,
            appointment_number,visit_type,visit_reason,service_date,start_at,end_at,practice_timezone,created_by)
            VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)",
            [...opsParams($user,$practice),$patient,$provider,$facility?:null,opsNumber('APT'),$type,$reason?:null,$start->format('Y-m-d'),$s,$endUtc,$tz->getName(),$user['id']]);
        global $pdo; $id=(int)$pdo->lastInsertId();
    }
    opsAudit($user,$old?'appointment_rescheduled':'appointment_created','appointments',$id,$patient,(int)$practice['id']);
    return $id;
}
function opsAppointmentAction(array $user,array $practice,int $id,string $action): void {
    requirePermission('appointments.manage');
    if(!opsQuery("SELECT id FROM practices WHERE organization_id=? AND id=? AND status='active' FOR UPDATE",opsParams($user,$practice))->fetchColumn())throw new DomainException('Practice unavailable.');

    $a=opsAppointment($user,$practice,$id,true);
    $allowed=['scheduled'=>['confirmed','checked_in','no_show','cancelled'],'confirmed'=>['checked_in','no_show','cancelled']];
    if (!in_array($action,$allowed[$a['status']]??[],true)) throw new DomainException('This appointment can no longer change to that status.');
    $today=(new DateTimeImmutable('now',opsTimezone($a['practice_timezone'])))->format('Y-m-d');
    if ($action==='checked_in') {
        if ($a['service_date']!==$today) throw new DomainException('Check-in is available on the appointment date.');
        opsPatient($user,$practice,(int)$a['patient_id']);
        opsProvider($user,$practice,(int)$a['provider_id']);
        opsQuery("INSERT INTO medx_visits(organization_id,practice_id,patient_id,provider_id,appointment_id,
            encounter_number,service_date,checked_in_at,created_by) VALUES(?,?,?,?,?,?,?,?,?)",
            [...opsParams($user,$practice),$a['patient_id'],$a['provider_id'],$id,opsNumber('ENC'),$a['service_date'],opsNow(),$user['id']]);
    }
    if ($action==='no_show' && $a['end_at']>opsNow()) throw new DomainException('Mark no-show only after the appointment ends.');
    opsQuery("UPDATE medx_appointments SET status=?,status_changed_at=?,updated_by=?
        WHERE organization_id=? AND practice_id=? AND id=?",[$action,opsNow(),$user['id'],...opsParams($user,$practice),$id]);
    opsAudit($user,'appointment_'.$action,'appointments',$id,(int)$a['patient_id'],(int)$practice['id']);
}
function opsVisit(array $user,array $practice,int $id,bool $lock=false): array {
    $args=[...opsParams($user,$practice),$id];$filter='';
    if(isset($user['provider_account'])){$filter=' AND provider_id=?';$args[]=(int)$user['provider_account']['provider_id'];}
    $row=opsQuery("SELECT * FROM medx_visits WHERE organization_id=? AND practice_id=? AND id=?".$filter
        .($lock?' FOR UPDATE':''),$args)->fetch();
    if (!$row) throw new DomainException('Encounter not found.');
    return $row;
}
function opsVisits(array $user,array $practice,string $filter='',int $patientId=0): array {
    $args=opsParams($user,$practice); $where='';
    if(isset($user['provider_account'])){$where.=' AND v.provider_id=?';$args[]=(int)$user['provider_account']['provider_id'];}
    if ($filter!=='') { $where.=' AND v.status=?';$args[]=$filter; }
    if ($patientId) { $where.=' AND v.patient_id=?';$args[]=$patientId; }
    $showCharge=hasPermission('visits.billing') && hasPermission('charges.manage');
    $chargeFields=$showCharge?",c.charge_number,c.status AS charge_status":",NULL AS charge_number,NULL AS charge_status";
    $chargeJoin=$showCharge?" LEFT JOIN charges c ON c.id=v.charge_id AND c.organization_id=v.organization_id AND c.practice_id=v.practice_id AND c.patient_id=v.patient_id AND c.provider_id=v.provider_id AND c.service_date=v.service_date":"";
    return opsQuery("SELECT v.*,p.patient_number,CONCAT(p.first_name,' ',p.last_name) AS patient_name,
        CONCAT(d.first_name,' ',d.last_name) AS provider_name,a.visit_type,a.visit_reason,a.practice_timezone".$chargeFields."
        FROM medx_visits v JOIN patients p ON p.id=v.patient_id AND p.organization_id=v.organization_id AND p.practice_id=v.practice_id
        JOIN providers d ON d.id=v.provider_id AND d.organization_id=v.organization_id AND d.practice_id=v.practice_id
        JOIN medx_appointments a ON a.id=v.appointment_id AND a.organization_id=v.organization_id AND a.practice_id=v.practice_id".$chargeJoin."
        WHERE v.organization_id=? AND v.practice_id=?".$where." ORDER BY v.service_date DESC,v.id DESC LIMIT 300",$args)->fetchAll();
}
function opsVisitAction(array $user,array $practice,int $id,string $action,array $post): void {
    requirePermission('visits.manage');
    $v=opsVisit($user,$practice,$id,true);
    if (!in_array($v['status'],['waiting','in_progress'],true)) throw new DomainException('This encounter is already closed for visit operations.');
    $note=opsText($post['billing_note']??'',1000);
    $docs=opsText($post['documentation_status']??'pending',20);
    if (!in_array($docs,['pending','received'],true)) throw new DomainException('Invalid documentation status.');
    $status=$v['status'];$started=$v['started_at'];$closed=$v['checked_out_at'];
    if ($action==='start' && $status==='waiting') { $status='in_progress';$started=opsNow(); }
    elseif ($action==='checkout' && $status==='in_progress') {
        if ($docs!=='received') throw new DomainException('Confirm that visit documentation has been received before handoff.');
        if (opsQuery("SELECT id FROM medx_visit_intake WHERE organization_id=? AND practice_id=? AND visit_id=? AND status='draft'",
            [...opsParams($user,$practice),$id])->fetchColumn()) {
            throw new DomainException('Finalize the saved intake record before checkout.');
        }
        if (opsQuery("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='medx_chart_notes'")->fetchColumn()
            && opsQuery("SELECT id FROM medx_chart_notes WHERE organization_id=? AND practice_id=? AND patient_id=? AND visit_id=? AND status='draft'",
            [...opsParams($user,$practice),$v['patient_id'],$id])->fetchColumn()) {
            throw new DomainException('Finalize the saved SOAP note before checkout.');
        }
        $status='ready_for_billing';$closed=opsNow();
    } elseif ($action==='cancel' && $status==='waiting') { $status='cancelled';$closed=opsNow(); }
    elseif ($action!=='save') throw new DomainException('Invalid visit transition.');
    opsQuery("UPDATE medx_visits SET status=?,documentation_status=?,billing_note=?,started_at=?,checked_out_at=?,updated_by=?
        WHERE organization_id=? AND practice_id=? AND id=?",
        [$status,$docs,$note?:null,$started,$closed,$user['id'],...opsParams($user,$practice),$id]);
    if (in_array($status,['ready_for_billing','cancelled'],true)) {
        opsQuery("UPDATE medx_appointments SET status=?,status_changed_at=?,updated_by=?
            WHERE organization_id=? AND practice_id=? AND id=? AND status='checked_in'",
            [$status==='cancelled'?'cancelled':'completed',opsNow(),$user['id'],...opsParams($user,$practice),$v['appointment_id']]);
    }
    opsAudit($user,'encounter_'.$action,'visits',$id,(int)$v['patient_id'],(int)$practice['id']);
}
function opsBillingVisit(int $id,bool $lock=false): array {
    requirePermission('visits.billing');requirePermission('charges.manage');opsNeedInstall();
    $user=requireLogin();
    $v=opsQuery("SELECT * FROM medx_visits WHERE organization_id=? AND id=?".($lock?' FOR UPDATE':''),[$user['organization_id'],$id])->fetch();
    if (!$v || !canAccessPractice((int)$v['practice_id'])) throw new DomainException('Encounter not found.');
    if ($v['status']!=='ready_for_billing' || $v['charge_id']) throw new DomainException('Encounter is not available for billing.');
    return $v;
}
function opsAttachCharge(int $visitId,int $chargeId): void {
    $user=requireLogin();$v=opsBillingVisit($visitId,true);
    $c=opsQuery("SELECT id FROM charges WHERE organization_id=? AND practice_id=? AND patient_id=? AND provider_id=?
        AND service_date=? AND id=? AND status<>'void' FOR UPDATE",
        [$user['organization_id'],$v['practice_id'],$v['patient_id'],$v['provider_id'],$v['service_date'],$chargeId])->fetch();
    if (!$c) throw new DomainException('Charge does not match the encounter patient, provider and service date.');
    if (opsQuery("SELECT id FROM medx_visits WHERE charge_id=? LIMIT 1",[$chargeId])->fetchColumn()) throw new DomainException('Charge is already linked to an encounter.');
    opsQuery("UPDATE medx_visits SET charge_id=?,status='charge_linked',updated_by=? WHERE id=? AND organization_id=?",
        [$chargeId,$user['id'],$visitId,$user['organization_id']]);
    opsAudit($user,'encounter_charge_linked','visits',$visitId,(int)$v['patient_id'],(int)$v['practice_id']);
}
function opsDetachVoid(array $user,array $practice,int $id): void {
    requirePermission('visits.billing');requirePermission('charges.manage');
    $v=opsVisit($user,$practice,$id,true);
    if ($v['status']!=='charge_linked' || !$v['charge_id']) throw new DomainException('No linked charge.');
    $status=opsQuery("SELECT status FROM charges WHERE organization_id=? AND practice_id=? AND id=? FOR UPDATE",
        [...opsParams($user,$practice),$v['charge_id']])->fetchColumn();
    if ($status!=='void') throw new DomainException('Only a voided charge may be unlinked.');
    opsQuery("UPDATE medx_visits SET charge_id=NULL,status='ready_for_billing',updated_by=? WHERE id=? AND organization_id=?",
        [$user['id'],$id,$user['organization_id']]);
    opsAudit($user,'encounter_void_charge_released','visits',$id,(int)$v['patient_id'],(int)$practice['id']);
}
function opsEmployees(array $user,array $practice): array {
    return opsQuery("SELECT DISTINCT u.id,u.full_name FROM users u JOIN organization_members m ON m.user_id=u.id AND m.organization_id=? AND m.status='active'
        WHERE u.status='active' AND (EXISTS(SELECT 1 FROM practice_assignments a WHERE a.user_id=u.id AND a.organization_id=m.organization_id AND a.practice_id=?)
        OR EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id
          WHERE ur.user_id=u.id AND ur.organization_id=m.organization_id AND r.role_slug='admin'))
        AND EXISTS(SELECT 1 FROM user_roles ur JOIN role_permissions rp ON rp.role_id=ur.role_id
          JOIN permissions pm ON pm.id=rp.permission_id WHERE ur.user_id=u.id AND ur.organization_id=m.organization_id AND pm.permission_slug='tasks.view')
        ORDER BY u.full_name",opsParams($user,$practice))->fetchAll();
}
function opsTaskAction(array $user,array $practice,array $post): void {
    $action=opsText($post['action']??'',20);$id=opsId($post['task_id']??0);
    $manager=hasPermission('tasks.manage');
    if ($action==='create') {
        requirePermission('tasks.manage');
        $title=opsText($post['title']??'',150);$desc=opsText($post['description']??'',1000);
        $category=opsText($post['category']??'',30);$priority=opsText($post['priority']??'',20);
        $date=opsDate($post['due_date']??'');$patient=opsId($post['patient_id']??0);$assignee=opsId($post['assigned_to']??0);
        if (!$title || !in_array($category,['registration','eligibility','authorization','documentation','billing','other'],true) ||
            !in_array($priority,['low','normal','high'],true)) throw new DomainException('Enter a valid title, category and priority.');
        if ($patient) opsPatient($user,$practice,$patient);
        if (!in_array($assignee,array_map('intval',array_column(opsEmployees($user,$practice),'id')),true)) throw new DomainException('Assignee must have access to this practice and tasks.');
        opsQuery("INSERT INTO medx_tasks(organization_id,practice_id,patient_id,assigned_to,title,category,description,due_date,priority,created_by)
            VALUES(?,?,?,?,?,?,?,?,?,?)",[...opsParams($user,$practice),$patient?:null,$assignee,$title,$category,$desc?:null,$date,$priority,$user['id']]);
        global $pdo; $id=(int)$pdo->lastInsertId();
        opsAudit($user,'task_created','tasks',$id);
        return;
    }
    $task=opsQuery("SELECT * FROM medx_tasks WHERE organization_id=? AND practice_id=? AND id=? FOR UPDATE",[...opsParams($user,$practice),$id])->fetch();
    if (!$task || (!$manager && (int)$task['assigned_to']!==(int)$user['id'])) throw new DomainException('Task is not available.');
    if (in_array($task['status'],['cancelled','completed'],true)) throw new DomainException('Task is closed.');
    if ($action==='reassign') {
        requirePermission('tasks.manage');
        $assignee=opsId($post['assigned_to']??0);
        if (!in_array($assignee,array_map('intval',array_column(opsEmployees($user,$practice),'id')),true)) throw new DomainException('Select an eligible assignee.');
        opsQuery("UPDATE medx_tasks SET assigned_to=?,updated_by=? WHERE organization_id=? AND practice_id=? AND id=?",[$assignee,$user['id'],...opsParams($user,$practice),$id]);
    } else {
        $allowed=['open'=>['in_progress','completed'],'in_progress'=>['completed']];
        if ($action==='cancelled' && $manager) { /* permitted */ }
        elseif (!in_array($action,$allowed[$task['status']]??[],true)) throw new DomainException('Invalid task transition.');
        opsQuery("UPDATE medx_tasks SET status=?,completed_at=?,updated_by=? WHERE organization_id=? AND practice_id=? AND id=?",
            [$action,$action==='completed'?opsNow():null,$user['id'],...opsParams($user,$practice),$id]);
    }
    opsAudit($user,'task_'.$action,'tasks',$id);
}
