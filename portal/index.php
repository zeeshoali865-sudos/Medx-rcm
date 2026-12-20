<?php
declare(strict_types=1);
require_once __DIR__.'/../config/portal2-patient.php';
p2RequireInstalled();$error='';$account=null;
$tabs=['home'=>'Overview','appointments'=>'Appointments','records'=>'Health records','medications'=>'Medications','insurance'=>'Insurance','billing'=>'Billing','messages'=>'Messages & requests','activity'=>'Notifications','card'=>'Digital health card','profile'=>'My profile'];
$tab=is_string($_GET['tab']??null)&&isset($tabs[$_GET['tab']])?$_GET['tab']:'home';
function pe($v):string{return portalE($v);}
function p2Url(string $tab,array $params=[]):string{return BASE_URL.'portal/index.php?'.http_build_query(['tab'=>$tab]+$params);}
function p2Go(string $tab):void{header('Location: '.p2Url($tab));exit;}
function p2TopicOptions():array{return [
 'appointment'=>'Appointment assistance','billing'=>'Billing question','administrative'=>'General request','refill'=>'Medication refill request','records'=>'Additional records request','checkin'=>'Pre-visit check-in assistance','profile'=>'Update contact information','insurance'=>'Insurance update','feedback'=>'Visit feedback','family'=>'Authorized family access inquiry','consent'=>'Consent or privacy request'];
}
try{
    $account=portalAccount();
    if($_SERVER['REQUEST_METHOD']==='POST'){
        portalCheckCsrf();$action=portalText('action',30);
        if($action==='logout'){portalResetSession();p2Go('home');}
        if(!$account){
            if($action!=='login')throw new DomainException('Sign in first.');
            if(!portalLogin(strtolower(portalText('login_name',64)),portalPass('password')))throw new DomainException('Unable to sign in. Check your credentials or try again later.');
            p2Go('home');
        }
        if($action==='password'){portalChangePassword($account);$_SESSION['portal_notice']='Password changed.';p2Go('home');}
        if($account['must_change'])throw new DomainException('Change the temporary password first.');
        if(in_array($action,['book','reschedule','cancel'],true)){
            $tab='appointments';p2Book($account,$action);
            $_SESSION['portal_notice']=['book'=>'Appointment booked. The practice calendar has been updated.','reschedule'=>'Appointment rescheduled. The practice calendar has been updated.','cancel'=>'Appointment cancelled. The practice calendar has been updated.'][$action];p2Go('appointments');
        }
        if($action==='request'){
            $tab='messages';$topic=portalText('topic',30);$options=p2TopicOptions();
            if(!isset($options[$topic]))throw new DomainException('Select a request type.');
            $message=portalText('message',1850);if($message==='')throw new DomainException('Enter a message.');
            $_POST['category']=in_array($topic,['appointment','billing'],true)?$topic:'administrative';
            $_POST['message']=$options[$topic]."\n".$message;
            portalCreateRequest($account);
            $_SESSION['portal_notice']='Request sent to the practice. Await staff response.';p2Go('messages');
        }
        throw new DomainException('Invalid action.');
    }
}catch(DomainException $ex){$error=$ex->getMessage();}
catch(Throwable $ex){error_log('MEDX Portal 2: '.get_class($ex).' '.$ex->getCode());$error='Unable to complete this request. Please try again later.';}
$notice=$_SESSION['portal_notice']??'';unset($_SESSION['portal_notice']);
$valid=$account&&!$account['must_change'];$appts=[];$upcoming=[];$releases=[];$requests=[];$statements=[];$events=[];$policies=[];$slots=[];$target=null;$moreRecords=false;
$providerFilter=p2Id($_GET['provider']??0);$dateFilter=is_string($_GET['date']??null)?$_GET['date']:'';$bookingProviders=[];$bookingMax='';$bookingMin='';
$filter=is_string($_GET['kind']??null)&&isset(p2Kinds()[$_GET['kind']])?$_GET['kind']:'';$recordPage=min(10000,max(1,p2Id($_GET['page']??1)));
if($valid){
    try{
        $account=portalAccount();$valid=$account&&!$account['must_change'];
        if($valid){
            $scope=p2Scope($account);$tz=$account['timezone'];
            if(in_array($tab,['home','appointments'],true)){
                $appts=p2AppointmentRows($account);
                $upcoming=array_values(array_filter($appts,fn($a)=>$a['start_at']>=portalNow()&&in_array($a['status'],['scheduled','confirmed','checked_in'],true)));
                usort($upcoming,fn($a,$b)=>strcmp($a['start_at'],$b['start_at']));
                if($tab==='appointments'){
                    $rescheduleId=p2Id($_GET['reschedule']??0);
                    foreach($appts as $a)if((int)$a['id']===$rescheduleId&&p2MutableAppointment($a))$target=$a;
                    $bookingProviders=paProviders(array_slice($scope,0,2));
                    $bookingMin=portalToday($account);$bookingMax=(new DateTimeImmutable($bookingMin,new DateTimeZone($tz)))->modify('+59 days')->format('Y-m-d');
                    if($dateFilter!==''&&(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$dateFilter)||$dateFilter<$bookingMin||$dateFilter>$bookingMax)){$dateFilter='';$error='Select a date within the next 60 days.';}
                    $slots=p2AvailableSlots($account,$target?(int)$target['id']:0,$providerFilter,$dateFilter);
                }
            }
            if(in_array($tab,['home','records','medications'],true)){
                $result=p2PatientReleases($account,$tab==='medications'?'medication':($filter?:null),$tab==='home'?1:$recordPage);$releases=$result['items'];$moreRecords=$result['more'];
            }
            if(in_array($tab,['home','messages','activity'],true))$requests=p2Query("SELECT category,preferred_date,message,status,staff_response,created_at,responded_at FROM medx_portal_requests WHERE organization_id=? AND practice_id=? AND patient_id=? ORDER BY id DESC LIMIT 50",$scope)->fetchAll();
            if(in_array($tab,['home','billing'],true))$statements=p2Statements($account);
            if($tab==='insurance')$policies=p2Insurance($account);
            if($tab==='activity')$events=p2Events($account);
            if($tab==='profile')$profile=p2Query("SELECT first_name,last_name,date_of_birth,phone,email,address,city,state,zip_code,country FROM patients WHERE organization_id=? AND practice_id=? AND id=? AND status='active'",$scope)->fetch();
        }
    }catch(Throwable $ex){error_log('MEDX Portal 2 view: '.get_class($ex).' '.$ex->getCode());$error='Some information could not be loaded. Please contact your practice.';}
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?=pe($tabs[$tab])?> | MEDX Patient</title><link rel="stylesheet" href="<?=BASE_URL?>assets/css/patient-portal.css?v=43"></head><body class="<?=$valid?'p4-app':'p4-auth'?>">
<?php
$navIcons=['home'=>'⌂','appointments'=>'▣','records'=>'▤','medications'=>'✚','insurance'=>'◇','billing'=>'$','messages'=>'□','activity'=>'◔','card'=>'▱','profile'=>'○'];
$brand='<span class="p2-logo" aria-hidden="true">+</span><span><strong>MEDX<span>SOFT</span></strong><small>Patient portal</small></span>';
?>
<?php if($valid):?>
<aside class="p4-sidebar">
  <a href="<?=pe(p2Url('home'))?>" class="p2-brand"><?=$brand?></a>
  <div class="p4-practice"><span class="p4-practice-mark">+</span><div><small>Your practice</small><strong><?=pe($account['practice_name'])?></strong></div></div>
  <nav class="p2-nav" aria-label="Patient navigation">
    <?php foreach(['Care'=>['home','appointments','records','medications'],'Services'=>['insurance','billing','messages','activity'],'Account'=>['card','profile']] as $section=>$keys):?>
      <div class="p4-nav-group"><?=pe($section)?></div>
      <?php foreach($keys as $key):?><a href="<?=pe(p2Url($key))?>" <?=$tab===$key?'aria-current="page"':''?>><span class="p4-nav-icon" aria-hidden="true"><?=pe($navIcons[$key])?></span><span><?=pe($tabs[$key])?></span></a><?php endforeach;?>
    <?php endforeach;?>
  </nav>
  <div class="p4-sidebar-bottom"><a href="<?=pe(p2Url('messages'))?>">Contact the practice <span>↗</span></a><small>Non-urgent requests only</small></div>
