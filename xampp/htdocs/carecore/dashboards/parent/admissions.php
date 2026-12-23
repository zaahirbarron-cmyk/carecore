<?php $pageTitle='Admissions';$activeMenu='admissions';require_once __DIR__.'/../../includes/parent_header.php';require_once __DIR__.'/../../includes/parent_schema.php';
ensureParentSchema($pdo);$uid=(int)$_SESSION['user_id'];$rs=$pdo->prepare("SELECT relationship_to_child FROM user_profiles WHERE user_id=?");$rs->execute([$uid]);$profileRelationship=(string)($rs->fetchColumn()?:'');$msg=null;$err=null;
$statusLabels=['draft'=>'Draft','submitted'=>'Submitted','under_review'=>'Under review','additional_info'=>'Additional information required','approved'=>'Approved','declined'=>'Declined','waitlisted'=>'Waitlisted','withdrawn'=>'Withdrawn'];
function ownApp($pdo,$uid,$id){$s=$pdo->prepare("SELECT * FROM admission_applications WHERE id=? AND applicant_user_id=?");$s->execute([$id,$uid]);return $s->fetch()?:null;}
if($_SERVER['REQUEST_METHOD']==='POST'){
 $action=$_POST['action']??'';$id=(int)($_POST['id']??0);
 if($action==='save'||$action==='submit'){
  $app=$id?ownApp($pdo,$uid,$id):null;
  if($id&&!$app)$err='Application not found.';
  elseif($app&&!in_array($app['status'],['draft','additional_info'],true))$err='This application can no longer be edited.';
  else{
   $d=['academic_year'=>(int)($_POST['academic_year']??date('Y')),'child_name'=>storeLower($_POST['child_name']??''),'child_middle_names'=>storeLower($_POST['child_middle_names']??''),'child_surname'=>storeLower($_POST['child_surname']??''),'date_of_birth'=>$_POST['date_of_birth']?:null,'gender'=>$_POST['gender']??'','relationship'=>$profileRelationship,'emergency_contact_name'=>storeLower($_POST['emergency_contact_name']??''),'emergency_contact_phone'=>trim($_POST['emergency_contact_phone']??''),'allergies'=>trim($_POST['allergies']??''),'medical_conditions'=>trim($_POST['medical_conditions']??''),'medication'=>trim($_POST['medication']??''),'special_care'=>trim($_POST['special_care']??''),'notes'=>trim($_POST['notes']??'')];
   if($action==='submit'&&!hasIdDocument($pdo,$uid))$err='Upload your ID document in My Profile first, then submit. It is uploaded once, not with each child.';
elseif($action==='submit'&&$profileRelationship==='')$err='Set Your relationship to the child in My Profile first, then submit. It is asked once, not on every application.';
   elseif($action==='submit'&&($d['child_name']===''||$d['child_surname']===''||!$d['date_of_birth']))$err='Child name, surname and date of birth are required before submitting.';
   elseif($action==='submit'&&empty($_POST['confirm']))$err='Please confirm the information is correct before submitting.';
   else{
    if($app){$sql="UPDATE admission_applications SET ".implode(',',array_map(fn($k)=>"$k=?",array_keys($d)))." WHERE id=?";$pdo->prepare($sql)->execute([...array_values($d),$id]);}
    else{$ref='ADM-'.date('Y').'-'.strtoupper(bin2hex(random_bytes(3)));
     $pdo->prepare("INSERT INTO admission_applications(reference_number,applicant_user_id,academic_year,child_name,child_middle_names,child_surname,date_of_birth,gender,relationship,emergency_contact_name,emergency_contact_phone,allergies,medical_conditions,medication,special_care,notes)VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
     ->execute([$ref,$uid,$d['academic_year'],$d['child_name'],$d['child_middle_names'],$d['child_surname'],$d['date_of_birth'],$d['gender'],$d['relationship'],$d['emergency_contact_name'],$d['emergency_contact_phone'],$d['allergies'],$d['medical_conditions'],$d['medication'],$d['special_care'],$d['notes']]);
     $id=(int)$pdo->lastInsertId();}
    if($action==='submit'){
     $pdo->prepare("UPDATE admission_applications SET status='submitted',submitted_at=NOW() WHERE id=?")->execute([$id]);
     $pdo->prepare("INSERT INTO admission_history(application_id,action,details,performed_by)VALUES(?,'submitted','Application submitted by parent',?)")->execute([$id,$uid]);
     audit($pdo,'admission_submitted','admission_application',$id);
     $msg='Application submitted. Reference: '.ownApp($pdo,$uid,$id)['reference_number'];
    }else{$msg='Draft saved. You can return and complete it later.';}
    $_GET['id']=$id;
   }
  }
 }
 if($action==='withdraw'){ $app=ownApp($pdo,$uid,$id);
  if($app&&in_array($app['status'],['draft','submitted','under_review','additional_info','waitlisted'],true)){
   $pdo->prepare("UPDATE admission_applications SET status='withdrawn' WHERE id=?")->execute([$id]);
   $pdo->prepare("INSERT INTO admission_history(application_id,action,performed_by)VALUES(?,'withdrawn',?)")->execute([$id,$uid]);
   audit($pdo,'admission_withdrawn','admission_application',$id);$msg='Application withdrawn.';}else $err='This application cannot be withdrawn.';}
 if($action==='reactivate'){ $app=ownApp($pdo,$uid,$id);
  if($app&&$app['status']==='withdrawn'){
   $pdo->prepare("UPDATE admission_applications SET status='draft',management_feedback=NULL WHERE id=?")->execute([$id]);
   $pdo->prepare("INSERT INTO admission_history(application_id,action,details,performed_by)VALUES(?,'reactivated','Withdrawn application re-activated by parent as draft',?)")->execute([$id,$uid]);
   audit($pdo,'admission_reactivated','admission_application',$id);
   $msg='Application re-activated as a draft. Check the details, then submit when ready.';$_GET['id']=$id;
  }else $err='Only a withdrawn application can be re-activated.';}
 if($action==='upload'){ $app=ownApp($pdo,$uid,$id);
  if(!$app)$err='Application not found.';
  elseif(empty($_FILES['document']['tmp_name']))$err='Choose a file first.';
  else{$f=$_FILES['document'];$ext=strtolower(pathinfo($f['name'],PATHINFO_EXTENSION));
   if(!in_array($ext,['pdf','jpg','jpeg','png'],true))$err='Only PDF, JPG or PNG documents are allowed.';
   elseif($f['size']>5*1024*1024)$err='Document must be 5MB or smaller.';
   else{$dir=dirname(__DIR__,4).'/carecore/storage/uploads/admissions';if(!is_dir($dir))mkdir($dir,0775,true);
    $stored=bin2hex(random_bytes(16)).'.'.$ext;
    if(move_uploaded_file($f['tmp_name'],$dir.'/'.$stored)){
     $pdo->prepare("INSERT INTO file_attachments(entity_type,entity_id,original_name,stored_name,file_path,mime_type,file_size,uploaded_by)VALUES('admission_application',?,?,?,?,?,?,?)")
     ->execute([$id,basename($f['name']),$stored,'admissions/'.$stored,$f['type'],$f['size'],$uid]);
     $fid=(int)$pdo->lastInsertId();
     $pdo->prepare("INSERT INTO admission_documents(application_id,document_type,file_attachment_id,uploaded_by)VALUES(?,?,?,?)")->execute([$id,$_POST['document_type']??'other',$fid,$uid]);
     audit($pdo,'admission_document_uploaded','admission_application',$id,$_POST['document_type']??'other');
     $msg='Document uploaded.';$_GET['id']=$id;
    }else $err='Upload failed. Check backend storage folder permissions.';}}}
}
$s=$pdo->prepare("SELECT * FROM admission_applications WHERE applicant_user_id=? ORDER BY id DESC");$s->execute([$uid]);$apps=$s->fetchAll();
$edit=null;if(isset($_GET['id']))$edit=ownApp($pdo,$uid,(int)$_GET['id']);
$docs=[];if($edit){$s=$pdo->prepare("SELECT d.*,f.original_name FROM admission_documents d JOIN file_attachments f ON f.id=d.file_attachment_id WHERE d.application_id=? ORDER BY d.id DESC");$s->execute([$edit['id']]);$docs=$s->fetchAll();}
$canEdit=!$edit||in_array($edit['status'],['draft','additional_info'],true);
?>
<?php if($msg):?><div class="alert alert-success"><?=e($msg)?></div><?php endif;?>
<?php if($err):?><div class="alert alert-danger"><?=e($err)?></div><?php endif;?>
<div class="card p-4 mb-4"><h2 class="h5 fw-bold">My applications</h2>
<?php if(!$apps):?><p class="text-muted">No applications yet. Start one below, save as draft, upload documents, then submit.</p><?php endif;?>
<?php foreach($apps as $ap):?><div class="d-flex justify-content-between border-bottom py-2 flex-wrap gap-2">
<div><strong><?=e(displayName($ap['child_name'],$ap['child_surname']))?></strong> <span class="text-muted small"><?=e($ap['reference_number'])?> &middot; <?=e($ap['academic_year'])?></span>
<?php if($ap['management_feedback']):?><div class="small">Centre feedback: <?=e($ap['management_feedback'])?></div><?php endif;?></div>
<div><span class="badge bg-primary"><?=$statusLabels[$ap['status']]??$ap['status']?></span>
<a class="btn btn-sm btn-outline-primary" href="/carecore/parent/admissions?id=<?=$ap['id']?>">Open</a></div></div><?php endforeach;?>
<a class="btn btn-outline-secondary btn-sm mt-3" href="/carecore/parent/admissions">+ New application</a></div>

<div class="card p-4 mb-4"><h2 class="h5 fw-bold"><?=$edit?'Application '.e($edit['reference_number']):'New application'?></h2>
<?php if($edit&&$edit['status']==='withdrawn'):?><div class="alert alert-secondary">This application is <strong>withdrawn</strong>. The centre cannot approve it. Your details are kept here so you do not have to start again.
<form method="post" class="mt-2"><input type="hidden" name="id" value="<?=$edit['id']?>"><button name="action" value="reactivate" class="btn btn-primary btn-sm">Re-activate application</button></form></div><?php endif;?>
<?php if($edit&&$edit['status']==='approved'):?><div class="alert alert-success">Approved. Your child is linked under <a href="/carecore/parent/children">My Children</a>. Class and teacher will show once allocated.</div><?php endif;?>
<form method="post"><input type="hidden" name="id" value="<?=$edit['id']??0?>"><div class="row g-3">
<div class="col-md-3"><label class="form-label">Academic year</label><input type="number" name="academic_year" class="form-control" value="<?=e($edit['academic_year']??date('Y'))?>" <?=$canEdit?'':'disabled'?>></div>
<div class="col-md-3"><label class="form-label">Child name *</label><input name="child_name" class="form-control" value="<?=e($edit?displayName($edit['child_name']):'')?>" <?=$canEdit?'':'disabled'?>></div>
<div class="col-md-3"><label class="form-label">Middle names</label><input name="child_middle_names" class="form-control" value="<?=e($edit?displayName($edit['child_middle_names']):'')?>" <?=$canEdit?'':'disabled'?>></div>
<div class="col-md-3"><label class="form-label">Child surname *</label><input name="child_surname" class="form-control" value="<?=e($edit?displayName($edit['child_surname']):'')?>" <?=$canEdit?'':'disabled'?>></div>
<div class="col-md-3"><label class="form-label">Date of birth *</label><input type="date" name="date_of_birth" class="form-control" value="<?=e($edit['date_of_birth']??'')?>" <?=$canEdit?'':'disabled'?>></div>
<div class="col-md-3"><label class="form-label">Gender</label><select name="gender" class="form-select" <?=$canEdit?'':'disabled'?>>
<?php foreach(['','female','male','other'] as $g):?><option value="<?=$g?>" <?=(($edit['gender']??'')===$g)?'selected':''?>><?= $g?ucfirst($g):'Select'?></option><?php endforeach;?></select></div>
<div class="col-md-3"><label class="form-label">Your relationship to the child</label><input class="form-control" disabled value="<?=e($profileRelationship?displayName($profileRelationship):'Not set yet')?>"><div class="form-text">From your <a href="/carecore/parent/profile">profile</a>, same on every application.</div></div>
<div class="col-md-3"><label class="form-label">Emergency contact</label><input name="emergency_contact_name" class="form-control" value="<?=e($edit?displayName($edit['emergency_contact_name']):'')?>" <?=$canEdit?'':'disabled'?>></div>
<div class="col-md-3"><label class="form-label">Emergency phone</label><input name="emergency_contact_phone" class="form-control" value="<?=e($edit['emergency_contact_phone']??'')?>" <?=$canEdit?'':'disabled'?>></div>
<div class="col-md-4"><label class="form-label">Allergies</label><textarea name="allergies" class="form-control" <?=$canEdit?'':'disabled'?>><?=e($edit['allergies']??'')?></textarea></div>
<div class="col-md-4"><label class="form-label">Medical conditions</label><textarea name="medical_conditions" class="form-control" <?=$canEdit?'':'disabled'?>><?=e($edit['medical_conditions']??'')?></textarea></div>
<div class="col-md-4"><label class="form-label">Medication / special care</label><textarea name="medication" class="form-control" <?=$canEdit?'':'disabled'?>><?=e($edit['medication']??'')?></textarea></div>
<div class="col-12"><label class="form-label">Notes for the centre</label><textarea name="notes" class="form-control" <?=$canEdit?'':'disabled'?>><?=e($edit['notes']??'')?></textarea></div>
</div>
<?php if($canEdit):?><div class="form-check mt-3"><input class="form-check-input" type="checkbox" name="confirm" value="1" id="cf"><label class="form-check-label" for="cf">I confirm this information is correct (required to submit)</label></div>
<div class="d-flex gap-2 mt-3 flex-wrap"><button name="action" value="save" class="btn btn-outline-primary">Save draft</button>
<button name="action" value="submit" class="btn btn-primary">Submit application</button></div><?php endif;?>
</form>
<?php if($edit&&in_array($edit['status'],['draft','submitted','under_review','additional_info','waitlisted'],true)):?>
<form method="post" class="mt-3" onsubmit="return confirm('Withdraw this application?')"><input type="hidden" name="id" value="<?=$edit['id']?>">
<button name="action" value="withdraw" class="btn btn-outline-danger btn-sm">Withdraw application</button></form><?php endif;?>
</div>
<?php if($edit):?><div class="card p-4"><h2 class="h5 fw-bold">Documents</h2>
<p class="text-muted small">Birth certificate, parent/guardian ID, proof of address, medical documents. PDF/JPG/PNG, max 5MB. Stored outside the public folder.</p>
<?php foreach($docs as $doc):?><div class="d-flex justify-content-between border-bottom py-2"><span><?=e(ucfirst(str_replace('_',' ',$doc['document_type'])))?>: <?=e($doc['original_name'])?></span>
<a href="/carecore/parent/document?id=<?=$doc['id']?>">Download</a></div><?php endforeach;?>
<?php if(!$docs):?><p class="text-muted">No documents uploaded yet.</p><?php endif;?>
<form method="post" enctype="multipart/form-data" class="row g-2 mt-2"><input type="hidden" name="id" value="<?=$edit['id']?>">
<div class="col-md-4"><select name="document_type" class="form-select"><option value="birth_certificate">Birth certificate</option><option value="parent_id">Parent/guardian ID</option><option value="proof_of_address">Proof of address</option><option value="medical">Medical</option><option value="other">Other</option></select></div>
<div class="col-md-6"><input type="file" name="document" class="form-control" accept=".pdf,.jpg,.jpeg,.png" required></div>
<div class="col-md-2"><button name="action" value="upload" class="btn btn-primary w-100">Upload</button></div></form></div><?php endif;?>
<?php require_once __DIR__.'/../../includes/parent_footer.php';
