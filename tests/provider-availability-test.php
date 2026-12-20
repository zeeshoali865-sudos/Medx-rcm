<?php
declare(strict_types=1);
require_once __DIR__.'/../config/provider-availability.php';
function check(bool $ok,string $what):void {if(!$ok){fwrite(STDERR,"FAIL: ".$what.PHP_EOL);exit(1);}echo "PASS: ".$what.PHP_EOL;}
$zone=new DateTimeZone('America/New_York');
$day=new DateTimeImmutable('2027-01-04',$zone); // Monday; fixed test clock before slot dates.
$r=['id'=>11,'weekday'=>1,'start_minute'=>540,'end_minute'=>1020,'duration_minutes'=>30,'break_start'=>780,'break_end'=>840,'provider_id'=>1,'facility_id'=>null,'provider_name'=>'Demo Provider','facility_name'=>null,'visit_type'=>'consultation','created_by'=>1];
$slots=paRuleSlots($r,$day,0);
check(count($slots)===14,'Seven working hours, 30-minute appointments, excluding lunch');
check($slots[0]['start_at']==='2027-01-04 14:00:00','Local 09:00 converted to UTC');
check($slots[0]['slot_key']==='r:11:'.(new DateTimeImmutable('2027-01-04 09:00',$zone))->getTimestamp(),'Stable rule key includes concrete UTC instant');
check(count(paRuleSlots($r,$day->modify('+1 day'),0))===0,'Different weekday unavailable');
check(count(paRuleSlots($r,$day,strtotime('2027-01-04 14:00 UTC')))===13,'Ongoing/past start excluded');
foreach($slots as $s)check(!paOverlaps($s['local_start'],$s['local_end'],780,840),'Slot does not overlap lunch');
$x=[['provider_id'=>1,'starts_on'=>'2027-01-04','ends_on'=>'2027-01-04','start_minute'=>540,'end_minute'=>600]];
check(paBlocked($x,1,'2027-01-04',570,600),'Provider partial-day block');
check(!paBlocked($x,2,'2027-01-04',570,600),'Does not block other providers');
check(!paBlocked($x,1,'2027-01-04',600,630),'Adjacent time remains available');
$x[0]['provider_id']=null;$x[0]['start_minute']=0;$x[0]['end_minute']=1440;
check(paBlocked($x,2,'2027-01-04',540,570),'Practice-wide holiday');
check(!paBlocked($x,2,'2027-01-05',540,570),'Next day unaffected');
echo "Provider schedule pure-function tests complete. Database and authorization scenarios require XAMPP integration tests.".PHP_EOL;
check(paStaffWindowAllows($r,1,540,570,0),'staff appointment inside working hours');
check(!paStaffWindowAllows($r,1,755,800,0),'staff appointment spanning lunch blocked');
check(!paStaffWindowAllows($r,2,540,570,0),'staff appointment outside working weekday blocked');
check(!paStaffWindowAllows($r,1,1000,1030,0),'staff end outside working hours blocked');
$r['facility_id']=7;
check(!paStaffWindowAllows($r,1,540,570,8),'staff appointment at wrong facility blocked');
check(paStaffWindowAllows($r,1,540,570,7),'staff appointment at matching facility accepted');
