<?php $pageTitle='Attendance';$activeMenu='attendance';
require_once dirname(__DIR__,4).'/carecore/core/bootstrap.php';
if(empty($_SESSION['user_id'])||!in_array((int)$_SESSION['user_role'],[1,2,3],true)){header('Location: /carecore/login');exit;}
$role=(int)$_SESSION['user_role'];
require_once __DIR__.'/../../includes/attendance_schema.php';ensureAttendanceSchema($pdo);
if(!userCan($pdo,'attendance.mark')){http_response_code(403);die('Access denied.');}
require_once __DIR__.'/../../includes/'.($role===1?'dashboard_header.php':($role===2?'principal_header.php':'teacher_header.php'));
$base=$role===1?'/carecore/owner/attendance':($role===2?'/carecore/principal/attendance':'/carecore/teacher/attendance');
$msg=null;$err=null;
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='cutoff'&&$role!==3){
 $ct=preg_match('/^\d{2}:\d{2}$/',$_POST['cutoff']??'')?$_POST['cutoff']:'09:00';
 $pdo->prepare("INSERT INTO system_settings(setting_key,setting_value)VALUES('attendance_alert_time',?)ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")->execute([$ct]);
 audit($pdo,'attendance_alert_time_set','setting',null,$ct);$msg='Absent alert cut-off set to '.$ct.'.';}$date=$_GET['date']??date('Y-m-d');
