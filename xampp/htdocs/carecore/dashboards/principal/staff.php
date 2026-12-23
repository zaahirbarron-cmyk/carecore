<?php $pageTitle='Staff and Teachers';$activeMenu='staff';require_once __DIR__.'/../../includes/principal_header.php';
if(!userCan($pdo,'staff.view')&&(int)$_SESSION['user_role']!==1){http_response_code(403);die('You do not have permission to view staff. Ask the Owner.');}
$msg=null;$err=null;
// Ensure teacher permissions exist
$teacherPerms=[['teacher.dashboard.view','View Teacher Dashboard','teacher'],['classes.view_assigned','View Assigned Classes','classes'],['learners.view_assigned','View Assigned Learners','learners'],['attendance.capture','Capture Attendance','attendance'],['teaching_plans.manage','Manage Teaching Plans','academic'],['observations.manage','Manage Observations','academic'],['progress_reports.prepare','Prepare Progress Reports','academic'],['parent_communication.respond','Respond to Parents','communication'],['tasks.view_assigned','View Assigned Tasks','tasks'],['incidents.report','Report Incidents','care'],['daily_reports.submit','Submit Daily Classroom Reports','operations'],['events.view','View Events','events'],['leave.request','Request Leave','leave']];
$ins=$pdo->prepare("INSERT IGNORE INTO permissions(name,label,module)VALUES(?,?,?)");foreach($teacherPerms as $p)$ins->execute($p);
$pdo->exec("INSERT IGNORE INTO role_permissions(role_id,permission_id)SELECT r.id,p.id FROM roles r JOIN permissions p ON p.name IN('".implode("','",array_column($teacherPerms,0))."') WHERE r.name='teacher'");

if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='create_teacher'){
 // Principal (2) and Owner oversight (1) may create Teachers only. Never Owner/Principal.
 $name=storeLower($_POST['name']??'');$surname=storeLower($_POST['surname']??'');$username=storeLower($_POST['username']??'');
 $temp=$_POST['temp_password']??'';$confirm=$_POST['temp_password_confirm']??'';
 if($name===''||$username==='')$err='Name and username are required.';
 elseif(!preg_match('/^[a-z0-9._-]{3,60}$/',$username))$err='Username must be 3-60 characters: letters, numbers, dot, underscore, dash.';
 elseif(strlen($temp)<8)$err='Temporary password must be at least 8 characters.';
 elseif($temp!==$confirm)$err='Temporary passwords do not match.';
 else{$s=$pdo->prepare("SELECT id FROM users WHERE username=?");$s->execute([$username]);
  if($s->fetchColumn())$err='That username is already taken.';
  else{$roleId=(int)$pdo->query("SELECT id FROM roles WHERE name='teacher'")->fetchColumn();
   $pdo->beginTransaction();
   $pdo->prepare("INSERT INTO users(role_id,user_role,name,surname,username,password_hash,must_change_password,security_key_confirmed,is_active)VALUES(?,3,?,?,?,?,1,0,1)")
       ->execute([$roleId,$name,$surname?:null,$username,password_hash($temp,PASSWORD_DEFAULT)]);
   $uid=(int)$pdo->lastInsertId();$pdo->prepare("INSERT INTO user_profiles(user_id)VALUES(?)")->execute([$uid]);$pdo->commit();
   audit($pdo,'teacher_account_created','user',$uid,'Created by '.((int)$_SESSION['user_role']===1?'Owner':'Principal').'. Temp password set by creator. Security key revealed to Teacher on first login.');
   $msg='Teacher account created for '.displayName($name,$surname).' (username: '.displayUsername($username).'). Give them the temporary password you set. On first login they must change it, then they will see their security key once and must acknowledge saving it.';}}
}
$q=storeLower($_GET['q']??'');
$sql="SELECT * FROM users WHERE deleted_at IS NULL AND user_role IN(2,3)";$args=[];
if($q){$sql.=" AND (username LIKE ? OR name LIKE ? OR surname LIKE ?)";$args=array_fill(0,3,"%$q%");}
$sql.=" ORDER BY user_role,name";$s=$pdo->prepare($sql);$s->execute($args);$staff=$s->fetchAll();
$roles=[2=>'Principal',3=>'Teacher'];?>
<?php if($msg):?><div class="alert alert-success"><?=e($msg)?></div><?php endif;?>
<?php if($err):?><div class="alert alert-danger"><?=e($err)?></div><?php endif;?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
<div><h2 class="h5 fw-bold mb-1">Staff and Teachers</h2>
<p class="text-muted mb-0">Principal and Owner can create Teachers. Teachers never register themselves.</p></div>
<button type="button" class="btn btn-primary px-4 py-2" data-bs-toggle="modal" data-bs-target="#createTeacherModal">+ Create Teacher</button>
</div>

