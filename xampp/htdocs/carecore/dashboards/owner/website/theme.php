<?php $pageTitle='Theme Colours';$activeMenu='theme';require_once __DIR__.'/../../../includes/dashboard_header.php';
$defaults=['primary_color'=>'#2563eb','secondary_color'=>'#0f766e','accent_color'=>'#f59e0b','background_color'=>'#ffffff','text_color'=>'#1f2937','navbar_color'=>'#ffffff','footer_color'=>'#0f172a','button_radius'=>'12','card_radius'=>'16'];
$msg=null;
if($_SERVER['REQUEST_METHOD']==='POST'){$vals=($_POST['action']??'')==='restore'?$defaults:$_POST;
 $s=$pdo->prepare("INSERT INTO website_theme_settings(setting_key,setting_value,updated_by)VALUES(?,?,?)ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)");
 foreach($defaults as $k=>$d)if(isset($vals[$k]))$s->execute([$k,$vals[$k],$_SESSION['user_id']]);
 audit($pdo,'theme_updated','website_theme',null);$msg='Theme saved. Preview the website to see it.';$theme=getTheme($pdo);}
$labels=['primary_color'=>'Primary','secondary_color'=>'Secondary','accent_color'=>'Accent','background_color'=>'Background','text_color'=>'Text','navbar_color'=>'Navbar','footer_color'=>'Footer'];?>
<?php if($msg):?><div class="alert alert-success"><?=$msg?></div><?php endif;?>
<form method="post"><div class="card p-4 mb-3"><div class="row g-3">
<?php foreach($labels as $k=>$l):?><div class="col-md-3"><label class="form-label"><?=$l?></label><input type="color" name="<?=$k?>" class="form-control form-control-color w-100" value="<?=e($theme[$k]??$defaults[$k])?>"></div><?php endforeach;?>
<div class="col-md-3"><label class="form-label">Button radius (px)</label><input type="number" min="0" max="40" name="button_radius" class="form-control" value="<?=e($theme['button_radius']??12)?>"></div>
<div class="col-md-3"><label class="form-label">Card radius (px)</label><input type="number" min="0" max="40" name="card_radius" class="form-control" value="<?=e($theme['card_radius']??16)?>"></div>
</div></div><button class="btn btn-primary px-4">Save Theme</button> <a class="btn btn-outline-primary" href="/carecore/owner/preview">Preview Website</a>
<button name="action" value="restore" class="btn btn-outline-secondary" onclick="return confirm('Restore default theme?')">Restore defaults</button></form>
<?php require_once __DIR__.'/../../../includes/dashboard_footer.php';