</aside>
<?php endif;?>
<header class="p2-header">
<?php if($valid):?><div class="p4-breadcrumb"><span>My workspace</span><strong><?=pe($tabs[$tab])?></strong></div><?php else:?><a href="<?=pe(p2Url('home'))?>" class="p2-brand"><?=$brand?></a><?php endif;?>
<?php if($account):?><div class="p2-header-right"><?php if($valid):?><a class="p4-notification" href="<?=pe(p2Url('activity'))?>" aria-label="Notifications">◔</a><?php endif;?><div class="p4-avatar" aria-hidden="true"><?=pe(mb_substr($account['first_name'],0,1).mb_substr($account['last_name'],0,1))?></div><div class="p4-identity"><strong><?=pe($account['first_name'].' '.$account['last_name'])?></strong><small>Patient</small></div><form method="post"><?php portalToken();?><button class="p2-ghost" name="action" value="logout">Sign out</button></form></div><?php else:?><a class="p2-ghost" href="<?=BASE_URL?>portal/access.php?mode=registration">Create account</a><?php endif;?>
</header>
<main class="p2-main">
<div class="p2-notice">Local training portal · Synthetic data only · Not a channel for urgent or emergency care.</div>
<?php if($error):?><div class="p2-warning" role="alert"><?=pe($error)?></div><?php endif;if($notice):?><div class="p2-success" role="status"><?=pe($notice)?></div><?php endif;?>
<?php if(!$account):?>
<section class="p2-login"><div class="p2-hero"><div class="p2-kicker">YOUR HEALTH, IN ONE PLACE</div><h1>Manage your health with MEDX.</h1><p>Book appointments, view released health records and stay connected with your practice.</p><div class="p2-login-list"><span>✓ Self-service appointments</span><span>✓ Your released records</span><span>✓ Practice messages and statements</span></div></div><div class="p2-card"><h2>Patient sign in</h2><p>Use the personal credentials issued by your practice.</p><form method="post"><?php portalToken();?><input type="hidden" name="action" value="login"><label>Username<input name="login_name" maxlength="64" autocomplete="username" required></label><label>Password<input name="password" type="password" maxlength="72" autocomplete="current-password" required></label><button class="p2-primary">Sign in</button></form><p class="p2-muted">Contact your practice if you need help signing in.</p><div class="p3-login-links"><a href="<?=BASE_URL?>portal/access.php?mode=registration">Create account</a><a href="<?=BASE_URL?>portal/access.php?mode=recovery">Forgot password?</a><a href="<?=BASE_URL?>portal/access.php?mode=status">Check request status</a></div></div></section>
<?php elseif(!$valid):?>
<section class="p2-card p2-narrow"><h1>Set a new password</h1><p>Change your temporary password before viewing your account.</p><form method="post"><?php portalToken();?><input type="hidden" name="action" value="password"><label>Temporary password<input name="current_password" type="password" maxlength="72" autocomplete="current-password" required></label><label>New password (at least 12 characters)<input name="new_password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></label><label>Confirm password<input name="confirm_password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></label><button class="p2-primary">Save password</button></form></section>
<?php elseif($tab==='home'):?>
<section class="p4-welcome">
 <div><p class="p4-welcome-date"><?=pe((new DateTimeImmutable('now',new DateTimeZone($account['timezone'])))->format('l, F j'))?></p><h1>Hello, <?=pe($account['first_name'])?>.</h1><p>Manage your appointments and health information.</p></div>
 <a class="p2-primary" href="<?=pe(p2Url('appointments'))?>"><span aria-hidden="true">＋</span> Book appointment</a>
