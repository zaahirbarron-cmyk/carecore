<?php
require_once dirname(__DIR__,3).'/carecore/core/bootstrap.php';
if(empty($_SESSION['user_id'])){header('Location: /carecore/login');exit;}
if(!in_array((int)$_SESSION['user_role'],[0,1,2],true)){http_response_code(403);die('Access denied. Parent area.');}
// Owner/Principal oversight allowed; audit records actual performer.
$theme=getTheme($pdo);$centreName=getSetting($pdo,'centre_name','');$pageTitle=$pageTitle??'Parent Dashboard';$activeMenu=$activeMenu??'dashboard';
$menu=[['dashboard','Dashboard','/carecore/parent'],['children','My Children','/carecore/parent/children'],['attendance','Attendance','/carecore/parent/attendance'],['stationery','Stationery','/carecore/parent/stationery'],['admissions','Admissions','/carecore/parent/admissions'],['notifications','Notifications','/carecore/parent/notifications'],['profile','My Profile','/carecore/parent/profile']];
$coming=['Re-admissions','Finance and Payments','Progress Reports','Messages','Events','Private Gallery','Learning Centre','Documents and Consent'];
?>
<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($pageTitle)?> | <?=e($centreName)?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="/carecore/assets/css/dashboard.css" rel="stylesheet">
<style>:root{--primary:<?=e($theme['primary_color']??'#2563eb')?>;--secondary:<?=e($theme['secondary_color']??'#0f766e')?>;--accent:<?=e($theme['accent_color']??'#f59e0b')?>;--radius:<?=e($theme['card_radius']??'16')?>px}</style></head>
<body><div class="container-fluid"><div class="row">
<aside class="col-lg-2 sidebar offcanvas-lg offcanvas-start p-3" tabindex="-1" id="sidebarNav">
<div class="d-flex justify-content-between"><div><div class="brand"><?=e($centreName)?></div><div class="small text-secondary mb-3">Parent / Caregiver Portal</div></div>
<button class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#sidebarNav"></button></div>
<nav class="nav flex-column">
<?php foreach($menu as $m):?><a class="nav-link <?=$activeMenu===$m[0]?'active':''?>" href="<?=$m[2]?>"><?=$m[1]?></a><?php endforeach;?>
<div class="nav-heading">Modules in build order</div>
<div class="small text-secondary px-2"><?=e(implode(', ',$coming))?>. Built one by one, linked children only, per-child permissions, no dummy buttons.</div>
<div class="nav-heading">Account</div>
<?php if((int)$_SESSION['user_role']===1):?><a class="nav-link" href="/carecore/owner">Back to Owner Dashboard</a><?php endif;?>
<?php if((int)$_SESSION['user_role']===2):?><a class="nav-link" href="/carecore/principal">Back to Principal Dashboard</a><?php endif;?>
<a class="nav-link" href="/carecore/home">View Public Website</a>
<a class="nav-link" href="/carecore/logout">Logout</a></nav></aside>
<main class="col-12 col-lg-10 p-0"><div class="topbar d-flex justify-content-between align-items-center">
<div class="d-flex align-items-center gap-3"><button class="btn btn-outline-secondary d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#sidebarNav">&#9776;</button>
<h1 class="h4 fw-bold mb-0"><?=e($pageTitle)?></h1></div>
<span class="text-muted small"><?=e(displayName($_SESSION['name'],$_SESSION['surname']??null))?> (<?=e(displayUsername($_SESSION['username']))?>)<?=((int)$_SESSION['user_role']!==3)?' - oversight':''?></span></div>
<div class="p-4">
<?php if((int)$_SESSION['user_role']===0&&$activeMenu!=='profile'){
 require_once __DIR__.'/parent_schema.php';
 if(!hasIdDocument($pdo,(int)$_SESSION['user_id'])):?>
<div class="alert alert-warning d-flex justify-content-between align-items-center">
<span><strong>Your ID document is required.</strong> Upload it once in your profile. Admission applications cannot be submitted without it.</span>
<a class="btn btn-warning btn-sm" href="/carecore/parent/profile">Upload now</a></div>
<?php endif;}?>
