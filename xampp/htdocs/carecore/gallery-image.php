<?php
// Serves gallery images from BACKEND storage. Same pattern as hero-image.php.
$backend=dirname(__DIR__,2).'/carecore';
require_once $backend.'/core/bootstrap.php';
require_once __DIR__.'/includes/website_schema.php';ensureWebsiteSchema($pdo);
$s=$pdo->prepare("SELECT i.image_path,i.is_visible,sec.is_visible sec_visible,sec.section_type,p.status
 FROM website_section_items i JOIN website_sections sec ON sec.id=i.section_id
 JOIN website_pages p ON p.id=sec.page_id WHERE i.id=?");
$s->execute([(int)($_GET['id']??0)]);$img=$s->fetch();
if(!$img||!$img['image_path']||$img['section_type']!=='gallery'){http_response_code(404);header('X-Gallery-Error: no-image-recorded');exit;}
$public=$img['is_visible']&&$img['sec_visible']&&$img['status']==='published';
if(!$public&&empty($_SESSION['user_id'])){http_response_code(404);header('X-Gallery-Error: image-or-page-hidden');exit;}
$path=$backend.'/storage/uploads/website-gallery/'.basename($img['image_path']);
if(!is_file($path)){http_response_code(404);header('X-Gallery-Error: file-missing-in-backend-storage');exit;}
$mime=mime_content_type($path)?:'image/jpeg';
header('Content-Type: '.$mime);
header('Cache-Control: public, max-age=86400');
header('Content-Length: '.filesize($path));readfile($path);
