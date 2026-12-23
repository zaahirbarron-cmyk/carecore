<?php $pageTitle='Preview Public Website';$activeMenu='preview';require_once __DIR__.'/../../includes/dashboard_header.php';?>
<div class="card p-4"><div class="d-flex flex-wrap gap-2 mb-3">
<button class="btn btn-primary" onclick="setW('100%')">Desktop</button><button class="btn btn-outline-primary" onclick="setW('768px')">Tablet</button><button class="btn btn-outline-primary" onclick="setW('390px')">Mobile</button>
<a class="btn btn-outline-secondary" href="/carecore/home" target="_blank">Open live site</a>
<select class="form-select w-auto" onchange="document.getElementById('pv').src=this.value">
<?php foreach($pdo->query("SELECT title,slug FROM website_pages ORDER BY id") as $p):?><option value="/carecore/preview/page/<?=e($p['slug'])?>"><?=e($p['title'])?> (draft preview)</option><?php endforeach;?></select></div>
<div class="text-center bg-light p-3 rounded"><iframe id="pv" src="/carecore/preview/page/home" style="width:100%;height:75vh;border:1px solid #ddd;border-radius:12px;background:#fff;transition:width .3s"></iframe></div></div>
<script>function setW(w){document.getElementById('pv').style.width=w;}</script>
<?php require_once __DIR__.'/../../includes/dashboard_footer.php';
