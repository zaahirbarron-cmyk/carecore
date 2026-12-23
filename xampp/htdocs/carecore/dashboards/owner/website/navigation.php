<?php $pageTitle='Navigation';$activeMenu='navigation';require_once __DIR__.'/../../../includes/dashboard_header.php';$msg=null;$err=null;
function validCustomUrl(string $u):bool{
 if(preg_match('#^/carecore/[a-z0-9/_-]*$#i',$u))return true;
 if(preg_match('#^https?://[^\s]+$#i',$u))return true;
 if(preg_match('#^(tel:\+?[0-9\s-]+|mailto:[^\s@]+@[^\s@]+\.[^\s@]+)$#i',$u))return true;
 return false;
}
function visibleCount(PDO $pdo,?int $exceptId=null):int{$s=$pdo->prepare("SELECT COUNT(*) FROM website_navigation WHERE is_visible=1 AND (? IS NULL OR id<>?)");$s->execute([$exceptId,$exceptId]);return (int)$s->fetchColumn();}
if($_SERVER['REQUEST_METHOD']==='POST'){
 $action=$_POST['action']??'';
 if($action==='add_page'){
   $pid=(int)$_POST['page_id'];$s=$pdo->prepare("SELECT title FROM website_pages WHERE id=?");$s->execute([$pid]);$title=$s->fetchColumn();
   $s=$pdo->prepare("SELECT id FROM website_navigation WHERE page_id=?");$s->execute([$pid]);
   if(!$title)$err='Page not found.';elseif($s->fetchColumn())$err='That page already has a navigation link.';
   else{$ord=(int)$pdo->query("SELECT COALESCE(MAX(sort_order),0)+1 FROM website_navigation")->fetchColumn();
   $pdo->prepare("INSERT INTO website_navigation(label,page_id,sort_order,is_visible)VALUES(?,?,?,0)")->execute([$title,$pid,$ord]);
   audit($pdo,'navigation_page_link_added','website_navigation',(int)$pdo->lastInsertId());$msg='Page link added, hidden. Publish the page, then tick Show.';}
 }
 if($action==='add_custom'){
   $label=trim($_POST['label']??'');$url=trim($_POST['custom_url']??'');$show=isset($_POST['is_visible'])?1:0;$newTab=isset($_POST['opens_new_tab'])?1:0;
   if($label===''||mb_strlen($label)>30)$err='Label required, maximum 30 characters. Keep it short.';
   elseif(!validCustomUrl($url))$err='Link not allowed. Use /carecore/... , https://..., tel:... or mailto:...';
   elseif($show&&visibleCount($pdo)>=7)$err='Maximum 7 visible links. Hide one first, this keeps the menu clean on mobile.';
   else{$ord=(int)$pdo->query("SELECT COALESCE(MAX(sort_order),0)+1 FROM website_navigation")->fetchColumn();
   $pdo->prepare("INSERT INTO website_navigation(label,custom_url,sort_order,is_visible,opens_new_tab)VALUES(?,?,?,?,?)")->execute([$label,$url,$ord,$show,$newTab]);
   audit($pdo,'navigation_custom_link_added','website_navigation',(int)$pdo->lastInsertId());$msg='Custom link added.';}
 }
 if($action==='save'){
   $id=(int)$_POST['id'];$label=trim($_POST['label']??'');$show=isset($_POST['is_visible'])?1:0;
   $s=$pdo->prepare("SELECT * FROM website_navigation WHERE id=?");$s->execute([$id]);$row=$s->fetch();
   if(!$row)$err='Link not found.';
   elseif($label===''||mb_strlen($label)>30)$err='Label required, maximum 30 characters.';
   elseif($show&&visibleCount($pdo,$id)>=7)$err='Maximum 7 visible links. Hide one first.';
   else{
     if($row['custom_url']!==null){$url=trim($_POST['custom_url']??'');
       if(!validCustomUrl($url)){$err='Link not allowed. Use /carecore/... , https://..., tel:... or mailto:...';}
       else{$pdo->prepare("UPDATE website_navigation SET label=?,custom_url=?,is_visible=?,sort_order=?,opens_new_tab=? WHERE id=?")->execute([$label,$url,$show,(int)$_POST['sort_order'],isset($_POST['opens_new_tab'])?1:0,$id]);$msg='Saved.';}
     }else{$pdo->prepare("UPDATE website_navigation SET label=?,is_visible=?,sort_order=? WHERE id=?")->execute([$label,$show,(int)$_POST['sort_order'],$id]);$msg='Saved.';}
     if($msg)audit($pdo,'navigation_updated','website_navigation',$id);
   }
 }
 if($action==='delete'){
   $id=(int)$_POST['id'];$pdo->prepare("DELETE FROM website_navigation WHERE id=?")->execute([$id]);
   audit($pdo,'navigation_link_removed','website_navigation',$id);$msg='Navigation link removed. The page itself was not deleted.';
 }
}
$rows=$pdo->query("SELECT n.*,p.slug,p.status,p.title AS page_title FROM website_navigation n LEFT JOIN website_pages p ON p.id=n.page_id ORDER BY n.sort_order")->fetchAll();
$missing=$pdo->query("SELECT p.* FROM website_pages p LEFT JOIN website_navigation n ON n.page_id=p.id WHERE n.id IS NULL ORDER BY p.id")->fetchAll();
$visible=visibleCount($pdo);
?>
<?php if($msg):?><div class="alert alert-success"><?=e($msg)?></div><?php endif;?>
<?php if($err):?><div class="alert alert-danger"><?=e($err)?></div><?php endif;?>