<div class="modal fade" id="createTeacherModal" tabindex="-1" aria-labelledby="createTeacherModalLabel" aria-hidden="true">
<div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content">
<form method="post"><input type="hidden" name="action" value="create_teacher">
<div class="modal-header"><h2 class="modal-title h5 fw-bold" id="createTeacherModalLabel">Create Teacher account</h2>
<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
<div class="modal-body">
<p class="text-muted">Principal and Owner can create Teachers. You set the temporary password. The Teacher changes it on first login, then sees their permanent security key once and must acknowledge copying and saving it. The key is never shown to you.</p>
<div class="row g-3">
<div class="col-md-6"><label class="form-label">Name *</label><input name="name" class="form-control" required value="<?=e(($_POST['action']??'')==='create_teacher'?($_POST['name']??''):'')?>"></div>
<div class="col-md-6"><label class="form-label">Surname</label><input name="surname" class="form-control" value="<?=e(($_POST['action']??'')==='create_teacher'?($_POST['surname']??''):'')?>"></div>
<div class="col-md-6"><label class="form-label">Username *</label><input name="username" class="form-control" required value="<?=e(($_POST['action']??'')==='create_teacher'?($_POST['username']??''):'')?>"></div>
<div class="col-md-6"><label class="form-label">Role</label><input class="form-control" value="Teacher (3)" disabled></div>
<div class="col-md-6"><label class="form-label">Temporary password *</label><input type="password" name="temp_password" class="form-control" required minlength="8"></div>
<div class="col-md-6"><label class="form-label">Confirm temporary password *</label><input type="password" name="temp_password_confirm" class="form-control" required minlength="8"></div>
</div></div>
<div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
<button class="btn btn-primary px-4">Create Teacher</button></div>
</form></div></div></div>
<?php if($err&&($_POST['action']??'')==='create_teacher'):?><script>document.addEventListener('DOMContentLoaded',function(){new bootstrap.Modal(document.getElementById('createTeacherModal')).show();});</script><?php endif;?>


<form class="card p-3 mb-3"><div class="row g-2"><div class="col-md-10"><input name="q" class="form-control" placeholder="Search staff name or username" value="<?=e($q)?>"></div>
<div class="col-md-2"><button class="btn btn-primary w-100">Search</button></div></div></form>
<div class="card p-4"><div class="table-responsive"><table class="table"><thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Status</th><th>First login</th><th>Last login</th></tr></thead><tbody>
<?php if(!$staff):?><tr><td colspan="6" class="text-muted">No staff accounts yet.</td></tr><?php endif;?>
<?php foreach($staff as $u):?><tr><td><?=e(displayName($u['name'],$u['surname']))?></td><td><?=e(displayUsername($u['username']))?></td><td><?=$roles[(int)$u['user_role']]?></td>
<td><?=$u['is_active']?'Active':'Inactive'?></td><td class="small"><?=$u['must_change_password']?'Temp password pending':($u['security_key_confirmed']?'Complete':'Security key pending')?></td><td><?=e($u['last_login_at']??'Never')?></td></tr><?php endforeach;?>
</tbody></table></div><p class="text-muted small mb-0">Principal can create Teachers, but cannot create Owner or Principal accounts, change own permissions, or suspend/remove accounts unless Owner grants that. Class assignments arrive with the Classes module.</p></div>
<?php require_once __DIR__.'/../../includes/principal_footer.php';
