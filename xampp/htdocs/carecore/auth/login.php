<?php
declare(strict_types=1);require_once dirname(__DIR__,3).'/carecore/core/bootstrap.php';
if(!empty($_SESSION['user_id'])){header('Location: '.dashboardPath((int)$_SESSION['user_role']));exit;}
$centre=getSetting($pdo,'centre_name','');$error=null;
if($_SERVER['REQUEST_METHOD']==='POST'){$username=storeLower($_POST['username']??'');$password=$_POST['password']??'';
 // basic attempt protection: 5 failures in 15 min for username
 $s=$pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE username=? AND was_successful=0 AND created_at>DATE_SUB(NOW(),INTERVAL 15 MINUTE)");$s->execute([$username]);
 if((int)$s->fetchColumn()>=5)$error='Too many failed attempts. Wait 15 minutes or use your security key.';
 else{$s=$pdo->prepare("SELECT * FROM users WHERE username=? AND deleted_at IS NULL LIMIT 1");$s->execute([$username]);$u=$s->fetch();$ok=$u&&password_verify($password,$u['password_hash']);
 $pdo->prepare("INSERT INTO login_attempts(username,user_id,was_successful,ip_address,user_agent)VALUES(?,?,?,?,?)")->execute([$username,$u['id']??null,$ok?1:0,$_SERVER['REMOTE_ADDR']??null,substr($_SERVER['HTTP_USER_AGENT']??'',0,255)]);
 if(!$ok)$error='Invalid username or password.';elseif((int)$u['is_active']!==1)$error='Account deactivated. Contact the centre.';
 else{session_regenerate_id(true);$_SESSION['user_id']=(int)$u['id'];$_SESSION['name']=$u['name'];$_SESSION['surname']=$u['surname'];$_SESSION['username']=$u['username'];$_SESSION['user_role']=(int)$u['user_role'];
 $pdo->prepare("UPDATE users SET last_login_at=NOW() WHERE id=?")->execute([$u['id']]);audit($pdo,'login','user',(int)$u['id']);
 if((int)$u['must_change_password']===1){header('Location: /carecore/change-password');exit;}
 if((int)$u['security_key_confirmed']!==1){header('Location: /carecore/confirm-security-key');exit;}
 header('Location: '.dashboardPath((int)$u['user_role']));exit;}}}
?> <?php $pageTitle='Login';$activeAuth='login';require_once __DIR__.'/../includes/public_header.php';?>
<main class="container py-5" style="max-width:440px"><div class="card border-0 shadow-sm rounded-4 p-4 p-md-5"><h1 class="h3 fw-bold text-center"><?=e($centre)?></h1><p class="text-muted text-center mb-4">Sign in</p>
<?php if($error):?><div class="alert alert-danger"><?=e($error)?></div><?php endif;?>
<form method="post"><div class="mb-3"><label class="form-label">Username</label><input name="username" class="form-control" required autofocus value="<?=e($_POST['username']??'')?>"></div>
<div class="mb-3"><label class="form-label">Password</label><div class="input-group"><input type="password" id="password" name="password" class="form-control" required><button type="button" class="btn btn-outline-secondary" id="toggle">Show</button></div></div>
<button class="btn btn-primary w-100 py-2">Login</button></form>
<div class="text-center mt-3"><a href="/carecore/reset-password" class="small text-decoration-none">Forgot password? Use your security key</a></div>
<div class="text-center mt-2"><a href="/carecore/register" class="small text-decoration-none">Parent/Caregiver? Register here</a></div>
<div class="text-center mt-2"><a href="/carecore/home" class="small text-muted text-decoration-none">Back to website</a></div></div></main>
<script>document.getElementById('toggle').onclick=function(){let i=document.getElementById('password');i.type=i.type==='password'?'text':'password';this.textContent=i.type==='password'?'Show':'Hide';};</script>
<?php require_once __DIR__.'/../includes/public_footer.php';?>

