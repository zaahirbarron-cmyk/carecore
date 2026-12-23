<?php
require_once dirname(__DIR__,4).'/carecore/core/bootstrap.php';
require_once __DIR__.'/../../includes/parent_schema.php';
if(empty($_SESSION['user_id'])){header('Location: /carecore/login');exit;}
ensureIdDocumentSchema($pdo);
$role=(int)$_SESSION['user_role'];
$target=(int)($_GET['user']??$_SESSION['user_id']);
if($target!==(int)$_SESSION['user_id']&&!in_array($role,[1,2],true)){http_response_code(403);die('Access denied.');}
$doc=currentIdDocument($pdo,$target);
if(!$doc){http_response_code(404);die('No ID document uploaded.');}
$path=dirname(__DIR__,4).'/carecore/storage/uploads/id-documents/'.$doc['stored_name'];
if(!is_file($path)){http_response_code(404);die('File not found.');}
audit($pdo,'id_document_viewed','user',$target);
header('Content-Type: '.($doc['mime_type']?:'application/octet-stream'));
header('Content-Disposition: inline; filename="'.basename($doc['original_name']).'"');
header('Content-Length: '.filesize($path));readfile($path);
