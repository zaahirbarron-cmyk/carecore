<?php $pageTitle='Classes';$activeMenu='classes';
require_once dirname(__DIR__,4).'/carecore/core/bootstrap.php';
if(empty($_SESSION['user_id'])||!in_array((int)$_SESSION['user_role'],[1,2],true)){header('Location: /carecore/login');exit;}
$isOwner=(int)$_SESSION['user_role']===1;
require_once __DIR__.'/../../includes/classes_schema.php';ensureClassesSchema($pdo);
if(!userCan($pdo,'classes.manage')){http_response_code(403);die('Access denied. You do not have the classes.manage permission.');}
require_once __DIR__.'/../../includes/'.($isOwner?'dashboard_header.php':'principal_header.php');
$msg=null;$err=null;$year=(int)($_GET['year']??date('Y'));
$teachers=$pdo->query("SELECT id,name,surname FROM users WHERE user_role=3 AND is_active=1 AND deleted_at IS NULL ORDER BY name,surname")->fetchAll();
if($_SERVER['REQUEST_METHOD']==='POST'){
 $action=$_POST['action']??'';
 try{
  if($action==='save_class'){
   $id=(int)($_POST['id']??0);$name=trim($_POST['name']??'');$yr=(int)($_POST['academic_year']??date('Y'));
   $cap=($_POST['capacity']??'')===''?null:max(0,(int)$_POST['capacity']);
   $ct=($_POST['class_teacher_id']??'')===''?null:(int)$_POST['class_teacher_id'];
   $at=($_POST['assistant_teacher_id']??'')===''?null:(int)$_POST['assistant_teacher_id'];
   $showWeb=isset($_POST['show_on_website'])?1:0;
   $sortOrder=(int)($_POST['website_sort_order']??0);
   $publicDesc=trim($_POST['public_description']??'')?:null;
   if(!$name)throw new Exception('Class name is required.');
   if($ct&&$ct===$at)throw new Exception('Class teacher and assistant cannot be the same person.');
   $existing=null;
   if($id){$s=$pdo->prepare("SELECT * FROM classes WHERE id=?");$s->execute([$id]);$existing=$s->fetch();
    if(!$existing)throw new Exception('Class not found.');
    if($cap!==null&&$cap<classLearnerCount($pdo,$id))throw new Exception('Capacity cannot be below the '.classLearnerCount($pdo,$id).' learners already allocated.');}
   // Cover image: optional, validated, stored in BACKEND storage, never in htdocs.
   $coverPath=$existing['cover_image_path']??null;
   $uploadDir=dirname(__DIR__,4).'/carecore/storage/uploads/classes';
   if(!empty($_POST['remove_cover'])&&$coverPath){
    $old=$uploadDir.'/'.basename($coverPath);if(is_file($old))unlink($old);$coverPath=null;
   }
   if(!empty($_FILES['cover_image'])&&$_FILES['cover_image']['error']!==UPLOAD_ERR_NO_FILE){
    $f=$_FILES['cover_image'];
    if($f['error']!==UPLOAD_ERR_OK)throw new Exception('Cover image upload failed. Try a smaller image.');
    if($f['size']>5*1024*1024)throw new Exception('Cover image must be 5MB or smaller.');
    $info=@getimagesize($f['tmp_name']);
    $types=[IMAGETYPE_JPEG=>'jpg',IMAGETYPE_PNG=>'png',IMAGETYPE_WEBP=>'webp'];
    if(!$info||!isset($types[$info[2]]))throw new Exception('Cover image must be a JPG, PNG or WebP image.');
    if(!is_dir($uploadDir)&&!mkdir($uploadDir,0775,true))throw new Exception('Could not create the upload folder in backend storage.');
    $stored='class-'.bin2hex(random_bytes(8)).'.'.$types[$info[2]];
    if(!move_uploaded_file($f['tmp_name'],$uploadDir.'/'.$stored))throw new Exception('Could not save the cover image.');
    if($coverPath){$old=$uploadDir.'/'.basename($coverPath);if(is_file($old))unlink($old);}
    $coverPath=$stored;
   }
   if($id){
    $pdo->prepare("UPDATE classes SET academic_year=?,name=?,age_group=?,capacity=?,classroom=?,class_teacher_id=?,assistant_teacher_id=?,cover_image_path=?,public_description=?,show_on_website=?,website_sort_order=? WHERE id=?")
     ->execute([$yr,$name,trim($_POST['age_group']??'')?:null,$cap,trim($_POST['classroom']??'')?:null,$ct,$at,$coverPath,$publicDesc,$showWeb,$sortOrder,$id]);
    audit($pdo,'class_updated','class',$id,$name.' ('.$yr.')'.($coverPath?', with cover image':''));$msg='Class updated.';
   }else{
    $pdo->prepare("INSERT INTO classes(academic_year,name,age_group,capacity,classroom,class_teacher_id,assistant_teacher_id,cover_image_path,public_description,show_on_website,website_sort_order,created_by)VALUES(?,?,?,?,?,?,?,?,?,?,?,?)")
     ->execute([$yr,$name,trim($_POST['age_group']??'')?:null,$cap,trim($_POST['classroom']??'')?:null,$ct,$at,$coverPath,$publicDesc,$showWeb,$sortOrder,$_SESSION['user_id']]);
    $id=(int)$pdo->lastInsertId();audit($pdo,'class_created','class',$id,$name.' ('.$yr.')'.($coverPath?', with cover image':''));$msg='Class created.';
   }
   $year=$yr;
   foreach(array_filter([$ct,$at]) as $tid)notifyUser($pdo,$tid,'Class assignment','You have been assigned to class '.$name.' ('.$yr.').','/carecore/teacher/classes');
  }
  elseif($action==='remove_allocation'){
   $s=$pdo->prepare("SELECT a.*,l.name,l.surname,c.name class_name,c.academic_year FROM class_allocations a JOIN learners l ON l.id=a.learner_id JOIN classes c ON c.id=a.class_id WHERE a.id=? AND a.end_date IS NULL");
   $s->execute([(int)$_POST['allocation_id']]);$a=$s->fetch();if(!$a)throw new Exception('Allocation not found.');
   $pdo->prepare("UPDATE class_allocations SET end_date=?,ended_by=?,end_reason=? WHERE id=?")
    ->execute([$_POST['end_date']?:date('Y-m-d'),$_SESSION['user_id'],trim($_POST['end_reason']??'')?:'Removed from class',$a['id']]);
   $pdo->prepare("UPDATE learners SET class_id=NULL WHERE id=?")->execute([$a['learner_id']]);
   audit($pdo,'learner_removed_from_class','learner',(int)$a['learner_id'],displayName($a['name'],$a['surname']).' removed from '.$a['class_name']);
   $msg='Learner removed from class. History kept.';$year=(int)$a['academic_year'];
  }
  elseif($action==='set_status'){
   $status=$_POST['status']??'';if(!in_array($status,['active','closed','archived'],true))throw new Exception('Invalid status.');
   $s=$pdo->prepare("SELECT * FROM classes WHERE id=?");$s->execute([(int)$_POST['id']]);$class=$s->fetch();if(!$class)throw new Exception('Class not found.');
   $pdo->prepare("UPDATE classes SET status=? WHERE id=?")->execute([$status,$class['id']]);
   audit($pdo,'class_status_changed','class',(int)$class['id'],$class['name'].': '.$class['status'].' -> '.$status);
   $msg='Class marked '.$status.'.';$year=(int)$class['academic_year'];
  }
 }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();$err=$ex->getMessage();}
}
$s=$pdo->prepare("SELECT c.*,t.name teacher_name,t.surname teacher_surname,at.name assistant_name,at.surname assistant_surname,
 (SELECT COUNT(*) FROM class_allocations a WHERE a.class_id=c.id AND a.end_date IS NULL) learner_count
 FROM classes c LEFT JOIN users t ON t.id=c.class_teacher_id LEFT JOIN users at ON at.id=c.assistant_teacher_id
 WHERE c.academic_year=? ORDER BY c.status='archived',c.website_sort_order,c.name");
$s->execute([$year]);$classes=$s->fetchAll();
$years=$pdo->query("SELECT DISTINCT academic_year FROM classes ORDER BY academic_year DESC")->fetchAll(PDO::FETCH_COLUMN);
if(!in_array($year,array_map('intval',$years),true))$years[]=$year;rsort($years);
$sel=null;$roster=[];
if(!empty($_GET['id'])){$s=$pdo->prepare("SELECT * FROM classes WHERE id=?");$s->execute([(int)$_GET['id']]);$sel=$s->fetch()?:null;
 if($sel){$year=(int)$sel['academic_year'];
  $s=$pdo->prepare("SELECT a.id allocation_id,a.start_date,l.id,l.name,l.surname,l.date_of_birth FROM class_allocations a JOIN learners l ON l.id=a.learner_id WHERE a.class_id=? AND a.end_date IS NULL ORDER BY l.name,l.surname");
  $s->execute([$sel['id']]);$roster=$s->fetchAll();}}
$base=$isOwner?'/carecore/owner/classes':'/carecore/principal/classes';
?>
<?php if($msg):?><div class="alert alert-success"><?=e($msg)?></div><?php endif;?>
<?php if($err):?><div class="alert alert-danger"><?=e($err)?></div><?php endif;?>
<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
 <form method="get" class="d-flex gap-2"><select name="year" class="form-select" onchange="this.form.submit()">
 <?php foreach($years as $y):?><option value="<?=$y?>" <?=$y==$year?'selected':''?>><?=$y?></option><?php endforeach;?></select></form>
 <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#classModal" onclick="fillClass(null)">New class</button>
 <span class="text-muted small"><?=$isOwner?'Owner oversight: you can create and manage classes directly.':'You create and manage classes; the Owner oversees.'?> Learners are added or moved from Admissions, where the child record lives. Allocation history is kept when learners move.</span>
</div>
<?php if(!$classes):?><div class="card p-4"><h2 class="h5 fw-bold">No classes for <?=$year?> yet</h2>
<p class="text-muted mb-0">Create the first class and assign its teacher, then add admitted learners from Admissions.</p></div><?php endif;?>
<div class="row g-3">
<?php foreach($classes as $c):$full=$c['capacity']!==null&&(int)$c['learner_count']>=(int)$c['capacity'];?>
<div class="col-md-6 col-xl-4"><div class="card h-100 overflow-hidden">
 <?php if($c['cover_image_path']):?><img src="/carecore/class-cover?id=<?=$c['id']?>" alt="<?=e($c['name'])?> cover" style="width:100%;aspect-ratio:16/9;object-fit:cover">
 <?php else:?><div class="d-flex align-items-center justify-content-center text-white fw-bold" style="aspect-ratio:16/9;background:linear-gradient(135deg,var(--primary),var(--secondary));font-size:2.5rem"><?=e(mb_strtoupper(mb_substr($c['name'],0,1)))?></div><?php endif;?>
 <div class="p-4 d-flex flex-column flex-grow-1">
 <div class="d-flex justify-content-between"><h2 class="h5 fw-bold mb-1"><?=e($c['name'])?></h2>
 <span class="badge <?=$c['status']==='active'?'bg-success':($c['status']==='closed'?'bg-warning text-dark':'bg-secondary')?>"><?=e(ucfirst($c['status']))?></span></div>
 <p class="text-muted mb-2"><?=e($c['age_group']?:'Age group not set')?><?=$c['classroom']?' &middot; '.e($c['classroom']):''?><br>
 <strong class="<?=$full?'text-danger':''?>"><?=$c['learner_count']?><?=$c['capacity']!==null?' / '.$c['capacity']:''?> learners</strong><?=$full?' (full)':''?><br>
 Teacher: <?=e($c['teacher_name']?displayName($c['teacher_name'],$c['teacher_surname']):'Not assigned')?><br>
 Assistant: <?=e($c['assistant_name']?displayName($c['assistant_name'],$c['assistant_surname']):'Not assigned')?><br>
 Website: <?=$c['show_on_website']?'<span class="badge bg-info text-dark">Shown in classes swiper</span>':'<span class="badge bg-secondary">Hidden from website</span>'?></p>
 <div class="d-flex flex-wrap gap-2 mt-auto">
  <a class="btn btn-sm btn-outline-primary" href="<?=$base?>?id=<?=$c['id']?>">Learners</a>
  <a class="btn btn-sm btn-primary" href="<?=str_replace('/classes','/class-detail',$base)?>?id=<?=$c['id']?>&tab=stationery">Stationery &amp; Notices</a>
  <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#classModal" onclick='fillClass(<?=json_encode($c)?>)'>Edit</button>
  <form method="post" class="d-inline"><input type="hidden" name="action" value="set_status"><input type="hidden" name="id" value="<?=$c['id']?>">
  <?php if($c['status']==='active'):?><button name="status" value="closed" class="btn btn-sm btn-outline-warning">Close</button>
  <?php elseif($c['status']==='closed'):?><button name="status" value="active" class="btn btn-sm btn-outline-success">Reopen</button>
  <button name="status" value="archived" class="btn btn-sm btn-outline-secondary">Archive</button>
  <?php else:?><button name="status" value="closed" class="btn btn-sm btn-outline-secondary">Unarchive</button><?php endif;?></form>
 </div></div></div></div><?php endforeach;?>
</div>
<?php if($sel):?>
<div class="card p-4 mt-4"><h2 class="h5 fw-bold"><?=e($sel['name'])?> learners (<?=$sel['academic_year']?>)</h2>
<?php if(!$roster):?><p class="text-muted mb-0">No learners allocated yet.</p><?php endif;?>
<?php foreach($roster as $l):?><div class="d-flex flex-wrap justify-content-between align-items-center border-bottom py-2 gap-2">
 <div><strong><?=e(displayName($l['name'],$l['surname']))?></strong> <span class="text-muted small"><?=ageYears($l['date_of_birth'])?> &middot; since <?=e($l['start_date'])?></span></div>
 <form method="post" class="d-flex gap-2"><input type="hidden" name="action" value="remove_allocation">
 <input type="hidden" name="allocation_id" value="<?=$l['allocation_id']?>">
 <input type="date" name="end_date" class="form-control form-control-sm" value="<?=date('Y-m-d')?>">
 <button class="btn btn-sm btn-outline-danger">Remove</button></form></div><?php endforeach;?>
</div><?php endif;?>
<div class="modal fade" id="classModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="post" enctype="multipart/form-data" class="modal-content">
<input type="hidden" name="action" value="save_class"><input type="hidden" name="id" id="f_id">
<div class="modal-header"><h2 class="h5 fw-bold mb-0" id="classModalTitle">New class</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body"><div class="row g-3">
<div class="col-md-8"><label class="form-label">Class name *</label><input name="name" id="f_name" class="form-control" required placeholder="e.g. Toddlers, Grade R"></div>
<div class="col-md-4"><label class="form-label">Academic year *</label><input type="number" name="academic_year" id="f_year" class="form-control" value="<?=$year?>" required></div>
<div class="col-md-6"><label class="form-label">Age group</label><input name="age_group" id="f_age" class="form-control" placeholder="e.g. 2-3 years"></div>
<div class="col-md-6"><label class="form-label">Capacity</label><input type="number" min="0" name="capacity" id="f_cap" class="form-control" placeholder="Blank = no limit"></div>
<div class="col-12"><label class="form-label">Classroom</label><input name="classroom" id="f_room" class="form-control" placeholder="e.g. Room 2"></div>
<div class="col-md-6"><label class="form-label">Class teacher</label><select name="class_teacher_id" id="f_ct" class="form-select">
<option value="">Not assigned</option><?php foreach($teachers as $t):?><option value="<?=$t['id']?>"><?=e(displayName($t['name'],$t['surname']))?></option><?php endforeach;?></select></div>
<div class="col-md-6"><label class="form-label">Assistant</label><select name="assistant_teacher_id" id="f_at" class="form-select">
<option value="">Not assigned</option><?php foreach($teachers as $t):?><option value="<?=$t['id']?>"><?=e(displayName($t['name'],$t['surname']))?></option><?php endforeach;?></select></div>
<div class="col-12"><hr><h3 class="h6 fw-bold">Landing page card</h3>
<p class="text-muted small">This is how the class appears in the classes Swiper on the public website. A warm classroom photo works best. Avoid identifiable children's faces unless you hold photo consent for every child in the image.</p></div>
<div class="col-md-8"><label class="form-label">Cover image</label>
<input type="file" name="cover_image" id="f_cover" class="form-control" accept="image/jpeg,image/png,image/webp">
<div class="form-text">JPG, PNG or WebP, max 5MB. Landscape 16:9 looks best. Optional: without one, a theme-coloured card with the class initial is shown.</div>
<div id="coverPreviewWrap" class="mt-2 d-none"><img id="coverPreview" alt="Cover preview" style="width:100%;max-width:320px;aspect-ratio:16/9;object-fit:cover;border-radius:12px">
<div class="form-check mt-2" id="removeCoverWrap"><input type="checkbox" name="remove_cover" value="1" class="form-check-input" id="f_remove_cover">
<label class="form-check-label" for="f_remove_cover">Remove current cover image</label></div></div></div>
<div class="col-md-4"><label class="form-label">Website sort order</label>
<input type="number" name="website_sort_order" id="f_sort" class="form-control" value="0">
<div class="form-text">Lower shows first in the Swiper.</div>
<div class="form-check form-switch mt-3"><input type="checkbox" name="show_on_website" value="1" class="form-check-input" id="f_show" checked>
<label class="form-check-label" for="f_show">Show on website</label></div></div>
<div class="col-12"><label class="form-label">Public description</label>
<textarea name="public_description" id="f_desc" class="form-control" rows="2" maxlength="300" placeholder="One warm sentence for parents, e.g. Gentle first steps away from home, lots of sensory play and cuddles."></textarea></div>
<?php if(!$teachers):?><div class="col-12"><div class="alert alert-warning mb-0">No teacher accounts exist yet. Create teachers under Staff and Teachers, then assign them here.</div></div><?php endif;?>
</div></div><div class="modal-footer"><button class="btn btn-primary">Save class</button></div></form></div></div>
<script>
function fillClass(c){document.getElementById('classModalTitle').textContent=c?'Edit class':'New class';
 f_id.value=c?c.id:'';f_name.value=c?c.name:'';f_year.value=c?c.academic_year:<?=$year?>;
 f_age.value=c?(c.age_group||''):'';f_cap.value=c?(c.capacity??''):'';f_room.value=c?(c.classroom||''):'';
 f_ct.value=c?(c.class_teacher_id||''):'';f_at.value=c?(c.assistant_teacher_id||''):'';
 f_cover.value='';f_remove_cover.checked=false;f_desc.value=c?(c.public_description||''):'';
 f_sort.value=c?(c.website_sort_order||0):0;f_show.checked=c?Number(c.show_on_website)===1:true;
 if(c&&c.cover_image_path){coverPreview.src='/carecore/class-cover?id='+c.id;coverPreviewWrap.classList.remove('d-none');removeCoverWrap.classList.remove('d-none');}
 else{coverPreviewWrap.classList.add('d-none');}}
f_cover.addEventListener('change',function(){if(this.files&&this.files[0]){coverPreview.src=URL.createObjectURL(this.files[0]);coverPreviewWrap.classList.remove('d-none');removeCoverWrap.classList.add('d-none');}});
</script>
<?php require_once __DIR__.'/../../includes/'.($isOwner?'dashboard_footer.php':'principal_footer.php');
