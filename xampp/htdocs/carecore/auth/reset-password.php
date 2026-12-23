<?php
require_once dirname(__DIR__,3).'/carecore/core/bootstrap.php';
$centre=getSetting($pdo,'centre_name','');$error=null;$success=null;
if($_SERVER['REQUEST_METHOD']==='POST'){$username=storeLower($_POST['username']??'');$key=strtoupper(trim($_POST['security_key']??''));$pw=$_POST['password']??'';$cf=$_POST['password_confirm']??'';
 if(strlen($pw)<8)$error='Password at least 8 characters.';elseif($pw!==$cf)$error='Passwords do not match.';
 else{$s=$pdo->prepare("SELECT u.id,k.id kid,k.hashed_security_key FROM users u JOIN user_security_keys k ON k.user_id=u.id AND k.revoked_at IS NULL WHERE u.username=? AND u.deleted_at IS NULL LIMIT 1");$s->execute([$username]);$r=$s->fetch();
  if(!$r||!password_verify($key,$r['hashed_security_key']))$error='Invalid username or security key.';
  else{$pdo->prepare("UPDATE users SET password_hash=?,must_change_password=0 WHERE id=?")->execute([password_hash($pw,PASSWORD_DEFAULT),$r['id']]);
  $pdo->prepare("UPDATE user_security_keys SET last_used_at=NOW() WHERE id=?")->execute([$r['kid']]);
  $pdo->prepare("INSERT INTO password_resets(user_id,reset_method,ip_address,completed_at)VALUES(?,'security_key',?,NOW())")->execute([$r['id'],$_SERVER['REMOTE_ADDR']??null]);
  $success='Password reset. You can now log in.';}}}
?>
<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Reset Password | <?=e($centre)?></title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body class="bg-light"><main class="container py-5" style="max-width:460px"><div class="card border-0 shadow-sm rounded-4 p-4 p-md-5"><h1 class="h4 fw-bold text-center">Reset password</h1><p class="text-muted text-center">Use your permanent security key.</p>
<?php if($error):?><div class="alert alert-danger"><?=e($error)?></div><?php endif;?><?php if($success):?><div class="alert alert-success"><?=e($success)?> <a href="/carecore/login">Login</a></div><?php endif;?>
<form method="post"><div class="mb-3"><label class="form-label">Username</label><input name="username" class="form-control" required></div>
<div class="mb-3"><label class="form-label">Security key</label><input name="security_key" class="form-control" required placeholder="XXXX-XXXX-XXXX-XXXX"></div>
<div class="mb-3"><label class="form-label">New password</label><input type="password" name="password" class="form-control" required></div>
<div class="mb-3"><label class="form-label">Confirm password</label><input type="password" name="password_confirm" class="form-control" required></div>
<button class="btn btn-primary w-100 py-2">Reset Password</button></form></div></main></body></html>
