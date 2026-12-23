<?php $pageTitle='Class Detail';$activeMenu='classes';
require_once dirname(__DIR__,4).'/carecore/core/bootstrap.php';
if(empty($_SESSION['user_id'])||!in_array((int)$_SESSION['user_role'],[1,2,3],true)){header('Location: /carecore/login');exit;}
$role=(int)$_SESSION['user_role'];$canManage=$role!==3;
require_once __DIR__.'/../../includes/stationery_schema.php';ensureStationerySchema($pdo);
$classId=(int)($_GET['id']??$_POST['class_id']??0);
$s=$pdo->prepare("SELECT c.*,t.name teacher_name,t.surname teacher_surname FROM classes c LEFT JOIN users t ON t.id=c.class_teacher_id WHERE c.id=?");
$s->execute([$classId]);$class=$s->fetch();
if(!$class){http_response_code(404);die('Class not found.');}
if($role===3&&(int)$class['class_teacher_id']!==(int)$_SESSION['user_id']&&(int)$class['assistant_teacher_id']!==(int)$_SESSION['user_id']){http_response_code(403);die('That class is not assigned to you.');}
require_once __DIR__.'/../../includes/'.($role===1?'dashboard_header.php':($role===2?'principal_header.php':'teacher_header.php'));
$base=$role===1?'/carecore/owner/class-detail':($role===2?'/carecore/principal/class-detail':'/carecore/teacher/class-detail');
$tab=$_GET['tab']??'stationery';if(!in_array($tab,['learners','stationery','notices'],true))$tab='stationery';
$year=(int)($_GET['year']??$_POST['year']??$class['academic_year']);
$msg=null;$err=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!$canManage)$err='Teachers can view this page. Principal or Owner manages stationery and sends class notices.';
 else try{
  $action=$_POST['action']??'';
  if($action==='create_list'){
   $pdo->prepare("INSERT IGNORE INTO stationery_lists(class_id,academic_year,title,created_by)VALUES(?,?,?,?)")
    ->execute([$classId,$year,trim($_POST['title']??'')?:$class['name'].' stationery '.$year,$_SESSION['user_id']]);
   audit($pdo,'stationery_list_created','class',$classId,$year);$msg='Draft stationery list created for '.$year.'.';
  }
  elseif($action==='copy_list'){
   $srcId=(int)$_POST['source_list_id'];
   $s=$pdo->prepare("SELECT * FROM stationery_lists WHERE id=?");$s->execute([$srcId]);$src=$s->fetch();
   if(!$src)throw new Exception('Source list not found.');
   if(stationeryList($pdo,$classId,$year))throw new Exception('A list already exists for '.$year.'. Copy into a year with no list.');
   $pdo->prepare("INSERT INTO stationery_lists(class_id,academic_year,title,created_by)VALUES(?,?,?,?)")
    ->execute([$classId,$year,$class['name'].' stationery '.$year,$_SESSION['user_id']]);
   $newId=(int)$pdo->lastInsertId();
   $pdo->prepare("INSERT INTO stationery_items(list_id,name,quantity,unit,category,note,is_required,is_active,sort_order)
    SELECT ?,name,quantity,unit,category,note,is_required,is_active,sort_order FROM stationery_items WHERE list_id=?")
    ->execute([$newId,$srcId]);
   audit($pdo,'stationery_list_copied','class',$classId,'from list '.$srcId.' to '.$year);
   $msg='List copied as a draft for '.$year.'. Adjust it, then publish.';
  }
  elseif($action==='save_item'){
   $list=stationeryList($pdo,$classId,$year);if(!$list)throw new Exception('Create the list first.');
   $name=trim($_POST['name']??'');if(!$name)throw new Exception('Item name is required.');
   $vals=[$name,trim($_POST['quantity']??'')?:null,trim($_POST['unit']??'')?:null,trim($_POST['category']??'')?:null,
    trim($_POST['note']??'')?:null,!empty($_POST['is_required'])?1:0];
   if(!empty($_POST['item_id'])){
    $pdo->prepare("UPDATE stationery_items SET name=?,quantity=?,unit=?,category=?,note=?,is_required=? WHERE id=? AND list_id=?")
     ->execute([...$vals,(int)$_POST['item_id'],$list['id']]);$msg='Item updated.';
   }else{
    $s=$pdo->prepare("SELECT COALESCE(MAX(sort_order),0)+1 FROM stationery_items WHERE list_id=?");$s->execute([$list['id']]);
    $pdo->prepare("INSERT INTO stationery_items(list_id,name,quantity,unit,category,note,is_required,sort_order)VALUES(?,?,?,?,?,?,?,?)")
     ->execute([$list['id'],...$vals,(int)$s->fetchColumn()]);$msg='Item added.';
   }
   audit($pdo,'stationery_item_saved','class',$classId,$name.' '.$year);
  }
  elseif($action==='toggle_item'){
   $list=stationeryList($pdo,$classId,$year);
   $pdo->prepare("UPDATE stationery_items SET is_active=1-is_active WHERE id=? AND list_id=?")->execute([(int)$_POST['item_id'],$list['id']]);
   audit($pdo,'stationery_item_toggled','class',$classId,'item '.$_POST['item_id']);$msg='Item updated.';
  }
  elseif($action==='delete_item'){
   $list=stationeryList($pdo,$classId,$year);
   if($list['status']!=='draft')throw new Exception('Published lists are archived, not deleted. Deactivate the item instead.');
   $pdo->prepare("DELETE FROM stationery_items WHERE id=? AND list_id=?")->execute([(int)$_POST['item_id'],$list['id']]);
   audit($pdo,'stationery_item_deleted','class',$classId,'item '.$_POST['item_id']);$msg='Item deleted.';
  }
  elseif($action==='move_item'){
   $list=stationeryList($pdo,$classId,$year);$items=stationeryItems($pdo,(int)$list['id']);
   foreach($items as $i=>$it)if((int)$it['id']===(int)$_POST['item_id']){
    $j=$i+(($_POST['dir']??'')==='up'?-1:1);
    if(isset($items[$j])){
     $pdo->prepare("UPDATE stationery_items SET sort_order=? WHERE id=?")->execute([$items[$j]['sort_order'],$it['id']]);
     $pdo->prepare("UPDATE stationery_items SET sort_order=? WHERE id=?")->execute([$it['sort_order'],$items[$j]['id']]);
    }}
   $msg='Order updated.';
  }
  elseif($action==='list_status'){
   $list=stationeryList($pdo,$classId,$year);if(!$list)throw new Exception('No list for '.$year.'.');
   $to=$_POST['to']??'';
   if($to==='published'){
    if(!stationeryItems($pdo,(int)$list['id'],true))throw new Exception('Add at least one active item before publishing.');
    $pdo->prepare("UPDATE stationery_lists SET status='published',is_active=1,published_at=NOW(),published_by=? WHERE id=?")
     ->execute([$_SESSION['user_id'],$list['id']]);
    audit($pdo,'stationery_list_published','class',$classId,$year);$msg='Stationery list published for '.$year.'.';
    if(!empty($_POST['notify'])){
     $n=sendClassNotice($pdo,$class,'Stationery list: '.$class['name'],
      'The '.$year.' stationery list for '.$class['name'].' is ready. Open it to tick items off as you buy them.','/carecore/parent/stationery');
     $msg.=' '.$n.' parent(s) notified.';
    }
   }elseif($to==='draft'){
    $pdo->prepare("UPDATE stationery_lists SET status='draft' WHERE id=?")->execute([$list['id']]);
    audit($pdo,'stationery_list_unpublished','class',$classId,$year);$msg='List back to draft. Parents no longer see it.';
   }elseif($to==='toggle_active'){
    $pdo->prepare("UPDATE stationery_lists SET is_active=1-is_active WHERE id=?")->execute([$list['id']]);
    audit($pdo,'stationery_list_toggled','class',$classId,$year);$msg='List visibility updated.';
   }
  }
  elseif($action==='send_notice'){
   $title=trim($_POST['title']??'');$message=trim($_POST['message']??'');
   if(!$title||!$message)throw new Exception('Title and message are required.');
   $link=!empty($_POST['link_stationery'])?'/carecore/parent/stationery':null;
   $n=sendClassNotice($pdo,$class,$title,$message,$link);
   $msg='Notice sent to '.$n.' caregiver(s) of learners currently in '.$class['name'].'. Nobody else can read it.';
   $tab='notices';
  }
 }catch(Exception $e){$err=$e->getMessage();}
}
$list=stationeryList($pdo,$classId,$year);
$items=$list?stationeryItems($pdo,(int)$list['id']):[];
$roster=attendanceRoster($pdo,$classId,date('Y-m-d'));
$s=$pdo->prepare("SELECT sl.*,c.name class_name FROM stationery_lists sl JOIN classes c ON c.id=sl.class_id WHERE NOT(sl.class_id=? AND sl.academic_year=?) ORDER BY sl.academic_year DESC,c.name");
$s->execute([$classId,$year]);$copySources=$s->fetchAll();
// completion: learners whose caregiver ticked every required active item
$completed=0;
if($list&&$roster){
 $req=array_filter($items,fn($i)=>$i['is_active']&&$i['is_required']);
 if($req){$ids=implode(',',array_map(fn($i)=>(int)$i['id'],$req));
  foreach($roster as $l){
   $s=$pdo->prepare("SELECT COUNT(DISTINCT item_id) FROM stationery_ticks WHERE learner_id=? AND item_id IN($ids)");
   $s->execute([$l['id']]);if((int)$s->fetchColumn()>=count($req))$completed++;
  }}}
