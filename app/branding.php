<?php
declare(strict_types=1);
function reportBranding():array {
 $json=setting('report_branding');return $json!==''?json_decode($json,true,16,JSON_THROW_ON_ERROR):['agency'=>'','subtitle'=>'','title'=>'Flood event situation report','contact'=>'','footer'=>'','logo'=>null];
}
function saveReportBranding(array $in):array {
 $b=[];foreach(['agency'=>160,'subtitle'=>200,'title'=>160,'contact'=>300,'footer'=>1000] as $key=>$max)$b[$key]=optionalText($in[$key]??'', $max);if($b['title']==='')$b['title']='Flood event situation report';
 $logo=null;$raw=null;if(!empty($in['base64'])){$raw=base64_decode((string)$in['base64'],true);if($raw===false||strlen($raw)>512000||strlen($raw)<10)throw new InvalidArgumentException('Logo must be a JPEG, PNG or WebP image up to 500 KB.');$image=@getimagesizefromstring($raw);if(!$image||!in_array($image['mime']??'', ['image/jpeg','image/png','image/webp'],true)||$image[0]>4000||$image[1]>4000||$image[0]*$image[1]>10000000)throw new InvalidArgumentException('Use a valid JPEG, PNG or WebP logo no larger than 4000 × 4000 and 10 million pixels.');$hash=hash('sha256',$raw);$dir=(getenv('RIVER_DATA_DIR')?:dirname(__DIR__).'/data').'/branding';if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new RuntimeException('Cannot create private branding directory.');$file=$dir.'/'.$hash;if(!is_file($file)){if(file_put_contents($file,$raw,LOCK_EX)===false)throw new RuntimeException('Logo could not be saved.');chmod($file,0600);}else if(!hash_equals($hash,hash_file('sha256',$file)))throw new RuntimeException('Existing logo integrity check failed.');$logo=['sha256'=>$hash,'mime'=>$image['mime'],'bytes'=>strlen($raw)];}
 return transaction(function()use($in,$b,$raw,$logo){$b['logo']=$raw!==null?$logo:(!empty($in['remove_logo'])?null:(reportBranding()['logo']??null));setSetting('report_branding',json_encode($b,JSON_THROW_ON_ERROR));audit('report.branding_saved',['agency'=>$b['agency'],'logo'=>$b['logo']['sha256']??null]);return $b;});
}