<?php if($missing):?>
<div class="card p-4 mb-4 border-warning"><h2 class="h5 fw-bold">Pages without a navigation link</h2>
<p class="text-muted">These pages exist but visitors cannot reach them from the menu. This includes your Calendar Events page if it is listed here.</p>
<?php foreach($missing as $p):?>
<form method="post" class="d-flex justify-content-between align-items-center border-bottom py-2">
<input type="hidden" name="action" value="add_page"><input type="hidden" name="page_id" value="<?=$p['id']?>">
<span><strong><?=e($p['title'])?></strong> <span class="text-muted small">/page/<?=e($p['slug'])?> (<?=e($p['status'])?>)</span></span>
<button class="btn btn-sm btn-primary">Add to navigation</button></form>
<?php endforeach;?></div>
<?php endif;?>

<div class="card p-4 mb-4"><h2 class="h5 fw-bold">Add custom link</h2>
<p class="text-muted small">No dropdowns. Examples: <code>/carecore/page/calendar-events</code>, <code>https://facebook.com/yourcentre</code>, <code>tel:+27210000000</code>, <code>mailto:info@example.co.za</code></p>
<form method="post" class="row g-2 align-items-end"><input type="hidden" name="action" value="add_custom">
<div class="col-md-3"><label class="form-label">Label</label><input name="label" class="form-control" maxlength="30" placeholder="e.g. Events" required></div>
<div class="col-md-5"><label class="form-label">Link</label><input name="custom_url" class="form-control" placeholder="/carecore/page/calendar-events" required></div>
<div class="col-md-2 form-check"><input class="form-check-input" type="checkbox" name="is_visible" checked><label class="form-check-label">Show</label><br>
<input class="form-check-input" type="checkbox" name="opens_new_tab"><label class="form-check-label">New tab</label></div>
<div class="col-md-2"><button class="btn btn-primary w-100">Add link</button></div></form></div>

<div class="card p-4"><h2 class="h5 fw-bold">Menu links</h2>
<p class="text-muted">Owner decides what shows. Order number controls position. <strong><?=$visible?> of 7</strong> visible links used.</p>
<?php foreach($rows as $r):?>
<form method="post" class="row g-2 align-items-end border-bottom py-3"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=$r['id']?>">
<div class="col-md-3"><label class="form-label">Label</label><input name="label" class="form-control" maxlength="30" value="<?=e($r['label'])?>">
<div class="form-text"><?=$r['custom_url']?'Custom link':'Page: /page/'.e($r['slug']).' ('.e($r['status']).')'?></div></div>
<div class="col-md-4"><label class="form-label">Link</label>
<?php if($r['custom_url']!==null):?><input name="custom_url" class="form-control" value="<?=e($r['custom_url'])?>">
<?php else:?><input class="form-control" value="/carecore/page/<?=e($r['slug'])?>" disabled><?php endif;?></div>
<div class="col-md-2"><label class="form-label">Order</label><input type="number" name="sort_order" class="form-control" value="<?=$r['sort_order']?>"></div>
<div class="col-md-1 form-check"><input class="form-check-input" type="checkbox" name="is_visible" <?=$r['is_visible']?'checked':''?>><label class="form-check-label">Show</label>
<?php if($r['custom_url']!==null):?><br><input class="form-check-input" type="checkbox" name="opens_new_tab" <?=$r['opens_new_tab']?'checked':''?>><label class="form-check-label">New tab</label><?php endif;?></div>
<div class="col-md-2 d-flex gap-1"><button class="btn btn-primary flex-fill">Save</button>
<button name="action" value="delete" class="btn btn-outline-danger" onclick="return confirm('Remove this menu link? The page will not be deleted.')">Remove</button></div>
</form><?php endforeach;?>
<p class="text-muted small mt-3 mb-0">A page link only appears on the live website when the page is published and Show is ticked.</p></div>
<?php require_once __DIR__.'/../../../includes/dashboard_footer.php';