if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date))$date=date('Y-m-d');
$classes=attendanceClasses($pdo);
$sel=null;foreach($classes as $c)if((int)$c['id']===(int)($_GET['class']??0))$sel=$c;
if(!empty($_GET['class'])&&!$sel){http_response_code(403);die('That class register is not available to you.');}
$statuses=['present'=>'Present','absent'=>'Absent','late'=>'Late','sick'=>'Sick'];
if($_SERVER['REQUEST_METHOD']==='POST'&&$sel){
 $date=$_POST['date']??$date;$submit=($_POST['action']??'')==='submit';
 $roster=attendanceRoster($pdo,(int)$sel['id'],$date);
 $s=$pdo->prepare("SELECT * FROM attendance_registers WHERE class_id=? AND register_date=?");$s->execute([$sel['id'],$date]);$reg=$s->fetch();
 if($role===3&&$reg&&$reg['status']==='submitted'&&$date<date('Y-m-d'))$err='This register was submitted for a past day. Ask the Principal to correct it.';
 else{
  $posted=$_POST['status']??[];$early=$_POST['left_early']??[];$unmarked=0;
  foreach($roster as $l){$v=$posted[$l['id']]??'';if(!isset($statuses[$v]))$unmarked++;}
  if($submit&&$unmarked)$err='Cannot submit: '.$unmarked.' learner(s) still unmarked. Blank never counts as absent, mark each child explicitly or save a draft.';
  else{
   $pdo->prepare("INSERT INTO attendance_registers(class_id,register_date,status,submitted_by,submitted_at)VALUES(?,?,?,?,?)
    ON DUPLICATE KEY UPDATE status=VALUES(status),submitted_by=VALUES(submitted_by),submitted_at=VALUES(submitted_at)")
    ->execute([$sel['id'],$date,$submit?'submitted':'draft',$submit?$_SESSION['user_id']:null,$submit?date('Y-m-d H:i:s'):null]);
   $s=$pdo->prepare("SELECT id FROM attendance_registers WHERE class_id=? AND register_date=?");$s->execute([$sel['id'],$date]);$regId=(int)$s->fetchColumn();
   $changes=[];
   foreach($roster as $l){$v=$posted[$l['id']]??'';
    // Left early is a modifier, not a status: only true alongside present/late
    $le=(in_array($v,['present','late'],true)&&!empty($early[$l['id']]))?1:0;
    if(isset($statuses[$v])){
     $old=($l['att_status']?:'unmarked').(!empty($l['att_left_early'])?'+left_early':'');
     $new=$v.($le?'+left_early':'');
     if($old!==$new)$changes[]=displayName($l['name'],$l['surname']).': '.$old.' -> '.$new;
     $pdo->prepare("INSERT INTO attendance_records(register_id,learner_id,class_id,attendance_date,status,left_early,marked_by)VALUES(?,?,?,?,?,?,?)
      ON DUPLICATE KEY UPDATE register_id=VALUES(register_id),class_id=VALUES(class_id),status=VALUES(status),left_early=VALUES(left_early),marked_by=VALUES(marked_by)")
      ->execute([$regId,$l['id'],$sel['id'],$date,$v,$le,$_SESSION['user_id']]);
    }else{
     if($l['att_status'])$changes[]=displayName($l['name'],$l['surname']).': '.$l['att_status'].' -> unmarked';
     $pdo->prepare("DELETE FROM attendance_records WHERE learner_id=? AND attendance_date=? AND class_id=?")->execute([$l['id'],$date,$sel['id']]);
    }}
   $alerts=$submit?attendanceSendAlerts($pdo,$sel,$date,$roster,$posted,$early):0;
   audit($pdo,$submit?'attendance_submitted':'attendance_draft_saved','class',(int)$sel['id'],$sel['name'].' '.$date.($changes?'; '.implode('; ',$changes):'; no changes'));
   $msg=$submit?'Register submitted for '.$sel['name'].' on '.$date.($alerts?'. '.$alerts.' parent alert(s) sent for exceptions.':'.'):'Draft saved. '.$unmarked.' learner(s) still unmarked, blank does not count as absent.';
  }}}
if($sel){
 $roster=attendanceRoster($pdo,(int)$sel['id'],$date);
 $s=$pdo->prepare("SELECT r.*,u.name,u.surname FROM attendance_registers r LEFT JOIN users u ON u.id=r.submitted_by WHERE r.class_id=? AND r.register_date=?");
 $s->execute([$sel['id'],$date]);$reg=$s->fetch()?:null;
 $counts=array_count_values(array_filter(array_column($roster,'att_status')));
 $leftEarly=count(array_filter($roster,fn($x)=>!empty($x['att_left_early'])));
 $locked=$role===3&&$reg&&$reg['status']==='submitted'&&$date<date('Y-m-d');
 $notices=attendanceNoticesFor($pdo,$date);
}
?>
<?php if($msg):?><div class="alert alert-success"><?=e($msg)?></div><?php endif;?>
<?php if($err):?><div class="alert alert-danger"><?=e($err)?></div><?php endif;?>
<?php if(!$sel):?>
<form class="card p-3 mb-3"><div class="row g-2 align-items-end">
<div class="col-md-4"><label class="form-label">Register date</label><input type="date" name="date" class="form-control" value="<?=$date?>"></div>
<div class="col-md-2"><button class="btn btn-primary w-100">View</button></div>
<div class="col-md-6 text-muted small">Blank means not marked yet, never absent. Absent is always marked explicitly.</div></div></form>
<?php if($role!==3):?><form method="post" class="card p-3 mb-3"><div class="row g-2 align-items-end">
<div class="col-md-4"><label class="form-label">Absent alert cut-off time</label>
<input type="time" name="cutoff" class="form-control" value="<?=e(getSetting($pdo,'attendance_alert_time','09:00'))?>"></div>
<div class="col-md-2"><button name="action" value="cutoff" class="btn btn-outline-primary w-100">Save</button></div>
<div class="col-md-6 text-muted small">Parents are alerted about an unaccounted absence only when a register is submitted at or after this time. Sick and left-early alerts go immediately. If a parent reported it in advance, no alert is sent.</div>
</div></form><?php endif;?>
<?php if(!$classes):?><div class="card p-4"><h2 class="h5 fw-bold">No classes available</h2><p class="text-muted mb-0"><?=$role===3?'When the Principal assigns you to a class, its register appears here.':'Create a class first, then its register appears here.'?></p></div><?php endif;?>
<div class="row g-3"><?php foreach($classes as $c):
 $r=attendanceRoster($pdo,(int)$c['id'],$date);
 $marked=count(array_filter(array_column($r,'att_status')));$present=count(array_filter($r,fn($x)=>in_array($x['att_status'],['present','late'],true)));
 $s=$pdo->prepare("SELECT status FROM attendance_registers WHERE class_id=? AND register_date=?");$s->execute([$c['id'],$date]);$rs=$s->fetchColumn();?>
<div class="col-md-6 col-xl-4"><div class="card p-4 h-100">
<div class="d-flex justify-content-between"><h2 class="h5 fw-bold mb-1"><?=e($c['name'])?></h2>
<span class="badge <?=$rs==='submitted'?'bg-success':($rs==='draft'?'bg-warning text-dark':'bg-secondary')?>"><?=$rs?ucfirst($rs):'Not started'?></span></div>
<p class="text-muted"><?=e($c['age_group']?:'')?> &middot; Teacher: <?=e($c['teacher_name']?displayName($c['teacher_name'],$c['teacher_surname']):'Not assigned')?><br>
<strong><?=$present?> present</strong> &middot; <?=$marked?>/<?=count($r)?> marked on <?=e($date)?></p>
<div class="d-flex gap-2 mt-auto"><a class="btn btn-primary" href="<?=$base?>?class=<?=$c['id']?>&date=<?=$date?>">Open register</a>
<a class="btn btn-outline-secondary" href="<?=$base?>-pdf?class=<?=$c['id']?>&month=<?=substr($date,0,7)?>">Monthly PDF</a></div>
</div></div><?php endforeach;?></div>
<?php else:?>
<a href="<?=$base?>?date=<?=$date?>" class="btn btn-outline-secondary btn-sm mb-3">&larr; All classes</a>
<div class="card p-4">
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
<div><h2 class="h5 fw-bold mb-1"><?=e($sel['name'])?> register</h2>
<div class="text-muted small">Teacher: <?=e($sel['teacher_name']?displayName($sel['teacher_name'],$sel['teacher_surname']):'Not assigned')?>
<?php if($reg):?> &middot; <?=ucfirst($reg['status'])?><?=$reg['submitted_at']?' by '.e(displayName($reg['name'],$reg['surname'])).' at '.e($reg['submitted_at']):''?><?php endif;?></div></div>
<form method="get" class="d-flex gap-2"><input type="hidden" name="class" value="<?=$sel['id']?>">
<input type="date" name="date" class="form-control" value="<?=$date?>" onchange="this.form.submit()"></form></div>
<div class="d-flex flex-wrap gap-2 my-3">
<span class="badge bg-success"><?=$counts['present']??0?> present</span>
<span class="badge bg-danger"><?=$counts['absent']??0?> absent</span>
<span class="badge bg-warning text-dark"><?=$counts['late']??0?> late</span>
<span class="badge bg-info text-dark"><?=$counts['sick']??0?> sick</span>
<span class="badge bg-dark"><?=$leftEarly?> left early</span>
<span class="badge bg-secondary"><?=count($roster)-array_sum($counts)?> unmarked</span>
<a class="btn btn-sm btn-outline-secondary ms-auto" href="<?=$base?>-pdf?class=<?=$sel['id']?>&month=<?=substr($date,0,7)?>">Monthly PDF</a></div>
<?php if($locked):?><div class="alert alert-secondary">Submitted register for a past day. Principal or Owner can correct it.</div><?php endif;?>
<?php if(!$roster):?><p class="text-muted mb-0">No learners were allocated to this class on <?=e($date)?>. Learners appear from their allocation start date, so late joiners are never marked absent before they arrived.</p>
<?php else:?>
<form method="post"><input type="hidden" name="date" value="<?=$date?>">
<div class="mb-3"><button type="button" class="btn btn-outline-success btn-sm" onclick="document.querySelectorAll('input[value=present]').forEach(r=>r.checked=true)" <?=$locked?'disabled':''?>>Mark all present</button>
<span class="text-muted small ms-2">Then change only the exceptions. Leave blank if not marked yet.</span></div>
<?php foreach($roster as $l):?>
<div class="d-flex flex-wrap justify-content-between align-items-center border-bottom py-2 gap-2">
<div><strong><?=e(displayName($l['name'],$l['surname']))?></strong>
<?php foreach($notices[(int)$l['id']]??[] as $n):?><div><span class="badge bg-info text-dark">Parent notice: <?=e(ucfirst(str_replace('_',' ',$n['type'])))?></span>
<span class="text-muted small"><?=e($n['note']?:'')?> (<?=e(displayName($n['name'],$n['surname']))?>)</span></div><?php endforeach;?>
<span class="text-muted small"><?=ageYears($l['date_of_birth'])?><?php if($l['marked_name']):?> &middot; marked by <?=e(displayName($l['marked_name'],$l['marked_surname']))?><?php endif;?></span></div>
<div class="btn-group" role="group">
<input type="radio" class="btn-check" name="status[<?=$l['id']?>]" value="" id="s<?=$l['id']?>_none" <?=$l['att_status']?'':'checked'?> <?=$locked?'disabled':''?>>
<label class="btn btn-outline-secondary" for="s<?=$l['id']?>_none" title="Unmarked">&#8212;</label>
<?php foreach($statuses as $k=>$v):$cls=$k==='present'?'success':($k==='absent'?'danger':($k==='late'?'warning':($k==='sick'?'info':'secondary')));?>
<input type="radio" class="btn-check" name="status[<?=$l['id']?>]" value="<?=$k?>" id="s<?=$l['id']?>_<?=$k?>" <?=$l['att_status']===$k?'checked':''?> <?=$locked?'disabled':''?>>
<label class="btn btn-outline-<?=$cls?>" for="s<?=$l['id']?>_<?=$k?>"><?=$k==='present'?'&#10003; Present':$v?></label>
<?php endforeach;?></div>
<div class="form-check form-switch ms-2">
<input class="form-check-input early-toggle" type="checkbox" name="left_early[<?=$l['id']?>]" value="1" id="e<?=$l['id']?>"
 data-learner="<?=$l['id']?>" <?=!empty($l['att_left_early'])?'checked':''?> <?=($locked||!in_array($l['att_status'],['present','late'],true))?'disabled':''?>>
<label class="form-check-label small" for="e<?=$l['id']?>">Left early</label></div>
</div>
<?php endforeach;?>
<?php if(!$locked):?><div class="d-flex gap-2 mt-3">
<button name="action" value="draft" class="btn btn-outline-primary">Save draft</button>
<button name="action" value="submit" class="btn btn-primary px-4">Submit register</button></div><?php endif;?>
</form>
<script>
document.querySelectorAll('input[type=radio][name^="status"]').forEach(r=>r.addEventListener('change',()=>{
 const id=r.name.match(/\[(\d+)\]/)[1],t=document.querySelector('.early-toggle[data-learner="'+id+'"]');
 if(!t)return;const ok=['present','late'].includes(r.value);
 t.disabled=!ok;if(!ok)t.checked=false;
}));
</script>
<?php endif;?></div>
<?php endif;?>
<?php require_once __DIR__.'/../../includes/'.($role===1?'dashboard_footer.php':($role===2?'principal_footer.php':'teacher_footer.php'));