</section>
<div class="p4-dashboard">
 <section class="p4-next">
 <div class="p4-next-heading"><span class="p4-next-icon" aria-hidden="true">▣</span><h2>Your next visit</h2><?php if($upcoming):?><span class="p4-status"><?=pe(p2Label($upcoming[0]['status']))?></span><?php endif;?></div>
 <?php if($upcoming):$next=$upcoming[0];$nextDate=(new DateTimeImmutable($next['start_at'],new DateTimeZone('UTC')))->setTimezone(new DateTimeZone($next['practice_timezone']));?>
 <div class="p4-visit"><div class="p4-calendar"><span><?=pe($nextDate->format('M'))?></span><strong><?=pe($nextDate->format('d'))?></strong><small><?=pe($nextDate->format('D'))?></small></div><div class="p4-visit-info"><small><?=pe(p2Label($next['visit_type']))?></small><h3><?=pe($next['provider_name'])?></h3><p><?=pe($nextDate->format('g:i A T'))?> · <?=pe($next['facility_name']??$account['practice_name'])?></p></div></div>
 <div class="p4-next-actions"><a class="p4-next-btn" href="<?=pe(p2Url('appointments'))?>">Visit details</a><?php if(p2MutableAppointment($next)):?><a class="p4-next-secondary" href="<?=pe(p2Url('appointments',['reschedule'=>$next['id']]))?>">Reschedule</a><?php endif;?></div>
 <?php else:?><div class="p4-next-empty"><h3>No upcoming appointments</h3><p>Choose your doctor and find a time that suits you.</p><a class="p4-next-btn" href="<?=pe(p2Url('appointments'))?>">Find a time</a></div><?php endif;?>
 </section>
 <section class="p2-card p4-summary"><h2>Your care at a glance</h2>
 <?php foreach([['▣','Upcoming visits',count($upcoming),'appointments'],['▤','Recent released records',count($releases),'records'],['□','Open requests',count(array_filter($requests,fn($r)=>$r['status']==='open')),'messages'],['$','Released statements',count($statements),'billing']] as [$icon,$label,$count,$route]):?><a href="<?=pe(p2Url($route))?>" class="p4-count-row"><span class="p4-small-icon" aria-hidden="true"><?=pe($icon)?></span><span><?=pe($label)?></span><strong><?=$count?></strong><span class="p4-arrow">›</span></a><?php endforeach;?>
 </section>
 <section class="p2-card p4-health"><div class="p4-section-head"><h2>My health</h2><a class="p2-link" href="<?=pe(p2Url('records'))?>">View records →</a></div><div class="p4-health-links">
 <?php foreach([['▤','Health records','Visit notes, results and documents','records'],['✚','Medications','Released medication history','medications'],['◇','Insurance','Coverage on file','insurance'],['▱','Digital health card','Your personal patient ID','card']] as [$icon,$label,$desc,$route]):?><a href="<?=pe(p2Url($route))?>"><span class="p4-health-icon" aria-hidden="true"><?=pe($icon)?></span><span><strong><?=pe($label)?></strong><small><?=pe($desc)?></small></span><span class="p4-arrow">›</span></a><?php endforeach;?>
 </div></section>
 <section class="p2-card p4-support"><div class="p4-section-head"><h2>Contact & billing</h2></div><a href="<?=pe(p2Url('messages'))?>" class="p4-support-link"><span class="p4-health-icon" aria-hidden="true">□</span><span><strong>Message your practice</strong><small>Refills, records and non-urgent requests</small></span><span class="p4-arrow">›</span></a><a href="<?=pe(p2Url('billing'))?>" class="p4-support-link"><span class="p4-health-icon" aria-hidden="true">$</span><span><strong>Billing and statements</strong><small>Released statements and billing questions</small></span><span class="p4-arrow">›</span></a></section>
