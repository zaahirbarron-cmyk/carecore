<?php
require_once dirname(__DIR__,3).'/carecore/core/bootstrap.php';
if(empty($_SESSION['user_id'])){header('Location: /carecore/login');exit;}
$centre=getSetting($pdo,'centre_name','');$error=null;
$s=$pdo->prepare("SELECT * FROM users WHERE id=?");$s->execute([$_SESSION['user_id']]);$u=$s->fetch();
if((int)$u['must_change_password']===1){header('Location: /carecore/change-password');exit;}
if((int)$u['security_key_confirmed']===1){header('Location: '.dashboardPath((int)$u['user_role']));exit;}

function genKey(){$c='ABCDEFGHJKLMNPQRSTUVWXYZ23456789';$g=[];for($i=0;$i<4;$i++){$x='';for($j=0;$j<4;$j++)$x.=$c[random_int(0,strlen($c)-1)];$g[]=$x;}return implode('-',$g);}

if($_SERVER['REQUEST_METHOD']==='POST'){
 if(empty($_POST['saved']))$error='Please tick the acknowledgement that you have copied and saved your security key.';
 elseif(empty($_SESSION['pending_security_key_id']))$error='Your security key view expired. Refresh to generate a new one. The previous unconfirmed key has been cancelled.';
 else{
  $kid=(int)$_SESSION['pending_security_key_id'];
  $pdo->beginTransaction();
  $pdo->prepare("UPDATE user_security_keys SET confirmed_at=NOW() WHERE id=? AND user_id=? AND revoked_at IS NULL")->execute([$kid,$u['id']]);
  $pdo->prepare("UPDATE users SET security_key_confirmed=1,security_key_confirmed_at=NOW(),credentials_saved_acknowledged_at=NOW() WHERE id=?")->execute([$u['id']]);
  $pdo->commit();
  unset($_SESSION['pending_security_key_id']);
  audit($pdo,'security_key_acknowledged','user',(int)$u['id']);
  header('Location: '.dashboardPath((int)$u['user_role']));exit;
 }
}
// Generate a fresh key for this one view. Any earlier unconfirmed key is revoked,
// because only its hash was stored and it can never be shown again.
$secKey=genKey();
$pdo->beginTransaction();
$pdo->prepare("UPDATE user_security_keys SET revoked_at=NOW() WHERE user_id=? AND revoked_at IS NULL AND confirmed_at IS NULL")->execute([$u['id']]);
$pdo->prepare("INSERT INTO user_security_keys(user_id,hashed_security_key,issued_at)VALUES(?,?,NOW())")->execute([$u['id'],password_hash($secKey,PASSWORD_DEFAULT)]);
$_SESSION['pending_security_key_id']=(int)$pdo->lastInsertId();
$pdo->commit();
?>
<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Your Security Key | <?=e($centre)?></title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body class="bg-light"><main class="container py-5" style="max-width:560px"><div class="card border-0 shadow-sm rounded-4 p-4 p-md-5">
<h1 class="h4 fw-bold">Your permanent security key</h1>
<p>Hello <?=e(displayName($u['name'],$u['surname']))?>. This is your one view of your security key. It is shown now and never again. Only a hash is stored.</p>
<div class="alert alert-danger"><div class="d-flex justify-content-between align-items-center">
<code class="fs-4 fw-bold" id="k"><?=e($secKey)?></code>
<button type="button" class="btn btn-sm btn-outline-danger" onclick="navigator.clipboard.writeText(document.getElementById('k').textContent.trim())">Copy</button></div>
<p class="mb-0 mt-2">Keep it safe like a house key. You will need it to reset a forgotten password. Do not share it, not even with the Owner.</p></div>
<?php if($error):?><div class="alert alert-danger"><?=e($error)?></div><?php endif;?>
<form method="post"><div class="form-check mb-3">
<input class="form-check-input" type="checkbox" name="saved" value="1" id="saved">
<label class="form-check-label" for="saved">I have copied and saved my security key somewhere safe</label></div>
<button id="proceed" class="btn btn-primary w-100 py-2" disabled>Confirm and Go to Dashboard</button></form>
<p class="text-muted small text-center mt-3">If you close this page before confirming, this key is cancelled and a new one is generated at your next login.</p>
</div></main>
<script>document.getElementById('saved').addEventListener('change',e=>document.getElementById('proceed').disabled=!e.target.checked);</script>
</body></html>
