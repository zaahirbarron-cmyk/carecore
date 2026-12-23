<?php $pageTitle='Dashboard';$activeMenu='dashboard';require_once __DIR__.'/../../includes/dashboard_header.php';
function cnt($pdo,$sql){try{return (int)$pdo->query($sql)->fetchColumn();}catch(Throwable $e){return 0;}}

require_once __DIR__.'/../../includes/parent_schema.php';ensureParentSchema($pdo);
$pendingAdm=cnt($pdo,"SELECT COUNT(*) FROM admission_applications WHERE status IN('submitted','under_review','additional_info','waitlisted')");
$admitted=cnt($pdo,"SELECT COUNT(*) FROM learners WHERE deleted_at IS NULL AND enrolment_status IN('admitted','enrolled','active')");
$stats=[['Pending Admissions',$pendingAdm,'/carecore/principal/admissions'],['Admitted Learners',$admitted,'/carecore/principal/admissions'],['Website Pages',cnt($pdo,"SELECT COUNT(*) FROM website_pages"),'/carecore/owner/website/pages'],['Published Pages',cnt($pdo,"SELECT COUNT(*) FROM website_pages WHERE status='published'"),'/carecore/owner/website/pages'],['Navigation Links',cnt($pdo,"SELECT COUNT(*) FROM website_navigation WHERE is_visible=1"),'/carecore/owner/website/navigation'],['System Users',cnt($pdo,"SELECT COUNT(*) FROM users WHERE deleted_at IS NULL"),'/carecore/owner/users'],['Parents',cnt($pdo,"SELECT COUNT(*) FROM users WHERE user_role=0 AND deleted_at IS NULL"),'/carecore/owner/users'],['Teachers',cnt($pdo,"SELECT COUNT(*) FROM users WHERE user_role=3 AND deleted_at IS NULL"),'/carecore/owner/users'],['Pending Testimonials',cnt($pdo,"SELECT COUNT(*) FROM testimonials WHERE status='pending'"),'/carecore/owner/website/pages'],['Audit Entries',cnt($pdo,"SELECT COUNT(*) FROM audit_logs"),'/carecore/owner/audit']];
$pendingList=$pdo->query("SELECT a.id,a.reference_number,a.child_name,a.child_surname,a.status,a.submitted_at,u.name AS p_name,u.surname AS p_surname FROM admission_applications a JOIN users u ON u.id=a.applicant_user_id WHERE a.status IN('submitted','under_review','additional_info','waitlisted') ORDER BY a.submitted_at DESC,a.id DESC LIMIT 6")->fetchAll();
$learnerList=$pdo->query("SELECT l.id,l.name,l.surname,l.enrolment_status,l.admission_date,l.academic_year,(SELECT GROUP_CONCAT(CONCAT(u.name,' ',COALESCE(u.surname,'')) SEPARATOR ', ') FROM learner_caregivers lc JOIN users u ON u.id=lc.user_id WHERE lc.learner_id=l.id AND lc.status='approved') AS caregivers ,(SELECT c.name FROM class_allocations a JOIN classes c ON c.id=a.class_id WHERE a.learner_id=l.id AND a.end_date IS NULL ORDER BY a.start_date DESC LIMIT 1) AS class_name FROM learners l WHERE l.deleted_at IS NULL ORDER BY l.id DESC LIMIT 6")->fetchAll();
$admLabels=['submitted'=>'Submitted','under_review'=>'Under review','additional_info'=>'Info required','waitlisted'=>'Waitlisted'];
$admSection=function()use($pendingList,$learnerList,$admLabels,$pendingAdm,$admitted){?>
<div class="row g-3 mb-4">
<div class="col-lg-6"><div class="card p-4 h-100"><div class="d-flex justify-content-between"><h2 class="h5 fw-bold">Pending admissions (<?=$pendingAdm?>)</h2><a href="/carecore/principal/admissions">Review all</a></div>
<?php if(!$pendingList):?><p class="text-muted mb-0">No pending applications. Submitted parent applications will appear here.</p><?php endif;?>
<?php foreach($pendingList as $ap):?><div class="d-flex justify-content-between border-bottom py-2 flex-wrap gap-2">
<div><strong><?=e(displayName($ap['child_name'],$ap['child_surname']))?></strong><div class="text-muted small"><?=e($ap['reference_number'])?> &middot; Parent: <?=e(displayName($ap['p_name'],$ap['p_surname']))?> &middot; <?=e($ap['submitted_at']??'')?></div></div>
<div><span class="badge bg-warning text-dark"><?=$admLabels[$ap['status']]?></span> <a class="btn btn-sm btn-outline-primary" href="/carecore/principal/admissions?id=<?=$ap['id']?>">Review</a></div></div><?php endforeach;?>
</div></div>
<div class="col-lg-6"><div class="card p-4 h-100"><h2 class="h5 fw-bold">Admitted / enrolled learners (<?=$admitted?>)</h2>
<?php if(!$learnerList):?><p class="text-muted mb-0">No admitted learners yet. Approved applications create learners here.</p><?php endif;?>
<?php foreach($learnerList as $l):?><div class="border-bottom py-2"><a class="text-decoration-none" href="/carecore/owner/learner?id=<?=$l['id']?>"><strong><?=e(displayName($l['name'],$l['surname']))?></strong></a>
<span class="badge bg-success"><?=e(ucfirst($l['enrolment_status']))?></span>
<div class="text-muted small">Admitted: <?=e($l['admission_date']??'-')?> &middot; Year: <?=e($l['academic_year']??'-')?> &middot; Class: <?=e($l['class_name']??'not allocated')?><?php if(empty($l['class_name'])):?> &middot; <a href="/carecore/owner/learner?id=<?=$l['id']?>"><strong>Place in a class</strong></a><?php endif;?> &middot; Caregiver: <?=e($l['caregivers']?displayName($l['caregivers']):'-')?></div></div><?php endforeach;?>
</div></div></div>
<?php };

