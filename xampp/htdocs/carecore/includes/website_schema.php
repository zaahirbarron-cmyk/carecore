<?php
function ensureWebsiteSchema(PDO $pdo):void{
 $pdo->exec("CREATE TABLE IF NOT EXISTS website_section_items(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,section_id INT UNSIGNED,title VARCHAR(190),subtitle VARCHAR(190),body TEXT,icon VARCHAR(100),button_text VARCHAR(100),button_url VARCHAR(500),media_id BIGINT UNSIGNED,sort_order INT DEFAULT 0,is_visible TINYINT(1) DEFAULT 1,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB");
 foreach([['image_path','VARCHAR(255)'],['alt_text','VARCHAR(255)']] as $c){
  $s=$pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='website_section_items' AND COLUMN_NAME=?");
  $s->execute([$c[0]]);
  if(!(int)$s->fetchColumn())$pdo->exec("ALTER TABLE website_section_items ADD COLUMN {$c[0]} {$c[1]}");
 }
}
function heroSlides(PDO $pdo,int $sectionId,bool $activeOnly=true):array{
 ensureWebsiteSchema($pdo);
 $s=$pdo->prepare("SELECT * FROM website_section_items WHERE section_id=? AND image_path IS NOT NULL".($activeOnly?" AND is_visible=1":"")." ORDER BY sort_order,id");
 $s->execute([$sectionId]);return $s->fetchAll();
}
function heroDesignNames():array{
 return [1=>'Text split',2=>'Text centred (colour)',3=>'Text banner',4=>'Background image',5=>'Slideshow (Swiper)',6=>'Split image'];
}
