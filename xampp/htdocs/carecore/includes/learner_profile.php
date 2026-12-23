<?php
// Shared learner profile for Owner (1) and Principal (2).
// Class placement and transfers live here, not on the classes page.
if((int)$_SESSION['user_role']===1){$pageTitle='Learner Profile';$activeMenu='dashboard';
 require_once __DIR__.'/dashboard_header.php';$base='/carecore/owner';}
else{$pageTitle='Learner Profile';$activeMenu='dashboard';
 require_once __DIR__.'/principal_header.php';$base='/carecore/principal';}
require_once __DIR__.'/classes_schema.php';ensureClassesSchema($pdo);
$learnerId=(int)($_GET['id']??$_POST['learner_id']??0);
$s=$pdo->prepare("SELECT * FROM learners WHERE id=? AND deleted_at IS NULL");$s->execute([$learnerId]);
$learner=$s->fetch();$msg=null;$err=null;
if(!$learner){echo '<div class="alert alert-warning">Learner not found.</div>';
 require_once __DIR__.'/dashboard_footer.php';return;}
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='manage_class'){
 try{
  $classId=(int)$_POST['class_id'];$start=$_POST['start_date']?:date('Y-m-d');
  $s=$pdo->prepare("SELECT * FROM classes WHERE id=? AND status='active'");$s->execute([$classId]);
  $class=$s->fetch();if(!$class)throw new Exception('Choose an active class.');
  $current=currentAllocation($pdo,$learnerId);
  if($current&&(int)$current['class_id']===$classId)throw new Exception('This learner is already in that class.');
  if($class['capacity']){
   $s=$pdo->prepare("SELECT COUNT(*) FROM class_allocations WHERE class_id=? AND end_date IS NULL");
   $s->execute([$classId]);
   if((int)$s->fetchColumn()>=(int)$class['capacity'])
    throw new Exception($class['name'].' is full ('.$class['capacity'].' places). Increase capacity or choose another class.');
  }
  $pdo->beginTransaction();
  if($current)$pdo->prepare("UPDATE class_allocations SET end_date=?,end_reason='Transferred' WHERE id=?")
   ->execute([date('Y-m-d',strtotime($start.' -1 day')),$current['id']]);
  $pdo->prepare("INSERT INTO class_allocations(learner_id,class_id,start_date,allocated_by)VALUES(?,?,?,?)")
   ->execute([$learnerId,$classId,$start,$_SESSION['user_id']]);
  $pdo->commit();
  $verb=$current?'transferred':'placed';
  audit($pdo,'learner_'.$verb,'learner',$learnerId,
   displayName($learner['name'],$learner['surname']).' '.$verb.' '.($current?'from '.$current['class_name'].' ':'').'to '.$class['name']);
  $s=$pdo->prepare("SELECT user_id FROM learner_caregivers WHERE learner_id=? AND status='approved'");
  $s->execute([$learnerId]);
  foreach($s->fetchAll() as $r)notifyUser($pdo,(int)$r['user_id'],'Class allocation',
   displayName($learner['name'],$learner['surname']).' has been '.$verb.' in '.$class['name'].'.',
   '/carecore/parent/children?id='.$learnerId);
  if($class['class_teacher_id'])notifyUser($pdo,(int)$class['class_teacher_id'],'New learner in your class',
   displayName($learner['name'],$learner['surname']).' joins '.$class['name'].' from '.$start.'.','/carecore/teacher/classes');
  $msg=displayName($learner['name'],$learner['surname']).' '.$verb.' in '.$class['name'].'. Caregivers and teacher notified.';
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$err=$e->getMessage();}
}
$current=currentAllocation($pdo,$learnerId);
$s=$pdo->prepare("SELECT u.name,u.surname,lc.relationship FROM learner_caregivers lc
 JOIN users u ON u.id=lc.user_id WHERE lc.learner_id=? AND lc.status='approved'");
$s->execute([$learnerId]);$caregivers=$s->fetchAll();
$s=$pdo->prepare("SELECT a.*,c.name class_name,c.age_group,u.name alloc_name,u.surname alloc_surname
 FROM class_allocations a JOIN classes c ON c.id=a.class_id
 LEFT JOIN users u ON u.id=a.allocated_by WHERE a.learner_id=? ORDER BY a.start_date DESC,a.id DESC");
$s->execute([$learnerId]);$history=$s->fetchAll();
$classes=$pdo->query("SELECT c.*,(SELECT COUNT(*) FROM class_allocations a WHERE a.class_id=c.id AND a.end_date IS NULL) enrolled
 FROM classes c WHERE c.status='active' ORDER BY c.academic_year DESC,c.age_group,c.name")->fetchAll();
?>
<?php if($msg):?><div class="alert alert-success"><?=e($msg)?></div><?php endif;?>
<?php if($err):?><div class="alert alert-danger"><?=e($err)?></div><?php endif;?>
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
<div><h1 class="h3 fw-bold mb-1"><?=e(displayName($learner['name'],$learner['surname']))?></h1>
<div class="text-muted"><?=e(ucfirst($learner['enrolment_status']))?>
<?php if($learner['date_of_birth']):?> &middot; Born <?=e($learner['date_of_birth'])?><?php endif;?>
<?php if($learner['admission_date']):?> &middot; Admitted <?=e($learner['admission_date'])?><?php endif;?></div></div>
<?php if($current):?><span class="badge bg-success fs-6"><?=e($current['class_name'])?></span>
<?php else:?><span class="badge bg-warning text-dark fs-6">Not in a class yet</span><?php endif;?></div>
<div class="row g-3">
<div class="col-lg-5"><div class="card p-4 h-100"><h2 class="h5 fw-bold">Caregivers</h2>
<?php if(!$caregivers):?><p class="text-muted mb-0">No approved caregivers linked.</p><?php endif;?>
<?php foreach($caregivers as $c):?><div class="border-bottom py-2">
<strong><?=e(displayName($c['name'],$c['surname']))?></strong>
<span class="text-muted"><?=e(ucfirst($c['relationship']??''))?></span></div><?php endforeach;?>
<?php if($learner['allergies']||$learner['medical_conditions']):?>
<h2 class="h5 fw-bold mt-4">Medical notes</h2>
<?php if($learner['allergies']):?><div><strong>Allergies:</strong> <?=e($learner['allergies'])?></div><?php endif;?>
<?php if($learner['medical_conditions']):?><div><strong>Conditions:</strong> <?=e($learner['medical_conditions'])?></div><?php endif;?>
<?php endif;?></div></div>
<div class="col-lg-7"><div class="card p-4 mb-3">
<h2 class="h5 fw-bold"><?=$current?'Transfer to another class':'Place in a class'?></h2>
<?php if($current):?><p class="text-muted">Currently in <strong><?=e($current['class_name'])?></strong>
<?=e($current['age_group']?'('.$current['age_group'].')':'')?> since <?=e($current['start_date'])?>.
Transferring closes this allocation the day before the new start date, history is kept.</p>
<?php else:?><p class="text-muted">This learner was admitted but never placed. Choose a class below and they are sorted.</p><?php endif;?>
<form method="post" class="row g-2"><input type="hidden" name="action" value="manage_class">
<input type="hidden" name="learner_id" value="<?=$learnerId?>">
<div class="col-md-7"><label class="form-label">Class</label>
<select name="class_id" class="form-select" required><option value="">Choose a class...</option>
<?php foreach($classes as $c):$full=$c['capacity']&&$c['enrolled']>=$c['capacity'];?>
<option value="<?=$c['id']?>" <?=$full||($current&&(int)$current['class_id']===(int)$c['id'])?'disabled':''?>>
<?=e($c['name'])?><?=e($c['age_group']?' ('.$c['age_group'].')':'')?> &middot; <?=$c['enrolled']?><?=$c['capacity']?'/'.$c['capacity']:''?> enrolled<?=$full?' &middot; FULL':''?><?=$current&&(int)$current['class_id']===(int)$c['id']?' &middot; current class':''?></option>
<?php endforeach;?></select></div>
<div class="col-md-3"><label class="form-label">Start date</label>
<input type="date" name="start_date" class="form-control" value="<?=date('Y-m-d')?>"></div>
<div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary w-100"><?=$current?'Transfer':'Place'?></button></div>
</form></div>
<div class="card p-4"><h2 class="h5 fw-bold">Class history</h2>
<?php if(!$history):?><p class="text-muted mb-0">No class allocations yet.</p><?php endif;?>
<?php foreach($history as $h):?><div class="border-bottom py-2 d-flex justify-content-between flex-wrap gap-2">
<div><strong><?=e($h['class_name'])?></strong> <span class="text-muted"><?=e($h['age_group']??'')?></span>
<div class="text-muted small"><?=e($h['start_date'])?> to <?=e($h['end_date']??'present')?>
<?php if($h['end_reason']):?> &middot; <?=e($h['end_reason'])?><?php endif;?>
<?php if($h['alloc_name']):?> &middot; by <?=e(displayName($h['alloc_name'],$h['alloc_surname']))?><?php endif;?></div></div>
<?php if(!$h['end_date']):?><span class="badge bg-success align-self-center">Current</span><?php endif;?>
</div><?php endforeach;?></div></div></div>
<?php require_once __DIR__.'/dashboard_footer.php';