$recent=$pdo->query("SELECT a.action,a.created_at,u.name,u.surname FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 8")->fetchAll();
?>
<div class="alert alert-primary border-0 rounded-4"><strong>Welcome, <?=e(displayName($_SESSION['name'],$_SESSION['surname']??null))?>.</strong> Build your creche website, preview it, then grow into full operations module by module.</div>
<div class="row g-3 mb-4"><?php foreach($stats as $s):?><div class="col-6 col-md-3"><a class="text-decoration-none text-dark" href="<?=$s[2]?>"><div class="card p-4 h-100"><div class="stat-number"><?=$s[1]?></div><div class="text-muted"><?=$s[0]?></div></div></a></div><?php endforeach;?></div>
<?php $admSection();?>
<div class="row g-3"><div class="col-lg-6"><div class="card p-4 h-100"><h2 class="h5 fw-bold">Attention required</h2>
<?php $att=[];if($pendingAdm)$att[]=$pendingAdm.' admission application(s) pending review.';if(cnt($pdo,"SELECT COUNT(*) FROM testimonials WHERE status='pending'"))$att[]='Pending testimonials to review.';if(!cnt($pdo,"SELECT COUNT(*) FROM organisation_contacts"))$att[]='Add public contact details in Organisation.';if(cnt($pdo,"SELECT COUNT(*) FROM website_pages WHERE status='draft'"))$att[]='Draft pages waiting to publish.';
if(!$att)echo '<p class="text-muted mb-0">Nothing needs attention right now. Empty modules will appear here as real records are created.</p>';else foreach($att as $x)echo '<div class="alert alert-warning py-2">'.e($x).'</div>';?>
<h3 class="h6 fw-bold mt-4">Start building</h3><ol><li><a href="/carecore/owner/organisation">Organisation details</a></li><li><a href="/carecore/owner/website/theme">Theme colours</a></li><li><a href="/carecore/owner/website/settings">Navbar and footer design</a></li><li><a href="/carecore/owner/website/pages">Pages and sections</a></li><li><a href="/carecore/owner/preview">Preview public website</a></li></ol></div></div>
<div class="col-lg-6"><div class="card p-4 h-100"><h2 class="h5 fw-bold">Recent activity</h2><ul class="list-group list-group-flush">
<?php foreach($recent as $r):?><li class="list-group-item px-0 d-flex justify-content-between"><span><?=e($r['name']?displayName($r['name'],$r['surname']):'System')?>: <?=e($r['action'])?></span><span class="text-muted small"><?=e($r['created_at'])?></span></li><?php endforeach;?></ul></div></div></div>
<?php require_once __DIR__.'/../../includes/dashboard_footer.php';
