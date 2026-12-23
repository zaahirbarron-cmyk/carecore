<?php $pageTitle='Teacher Dashboard';$activeMenu='dashboard';require_once __DIR__.'/../../includes/teacher_header.php';require_once __DIR__.'/../../includes/parent_schema.php';require_once __DIR__.'/../../includes/classes_schema.php';ensureClassesSchema($pdo);
function cnt($pdo,$sql,$args=[]){try{$s=$pdo->prepare($sql);$s->execute($args);return (int)$s->fetchColumn();}catch(Throwable $e){return 0;}}
$unread=cnt($pdo,"SELECT COUNT(*) FROM notifications n LEFT JOIN notification_reads r ON r.notification_id=n.id AND r.user_id=? WHERE r.notification_id IS NULL AND (EXISTS(SELECT 1 FROM notification_recipients nr WHERE nr.notification_id=n.id AND nr.user_id=?) OR NOT EXISTS(SELECT 1 FROM notification_recipients nr2 WHERE nr2.notification_id=n.id))",[$_SESSION['user_id'],$_SESSION['user_id']]);
$myClasses=cnt($pdo,"SELECT COUNT(*) FROM classes WHERE (class_teacher_id=? OR assistant_teacher_id=?) AND status<>'archived'",[$_SESSION['user_id'],$_SESSION['user_id']]);
$myLearners=cnt($pdo,"SELECT COUNT(*) FROM class_allocations a JOIN classes c ON c.id=a.class_id WHERE a.end_date IS NULL AND (c.class_teacher_id=? OR c.assistant_teacher_id=?)",[$_SESSION['user_id'],$_SESSION['user_id']]);
$stats=[['Assigned Classes',$myClasses,'/carecore/teacher/classes'],['Learners in My Classes',$myLearners,'/carecore/teacher/classes'],['Unread Notifications',$unread,'/carecore/teacher/notifications'],['Tasks Assigned to Me',0,'/carecore/teacher']];
?>
<div class="alert alert-primary border-0 rounded-4"><strong>Welcome, <?=e(displayName($_SESSION['name'],$_SESSION['surname']??null))?>.</strong>
Your classroom modules appear here as they are built. You will only ever see classes and learners assigned to you, unless Owner or Principal grants wider access.</div>
<div class="row g-3 mb-4"><?php foreach($stats as $s):?><div class="col-6 col-md-3"><a class="text-decoration-none text-dark" href="<?=$s[2]?>"><div class="card p-4 h-100"><div class="stat-number"><?=$s[1]?></div><div class="text-muted"><?=$s[0]?></div></div></a></div><?php endforeach;?></div>
<div class="row g-3">
<div class="col-lg-6"><div class="card p-4 h-100"><h2 class="h5 fw-bold">Attention required</h2>
<?php if($unread):?><div class="alert alert-warning py-2"><?=$unread?> unread notification(s). <a href="/carecore/teacher/notifications">View</a></div>
<?php else:?><p class="text-muted">Nothing needs attention right now.</p><?php endif;?>
<p class="text-muted mb-0">Attendance, teaching plans, observations and tasks will feed this section with real records once those modules are built. No fake figures.</p></div></div>
<div class="col-lg-6"><div class="card p-4 h-100"><h2 class="h5 fw-bold">Quick actions</h2>
<div class="d-grid gap-2"><a class="btn btn-outline-primary" href="/carecore/teacher/classes">My Classes</a>
<a class="btn btn-outline-primary" href="/carecore/teacher/notifications">Notifications</a>
<a class="btn btn-outline-primary" href="/carecore/teacher/profile">My Profile</a></div>
<h3 class="h6 fw-bold mt-4">Build order from here</h3>
<ol class="mb-0"><li>Learner Profiles</li><li>Attendance</li><li>Teaching Plans and Activities</li><li>Observations and Progress Reports</li><li>Communication, Tasks, Incidents, Daily Reports, Leave</li></ol>
</div></div></div>
<?php require_once __DIR__.'/../../includes/teacher_footer.php';