</div>
<?php elseif($tab==='appointments'):?>
<div class="p2-title"><h1>Appointments</h1><p>Choose a provider and date, or manage your upcoming visits.</p></div>
<section class="p2-card"><h2><?=$target?'Reschedule appointment':'Book an appointment'?></h2><?php if($target):?><p>Current: <?=pe(p2DateTime($target['start_at'],$target['practice_timezone']))?> · <?=pe($target['provider_name'])?></p><a href="<?=pe(p2Url('appointments'))?>" class="p2-link">Return to new booking</a><?php endif;?>
<form class="p4-book-filter" method="get" action="<?=BASE_URL?>portal/index.php"><input type="hidden" name="tab" value="appointments"><?php if($target):?><input type="hidden" name="reschedule" value="<?=(int)$target['id']?>"><?php endif;?><label>Provider<select name="provider"><option value="0">All providers</option><?php foreach($bookingProviders as $doctor):?><option value="<?=(int)$doctor['id']?>" <?=$providerFilter===(int)$doctor['id']?'selected':''?>><?=pe($doctor['provider_name'])?></option><?php endforeach;?></select></label><label>Preferred date <span class="p2-muted">(optional)</span><input type="date" name="date" min="<?=pe($bookingMin)?>" max="<?=pe($bookingMax)?>" value="<?=pe($dateFilter)?>"></label><button class="p2-ghost" type="submit">Find times</button></form>
<p class="p2-muted"><?=$dateFilter?'Showing selected date.':'Showing next 14 days. Choose a specific date up to 60 days ahead.'?> Times are in the practice timezone. <?php if($providerFilter):?><?php foreach($bookingProviders as $doctor):if((int)$doctor['id']===$providerFilter):?>Results for <strong><?=pe($doctor['provider_name'])?></strong>.<?php endif;endforeach;?><?php endif;?></p>
<?php if($slots):?><form id="p4-book-confirm" method="post"><?php portalToken();?><input type="hidden" name="action" value="<?=$target?'reschedule':'book'?>"><?php if($target):?><input type="hidden" name="appointment_id" value="<?=(int)$target['id']?>"><input type="hidden" name="expected_start" value="<?=pe($target['start_at'])?>"><?php endif;?>
<?php if($dateFilter!==''):?><fieldset class="p4-time-picker"><legend>Available appointment times</legend><div class="p4-time-grid"><?php foreach($slots as $s):?><label class="p4-time-choice"><input type="radio" name="slot_id" value="<?=pe($s['slot_key'])?>" required><span><strong><?=pe((new DateTimeImmutable($s['start_at'],new DateTimeZone('UTC')))->setTimezone(new DateTimeZone($s['practice_timezone']))->format('g:i A T'))?></strong><small><?=pe($s['provider_name'])?> · <?=pe(p2Label($s['visit_type']))?></small></span></label><?php endforeach;?></div></fieldset>
<?php else:?><label>Available provider and time<select name="slot_id" required><option value="">Select an available time</option><?php foreach($slots as $s):?><option value="<?=pe($s['slot_key'])?>"><?=pe($s['provider_name'].' · '.p2DateTime($s['start_at'],$s['practice_timezone']).' · '.p2Label($s['visit_type']))?></option><?php endforeach;?></select></label><?php endif;?>
<label>Reason (optional)<input name="reason" maxlength="255" placeholder="Brief scheduling reason"></label><button class="p2-primary"><?=$target?'Confirm new time':'Confirm booking'?></button></form>
<?php else:?><p class="p2-empty">No available times match your selection. Try another provider or date, or contact the practice.</p><a class="p2-ghost" href="<?=pe(p2Url('messages',['topic'=>'appointment']))?>">Request assistance</a><?php endif;?></section>
<section class="p2-card"><h2>Upcoming appointments</h2><?php if(!$upcoming):?><p class="p2-muted">No upcoming appointments.</p><?php endif;?>
<?php foreach($upcoming as $a):?><article class="p2-item"><div class="p2-row"><strong><?=pe(p2DateTime($a['start_at'],$a['practice_timezone']))?></strong><span class="p2-tag"><?=pe(p2Label($a['status']))?></span></div><p><?=pe($a['provider_name'])?> · <?=pe(p2Label($a['visit_type']))?> · <?=pe($a['facility_name']??'Practice location')?></p><small><?=pe($a['appointment_number'])?></small><?php if($a['visit_type']==='telehealth'):?><p>Virtual coordination: <?=pe(p2Label($a['telehealth_status']??'not_planned'))?>. Live video is not connected.</p><?php endif;?>
<?php if(p2MutableAppointment($a)):?><div class="p2-actions"><a class="p2-ghost" href="<?=pe(p2Url('appointments',['reschedule'=>$a['id']]))?>">Reschedule</a><details><summary>Cancel appointment</summary><form method="post"><?php portalToken();?><input type="hidden" name="action" value="cancel"><input type="hidden" name="appointment_id" value="<?=(int)$a['id']?>"><input type="hidden" name="expected_start" value="<?=pe($a['start_at'])?>"><label>Cancellation reason<input name="reason" maxlength="255" required></label><button class="p2-danger">Confirm cancellation</button></form></details></div><?php else:?><p class="p2-muted">For changes after check-in or virtual coordination, contact your practice.</p><?php endif;?></article><?php endforeach;?></section>
<section class="p2-card"><h2>Appointment history</h2><?php $past=array_filter($appts,fn($a)=>!in_array($a,$upcoming,true));foreach($past as $a):?><article class="p2-item"><div class="p2-row"><strong><?=pe(p2DateTime($a['start_at'],$a['practice_timezone']))?></strong><span class="p2-tag"><?=pe(p2Label($a['status']))?></span></div><p><?=pe($a['provider_name'])?> · <?=pe(p2Label($a['visit_type']))?></p></article><?php endforeach;if(!$past):?><p class="p2-muted">No appointment history.</p><?php endif;?></section>
<?php elseif(in_array($tab,['records','medications'],true)):?>
<div class="p2-title"><h1><?=$tab==='medications'?'Medication history':'My health records'?></h1><p>Only records explicitly approved for your account are shown. Unreleased, changed or revoked records are hidden.</p></div>
<?php if($tab==='medications'):?><section class="p2-card"><h2>Need a refill?</h2><p>Send a request to your practice. This does not create a prescription or transmit it to a pharmacy.</p><a class="p2-primary" href="<?=pe(p2Url('messages',['topic'=>'refill']))?>">Request refill</a></section><?php endif;?>
<?php if($tab==='records'):?><nav class="p2-tabs" aria-label="Record types"><a href="<?=pe(p2Url('records'))?>" <?=$filter===''?'aria-current="page"':''?>>All</a><?php foreach(p2Kinds() as $key=>$data):?><a href="<?=pe(p2Url('records',['kind'=>$key]))?>" <?=$filter===$key?'aria-current="page"':''?>><?=pe($data[0])?></a><?php endforeach;?></nav><?php endif;?>
<div class="p2-record-grid"><?php $shown=0;foreach($releases as $item):$r=$item['release'];$s=$item['snapshot'];if($tab==='records'&&$filter!==''&&$r['record_type']!==$filter)continue;$shown++;?><article class="p2-card"><div class="p2-row"><span class="p2-tag"><?=pe(p2Kinds()[$r['record_type']][0])?></span><small><?=pe($s['date']??'Undated')?></small></div><h2><?=pe($s['title'])?></h2><dl><?php foreach($s['fields'] as $label=>$value):if($value===null||$value==='')continue;?><dt><?=pe($label)?></dt><dd><?=nl2br(pe((string)$value))?></dd><?php endforeach;?></dl><?php if($r['record_type']==='document'):?><a class="p2-primary" href="<?=BASE_URL?>portal/document.php?release_id=<?=(int)$r['id']?>">Download approved document</a><?php endif;?><small class="p2-muted">Released <?=pe(p2DateTime($r['released_at'],$tz))?></small></article><?php endforeach;if(!$shown):?><div class="p2-card p2-empty">No released records in this view. Ask your practice to review your record request.</div><?php endif;?></div>
<div class="p2-actions" aria-label="Record pages"><?php if($recordPage>1):?><a class="p2-ghost" href="<?=pe(p2Url($tab,['kind'=>$filter,'page'=>$recordPage-1]))?>">Previous page</a><?php endif;if($moreRecords&&$recordPage<10000):?><a class="p2-ghost" href="<?=pe(p2Url($tab,['kind'=>$filter,'page'=>$recordPage+1]))?>">Next page</a><?php endif;?></div>
<a class="p2-link" href="<?=pe(p2Url('messages',['topic'=>'records']))?>">Request additional records →</a>
<?php elseif($tab==='insurance'):?>
<div class="p2-title"><h1>My insurance</h1><p>Insurance records on file. This is not real-time benefit verification.</p></div><div class="p2-grid"><?php foreach($policies as $i):?><article class="p2-card"><span class="p2-tag"><?=pe(p2Label($i['insurance_priority']))?> · <?=pe(p2Label($i['status']))?></span><h2><?=pe($i['payer_name'])?></h2><p><?=pe($i['plan_name']??'Plan not specified')?></p><dl><dt>Member ID (masked)</dt><dd>•••• <?=pe(substr($i['member_id'],-4))?></dd><dt>Effective date</dt><dd><?=pe($i['effective_date'])?></dd><dt>Termination date</dt><dd><?=pe($i['termination_date']??'Not recorded')?></dd></dl></article><?php endforeach;if(!$policies):?><section class="p2-card">No insurance records on file.</section><?php endif;?></div><a class="p2-ghost" href="<?=pe(p2Url('messages',['topic'=>'insurance']))?>">Request insurance update</a><a class="p2-link" href="<?=pe(p2Url('records',['kind'=>'document']))?>">View released insurance cards and documents →</a>
<?php elseif($tab==='billing'):?>
<div class="p2-title"><h1>My billing</h1><p>Released training statement snapshots. No real payments or live balance.</p></div><?php foreach($statements as $s):?><article class="p2-card"><div class="p2-row"><h2><?=pe($s['statement_number'])?></h2><span class="p2-tag">Released</span></div><p><?=pe($s['statement_date'])?></p><strong class="p2-total">$<?=number_format((int)$s['total_cents']/100,2)?></strong><?php foreach(json_decode($s['snapshot_json'],true)?:[] as $line):?><div class="p2-row p2-item"><span><?=pe($line['service_date'])?> · <?=pe($line['claim_number'])?></span><strong>$<?=number_format((int)$line['cents']/100,2)?></strong></div><?php endforeach;?></article><?php endforeach;if(!$statements):?><div class="p2-card p2-empty">No released statements.</div><?php endif;?><a class="p2-ghost" href="<?=pe(p2Url('messages',['topic'=>'billing']))?>">Ask a billing question</a>
<?php elseif($tab==='messages'):$topic=is_string($_GET['topic']??null)?$_GET['topic']:'administrative';?>
<div class="p2-title"><h1>Messages & requests</h1><p>Send non-urgent requests to the practice. Staff replies appear here; these do not automatically authorize treatment, refills, check-in or family access.</p></div>
<div class="p2-grid"><section class="p2-card"><h2>New request</h2><form method="post"><?php portalToken();?><input type="hidden" name="action" value="request"><label>Request type<select name="topic"><?php foreach(p2TopicOptions() as $k=>$v):?><option value="<?=pe($k)?>" <?=$topic===$k?'selected':''?>><?=pe($v)?></option><?php endforeach;?></select></label><label>Preferred appointment date (optional)<input name="preferred_date" type="date" min="<?=pe(portalToday($account))?>"></label><label>Message<textarea name="message" maxlength="1850" required placeholder="Describe your non-urgent request"></textarea></label><button class="p2-primary">Send request</button></form></section><section class="p2-card"><h2>My requests</h2><?php foreach($requests as $r):?><article class="p2-item"><div class="p2-row"><strong><?=pe(p2Label($r['category']))?></strong><span class="p2-tag"><?=pe(p2Label($r['status']))?></span></div><p><?=nl2br(pe($r['message']))?></p><small><?=pe(p2DateTime($r['created_at'],$tz))?></small><?php if($r['staff_response']):?><div class="p2-highlight"><strong>Practice reply</strong><p><?=nl2br(pe($r['staff_response']))?></p></div><?php endif;?></article><?php endforeach;if(!$requests):?><p class="p2-muted">No requests yet.</p><?php endif;?></section></div>
<?php elseif($tab==='activity'):?>
<div class="p2-title"><h1>Notifications & activity</h1><p>Appointment changes and request replies within the portal. No SMS or email delivery.</p></div><section class="p2-card"><h2>Appointment activity</h2><?php foreach($events as $ev):?><article class="p2-item"><strong>Appointment <?=pe(p2Label($ev['event_type']))?></strong><p><?=pe(p2DateTime($ev['new_start_at']??$ev['old_start_at'],$tz))?></p><small><?=pe(p2DateTime($ev['created_at'],$tz))?></small></article><?php endforeach;if(!$events):?><p>No booking activity.</p><?php endif;?></section><section class="p2-card"><h2>Practice replies</h2><?php $replied=0;foreach($requests as $r):if(!$r['staff_response'])continue;$replied++;?><article class="p2-item"><strong><?=pe(p2Label($r['category']))?></strong><p><?=nl2br(pe($r['staff_response']))?></p><a class="p2-link" href="<?=pe(p2Url('messages'))?>">View request →</a></article><?php endforeach;if(!$replied):?><p>No replies yet.</p><?php endif;?></section>
<?php elseif($tab==='card'):?>
<div class="p2-title"><h1>Digital health card</h1><p>Account identification only. Not a payment card or proof of insurance.</p></div><section class="p2-health-card"><div class="p2-row"><strong>MEDX SOFT</strong><span>Patient ID</span></div><h2><?=pe($account['first_name'].' '.$account['last_name'])?></h2><div class="p2-card-number"><?=pe($account['patient_number'])?></div><p><?=pe($account['practice_name'])?></p><small>TRAINING · NOT AN INSURANCE CARD</small></section><p class="p2-muted">Print this page using your browser's Print command.</p>
<?php elseif($tab==='profile'):?>
<div class="p2-title"><h1>My profile</h1><p>Your personal information as recorded by the practice. Request corrections instead of directly changing the medical record.</p></div><div class="p2-grid"><section class="p2-card"><h2>Personal details</h2><dl><?php foreach(['first_name'=>'First name','last_name'=>'Last name','date_of_birth'=>'Date of birth','phone'=>'Phone','email'=>'Email','address'=>'Address','city'=>'City','state'=>'State','zip_code'=>'Postal code','country'=>'Country'] as $key=>$label):?><dt><?=pe($label)?></dt><dd><?=pe($profile[$key]??'—')?></dd><?php endforeach;?></dl><a class="p2-ghost" href="<?=pe(p2Url('messages',['topic'=>'profile']))?>">Request correction</a></section><section class="p2-card"><h2>Account security</h2><form method="post"><?php portalToken();?><input type="hidden" name="action" value="password"><label>Current password<input name="current_password" type="password" maxlength="72" autocomplete="current-password" required></label><label>New password<input name="new_password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></label><label>Confirm password<input name="confirm_password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></label><button class="p2-primary">Change password</button></form></section></div>
<?php endif;?>
</main><footer>MEDX Patient Portal · Local training environment</footer><script nonce="<?=pe($portalScriptNonce)?>">
(function(){
 const filter=document.querySelector('.p4-book-filter');
 if(!filter)return;
 function refresh(){
   const booking=document.getElementById('p4-book-confirm');
   if(booking)booking.querySelectorAll('button,input,select').forEach(el=>el.disabled=true);
   if(filter.reportValidity())filter.requestSubmit();
 }
 filter.querySelector('[name="provider"]').addEventListener('change',refresh);
 filter.querySelector('[name="date"]').addEventListener('change',refresh);
})();
</script></body></html>
