<?php
declare(strict_types=1);
$backend=dirname(__DIR__,2).'/carecore';
if(!file_exists($backend.'/storage/installed.lock')){header('Location: /carecore/setup');exit;}
require_once $backend.'/core/bootstrap.php';require_once __DIR__.'/includes/website_schema.php';ensureWebsiteSchema($pdo);
$slug=preg_replace('/[^a-z0-9-]/','',storeLower($_GET['slug']??'home'));$preview=isset($_GET['preview']);
if($preview&&empty($_SESSION['user_id'])){header('Location: /carecore/login');exit;}
$s=$pdo->prepare("SELECT * FROM website_pages WHERE slug=?".($preview?'':" AND status='published'")." LIMIT 1");$s->execute([$slug]);$page=$s->fetch();
if(!$page){http_response_code(404);die('Page not found.');}
$centre=getSetting($pdo,'centre_name','');$theme=getTheme($pdo);$navStyle=(int)getWebsiteSetting($pdo,'navbar_style','2');$footStyle=(int)getWebsiteSetting($pdo,'footer_style','2');
$nav=$pdo->query("SELECT n.label,n.custom_url,n.opens_new_tab,p.slug FROM website_navigation n LEFT JOIN website_pages p ON p.id=n.page_id WHERE n.is_visible=1 AND (n.custom_url IS NOT NULL OR p.status='published') ORDER BY n.sort_order")->fetchAll();
$s=$pdo->prepare("SELECT * FROM website_sections WHERE page_id=? AND is_visible=1 ORDER BY sort_order");$s->execute([$page['id']]);$sections=$s->fetchAll();
$contacts=$pdo->query("SELECT * FROM organisation_contacts WHERE is_public=1 ORDER BY sort_order")->fetchAll();
$navClass=$navStyle===2?'sticky-top':($navStyle===3?'sticky-top smart-nav':'');
$programmes=[];
foreach($sections as $sec)if($sec['section_type']==='programmes'){
 require_once __DIR__.'/includes/classes_schema.php';ensureClassesSchema($pdo);
 $programmes=$pdo->query("SELECT c.*,t.name teacher_name,t.surname teacher_surname,
  (CASE WHEN c.class_teacher_id IS NOT NULL THEN 1 ELSE 0 END+CASE WHEN c.assistant_teacher_id IS NOT NULL THEN 1 ELSE 0 END) staff_count
  FROM classes c LEFT JOIN users t ON t.id=c.class_teacher_id
  WHERE c.status='active' AND c.show_on_website=1
  ORDER BY c.website_sort_order,c.age_group,c.name")->fetchAll();
 break;}
$needsSwiper=false;foreach($sections as $sec)if(($sec['section_type']==='hero'&&(int)$sec['design_variant']===5||$sec['section_type']==='gallery'&&(int)$sec['design_variant']===1)&&heroSlides($pdo,(int)$sec['id']))$needsSwiper=true;
?>
<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($page['meta_title']?:$page['title'])?> | <?=e($centre)?></title>
<meta name="description" content="<?=e($page['meta_description']??'')?>"><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="/carecore/assets/css/website.css" rel="stylesheet"><?php if($needsSwiper):?><link href="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css" rel="stylesheet"><?php endif;?>
<style>:root{--primary:<?=e($theme['primary_color']??'#2563eb')?>;--secondary:<?=e($theme['secondary_color']??'#0f766e')?>;--accent:<?=e($theme['accent_color']??'#f59e0b')?>;--background:<?=e($theme['background_color']??'#fff')?>;--text:<?=e($theme['text_color']??'#1f2937')?>;--navbar:<?=e($theme['navbar_color']??'#fff')?>;--footer:<?=e($theme['footer_color']??'#0f172a')?>;--btn-radius:<?=e($theme['button_radius']??12)?>px;--card-radius:<?=e($theme['card_radius']??16)?>px}</style></head>
<body><?php if($preview):?><div class="bg-warning text-center py-2 small fw-bold">Draft preview - only logged-in staff can see this</div><?php endif;?>
<nav class="navbar navbar-expand-lg <?=$navClass?> shadow-sm" id="mainNav"><div class="container"><a class="navbar-brand fw-bold" href="/carecore/home"><?=e($centre)?></a>
<button class="navbar-toggler" data-bs-toggle="collapse" data-bs-target="#navMenu"><span class="navbar-toggler-icon"></span></button>
<div class="collapse navbar-collapse" id="navMenu"><ul class="navbar-nav ms-auto">
<?php foreach($nav as $n):?><li class="nav-item"><a class="nav-link <?=($n['slug']??'')===$slug?'active fw-bold':''?>" href="<?=e($n['custom_url']?:'/carecore/page/'.$n['slug'])?>" <?=$n['opens_new_tab']?'target="_blank" rel="noopener"':''?>><?=e($n['label'])?></a></li><?php endforeach;?>
<?php if(!empty($_SESSION['user_id'])):?>
<li class="nav-item ms-lg-2"><a class="btn btn-primary" href="<?=e(dashboardPath((int)$_SESSION['user_role']))?>">Dashboard</a></li>
<li class="nav-item ms-lg-2"><a class="btn btn-outline-primary" href="/carecore/logout">Logout</a></li>
<?php else:?>
<?php if(getWebsiteSetting($pdo,'show_apply_button','1')==='1'):?><li class="nav-item ms-lg-2"><a class="btn btn-primary" href="/carecore/register">Apply</a></li><?php endif;?>
<?php if(getWebsiteSetting($pdo,'show_login_button','1')==='1'):?><li class="nav-item ms-lg-2"><a class="btn btn-outline-primary" href="/carecore/login">Login</a></li><?php endif;?>
<?php endif;?>
</ul></div></div></nav>
<main>
<?php if(!$sections):?><section class="container py-5"><h1><?=e($page['title'])?></h1><p class="text-muted">Content coming soon.</p></section><?php endif;?>
<?php foreach($sections as $sec):$v=(int)$sec['design_variant'];?>
<?php if($sec['section_type']==='hero'):
$slides=in_array($v,[4,5,6],true)?heroSlides($pdo,(int)$sec['id']):[];
$set=json_decode($sec['settings']??'',true)?:[];$overlay=max(0,min(90,(int)($set['overlay_darkness']??55)))/100;
if($v>=4&&!$slides)$v=1;
$heroText=function($heading,$sub)use($sec,$centre){?>
<h1 class="display-5 fw-bold"><?=e($heading?:$centre)?></h1>
<?php if($sub):?><p class="lead"><?=e($sub)?></p><?php endif;?>
<?php if($sec['body']):?><p><?=nl2br(e($sec['body']))?></p><?php endif;?>
<?php if($sec['button_text']):?><a class="btn btn-primary btn-lg" href="<?=e($sec['button_url']?:'#')?>"><?=e($sec['button_text'])?></a><?php endif;?><?php };?>
<?php if($v===4):$sl=$slides[0];?>
<section class="hero hero-4" style="background-image:linear-gradient(rgba(0,0,0,<?=$overlay?>),rgba(0,0,0,<?=$overlay?>)),url('/carecore/hero-image?id=<?=$sl['id']?>')">
<div class="container"><div class="col-lg-7"><?php $heroText($sl['title']?:$sec['heading'],$sl['subtitle']?:$sec['subheading']);?></div></div></section>
<?php elseif($v===5):?>
<section class="hero hero-5"><div class="swiper heroSwiper"><div class="swiper-wrapper">
<?php foreach($slides as $sl):?>
<div class="swiper-slide" style="background-image:linear-gradient(rgba(0,0,0,<?=$overlay?>),rgba(0,0,0,<?=$overlay?>)),url('/carecore/hero-image?id=<?=$sl['id']?>')"
 role="img" aria-label="<?=e($sl['alt_text']?:'')?>">
<div class="container"><div class="col-lg-7"><?php $heroText($sl['title']?:$sec['heading'],$sl['subtitle']?:$sec['subheading']);?></div></div></div>
<?php endforeach;?></div><div class="swiper-pagination"></div></div></section>
<?php elseif($v===6):$sl=$slides[0];?>
<section class="hero hero-6"><div class="container"><div class="row align-items-center g-4">
<div class="col-lg-6"><?php $heroText($sl['title']?:$sec['heading'],$sl['subtitle']?:$sec['subheading']);?></div>
<div class="col-lg-6"><img src="/carecore/hero-image?id=<?=$sl['id']?>" alt="<?=e($sl['alt_text']?:'')?>" class="hero-split-img"></div>
</div></div></section>
<?php else:?>
<section class="hero hero-<?=$v?>"><div class="container"><div class="row align-items-center"><div class="<?=$v===1?'col-lg-7':'col-lg-8 mx-auto text-center'?>">
<?php $heroText($sec['heading'],$sec['subheading']);?>
</div><?php if($v===1):?><div class="col-lg-5"><div class="card p-5 text-center bg-light"><div class="display-6"><?=e($centre)?></div><p class="text-muted mb-0"><?=e(getWebsiteSetting($pdo,'site_tagline',''))?></p></div></div><?php endif;?></div></div></section>
<?php endif;?>
<?php elseif($sec['section_type']==='about'):$set=json_decode($sec['settings']??'',true)?:[];
$eyebrow=$set['eyebrow']??'Our story';?>
<?php if($v===1):?>
<section class="about-snap about-editorial"><div class="container">
<div class="row"><div class="col-lg-5">
<div class="about-eyebrow"><?=e($eyebrow)?></div>
<h2 class="about-headline"><?=e($sec['heading'])?></h2></div>
<div class="col-lg-6 offset-lg-1 about-editorial-body">
<div class="about-rule"></div>
<?php if($sec['subheading']):?><p class="lead"><?=e($sec['subheading'])?></p><?php endif;?>
<?php if($sec['body']):?><p><?=nl2br(e($sec['body']))?></p><?php endif;?>
<?php if($sec['button_text']):?><div class="text-end"><a class="btn btn-primary" href="<?=e($sec['button_url']?:'#')?>"><?=e($sec['button_text'])?></a></div><?php endif;?>
</div></div></div></section>
<?php elseif($v===2):?>
<section class="about-snap"><div class="container">
<div class="about-eyebrow mb-3"><?=e($eyebrow)?></div>
<div class="row g-3">
<div class="col-lg-6"><div class="bento-card bento-tall">
<h2 class="about-headline-sm"><?=e($sec['heading'])?></h2>
<?php if($sec['subheading']):?><p class="lead"><?=e($sec['subheading'])?></p><?php endif;?>
<?php if($sec['body']):?><p class="mb-0"><?=nl2br(e($sec['body']))?></p><?php endif;?>
<?php if($sec['button_text']):?><a class="btn btn-primary mt-3 align-self-start" href="<?=e($sec['button_url']?:'#')?>"><?=e($sec['button_text'])?></a><?php endif;?>
</div></div>
<div class="col-lg-6"><div class="row g-3 h-100">
<div class="col-12"><div class="bento-card bento-metric">
<div class="bento-metric-big"><?=e($set['metric']??$centre)?></div>
<?php if(!empty($set['metric_label'])):?><div class="text-muted"><?=e($set['metric_label'])?></div><?php endif;?>
</div></div>
<div class="col-12"><div class="bento-card"><div class="row g-3">
<?php foreach([1,2] as $n):if(!empty($set['value'.$n.'_title'])||!empty($set['value'.$n.'_text'])):?>
<div class="col-sm-6"><h3 class="h6 fw-bold"><?=e($set['value'.$n.'_title']??'')?></h3>
<p class="mb-0 small"><?=e($set['value'.$n.'_text']??'')?></p></div>
<?php endif;endforeach;?>
</div></div></div>
</div></div></div></div></section>
<?php else:?>
<section class="about-snap about-staircase"><div class="container">
<div class="about-eyebrow"><?=e($eyebrow)?></div>
<h2 class="about-headline about-step-1"><?=e($sec['heading'])?></h2>
<div class="about-step-2">
<?php if($sec['subheading']):?><p class="lead"><?=e($sec['subheading'])?></p><?php endif;?>
<?php if($sec['body']):?><p><?=nl2br(e($sec['body']))?></p><?php endif;?>
</div>
<div class="about-step-3">
<?php if(!empty($set['pull_quote'])):?><blockquote><?=e($set['pull_quote'])?></blockquote><?php endif;?>
<?php if($sec['button_text']):?><a class="btn btn-primary" href="<?=e($sec['button_url']?:'#')?>"><?=e($sec['button_text'])?></a><?php endif;?>
</div></div></section>
<?php endif;?>
<?php elseif($sec['section_type']==='programmes'):$set=json_decode($sec['settings']??'',true)?:[];
$pillars=array_filter([$set['pillar1']??null,$set['pillar2']??null,$set['pillar3']??null]);
$tags=array_filter(array_map('trim',explode(',',$set['activity_tags']??'')));
$progFacts=function($c){?>
<?php if($c['age_group']):?><div><span>Age group</span><strong><?=e($c['age_group'])?></strong></div><?php endif;?>
<?php if($c['capacity']):?><div><span>Class size</span><strong>Max <?=e($c['capacity'])?> children</strong></div><?php endif;?>
<?php if($c['capacity']&&$c['staff_count']):?><div><span>Ratio</span><strong>1:<?=ceil($c['capacity']/$c['staff_count'])?></strong></div><?php endif;?>
<?php if($c['teacher_name']):?><div><span>Teacher</span><strong><?=e(ucfirst($c['teacher_name']).' '.ucfirst($c['teacher_surname']))?></strong></div><?php endif;?>
<?php if($c['classroom']):?><div><span>Classroom</span><strong><?=e($c['classroom'])?></strong></div><?php endif;?>
<?php };?>
<section class="prog-snap"><div class="container">
<div class="about-eyebrow"><?=e($set['eyebrow']??'Our programmes')?></div>
<h2 class="about-headline-sm mb-2"><?=e($sec['heading'])?></h2>
<?php if($sec['subheading']):?><p class="lead text-muted mb-4"><?=e($sec['subheading'])?></p><?php endif;?>
<?php if(!$programmes):?><p class="text-muted">Our classes will be listed here soon. Please contact us for age groups and availability.</p>
<?php elseif($v===1):?>
<div class="prog-tabs" role="tablist">
<?php foreach($programmes as $i=>$c):?>
<button type="button" class="prog-tab <?=$i===0?'active':''?>" data-prog-target="prog<?=$sec['id']?>-<?=$i?>" role="tab">
<?=e($c['age_group']?:$c['name'])?></button>
<?php endforeach;?></div>
<?php foreach($programmes as $i=>$c):?>
<div class="prog-folder <?=$i===0?'active':''?>" id="prog<?=$sec['id']?>-<?=$i?>">
<div class="row g-4"><div class="col-lg-7">
<h3 class="fw-bold"><?=e($c['name'])?></h3>
<?php if($c['public_description']):?><p><?=nl2br(e($c['public_description']))?></p><?php endif;?>
<?php if($sec['button_text']):?><a class="btn btn-primary" href="<?=e($sec['button_url']?:'#')?>"><?=e($sec['button_text'])?></a><?php endif;?>
</div><div class="col-lg-5"><div class="prog-facts"><div class="prog-facts-title">Quick facts</div><?php $progFacts($c);?></div></div></div>
<?php if($pillars):?><div class="prog-pillars"><?php foreach($pillars as $pillar):?><div><?=e($pillar)?></div><?php endforeach;?></div><?php endif;?>
</div><?php endforeach;?>
<?php elseif($v===2):?>
<div class="row g-4"><div class="col-lg-4"><div class="prog-index">
<?php foreach($programmes as $i=>$c):?>
<button type="button" class="prog-index-item <?=$i===0?'active':''?>" data-prog-target="prog<?=$sec['id']?>-<?=$i?>">
<span class="prog-index-num"><?=str_pad($i+1,2,'0',STR_PAD_LEFT)?>.</span>
<?=e($c['name'])?><?php if($c['age_group']):?> <small>(<?=e($c['age_group'])?>)</small><?php endif;?></button>
<?php endforeach;?></div></div>
<div class="col-lg-8">
<?php foreach($programmes as $i=>$c):?>
<div class="prog-panel <?=$i===0?'active':''?>" id="prog<?=$sec['id']?>-<?=$i?>">
<h3 class="fw-bold"><?=e($c['name'])?></h3>
<?php if($c['public_description']):?><p><?=nl2br(e($c['public_description']))?></p><?php endif;?>
<div class="prog-stats"><?php $progFacts($c);?></div>
<?php if($sec['button_text']):?><div class="text-end mt-3"><a href="<?=e($sec['button_url']?:'#')?>"><?=e($sec['button_text'])?> &rarr;</a></div><?php endif;?>
</div><?php endforeach;?></div></div>
<?php else:?>
<?php foreach($programmes as $i=>$c):$flip=$i%2===1;?>
<div class="prog-zig <?=$flip?'prog-zig-flip':''?>">
<div class="prog-zig-title">
<?php if($c['age_group']):?><div class="about-eyebrow"><?=e($c['age_group'])?></div><?php endif;?>
<h3><?=e($c['name'])?></h3></div>
<div class="prog-zig-body">
<?php if($c['public_description']):?><p><?=nl2br(e($c['public_description']))?></p><?php endif;?>
<?php if($tags):?><div class="prog-tags"><?php foreach($tags as $tag):?><span><?=e($tag)?></span><?php endforeach;?></div><?php endif;?>
</div></div>
<?php endforeach;?>
<?php if($sec['button_text']):?><div class="text-center mt-4"><a class="btn btn-primary btn-lg" href="<?=e($sec['button_url']?:'#')?>"><?=e($sec['button_text'])?></a></div><?php endif;?>
<?php endif;?>
</div></section>
<?php elseif($sec['section_type']==='gallery'):$photos=heroSlides($pdo,(int)$sec['id']);?>
<section class="gallery-snap"><div class="container">
<div class="about-eyebrow"><?=e($sec['subheading']?:'Gallery')?></div>
<h2 class="about-headline-sm mb-4"><?=e($sec['heading'])?></h2>
<?php if(!$photos):?><p class="text-muted">Photos coming soon.</p>
<?php elseif($v===1):?>
<div class="swiper galleryPeek"><div class="swiper-wrapper">
<?php foreach($photos as $ph):?>
<div class="swiper-slide"><figure>
<img src="/carecore/gallery-image?id=<?=$ph['id']?>" alt="<?=e($ph['alt_text']?:'')?>">
<?php if($ph['title']):?><figcaption><?=e($ph['title'])?><?php if($ph['subtitle']):?> <span><?=e($ph['subtitle'])?></span><?php endif;?></figcaption><?php endif;?>
</figure></div><?php endforeach;?>
</div><div class="swiper-pagination"></div></div>
<?php elseif($v===2):?>
<div class="gallery-stage">
<figure class="gallery-stage-main">
<img id="stageImg<?=$sec['id']?>" src="/carecore/gallery-image?id=<?=$photos[0]['id']?>" alt="<?=e($photos[0]['alt_text']?:'')?>">
<figcaption id="stageCap<?=$sec['id']?>"><?=e($photos[0]['title']??'')?></figcaption></figure>
<div class="gallery-thumbs">
<?php foreach($photos as $i=>$ph):?>
<button type="button" class="gallery-thumb <?=$i===0?'active':''?>" data-stage="<?=$sec['id']?>"
 data-src="/carecore/gallery-image?id=<?=$ph['id']?>" data-cap="<?=e($ph['title']??'')?>" data-alt="<?=e($ph['alt_text']??'')?>">
<img src="/carecore/gallery-image?id=<?=$ph['id']?>" alt="<?=e($ph['alt_text']?:'')?>"></button>
<?php endforeach;?></div></div>
<?php else:?>
<div class="viewmaster" id="vm<?=$sec['id']?>">
<div class="viewmaster-window">
<?php foreach($photos as $i=>$ph):?>
<figure class="viewmaster-frame <?=$i===0?'active':''?>">
<img src="/carecore/gallery-image?id=<?=$ph['id']?>" alt="<?=e($ph['alt_text']?:'')?>">
<?php if($ph['title']):?><figcaption><?=e($ph['title'])?></figcaption><?php endif;?></figure>
<?php endforeach;?></div>
<div class="viewmaster-controls">
<button type="button" class="btn btn-outline-primary" data-vm-prev="<?=$sec['id']?>">&larr; Click back</button>
<span class="viewmaster-count" id="vmCount<?=$sec['id']?>">1 / <?=count($photos)?></span>
<button type="button" class="btn btn-primary" data-vm-next="<?=$sec['id']?>">Click next &rarr;</button>
</div></div>
<?php endif;?>
<?php if($sec['button_text']):?><div class="text-center mt-4"><a class="btn btn-primary" href="<?=e($sec['button_url']?:'#')?>"><?=e($sec['button_text'])?></a></div><?php endif;?>
</div></section>
<?php else:?>
<section class="py-5 <?=$v===2?'bg-light':''?>"><div class="container"><div class="<?=$v===3?'text-center col-lg-8 mx-auto':''?>">
<?php if($sec['heading']):?><h2 class="fw-bold"><?=e($sec['heading'])?></h2><?php endif;?>
<?php if($sec['subheading']):?><p class="lead text-muted"><?=e($sec['subheading'])?></p><?php endif;?>
<?php if($sec['body']):?><p><?=nl2br(e($sec['body']))?></p><?php endif;?>
<?php if($sec['section_type']==='contact'):?><?php foreach($contacts as $c):?><div><strong><?=e($c['label'])?>:</strong> <?=e($c['value'])?></div><?php endforeach;?><?php endif;?>
<?php if($sec['button_text']):?><a class="btn btn-primary mt-2" href="<?=e($sec['button_url']?:'#')?>"><?=e($sec['button_text'])?></a><?php endif;?>
</div></div></section><?php endif;endforeach;?>
</main>
<footer class="py-5 mt-0"><div class="container <?=$footStyle===1?'text-center':''?>">
<?php if($footStyle===3):?><div class="display-6 fw-bold mb-3"><?=e($centre)?></div><?php else:?><div class="fw-bold mb-2"><?=e($centre)?></div><?php endif;?>
<div class="small"><?=e(getWebsiteSetting($pdo,'footer_text',''))?></div>
<div class="small mt-2"><?php foreach($contacts as $c):?><span class="me-3"><?=e($c['label'])?>: <?=e($c['value'])?></span><?php endforeach;?></div>
<div class="small mt-3">&copy; <?=date('Y')?> <?=e($centre)?></div></div></footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if($needsSwiper):?><script src="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js"></script>
<script>
const reduceMotion=matchMedia('(prefers-reduced-motion: reduce)').matches;
document.querySelectorAll('.galleryPeek').forEach(function(el){
 new Swiper(el,{slidesPerView:1.15,centeredSlides:true,spaceBetween:16,loop:true,speed:700,
  breakpoints:{768:{slidesPerView:1.6,spaceBetween:24},1200:{slidesPerView:2.2,spaceBetween:32}},
  autoplay:reduceMotion?false:{delay:4000,disableOnInteraction:false,pauseOnMouseEnter:true},
  pagination:{el:el.querySelector('.swiper-pagination'),clickable:true}});
});
new Swiper('.heroSwiper',{effect:'fade',fadeEffect:{crossFade:true},loop:true,speed:900,
 autoplay:reduceMotion?false:{delay:5000,disableOnInteraction:false,pauseOnMouseEnter:true},
 pagination:{el:'.swiper-pagination',clickable:true}});
</script><?php endif;?>
<?php if($navStyle===3):?><script>let last=0;addEventListener('scroll',()=>{let y=scrollY;document.getElementById('mainNav').classList.toggle('nav-hidden',y>last&&y>120);last=y;});</script><?php endif;?>
<script>
document.querySelectorAll('[data-prog-target]').forEach(function(btn){
 btn.addEventListener('click',function(){
  var group=btn.closest('.prog-snap');
  group.querySelectorAll('[data-prog-target]').forEach(function(b){b.classList.remove('active');});
  btn.classList.add('active');
  group.querySelectorAll('.prog-folder,.prog-panel').forEach(function(p){p.classList.remove('active');});
  var panel=document.getElementById(btn.dataset.progTarget);
  if(panel)panel.classList.add('active');
 });
});
</script>
<script>
document.querySelectorAll('[data-stage]').forEach(function(btn){
 btn.addEventListener('click',function(){
  var id=btn.dataset.stage,img=document.getElementById('stageImg'+id),cap=document.getElementById('stageCap'+id);
  img.classList.add('morphing');
  setTimeout(function(){img.src=btn.dataset.src;img.alt=btn.dataset.alt;cap.textContent=btn.dataset.cap;
   img.onload=function(){img.classList.remove('morphing');};},180);
  btn.parentElement.querySelectorAll('.gallery-thumb').forEach(function(b){b.classList.remove('active');});
  btn.classList.add('active');
 });
});
document.querySelectorAll('.viewmaster').forEach(function(vm){
 var frames=vm.querySelectorAll('.viewmaster-frame'),idx=0;
 var count=vm.querySelector('.viewmaster-count');
 function show(n){frames[idx].classList.remove('active');
  idx=(n+frames.length)%frames.length;frames[idx].classList.add('active');
  count.textContent=(idx+1)+' / '+frames.length;}
 vm.querySelector('[data-vm-next]').addEventListener('click',function(){show(idx+1);});
 vm.querySelector('[data-vm-prev]').addEventListener('click',function(){show(idx-1);});
});
</script>
</body></html>
