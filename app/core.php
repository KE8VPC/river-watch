<?php
declare(strict_types=1);
$configFile=dirname(__DIR__).'/config.private.php';if(is_file($configFile)){foreach(require $configFile as $key=>$value)if(is_string($key)&&is_scalar($value))putenv($key.'='.$value);}
require_once __DIR__.'/platform.php';
function db(): PDO {return dbForAgency(activeAgencyId());}
function dbForAgency(int $agency):PDO {
 static $connections=[];if(isset($connections[$agency]))return $connections[$agency];
 if($agency<1)throw new InvalidArgumentException('Invalid agency.');
 $path=rootDataDirectory().($agency===1?'':'/agencies/'.$agency);
 if(!is_dir($path)&&!mkdir($path,0700,true)) throw new RuntimeException('Cannot create data directory.');
 $db=$connections[$agency]=new PDO('sqlite:'.$path.'/river.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
 $db->exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000; PRAGMA foreign_keys=ON;');
 $db->exec('CREATE TABLE IF NOT EXISTS settings(key TEXT PRIMARY KEY,value TEXT NOT NULL);
 CREATE TABLE IF NOT EXISTS gauges(id INTEGER PRIMARY KEY,name TEXT NOT NULL,source TEXT NOT NULL,station TEXT,series TEXT,measurement TEXT NOT NULL,unit TEXT NOT NULL,reference TEXT NOT NULL,min REAL NOT NULL DEFAULT 0,max REAL NOT NULL DEFAULT 20,warning REAL NOT NULL DEFAULT 10,critical REAL NOT NULL DEFAULT 15,stale_minutes INTEGER NOT NULL DEFAULT 120,last_poll INTEGER,error TEXT);
 CREATE TABLE IF NOT EXISTS readings(id INTEGER PRIMARY KEY,gauge_id INTEGER NOT NULL REFERENCES gauges(id),observed INTEGER NOT NULL,value REAL NOT NULL,unit TEXT NOT NULL,reference TEXT NOT NULL,observer TEXT NOT NULL,quality TEXT NOT NULL DEFAULT \'\',UNIQUE(gauge_id,observed,unit,reference));
 CREATE INDEX IF NOT EXISTS readings_latest ON readings(gauge_id,observed DESC);
 CREATE TABLE IF NOT EXISTS dashboards(id INTEGER PRIMARY KEY,name TEXT NOT NULL,tiles TEXT NOT NULL);
 CREATE TABLE IF NOT EXISTS cache(key TEXT PRIMARY KEY,expires INTEGER NOT NULL,value TEXT NOT NULL);');
 upgradeSchema($db);rainSchema($db);usersSchema($db);lifecycleSchema($db);platformSchema($db,$agency===1);return $db;
}
function query(string $sql,array $args=[]): PDOStatement {$s=db()->prepare($sql);$s->execute($args);return $s;}
function setting(string $key,string $default=''):string {return (string)(query('SELECT value FROM settings WHERE key=?',[$key])->fetchColumn() ?: $default);}
function setSetting(string $key,string $value):void {query('INSERT INTO settings VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value',[$key,$value]);}
function finiteValue(mixed $v):float {if(!is_numeric($v)||!is_finite((float)$v)||abs((float)$v)>1e12) throw new InvalidArgumentException('Enter a finite number within the supported range.');return (float)$v;}
function textField(mixed $v,int $limit=160):string {if(!is_string($v)||trim($v)===''||strlen($v)>$limit) throw new InvalidArgumentException('A required text field is missing or too long.');return trim($v);}
function manualValue(mixed $feet,mixed $inches):float {
 $f=finiteValue($feet);if($inches===null||$inches==='')return $f;$i=finiteValue($inches);
 if(floor($f)!==$f||$i<0||$i>=12)throw new InvalidArgumentException('Use whole feet and additional inches from 0 to less than 12, or decimal feet with inches blank.');
 return $f+($f<0?-1:1)*$i/12;
}
function timestamp(mixed $raw):int {
 $raw=textField($raw,64);if(!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:\d{2})$/',$raw))throw new InvalidArgumentException('Use an ISO timestamp with timezone, for example 2026-10-10T14:30:00-04:00.');
 $d=new DateTimeImmutable($raw);$errors=DateTimeImmutable::getLastErrors();$t=$d->getTimestamp();if(($errors&&($errors['warning_count']||$errors['error_count']))||$t>time()+300||$t<0)throw new InvalidArgumentException('Timestamp is invalid or in the future.');return $t;
}
function gauge(int $id):array {$g=query('SELECT * FROM gauges WHERE id=?',[$id])->fetch();if(!$g)throw new InvalidArgumentException('Gauge not found.');return $g;}
function thresholds(array $in):array {
 $a=[];foreach(['min','warning','critical','max'] as $key)$a[$key]=finiteValue($in[$key]??null);
 if(!($a['min']<$a['warning']&&$a['warning']<$a['critical']&&$a['critical']<$a['max']))throw new InvalidArgumentException('Set minimum < warning < critical < maximum. Thresholds use the selected measurement unit.');
 $a['stale_minutes']=filter_var($in['stale_minutes']??120,FILTER_VALIDATE_INT);if($a['stale_minutes']<1||$a['stale_minutes']>10080)throw new InvalidArgumentException('Stale period must be 1–10080 minutes.');return $a;
}
function insertReading(array $g,int $time,float $value,string $observer,string $quality=''):bool {
 $added=query('INSERT INTO readings(gauge_id,observed,value,unit,reference,observer,quality) SELECT ?,?,?,?,?,?,? WHERE EXISTS(SELECT 1 FROM gauges WHERE id=? AND archived=0) ON CONFLICT(gauge_id,observed,unit,reference) DO NOTHING',[$g['id'],$time,$value,$g['unit'],$g['reference'],$observer,$quality,$g['id']])->rowCount()>0;
 if(!$added&&(int)query('SELECT archived FROM gauges WHERE id=?',[$g['id']])->fetchColumn()===1)throw new InvalidArgumentException('Restore this archived gauge before adding or importing readings.');return $added;
}
function state(array $g,array $rows,int $now):array {
 if(!$rows)return ['status'=>'no-data','trend'=>'No data','latest'=>null,'period'=>null,'rate'=>null,'delta'=>null];
 $r=$rows[0];$stale=$now-(int)$r['observed']>(int)$g['stale_minutes']*60;
 $status=$stale?'stale':($r['value']>=$g['critical']?'critical':($r['value']>=$g['warning']?'warning':'normal'));
 $result=['status'=>$status,'latest'=>$r,'trend'=>$stale?'Stale reading':'Insufficient compatible history','period'=>null,'rate'=>null,'delta'=>null];
 if($stale)return $result;
 // Nearest compatible reading to one hour before latest, within 15 minutes–6 hours.
 $previous=null;$distance=PHP_INT_MAX;
 foreach(array_slice($rows,1) as $p){$gap=(int)$r['observed']-(int)$p['observed'];if($p['unit']!==$r['unit']||$p['reference']!==$r['reference']||$gap<900||$gap>21600)continue;$d=abs($gap-3600);if($d<$distance){$distance=$d;$previous=$p;}}
 if($previous){$seconds=$r['observed']-$previous['observed'];$delta=(float)$r['value']-(float)$previous['value'];$rate=$delta*3600/$seconds;$result['period']=$seconds;$result['rate']=$rate;$result['delta']=$delta;$result['trend']=abs($rate)<0.001?'steady':($rate>0?'rising':'falling');}
 return $result;
}
function snapshot():array {
 $gauges=query('SELECT * FROM gauges ORDER BY name')->fetchAll();foreach($gauges as &$g){$rows=query('SELECT * FROM readings WHERE gauge_id=? AND unit=? AND reference=? ORDER BY observed DESC LIMIT 1000',[$g['id'],$g['unit'],$g['reference']])->fetchAll();$g['state']=state($g,$rows,time());$g['history']=array_reverse($rows);}unset($g);
 $dash=query('SELECT * FROM dashboards ORDER BY id')->fetchAll();foreach($dash as &$d)$d['tiles']=json_decode($d['tiles'],true);return ['gauges'=>$gauges,'rain_stations'=>rainTileState(),'dashboards'=>$dash,'server_time'=>time()];
}
function usgs(string $collection,array $params):array {
 if(!in_array($collection,['monitoring-locations','time-series-metadata','latest-continuous','continuous'],true))throw new InvalidArgumentException('Unknown provider collection.');
 $key=hash('sha256',$collection.json_encode($params));$cached=query('SELECT value FROM cache WHERE key=? AND expires>?',[$key,time()])->fetchColumn();if($cached)return json_decode($cached,true,64,JSON_THROW_ON_ERROR);
 if((int)setting('retry_after','0')>time())throw new RuntimeException('USGS rate limit backoff is active. Saved readings are retained.');
 if(!extension_loaded('curl'))throw new RuntimeException('Enable PHP cURL for USGS network access.');
 $url='https://api.waterdata.usgs.gov/ogcapi/v1/collections/'.$collection.'/items?'.http_build_query(['f'=>'json','limit'=>1000]+$params);
 $body='';$retry=600;$headers=['Accept: application/geo+json'];$keyEnv=getenv('USGS_API_KEY');if($keyEnv)$headers[]='X-Api-Key: '.$keyEnv;
 $c=curl_init($url);curl_setopt_array($c,[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>20,CURLOPT_HTTPHEADER=>$headers,CURLOPT_USERAGENT=>'StandaloneRiverGauges/0.1',CURLOPT_WRITEFUNCTION=>function($c,$s)use(&$body){if(strlen($body)+strlen($s)>4194304)return 0;$body.=$s;return strlen($s);},CURLOPT_HEADERFUNCTION=>function($c,$s)use(&$retry){if(preg_match('/^Retry-After:\s*(\d+)/i',$s,$m))$retry=min(3600,max(60,(int)$m[1]));return strlen($s);}]);
 if(PHP_OS_FAMILY==='Windows'&&defined('CURLSSLOPT_NATIVE_CA'))curl_setopt($c,CURLOPT_SSL_OPTIONS,CURLSSLOPT_NATIVE_CA);
 $ok=curl_exec($c);$http=curl_getinfo($c,CURLINFO_RESPONSE_CODE);unset($c);
 if($http===429)setSetting('retry_after',(string)(time()+$retry));
 if($ok===false||$http!==200)throw new RuntimeException('USGS request failed (HTTP '.$http.'). Saved readings retained.');
 $j=json_decode($body,true,64,JSON_THROW_ON_ERROR);if(!is_array($j['features']??null))throw new RuntimeException('Unexpected provider response.');
 foreach($j['links']??[] as $link)if(($link['rel']??'')==='next')throw new RuntimeException('Provider result exceeds bounded limit. Narrow the search or history window.');
 query('INSERT INTO cache VALUES(?,?,?) ON CONFLICT(key) DO UPDATE SET expires=excluded.expires,value=excluded.value',[$key,time()+300,json_encode($j['features'])]);query('DELETE FROM cache WHERE expires<?',[time()-3600]);return $j['features'];
}
function stationId(string $raw):string {$id=strtoupper(trim($raw));if(preg_match('/^\d{8,15}$/',$id))$id='USGS-'.$id;if(!preg_match('/^USGS-\d{8,15}$/',$id))throw new InvalidArgumentException('Enter an 8–15 digit USGS station number; preserve leading zeros.');return $id;}
function discover(string $raw):array {
 $id=stationId($raw);$loc=usgs('monitoring-locations',['id'=>$id]);$station=null;foreach($loc as $l)if(($l['properties']['id']??'')===$id)$station=$l['properties'];if(!$station)throw new RuntimeException('Station not found.');
 $metadata=usgs('time-series-metadata',['monitoring_location_id'=>$id]);$latest=usgs('latest-continuous',['monitoring_location_id'=>$id]);$current=[];foreach($latest as $l){$p=$l['properties'];$current[$p['time_series_id']??'']=$p;}
 $choices=[];foreach($metadata as $m){$p=$m['properties'];if(($p['monitoring_location_id']??'')!==$id||($p['computation_period_identifier']??'')!=='Points')continue;$series=(string)($p['id']??'');$unit=(string)($p['unit_of_measure']??'');if(!$series||!$unit)continue;$choices[]=['series'=>$series,'measurement'=>(string)($p['parameter_description']??$p['parameter_code']??'Measurement'),'unit'=>$unit,'reference'=>$series,'latest'=>$current[$series]??null];}
 return ['station'=>$id,'name'=>$station['monitoring_location_name']??$id,'choices'=>$choices];
}
function pollGauge(array $g,bool $history=false):array {
 if(!empty($g['archived']))return ['id'=>$g['id'],'archived'=>true];
 if($g['source']!=='usgs')return ['id'=>$g['id'],'inserted'=>0];
 if(!$history&&time()-(int)$g['last_poll']<300)return ['id'=>$g['id'],'cached'=>true,'error'=>$g['error']];
 $count=0;try{
 $params=['monitoring_location_id'=>$g['station'],'time_series_id'=>$g['series']];if($history)$params['datetime']=gmdate('Y-m-d\TH:i:s\Z',time()-21600).'/'.gmdate('Y-m-d\TH:i:s\Z');
 $features=usgs($history?'continuous':'latest-continuous',$params);
 db()->beginTransaction();foreach($features as $f){$p=$f['properties']??[];if(($p['monitoring_location_id']??'')!==$g['station']||($p['time_series_id']??'')!==$g['series']||($p['unit_of_measure']??'')!==$g['unit'])continue;
 try{$t=timestamp($p['time']??'');$v=finiteValue($p['value']??null);}catch(Throwable){continue;}
 $count+=insertReading($g,$t,$v,'USGS',substr(trim(($p['approval_status']??'').' '.($p['qualifier']??'')),0,190))?1:0;}
 query('UPDATE gauges SET last_poll=?,error=NULL WHERE id=?',[time(),$g['id']]);db()->commit();return ['id'=>$g['id'],'inserted'=>$count];
 }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();query('UPDATE gauges SET last_poll=?,error=? WHERE id=?',[time(),$e->getMessage(),$g['id']]);return ['id'=>$g['id'],'error'=>$e->getMessage()];}
}
require_once __DIR__.'/operations.php';
function validateTiles(array $tiles):array {
 if(count($tiles)>60)throw new InvalidArgumentException('Maximum 60 tiles per dashboard.');$out=[];$cameraIds=[];
 foreach($tiles as $t){
 $size=['width'=>max(1,min(4,(int)($t['width']??2))),'height'=>max(1,min(3,(int)($t['height']??2)))];
 if(($t['type']??'')==='camera'){
 $url=textField($t['url']??'',2048);$parts=parse_url($url);
 if(!$parts||!in_array(strtolower($parts['scheme']??''),['http','https'],true)||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])||preg_match('/[\x00-\x20\x7f]/',$url)||!filter_var($url,FILTER_VALIDATE_URL))throw new InvalidArgumentException('Camera URL must be an absolute HTTP or HTTPS address without embedded username/password.');
 $mode=$t['mode']??'snapshot';if(!in_array($mode,['snapshot','mjpeg','video','embed'],true))throw new InvalidArgumentException('Unknown camera display mode.');
 $refresh=filter_var($t['refresh']??30,FILTER_VALIDATE_INT);if($refresh===false||$refresh<5||$refresh>3600)throw new InvalidArgumentException('Camera image refresh must be 5–3600 seconds.');
 $key=$t['camera_id']??bin2hex(random_bytes(16));if(!is_string($key)||!preg_match('/^[a-f0-9]{32}$/',$key))throw new InvalidArgumentException('Invalid camera tile identity.');
 if(isset($cameraIds[$key]))throw new InvalidArgumentException('Camera tiles must have separate identities.');$cameraIds[$key]=true;
 $out[]=$size+['type'=>'camera','camera_id'=>$key,'name'=>textField($t['name']??'',100),'url'=>$url,'mode'=>$mode,'refresh'=>$refresh,'cache_bust'=>!empty($t['cache_bust'])];continue;
 }
 if(in_array($t['type']??'', ['rain-latest','rain-history'],true)){$station=textField($t['station']??'',40);if(!query('SELECT id FROM rain_stations WHERE id=?',[$station])->fetch())throw new InvalidArgumentException('Choose an imported CoCoRaHS station.');$out[]=$size+['type'=>$t['type'],'station'=>$station];continue;}
 $id=(int)($t['gauge']??0);gauge($id);if(!in_array($t['type']??'', ['indicator','graph','compact'],true))throw new InvalidArgumentException('Unknown tile type.');$out[]=$size+['gauge'=>$id,'type'=>$t['type']];
 }return $out;
}

require_once __DIR__.'/rain.php';

require_once __DIR__.'/branding.php';

require_once __DIR__.'/event-audit.php';

require_once __DIR__.'/users.php';

require_once __DIR__.'/report-lifecycle.php';

require_once __DIR__.'/account-security.php';
require_once __DIR__.'/alert-mail.php';

require_once __DIR__.'/advanced-data.php';
require_once __DIR__.'/pdf-export.php';
require_once __DIR__.'/advanced-api.php';
