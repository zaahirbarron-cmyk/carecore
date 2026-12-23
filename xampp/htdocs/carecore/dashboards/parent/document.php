<?php
require_once dirname(__DIR__,4).'/carecore/core/bootstrap.php';require_once __DIR__.'/../../includes/parent_schema.php';
if(empty($_SESSION['user_id'])){header('Location: /carecore/login');exit;}
ensureParentSchema($pdo);
$s=$pdo->prepare("SELECT d.*,f.original_name,f.stored_name,f.mime_type,a.applicant_user_id FROM admission_documents d JOIN file_attachments f ON f.id=d.file_attachment_id JOIN admission_applications a ON a.id=d.application_id WHERE d.id=?");
$s->execute([(int)($_GET['id']??0)]);$doc=$s->fetch();
$role=(int)$_SESSION['user_role'];
if(!$doc||!($role===1||$role===2||(int)$doc['applicant_user_id']===(int)$_SESSION['user_id'])){http_response_code(403);die('Access denied.');}
$path=dirname(__DIR__,4).'/carecore/storage/uploads/admissions/'.$doc['stored_name'];
if(!is_file($path)){http_response_code(404);die('File not found.');}
audit($pdo,'admission_document_downloaded','admission_application',(int)$doc['application_id']);
header('Content-Type: '.($doc['mime_type']?:'application/octet-stream'));
header('Content-Disposition: attachment; filename="'.basename($doc['original_name']).'"');
header('Content-Length: '.filesize($path));readfile($path);
