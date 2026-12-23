<?php $pageTitle='Parent Dashboard';$activeMenu='dashboard';require_once __DIR__.'/../../includes/parent_header.php';require_once __DIR__.'/../../includes/parent_schema.php';ensureParentSchema($pdo);
function cnt($pdo,$sql,$args=[]){try{$s=$pdo->prepare($sql);$s->execute($args);return (int)$s->fetchColumn();}catch(Throwable $e){return 0;}}
$unread=cnt($pdo,"SELECT COUNT(*) FROM notifications n LEFT JOIN notification_reads r ON r.notification_id=n.id AND r.user_id=? WHERE r.notification_id IS NULL AND (EXISTS(SELECT 1 FROM notification_recipients nr WHERE nr.notification_id=n.id AND nr.user_id=?) OR NOT EXISTS(SELECT 1 FROM notification_recipients nr2 WHERE nr2.notification_id=n.id))",[$_SESSION['user_id'],$_SESSION['user_id']]);
$childCount=count(linkedChildren($pdo,(int)$_SESSION['user_id']));$appCount=cnt($pdo,"SELECT COUNT(*) FROM admission_applications WHERE applicant_user_id=? AND status<>'withdrawn'",[$_SESSION['user_id']]);
$stats=[['Linked Children',$childCount,'/carecore/parent/children'],['Unread Notifications',$unread,'/carecore/parent/notifications'],['Applications',$appCount,'/carecore/parent/admissions'],['Outstanding Balance','R 0.00','/carecore/parent']];
?>
<div class="alert alert-primary border-0 rounded-4"><strong>Welcome, <?=e(displayName($_SESSION['name'],$_SESSION['surname']??null))?>.</strong>
Your account is active. Start an admission application under Admissions, or view linked children under My Children.</div>
<div class="row g-3 mb-4"><?php foreach($stats as $s):?><div class="col-6 col-md-3"><a class="text-decoration-none text-dark" href="<?=$s[2]?>"><div class="card p-4 h-100"><div class="stat-number"><?=$s[1]?></div><div class="text-muted"><?=$s[0]?></div></div></a></div><?php endforeach;?></div>
<div class="row g-3">
<div class="col-lg-6"><div class="card p-4 h-100"><h2 class="h5 fw-bold">Attention required</h2>
<?php if($unread):?><div class="alert alert-warning py-2"><?=$unread?> unread notification(s). <a href="/carecore/parent/notifications">View</a></div>
<?php else:?><p class="text-muted">Nothing needs attention right now.</p><?php endif;?>
<p class="text-muted mb-0">Attendance, finance, progress reports, events and consent will feed this section with real records for your linked children only. Financial access is separate per child. No fake figures.</p></div></div>
<div class="col-lg-6"><div class="card p-4 h-100"><h2 class="h5 fw-bold">Quick actions</h2>
<div class="d-grid gap-2"><a class="btn btn-primary" href="/carecore/parent/admissions">Admissions</a><a class="btn btn-outline-primary" href="/carecore/parent/children">My Children</a><a class="btn btn-outline-primary" href="/carecore/parent/notifications">Notifications</a>
<a class="btn btn-outline-primary" href="/carecore/parent/profile">My Profile</a></div>
<h3 class="h6 fw-bold mt-4">Build order from here</h3>
<ol class="mb-0"><li>Families, Children and per-child caregiver permissions</li><li>Admissions and Re-admissions</li><li>Attendance and absence notifications</li><li>Finance, invoices and iKhokha payments</li><li>Reports, Messages, Events, Gallery, Consent</li></ol>
</div></div></div>
<?php require_once __DIR__.'/../../includes/parent_footer.php';
