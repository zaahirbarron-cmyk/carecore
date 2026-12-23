<?php
declare(strict_types=1);
$backendPath=dirname(__DIR__);$configFile=$backendPath.'/config/database.php';$lockFile=$backendPath.'/storage/installed.lock';
if(!file_exists($configFile)||!file_exists($lockFile)){header('Location: /carecore/setup');exit;}
if(session_status()===PHP_SESSION_NONE)session_start();
require_once __DIR__.'/helpers.php';$db=require $configFile;
try{$pdo=new PDO("mysql:host={$db['host']};dbname={$db['dbname']};charset=utf8mb4",$db['username'],$db['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);}catch(PDOException $e){die('Database connection failed. Check MySQL is running.');}
function e(?string $v):string{return htmlspecialchars($v??'',ENT_QUOTES,'UTF-8');}
function getSetting(PDO $pdo,string $k,?string $d=null):?string{$s=$pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key=?");$s->execute([$k]);$v=$s->fetchColumn();return $v===false?$d:$v;}
function getTheme(PDO $pdo):array{$t=[];foreach($pdo->query("SELECT setting_key,setting_value FROM website_theme_settings") as $r)$t[$r['setting_key']]=$r['setting_value'];return $t;}
function getWebsiteSetting(PDO $pdo,string $k,?string $d=null):?string{$s=$pdo->prepare("SELECT setting_value FROM website_settings WHERE setting_key=?");$s->execute([$k]);$v=$s->fetchColumn();return $v===false?$d:$v;}
function audit(PDO $pdo,string $a,?string $t=null,?int $id=null,?string $d=null):void{$pdo->prepare("INSERT INTO audit_logs(user_id,action,entity_type,entity_id,details,ip_address)VALUES(?,?,?,?,?,?)")->execute([$_SESSION['user_id']??null,$a,$t,$id,$d,$_SERVER['REMOTE_ADDR']??null]);}
function requireLogin(?int $role=null):void{if(empty($_SESSION['user_id'])){header('Location: /carecore/login');exit;}if($role!==null&&(int)($_SESSION['user_role']??-1)!==$role){http_response_code(403);die('Access denied.');}}
function userCan(PDO $pdo,string $perm):bool{if(empty($_SESSION['user_id']))return false;if((int)$_SESSION['user_role']===1)return true;$s=$pdo->prepare("SELECT up.is_granted FROM user_permissions up JOIN permissions p ON p.id=up.permission_id WHERE up.user_id=? AND p.name=?");$s->execute([$_SESSION['user_id'],$perm]);$o=$s->fetchColumn();if($o!==false)return (int)$o===1;$s=$pdo->prepare("SELECT COUNT(*) FROM users u JOIN role_permissions rp ON rp.role_id=u.role_id JOIN permissions p ON p.id=rp.permission_id WHERE u.id=? AND p.name=?");$s->execute([$_SESSION['user_id'],$perm]);return (int)$s->fetchColumn()>0;}
