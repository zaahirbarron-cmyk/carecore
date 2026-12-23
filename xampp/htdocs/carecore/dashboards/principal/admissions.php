<?php $pageTitle='Admissions';$activeMenu='admissions';require_once __DIR__.'/../../includes/principal_header.php';require_once __DIR__.'/../../includes/parent_schema.php';
ensureParentSchema($pdo);ensureIdDocumentSchema($pdo);$msg=null;$err=null;
$statusLabels=['draft'=>'Draft','submitted'=>'Submitted','under_review'=>'Under review','additional_info'=>'Additional information required','approved'=>'Approved','declined'=>'Declined','waitlisted'=>'Waitlisted','withdrawn'=>'Withdrawn'];
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='verify_id'){
 $doc=currentIdDocument($pdo,(int)$_POST['applicant_id']);
 if(!$doc)$err='That parent has not uploaded an ID document.';
 else{
  $to=($_POST['decision']??'')==='verified'?'verified':'rejected';
  $pdo->prepare("UPDATE user_id_documents SET status=?,verified_by=?,verified_at=NOW(),note=? WHERE id=?")
   ->execute([$to,$_SESSION['user_id'],trim($_POST['note']??'')?:null,$doc['id']]);
  audit($pdo,'id_document_'.$to,'user',(int)$_POST['applicant_id']);
  notifyUser($pdo,(int)$_POST['applicant_id'],'ID document '.($to==='verified'?'verified':'not accepted'),
   $to==='verified'?'Thank you, your ID document has been verified.':'Your ID document was not accepted. '.(trim($_POST['note']??'')?:'Please upload a clearer copy in your profile.'),
   '/carecore/parent/profile');
  $msg='ID document marked '.$to.'. Parent notified.';
 }
}
elseif($_SERVER['REQUEST_METHOD']==='POST'){
 $id=(int)($_POST['id']??0);$status=$_POST['status']??'';$feedback=trim($_POST['feedback']??'');
 $s=$pdo->prepare("SELECT a.*,u.name AS p_name,u.surname AS p_surname,COALESCE(NULLIF(pr.relationship_to_child,''),a.relationship) AS profile_relationship FROM admission_applications a JOIN users u ON u.id=a.applicant_user_id LEFT JOIN user_profiles pr ON pr.user_id=u.id WHERE a.id=?");$s->execute([$id]);$app=$s->fetch();
 if(!$app)$err='Application not found.';
 elseif($app['status']==='draft')$err='Drafts belong to the parent. Wait for submission.';
 elseif($app['status']==='withdrawn')$err='This application was withdrawn by the parent and cannot be approved or changed by the Owner or the Principal. Only the parent can re-activate and re-submit it.';
 elseif($app['status']==='approved')$err='This application is already approved. The learner already exists.';
 elseif($app['status']==='declined'&&$status!=='under_review')$err='A declined application can only be moved back to Under review.';
 elseif(!in_array($status,['under_review','additional_info','approved','declined','waitlisted'],true))$err='Choose a valid decision.';
 elseif(in_array($status,['additional_info','declined'],true)&&$feedback==='')$err='Feedback is required so the parent knows what is needed or why.';
 else{
  $pdo->beginTransaction();
  $learnerId=$app['learner_id'];
  if($status==='approved'&&!$learnerId){
   $pdo->prepare("INSERT INTO families(family_name,created_by)VALUES(?,?)")->execute([$app['child_surname'],$_SESSION['user_id']]);
   $familyId=(int)$pdo->lastInsertId();
   $pdo->prepare("INSERT INTO learners(family_id,name,middle_names,surname,date_of_birth,gender,enrolment_status,admission_date,academic_year,allergies,medical_conditions,medication,special_care,emergency_contact_name,emergency_contact_phone)VALUES(?,?,?,?,?,?,'admitted',CURDATE(),?,?,?,?,?,?,?)")
   ->execute([$familyId,$app['child_name'],$app['child_middle_names'],$app['child_surname'],$app['date_of_birth'],$app['gender'],$app['academic_year'],$app['allergies'],$app['medical_conditions'],$app['medication'],$app['special_care'],$app['emergency_contact_name'],$app['emergency_contact_phone']]);
   $learnerId=(int)$pdo->lastInsertId();
   // Applicant gets full learner/medical/consent/gallery, finance ON as applicant. Adjustable later per child.
   $pdo->prepare("INSERT INTO learner_caregivers(learner_id,user_id,relationship,status,can_view_medical,can_view_finance,can_make_payments,can_view_gallery,can_submit_consent,can_collect,approved_by,approved_at)VALUES(?,?,?,'approved',1,1,1,1,1,1,?,NOW())")
   ->execute([$learnerId,$app['applicant_user_id'],$app['profile_relationship'],$_SESSION['user_id']]);
  }
  $pdo->prepare("UPDATE admission_applications SET status=?,management_feedback=?,reviewed_by=?,reviewed_at=NOW(),learner_id=? WHERE id=?")
  ->execute([$status,$feedback?:null,$_SESSION['user_id'],$learnerId,$id]);
  $pdo->prepare("INSERT INTO admission_history(application_id,action,details,performed_by)VALUES(?,?,?,?)")->execute([$id,$status,$feedback,$_SESSION['user_id']]);
  $pdo->commit();
  audit($pdo,'admission_'.$status,'admission_application',$id,$feedback);
  notifyUser($pdo,(int)$app['applicant_user_id'],'Admission update: '.$statusLabels[$status],
   'Application '.$app['reference_number'].' for '.displayName($app['child_name'],$app['child_surname']).' is now '.$statusLabels[$status].'.'.($feedback?' '.$feedback:''),
   '/carecore/parent/admissions?id='.$id);
  $msg='Application '.$app['reference_number'].' marked '.$statusLabels[$status].'. Parent notified.';
 }
}
$filter=$_GET['status']??'';
$sql="SELECT a.*,u.name AS p_name,u.surname AS p_surname,u.username,COALESCE(NULLIF(pr.relationship_to_child,''),a.relationship) AS profile_relationship FROM admission_applications a JOIN users u ON u.id=a.applicant_user_id LEFT JOIN user_profiles pr ON pr.user_id=u.id WHERE a.status<>'draft'";
$args=[];if($filter&&isset($statusLabels[$filter])){$sql.=" AND a.status=?";$args[]=$filter;}
$sql.=" ORDER BY FIELD(a.status,'submitted','additional_info','under_review','waitlisted','approved','declined','withdrawn'),a.id DESC";
$s=$pdo->prepare($sql);$s->execute($args);$apps=$s->fetchAll();
$sel=null;if(!empty($_GET['id'])){foreach($apps as $x)if((int)$x['id']===(int)$_GET['id'])$sel=$x;}
$docs=[];if($sel){$s=$pdo->prepare("SELECT d.*,f.original_name FROM admission_documents d JOIN file_attachments f ON f.id=d.file_attachment_id WHERE d.application_id=?");$s->execute([$sel['id']]);$docs=$s->fetchAll();}
?>
<?php if((int)$_SESSION['user_role']===1):?><div class="alert alert-info">You are viewing Admissions as <strong>Owner</strong> (oversight). The same rules apply to you here: withdrawn applications cannot be approved by Owner or Principal, only re-activated by the parent. Audit records you as the performer of anything you do here.</div><?php endif;?>
<?php if($msg):?><div class="alert alert-success"><?=e($msg)?></div><?php endif;?>
<?php if($err):?><div class="alert alert-danger"><?=e($err)?></div><?php endif;?>
<form class="card p-3 mb-3"><div class="row g-2"><div class="col-md-10"><select name="status" class="form-select"><option value="">All submitted applications</option>
<?php foreach($statusLabels as $k=>$v):if($k==='draft')continue;?><option value="<?=$k?>" <?=$filter===$k?'selected':''?>><?=$v?></option><?php endforeach;?></select></div>
<div class="col-md-2"><button class="btn btn-primary w-100">Filter</button></div></div></form>
<div class="card p-4 mb-4"><h2 class="h5 fw-bold">Applications</h2>
<?php if(!$apps):?><p class="text-muted mb-0">No submitted applications yet.</p><?php endif;?>
<?php foreach($apps as $ap):?><div class="d-flex justify-content-between border-bottom py-2 flex-wrap gap-2">
<div><strong><?=e(displayName($ap['child_name'],$ap['child_surname']))?></strong> <span class="text-muted small"><?=e($ap['reference_number'])?> &middot; Parent: <?=e(displayName($ap['p_name'],$ap['p_surname']))?> (<?=e(displayUsername($ap['username']))?>) &middot; <?=e($ap['academic_year'])?></span></div>
<div><span class="badge bg-primary"><?=$statusLabels[$ap['status']]?></span> <a class="btn btn-sm btn-outline-primary" href="/carecore/principal/admissions?id=<?=$ap['id']?>">Review</a></div></div><?php endforeach;?></div>
<?php if($sel):?><div class="card p-4"><h2 class="h5 fw-bold">Review <?=e($sel['reference_number'])?></h2>
<p><strong>Child:</strong> <?=e(displayName($sel['child_name'].' '.$sel['child_middle_names'],$sel['child_surname']))?>, born <?=e($sel['date_of_birth']??'-')?>, <?=e($sel['gender']?:'-')?><br>
<strong>Applicant:</strong> <?=e(displayName($sel['p_name'],$sel['p_surname']))?>, relationship: <?=e(displayName($sel['profile_relationship']))?><br>
<strong>Emergency:</strong> <?=e(displayName($sel['emergency_contact_name']))?> <?=e($sel['emergency_contact_phone'])?><br>
<strong>Allergies:</strong> <?=e($sel['allergies']?:'None')?> &middot; <strong>Medical:</strong> <?=e($sel['medical_conditions']?:'None')?> &middot; <strong>Medication:</strong> <?=e($sel['medication']?:'None')?><br>
<strong>Notes:</strong> <?=e($sel['notes']?:'-')?></p>
<h3 class="h6 fw-bold">Documents</h3>
<?php foreach($docs as $doc):?><div><?=e(ucfirst(str_replace('_',' ',$doc['document_type'])))?>: <a href="/carecore/parent/document?id=<?=$doc['id']?>"><?=e($doc['original_name'])?></a></div><?php endforeach;?>
<?php if(!$docs):?><p class="text-muted">No child documents uploaded.</p><?php endif;?>
<?php $idDoc=currentIdDocument($pdo,(int)$sel['applicant_user_id']);?>
<h3 class="h6 fw-bold mt-3">Applicant ID document</h3>
<?php if(!$idDoc):?><p class="text-danger">Not uploaded. Parent cannot submit new applications until it is.</p>
<?php else:?><p><a href="/carecore/parent/id-document?user=<?=$sel['applicant_user_id']?>" target="_blank"><?=e($idDoc['original_name'])?></a>
<span class="badge <?=$idDoc['status']==='verified'?'bg-success':($idDoc['status']==='rejected'?'bg-danger':'bg-warning text-dark')?>">
<?=$idDoc['status']==='pending'?'Awaiting verification':ucfirst($idDoc['status'])?></span>
<span class="text-muted small">uploaded <?=e($idDoc['created_at'])?></span></p>
<form method="post" class="row g-2"><input type="hidden" name="action" value="verify_id">
<input type="hidden" name="applicant_id" value="<?=$sel['applicant_user_id']?>">
<div class="col-md-6"><input name="note" class="form-control" placeholder="Reason if not accepted, e.g. photo too dark"></div>
<div class="col-md-3"><button name="decision" value="verified" class="btn btn-success w-100">Verify ID</button></div>
<div class="col-md-3"><button name="decision" value="rejected" class="btn btn-outline-danger w-100">Not accepted</button></div></form>
<?php endif;?>
<?php if($sel['status']==='withdrawn'):?><div class="alert alert-secondary mt-3 mb-0"><strong>Withdrawn by the parent.</strong> Kept for the record only. It cannot be approved, declined or changed by the Owner or the Principal. If the parent re-activates and re-submits it, it will return to the pending queue.</div>
<?php elseif($sel['status']==='approved'):?><div class="alert alert-success mt-3 mb-0"><strong>Already approved.</strong> The learner and caregiver link already exist, so no further decision is needed.</div>
<?php else:?><form method="post" class="mt-3"><input type="hidden" name="id" value="<?=$sel['id']?>"><div class="row g-3">
<div class="col-md-4"><label class="form-label">Decision</label><select name="status" class="form-select">
<option value="under_review">Under review</option><option value="additional_info">Additional information required</option>
<option value="waitlisted">Waitlisted</option><option value="approved">Approved - create learner and link parent</option><option value="declined">Declined</option></select></div>
<div class="col-md-8"><label class="form-label">Feedback to parent</label><input name="feedback" class="form-control" placeholder="Required for additional info or declined" value="<?=e($sel['management_feedback']??'')?>"></div>
</div><button class="btn btn-primary px-4 py-2 mt-3">Save decision and notify parent</button></form>
<?php endif;?><p class="text-muted small mt-2 mb-0">Approval creates the official learner once, creates the family, and links the applicant with per-child permissions including finance. Approving again will not duplicate the learner.</p></div><?php endif;?>
<?php require_once __DIR__.'/../../includes/principal_footer.php';
