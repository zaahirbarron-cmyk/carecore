<?php $pageTitle='My Children';$activeMenu='children';require_once __DIR__.'/../../includes/parent_header.php';require_once __DIR__.'/../../includes/parent_schema.php';
ensureParentSchema($pdo);require_once __DIR__.'/../../includes/classes_schema.php';ensureClassesSchema($pdo);
$children=linkedChildren($pdo,(int)$_SESSION['user_id']);
foreach($children as &$ch){
 $s=$pdo->prepare("SELECT cl.name class_name,cl.academic_year,cl.age_group,t.name teacher_name,t.surname teacher_surname,a.start_date
  FROM class_allocations a JOIN classes cl ON cl.id=a.class_id LEFT JOIN users t ON t.id=cl.class_teacher_id
  WHERE a.learner_id=? AND a.end_date IS NULL ORDER BY a.start_date DESC LIMIT 1");
 $s->execute([$ch['id']]);$alloc=$s->fetch()?:[];
 $ch=array_merge($ch,['class_name'=>null,'teacher_name'=>null,'teacher_surname'=>null,'alloc_start'=>null],$alloc,
  ['alloc_start'=>$alloc['start_date']??null]);
}unset($ch);
$sel=null;if(!empty($_GET['id'])){$sel=null;foreach($children as $ch)if((int)$ch['id']===(int)$_GET['id'])$sel=$ch;if(!$sel){http_response_code(403);die('You do not have access to that child.');}}
$permLabels=['can_view_learner'=>'View learner','can_view_attendance'=>'Attendance','can_view_reports'=>'Progress reports','can_view_medical'=>'Medical','can_view_finance'=>'Finance','can_make_payments'=>'Make payments','can_submit_absence'=>'Report absence','can_view_gallery'=>'Private gallery','can_submit_consent'=>'Consent','can_register_events'=>'Events','can_communicate'=>'Messages','can_collect'=>'Authorised to collect'];
?>
<?php if($sel):?>
<a href="/carecore/parent/children" class="btn btn-outline-secondary btn-sm mb-3">&larr; All children</a>
<div class="card p-4 mb-4"><h2 class="h4 fw-bold"><?=e(displayName($sel['name'].' '.($sel['middle_names']??''),$sel['surname']))?></h2>
<div class="row"><div class="col-md-6"><p><strong>Date of birth:</strong> <?=e($sel['date_of_birth']??'-')?> (<?=ageYears($sel['date_of_birth'])?>)<br>
<strong>Gender:</strong> <?=e($sel['gender']?:'-')?><br><strong>Status:</strong> <?=e(ucfirst(str_replace('_',' ',$sel['enrolment_status'])))?><br>
<strong>Admission date:</strong> <?=e($sel['admission_date']??'-')?><br><strong>Academic year:</strong> <?=e($sel['academic_year']??'-')?><br>
<strong>Class:</strong> <?=$sel['class_name']?e($sel['class_name']).' ('.$sel['academic_year'].')'.($sel['alloc_start']?' since '.e($sel['alloc_start']):''):'Not allocated yet'?><br>
<strong>Teacher:</strong> <?=$sel['teacher_name']?e(displayName($sel['teacher_name'],$sel['teacher_surname'])):'Not assigned yet'?></p></div>
<div class="col-md-6"><p><strong>Your relationship:</strong> <?=e($sel['relationship']?:'-')?></p>
<p><strong>Your permissions for this child:</strong><br><?php foreach($permLabels as $k=>$v):?><span class="badge <?=$sel[$k]?'bg-success':'bg-secondary'?> me-1 mb-1"><?=$v?>: <?=$sel[$k]?'Yes':'No'?></span><?php endforeach;?></p></div></div></div>
<?php if($sel['can_view_medical']):?><div class="card p-4"><h3 class="h5 fw-bold">Medical and emergency</h3>
<p><strong>Allergies:</strong> <?=e($sel['allergies']?:'None recorded')?><br><strong>Medical conditions:</strong> <?=e($sel['medical_conditions']?:'None recorded')?><br>
<strong>Medication:</strong> <?=e($sel['medication']?:'None recorded')?><br><strong>Special care:</strong> <?=e($sel['special_care']?:'None recorded')?><br>
<strong>Emergency contact:</strong> <?=e($sel['emergency_contact_name']?:'-')?> <?=e($sel['emergency_contact_phone']?:'')?></p>
<p class="text-muted small mb-0">To correct any of this, message the centre. Official records are only changed after verification.</p></div>
<?php else:?><div class="alert alert-secondary">Medical information is not enabled for your account for this child. Ask the Principal if this should change.</div><?php endif;?>
<?php else:?>
<?php if(!$children):?><div class="card p-4"><h2 class="h5 fw-bold">No children linked yet</h2>
<p class="text-muted">Children appear here after an admission application is approved, or after the centre verifies and links you to a child. You cannot link yourself.</p>
<a class="btn btn-primary" href="/carecore/parent/admissions">Start an admission application</a></div><?php endif;?>
<div class="row g-3"><?php foreach($children as $c):?><div class="col-md-6"><div class="card p-4 h-100">
<h2 class="h5 fw-bold"><?=e(displayName($c['name'],$c['surname']))?></h2>
<p class="text-muted"><?=ageYears($c['date_of_birth'])?> &middot; <?=e(ucfirst($c['enrolment_status']))?> &middot;
<?=$c['class_name']?e($c['class_name']).($c['teacher_name']?' &middot; '.e(displayName($c['teacher_name'],$c['teacher_surname'])):''):'Class not allocated yet'?></p>
<div class="d-flex gap-2"><a class="btn btn-outline-primary" href="/carecore/parent/children?id=<?=$c['id']?>">View child</a>
<?php if($c['can_view_attendance']):?><a class="btn btn-primary" href="/carecore/parent/attendance">Attendance</a><?php endif;?></div></div></div><?php endforeach;?></div>
<?php endif;?>
<?php require_once __DIR__.'/../../includes/parent_footer.php';
