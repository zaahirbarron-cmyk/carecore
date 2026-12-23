<?php
function ensureParentSchema(PDO $pdo):void{
$pdo->exec("CREATE TABLE IF NOT EXISTS families(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,family_name VARCHAR(190),created_by INT UNSIGNED,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE IF NOT EXISTS learners(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,family_id INT UNSIGNED,name VARCHAR(150) NOT NULL,middle_names VARCHAR(190),surname VARCHAR(150),date_of_birth DATE,gender VARCHAR(30),enrolment_status VARCHAR(40) DEFAULT 'admitted',admission_date DATE,academic_year INT,class_id INT UNSIGNED,allergies TEXT,medical_conditions TEXT,medication TEXT,special_care TEXT,emergency_contact_name VARCHAR(190),emergency_contact_phone VARCHAR(30),created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,deleted_at DATETIME,FOREIGN KEY(family_id)REFERENCES families(id)ON DELETE SET NULL) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE IF NOT EXISTS learner_caregivers(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,learner_id INT UNSIGNED NOT NULL,user_id INT UNSIGNED NOT NULL,relationship VARCHAR(80),status VARCHAR(30) DEFAULT 'approved',can_view_learner TINYINT(1) DEFAULT 1,can_view_attendance TINYINT(1) DEFAULT 1,can_view_reports TINYINT(1) DEFAULT 1,can_view_medical TINYINT(1) DEFAULT 0,can_view_finance TINYINT(1) DEFAULT 0,can_make_payments TINYINT(1) DEFAULT 0,can_submit_absence TINYINT(1) DEFAULT 1,can_view_gallery TINYINT(1) DEFAULT 0,can_submit_consent TINYINT(1) DEFAULT 0,can_register_events TINYINT(1) DEFAULT 1,can_communicate TINYINT(1) DEFAULT 1,can_collect TINYINT(1) DEFAULT 0,approved_by INT UNSIGNED,approved_at DATETIME,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,UNIQUE KEY uq_learner_user(learner_id,user_id),FOREIGN KEY(learner_id)REFERENCES learners(id)ON DELETE CASCADE,FOREIGN KEY(user_id)REFERENCES users(id)ON DELETE CASCADE) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE IF NOT EXISTS admission_applications(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,reference_number VARCHAR(40) UNIQUE,applicant_user_id INT UNSIGNED NOT NULL,learner_id INT UNSIGNED,academic_year INT,child_name VARCHAR(150),child_middle_names VARCHAR(190),child_surname VARCHAR(150),date_of_birth DATE,gender VARCHAR(30),relationship VARCHAR(80),emergency_contact_name VARCHAR(190),emergency_contact_phone VARCHAR(30),allergies TEXT,medical_conditions TEXT,medication TEXT,special_care TEXT,notes TEXT,status VARCHAR(40) DEFAULT 'draft',management_feedback TEXT,reviewed_by INT UNSIGNED,reviewed_at DATETIME,submitted_at DATETIME,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,FOREIGN KEY(applicant_user_id)REFERENCES users(id)ON DELETE CASCADE,FOREIGN KEY(learner_id)REFERENCES learners(id)ON DELETE SET NULL) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE IF NOT EXISTS admission_documents(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,application_id INT UNSIGNED NOT NULL,document_type VARCHAR(80),file_attachment_id BIGINT UNSIGNED,uploaded_by INT UNSIGNED,status VARCHAR(30) DEFAULT 'uploaded',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(application_id)REFERENCES admission_applications(id)ON DELETE CASCADE,FOREIGN KEY(file_attachment_id)REFERENCES file_attachments(id)ON DELETE SET NULL) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE IF NOT EXISTS admission_history(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,application_id INT UNSIGNED,action VARCHAR(80),details TEXT,performed_by INT UNSIGNED,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(application_id)REFERENCES admission_applications(id)ON DELETE CASCADE) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE IF NOT EXISTS notification_recipients(notification_id BIGINT UNSIGNED,user_id INT UNSIGNED,PRIMARY KEY(notification_id,user_id),FOREIGN KEY(notification_id)REFERENCES notifications(id)ON DELETE CASCADE,FOREIGN KEY(user_id)REFERENCES users(id)ON DELETE CASCADE) ENGINE=InnoDB");
foreach([['admission_applications','immunisation_up_to_date',"TINYINT(1) NULL"],['admission_applications','immunisation_notes',"TEXT"],['learners','immunisation_up_to_date',"TINYINT(1) NULL"],['learners','immunisation_notes',"TEXT"]] as $c){
 $s=$pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?");$s->execute([$c[0],$c[1]]);
 if(!(int)$s->fetchColumn())$pdo->exec("ALTER TABLE {$c[0]} ADD COLUMN {$c[1]} {$c[2]}");
}
foreach([['middle_names',"VARCHAR(190)"],['emergency_contact_name',"VARCHAR(190)"],['emergency_contact_phone',"VARCHAR(30)"],['relationship_to_child',"VARCHAR(80)"]] as $c){
 $s=$pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='user_profiles' AND COLUMN_NAME=?");$s->execute([$c[0]]);
 if(!(int)$s->fetchColumn())$pdo->exec("ALTER TABLE user_profiles ADD COLUMN {$c[0]} {$c[1]}");
}
}
function notifyUser(PDO $pdo,int $userId,string $title,string $message,?string $link=null):void{
 ensureParentSchema($pdo);
 $pdo->prepare("INSERT INTO notifications(title,message,type,link,created_by)VALUES(?,?,'info',?,?)")->execute([$title,$message,$link,$_SESSION['user_id']??null]);
 $id=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT IGNORE INTO notification_recipients(notification_id,user_id)VALUES(?,?)")->execute([$id,$userId]);
}
function linkedChildren(PDO $pdo,int $userId):array{
 ensureParentSchema($pdo);
 $s=$pdo->prepare("SELECT l.*,lc.relationship,lc.can_view_learner,lc.can_view_attendance,lc.can_view_reports,lc.can_view_medical,lc.can_view_finance,lc.can_make_payments,lc.can_submit_absence,lc.can_view_gallery,lc.can_submit_consent,lc.can_register_events,lc.can_communicate,lc.can_collect FROM learner_caregivers lc JOIN learners l ON l.id=lc.learner_id WHERE lc.user_id=? AND lc.status='approved' AND l.deleted_at IS NULL ORDER BY l.name,l.surname");
 $s->execute([$userId]);return $s->fetchAll();
}
function childAccess(PDO $pdo,int $userId,int $learnerId):?array{
 foreach(linkedChildren($pdo,$userId) as $c)if((int)$c['id']===$learnerId)return $c;return null;
}
function ageYears(?string $dob):string{if(!$dob)return '-';$d=new DateTime($dob);$n=new DateTime();$y=$d->diff($n)->y;return $y.' year'.($y===1?'':'s');}

