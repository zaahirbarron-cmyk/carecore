<?php
declare(strict_types=1);require_once dirname(__DIR__,3).'/carecore/core/bootstrap.php';
if(empty($_SESSION['user_id'])){header('Location: /carecore/login');exit;}
$centre=getSetting($pdo,'centre_name','');$s=$pdo->prepare("SELECT * FROM users WHERE id=?");$s->execute([$_SESSION['user_id']]);$u=$s->fetch();$first=(int)$u['must_change_password']===1;$error=null;
if($_SERVER['REQUEST_METHOD']==='POST'){$name=storeLower($_POST['name']??'');$surname=storeLower($_POST['surname']??'');$username=storeLower($_POST['username']??'');$pw=$_POST['password']??'';$cf=$_POST['password_confirm']??'';
 if($name===''||$username==='')$error='Name and username required.';
 elseif(!preg_match('/^[a-z0-9._-]{3,60}$/',$username))$error='Username 3-60 chars: lowercase letters, numbers, dot, underscore, dash.';
 elseif(strlen($pw)<8)$error='Password at least 8 characters.';elseif($pw!==$cf)$error='Passwords do not match.';
 else{$s=$pdo->prepare("SELECT id FROM users WHERE username=? AND id<>?");$s->execute([$username,$u['id']]);
  if($s->fetchColumn())$error='Username taken.';
  else{$pdo->prepare("UPDATE users SET name=?,surname=?,username=?,password_hash=?,must_change_password=0 WHERE id=?")->execute([$name,$surname?:null,$username,password_hash($pw,PASSWORD_DEFAULT),$u['id']]);
  $_SESSION['name']=$name;$_SESSION['surname']=$surname;$_SESSION['username']=$username;audit($pdo,$first?'first_password_change':'password_change','user',(int)$u['id']);
  if((int)$u['security_key_confirmed']!==1){header('Location: /carecore/confirm-security-key');exit;}
  header('Location: '.dashboardPath((int)$u['user_role']));exit;}}}
?>
<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Set Up Account | <?=e($centre)?></title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body class="bg-light"><main class="container py-5" style="max-width:480px"><div class="card border-0 shadow-sm rounded-4 p-4 p-md-5"><h1 class="h3 fw-bold text-center"><?=$first?'Welcome':'Change Password'?></h1><p class="text-muted text-center mb-4">Set permanent name, surname, username and password. Your security key stays the same.</p>
<?php if($error):?><div class="alert alert-danger"><?=e($error)?></div><?php endif;?>
<form method="post"><div class="mb-3"><label class="form-label">Name</label><input name="name" class="form-control" required value="<?=e($_POST['name']??($first?'':displayName($u['name'])))?>"></div>
<div class="mb-3"><label class="form-label">Surname</label><input name="surname" class="form-control" value="<?=e($_POST['surname']??($first?'':displayName($u['surname'])))?>"></div>
<div class="mb-3"><label class="form-label">Username</label><input name="username" class="form-control" required value="<?=e($_POST['username']??($first?'':$u['username']))?>"><div class="form-text">Stored lowercase. Login works with upper or lower case.</div></div>
<div class="mb-3"><label class="form-label">New password</label><input type="password" name="password" class="form-control" required></div>
<div class="mb-3"><label class="form-label">Confirm password</label><input type="password" name="password_confirm" class="form-control" required></div>
<button class="btn btn-primary w-100 py-2">Save and Continue</button></form><div class="text-center mt-3"><a href="/carecore/logout" class="small text-muted">Logout</a></div></div></main></body></html>
