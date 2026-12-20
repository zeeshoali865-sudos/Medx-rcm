<?php
declare(strict_types=1);
require_once __DIR__.'/operations-functions.php';
require_once __DIR__.'/provider-availability.php';
function paStaffSave(array $user,array $practice,array $data): void {
    requirePermission('portal.slots');requirePermission('appointments.manage');
    $scope=opsParams($user,$practice);$action=$data['action']??'';
    if(!opsQuery("SELECT id FROM practices WHERE organization_id=? AND id=? AND status='active' FOR UPDATE",$scope)->fetchColumn())throw new DomainException('Practice unavailable.');
    if(in_array($action,['disable_rule','disable_exception'],true)){
        $table=$action==='disable_rule'?'medx_provider_availability':'medx_provider_schedule_exceptions';
        $id=opsId($data['record_id']??0);
        if($action==='disable_rule'){
            $rule=opsQuery("SELECT r.provider_id,d.status AS provider_status FROM medx_provider_availability r JOIN providers d ON d.id=r.provider_id AND d.organization_id=r.organization_id AND d.practice_id=r.practice_id WHERE r.organization_id=? AND r.practice_id=? AND r.id=? AND r.status='active' FOR UPDATE",[...$scope,$id])->fetch();
            if($rule&&$rule['provider_status']==='active'&&providerAccountsInstalled()&&opsQuery("SELECT id FROM medx_provider_accounts WHERE organization_id=? AND practice_id=? AND provider_id=?",[...$scope,$rule['provider_id']])->fetchColumn()&&!opsQuery("SELECT r.id FROM medx_provider_availability r LEFT JOIN medx_facilities f ON f.id=r.facility_id AND f.organization_id=r.organization_id AND f.practice_id=r.practice_id AND f.status='active' WHERE r.organization_id=? AND r.practice_id=? AND r.provider_id=? AND r.id<>? AND r.status='active' AND (r.facility_id IS NULL OR f.id IS NOT NULL) LIMIT 1",[...$scope,$rule['provider_id'],$id])->fetchColumn())throw new DomainException('An active linked provider must retain working hours. Replace the rule, block dates, or deactivate the provider first.');
        }
        if(opsQuery("UPDATE ".$table." SET status='disabled',updated_by=? WHERE organization_id=? AND practice_id=? AND id=? AND status='active'",[$user['id'],...$scope,$id])->rowCount()!==1)throw new DomainException('Record is not active in this practice.');
        opsAudit($user,'provider_'.$action,'appointments',$id);return;
    }
    if($action==='weekly'){
        $provider=opsId($data['provider_id']??0);opsProvider($user,$practice,$provider);
        $facility=opsId($data['facility_id']??0);if($facility&&!opsQuery("SELECT id FROM medx_facilities WHERE organization_id=? AND practice_id=? AND id=? AND status='active'",[...$scope,$facility])->fetchColumn())throw new DomainException('Choose an active location.');
        $validDays=[];for($day=1;$day<=7;$day++)if(($data['day_'.$day]??'')==='yes')$validDays[$day]=$day;
        if(!$validDays)throw new DomainException('Select at least one weekday.');
        $start=paMinute(opsText($data['start']??'',5));$end=paMinute(opsText($data['end']??'',5));
        $duration=opsId($data['duration_minutes']??0);
        if($start>=$end||$duration<10||$duration>240||$duration%5!==0||$end-$start<$duration)throw new DomainException('Choose working hours and a valid appointment length (10–240 minutes, in 5-minute steps).');
        $bs=opsText($data['break_start']??'',5);$be=opsText($data['break_end']??'',5);
        if(($bs==='')!==($be===''))throw new DomainException('Enter both break times or leave both empty.');
        if($bs!==''){$bs=paMinute($bs);$be=paMinute($be);if(!($start<$bs&&$bs<$be&&$be<$end)||max($bs-$start,$end-$be)<$duration)throw new DomainException('Choose a valid break inside working hours.');}
        else{$bs=$be=null;}
        $type=opsText($data['visit_type']??'',30);if(!in_array($type,['new_patient','follow_up','consultation','telehealth'],true))throw new DomainException('Choose appointment type.');
        $replace=($data['replace']??'')==='yes';
        // Weekly schedules cannot overlap for one provider, even across service locations within this practice.
        // Replacing a selected day disables its previous rules, but never changes an existing appointment.
        foreach($validDays as $day){
            if($replace)opsQuery("UPDATE medx_provider_availability SET status='disabled',updated_by=? WHERE organization_id=? AND practice_id=? AND provider_id=? AND weekday=? AND status='active'",[$user['id'],...$scope,$provider,$day]);
            if(opsQuery("SELECT id FROM medx_provider_availability WHERE organization_id=? AND practice_id=? AND provider_id=? AND weekday=? AND status='active' AND start_minute<? AND end_minute>? LIMIT 1 FOR UPDATE",[...$scope,$provider,$day,$end,$start])->fetchColumn())throw new DomainException('Overlapping working hours. Use replace selected days if you want to change those schedules.');
            opsQuery("INSERT INTO medx_provider_availability(organization_id,practice_id,provider_id,facility_id,weekday,start_minute,end_minute,break_start,break_end,duration_minutes,visit_type,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)",[...$scope,$provider,$facility?:null,$day,$start,$end,$bs,$be,$duration,$type,$user['id']]);
            global $pdo;opsAudit($user,'provider_weekly_hours_saved','appointments',(int)$pdo->lastInsertId());
        }
        return;
    }
    if($action==='block'){
        $provider=opsId($data['provider_id']??0);if($provider)opsProvider($user,$practice,$provider);
        $start=opsDate($data['starts_on']??'');$end=opsDate($data['ends_on']??'');
        $zone=opsTimezone($practice['timezone']);$today=new DateTimeImmutable('today',$zone);
        if($start<$today->format('Y-m-d')||$end<$start||$end>$today->modify('+365 days')->format('Y-m-d'))throw new DomainException('Choose a future date range within the next year.');
        $from=opsText($data['start']??'',5);$to=opsText($data['end']??'',5);
        if(($from==='')!==($to===''))throw new DomainException('Provide both times, or leave both blank for full days.');
        $s=$from===''?0:paMinute($from);$e=$to===''?1440:paMinute($to);
        if($s>=$e)throw new DomainException('End must be after start.');
        $reason=opsText($data['reason']??'',150);if($reason==='')throw new DomainException('Enter a reason for the block.');
        opsQuery("INSERT INTO medx_provider_schedule_exceptions(organization_id,practice_id,provider_id,starts_on,ends_on,start_minute,end_minute,reason,created_by) VALUES(?,?,?,?,?,?,?,?,?)",[...$scope,$provider?:null,$start,$end,$s,$e,$reason,$user['id']]);
        global $pdo;opsAudit($user,'provider_availability_blocked','appointments',(int)$pdo->lastInsertId());return;
    }
    throw new DomainException('Invalid schedule action.');
}
