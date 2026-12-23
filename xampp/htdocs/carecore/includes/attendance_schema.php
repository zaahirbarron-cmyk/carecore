<?php
require_once __DIR__.'/classes_schema.php';
require_once __DIR__.'/parent_schema.php';
function ensureAttendanceSchema(PDO $pdo):void{
 ensureClassesSchema($pdo);
 $pdo->exec("CREATE TABLE IF NOT EXISTS attendance_registers(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,class_id INT UNSIGNED NOT NULL,register_date DATE NOT NULL,status VARCHAR(20) DEFAULT 'draft',submitted_by INT UNSIGNED,submitted_at DATETIME,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,UNIQUE KEY uq_register(class_id,register_date),FOREIGN KEY(class_id)REFERENCES classes(id)ON DELETE CASCADE,FOREIGN KEY(submitted_by)REFERENCES users(id)ON DELETE SET NULL) ENGINE=InnoDB");
 $pdo->exec("CREATE TABLE IF NOT EXISTS attendance_records(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,register_id INT UNSIGNED,learner_id INT UNSIGNED NOT NULL,class_id INT UNSIGNED NOT NULL,attendance_date DATE NOT NULL,status VARCHAR(20) NOT NULL,marked_by INT UNSIGNED,marked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,UNIQUE KEY uq_attendance(learner_id,attendance_date),INDEX idx_att_class_date(class_id,attendance_date),FOREIGN KEY(register_id)REFERENCES attendance_registers(id)ON DELETE SET NULL,FOREIGN KEY(learner_id)REFERENCES learners(id)ON DELETE CASCADE,FOREIGN KEY(class_id)REFERENCES classes(id)ON DELETE CASCADE,FOREIGN KEY(marked_by)REFERENCES users(id)ON DELETE SET NULL) ENGINE=InnoDB");
 $cols=$pdo->query("SHOW COLUMNS FROM attendance_records LIKE 'left_early'")->fetchAll();
 if(!$cols)$pdo->exec("ALTER TABLE attendance_records ADD COLUMN left_early TINYINT(1) NOT NULL DEFAULT 0 AFTER status");
 // Old single-status rows: 'left_early' meant present + left early
 $pdo->exec("UPDATE attendance_records SET status='present',left_early=1 WHERE status='left_early'");
 ensureParentSchema($pdo);
 $pdo->exec("CREATE TABLE IF NOT EXISTS attendance_notices(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,learner_id INT UNSIGNED NOT NULL,notice_date DATE NOT NULL,type VARCHAR(30) NOT NULL,note VARCHAR(500),reported_by INT UNSIGNED,status VARCHAR(20) DEFAULT 'pending',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,UNIQUE KEY uq_notice(learner_id,notice_date,reported_by),INDEX idx_notice_date(notice_date),FOREIGN KEY(learner_id)REFERENCES learners(id)ON DELETE CASCADE,FOREIGN KEY(reported_by)REFERENCES users(id)ON DELETE SET NULL) ENGINE=InnoDB");
 $pdo->exec("CREATE TABLE IF NOT EXISTS attendance_alerts(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,learner_id INT UNSIGNED NOT NULL,alert_date DATE NOT NULL,type VARCHAR(30) NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_alert(learner_id,alert_date,type),FOREIGN KEY(learner_id)REFERENCES learners(id)ON DELETE CASCADE) ENGINE=InnoDB");
 $s=$pdo->prepare("INSERT IGNORE INTO permissions(name,label,module)VALUES(?,?,?)");
 foreach([['attendance.mark','Mark Attendance','attendance'],['attendance.view_all','View All Attendance','attendance'],['attendance.pdf','Generate Attendance PDF','attendance']] as $p)$s->execute($p);
 $pdo->exec("INSERT IGNORE INTO role_permissions(role_id,permission_id)SELECT r.id,p.id FROM roles r JOIN permissions p ON p.name IN('attendance.mark','attendance.pdf') WHERE r.name IN('owner','principal','teacher')");
 $pdo->exec("INSERT IGNORE INTO role_permissions(role_id,permission_id)SELECT r.id,p.id FROM roles r JOIN permissions p ON p.name='attendance.view_all' WHERE r.name IN('owner','principal')");
}
function attendanceClasses(PDO $pdo):array{
 ensureAttendanceSchema($pdo);$uid=(int)$_SESSION['user_id'];$role=(int)$_SESSION['user_role'];
 $sql="SELECT c.*,t.name teacher_name,t.surname teacher_surname,
  (SELECT COUNT(*) FROM class_allocations a WHERE a.class_id=c.id AND a.end_date IS NULL) learner_count
  FROM classes c LEFT JOIN users t ON t.id=c.class_teacher_id WHERE c.status<>'archived'";
 if($role===3){$s=$pdo->prepare($sql." AND (c.class_teacher_id=? OR c.assistant_teacher_id=?) ORDER BY c.academic_year DESC,c.website_sort_order,c.name");$s->execute([$uid,$uid]);}
 else $s=$pdo->query($sql." ORDER BY c.academic_year DESC,c.website_sort_order,c.name");
 return $s->fetchAll();
}
function attendanceRoster(PDO $pdo,int $classId,string $date):array{
 $s=$pdo->prepare("SELECT l.id,l.name,l.surname,l.date_of_birth,a.start_date,a.end_date,ar.status att_status,ar.left_early att_left_early,ar.marked_by,
  mu.name marked_name,mu.surname marked_surname,ar.marked_at
  FROM class_allocations a JOIN learners l ON l.id=a.learner_id AND l.deleted_at IS NULL
  LEFT JOIN attendance_records ar ON ar.learner_id=l.id AND ar.attendance_date=? AND ar.class_id=a.class_id
  LEFT JOIN users mu ON mu.id=ar.marked_by
  WHERE a.class_id=? AND a.start_date<=? AND (a.end_date IS NULL OR a.end_date>=?)
  GROUP BY l.id ORDER BY l.name,l.surname");
 $s->execute([$date,$classId,$date,$date]);return $s->fetchAll();
}

function attendanceNoticesFor(PDO $pdo,string $date):array{
 ensureAttendanceSchema($pdo);
 $s=$pdo->prepare("SELECT n.*,u.name,u.surname FROM attendance_notices n LEFT JOIN users u ON u.id=n.reported_by WHERE n.notice_date=? AND n.status<>'cancelled'");
 $s->execute([$date]);$out=[];
 foreach($s->fetchAll() as $n)$out[(int)$n['learner_id']][]=$n;
 return $out;
}
// Exception alerts to linked caregivers. Once per learner/day/type, ever.
function attendanceSendAlerts(PDO $pdo,array $sel,string $date,array $roster,array $posted,array $early):int{
 $cutoff=getSetting($pdo,'attendance_alert_time','09:00')?:'09:00';
 $notices=attendanceNoticesFor($pdo,$date);$sent=0;
 foreach($roster as $l){
  $v=$posted[$l['id']]??'';$le=!empty($early[$l['id']])&&in_array($v,['present','late'],true);
  $types=[];
  if($v==='absent'&&($date<date('Y-m-d')||date('H:i')>=$cutoff))$types[]='absent';
  if($v==='sick')$types[]='sick';
  if($le)$types[]='left_early';
  foreach($types as $type){
   // Parent already told us: no alert needed
   $known=false;foreach($notices[(int)$l['id']]??[] as $n)
    if(($type==='absent'&&in_array($n['type'],['absent','sick'],true))||$n['type']===$type)$known=true;
   if($known)continue;
   $ins=$pdo->prepare("INSERT IGNORE INTO attendance_alerts(learner_id,alert_date,type)VALUES(?,?,?)");
   $ins->execute([$l['id'],$date,$type]);
   if(!$ins->rowCount())continue;
   $name=displayName($l['name'],$l['surname']);
   [$title,$msg]=match($type){
    'absent'=>['Absent today: '.$name,$name.' was marked absent in '.$sel['name'].' on '.$date.' and we had no notice from you. Please contact the centre if this is unexpected.'],
    'sick'=>['Marked sick: '.$name,$name.' was marked sick in '.$sel['name'].' on '.$date.'.'],
    default=>['Left early: '.$name,$name.' left early from '.$sel['name'].' on '.$date.'.']};
   $s=$pdo->prepare("SELECT user_id FROM learner_caregivers WHERE learner_id=? AND status='approved' AND can_view_attendance=1");
   $s->execute([$l['id']]);
   foreach($s->fetchAll() as $cg){notifyUser($pdo,(int)$cg['user_id'],$title,$msg,'/carecore/parent/attendance');$sent++;}
  }}
 return $sent;
}
