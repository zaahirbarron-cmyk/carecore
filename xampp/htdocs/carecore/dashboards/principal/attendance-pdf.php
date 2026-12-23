<?php
require_once dirname(__DIR__,4).'/carecore/core/bootstrap.php';
if(empty($_SESSION['user_id'])||!in_array((int)$_SESSION['user_role'],[1,2,3],true)){http_response_code(403);die('Access denied.');}
require_once __DIR__.'/../../includes/attendance_schema.php';ensureAttendanceSchema($pdo);
$classId=(int)($_GET['class']??0);$month=$_GET['month']??date('Y-m');
if(!preg_match('/^\d{4}-\d{2}$/',$month))$month=date('Y-m');
$sel=null;foreach(attendanceClasses($pdo) as $c)if((int)$c['id']===$classId)$sel=$c;
if(!$sel){http_response_code(403);die('That class register is not available to you.');}
$first=$month.'-01';$days=(int)date('t',strtotime($first));$last=$month.'-'.$days;
// Learners allocated to this class at any point in the month, with their allocation window
$s=$pdo->prepare("SELECT l.id,l.name,l.surname,MIN(a.start_date) alloc_start,MAX(COALESCE(a.end_date,'9999-12-31')) alloc_end
 FROM class_allocations a JOIN learners l ON l.id=a.learner_id AND l.deleted_at IS NULL
 WHERE a.class_id=? AND a.start_date<=? AND (a.end_date IS NULL OR a.end_date>=?)
 GROUP BY l.id ORDER BY l.name,l.surname");
$s->execute([$classId,$last,$first]);$learners=$s->fetchAll();
$s=$pdo->prepare("SELECT learner_id,attendance_date,status,left_early FROM attendance_records WHERE class_id=? AND attendance_date BETWEEN ? AND ?");
$s->execute([$classId,$first,$last]);$rec=[];
foreach($s->fetchAll() as $r)$rec[$r['learner_id']][$r['attendance_date']]=[$r['status'],(int)$r['left_early']];
$centre=getSetting($pdo,'centre_name','')?:'CareCore';
audit($pdo,'attendance_pdf_generated','class',$classId,$sel['name'].' '.$month);
function pdfText($s){$s=iconv('UTF-8','Windows-1252//TRANSLIT',(string)$s);return str_replace(['\\','(',')'],['\\\\','\\(','\\)'],$s);}
$sym=['present'=>'P','absent'=>'A','late'=>'L','sick'=>'S'];
// Landscape A4 842x595. Grid: name col + day cols + totals
$nameW=150;$dayW=17;$totW=86;$x0=30;$gridW=$nameW+$days*$dayW+$totW;
$pages=[];$rowsPerPage=24;
$chunks=array_chunk($learners,$rowsPerPage);if(!$chunks)$chunks=[[]];
foreach($chunks as $pi=>$chunk){
 $c='';$y=545;
 $txt=function($x,$y,$size,$font,$s)use(&$c){$c.="BT /$font $size Tf $x $y Td (".pdfText($s).") Tj ET\n";};
 $txt($x0,$y,18,'F2',$centre);$y-=22;
 $txt($x0,$y,13,'F2','Attendance Register - '.$sel['name'].' - '.date('F Y',strtotime($first)));$y-=16;
 $txt($x0,$y,10,'F1','Teacher: '.($sel['teacher_name']?displayName($sel['teacher_name'],$sel['teacher_surname']):'Not assigned').
  '   Age group: '.($sel['age_group']?:'-').'   Generated: '.date('Y-m-d H:i').' by '.displayName($_SESSION['name'],$_SESSION['surname']??null).
  (count($chunks)>1?'   Page '.($pi+1).' of '.count($chunks):''));$y-=10;
 // header row
 $rowH=16;$top=$y;
 $c.="0.92 g $x0 ".($top-$rowH)." $gridW $rowH re f 0 g\n";
 $txt($x0+4,$top-12,8,'F2','Learner');
 for($d=1;$d<=$days;$d++){$x=$x0+$nameW+($d-1)*$dayW;$txt($x+3,$top-12,7,'F2',(string)$d);}
 $txt($x0+$nameW+$days*$dayW+4,$top-12,8,'F2','Present / Days  %');
 $y=$top-$rowH;
 foreach($chunk as $l){
  $y-=$rowH;
  $txt($x0+4,$y+4,8,'F1',substr(displayName($l['name'],$l['surname']),0,30));
  $present=0;$enrolled=0;
  for($d=1;$d<=$days;$d++){
   $date=sprintf('%s-%02d',$month,$d);$x=$x0+$nameW+($d-1)*$dayW;$dow=(int)date('N',strtotime($date));
   $inAlloc=$date>=$l['alloc_start']&&$date<=$l['alloc_end'];
   if($dow>=6){$c.="0.88 g $x $y $dayW $rowH re f 0 g\n";continue;}
   if(!$inAlloc){$c.="0.94 g $x $y $dayW $rowH re f 0 g\n";$txt($x+5,$y+4,8,'F1','-');continue;}
   $enrolled++;$r=$rec[$l['id']][$date]??null;
   if($r){[$st,$le]=$r;if(in_array($st,['present','late'],true))$present++;
    $code=($sym[$st]??'?').($le?'E':'');$txt($x+($le?2:5),$y+4,8,'F2',$code);}
  }
  $pct=$enrolled?round($present/$enrolled*100):0;
  $txt($x0+$nameW+$days*$dayW+4,$y+4,8,'F1',$present.' / '.$enrolled.'   '.$pct.'%');
 }
 // grid lines
 $bottom=$y;
 for($i=0;$i<=count($chunk)+1;$i++){$yy=$top-$i*$rowH;$c.="0.7 g $x0 $yy m ".($x0+$gridW)." $yy l S 0 g\n";}
 $c.="0.7 g $x0 $top m $x0 $bottom l S 0 g\n";
 $x=$x0+$nameW;$c.="0.7 g $x $top m $x $bottom l S 0 g\n";
 for($d=1;$d<=$days;$d++){$x=$x0+$nameW+$d*$dayW;$c.="0.85 g $x $top m $x $bottom l S 0 g\n";}
 $x=$x0+$gridW;$c.="0.7 g $x $top m $x $bottom l S 0 g\n";
 $y=$bottom-22;
 $txt($x0,$y,9,'F1','P Present   A Absent   L Late   S Sick   PE Present, left early   LE Late, left early   - Not enrolled yet / no longer in class   Blank = register not taken   Shaded = weekend');$y-=26;
 $txt($x0,$y,10,'F1','Principal signature: ______________________________        Date: ______________');
 $pages[]=$c;
}
$objects=[];$objects[]='<< /Type /Catalog /Pages 2 0 R >>';
$kids='';for($i=0;$i<count($pages);$i++)$kids.=(5+$i*2).' 0 R ';
$objects[]='<< /Type /Pages /Kids ['.$kids.'] /Count '.count($pages).' >>';
$objects[]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
$objects[]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';
foreach($pages as $i=>$c){
 $objects[]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.(6+$i*2).' 0 R >>';
 $objects[]='<< /Length '.strlen($c).' >>'."\nstream\n".$c."endstream";
}
$pdf="%PDF-1.4\n";$offsets=[];
foreach($objects as $i=>$o){$offsets[]=strlen($pdf);$pdf.=($i+1)." 0 obj\n$o\nendobj\n";}
$xref=strlen($pdf);$pdf.="xref\n0 ".(count($objects)+1)."\n0000000000 65535 f \n";
foreach($offsets as $o)$pdf.=sprintf("%010d 00000 n \n",$o);
$pdf.="trailer\n<< /Size ".(count($objects)+1)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="attendance-'.preg_replace('/[^a-z0-9]+/i','-',strtolower($sel['name'])).'-'.$month.'.pdf"');
header('Content-Length: '.strlen($pdf));echo $pdf;
