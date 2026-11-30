<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/app/core.php';
require dirname(__DIR__).'/app/worker.php';
try{$r=runAllAgencies();echo json_encode($r,JSON_THROW_ON_ERROR).PHP_EOL;exit(!empty($r['errors'])?1:0);}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
