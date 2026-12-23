<?php
require_once dirname(__DIR__,3).'/carecore/core/bootstrap.php';
if(!empty($_SESSION['user_id']))audit($pdo,'logout','user',(int)$_SESSION['user_id']);
$_SESSION=[];if(ini_get('session.use_cookies')){$p=session_get_cookie_params();setcookie(session_name(),'',time()-42000,$p['path'],$p['domain'],$p['secure'],$p['httponly']);}
session_destroy();header('Location: /carecore/login');exit;
