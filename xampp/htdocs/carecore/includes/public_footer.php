<footer class="py-5 mt-0"><div class="container <?=(($footStyle??2)===1)?'text-center':''?>">
<?php if(($footStyle??2)===3):?><div class="display-6 fw-bold mb-3"><?=e($centre)?></div><?php else:?><div class="fw-bold mb-2"><?=e($centre)?></div><?php endif;?>
<div class="small"><?=e(getWebsiteSetting($pdo,'footer_text',''))?></div>
<div class="small mt-2"><?php foreach(($contacts??[]) as $c):?><span class="me-3"><?=e($c['label'])?>: <?=e($c['value'])?></span><?php endforeach;?></div>
<div class="small mt-3">&copy; <?=date('Y')?> <?=e($centre)?></div></div></footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if(($navStyle??2)===3):?><script>let last=0;addEventListener('scroll',()=>{let y=scrollY;document.getElementById('mainNav').classList.toggle('nav-hidden',y>last&&y>120);last=y;});</script><?php endif;?>
</body></html>
