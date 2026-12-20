<?php
declare(strict_types=1);
require_once __DIR__.'/portal-auth.php';
require_once __DIR__.'/portal2-shared.php';
require_once __DIR__.'/provider-availability.php';
function p2RequireInstalled(): void{if(!p2Installed()){http_response_code(503);exit('Patient portal setup is incomplete. Contact your practice administrator.');}}
function p2AppointmentRows(array $a): array{
    return p2Query("SELECT a.id,a.appointment_number,a.service_date,a.start_at,a.end_at,a.practice_timezone,a.visit_type,a.status,
         CONCAT(d.first_name,' ',d.last_name) AS provider_name,f.facility_name,t.status AS telehealth_status,
         EXISTS(SELECT 1 FROM medx_visits v WHERE v.organization_id=a.organization_id AND v.practice_id=a.practice_id AND v.patient_id=a.patient_id AND v.appointment_id=a.id) AS has_visit
         FROM medx_appointments a JOIN providers d ON d.id=a.provider_id AND d.organization_id=a.organization_id AND d.practice_id=a.practice_id
         LEFT JOIN medx_facilities f ON f.id=a.facility_id AND f.organization_id=a.organization_id AND f.practice_id=a.practice_id
         LEFT JOIN medx_telehealth_sessions t ON t.appointment_id=a.id AND t.organization_id=a.organization_id AND t.practice_id=a.practice_id AND t.patient_id=a.patient_id
         WHERE a.organization_id=? AND a.practice_id=? AND a.patient_id=? ORDER BY a.start_at DESC LIMIT 200",p2Scope($a))->fetchAll();
}
function p2AvailableSlots(array $a,int $exclude=0,int $provider=0,string $date=''): array{
    return paAvailable($a,$exclude,$provider,$date);
}
function p2MutableAppointment(array $r): bool{
    return in_array($r['status'],['scheduled','confirmed'],true)&&$r['start_at']>portalNow()&&empty($r['has_visit'])&&empty($r['telehealth_status']);
}
function p2Book(array $a,string $action): void{
    global $pdo;
    if(!in_array($action,['book','reschedule','cancel'],true))throw new DomainException('Invalid appointment action.');
    $id=p2Id($_POST['appointment_id']??0);$slotKey=portalText('slot_id',60);$slotId=p2Id($slotKey);$reason=portalText('reason',255);
    $scope=p2Scope($a);$pdo->beginTransaction();
    try{
        // Same practice mutex used by opsSaveAppointment: portal and staff booking serialize.
        if(!p2Query("SELECT id FROM practices WHERE organization_id=? AND id=? AND status='active' FOR UPDATE",array_slice($scope,0,2))->fetchColumn())throw new DomainException('Practice not available.');
        $locked=portalAccount(true);
        if(!$locked||$locked['must_change']||p2Scope($locked)!==$scope)throw new DomainException('Sign in again.');
        $old=null;
        if($action!=='book'){
            $old=p2Query("SELECT * FROM medx_appointments WHERE organization_id=? AND practice_id=? AND patient_id=? AND id=? FOR UPDATE",[...$scope,$id])->fetch();
            if(!$old||!p2MutableAppointment($old))throw new DomainException('Only your future scheduled or confirmed appointments can be changed.');
            if(!hash_equals($old['start_at'],portalText('expected_start',19)))throw new DomainException('The appointment time changed. Reload your appointments and try again.');
            if(p2Query("SELECT id FROM medx_visits WHERE organization_id=? AND practice_id=? AND patient_id=? AND appointment_id=? LIMIT 1 FOR UPDATE",[...$scope,$id])->fetchColumn()||
               p2Query("SELECT id FROM medx_telehealth_sessions WHERE organization_id=? AND practice_id=? AND patient_id=? AND appointment_id=? LIMIT 1 FOR UPDATE",[...$scope,$id])->fetchColumn())throw new DomainException('This visit has a linked encounter or virtual visit coordination. Contact your practice to make changes.');
        }else{$id=0;}
        $slot=null;
        if($action==='cancel'){
            if($reason==='')throw new DomainException('Enter a cancellation reason.');
            p2Query("UPDATE medx_appointments SET status='cancelled',status_changed_at=UTC_TIMESTAMP(),updated_by=NULL WHERE organization_id=? AND practice_id=? AND patient_id=? AND id=?",[...$scope,$id]);
        }else{
            if(str_starts_with($slotKey,'r:'))$slot=paResolveRule($locked,$slotKey);
            else{
                $slot=p2Query("SELECT s.* FROM medx_portal_slots s JOIN providers d ON d.id=s.provider_id AND d.organization_id=s.organization_id AND d.practice_id=s.practice_id AND d.status='active'
                    WHERE s.organization_id=? AND s.practice_id=? AND s.id=? AND s.status='published' AND s.start_at>UTC_TIMESTAMP() FOR UPDATE",[$scope[0],$scope[1],$slotId])->fetch();
                if(!$slot)throw new DomainException('This slot is no longer available.');
                if(paInstalled()){
                    $zone=new DateTimeZone($locked['timezone']);
                    $day=(new DateTimeImmutable($slot['start_at'],new DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d');
                    if(paSlotBlocked($slot,paExceptions(array_slice($scope,0,2),$day,$day),$zone))throw new DomainException('This slot is blocked by provider availability. Choose another time.');
                }
            }
            if($slot['facility_id']&&!p2Query("SELECT id FROM medx_facilities WHERE organization_id=? AND practice_id=? AND id=? AND status='active'",[$scope[0],$scope[1],$slot['facility_id']])->fetchColumn())throw new DomainException('Service location is not available.');
            if($old&&$old['start_at']===$slot['start_at']&&(int)$old['provider_id']===(int)$slot['provider_id'])throw new DomainException('Choose a different appointment slot.');
            if(p2Query("SELECT id FROM medx_appointments WHERE organization_id=? AND practice_id=? AND (patient_id=? OR provider_id=?) AND id<>? AND status NOT IN ('cancelled','no_show') AND start_at<? AND end_at>? LIMIT 1 FOR UPDATE",
                [...$scope,$slot['provider_id'],$id,$slot['end_at'],$slot['start_at']])->fetchColumn())throw new DomainException('That time overlaps an existing appointment. Pick another slot.');
            if($action==='book'){
                // Baseline requires a staff creator FK. The publishing employee is the sponsor; actual patient actor is recorded in booking events and audit.
                p2Query("INSERT INTO medx_appointments(organization_id,practice_id,patient_id,provider_id,facility_id,appointment_number,visit_type,visit_reason,service_date,start_at,end_at,practice_timezone,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)",
                    [...$scope,$slot['provider_id'],$slot['facility_id'],'APT-'.strtoupper(bin2hex(random_bytes(8))),$slot['visit_type'],$reason?:null,$slot['service_date'],$slot['start_at'],$slot['end_at'],$slot['practice_timezone'],$slot['published_by']]);
                $id=(int)$pdo->lastInsertId();
            }else{
                p2Query("UPDATE medx_appointments SET provider_id=?,facility_id=?,visit_type=?,visit_reason=?,service_date=?,start_at=?,end_at=?,practice_timezone=?,status='scheduled',status_changed_at=UTC_TIMESTAMP(),updated_by=NULL WHERE organization_id=? AND practice_id=? AND patient_id=? AND id=?",
                    [$slot['provider_id'],$slot['facility_id'],$slot['visit_type'],$reason?:$old['visit_reason'],$slot['service_date'],$slot['start_at'],$slot['end_at'],$slot['practice_timezone'],...$scope,$id]);
            }
        }
        $event=['book'=>'booked','reschedule'=>'rescheduled','cancel'=>'cancelled'][$action];
        p2Query("INSERT INTO medx_portal_booking_events(organization_id,practice_id,patient_id,account_id,appointment_id,slot_id,event_type,old_start_at,new_start_at,reason) VALUES(?,?,?,?,?,?,?,?,?,?)",
            [...$scope,$locked['id'],$id,$slot?$slot['id']:null,$event,$old['start_at']??null,$slot['start_at']??null,$reason?:null]);
        portalAudit($scope[0],'portal_appointment_'.$event,$id);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function p2PatientReleases(array $a,?string $kind=null,int $page=1): array{
    $scope=p2Scope($a);$sql="SELECT * FROM medx_portal_record_releases WHERE organization_id=? AND practice_id=? AND patient_id=? AND status='released'";
    $args=$scope;if($kind!==null){$sql.=' AND record_type=?';$args[]=$kind;}
    $page=min(10000,max(1,$page));$offset=($page-1)*50;
    $rows=p2Query($sql.' ORDER BY released_at DESC,id DESC LIMIT 51 OFFSET '.$offset,$args)->fetchAll();$out=[];$more=count($rows)>50;if($more)array_pop($rows);
    foreach($rows as $release){$current=p2ReleaseCurrent($scope,$release);if($current)$out[]=['release'=>$release,'snapshot'=>$current['snapshot']];}
    return ['items'=>$out,'more'=>$more];
}
function p2Insurance(array $a): array{
    return p2Query("SELECT i.insurance_priority,i.plan_name,i.member_id,i.effective_date,i.termination_date,i.status,p.payer_name
        FROM patient_insurances i JOIN payers p ON p.id=i.payer_id AND p.organization_id=i.organization_id
        WHERE i.organization_id=? AND i.practice_id=? AND i.patient_id=? ORDER BY i.status,i.id DESC LIMIT 50",p2Scope($a))->fetchAll();
}
function p2Statements(array $a): array{
    return p2Query("SELECT statement_number,statement_date,total_cents,snapshot_json,released_at FROM medx_statements WHERE organization_id=? AND practice_id=? AND patient_id=? AND status='released' ORDER BY id DESC LIMIT 50",p2Scope($a))->fetchAll();
}
function p2Events(array $a): array{
    return p2Query("SELECT event_type,old_start_at,new_start_at,created_at FROM medx_portal_booking_events WHERE organization_id=? AND practice_id=? AND patient_id=? ORDER BY id DESC LIMIT 30",p2Scope($a))->fetchAll();
}
