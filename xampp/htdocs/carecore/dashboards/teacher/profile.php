<?php $pageTitle='My Profile';$activeMenu='profile';require_once __DIR__.'/../../includes/teacher_header.php';
$msg=null;$err=null;
$s=$pdo->prepare("SELECT u.*,p.phone,p.whatsapp,p.email,p.address FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id WHERE u.id=?");
$s->execute([$_SESSION['user_id']]);$u=$s->fetch();
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(($_POST['action']??'')==='profile'){
  $pdo->prepare("INSERT INTO user_profiles(user_id,phone,whatsapp,email,address)VALUES(?,?,?,?,?)ON DUPLICATE KEY UPDATE phone=VALUES(phone),whatsapp=VALUES(whatsapp),email=VALUES(email),address=VALUES(address)")
      ->execute([$_SESSION['user_id'],trim($_POST['phone']??'')?:null,trim($_POST['whatsapp']??'')?:null,trim($_POST['email']??'')?:null,trim($_POST['address']??'')?:null]);
  audit($pdo,'profile_updated','user',(int)$_SESSION['user_id']);$msg='Profile saved.';
  $s->execute([$_SESSION['user_id']]);$u=$s->fetch();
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
$roles=[0=>'Parent/Caregiver',1=>'Owner',2=>'Principal',3=>'Teacher'];?>
<?php if($msg):?><div class="alert alert-success"><?=e($msg)?></div><?php endif;?>
<?php if($err):?><div class="alert alert-danger"><?=e($err)?></div><?php endif;?>
<div class="card p-4 mb-4"><h2 class="h5 fw-bold"><?=e(displayName($u['name'],$u['surname']))?></h2>
<p class="text-muted">Username: <?=e(displayUsername($u['username']))?> &middot; Role: <?=$roles[(int)$u['user_role']]?> &middot; Security key: <?=$u['security_key_confirmed']?'confirmed':'pending'?></p>
<form method="post"><input type="hidden" name="action" value="profile"><div class="row g-3">
<div class="col-md-6"><label class="form-label">Phone</label><input name="phone" class="form-control" value="<?=e($u['phone']??'')?>"></div>
<div class="col-md-6"><label class="form-label">WhatsApp</label><input name="whatsapp" class="form-control" value="<?=e($u['whatsapp']??'')?>"></div>
<div class="col-md-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="<?=e($u['email']??'')?>"></div>
<div class="col-md-6"><label class="form-label">Address</label><input name="address" class="form-control" value="<?=e($u['address']??'')?>"></div>
</div><button class="btn btn-primary px-4 py-2 mt-3">Save Profile</button></form></div>
<div class="card p-4"><h2 class="h5 fw-bold">Change password</h2>
<form method="post"><input type="hidden" name="action" value="password"><div class="row g-3">
<div class="col-md-4"><label class="form-label">Current password</label><input type="password" name="current_password" class="form-control" required></div>
<div class="col-md-4"><label class="form-label">New password</label><input type="password" name="new_password" class="form-control" required minlength="8"></div>
<div class="col-md-4"><label class="form-label">Confirm new password</label><input type="password" name="confirm_password" class="form-control" required minlength="8"></div>
</div><button class="btn btn-outline-primary px-4 py-2 mt-3">Change Password</button></form></div>
<?php require_once __DIR__.'/../../includes/teacher_footer.php';
