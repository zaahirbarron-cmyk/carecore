<?php $pageTitle='Stationery';$activeMenu='stationery';
require_once __DIR__.'/../../includes/parent_header.php';
require_once __DIR__.'/../../includes/stationery_schema.php';ensureStationerySchema($pdo);
$uid=(int)$_SESSION['user_id'];
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='tick'){
 $child=childAccess($pdo,$uid,(int)$_POST['learner_id']);
 if($child){
  if(!empty($_POST['ticked']))
   $pdo->prepare("INSERT IGNORE INTO stationery_ticks(item_id,user_id,learner_id)VALUES(?,?,?)")
    ->execute([(int)$_POST['item_id'],$uid,$child['id']]);
  else
   $pdo->prepare("DELETE FROM stationery_ticks WHERE item_id=? AND user_id=? AND learner_id=?")
    ->execute([(int)$_POST['item_id'],$uid,$child['id']]);
 }
 header('Location: /carecore/parent/stationery');exit;
}
$children=linkedChildren($pdo,$uid);
?>
<?php if(!$children):?><div class="card p-4"><h2 class="h5 fw-bold">No children linked yet</h2>
<p class="text-muted mb-0">Stationery lists appear here once your child is allocated to a class.</p></div><?php endif;?>
<?php foreach($children as $c):
 $s=$pdo->prepare("SELECT cl.* FROM class_allocations a JOIN classes cl ON cl.id=a.class_id WHERE a.learner_id=? AND a.end_date IS NULL ORDER BY a.start_date DESC LIMIT 1");
 $s->execute([$c['id']]);$class=$s->fetch();
 $list=$class?stationeryList($pdo,(int)$class['id'],(int)$class['academic_year']):null;
 $show=$list&&$list['status']==='published'&&$list['is_active'];
 $items=$show?stationeryItems($pdo,(int)$list['id'],true):[];
 $s=$pdo->prepare("SELECT item_id FROM stationery_ticks WHERE user_id=? AND learner_id=?");
 $s->execute([$uid,$c['id']]);$ticked=array_map('intval',array_column($s->fetchAll(),'item_id'));
 $done=count(array_filter($items,fn($i)=>in_array((int)$i['id'],$ticked,true)));
?>
<div class="card p-4 mb-4">
<h2 class="h5 fw-bold mb-1"><?=e(displayName($c['name'],$c['surname']))?></h2>
<?php if(!$class):?><p class="text-muted mb-0">Not allocated to a class yet.</p>
<?php elseif(!$show):?><p class="text-muted mb-0"><?=e($class['name'])?> stationery list for <?=$class['academic_year']?> has not been published yet. You will get a notification when it is ready.</p>
<?php else:?>
<p class="text-muted"><?=e($list['title'])?> &middot; <strong><?=$done?> of <?=count($items)?> ticked off</strong></p>
<?php $cat=null;foreach($items as $it):
 if($it['category']&&$it['category']!==$cat){$cat=$it['category'];?><h3 class="h6 fw-bold mt-3"><?=e($cat)?></h3><?php }?>
<form method="post" class="border-bottom py-2"><input type="hidden" name="action" value="tick">
<input type="hidden" name="learner_id" value="<?=$c['id']?>"><input type="hidden" name="item_id" value="<?=$it['id']?>">
<div class="form-check">
<input type="checkbox" name="ticked" value="1" class="form-check-input" id="t<?=$c['id']?>_<?=$it['id']?>"
 <?=in_array((int)$it['id'],$ticked,true)?'checked':''?> onchange="this.form.submit()">
<label class="form-check-label" for="t<?=$c['id']?>_<?=$it['id']?>">
<strong><?=$it['quantity']?e($it['quantity']).' × ':''?><?=e($it['name'])?></strong>
<span class="text-muted small"><?=e($it['unit']?:'')?><?=$it['note']?' &middot; '.e($it['note']):''?></span>
<span class="badge <?=$it['is_required']?'bg-danger':'bg-secondary'?>"><?=$it['is_required']?'Required':'Optional'?></span>
</label></div></form>
<?php endforeach;?>
<p class="text-muted small mt-3 mb-0">Your ticks are private to you. The centre only sees how many families have completed the list.</p>
<?php endif;?></div>
<?php endforeach;?>
<?php require_once __DIR__.'/../../includes/parent_footer.php';