function ensureIdDocumentSchema(PDO $pdo):void{
 ensureParentSchema($pdo);
 $pdo->exec("CREATE TABLE IF NOT EXISTS user_id_documents(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED NOT NULL,file_attachment_id BIGINT UNSIGNED NOT NULL,status VARCHAR(20) DEFAULT 'pending',verified_by INT UNSIGNED,verified_at DATETIME,note VARCHAR(500),created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX idx_id_user(user_id,id),FOREIGN KEY(user_id)REFERENCES users(id)ON DELETE CASCADE,FOREIGN KEY(file_attachment_id)REFERENCES file_attachments(id)ON DELETE CASCADE,FOREIGN KEY(verified_by)REFERENCES users(id)ON DELETE SET NULL) ENGINE=InnoDB");
}
function currentIdDocument(PDO $pdo,int $userId):?array{
 ensureIdDocumentSchema($pdo);
 $s=$pdo->prepare("SELECT d.*,f.original_name,f.stored_name,f.mime_type FROM user_id_documents d JOIN file_attachments f ON f.id=d.file_attachment_id WHERE d.user_id=? ORDER BY d.id DESC LIMIT 1");
 $s->execute([$userId]);return $s->fetch()?:null;
}
function hasIdDocument(PDO $pdo,int $userId):bool{
 $d=currentIdDocument($pdo,$userId);
 return $d&&in_array($d['status'],['pending','verified'],true);
}
