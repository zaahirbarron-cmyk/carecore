<?php
require_once dirname(__DIR__,3).'/carecore/core/bootstrap.php';requireLogin(1);
$theme=getTheme($pdo);$centreName=getSetting($pdo,'centre_name','');$pageTitle=$pageTitle??'Dashboard';$activeMenu=$activeMenu??'dashboard';
$menu=[['dashboard','Dashboard','/carecore/owner'],['organisation','Organisation','/carecore/owner/organisation'],['users','People and Accounts','/carecore/owner/users'],['admissions','Admissions','/carecore/principal/admissions'],['classes','Classes','/carecore/owner/classes'],['attendance','Attendance','/carecore/owner/attendance'],['audit','Audit Logs','/carecore/owner/audit']];
$web=[['pages','Pages','/carecore/owner/website/pages'],['navigation','Navigation','/carecore/owner/website/navigation'],['theme','Theme Colours','/carecore/owner/website/theme'],['websettings','Navbar and Footer','/carecore/owner/website/settings'],['preview','Preview Website','/carecore/owner/preview']];
?>
<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($pageTitle)?> | <?=e($centreName)?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="/carecore/assets/css/dashboard.css" rel="stylesheet">
<style>:root{--primary:<?=e($theme['primary_color']??'#2563eb')?>;--secondary:<?=e($theme['secondary_color']??'#0f766e')?>;--accent:<?=e($theme['accent_color']??'#f59e0b')?>;--radius:<?=e($theme['card_radius']??'16')?>px}</style></head>
<body><div class="container-fluid"><div class="row">
<aside class="col-lg-2 sidebar offcanvas-lg offcanvas-start p-3" tabindex="-1" id="sidebarNav"><div class="d-flex justify-content-between"><div><div class="brand"><?=e($centreName)?></div><div class="small text-secondary mb-3">Owner Dashboard</div></div><button class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#sidebarNav"></button></div>
<nav class="nav flex-column">
<?php foreach($menu as $m):?><a class="nav-link <?=$activeMenu===$m[0]?'active':''?>" href="<?=$m[2]?>"><?=$m[1]?></a><?php endforeach;?>
<div class="nav-heading">Website</div>
<?php foreach($web as $m):?><a class="nav-link <?=$activeMenu===$m[0]?'active':''?>" href="<?=$m[2]?>"><?=$m[1]?></a><?php endforeach;?>
<a class="nav-link" href="/carecore/home" target="_blank">View Live Website</a>
<div class="nav-heading">Coming modules</div>
<div class="small text-secondary px-2">Finance, Attendance, Events, Projects, Delegations, Communications, Care and Safety, Consent, Holidays, Compliance, Procurement, HR, Inventory, Operations, Reports. Built in sequence, no dummy buttons.</div>
<div class="nav-heading">System</div><a class="nav-link" href="/carecore/logout">Logout</a></nav></aside>
<main class="col-12 col-lg-10 p-0"><div class="topbar d-flex justify-content-between align-items-center"><div class="d-flex align-items-center gap-3"><button class="btn btn-outline-secondary d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#sidebarNav">&#9776;</button><h1 class="h4 fw-bold mb-0"><?=e($pageTitle)?></h1></div>
<div class="d-flex align-items-center gap-3"><a class="btn btn-outline-primary btn-sm" href="/carecore/owner/preview">Preview Website</a><span class="text-muted small"><?=e(displayName($_SESSION['name'],$_SESSION['surname']??null))?> (<?=e(displayUsername($_SESSION['username']))?>)</span></div></div><div class="p-4">
