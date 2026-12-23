<?php
declare(strict_types=1);session_start();
$backend=dirname(__DIR__,2).'/carecore';$config=$backend.'/config/database.php';$lock=$backend.'/storage/installed.lock';$mig=$backend.'/database/migrations';
function h($v){return htmlspecialchars($v??'',ENT_QUOTES,'UTF-8');}
if(file_exists($lock)&&file_exists($config)&&empty($_SESSION['setup_ack_pending'])){http_response_code(403);echo '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><main class="container py-5" style="max-width:560px"><div class="card p-5 text-center shadow-sm"><h1 class="h4">Already installed</h1><p class="text-muted">Setup is locked. Delete or rename setup.php before go-live.</p><a class="btn btn-primary" href="/carecore/login">Proceed to Login</a></div></main>';exit;}
foreach(['config','core','database','database/migrations','modules','storage','storage/uploads','storage/logs','storage/backups'] as $d){$p=$backend.'/'.$d;if(!is_dir($p))mkdir($p,0775,true);}
$error=null;$done=false;$tempUser=null;$tempPass=null;$secKey=null;
function genKey(){$c='ABCDEFGHJKLMNPQRSTUVWXYZ23456789';$g=[];for($i=0;$i<4;$i++){$x='';for($j=0;$j<4;$j++)$x.=$c[random_int(0,strlen($c)-1)];$g[]=$x;}return implode('-',$g);}
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='acknowledge'){
 if(empty($_POST['saved']))$error='Please tick the acknowledgement.';
 else{$db=require $config;$pdo=new PDO("mysql:host={$db['host']};dbname={$db['dbname']};charset=utf8mb4",$db['username'],$db['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 $pdo->prepare("UPDATE users SET credentials_saved_acknowledged_at=NOW() WHERE id=?")->execute([$_SESSION['setup_owner_id']]);
 $pdo->prepare("INSERT INTO installation_settings(setting_key,setting_value)VALUES('credentials_acknowledged_at',?)ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")->execute([date('Y-m-d H:i:s')]);
 unset($_SESSION['setup_ack_pending'],$_SESSION['setup_owner_id']);header('Location: /carecore/login');exit;}}
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='install'){
 $centre=trim($_POST['centre_name']??'');$host=trim($_POST['db_host']??'127.0.0.1');$dbname=trim($_POST['db_name']??'carecore_db');$user=trim($_POST['db_user']??'root');$pass=$_POST['db_pass']??'';
 try{if($centre==='')throw new RuntimeException('Enter your centre name.');
 foreach(['001_foundation.php','002_organisation.php','003_website_cms.php'] as $f)if(!file_exists("$mig/$f"))throw new RuntimeException("Missing migration $f in backend database/migrations.");
 try{$pdo=new PDO("mysql:host=$host;charset=utf8mb4",$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbname` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");}
 catch(Throwable $e){throw new RuntimeException('Could not create database. On hosting, create the database in cPanel first, create a database user, assign it, then enter those details here. Error: '.$e->getMessage());}
 $pdo->exec("USE `$dbname`");$pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,migration VARCHAR(190) UNIQUE,ran_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)ENGINE=InnoDB");
 foreach(['001_foundation.php','002_organisation.php','003_website_cms.php'] as $f){$s=$pdo->prepare("SELECT id FROM schema_migrations WHERE migration=?");$s->execute([$f]);if($s->fetchColumn())continue;$m=require "$mig/$f";$m($pdo);$pdo->prepare("INSERT INTO schema_migrations(migration)VALUES(?)")->execute([$f]);}
 $pdo->prepare("UPDATE organisation_profile SET organisation_name=?")->execute([$centre]);
 $pdo->prepare("INSERT INTO system_settings(setting_key,setting_value,setting_group)VALUES('centre_name',?,'general')ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")->execute([$centre]);
 $pdo->prepare("INSERT INTO website_settings(setting_key,setting_value)VALUES('site_title',?)ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")->execute([$centre]);
 $roleId=(int)$pdo->query("SELECT id FROM roles WHERE name='owner'")->fetchColumn();
 $s=$pdo->prepare("SELECT id,must_change_password FROM users WHERE user_role=1 LIMIT 1");$s->execute();$existing=$s->fetch(PDO::FETCH_ASSOC);
 if(!$existing||(int)$existing['must_change_password']===1){$tempUser='owner'.random_int(100,999);$tempPass=bin2hex(random_bytes(6));$secKey=genKey();$pdo->beginTransaction();
  if(!$existing){$pdo->prepare("INSERT INTO users(role_id,user_role,name,surname,username,password_hash,must_change_password,security_key_confirmed,is_active)VALUES(?,1,'temp','owner',?,?,1,0,1)")->execute([$roleId,$tempUser,password_hash($tempPass,PASSWORD_DEFAULT)]);$oid=(int)$pdo->lastInsertId();$pdo->prepare("INSERT INTO user_profiles(user_id)VALUES(?)")->execute([$oid]);}
  else{$oid=(int)$existing['id'];$pdo->prepare("UPDATE users SET username=?,password_hash=?,security_key_confirmed=0,security_key_confirmed_at=NULL,credentials_saved_acknowledged_at=NULL WHERE id=?")->execute([$tempUser,password_hash($tempPass,PASSWORD_DEFAULT),$oid]);$pdo->prepare("UPDATE user_security_keys SET revoked_at=NOW() WHERE user_id=? AND revoked_at IS NULL")->execute([$oid]);}
  $pdo->prepare("INSERT INTO user_security_keys(user_id,hashed_security_key,issued_at)VALUES(?,?,NOW())")->execute([$oid,password_hash($secKey,PASSWORD_DEFAULT)]);$pdo->commit();$_SESSION['setup_owner_id']=$oid;}
 $pdo->prepare("INSERT INTO installation_settings(setting_key,setting_value)VALUES('is_installed','1'),('installed_at',?)ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")->execute([date('Y-m-d H:i:s')]);
 file_put_contents($config,"<?php\nreturn ['host'=>".var_export($host,true).",'dbname'=>".var_export($dbname,true).",'username'=>".var_export($user,true).",'password'=>".var_export($pass,true)."];\n");
 file_put_contents($lock,date('Y-m-d H:i:s'));$_SESSION['setup_ack_pending']=1;$done=true;
 }catch(Throwable $e){if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();$error=$e->getMessage();}}
?>
<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Setup</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body class="bg-light"><main class="container py-5" style="max-width:760px"><div class="card border-0 shadow-sm rounded-4 p-4 p-md-5"><h1 class="h3 fw-bold mb-3">Installation Setup</h1>
<?php if($error):?><div class="alert alert-danger"><?=h($error)?></div><?php endif;?>
<?php if(!$done):?><form method="post"><input type="hidden" name="action" value="install">
<div class="mb-3"><label class="form-label">Centre / organisation name *</label><input name="centre_name" class="form-control" required placeholder="e.g. Sunshine Creche"><div class="form-text">Stored in the database, used across website and dashboards. Nothing is hardcoded.</div></div>
<div class="row g-3"><div class="col-md-6"><label class="form-label">Database host</label><input name="db_host" class="form-control" value="127.0.0.1"></div><div class="col-md-6"><label class="form-label">Database name</label><input name="db_name" class="form-control" value="carecore_db"></div><div class="col-md-6"><label class="form-label">Database username</label><input name="db_user" class="form-control" value="root"></div><div class="col-md-6"><label class="form-label">Database password</label><input type="password" name="db_pass" class="form-control"></div></div>
<p class="text-muted small mt-3">XAMPP defaults shown. On hosting, create database/user in cPanel first if automatic creation is not allowed.</p><button class="btn btn-primary w-100 py-2">Install</button></form>
<?php else:?><div class="alert alert-success text-center py-3"><strong class="fs-5">Setup Complete</strong><div class="small">Installed and ready.</div></div>
<?php if($tempUser):?><div class="alert alert-warning"><strong>Save these Owner details now. Shown once and never again.</strong><hr>
<div class="d-flex justify-content-between mb-2"><span>Username: <code id="u"><?=h($tempUser)?></code></span><button type="button" class="btn btn-sm btn-outline-dark" onclick="copyText('u')">Copy</button></div>
<div class="d-flex justify-content-between"><span>Temp password: <code id="p"><?=h($tempPass)?></code></span><button type="button" class="btn btn-sm btn-outline-dark" onclick="copyText('p')">Copy</button></div><div class="small mt-2">Forced change on first login.</div></div>
<div class="alert alert-danger"><strong>Your permanent Security Key:</strong><div class="d-flex justify-content-between my-2"><code class="fs-4 fw-bold" id="k"><?=h($secKey)?></code><button type="button" class="btn btn-sm btn-outline-danger" onclick="copyText('k')">Copy</button></div>
<p class="mb-0">Displayed just once and never again. Only a hash is stored. Keep it safe like a house key. It will not be replaced during first-login password change.</p></div>
<form method="post"><input type="hidden" name="action" value="acknowledge"><div class="form-check mt-3"><input class="form-check-input" type="checkbox" name="saved" value="1" id="saved"><label class="form-check-label" for="saved">I have copied my temp password and security key somewhere safe</label></div>
<button id="proceed" class="btn btn-primary w-100 py-2 mt-3" disabled>Proceed to Login</button><p class="text-muted text-center small mt-2">Acknowledgement is stored in the database.</p></form>
<script>function copyText(id){navigator.clipboard.writeText(document.getElementById(id).textContent.trim());}document.getElementById('saved').addEventListener('change',e=>document.getElementById('proceed').disabled=!e.target.checked);</script>
<?php endif;endif;?></div></main></body></html>
