<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/core.php';require dirname(__DIR__).'/app/session.php';requireReportAccess();
$a=query('SELECT * FROM attachments WHERE id=?',[(int)($_GET['id']??0)])->fetch();
if(!$a||!is_file(attachmentPath($a))||!hash_equals($a['sha256'],hash_file('sha256',attachmentPath($a)))){http_response_code(404);exit('Attachment missing or integrity check failed.');}
header('Content-Type: '.$a['mime']);header("Content-Security-Policy: default-src 'none'; sandbox");header('Content-Length: '.$a['bytes']);session_write_close();readfile(attachmentPath($a));
