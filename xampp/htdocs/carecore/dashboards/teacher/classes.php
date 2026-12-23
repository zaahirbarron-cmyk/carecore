<?php $pageTitle='My Classes';$activeMenu='classes';require_once __DIR__.'/../../includes/teacher_header.php';
require_once __DIR__.'/../../includes/classes_schema.php';ensureClassesSchema($pdo);
$uid=(int)$_SESSION['user_id'];
// Teacher sees assigned classes only. Owner/Principal oversight sees all.
if((int)$_SESSION['user_role']===3){
 $s=$pdo->prepare("SELECT c.*,(SELECT COUNT(*) FROM class_allocations a WHERE a.class_id=c.id AND a.end_date IS NULL) learner_count,
  CASE WHEN c.class_teacher_id=? THEN 'Class teacher' ELSE 'Assistant' END my_role
  FROM classes c WHERE (c.class_teacher_id=? OR c.assistant_teacher_id=?) AND c.status<>'archived' ORDER BY c.academic_year DESC,c.name");
 $s->execute([$uid,$uid,$uid]);
}else{
 $s=$pdo->query("SELECT c.*,(SELECT COUNT(*) FROM class_allocations a WHERE a.class_id=c.id AND a.end_date IS NULL) learner_count,'Oversight' my_role FROM classes c WHERE c.status<>'archived' ORDER BY c.academic_year DESC,c.name");
}
$classes=$s->fetchAll();$sel=null;$roster=[];
if(!empty($_GET['id'])){foreach($classes as $c)if((int)$c['id']===(int)$_GET['id'])$sel=$c;
 if(!$sel){http_response_code(403);die('That class is not assigned to you.');}
 $s=$pdo->prepare("SELECT l.name,l.surname,l.date_of_birth,a.start_date FROM class_allocations a JOIN learners l ON l.id=a.learner_id WHERE a.class_id=? AND a.end_date IS NULL ORDER BY l.name,l.surname");
 $s->execute([$sel['id']]);$roster=$s->fetchAll();}
?>
<?php if(!$classes):?><div class="card p-4"><h2 class="h5 fw-bold">No classes assigned yet</h2>
<p class="text-muted mb-0">When the Principal assigns you as class teacher or assistant, your class and its learners appear here. You only ever see classes assigned to you.</p></div><?php endif;?>
<div class="row g-3"><?php foreach($classes as $c):?>
<div class="col-md-6 col-xl-4"><div class="card p-4 h-100">
<h2 class="h5 fw-bold mb-1"><?=e($c['name'])?> <span class="text-muted small"><?=$c['academic_year']?></span></h2>
<p class="text-muted"><?=e($c['age_group']?:'Age group not set')?><?=$c['classroom']?' &middot; '.e($c['classroom']):''?><br>
<strong><?=$c['learner_count']?> learners</strong> &middot; Your role: <?=e($c['my_role'])?></p>
<div class="d-flex gap-2 mt-auto"><a class="btn btn-primary" href="/carecore/teacher/attendance?class=<?=$c['id']?>">Take register</a><a class="btn btn-outline-primary" href="/carecore/teacher/classes?id=<?=$c['id']?>">View learners</a><a class="btn btn-outline-secondary" href="/carecore/teacher/class-detail?id=<?=$c['id']?>&tab=stationery">Stationery</a></div>
</div></div><?php endforeach;?></div>
<?php if($sel):?><div class="card p-4 mt-4"><h2 class="h5 fw-bold"><?=e($sel['name'])?> learners</h2>
<?php if(!$roster):?><p class="text-muted mb-0">No learners allocated yet.</p><?php endif;?>
<?php foreach($roster as $l):?><div class="border-bottom py-2"><strong><?=e(displayName($l['name'],$l['surname']))?></strong>
<span class="text-muted small"><?=ageYears($l['date_of_birth'])?> &middot; in class since <?=e($l['start_date'])?></span></div><?php endforeach;?>
</div><?php endif;?>
<?php require_once __DIR__.'/../../includes/teacher_footer.php';
