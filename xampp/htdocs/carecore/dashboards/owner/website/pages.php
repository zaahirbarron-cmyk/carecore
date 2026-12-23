<?php $pageTitle='Website Pages';$activeMenu='pages';require_once __DIR__.'/../../../includes/dashboard_header.php';require_once __DIR__.'/../../../includes/website_schema.php';ensureWebsiteSchema($pdo);
$catalogue=require dirname(__DIR__,5).'/carecore/core/section_catalogue.php';$msg=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(($_POST['action']??'')==='create_page'){$title=trim($_POST['title']??'');$slug=preg_replace('/[^a-z0-9]+/','-',storeLower($title));$slug=trim($slug,'-');
  if($title&&$slug){try{$pdo->prepare("INSERT INTO website_pages(title,slug,page_type,status,created_by)VALUES(?,?,'custom','draft',?)")->execute([$title,$slug,$_SESSION['user_id']]);$pid=(int)$pdo->lastInsertId();
  $pdo->prepare("INSERT INTO website_sections(page_id,section_type,design_variant,heading,sort_order)VALUES(?,'hero',1,?,1)")->execute([$pid,$title]);$ord=(int)$pdo->query("SELECT COALESCE(MAX(sort_order),0)+1 FROM website_navigation")->fetchColumn();$pdo->prepare("INSERT INTO website_navigation(label,page_id,sort_order,is_visible)VALUES(?,?,?,0)")->execute([$title,$pid,$ord]);audit($pdo,'page_created','website_page',$pid);$msg='Custom page created as draft. A hidden navigation link was added, switch it on under Navigation after publishing.';}catch(Throwable $e){$msg='Could not create: slug may exist.';}}}
 if(($_POST['action']??'')==='toggle_status'){$s=$pdo->prepare("SELECT status FROM website_pages WHERE id=?");$s->execute([$_POST['page_id']]);$st=$s->fetchColumn()==='published'?'draft':'published';
  $pdo->prepare("UPDATE website_pages SET status=?,published_at=IF(?='published',NOW(),published_at),updated_by=? WHERE id=?")->execute([$st,$st,$_SESSION['user_id'],$_POST['page_id']]);audit($pdo,'page_'.$st,'website_page',(int)$_POST['page_id']);$msg='Page '.$st.'.';}
 if(($_POST['action']??'')==='save_section'){
  $s=$pdo->prepare("SELECT section_type,settings FROM website_sections WHERE id=?");$s->execute([$_POST['section_id']]);$secRow=$s->fetch();
  $maxDesign=($secRow&&$secRow['section_type']==='hero')?6:3;
  $settings=json_decode($secRow['settings']??'',true)?:[];
  if(isset($_POST['overlay_darkness']))$settings['overlay_darkness']=max(0,min(90,(int)$_POST['overlay_darkness']));
  foreach(['eyebrow','metric','metric_label','value1_title','value1_text','value2_title','value2_text','pull_quote','pillar1','pillar2','pillar3','activity_tags'] as $k)
   if(isset($_POST[$k]))$settings[$k]=trim($_POST[$k])?:null;
  $pdo->prepare("UPDATE website_sections SET design_variant=?,heading=?,subheading=?,body=?,button_text=?,button_url=?,is_visible=?,settings=? WHERE id=?")
   ->execute([max(1,min($maxDesign,(int)$_POST['design_variant'])),$_POST['heading']?:null,$_POST['subheading']?:null,$_POST['body']?:null,$_POST['button_text']?:null,$_POST['button_url']?:null,isset($_POST['is_visible'])?1:0,json_encode($settings),$_POST['section_id']]);
  audit($pdo,'section_updated','website_section',(int)$_POST['section_id']);$msg='Section saved.';}
 if(in_array($_POST['action']??'',['add_slide','save_slide','toggle_slide','delete_slide','move_slide'],true)){
  $secId=(int)$_POST['section_id'];
  $s=$pdo->prepare("SELECT section_type FROM website_sections WHERE id=?");$s->execute([$secId]);
  $secType=$s->fetchColumn();
  $uploadFolder=$secType==='gallery'?'website-gallery':'website-hero';
  if(!in_array($secType,['hero','gallery'],true))$msg='Images belong to the hero or gallery section only.';
  elseif($_POST['action']==='add_slide'){
   if(empty($_FILES['slide_image']['tmp_name']))$msg='Choose an image first.';
   else{$f=$_FILES['slide_image'];
    $info=@getimagesize($f['tmp_name']);$types=[IMAGETYPE_JPEG=>'jpg',IMAGETYPE_PNG=>'png',IMAGETYPE_WEBP=>'webp'];
    if($f['size']>5*1024*1024)$msg='Image must be 5MB or smaller.';
    elseif(!$info||!isset($types[$info[2]]))$msg='Image must be JPG, PNG or WebP.';
    else{$dir=dirname(__DIR__,5).'/carecore/storage/uploads/'.$uploadFolder;if(!is_dir($dir))mkdir($dir,0775,true);
     $stored='hero_'.bin2hex(random_bytes(8)).'.'.$types[$info[2]];
     if(move_uploaded_file($f['tmp_name'],$dir.'/'.$stored)){
      $o=(int)$pdo->query("SELECT COALESCE(MAX(sort_order),0)+1 FROM website_section_items WHERE section_id=$secId")->fetchColumn();
      $pdo->prepare("INSERT INTO website_section_items(section_id,title,subtitle,image_path,alt_text,sort_order)VALUES(?,?,?,?,?,?)")
       ->execute([$secId,trim($_POST['title']??'')?:null,trim($_POST['subtitle']??'')?:null,$stored,trim($_POST['alt_text']??'')?:null,$o]);
      audit($pdo,$secType.'_image_added','website_section',$secId);$msg='Slide image added.';
     }else $msg='Upload failed. Check backend storage permissions.';}}
  }
  elseif($_POST['action']==='save_slide'){
   $pdo->prepare("UPDATE website_section_items SET title=?,subtitle=?,alt_text=? WHERE id=? AND section_id=?")
    ->execute([trim($_POST['title']??'')?:null,trim($_POST['subtitle']??'')?:null,trim($_POST['alt_text']??'')?:null,(int)$_POST['item_id'],$secId]);
   $msg='Slide saved.';
  }
  elseif($_POST['action']==='toggle_slide'){
   $pdo->prepare("UPDATE website_section_items SET is_visible=1-is_visible WHERE id=? AND section_id=?")->execute([(int)$_POST['item_id'],$secId]);
   $msg='Slide visibility updated.';
  }
  elseif($_POST['action']==='delete_slide'){
   $s=$pdo->prepare("SELECT image_path FROM website_section_items WHERE id=? AND section_id=?");$s->execute([(int)$_POST['item_id'],$secId]);
   $path=$s->fetchColumn();
   $pdo->prepare("DELETE FROM website_section_items WHERE id=? AND section_id=?")->execute([(int)$_POST['item_id'],$secId]);
   if($path){$file=dirname(__DIR__,5).'/carecore/storage/uploads/'.$uploadFolder.'/'.basename($path);if(is_file($file))unlink($file);}
   audit($pdo,$secType.'_image_deleted','website_section',$secId);$msg='Slide deleted.';
  }
  elseif($_POST['action']==='move_slide'){
   $items=heroSlides($pdo,$secId,false);$dir=($_POST['dir']??'')==='up'?-1:1;
   foreach($items as $i=>$it)if((int)$it['id']===(int)$_POST['item_id']&&isset($items[$i+$dir])){
    $other=$items[$i+$dir];
    $pdo->prepare("UPDATE website_section_items SET sort_order=? WHERE id=?")->execute([$other['sort_order'],$it['id']]);
    $pdo->prepare("UPDATE website_section_items SET sort_order=? WHERE id=?")->execute([$it['sort_order'],$other['id']]);
   }
   $msg='Slide order updated.';
  }
 }
 if(($_POST['action']??'')==='add_section'){$pid=(int)$_POST['page_id'];$s=$pdo->prepare("SELECT page_type FROM website_pages WHERE id=?");$s->execute([$pid]);$type=$s->fetchColumn();$sec=$_POST['section_type']??'';
  $allowed=$catalogue[$type]??[];$s=$pdo->prepare("SELECT COUNT(*) FROM website_sections WHERE page_id=? AND section_type=?");$s->execute([$pid,$sec]);
  if(isset($allowed[$sec])&&(int)$s->fetchColumn()<$allowed[$sec]){$o=(int)$pdo->query("SELECT COALESCE(MAX(sort_order),0)+1 FROM website_sections WHERE page_id=$pid")->fetchColumn();
  $pdo->prepare("INSERT INTO website_sections(page_id,section_type,design_variant,heading,sort_order)VALUES(?,?,1,?,?)")->execute([$pid,$sec,ucfirst(str_replace('_',' ',$sec)),$o]);$msg='Section added.';}else $msg='That section is not allowed, or maximum reached for this page.';}
 if(($_POST['action']??'')==='move'){$id=(int)$_POST['section_id'];$dir=$_POST['dir']==='up'?-1:1;$s=$pdo->prepare("SELECT * FROM website_sections WHERE id=?");$s->execute([$id]);$cur=$s->fetch();
  $s=$pdo->prepare("SELECT * FROM website_sections WHERE page_id=? AND sort_order ".($dir<0?'<':' >')."? ORDER BY sort_order ".($dir<0?'DESC':'ASC')." LIMIT 1");$s->execute([$cur['page_id'],$cur['sort_order']]);$other=$s->fetch();
  if($other&&$cur['section_type']!=='hero'&&$other['section_type']!=='hero'){$pdo->prepare("UPDATE website_sections SET sort_order=? WHERE id=?")->execute([$other['sort_order'],$id]);$pdo->prepare("UPDATE website_sections SET sort_order=? WHERE id=?")->execute([$cur['sort_order'],$other['id']]);}$msg='Order updated.';}
}
$pages=$pdo->query("SELECT * FROM website_pages ORDER BY id")->fetchAll();$editId=(int)($_GET['edit']??0);
?>
<?php if($msg):?><div class="alert alert-info"><?=e($msg)?></div><?php endif;?>
<div class="card p-4 mb-4"><h2 class="h5 fw-bold">Pages</h2><div class="table-responsive"><table class="table"><thead><tr><th>Title</th><th>Type</th><th>Status</th><th>Actions</th></tr></thead><tbody>
<?php foreach($pages as $p):?><tr><td><?=e($p['title'])?><div class="small text-muted">/page/<?=e($p['slug'])?></div></td><td><?=e(ucfirst($p['page_type']))?></td><td><span class="badge bg-<?=$p['status']==='published'?'success':'secondary'?>"><?=$p['status']?></span></td>
<td class="d-flex gap-2 flex-wrap"><a class="btn btn-sm btn-primary" href="?edit=<?=$p['id']?>">Edit sections</a><a class="btn btn-sm btn-outline-primary" href="/carecore/preview/page/<?=e($p['slug'])?>" target="_blank">Preview</a>
<form method="post"><input type="hidden" name="action" value="toggle_status"><input type="hidden" name="page_id" value="<?=$p['id']?>"><button class="btn btn-sm btn-outline-secondary"><?=$p['status']==='published'?'Unpublish':'Publish'?></button></form></td></tr><?php endforeach;?>
</tbody></table></div>
<form method="post" class="row g-2 mt-2"><input type="hidden" name="action" value="create_page"><div class="col-md-8"><input name="title" class="form-control" placeholder="New custom page title, e.g. Holiday Club" required></div><div class="col-md-4"><button class="btn btn-outline-primary w-100">Create custom page</button></div></form></div>
<?php if($editId):$s=$pdo->prepare("SELECT * FROM website_pages WHERE id=?");$s->execute([$editId]);$page=$s->fetch();$s=$pdo->prepare("SELECT * FROM website_sections WHERE page_id=? ORDER BY sort_order");$s->execute([$editId]);$sections=$s->fetchAll();?>
<div class="card p-4"><h2 class="h5 fw-bold">Sections: <?=e($page['title'])?></h2><p class="text-muted">3 designs per section, hero gets 6 because it is the shopfront. Restricted by page type. Up/down to reorder. Hero stays first.</p>
<?php foreach($sections as $sec):?><form method="post" class="border rounded-4 p-3 mb-3"><input type="hidden" name="action" value="save_section"><input type="hidden" name="section_id" value="<?=$sec['id']?>">
<div class="d-flex justify-content-between"><strong><?=e(ucfirst(str_replace('_',' ',$sec['section_type'])))?></strong><span>
<button formaction="?edit=<?=$editId?>" name="action" value="move" class="btn btn-sm btn-outline-secondary" onclick="this.form.dir.value='up'">↑</button>
<button formaction="?edit=<?=$editId?>" name="action" value="move" class="btn btn-sm btn-outline-secondary" onclick="this.form.dir.value='down'">↓</button><input type="hidden" name="dir" value="up"></span></div>
<div class="row g-2 mt-1"><div class="col-md-3"><label class="form-label">Design</label><select name="design_variant" class="form-select">
<?php if($sec['section_type']==='hero'):foreach(heroDesignNames() as $i=>$dn):?><option value="<?=$i?>" <?=(int)$sec['design_variant']===$i?'selected':''?>><?=$i?>. <?=e($dn)?></option><?php endforeach;
elseif($sec['section_type']==='gallery'):foreach([1=>'Center-focus peek slider',2=>'Thumbnail to stage',3=>'View-Master reel'] as $i=>$dn):?><option value="<?=$i?>" <?=(int)$sec['design_variant']===$i?'selected':''?>><?=$i?>. <?=e($dn)?></option><?php endforeach;
elseif($sec['section_type']==='programmes'):foreach([1=>'Stacked folder tabs',2=>'Age timeline',3=>'Zig-zag storybook'] as $i=>$dn):?><option value="<?=$i?>" <?=(int)$sec['design_variant']===$i?'selected':''?>><?=$i?>. <?=e($dn)?></option><?php endforeach;
elseif($sec['section_type']==='about'):foreach([1=>'Editorial split-column',2=>'Bento-box grid',3=>'Staggered staircase'] as $i=>$dn):?><option value="<?=$i?>" <?=(int)$sec['design_variant']===$i?'selected':''?>><?=$i?>. <?=e($dn)?></option><?php endforeach;
else:for($i=1;$i<=3;$i++):?><option value="<?=$i?>" <?=(int)$sec['design_variant']===$i?'selected':''?>>Design <?=$i?></option><?php endfor;endif;?></select></div>
<div class="col-md-9"><label class="form-label">Heading</label><input name="heading" class="form-control" value="<?=e($sec['heading'])?>"></div>
<div class="col-12"><label class="form-label">Subheading</label><input name="subheading" class="form-control" value="<?=e($sec['subheading'])?>"></div>
<div class="col-12"><label class="form-label">Body</label><textarea name="body" class="form-control" rows="3"><?=e($sec['body'])?></textarea></div>
<div class="col-md-6"><label class="form-label">Button text</label><input name="button_text" class="form-control" value="<?=e($sec['button_text'])?>"></div>
<div class="col-md-6"><label class="form-label">Button link</label><input name="button_url" class="form-control" value="<?=e($sec['button_url'])?>"></div></div>
<?php if($sec['section_type']==='programmes'):$set=json_decode($sec['settings']??'',true)?:[];?>
<div class="border rounded-4 p-3 mt-2 bg-light"><strong>Programmes details</strong>
<div class="text-muted small mb-2">Programs themselves come from your real classes marked "show on website", with their age groups, descriptions, covers and teachers. Nothing to retype here. Pillars show in design 1, activity tags in design 3.</div>
<div class="row g-2">
<div class="col-md-4"><label class="form-label">Milestone pillar 1</label><input name="pillar1" class="form-control" placeholder="Social &amp; Emotional" value="<?=e($set['pillar1']??'')?>"></div>
<div class="col-md-4"><label class="form-label">Milestone pillar 2</label><input name="pillar2" class="form-control" placeholder="Motor Skills" value="<?=e($set['pillar2']??'')?>"></div>
<div class="col-md-4"><label class="form-label">Milestone pillar 3</label><input name="pillar3" class="form-control" placeholder="Creative Play" value="<?=e($set['pillar3']??'')?>"></div>
<div class="col-12"><label class="form-label">Activity tags, comma separated</label><input name="activity_tags" class="form-control" placeholder="Sensory Play, Early Literacy, Outdoor Motor Skills" value="<?=e($set['activity_tags']??'')?>"></div>
</div></div><?php endif;?>
<?php if($sec['section_type']==='about'):$set=json_decode($sec['settings']??'',true)?:[];?>
<div class="border rounded-4 p-3 mt-2 bg-light"><strong>About snapshot details</strong>
<div class="text-muted small mb-2">Eyebrow and pull-quote shine in designs 1 and 3. Metric and values power design 2. Fill what you like, empty pieces simply do not show.</div>
<div class="row g-2">
<div class="col-md-4"><label class="form-label">Eyebrow label</label><input name="eyebrow" class="form-control" placeholder="OUR STORY" value="<?=e($set['eyebrow']??'')?>"></div>
<div class="col-md-4"><label class="form-label">Big metric</label><input name="metric" class="form-control" placeholder="EST. 2024" value="<?=e($set['metric']??'')?>"></div>
<div class="col-md-4"><label class="form-label">Metric caption</label><input name="metric_label" class="form-control" placeholder="Loved by local families" value="<?=e($set['metric_label']??'')?>"></div>
<div class="col-md-3"><label class="form-label">Value 1 heading</label><input name="value1_title" class="form-control" placeholder="Safe first" value="<?=e($set['value1_title']??'')?>"></div>
<div class="col-md-3"><label class="form-label">Value 1 text</label><input name="value1_text" class="form-control" value="<?=e($set['value1_text']??'')?>"></div>
<div class="col-md-3"><label class="form-label">Value 2 heading</label><input name="value2_title" class="form-control" placeholder="Play to learn" value="<?=e($set['value2_title']??'')?>"></div>
<div class="col-md-3"><label class="form-label">Value 2 text</label><input name="value2_text" class="form-control" value="<?=e($set['value2_text']??'')?>"></div>
<div class="col-12"><label class="form-label">Pull-quote / signature line</label><input name="pull_quote" class="form-control" placeholder="&quot;Every child known by name.&quot;" value="<?=e($set['pull_quote']??'')?>"></div>
</div></div><?php endif;?>
<?php if($sec['section_type']==='hero'):$set=json_decode($sec['settings']??'',true)?:[];?>
<div class="mt-2"><label class="form-label">Overlay darkness for image designs: <span id="ov<?=$sec['id']?>"><?=$set['overlay_darkness']??55?></span>%</label>
<input type="range" name="overlay_darkness" class="form-range" min="0" max="90" value="<?=$set['overlay_darkness']??55?>" oninput="document.getElementById('ov<?=$sec['id']?>').textContent=this.value"></div>
<?php endif;?>
<div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="is_visible" <?=$sec['is_visible']?'checked':''?>><label class="form-check-label">Visible</label></div>
<button class="btn btn-primary btn-sm mt-2">Save section</button></form>
<?php if(in_array($sec['section_type'],['hero','gallery'],true)):$slides=heroSlides($pdo,(int)$sec['id'],false);$imgEndpoint=$sec['section_type']==='gallery'?'gallery-image':'hero-image';?>
<div class="border rounded-4 p-3 mb-3 bg-light">
<?php if($sec['section_type']==='gallery'):?><strong>Gallery images</strong> <span class="text-muted small">Upload the photos for this gallery here. Captions show under the photo. Reorder with the arrows, deactivate to hide without deleting.</span>
<?php else:?><strong>Hero images</strong> <span class="text-muted small">Used by designs 4, 5 and 6. Design 4 and 6 use the first active image. Design 5 slides through all active images. No images? The hero falls back to text.</span><?php endif;?>
<div class="alert alert-warning py-2 small mt-2">Only use photos of children whose parents gave photo consent.</div>
<?php foreach($slides as $sl):?>
<div class="d-flex flex-wrap gap-2 align-items-center border-bottom py-2 <?=$sl['is_visible']?'':'opacity-50'?>">
<img src="/carecore/<?=$imgEndpoint?>?id=<?=$sl['id']?>" alt="" style="width:120px;aspect-ratio:16/9;object-fit:cover;border-radius:8px">
<form method="post" class="d-flex flex-wrap gap-2 flex-grow-1"><input type="hidden" name="action" value="save_slide">
<input type="hidden" name="section_id" value="<?=$sec['id']?>"><input type="hidden" name="item_id" value="<?=$sl['id']?>">
<input name="title" class="form-control" style="max-width:200px" placeholder="Caption heading (optional)" value="<?=e($sl['title'])?>">
<input name="subtitle" class="form-control" style="max-width:200px" placeholder="Caption subheading" value="<?=e($sl['subtitle'])?>">
<input name="alt_text" class="form-control" style="max-width:160px" placeholder="Alt text" value="<?=e($sl['alt_text'])?>">
<button class="btn btn-sm btn-outline-primary">Save</button></form>
<form method="post" class="d-flex gap-1"><input type="hidden" name="section_id" value="<?=$sec['id']?>"><input type="hidden" name="item_id" value="<?=$sl['id']?>">
<button name="action" value="move_slide" class="btn btn-sm btn-outline-secondary" onclick="this.form.dir.value='up'">&uarr;</button>
<button name="action" value="move_slide" class="btn btn-sm btn-outline-secondary" onclick="this.form.dir.value='down'">&darr;</button>
<input type="hidden" name="dir" value="up">
<button name="action" value="toggle_slide" class="btn btn-sm btn-outline-secondary"><?=$sl['is_visible']?'Deactivate':'Activate'?></button>
<button name="action" value="delete_slide" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this slide image?')">Delete</button></form>
</div><?php endforeach;?>
<form method="post" enctype="multipart/form-data" class="row g-2 mt-2"><input type="hidden" name="action" value="add_slide">
<input type="hidden" name="section_id" value="<?=$sec['id']?>">
<div class="col-md-4"><input type="file" name="slide_image" class="form-control" accept="image/jpeg,image/png,image/webp" required>
<div class="form-text">JPG, PNG or WebP, under 5MB. Wide photos work best.</div></div>
<div class="col-md-3"><input name="title" class="form-control" placeholder="Caption heading (optional)"></div>
<div class="col-md-3"><input name="subtitle" class="form-control" placeholder="Caption subheading"></div>
<div class="col-md-2"><button class="btn btn-primary w-100">Add image</button></div></form>
</div><?php endif;?>
<?php endforeach;?>
<form method="post" class="row g-2"><input type="hidden" name="action" value="add_section"><input type="hidden" name="page_id" value="<?=$editId?>">
<div class="col-md-8"><select name="section_type" class="form-select"><?php foreach(($catalogue[$page['page_type']]??[]) as $k=>$max):?><option value="<?=$k?>"><?=ucfirst(str_replace('_',' ',$k))?> (max <?=$max?>)</option><?php endforeach;?></select></div>
<div class="col-md-4"><button class="btn btn-outline-primary w-100">Add section</button></div></form></div><?php endif;?>
<script>
// Save sections in place: no reload, no scroll-back safari.
document.querySelectorAll('form').forEach(function(form){
 var action=form.querySelector('input[name="action"]');
 if(!action||!['save_section','save_slide'].includes(action.value))return;
 form.addEventListener('submit',function(ev){
  ev.preventDefault();
  var btn=form.querySelector('button[type="submit"],button:not([type])')||form.querySelector('button');
  var original=btn?btn.textContent:'';
  if(btn){btn.disabled=true;btn.textContent='Saving...';}
  fetch(window.location.href,{method:'POST',body:new FormData(form),headers:{'X-Requested-With':'XMLHttpRequest'}})
   .then(function(r){if(!r.ok)throw new Error(r.status);
    if(btn){btn.textContent='Saved \u2713';setTimeout(function(){btn.textContent=original;btn.disabled=false;},1600);}})
   .catch(function(){if(btn){btn.textContent='Save failed, try again';btn.disabled=false;}});
 });
});
// For actions that do reload (add, delete, move), remember where we were.
document.querySelectorAll('form').forEach(function(form){
 form.addEventListener('submit',function(){sessionStorage.setItem('builderScroll',window.scrollY);});
});
var savedScroll=sessionStorage.getItem('builderScroll');
if(savedScroll!==null){window.scrollTo(0,parseInt(savedScroll));sessionStorage.removeItem('builderScroll');}
</script>
<?php require_once __DIR__.'/../../../includes/dashboard_footer.php';
