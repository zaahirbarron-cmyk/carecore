<?php $pageTitle='People and Accounts';$activeMenu='users';require_once __DIR__.'/../../includes/dashboard_header.php';
$msg=null;$err=null;
// Ensure principal permissions exist (no new tables needed)
$principalPerms=[['principal.dashboard.view','View Principal Dashboard','principal'],['staff.view','View Staff','staff'],['learners.view','View Learners','learners'],['admissions.view','View Admissions','admissions'],['admissions.recommend','Recommend Admissions','admissions'],['classes.view','View Classes','classes'],['attendance.view','View Attendance','attendance'],['tasks.manage','Manage Delegations','tasks'],['parent_communication.view','View Parent Communication','communication'],['events.view','View Events','events'],['care_safety.view','View Care and Safety','care'],['leave.view','View Leave','leave'],['operations.manage','Daily Operations','operations'],['reports.submit','Submit Reports to Owner','reports']];
$ins=$pdo->prepare("INSERT IGNORE INTO permissions(name,label,module)VALUES(?,?,?)");foreach($principalPerms as $p)$ins->execute($p);
$pdo->exec("INSERT IGNORE INTO role_permissions(role_id,permission_id)SELECT r.id,p.id FROM roles r JOIN permissions p ON p.name IN('".implode("','",array_column($principalPerms,0))."') WHERE r.name='principal'");
$teacherPerms=[['teacher.dashboard.view','View Teacher Dashboard','teacher'],['classes.view_assigned','View Assigned Classes','classes'],['learners.view_assigned','View Assigned Learners','learners'],['attendance.capture','Capture Attendance','attendance'],['teaching_plans.manage','Manage Teaching Plans','academic'],['observations.manage','Manage Observations','academic'],['progress_reports.prepare','Prepare Progress Reports','academic'],['parent_communication.respond','Respond to Parents','communication'],['tasks.view_assigned','View Assigned Tasks','tasks'],['incidents.report','Report Incidents','care'],['daily_reports.submit','Submit Daily Classroom Reports','operations'],['events.view','View Events','events'],['leave.request','Request Leave','leave']];
$ins=$pdo->prepare("INSERT IGNORE INTO permissions(name,label,module)VALUES(?,?,?)");foreach($teacherPerms as $p)$ins->execute($p);
$pdo->exec("INSERT IGNORE INTO role_permissions(role_id,permission_id)SELECT r.id,p.id FROM roles r JOIN permissions p ON p.name IN('".implode("','",array_column($teacherPerms,0))."') WHERE r.name='teacher'");

