<?php
require_once dirname(__DIR__,4).'/carecore/core/bootstrap.php';
require_once __DIR__.'/../../includes/parent_schema.php';
if(empty($_SESSION['user_id'])||!in_array((int)$_SESSION['user_role'],[1,2],true)){http_response_code(403);die('Access denied.');}
ensureParentSchema($pdo);
$s=$pdo->prepare("SELECT a.*,u.name AS p_name,u.surname AS p_surname,u.username,pr.phone,pr.whatsapp,pr.email,pr.address,COALESCE(NULLIF(pr.relationship_to_child,''),a.relationship) AS profile_relationship FROM admission_applications a JOIN users u ON u.id=a.applicant_user_id LEFT JOIN user_profiles pr ON pr.user_id=u.id WHERE a.id=?");
$s->execute([(int)($_GET['id']??0)]);$a=$s->fetch();
if(!$a||$a['status']==='draft'){http_response_code(404);die('Application not found.');}
$centre=getSetting($pdo,'centre_name','')?:'CareCore';
$statusLabels=['submitted'=>'Submitted','under_review'=>'Under review','additional_info'=>'Additional information required','approved'=>'Approved','declined'=>'Declined','waitlisted'=>'Waitlisted','withdrawn'=>'Withdrawn'];
$docs=$pdo->prepare("SELECT d.document_type,f.original_name FROM admission_documents d JOIN file_attachments f ON f.id=d.file_attachment_id WHERE d.application_id=?");
$docs->execute([$a['id']]);$docs=$docs->fetchAll();
audit($pdo,'admission_pdf_generated','admission_application',(int)$a['id']);
$lines=[];
$lines[]=['title',$centre];
$lines[]=['sub','Admission Application'];
$lines[]=['','Reference: '.$a['reference_number']];
$lines[]=['','Academic year: '.$a['academic_year']];
$lines[]=['','Current status: '.($statusLabels[$a['status']]??$a['status'])];
$lines[]=['','Submitted: '.($a['submitted_at']?:'-')];
$lines[]=['','Generated: '.date('Y-m-d H:i').' by '.displayName($_SESSION['name'],$_SESSION['surname']??null).' ('.((int)$_SESSION['user_role']===1?'Owner':'Principal').')'];
$lines[]=['head','Learner details'];
$lines[]=['','Name: '.displayName($a['child_name'].' '.$a['child_middle_names'],$a['child_surname'])];
$lines[]=['','Date of birth: '.($a['date_of_birth']?:'-')];
$lines[]=['','Gender: '.($a['gender']?ucfirst($a['gender']):'-')];
$lines[]=['','Allergies: '.($a['allergies']?:'None recorded')];
$lines[]=['','Medical conditions: '.($a['medical_conditions']?:'None recorded')];
$lines[]=['','Medication: '.($a['medication']?:'None recorded')];
$lines[]=['','Special care: '.($a['special_care']?:'None recorded')];
$lines[]=['','Immunisation and vaccinations: '.($a['immunisation_up_to_date']===null?'Not answered':((int)$a['immunisation_up_to_date']===1?'Yes, all prescribed received':'No, not all received'))];
if($a['immunisation_notes'])$lines[]=['','Immunisation notes: '.$a['immunisation_notes']];
$lines[]=['','Emergency contact: '.displayName($a['emergency_contact_name']).' '.($a['emergency_contact_phone']?:'')];
if($a['notes'])$lines[]=['','Parent notes: '.$a['notes']];
$lines[]=['head','Applicant parent / caregiver'];
$lines[]=['','Name: '.displayName($a['p_name'],$a['p_surname'])];
$lines[]=['','Relationship to the child: '.displayName($a['profile_relationship'])];
$lines[]=['','Username: '.displayUsername($a['username'])];
$lines[]=['','Phone: '.($a['phone']?:'-')];
$lines[]=['','WhatsApp: '.($a['whatsapp']?:'-')];
$lines[]=['','Email: '.($a['email']?:'-')];
$lines[]=['','Address: '.($a['address']?:'-')];
$lines[]=['head','Documents uploaded'];
if(!$docs)$lines[]=['','None'];
foreach($docs as $d)$lines[]=['','- '.ucfirst(str_replace('_',' ',$d['document_type'])).': '.$d['original_name']];
$lines[]=['head','Centre decision'];
$lines[]=['','Status: '.($statusLabels[$a['status']]??$a['status'])];
$lines[]=['','Feedback: '.($a['management_feedback']?:'-')];
$lines[]=['','Reviewed: '.($a['reviewed_at']?:'Not yet')];
// Minimal PDF writer (no library needed)
function pdfText($s){$s=iconv('UTF-8','Windows-1252//TRANSLIT',$s);return str_replace(['\\','(',')'],['\\\\','\\(','\\)'],$s);}
$pages=[];$content='';$y=800;
foreach($lines as $l){
 [$type,$text]=$l;
 $size=$type==='title'?20:($type==='sub'?14:($type==='head'?13:11));
 $font=($type==='title'||$type==='head')?'F2':'F1';
 $gap=$type==='title'?30:($type==='head'?26:18);
 if($y-$gap<50){$pages[]=$content;$content='';$y=800;}
 $y-=$gap;
 foreach(str_split(wordwrap($text,95,"\n",true),1000) as $chunk){}
 foreach(explode("\n",wordwrap($text,95,"\n",true)) as $part){
  $content.="BT /$font $size Tf 50 $y Td (".pdfText($part).") Tj ET\n";$y-=15;
 }
 $y-=($gap-15);
}
$pages[]=$content;
$objects=[];$objects[]='<< /Type /Catalog /Pages 2 0 R >>';
$kids='';for($i=0;$i<count($pages);$i++)$kids.=(5+$i*2).' 0 R ';
$objects[]='<< /Type /Pages /Kids ['.$kids.'] /Count '.count($pages).' >>';
$objects[]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
$objects[]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';
foreach($pages as $i=>$c){
 $objects[]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.(6+$i*2).' 0 R >>';
 $objects[]='<< /Length '.strlen($c).' >>'."\nstream\n".$c."endstream";
}
$pdf="%PDF-1.4\n";$offsets=[];
foreach($objects as $i=>$o){$offsets[] = strlen($pdf);$pdf.=($i+1)." 0 obj\n$o\nendobj\n";}
$xref=strlen($pdf);$pdf.="xref\n0 ".(count($objects)+1)."\n0000000000 65535 f \n";
foreach($offsets as $o)$pdf.=sprintf("%010d 00000 n \n",$o);
$pdf.="trailer\n<< /Size ".(count($objects)+1)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="application-'.$a['reference_number'].'.pdf"');
header('Content-Length: '.strlen($pdf));echo $pdf;
