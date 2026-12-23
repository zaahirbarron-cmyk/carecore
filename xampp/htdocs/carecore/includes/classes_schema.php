<?php
require_once __DIR__.'/parent_schema.php';
function ensureClassesSchema(PDO $pdo):void{
 ensureParentSchema($pdo);
 $pdo->exec("CREATE TABLE IF NOT EXISTS classes(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,academic_year INT NOT NULL,name VARCHAR(150) NOT NULL,age_group VARCHAR(80),capacity INT UNSIGNED,classroom VARCHAR(100),class_teacher_id INT UNSIGNED,assistant_teacher_id INT UNSIGNED,status VARCHAR(30) DEFAULT 'active',created_by INT UNSIGNED,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,FOREIGN KEY(class_teacher_id)REFERENCES users(id)ON DELETE SET NULL,FOREIGN KEY(assistant_teacher_id)REFERENCES users(id)ON DELETE SET NULL,FOREIGN KEY(created_by)REFERENCES users(id)ON DELETE SET NULL) ENGINE=InnoDB");
 $pdo->exec("CREATE TABLE IF NOT EXISTS class_allocations(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,learner_id INT UNSIGNED NOT NULL,class_id INT UNSIGNED NOT NULL,start_date DATE NOT NULL,end_date DATE,allocated_by INT UNSIGNED,ended_by INT UNSIGNED,end_reason VARCHAR(255),created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(learner_id)REFERENCES learners(id)ON DELETE CASCADE,FOREIGN KEY(class_id)REFERENCES classes(id)ON DELETE CASCADE,FOREIGN KEY(allocated_by)REFERENCES users(id)ON DELETE SET NULL,FOREIGN KEY(ended_by)REFERENCES users(id)ON DELETE SET NULL,INDEX idx_alloc_learner(learner_id,end_date),INDEX idx_alloc_class(class_id,end_date)) ENGINE=InnoDB");
 foreach([['cover_image_path',"VARCHAR(500)"],['public_description',"TEXT"],['show_on_website',"TINYINT(1) DEFAULT 1"],['website_sort_order',"INT DEFAULT 0"]] as $c){
  $s=$pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='classes' AND COLUMN_NAME=?");$s->execute([$c[0]]);
  if(!(int)$s->fetchColumn())$pdo->exec("ALTER TABLE classes ADD COLUMN {$c[0]} {$c[1]}");
 }
 $s=$pdo->prepare("INSERT IGNORE INTO permissions(name,label,module)VALUES(?,?,?)");
 foreach([['classes.manage','Manage Classes','classes'],['classes.view_assigned','View Assigned Classes','classes']] as $p)$s->execute($p);
 $pdo->exec("INSERT IGNORE INTO role_permissions(role_id,permission_id)SELECT r.id,p.id FROM roles r JOIN permissions p ON p.name='classes.manage' WHERE r.name IN('owner','principal')");
 $pdo->exec("INSERT IGNORE INTO role_permissions(role_id,permission_id)SELECT r.id,p.id FROM roles r JOIN permissions p ON p.name='classes.view_assigned' WHERE r.name='teacher'");
}
function currentAllocation(PDO $pdo,int $learnerId):?array{
 ensureClassesSchema($pdo);
 $s=$pdo->prepare("SELECT a.*,c.name class_name,c.age_group,c.classroom,c.academic_year,c.status class_status,
  t.name teacher_name,t.surname teacher_surname,at.name assistant_name,at.surname assistant_surname
  FROM class_allocations a JOIN classes c ON c.id=a.class_id
  LEFT JOIN users t ON t.id=c.class_teacher_id LEFT JOIN users at ON at.id=c.assistant_teacher_id
  WHERE a.learner_id=? AND a.end_date IS NULL ORDER BY a.id DESC LIMIT 1");
 $s->execute([$learnerId]);$r=$s->fetch();return $r?:null;
}
function classLearnerCount(PDO $pdo,int $classId):int{
 $s=$pdo->prepare("SELECT COUNT(*) FROM class_allocations WHERE class_id=? AND end_date IS NULL");$s->execute([$classId]);return (int)$s->fetchColumn();
}
