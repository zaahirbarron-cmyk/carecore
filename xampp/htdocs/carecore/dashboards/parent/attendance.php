<?php $pageTitle='Attendance';$activeMenu='attendance';
require_once __DIR__.'/../../includes/parent_header.php';
require_once __DIR__.'/../../includes/attendance_schema.php';ensureAttendanceSchema($pdo);
$uid=(int)$_SESSION['user_id'];$msg=null;$err=null;
$children=array_filter(linkedChildren($pdo,$uid),fn($c)=>!empty($c['can_view_attendance']));
$noticeTypes=['absent'=>'Absent','sick'=>'Sick','late'=>'Will be late','early_collection'=>'Early collection'];
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(($_POST['action']??'')==='report'){
  $child=childAccess($pdo,$uid,(int)$_POST['learner_id']);
  $date=$_POST['notice_date']??'';$type=$_POST['type']??'';
  if(!$child||empty($child['can_submit_absence']))$err='You do not have permission to report for that child.';
  elseif(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||$date<date('Y-m-d'))$err='Choose today or a future date.';
  elseif(!isset($noticeTypes[$type]))$err='Choose what you are reporting.';
  else{
   $pdo->prepare("INSERT INTO attendance_notices(learner_id,notice_date,type,note,reported_by,status)VALUES(?,?,?,?,?,'pending')
    ON DUPLICATE KEY UPDATE type=VALUES(type),note=VALUES(note),status='pending'")
    ->execute([$child['id'],$date,$type,trim($_POST['note']??'')?:null,$uid]);
   audit($pdo,'attendance_notice_reported','learner',(int)$child['id'],$type.' '.$date);
   $msg='Thank you. The class teacher will see your notice on the register for '.$date.'.';
  }
 }
 if(($_POST['action']??'')==='cancel'){
  $pdo->prepare("UPDATE attendance_notices SET status='cancelled' WHERE id=? AND reported_by=?")->execute([(int)$_POST['id'],$uid]);
  audit($pdo,'attendance_notice_cancelled','attendance_notice',(int)$_POST['id']);$msg='Notice cancelled.';
 }
}
$month=$_GET['month']??date('Y-m');if(!preg_match('/^\d{4}-\d{2}$/',$month))$month=date('Y-m');
$first=$month.'-01';$last=$month.'-'.date('t',strtotime($first));
$labels=['present'=>['Present','success'],'absent'=>['Absent','danger'],'late'=>['Late','warning'],'sick'=>['Sick','info']];
?>
<?php if($msg):?><div class="alert alert-success"><?=e($msg)?></div><?php endif;?>
<?php if($err):?><div class="alert alert-danger"><?=e($err)?></div><?php endif;?>
<?php if(!$children):?><div class="card p-4"><h2 class="h5 fw-bold">No attendance to show</h2>
<p class="text-muted mb-0">Attendance appears here once a child is linked to you with attendance permission. If you believe this should already be set up, ask the Principal.</p></div><?php endif;?>
<?php foreach($children as $c):
 $s=$pdo->prepare("SELECT a.attendance_date,a.status,a.left_early,cl.name class_name FROM attendance_records a JOIN classes cl ON cl.id=a.class_id WHERE a.learner_id=? AND a.attendance_date BETWEEN ? AND ? ORDER BY a.attendance_date");
 $s->execute([$c['id'],$first,$last]);$recs=$s->fetchAll();
 $s=$pdo->prepare("SELECT MIN(start_date) s,MAX(COALESCE(end_date,'9999-12-31')) e FROM class_allocations WHERE learner_id=? AND start_date<=? AND (end_date IS NULL OR end_date>=?)");
 $s->execute([$c['id'],$last,$first]);$alloc=$s->fetch();
 $enrolled=0;$upto=min($last,date('Y-m-d'));
 if($alloc&&$alloc['s']){for($d=max($first,$alloc['s']);$d<=$upto&&$d<=$alloc['e'];$d=date('Y-m-d',strtotime($d.' +1 day')))if((int)date('N',strtotime($d))<6)$enrolled++;}
 $attended=count(array_filter($recs,fn($r)=>in_array($r['status'],['present','late'],true)));
 $pct=$enrolled?round($attended/$enrolled*100):null;
 $s=$pdo->prepare("SELECT * FROM attendance_notices WHERE learner_id=? AND notice_date>=? AND status<>'cancelled' ORDER BY notice_date");
 $s->execute([$c['id'],date('Y-m-d')]);$myNotices=$s->fetchAll();
