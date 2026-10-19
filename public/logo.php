<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/core.php';require dirname(__DIR__).'/app/session.php';requireReportAccess();
$hash=(string)($_GET['hash']??'');if(!preg_match('/^[a-f0-9]{64}$/',$hash)){http_response_code(404);exit;}
$file=(getenv('RIVER_DATA_DIR')?:dirname(__DIR__).'/data').'/branding/'.$hash;
if(!is_file($file)||!hash_equals($hash,hash_file('sha256',$file))){http_response_code(404);exit('Logo missing or integrity check failed.');}
$info=@getimagesize($file);if(!$info||!in_array($info['mime']??'', ['image/jpeg','image/png','image/webp'],true)){http_response_code(404);exit;}
header('Content-Type: '.$info['mime']);header("Content-Security-Policy: default-src 'none'; sandbox");header('Content-Length: '.filesize($file));session_write_close();readfile($file);
