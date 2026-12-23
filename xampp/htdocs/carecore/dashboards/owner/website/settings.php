<?php $pageTitle='Navbar and Footer';$activeMenu='websettings';require_once __DIR__.'/../../../includes/dashboard_header.php';$msg=null;
if($_SERVER['REQUEST_METHOD']==='POST'){$s=$pdo->prepare("INSERT INTO website_settings(setting_key,setting_value,updated_by)VALUES(?,?,?)ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)");
 foreach(['navbar_style','footer_style','site_tagline','footer_text'] as $k)$s->execute([$k,$_POST[$k]??'',$_SESSION['user_id']]);
 $s->execute(['show_login_button',isset($_POST['show_login_button'])?'1':'0',$_SESSION['user_id']]);$s->execute(['show_apply_button',isset($_POST['show_apply_button'])?'1':'0',$_SESSION['user_id']]);
 audit($pdo,'website_settings_updated','website_settings',null);$msg='Saved.';}
$nav=(int)getWebsiteSetting($pdo,'navbar_style','2');$foot=(int)getWebsiteSetting($pdo,'footer_style','2');?>
<?php if($msg):?><div class="alert alert-success"><?=$msg?></div><?php endif;?>
<form method="post"><div class="card p-4 mb-3"><h2 class="h5 fw-bold">Navbar design</h2><div class="row g-3">
<?php foreach([1=>['Standard','Scrolls away with the page'],2=>['Sticky','Always pinned to the top'],3=>['Smart','Hides scrolling down, slides back scrolling up']] as $i=>$o):?>
<div class="col-md-4"><label class="border rounded-4 p-3 d-block h-100"><input type="radio" name="navbar_style" value="<?=$i?>" <?=$nav===$i?'checked':''?>> <strong><?=$o[0]?></strong><div class="text-muted small"><?=$o[1]?></div></label></div><?php endforeach;?></div>
<div class="form-check mt-3"><input class="form-check-input" type="checkbox" name="show_login_button" <?=getWebsiteSetting($pdo,'show_login_button','1')==='1'?'checked':''?>><label class="form-check-label">Show Login button</label></div>
<div class="form-check"><input class="form-check-input" type="checkbox" name="show_apply_button" <?=getWebsiteSetting($pdo,'show_apply_button','1')==='1'?'checked':''?>><label class="form-check-label">Show Apply button</label></div></div>
<div class="card p-4 mb-3"><h2 class="h5 fw-bold">Footer design</h2><div class="row g-3">
<?php foreach([1=>['Simple centred','Name and links centred'],2=>['Columns','About, links, contact'],3=>['Dark big name','Bold centre name footer']] as $i=>$o):?>
<div class="col-md-4"><label class="border rounded-4 p-3 d-block h-100"><input type="radio" name="footer_style" value="<?=$i?>" <?=$foot===$i?'checked':''?>> <strong><?=$o[0]?></strong><div class="text-muted small"><?=$o[1]?></div></label></div><?php endforeach;?></div>
<div class="mt-3"><label class="form-label">Site tagline</label><input name="site_tagline" class="form-control" value="<?=e(getWebsiteSetting($pdo,'site_tagline',''))?>"></div>
<div class="mt-3"><label class="form-label">Footer text</label><input name="footer_text" class="form-control" value="<?=e(getWebsiteSetting($pdo,'footer_text',''))?>"></div></div>
<button class="btn btn-primary px-4">Save</button> <a class="btn btn-outline-primary" href="/carecore/owner/preview">Preview Website</a></form>
<?php require_once __DIR__.'/../../../includes/dashboard_footer.php';
