<?php
// Public website navbar for auth pages. Expects bootstrap loaded ($pdo).
// Optional: $pageTitle, $activeAuth ('login'|'register')
$centre=$centre??getSetting($pdo,'centre_name','');
$theme=getTheme($pdo);
$navStyle=(int)getWebsiteSetting($pdo,'navbar_style','2');
$footStyle=(int)getWebsiteSetting($pdo,'footer_style','2');
try{$nav=$pdo->query("SELECT n.label,n.custom_url,n.opens_new_tab,p.slug FROM website_navigation n LEFT JOIN website_pages p ON p.id=n.page_id WHERE n.is_visible=1 AND (n.custom_url IS NOT NULL OR p.status='published') ORDER BY n.sort_order")->fetchAll();}catch(Throwable $e){$nav=[];}
try{$contacts=$pdo->query("SELECT * FROM organisation_contacts WHERE is_public=1 ORDER BY sort_order")->fetchAll();}catch(Throwable $e){$contacts=[];}
$navClass=$navStyle===2?'sticky-top':($navStyle===3?'sticky-top smart-nav':'');
$pageTitle=$pageTitle??$centre;$activeAuth=$activeAuth??'';
?>
<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=e($pageTitle)?> | <?=e($centre)?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="/carecore/assets/css/website.css" rel="stylesheet">
<style>:root{--primary:<?=e($theme['primary_color']??'#2563eb')?>;--secondary:<?=e($theme['secondary_color']??'#0f766e')?>;--accent:<?=e($theme['accent_color']??'#f59e0b')?>;--background:<?=e($theme['background_color']??'#fff')?>;--text:<?=e($theme['text_color']??'#1f2937')?>;--navbar:<?=e($theme['navbar_color']??'#fff')?>;--footer:<?=e($theme['footer_color']??'#0f172a')?>;--btn-radius:<?=e($theme['button_radius']??12)?>px;--card-radius:<?=e($theme['card_radius']??16)?>px}
body{background:#f8fafc;display:flex;flex-direction:column;min-height:100vh}main{flex:1}</style></head>
<body>
<nav class="navbar navbar-expand-lg <?=$navClass?> shadow-sm" id="mainNav"><div class="container">
<a class="navbar-brand fw-bold" href="/carecore/home"><?=e($centre)?></a>
<button class="navbar-toggler" data-bs-toggle="collapse" data-bs-target="#navMenu"><span class="navbar-toggler-icon"></span></button>
<div class="collapse navbar-collapse" id="navMenu"><ul class="navbar-nav ms-auto">
<?php foreach($nav as $n):?><li class="nav-item"><a class="nav-link" href="<?=e($n['custom_url']?:'/carecore/page/'.$n['slug'])?>" <?=$n['opens_new_tab']?'target="_blank" rel="noopener"':''?>><?=e($n['label'])?></a></li><?php endforeach;?>
<?php if(!empty($_SESSION['user_id'])):?>
<li class="nav-item ms-lg-2"><a class="btn btn-primary" href="<?=e(dashboardPath((int)$_SESSION['user_role']))?>">Dashboard</a></li>
<li class="nav-item ms-lg-2"><a class="btn btn-outline-primary" href="/carecore/logout">Logout</a></li>
<?php else:?>
<?php if(getWebsiteSetting($pdo,'show_apply_button','1')==='1'):?><li class="nav-item ms-lg-2"><a class="btn <?=$activeAuth==='register'?'btn-secondary':'btn-primary'?>" href="/carecore/register">Apply</a></li><?php endif;?>
<?php if(getWebsiteSetting($pdo,'show_login_button','1')==='1'):?><li class="nav-item ms-lg-2"><a class="btn <?=$activeAuth==='login'?'btn-primary':'btn-outline-primary'?>" href="/carecore/login">Login</a></li><?php endif;?>
<?php endif;?>
</ul></div></div></nav>
