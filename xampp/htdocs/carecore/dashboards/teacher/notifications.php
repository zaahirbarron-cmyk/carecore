<?php $pageTitle='Notifications';$activeMenu='notifications';require_once __DIR__.'/../../includes/teacher_header.php';require_once __DIR__.'/../../includes/parent_schema.php';ensureParentSchema($pdo);
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='read'){
 $pdo->prepare("INSERT INTO notification_reads(notification_id,user_id,read_at)VALUES(?,?,NOW())ON DUPLICATE KEY UPDATE read_at=NOW()")->execute([(int)$_POST['id'],$_SESSION['user_id']]);
 audit($pdo,'notification_read','notification',(int)$_POST['id']);}
$s=$pdo->prepare("SELECT n.*,r.read_at FROM notifications n LEFT JOIN notification_reads r ON r.notification_id=n.id AND r.user_id=? WHERE (EXISTS(SELECT 1 FROM notification_recipients nr WHERE nr.notification_id=n.id AND nr.user_id=?) OR NOT EXISTS(SELECT 1 FROM notification_recipients nr2 WHERE nr2.notification_id=n.id)) ORDER BY n.id DESC LIMIT 100");
$s->execute([$_SESSION['user_id'],$_SESSION['user_id']]);$rows=$s->fetchAll();?>
<div class="card p-4">
<?php if(!$rows):?><p class="text-muted mb-0">No notifications yet. Task assignments, class changes, parent messages, meetings and Principal announcements will appear here.</p><?php endif;?>
<?php foreach($rows as $n):?><div class="border-bottom py-3 d-flex justify-content-between gap-3">
<div><strong><?=e($n['title'])?></strong><?php if(!$n['read_at']):?> <span class="badge bg-primary">New</span><?php endif;?>
<div><?=e($n['message'])?></div><div class="text-muted small"><?=e($n['created_at'])?></div>
<?php if($n['link']):?><a href="<?=e($n['link'])?>">Open</a><?php endif;?></div>
<?php if(!$n['read_at']):?><form method="post"><input type="hidden" name="action" value="read"><input type="hidden" name="id" value="<?=$n['id']?>"><button class="btn btn-sm btn-outline-primary">Mark read</button></form><?php endif;?>
</div><?php endforeach;?></div>
<?php require_once __DIR__.'/../../includes/teacher_footer.php';