if($_SERVER['REQUEST_METHOD']==='POST'){
 $action=$_POST['action']??'';
 if($action==='create_staff'){
  $newRole=(int)($_POST['new_role']??2);if(!in_array($newRole,[2,3],true))$newRole=2;$roleLabel=$newRole===2?'Principal':'Teacher';$roleName=$newRole===2?'principal':'teacher';
  $name=storeLower($_POST['name']??'');$surname=storeLower($_POST['surname']??'');$username=storeLower($_POST['username']??'');
  $temp=$_POST['temp_password']??'';$confirm=$_POST['temp_password_confirm']??'';
  if($name===''||$username==='')$err='Name and username are required.';
  elseif(!preg_match('/^[a-z0-9._-]{3,60}$/',$username))$err='Username must be 3-60 characters: letters, numbers, dot, underscore, dash.';
  elseif(strlen($temp)<8)$err='Temporary password must be at least 8 characters.';
  elseif($temp!==$confirm)$err='Temporary passwords do not match.';
  else{
   $s=$pdo->prepare("SELECT id FROM users WHERE username=?");$s->execute([$username]);
   if($s->fetchColumn())$err='That username is already taken.';
   else{
    $s=$pdo->prepare("SELECT id FROM roles WHERE name=?");$s->execute([$roleName]);$roleId=(int)$s->fetchColumn();
    $pdo->beginTransaction();
    $pdo->prepare("INSERT INTO users(role_id,user_role,name,surname,username,password_hash,must_change_password,security_key_confirmed,is_active)VALUES(?,?,?,?,?,?,1,0,1)")
        ->execute([$roleId,$newRole,$name,$surname?:null,$username,password_hash($temp,PASSWORD_DEFAULT)]);
    $uid=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO user_profiles(user_id)VALUES(?)")->execute([$uid]);
    $pdo->commit();
    audit($pdo,$roleName.'_account_created','user',$uid,'Created by Owner. Temp password set by Owner. Security key revealed to account holder on first login.');
    $msg=$roleLabel.' account created for '.displayName($name,$surname).' (username: '.displayUsername($username).'). Give them the temporary password you set. On first login they must change it, then they will see their security key once and must acknowledge saving it.';
   }
  }
 }
 if($action==='toggle_active'){
  $uid=(int)$_POST['user_id'];
  if($uid===(int)$_SESSION['user_id'])$err='You cannot deactivate yourself.';
  else{$s=$pdo->prepare("SELECT user_role,is_active FROM users WHERE id=?");$s->execute([$uid]);$t=$s->fetch();
   if(!$t||(int)$t['user_role']===1)$err='Owner accounts cannot be changed here.';
   else{$new=(int)$t['is_active']===1?0:1;$pdo->prepare("UPDATE users SET is_active=? WHERE id=?")->execute([$new,$uid]);
   audit($pdo,$new?'account_activated':'account_deactivated','user',$uid);$msg=$new?'Account activated.':'Account deactivated. They can no longer log in.';}}
 }
 if($action==='reset_temp'){
  $uid=(int)$_POST['user_id'];$temp=$_POST['temp_password']??'';
  if(strlen($temp)<8)$err='Temporary password must be at least 8 characters.';
  else{$s=$pdo->prepare("SELECT user_role FROM users WHERE id=?");$s->execute([$uid]);$t=$s->fetch();
   if(!$t||(int)$t['user_role']===1)$err='Owner accounts cannot be reset here.';
   else{$pdo->prepare("UPDATE users SET password_hash=?,must_change_password=1 WHERE id=?")->execute([password_hash($temp,PASSWORD_DEFAULT),$uid]);
   audit($pdo,'temp_password_reset_by_owner','user',$uid);$msg='Temporary password set. They must change it at next login. Their security key stays the same.';}}
 }
}
$q=storeLower($_GET['q']??'');$role=$_GET['role']??'';
$sql="SELECT * FROM users WHERE deleted_at IS NULL";$args=[];
if($q){$sql.=" AND (username LIKE ? OR name LIKE ? OR surname LIKE ?)";$args=array_fill(0,3,"%$q%");}
if($role!==''){$sql.=" AND user_role=?";$args[]=(int)$role;}
$sql.=" ORDER BY user_role,name LIMIT 100";$s=$pdo->prepare($sql);$s->execute($args);$users=$s->fetchAll();
$roles=[0=>'Parent/Caregiver',1=>'Owner',2=>'Principal',3=>'Teacher'];
$principalCount=(int)$pdo->query("SELECT COUNT(*) FROM users WHERE user_role=2 AND deleted_at IS NULL AND is_active=1")->fetchColumn();
?>
<?php if($msg):?><div class="alert alert-success"><?=e($msg)?></div><?php endif;?>
<?php if($err):?><div class="alert alert-danger"><?=e($err)?></div><?php endif;?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
<div><h2 class="h5 fw-bold mb-1">People and Accounts</h2>
<p class="text-muted mb-0">Create Principal or Teacher accounts. Parents register themselves, staff never do.</p></div>
<button type="button" class="btn btn-primary px-4 py-2" data-bs-toggle="modal" data-bs-target="#createStaffModal">+ Create Principal or Teacher</button>
</div>

