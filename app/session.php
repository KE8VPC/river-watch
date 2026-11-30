<?php
declare(strict_types=1);
ini_set('session.use_strict_mode','1');
session_set_cookie_params(['httponly'=>true,'samesite'=>'Strict','secure'=>(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')]);
session_start();
header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: same-origin');
function requireOperator():void {if(!currentUser()){http_response_code(401);header('Content-Type: text/plain; charset=utf-8');exit('Sign in to River Watch before opening this file.');}}

function requireReportAccess():void {requireOperator();if(currentUser()['role']==='viewer'){http_response_code(403);header('Content-Type: text/plain; charset=utf-8');exit('Administrator access required.');}}
