<?php
require_once __DIR__.'/attendance_schema.php';
function ensureStationerySchema(PDO $pdo):void{
 ensureAttendanceSchema($pdo);
 $pdo->exec("CREATE TABLE IF NOT EXISTS stationery_lists(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,class_id INT UNSIGNED NOT NULL,academic_year INT NOT NULL,title VARCHAR(190),status VARCHAR(20) DEFAULT 'draft',is_active TINYINT(1) DEFAULT 1,published_at DATETIME,published_by INT UNSIGNED,created_by INT UNSIGNED,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,UNIQUE KEY uq_list(class_id,academic_year),FOREIGN KEY(class_id)REFERENCES classes(id)ON DELETE CASCADE) ENGINE=InnoDB");
 $pdo->exec("CREATE TABLE IF NOT EXISTS stationery_items(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,list_id INT UNSIGNED NOT NULL,name VARCHAR(190) NOT NULL,quantity VARCHAR(40),unit VARCHAR(80),category VARCHAR(80),note VARCHAR(500),is_required TINYINT(1) DEFAULT 1,is_active TINYINT(1) DEFAULT 1,sort_order INT DEFAULT 0,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX idx_items_list(list_id,sort_order),FOREIGN KEY(list_id)REFERENCES stationery_lists(id)ON DELETE CASCADE) ENGINE=InnoDB");
 $pdo->exec("CREATE TABLE IF NOT EXISTS stationery_ticks(item_id INT UNSIGNED NOT NULL,user_id INT UNSIGNED NOT NULL,learner_id INT UNSIGNED NOT NULL,ticked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(item_id,user_id,learner_id),FOREIGN KEY(item_id)REFERENCES stationery_items(id)ON DELETE CASCADE,FOREIGN KEY(user_id)REFERENCES users(id)ON DELETE CASCADE,FOREIGN KEY(learner_id)REFERENCES learners(id)ON DELETE CASCADE) ENGINE=InnoDB");
 $pdo->exec("CREATE TABLE IF NOT EXISTS class_notices(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,class_id INT UNSIGNED NOT NULL,notification_id BIGINT UNSIGNED,title VARCHAR(190),message TEXT,recipient_count INT DEFAULT 0,sent_by INT UNSIGNED,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX idx_notices_class(class_id),FOREIGN KEY(class_id)REFERENCES classes(id)ON DELETE CASCADE,FOREIGN KEY(notification_id)REFERENCES notifications(id)ON DELETE SET NULL) ENGINE=InnoDB");
}
function classCaregiverIds(PDO $pdo,int $classId):array{
 $s=$pdo->prepare("SELECT DISTINCT lc.user_id FROM class_allocations a JOIN learner_caregivers lc ON lc.learner_id=a.learner_id AND lc.status='approved' AND lc.can_communicate=1 WHERE a.class_id=? AND a.end_date IS NULL");
 $s->execute([$classId]);return array_map('intval',array_column($s->fetchAll(),'user_id'));
}
function sendClassNotice(PDO $pdo,array $class,string $title,string $message,?string $link=null):int{
 ensureStationerySchema($pdo);$ids=classCaregiverIds($pdo,(int)$class['id']);
 $pdo->prepare("INSERT INTO notifications(title,message,type,link,created_by)VALUES(?,?,'class_notice',?,?)")
  ->execute([$title,$message,$link,$_SESSION['user_id']??null]);
 $nid=(int)$pdo->lastInsertId();
 $ins=$pdo->prepare("INSERT IGNORE INTO notification_recipients(notification_id,user_id)VALUES(?,?)");
 foreach($ids as $uid)$ins->execute([$nid,$uid]);
 $pdo->prepare("INSERT INTO class_notices(class_id,notification_id,title,message,recipient_count,sent_by)VALUES(?,?,?,?,?,?)")
  ->execute([$class['id'],$nid,$title,$message,count($ids),$_SESSION['user_id']??null]);
 audit($pdo,'class_notice_sent','class',(int)$class['id'],$title.' to '.count($ids).' caregivers');
 return count($ids);
}
function stationeryList(PDO $pdo,int $classId,int $year):?array{
 ensureStationerySchema($pdo);
 $s=$pdo->prepare("SELECT * FROM stationery_lists WHERE class_id=? AND academic_year=?");$s->execute([$classId,$year]);
 return $s->fetch()?:null;
}
function stationeryItems(PDO $pdo,int $listId,bool $activeOnly=false):array{
 $s=$pdo->prepare("SELECT * FROM stationery_items WHERE list_id=?".($activeOnly?" AND is_active=1":"")." ORDER BY sort_order,id");
 $s->execute([$listId]);return $s->fetchAll();
}