<div class="modal fade" id="createStaffModal" tabindex="-1" aria-labelledby="createStaffModalLabel" aria-hidden="true">
<div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content">
<form method="post"><input type="hidden" name="action" value="create_staff">
<div class="modal-header"><h2 class="modal-title h5 fw-bold" id="createStaffModalLabel">Create Principal or Teacher account</h2>
<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
<div class="modal-body">
<p class="text-muted">Owner creates the account and sets the temporary password. They change it on first login, then see their permanent security key once and must acknowledge copying and saving it. The key is never shown to the Owner. Principal can also create Teachers from the Principal dashboard.</p>
<?php if($principalCount>0):?><div class="alert alert-warning py-2">There is already <?=$principalCount?> active Principal account<?=$principalCount>1?'s':''?>. You may still create another if needed.</div><?php endif;?>
<div class="row g-3">
<div class="col-md-6"><label class="form-label">Name *</label><input name="name" class="form-control" required value="<?=e(($_POST['action']??'')==='create_staff'?($_POST['name']??''):'')?>"></div>
<div class="col-md-6"><label class="form-label">Surname</label><input name="surname" class="form-control" value="<?=e(($_POST['action']??'')==='create_staff'?($_POST['surname']??''):'')?>"></div>
<div class="col-md-6"><label class="form-label">Username *</label><input name="username" class="form-control" required placeholder="e.g. principal" value="<?=e(($_POST['action']??'')==='create_staff'?($_POST['username']??''):'')?>"></div>
<div class="col-md-6"><label class="form-label">Role</label><select name="new_role" class="form-select">
<option value="2" <?=(($_POST['new_role']??'2')==='2')?'selected':''?>>Principal (2)</option>
<option value="3" <?=(($_POST['new_role']??'')==='3')?'selected':''?>>Teacher (3)</option></select></div>
<div class="col-md-6"><label class="form-label">Temporary password *</label><input type="password" name="temp_password" class="form-control" required minlength="8"></div>
<div class="col-md-6"><label class="form-label">Confirm temporary password *</label><input type="password" name="temp_password_confirm" class="form-control" required minlength="8"></div>
</div></div>
<div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
<button class="btn btn-primary px-4">Create Account</button></div>
</form></div></div></div>
<?php if($err&&($_POST['action']??'')==='create_staff'):?><script>document.addEventListener('DOMContentLoaded',function(){new bootstrap.Modal(document.getElementById('createStaffModal')).show();});</script><?php endif;?>


<form class="card p-3 mb-3"><div class="row g-2"><div class="col-md-6"><input name="q" class="form-control" placeholder="Search name or username" value="<?=e($q)?>"></div>
<div class="col-md-4"><select name="role" class="form-select"><option value="">All roles</option><?php foreach($roles as $k=>$v):?><option value="<?=$k?>" <?=$role===(string)$k?'selected':''?>><?=$v?></option><?php endforeach;?></select></div>
<div class="col-md-2"><button class="btn btn-primary w-100">Search</button></div></div></form>

<div class="card p-4"><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Status</th><th>First login</th><th>Actions</th></tr></thead><tbody>
<?php foreach($users as $u):?><tr>
<td><?=e(displayName($u['name'],$u['surname']))?></td><td><?=e(displayUsername($u['username']))?></td><td><?=$roles[(int)$u['user_role']]?></td>
<td><?=$u['is_active']?'<span class="badge bg-success">Active</span>':'<span class="badge bg-secondary">Inactive</span>'?></td>
<td class="small"><?=$u['must_change_password']?'Temp password pending':($u['security_key_confirmed']?'Complete':'Security key pending')?><div class="text-muted"><?=e($u['last_login_at']??'Never logged in')?></div></td>
<td><?php if((int)$u['user_role']!==1):?>
<div class="d-flex flex-wrap gap-1">
<form method="post"><input type="hidden" name="action" value="toggle_active"><input type="hidden" name="user_id" value="<?=$u['id']?>">
<button class="btn btn-sm btn-outline-<?=$u['is_active']?'danger':'success'?>"><?=$u['is_active']?'Deactivate':'Activate'?></button></form>
<button class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#reset<?=$u['id']?>">Set temp password</button>
</div>
<form method="post" class="collapse mt-2" id="reset<?=$u['id']?>"><input type="hidden" name="action" value="reset_temp"><input type="hidden" name="user_id" value="<?=$u['id']?>">
<div class="input-group"><input type="password" name="temp_password" class="form-control" placeholder="New temp password" minlength="8" required><button class="btn btn-primary">Set</button></div></form>
<?php else:?><span class="text-muted small">Owner</span><?php endif;?></td></tr><?php endforeach;?>
</tbody></table></div>
<p class="text-muted small mb-0">Principal can also create Teachers. Parents are created through Admissions approval. No public registration for staff roles.</p></div>
<?php require_once __DIR__.'/../../includes/dashboard_footer.php';