$s=$pdo->prepare("SELECT cn.*,u.name,u.surname,
 (SELECT COUNT(*) FROM notification_recipients nr WHERE nr.notification_id=cn.notification_id) recipients,
 (SELECT COUNT(*) FROM notification_reads r WHERE r.notification_id=cn.notification_id) reads_count
 FROM class_notices cn LEFT JOIN users u ON u.id=cn.sent_by WHERE cn.class_id=? ORDER BY cn.id DESC LIMIT 50");
$s->execute([$classId]);$notices=$s->fetchAll();
$audience=count(classCaregiverIds($pdo,$classId));
?>
<a href="<?=str_replace('class-detail','classes',$base)?>" class="btn btn-outline-secondary btn-sm mb-3">&larr; Classes</a>
<?php if($msg):?><div class="alert alert-success"><?=e($msg)?></div><?php endif;?>
<?php if($err):?><div class="alert alert-danger"><?=e($err)?></div><?php endif;?>
<div class="card p-4 mb-3"><h2 class="h5 fw-bold mb-1"><?=e($class['name'])?> <span class="text-muted small"><?=$class['academic_year']?></span></h2>
<p class="text-muted mb-0"><?=e($class['age_group']?:'')?> &middot; Teacher: <?=e($class['teacher_name']?displayName($class['teacher_name'],$class['teacher_surname']):'Not assigned')?>
&middot; <?=count($roster)?> learners &middot; <?=$audience?> caregivers reachable by class notice</p></div>
<ul class="nav nav-tabs mb-3">
<?php foreach(['learners'=>'Learners','stationery'=>'Stationery','notices'=>'Class Notices'] as $k=>$v):?>
<li class="nav-item"><a class="nav-link <?=$tab===$k?'active':''?>" href="<?=$base?>?id=<?=$classId?>&tab=<?=$k?>&year=<?=$year?>"><?=$v?></a></li>
<?php endforeach;?></ul>

<?php if($tab==='learners'):?>
<div class="card p-4"><?php if(!$roster):?><p class="text-muted mb-0">No learners currently allocated.</p><?php endif;?>
<?php foreach($roster as $l):?><div class="border-bottom py-2"><strong><?=e(displayName($l['name'],$l['surname']))?></strong>
<span class="text-muted small"><?=ageYears($l['date_of_birth'])?> &middot; in class since <?=e($l['start_date'])?></span></div><?php endforeach;?></div>

<?php elseif($tab==='stationery'):?>
<form method="get" class="card p-3 mb-3"><input type="hidden" name="id" value="<?=$classId?>"><input type="hidden" name="tab" value="stationery">
<div class="row g-2 align-items-end"><div class="col-md-3"><label class="form-label">List year</label>
<input type="number" name="year" class="form-control" value="<?=$year?>" min="2020" max="2100"></div>
<div class="col-md-2"><button class="btn btn-primary w-100">View year</button></div>
<div class="col-md-7 text-muted small">Each year is its own list. Copy last year's forward instead of retyping.</div></div></form>

<?php if(!$list):?>
<div class="card p-4"><h3 class="h6 fw-bold">No stationery list for <?=$year?> yet</h3>
<?php if($canManage):?>
<form method="post" class="d-flex gap-2 flex-wrap mb-3"><input type="hidden" name="class_id" value="<?=$classId?>"><input type="hidden" name="year" value="<?=$year?>">
<button name="action" value="create_list" class="btn btn-primary">Create blank list</button></form>
<?php if($copySources):?><form method="post" class="row g-2"><input type="hidden" name="class_id" value="<?=$classId?>"><input type="hidden" name="year" value="<?=$year?>">
<div class="col-md-6"><select name="source_list_id" class="form-select">
<?php foreach($copySources as $cs):?><option value="<?=$cs['id']?>"><?=e($cs['class_name'])?> <?=$cs['academic_year']?> (<?=e($cs['status'])?>)</option><?php endforeach;?>
</select></div><div class="col-md-3"><button name="action" value="copy_list" class="btn btn-outline-primary w-100">Copy this list</button></div></form><?php endif;?>
<?php else:?><p class="text-muted mb-0">Principal has not created it yet.</p><?php endif;?></div>

<?php else:?>
<div class="card p-4">
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
<div><h3 class="h6 fw-bold mb-1"><?=e($list['title'])?></h3>
<span class="badge <?=$list['status']==='published'?'bg-success':'bg-warning text-dark'?>"><?=ucfirst($list['status'])?></span>
<span class="badge <?=$list['is_active']?'bg-primary':'bg-secondary'?>"><?=$list['is_active']?'Active':'Deactivated'?></span>
<span class="text-muted small ms-2"><?=$completed?> of <?=count($roster)?> families have ticked off all required items</span></div>
<?php if($canManage):?><div class="d-flex gap-2 flex-wrap">
<button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#itemModal" onclick="fillItem(null)">Add item</button>
<?php if($list['status']==='draft'):?>
<form method="post" class="d-flex align-items-center gap-2"><input type="hidden" name="class_id" value="<?=$classId?>"><input type="hidden" name="year" value="<?=$year?>">
<label class="form-check-label small"><input type="checkbox" name="notify" value="1" class="form-check-input" checked> Notify class parents</label>
<button name="action" value="list_status" class="btn btn-success btn-sm" onclick="this.form.querySelector('[name=to]').value='published'">Publish</button>
<input type="hidden" name="to" value="published"></form>
<?php else:?>
<form method="post"><input type="hidden" name="class_id" value="<?=$classId?>"><input type="hidden" name="year" value="<?=$year?>"><input type="hidden" name="to" value="draft">
<button name="action" value="list_status" class="btn btn-outline-warning btn-sm">Unpublish</button></form>
<?php endif;?>
<form method="post"><input type="hidden" name="class_id" value="<?=$classId?>"><input type="hidden" name="year" value="<?=$year?>"><input type="hidden" name="to" value="toggle_active">
<button name="action" value="list_status" class="btn btn-outline-secondary btn-sm"><?=$list['is_active']?'Deactivate':'Activate'?></button></form>
</div><?php endif;?></div>
<?php if(!$items):?><p class="text-muted mt-3 mb-0">No items yet. Add the first one.</p><?php endif;?>
<?php foreach($items as $it):?>
<div class="d-flex flex-wrap justify-content-between align-items-center border-bottom py-2 gap-2 <?=$it['is_active']?'':'opacity-50'?>">
<div><strong><?=e($it['name'])?></strong>
<span class="text-muted small"><?=$it['quantity']?e($it['quantity']).' ':''?><?=e($it['unit']?:'')?>
<?=$it['category']?' &middot; '.e($it['category']):''?><?=$it['note']?' &middot; '.e($it['note']):''?></span>
<span class="badge <?=$it['is_required']?'bg-danger':'bg-secondary'?>"><?=$it['is_required']?'Required':'Optional'?></span>
<?php if(!$it['is_active']):?><span class="badge bg-dark">Deactivated</span><?php endif;?></div>
<?php if($canManage):?><div class="d-flex gap-1">
<form method="post"><input type="hidden" name="class_id" value="<?=$classId?>"><input type="hidden" name="year" value="<?=$year?>">
<input type="hidden" name="item_id" value="<?=$it['id']?>">
<button name="action" value="move_item" class="btn btn-sm btn-outline-secondary" onclick="this.form.querySelector('[name=dir]').value='up'">&uarr;</button>
<button name="action" value="move_item" class="btn btn-sm btn-outline-secondary" onclick="this.form.querySelector('[name=dir]').value='down'">&darr;</button>
<input type="hidden" name="dir" value="up"></form>
<button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#itemModal" onclick='fillItem(<?=json_encode($it)?>)'>Edit</button>
<form method="post"><input type="hidden" name="class_id" value="<?=$classId?>"><input type="hidden" name="year" value="<?=$year?>">
<input type="hidden" name="item_id" value="<?=$it['id']?>">
<button name="action" value="toggle_item" class="btn btn-sm btn-outline-secondary"><?=$it['is_active']?'Deactivate':'Activate'?></button>
<?php if($list['status']==='draft'):?><button name="action" value="delete_item" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this item?')">Delete</button><?php endif;?>
</form></div><?php endif;?></div>
<?php endforeach;?></div>
<?php endif;?>

<?php else:?>
<div class="card p-4">
<div class="d-flex justify-content-between align-items-center">
<h3 class="h6 fw-bold mb-0">Notices to <?=e($class['name'])?> parents</h3>
<?php if($canManage):?><button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#noticeModal">Send class notice</button><?php endif;?></div>
<p class="text-muted small mt-2">Only caregivers of learners currently in this class, with communication permission, can read these. Audience is recorded at send time.</p>
<?php if(!$notices):?><p class="text-muted mb-0">No class notices sent yet.</p><?php endif;?>
<?php foreach($notices as $n):?><div class="border-bottom py-3">
<strong><?=e($n['title'])?></strong>
<div><?=e($n['message'])?></div>
<div class="text-muted small"><?=e($n['created_at'])?> by <?=e(displayName($n['name'],$n['surname']))?>
&middot; sent to <?=$n['recipients']?> &middot; read by <?=$n['reads_count']?></div></div><?php endforeach;?>
</div>
<?php endif;?>

<?php if($canManage):?>
<div class="modal fade" id="itemModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
<form method="post"><input type="hidden" name="action" value="save_item"><input type="hidden" name="class_id" value="<?=$classId?>">
<input type="hidden" name="year" value="<?=$year?>"><input type="hidden" name="item_id" id="item_id">
<div class="modal-header"><h5 class="modal-title" id="itemModalTitle">Add item</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body"><div class="row g-2">
<div class="col-12"><label class="form-label">Item</label><input name="name" id="item_name" class="form-control" required placeholder="e.g. HB pencils"></div>
<div class="col-4"><label class="form-label">Quantity</label><input name="quantity" id="item_quantity" class="form-control" placeholder="2"></div>
<div class="col-4"><label class="form-label">Unit</label><input name="unit" id="item_unit" class="form-control" placeholder="72-page books"></div>
<div class="col-4"><label class="form-label">Category</label><input name="category" id="item_category" class="form-control" placeholder="Writing"></div>
<div class="col-12"><label class="form-label">Note</label><input name="note" id="item_note" class="form-control" placeholder="Please label each one"></div>
<div class="col-12 form-check ms-2"><input type="checkbox" name="is_required" id="item_required" class="form-check-input" checked>
<label class="form-check-label" for="item_required">Required</label></div>
</div></div>
<div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
<button class="btn btn-primary">Save item</button></div></form></div></div></div>

<div class="modal fade" id="noticeModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
<form method="post"><input type="hidden" name="action" value="send_notice"><input type="hidden" name="class_id" value="<?=$classId?>">
<div class="modal-header"><h5 class="modal-title">Notice to <?=e($class['name'])?> parents</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body">
<p class="text-muted small">Goes to <?=$audience?> caregiver(s) of learners currently in this class. Nobody else.</p>
<div class="mb-2"><label class="form-label">Title</label><input name="title" class="form-control" required></div>
<div class="mb-2"><label class="form-label">Message</label><textarea name="message" class="form-control" rows="4" required></textarea></div>
<div class="form-check"><input type="checkbox" name="link_stationery" id="link_st" class="form-check-input">
<label class="form-check-label" for="link_st">Link to the stationery list</label></div></div>
<div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
<button class="btn btn-primary">Send notice</button></div></form></div></div></div>
<script>
function fillItem(it){
 document.getElementById('itemModalTitle').textContent=it?'Edit item':'Add item';
 item_id.value=it?it.id:'';item_name.value=it?it.name:'';item_quantity.value=it?(it.quantity||''):''; 
 item_unit.value=it?(it.unit||''):'';item_category.value=it?(it.category||''):'';item_note.value=it?(it.note||'':'';
 item_required.checked=it?!!+it.is_required:true;
}
</script>
<?php endif;?>
<?php require_once __DIR__.'/../../includes/'.($role===1?'dashboard_footer.php':($role===2?'principal_footer.php':'teacher_footer.php'));
