<?php
declare(strict_types=1);require_once dirname(__DIR__,3).'/carecore/core/bootstrap.php';
if(!empty($_SESSION['user_id'])){header('Location: '.dashboardPath((int)$_SESSION['user_role']));exit;}
require_once __DIR__.'/../includes/parent_schema.php';ensureParentSchema($pdo);
$centre=getSetting($pdo,'centre_name','');$theme=getTheme($pdo);$error=null;
if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));
// Parent permissions (account level). Child-level permissions arrive with Families module.
$perms=[['parent.dashboard.view','View Parent Dashboard','parent'],['children.view_linked','View Linked Children','parent'],['admissions.apply','Apply for Admission','admissions'],['attendance.view_linked','View Linked Attendance','attendance'],['finance.view_linked','View Linked Finance','finance'],['progress_reports.view_published','View Published Reports','academic'],['communication.message','Message School','communication'],['events.register','Register for Events','events'],['consent.submit','Submit Consent','consent']];
try{$ins=$pdo->prepare("INSERT IGNORE INTO permissions(name,label,module)VALUES(?,?,?)");foreach($perms as $p)$ins->execute($p);
$pdo->exec("INSERT IGNORE INTO role_permissions(role_id,permission_id)SELECT r.id,p.id FROM roles r JOIN permissions p ON p.name IN('".implode("','",array_column($perms,0))."') WHERE r.name='parent'");}catch(Throwable $e){}
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($_SESSION['csrf'],$_POST['csrf']??''))$error='Session expired. Please try again.';
 elseif(!empty($_POST['website']))$error='Registration could not be completed.';
 else{
  $name=storeLower($_POST['name']??'');$surname=storeLower($_POST['surname']??'');$username=storeLower($_POST['username']??'');
  $relationship=storeLower($_POST['relationship_to_child']??'');$phone=trim($_POST['phone']??'');$whatsapp=trim($_POST['whatsapp']??'');$email=storeLower($_POST['email']??'');
  $pw=$_POST['password']??'';$cf=$_POST['password_confirm']??'';
  if($name===''||$surname===''||$username===''||$relationship==='')$error='Name, surname, username and your relationship to the child are required.';
  elseif(!preg_match('/^[a-z0-9._-]{3,60}$/',$username))$error='Username must be 3-60 characters: letters, numbers, dot, underscore, dash.';
  elseif($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))$error='Please enter a valid email address, or leave it blank.';
  elseif(strlen($pw)<8)$error='Password must be at least 8 characters.';
  elseif($pw!==$cf)$error='Passwords do not match.';
  elseif(empty($_POST['accept']))$error='Please confirm you understand your account is a Parent/Caregiver account.';
  else{
   $s=$pdo->prepare("SELECT id FROM users WHERE username=?");$s->execute([$username]);
   if($s->fetchColumn())$error='That username is already taken. Please choose another.';
   else{
    $roleId=(int)$pdo->query("SELECT id FROM roles WHERE name='parent'")->fetchColumn();
    $pdo->beginTransaction();
    // Role is forced to Parent (0) server-side. Browser can never choose Owner/Principal/Teacher.
    // Parent chose own password, so must_change_password=0. Security key still shown once next.
    $pdo->prepare("INSERT INTO users(role_id,user_role,name,surname,username,password_hash,must_change_password,security_key_confirmed,is_active)VALUES(?,0,?,?,?,?,0,0,1)")
        ->execute([$roleId,$name,$surname,$username,password_hash($pw,PASSWORD_DEFAULT)]);
    $uid=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO user_profiles(user_id,phone,whatsapp,email,relationship_to_child)VALUES(?,?,?,?,?)")->execute([$uid,$phone?:null,$whatsapp?:null,$email?:null,$relationship]);
    $pdo->commit();
    audit($pdo,'parent_registered','user',$uid,'Self-registered Parent/Caregiver account. Own password chosen, no forced change. Security key pending acknowledgement.');
    session_regenerate_id(true);
    $_SESSION['user_id']=$uid;$_SESSION['name']=$name;$_SESSION['surname']=$surname;$_SESSION['username']=$username;$_SESSION['user_role']=0;
    header('Location: /carecore/confirm-security-key');exit;
   }
  }
 }
}
?> <?php $pageTitle='Register';$activeAuth='register';require_once __DIR__.'/../includes/public_header.php';?>
<main class="container py-5" style="max-width:620px"><div class="card border-0 shadow-sm rounded-4 p-4 p-md-5">
<h1 class="h3 fw-bold text-center"><?=e($centre)?></h1><p class="text-muted text-center">Parent / Caregiver Registration</p>
<p class="small text-muted text-center">Create your own account. You choose your password. Next you will see your permanent security key once, keep it safe like a house key. Each caregiver registers separately, no shared family login.</p>
<?php if($error):?><div class="alert alert-danger"><?=e($error)?></div><?php endif;?>
<form method="post"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>">
<input type="text" name="website" class="d-none" tabindex="-1" autocomplete="off">
<div class="row g-3">
<div class="col-md-6"><label class="form-label">Name *</label><input name="name" class="form-control" required value="<?=e($_POST['name']??'')?>"></div>
<div class="col-md-6"><label class="form-label">Surname *</label><input name="surname" class="form-control" required value="<?=e($_POST['surname']??'')?>"></div>
<div class="col-md-6"><label class="form-label">Username *</label><input name="username" class="form-control" required value="<?=e($_POST['username']??'')?>"><div class="form-text">You will log in with this. No email needed.</div></div>
<div class="col-md-6"><label class="form-label">Your relationship to the child *</label><input name="relationship_to_child" class="form-control" required placeholder="Mother, Father, Guardian..." value="<?=e($_POST['relationship_to_child']??'')?>"><div class="form-text">Saved to your profile and used on every application.</div></div>
<div class="col-md-6"><label class="form-label">Phone</label><input name="phone" class="form-control" value="<?=e($_POST['phone']??'')?>"></div>
<div class="col-md-6"><label class="form-label">WhatsApp</label><input name="whatsapp" class="form-control" value="<?=e($_POST['whatsapp']??'')?>"></div>
<div class="col-md-6"><label class="form-label">Email (optional)</label><input type="email" name="email" class="form-control" value="<?=e($_POST['email']??'')?>"></div>
<div class="col-md-6"><label class="form-label">Password *</label><div class="input-group"><input type="password" id="password" name="password" class="form-control" required minlength="8"><button type="button" class="btn btn-outline-secondary" id="toggle">Show</button></div></div>
<div class="col-md-6"><label class="form-label">Confirm password *</label><input type="password" name="password_confirm" class="form-control" required minlength="8"></div>
</div>
<div class="form-check mt-3"><input class="form-check-input" type="checkbox" name="accept" value="1" id="accept"><label class="form-check-label" for="accept">I understand this creates a Parent/Caregiver account only, and my child will be linked after verification by the centre</label></div>
<button class="btn btn-primary w-100 py-2 mt-3">Register</button></form>
<div class="text-center mt-3"><a href="/carecore/login" class="small text-decoration-none">Already have an account? Login</a></div>
<div class="text-center mt-2"><a href="/carecore/home" class="small text-muted text-decoration-none">Back to website</a></div>
</div></main>
<?php require_once __DIR__.'/../includes/public_footer.php';?>
<script>document.getElementById('toggle').onclick=function(){let i=document.getElementById('password');i.type=i.type==='password'?'text':'password';this.textContent=i.type==='password'?'Show':'Hide';};</script>
