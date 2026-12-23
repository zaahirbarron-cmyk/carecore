<?php $pageTitle='Audit Logs';$activeMenu='audit';require_once __DIR__.'/../../includes/dashboard_header.php';
$rows=$pdo->query("SELECT a.*,u.name,u.surname FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 200")->fetchAll();?>
<div class="card p-4"><div class="table-responsive"><table class="table"><thead><tr><th>When</th><th>Who</th><th>Action</th><th>Entity</th><th>IP</th></tr></thead><tbody>
<?php foreach($rows as $r):?><tr><td><?=e($r['created_at'])?></td><td><?=e($r['name']?displayName($r['name'],$r['surname']):'System')?></td><td><?=e($r['action'])?></td><td><?=e(trim(($r['entity_type']??'').' '.($r['entity_id']??'')))?></td><td><?=e($r['ip_address'])?></td></tr><?php endforeach;?>
</tbody></table></div></div><?php require_once __DIR__.'/../../includes/dashboard_footer.php';