?>
<div class="card p-4 mb-4">
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
<h2 class="h5 fw-bold mb-0"><?=e(displayName($c['name'],$c['surname']))?></h2>
<form method="get" class="d-flex gap-2"><input type="month" name="month" class="form-control" value="<?=$month?>" onchange="this.form.submit()"></form></div>
<p class="text-muted mt-2"><?php if($pct===null):?>No school days recorded yet in <?=e(date('F Y',strtotime($first)))?>.
<?php else:?><strong><?=$attended?> of <?=$enrolled?> school days attended (<?=$pct?>%)</strong> in <?=e(date('F Y',strtotime($first)))?>, counted only from when <?=e(displayName($c['name']))?> joined the class.<?php endif;?></p>
<?php if(!$recs):?><p class="text-muted">No register entries this month yet.</p><?php endif;?>
<?php foreach(array_reverse($recs) as $r):[$label,$cls]=$labels[$r['status']]??[ucfirst($r['status']),'secondary'];?>
<div class="d-flex justify-content-between border-bottom py-2">
<span><?=e(date('D d M',strtotime($r['attendance_date'])))?> <span class="text-muted small"><?=e($r['class_name'])?></span></span>
<span><span class="badge bg-<?=$cls?><?=$cls==='warning'||$cls==='info'?' text-dark':''?>"><?=$label?></span>
<?php if($r['left_early']):?><span class="badge bg-dark">Left early</span><?php endif;?></span></div>
<?php endforeach;?>
<?php if($myNotices):?><h3 class="h6 fw-bold mt-4">Your upcoming notices</h3>
<?php foreach($myNotices as $n):?><div class="d-flex justify-content-between border-bottom py-2">
<span><strong><?=e($noticeTypes[$n['type']]??$n['type'])?></strong> on <?=e($n['notice_date'])?>
<span class="text-muted small"><?=e($n['note']?:'')?></span></span>
<?php if((int)$n['reported_by']===$uid):?><form method="post"><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?=$n['id']?>">
<button class="btn btn-sm btn-outline-danger">Cancel</button></form><?php endif;?></div><?php endforeach;?><?php endif;?>
<?php if(!empty($c['can_submit_absence'])):?>
<h3 class="h6 fw-bold mt-4">Tell us in advance</h3>
<form method="post" class="row g-2"><input type="hidden" name="action" value="report"><input type="hidden" name="learner_id" value="<?=$c['id']?>">
<div class="col-md-3"><input type="date" name="notice_date" class="form-control" value="<?=date('Y-m-d')?>" min="<?=date('Y-m-d')?>" required></div>
<div class="col-md-3"><select name="type" class="form-select"><?php foreach($noticeTypes as $k=>$v):?><option value="<?=$k?>"><?=$v?></option><?php endforeach;?></select></div>
<div class="col-md-4"><input name="note" class="form-control" maxlength="500" placeholder="Note, e.g. Granny collects at 12"></div>
<div class="col-md-2"><button class="btn btn-primary w-100">Send notice</button></div></form>
<p class="text-muted small mt-2 mb-0">The teacher sees this on the register. If you told us, you will not get an absent alert.</p>
<?php endif;?>
</div>
<?php endforeach;?>
<?php require_once __DIR__.'/../../includes/parent_footer.php';
