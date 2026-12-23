<?php
function storeLower(?string $v):string{return mb_strtolower(trim($v??''),'UTF-8');}
function displayUsername(?string $u):string{$u=storeLower($u);return $u===''? '':mb_strtoupper(mb_substr($u,0,1,'UTF-8'),'UTF-8').mb_substr($u,1,null,'UTF-8');}
function displayName(?string $n,?string $s=null):string{$f=trim(storeLower($n).' '.storeLower($s));return $f===''? '':preg_replace_callback("/(^|[\s\-'])([a-z])/u",fn($m)=>$m[1].mb_strtoupper($m[2],'UTF-8'),$f);}
function dashboardPath(int $r):string{return match($r){1=>'/carecore/owner',2=>'/carecore/principal',3=>'/carecore/teacher',default=>'/carecore/parent'};}
