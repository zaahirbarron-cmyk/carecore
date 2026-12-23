<?php
// Serves class cover images from BACKEND storage (outside web root).
// This file sits in htdocs/carecore, so backend is two levels up: htdocs -> xampp, then /carecore.
$backend=dirname(__DIR__,2).'/carecore';
require_once $backend.'/core/bootstrap.php';
require_once __DIR__.'/includes/classes_schema.php';ensureClassesSchema($pdo);
$s=$pdo->prepare("SELECT cover_image_path,status,show_on_website FROM classes WHERE id=?");
$s->execute([(int)($_GET['id']??0)]);$c=$s->fetch();
$staff=!empty($_SESSION['user_id'])&&in_array((int)$_SESSION['user_role'],[1,2,3],true);
if(!$c||!$c['cover_image_path']){http_response_code(404);header('X-Cover-Error: no-cover-recorded');exit;}
if(!$staff&&($c['status']!=='active'||!$c['show_on_website'])){http_response_code(404);header('X-Cover-Error: class-hidden');exit;}
$file=$backend.'/storage/uploads/classes/'.basename($c['cover_image_path']);
if(!is_file($file)){http_response_code(404);header('X-Cover-Error: file-missing-in-backend-storage');exit;}
$mime=mime_content_type($file)?:'application/octet-stream';
header('Content-Type: '.$mime);header('Content-Length: '.filesize($file));
header('Cache-Control: public, max-age=86400');readfile($file);
