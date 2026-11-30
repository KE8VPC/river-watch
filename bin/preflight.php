<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// Read-only: does not initialize or migrate a database, contact providers, or send mail.
require dirname(__DIR__).'/app/core.php';
$checks=['php_8_2_or_newer'=>version_compare(PHP_VERSION,'8.2.0','>=')];
foreach(['pdo_sqlite','curl','SimpleXML','mbstring','gd','openssl','fileinfo','dom'] as $extension)$checks['extension_'.$extension]=extension_loaded($extension);
foreach(['dompdf/autoload.inc.php','phpmailer/src/PHPMailer.php','phpmailer/src/SMTP.php','phpmailer/src/Exception.php'] as $file)$checks['library_'.$file]=is_file(dirname(__DIR__).'/lib/'.$file);
$path=rootDataDirectory();while(!is_dir($path)&&dirname($path)!==$path)$path=dirname($path);
$checks['storage_parent_writable']=is_dir($path)&&is_writable($path);
$result=['ok'=>!in_array(false,$checks,true),'php'=>PHP_VERSION,'checks'=>$checks,'account_email_configured'=>smtpReady(),
 'significant_weather_configured'=>(bool)(getenv('RIVER_COCORAHS_SIGNIFICANT_URL')?:''),
 'note'=>'Read-only local prerequisites. Does not prove cron installation, SMTP delivery, provider coverage, or HTTP access protection.'];
echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;exit($result['ok']?0:1);
