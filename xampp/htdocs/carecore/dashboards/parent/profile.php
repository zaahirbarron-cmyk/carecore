<?php $pageTitle='My Profile';$activeMenu='profile';require_once __DIR__.'/../../includes/parent_header.php';require_once __DIR__.'/../../includes/parent_schema.php';ensureParentSchema($pdo);ensureIdDocumentSchema($pdo);
$msg=null;$err=null;
$s=$pdo->prepare("SELECT u.*,p.phone,p.whatsapp,p.email,p.address,p.relationship_to_child FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id WHERE u.id=?");
$s->execute([$_SESSION['user_id']]);$u=$s->fetch();
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(($_POST['action']??'')==='profile'){
  if(storeLower($_POST['relationship_to_child']??'')===''){$err='Your relationship to the child is required.';}else{
  $pdo->prepare("INSERT INTO user_profiles(user_id,phone,whatsapp,email,address,relationship_to_child)VALUES(?,?,?,?,?,?)ON DUPLICATE KEY UPDATE phone=VALUES(phone),whatsapp=VALUES(whatsapp),email=VALUES(email),address=VALUES(address),relationship_to_child=VALUES(relationship_to_child)")
      ->execute([$_SESSION['user_id'],trim($_POST['phone']??'')?:null,trim($_POST['whatsapp']??'')?:null,trim($_POST['email']??'')?:null,trim($_POST['address']??'')?:null,storeLower($_POST['relationship_to_child']??'')]);
  audit($pdo,'profile_updated','user',(int)$_SESSION['user_id']);$msg='Profile saved.';
  $s->execute([$_SESSION['user_id']]);$u=$s->fetch();}
 }
 if(($_POST['action']??'')==='upload_id'){
  if(empty($_FILES['id_document']['tmp_name']))$err='Choose your ID document file first.';
  else{$f=$_FILES['id_document'];$ext=strtolower(pathinfo($f['name'],PATHINFO_EXTENSION));
   if(!in_array($ext,['pdf','jpg','jpeg','png'],true))$err='ID document must be a PDF, JPG or PNG.';
   elseif($f['size']>10*1024*1024)$err='ID document must be under 10 MB.';
   else{$dir=dirname(__DIR__,4).'/carecore/storage/uploads/id-documents';if(!is_dir($dir))mkdir($dir,0775,true);
    $stored='id_'.$_SESSION['user_id'].'_'.bin2hex(random_bytes(8)).'.'.$ext;
    if(move_uploaded_file($f['tmp_name'],$dir.'/'.$stored)){
     $pdo->prepare("INSERT INTO file_attachments(entity_type,entity_id,original_name,stored_name,file_path,mime_type,file_size,uploaded_by)VALUES('user_id',?,?,?,?,?,?,?)")
      ->execute([$_SESSION['user_id'],$f['name'],$stored,'id-documents/'.$stored,$f['type']?:null,$f['size'],$_SESSION['user_id']]);
     $fid=(int)$pdo->lastInsertId();
     $pdo->prepare("INSERT INTO user_id_documents(user_id,file_attachment_id,status)VALUES(?,?,'pending')")->execute([$_SESSION['user_id'],$fid]);
     audit($pdo,'id_document_uploaded','user',(int)$_SESSION['user_id']);
     $msg='ID document uploaded. The centre will verify it.';
    }else $err='Upload failed. Check backend storage folder permissions.';}}
 }
 if(($_POST['action']??'')==='password'){
  $cur=$_POST['current_password']??'';$new=$_POST['new_password']??'';$cf=$_POST['confirm_password']??'';
  if(!password_verify($cur,$u['password_hash']))$err='Current password is incorrect.';
  elseif(strlen($new)<8)$err='New password must be at least 8 characters.';
  elseif($new!==$cf)$err='New passwords do not match.';
  else{$pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([password_hash($new,PASSWORD_DEFAULT),$_SESSION['user_id']]);
  audit($pdo,'password_changed','user',(int)$_SESSION['user_id']);$msg='Password changed. Your security key stays the same.';}
 }
}
$idDoc=currentIdDocument($pdo,(int)$_SESSION['user_id']);
$roles=[0=>'Parent/Caregiver',1=>'Owner',2=>'Principal',3=>'Teacher'];?>
<?php if($msg):?><div class="alert alert-success"><?=e($msg)?></div><?php endif;?>
<?php if($err):?><div class="alert alert-danger"><?=e($err)?></div><?php endif;?>
<div class="card p-4 mb-4"><h2 class="h5 fw-bold"><?=e(displayName($u['name'],$u['surname']))?></h2>
<p class="text-muted">Username: <?=e(displayUsername($u['username']))?> &middot; Role: <?=$roles[(int)$u['user_role']]?> &middot; Security key: <?=$u['security_key_confirmed']?'confirmed':'pending'?></p>
<form method="post"><input type="hidden" name="action" value="profile"><div class="row g-3">
<div class="col-md-6"><label class="form-label">Your relationship to the child *</label><input name="relationship_to_child" class="form-control" required placeholder="Mother, Father, Guardian, Grandmother..." value="<?=e($u['relationship_to_child']?displayName($u['relationship_to_child']):'')?>"><div class="form-text">Set once here. Used on every admission application, so it stays the same for all your children.</div></div>
<div class="col-md-6"><label class="form-label">Phone</label><input name="phone" class="form-control" value="<?=e($u['phone']??'')?>"></div>
<div class="col-md-6"><label class="form-label">WhatsApp</label><input name="whatsapp" class="form-control" value="<?=e($u['whatsapp']??'')?>"></div>
<div class="col-md-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="<?=e($u['email']??'')?>"></div>
<div class="col-md-6"><label class="form-label">Address</label><input name="address" class="form-control" value="<?=e($u['address']??'')?>"></div>
</div><button class="btn btn-primary px-4 py-2 mt-3">Save Profile</button></form></div>
<div class="card p-4 mb-4"><h2 class="h5 fw-bold">Your ID document
<?php if(!$idDoc):?><span class="badge bg-danger">Required</span>
<?php elseif($idDoc['status']==='verified'):?><span class="badge bg-success">Verified</span>
<?php elseif($idDoc['status']==='rejected'):?><span class="badge bg-danger">Not accepted</span>
<?php else:?><span class="badge bg-warning text-dark">Awaiting verification</span><?php endif;?></h2>
<p class="text-muted">This identifies you as the adult, so it lives here in your profile, once, not with each child's documents.
It is stored outside the website and only you, the Principal and the Owner can open it.
An admission application cannot be submitted until your ID is uploaded.</p>
<?php if($idDoc):?><p><strong>Current file:</strong> <a href="/carecore/parent/id-document"><?=e($idDoc['original_name'])?></a>
<span class="text-muted small">uploaded <?=e($idDoc['created_at'])?></span>
<?php if($idDoc['status']==='rejected'&&$idDoc['note']):?><br><span class="text-danger"><?=e($idDoc['note'])?></span><?php endif;?></p><?php endif;?>
<form method="post" enctype="multipart/form-data" class="row g-2"><input type="hidden" name="action" value="upload_id">
<div class="col-md-8"><input type="file" name="id_document" class="form-control" accept=".pdf,.jpg,.jpeg,.png" required>
<div class="form-text">PDF, JPG or PNG, under 10 MB. Uploading again replaces the current one and restarts verification.</div></div>
<div class="col-md-4"><button class="btn btn-primary w-100"><?=$idDoc?'Replace ID document':'Upload ID document'?></button></div></form></div>
<div class="card p-4"><h2 class="h5 fw-bold">Change password</h2>
<form method="post"><input type="hidden" name="action" value="password"><div class="row g-3">
<div class="col-md-4"><label class="form-label">Current password</label><input type="password" name="current_password" class="form-control" required></div>
<div class="col-md-4"><label class="form-label">New password</label><input type="password" name="new_password" class="form-control" required minlength="8"></div>
<div class="col-md-4"><label class="form-label">Confirm new password</label><input type="password" name="confirm_password" class="form-control" required minlength="8"></div>
</div><button class="btn btn-outline-primary px-4 py-2 mt-3">Change Password</button></form></div>
<?php require_once __DIR__.'/../../includes/parent_footer.php';
