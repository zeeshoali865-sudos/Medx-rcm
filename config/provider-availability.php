<?php
declare(strict_types=1);
require_once __DIR__.'/portal2-shared.php';

// Shared between authorized staff and patient portal. Scope always comes from authenticated context.
function paInstalled(): bool {
    static $installed=null;
    return $installed??= ((int)p2Query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('medx_provider_availability','medx_provider_schedule_exceptions')")->fetchColumn()===2);
}
function paDay(string $value,DateTimeZone $zone): DateTimeImmutable {
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$value,$zone);
    if(!$d||$d->format('Y-m-d')!==$value)throw new DomainException('Choose a valid date.');
    return $d;
}
function paMinute(string $v): int {
    if(!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$v))throw new DomainException('Choose a valid time.');
    return (int)substr($v,0,2)*60+(int)substr($v,3,2);
}
function paClock(int $m): string {return sprintf('%02d:%02d',intdiv($m,60),$m%60);}
function paTime(DateTimeImmutable $day,int $minute): ?DateTimeImmutable {
    if($minute<0||$minute>1440)return null;
    if($minute===1440)return $day->modify('+1 day');
    $v=$day->format('Y-m-d').' '.paClock($minute);
    $d=DateTimeImmutable::createFromFormat('!Y-m-d H:i',$v,$day->getTimezone());
    return $d&&$d->format('Y-m-d H:i')===$v?$d:null;
}
function paOverlaps(int $s,int $e,int $x,int $y): bool {return $s<$y&&$e>$x;}
function paUtc(DateTimeImmutable $d): string {return $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');}
function paRuleSlots(array $r,DateTimeImmutable $day,int $now): array {
    if((int)$r['weekday']!==(int)$day->format('N'))return [];
    $start=(int)$r['start_minute'];$end=(int)$r['end_minute'];$duration=(int)$r['duration_minutes'];
    if($start<0||$end>1440||$duration<10||$duration>240||$end<=$start)return [];
    $windows=[[$start,$end]];
    if($r['break_start']!==null&&$r['break_end']!==null){
        $bs=(int)$r['break_start'];$be=(int)$r['break_end'];
        if(!($start<$bs&&$bs<$be&&$be<$end))return [];
        $windows=[[$start,$bs],[$be,$end]];
    }
    $out=[];
    foreach($windows as [$from,$to])for($m=$from;$m+$duration<=$to;$m+=$duration){
        $s=paTime($day,$m);$e=paTime($day,$m+$duration);
        // Avoid ambiguous/invalid DST transitions rather than advertise a different duration.
        if(!$s||!$e||$s->getTimestamp()<=$now||$e->getTimestamp()-$s->getTimestamp()!==$duration*60)continue;
        // During fall-back or spring-forward transition hours skip slots in the affected local hour.
        $trans=$day->getTimezone()->getTransitions($s->getTimestamp()-3600,$e->getTimestamp()+3600);
        if(is_array($trans)&&count($trans)>1)continue;
        $out[]=['slot_key'=>'r:'.$r['id'].':'.$s->getTimestamp(),'rule_id'=>(int)$r['id'],'provider_id'=>(int)$r['provider_id'],'facility_id'=>$r['facility_id'],'provider_name'=>$r['provider_name'],'facility_name'=>$r['facility_name'],'visit_type'=>$r['visit_type'],'service_date'=>$day->format('Y-m-d'),'start_at'=>paUtc($s),'end_at'=>paUtc($e),'practice_timezone'=>$day->getTimezone()->getName(),'published_by'=>(int)$r['created_by'],'local_start'=>$m,'local_end'=>$m+$duration];
    }
    return $out;
}
function paExceptions(array $scope,string $first,string $last): array {
    return p2Query("SELECT provider_id,starts_on,ends_on,start_minute,end_minute FROM medx_provider_schedule_exceptions WHERE organization_id=? AND practice_id=? AND status='active' AND starts_on<=? AND ends_on>=?",[...$scope,$last,$first])->fetchAll();
}
function paBlocked(array $exceptions,int $provider,string $date,int $start,int $end): bool {
    foreach($exceptions as $x)if(($x['provider_id']===null||(int)$x['provider_id']===$provider)&&$date>=$x['starts_on']&&$date<=$x['ends_on']&&paOverlaps($start,$end,(int)$x['start_minute'],(int)$x['end_minute']))return true;
    return false;
}
function paRuleQuery(array $scope,int $provider=0,int $rule=0): array {
    $sql="SELECT r.*,CONCAT(d.first_name,' ',d.last_name) AS provider_name,f.facility_name FROM medx_provider_availability r
    JOIN providers d ON d.id=r.provider_id AND d.organization_id=r.organization_id AND d.practice_id=r.practice_id AND d.status='active'
    LEFT JOIN medx_facilities f ON f.id=r.facility_id AND f.organization_id=r.organization_id AND f.practice_id=r.practice_id AND f.status='active'
    WHERE r.organization_id=? AND r.practice_id=? AND r.status='active' AND (r.facility_id IS NULL OR f.id IS NOT NULL)";
    if($provider){$sql.=" AND r.provider_id=?";$scope[]=$provider;}
    if($rule){$sql.=" AND r.id=?";$scope[]=$rule;}
    return p2Query($sql." ORDER BY r.weekday,r.start_minute,r.id",$scope)->fetchAll();
}
function paProviders(array $scope): array {
    return p2Query("SELECT id,CONCAT(first_name,' ',last_name) AS provider_name FROM providers WHERE organization_id=? AND practice_id=? AND status='active' ORDER BY first_name,last_name,id",$scope)->fetchAll();
}
function paWindow(array $a,string $date=''): array {
    $zone=new DateTimeZone($a['timezone']);$today=new DateTimeImmutable('today',$zone);
    $last=$today->modify('+59 days');
    if($date==='')return [$today,$today->modify('+13 days')];
    $d=paDay($date,$zone);if($d<$today||$d>$last)throw new DomainException('Choose a date within the next 60 days.');
    return [$d,$d];
}
// Read-only generation: no slot rows are written by a page view.
// Manual published windows retain priority over overlapping recurring windows.
function paAvailable(array $a,int $exclude,int $provider,string $date): array {
    $scope=[(int)$a['organization_id'],(int)$a['practice_id']];
    [$first,$last]=paWindow($a,$date);
    $lower=paUtc($first);$upper=paUtc($last->modify('+1 day'));
    $sql="SELECT s.*,CONCAT(d.first_name,' ',d.last_name) AS provider_name,f.facility_name FROM medx_portal_slots s JOIN providers d ON d.id=s.provider_id AND d.organization_id=s.organization_id AND d.practice_id=s.practice_id AND d.status='active' LEFT JOIN medx_facilities f ON f.id=s.facility_id AND f.organization_id=s.organization_id AND f.practice_id=s.practice_id AND f.status='active'
      WHERE s.organization_id=? AND s.practice_id=? AND s.status='published' AND s.start_at>=? AND s.start_at<? AND s.start_at>UTC_TIMESTAMP() AND (s.facility_id IS NULL OR f.id IS NOT NULL)";
    $params=[...$scope,$lower,$upper];if($provider){$sql.=" AND s.provider_id=?";$params[]=$provider;}
    $manual=p2Query($sql." ORDER BY s.start_at,s.id",$params)->fetchAll();
    $exceptions=paInstalled()?paExceptions($scope,$first->format('Y-m-d'),$last->format('Y-m-d')):[];
    $busy=p2Query("SELECT provider_id,patient_id,start_at,end_at FROM medx_appointments WHERE organization_id=? AND practice_id=? AND id<>? AND status NOT IN ('cancelled','no_show') AND start_at<? AND end_at>?",[...$scope,$exclude,$upper,$lower])->fetchAll();
    $byProvider=[];$myBusy=[];
    foreach($busy as $b){$byProvider[(int)$b['provider_id']][]=$b;if((int)$b['patient_id']===(int)$a['patient_id'])$myBusy[]=$b;}
    $manualByProvider=[];foreach($manual as $m)$manualByProvider[(int)$m['provider_id']][]=$m;
    $isBusy=static function(array $s)use($byProvider,$myBusy):bool{
        foreach([...($byProvider[(int)$s['provider_id']]??[]),...$myBusy] as $b)if($s['start_at']<$b['end_at']&&$s['end_at']>$b['start_at'])return true;
        return false;
    };
    $result=[];
    foreach($manual as $m){
        $m['slot_key']=(string)$m['id'];
        if(paSlotBlocked($m,$exceptions,$first->getTimezone())||$isBusy($m))continue;
        $result[]=$m;
    }
    if(paInstalled()){
        $byDay=[];foreach(paRuleQuery($scope,$provider) as $r)$byDay[(int)$r['weekday']][]=$r;
        // Limit displayed results to 120; date/provider filtering accesses any available day.
        for($day=$first;$day<=$last;$day=$day->modify('+1 day')){
            foreach($byDay[(int)$day->format('N')]??[] as $r)foreach(paRuleSlots($r,$day,time()) as $s){
                if(paBlocked($exceptions,(int)$s['provider_id'],$s['service_date'],$s['local_start'],$s['local_end'])||$isBusy($s))continue;
                $conflict=false;foreach($manualByProvider[(int)$s['provider_id']]??[] as $m)if($s['start_at']<$m['end_at']&&$s['end_at']>$m['start_at']){$conflict=true;break;}
                if(!$conflict)$result[]=$s;
            }
        }
    }
    usort($result,static fn($x,$y)=>[$x['start_at'],$x['provider_name'],$x['slot_key']]<=>[$y['start_at'],$y['provider_name'],$y['slot_key']]);
    return array_slice($result,0,120);
}
function paSlotBlocked(array $slot,array $exceptions,DateTimeZone $zone): bool {
    $s=(new DateTimeImmutable($slot['start_at'],new DateTimeZone('UTC')))->setTimezone($zone);
    $e=(new DateTimeImmutable($slot['end_at'],new DateTimeZone('UTC')))->setTimezone($zone);
    // Existing slots ordinarily same-day. Fail closed on timezone change crossing midnight.
    if($s->format('Y-m-d')!==$e->format('Y-m-d'))return true;
    return paBlocked($exceptions,(int)$slot['provider_id'],$s->format('Y-m-d'),paMinute($s->format('H:i')),paMinute($e->format('H:i')));
}
// Called only inside existing booking transaction with practice row locked.
// Validate generated choice against current rule, exception, scope, provider and manual slots.
// Materialize a closed historical slot for booking-event provenance, not future availability.
function paResolveRule(array $a,string $key): array {
    if(!paInstalled()||!preg_match('/^r:([1-9][0-9]{0,17}):([0-9]{1,12})$/D',$key,$m))throw new DomainException('Choose an available appointment time.');
    $scope=[(int)$a['organization_id'],(int)$a['practice_id']];
    $zone=new DateTimeZone($a['timezone']);
    $ts=(int)$m[2];
    if($ts<=time()||$ts>time()+61*86400)throw new DomainException('This time is no longer available.');
    $local=(new DateTimeImmutable('@'.$ts))->setTimezone($zone);
    [$day]=paWindow($a,$local->format('Y-m-d'));
    $rules=paRuleQuery($scope,0,(int)$m[1]);if(!$rules)throw new DomainException('Availability changed. Choose another time.');
    $slot=null;foreach(paRuleSlots($rules[0],$day,time()) as $candidate)if($candidate['slot_key']===$key){$slot=$candidate;break;}
    if(!$slot||paBlocked(paExceptions($scope,$day->format('Y-m-d'),$day->format('Y-m-d')),(int)$slot['provider_id'],$slot['service_date'],$slot['local_start'],$slot['local_end']))throw new DomainException('Availability changed. Choose another time.');
    if(p2Query("SELECT id FROM medx_portal_slots WHERE organization_id=? AND practice_id=? AND provider_id=? AND status='published' AND start_at<? AND end_at>? LIMIT 1 FOR UPDATE",[...$scope,$slot['provider_id'],$slot['end_at'],$slot['start_at']])->fetchColumn())throw new DomainException('This time has been superseded by a special published slot. Refresh and choose a time.');
    global $pdo;
    p2Query("INSERT INTO medx_portal_slots(organization_id,practice_id,provider_id,facility_id,visit_type,start_at,end_at,service_date,practice_timezone,published_by,status) VALUES(?,?,?,?,?,?,?,?,?,?,'closed')",[...$scope,$slot['provider_id'],$slot['facility_id'],$slot['visit_type'],$slot['start_at'],$slot['end_at'],$slot['service_date'],$slot['practice_timezone'],$slot['published_by']]);
    $slot['id']=(int)$pdo->lastInsertId();return $slot;
}

// Staff may choose a different valid duration/type inside confirmed office hours,
// but cannot book across a break, a block, the wrong location, or a closed day.
function paStaffWindowAllows(array $r,int $weekday,int $start,int $end,int $facility): bool {
    if((int)$r['start_minute']<0||(int)$r['end_minute']>1440||(int)$r['weekday']!==$weekday||$end<=$start||$start<(int)$r['start_minute']||$end>(int)$r['end_minute'])return false;
    if($r['facility_id']!==null&&(int)$r['facility_id']!==$facility)return false;
    if(($r['break_start']===null)!==($r['break_end']===null))return false;
    if($r['break_start']!==null){
        $bs=(int)$r['break_start'];$be=(int)$r['break_end'];
        if(!((int)$r['start_minute']<$bs&&$bs<$be&&$be<(int)$r['end_minute'])||paOverlaps($start,$end,$bs,$be))return false;
    }
    return true;
}
function paStaffAssertAvailable(array $scope,int $provider,int $facility,DateTimeImmutable $start,DateTimeImmutable $end): void {
    if(!paInstalled()||!p2Installed())throw new DomainException('Install the scheduling and portal migrations before booking.');
    $date=$start->format('Y-m-d');$s=paMinute($start->format('H:i'));$e=paMinute($end->format('H:i'));
    if($date!==$end->format('Y-m-d')||$e<=$s)throw new DomainException('Select an appointment inside a single working day.');
    $trans=$start->getTimezone()->getTransitions($start->getTimestamp()-3600,$end->getTimestamp()+3600);
    if(is_array($trans)&&count($trans)>1)throw new DomainException('Select a time away from the daylight-saving clock transition.');
    if(paBlocked(paExceptions($scope,$date,$date),$provider,$date,$s,$e))throw new DomainException('Provider or practice availability is blocked for this time.');
    foreach(paRuleQuery($scope,$provider) as $r)if(paStaffWindowAllows($r,(int)$start->format('N'),$s,$e,$facility))return;
    // Manually published special slots are explicit exceptions to recurring hours, but never to blocked days.
    $manual=p2Query("SELECT s.id FROM medx_portal_slots s LEFT JOIN medx_facilities f ON f.id=s.facility_id AND f.organization_id=s.organization_id AND f.practice_id=s.practice_id AND f.status='active'
        WHERE s.organization_id=? AND s.practice_id=? AND s.provider_id=? AND s.status='published' AND s.start_at=? AND s.end_at=?
        AND (s.facility_id IS NULL OR (s.facility_id=? AND f.id IS NOT NULL)) LIMIT 1 FOR UPDATE",
        [...$scope,$provider,paUtc($start),paUtc($end),$facility])->fetchColumn();
    if(!$manual)throw new DomainException('This appointment is outside the provider’s published or recurring working hours. Choose another time or configure an explicit special booking slot.');
}
