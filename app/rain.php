<?php
declare(strict_types=1);
function rainSchema(PDO $db):void {
 $db->exec('BEGIN IMMEDIATE');try{$db->exec("CREATE TABLE IF NOT EXISTS rain_regions(id INTEGER PRIMARY KEY,state TEXT NOT NULL,county TEXT NOT NULL,enabled INTEGER NOT NULL DEFAULT 1,last_check INTEGER,error TEXT,UNIQUE(state,county));
 CREATE TABLE IF NOT EXISTS rain_stations(id TEXT PRIMARY KEY,name TEXT NOT NULL,region_id INTEGER NOT NULL REFERENCES rain_regions(id),selected INTEGER NOT NULL DEFAULT 0);
 CREATE TABLE IF NOT EXISTS rain_observations(station TEXT NOT NULL REFERENCES rain_stations(id),observed INTEGER NOT NULL,payload TEXT NOT NULL,hash TEXT NOT NULL,received INTEGER NOT NULL,PRIMARY KEY(station,observed));
 CREATE TABLE IF NOT EXISTS rain_revisions(id INTEGER PRIMARY KEY,station TEXT NOT NULL,observed INTEGER NOT NULL,payload TEXT NOT NULL,hash TEXT NOT NULL,replaced INTEGER NOT NULL);");$db->exec('COMMIT');}catch(Throwable $e){$db->exec('ROLLBACK');throw $e;}
}
function rainRegion(string $state,string $county):array {
 $state=strtoupper(trim($state));$county=strtoupper(trim($county));if(!preg_match('/^[A-Z]{2}$/',$state)||!preg_match('/^[A-Z0-9]{1,8}$/',$county))throw new InvalidArgumentException('Use CoCoRaHS state and county codes, e.g. OH and AZ from OH-AZ-19.');return [$state,$county];
}
function rainUrl(string $state,string $county,DateTimeImmutable $end):string {
 [$state,$county]=rainRegion($state,$county);return 'https://data.cocorahs.org/export/exportreports.aspx?'.http_build_query(['ReportType'=>'Daily','dtf'=>'1','Format'=>'XML','State'=>$state,'County'=>$county,'ReportDateType'=>'reportdate','StartDate'=>$end->modify('-9 days')->format('n/j/Y'),'EndDate'=>$end->format('n/j/Y'),'TimesInGMT'=>'True']);
}
function rainParse(string $body,string $state,string $county):array {
 [$state,$county]=rainRegion($state,$county);if(strlen($body)>4194304||str_contains($body,"\0")||preg_match('/<!DOCTYPE|<!ENTITY/i',$body))throw new RuntimeException('Oversized or unsafe CoCoRaHS XML.');if(!function_exists('simplexml_load_string'))throw new RuntimeException('CoCoRaHS requires PHP SimpleXML.');
 $previous=libxml_use_internal_errors(true);try{$xml=simplexml_load_string($body,SimpleXMLElement::class,LIBXML_NONET);if(!$xml||$xml->getName()!=='Cocorahs'||!isset($xml->DailyPrecipReports))throw new RuntimeException('Unexpected CoCoRaHS XML; saved observations retained.');$rows=[];
 foreach($xml->DailyPrecipReports->DailyPrecipReport as $report){if(count($rows)>=10000)throw new RuntimeException('Too many reports.');$p=[];foreach($report->children() as $key=>$v){$value=trim((string)$v);if(strlen($value)>10000)throw new RuntimeException('Oversized field.');$p[$key]=$value;}
 $station=$p['StationNumber']??'';if(!preg_match('/^[A-Z0-9-]{1,40}$/',$station)||!str_starts_with($station,$state.'-'.$county.'-'))throw new RuntimeException('Station outside selected region.');
 $time=DateTimeImmutable::createFromFormat('!Y-m-d h:i A',($p['ObservationDate']??'').' '.($p['ObservationTime']??''),new DateTimeZone('UTC'));$errors=DateTimeImmutable::getLastErrors();if(!$time||($errors&&($errors['warning_count']||$errors['error_count']))||$time->getTimestamp()>time()+300)throw new RuntimeException('Invalid observation timestamp.');
 foreach(['TotalPrecipAmt','NewSnowDepth','SnowCorePrecipAmt','TotalSnowDepth','TotalSnowSWE'] as $field){$v=strtoupper($p[$field]??'NA');if(!in_array($v,['','NA','T','TRACE'],true)&&(!is_numeric($v)||!is_finite((float)$v)||(float)$v<0||(float)$v>10000))throw new RuntimeException('Invalid precipitation value.');}if(strlen($p['StationName']??'')>190)throw new RuntimeException('Oversized station name.');ksort($p);$json=json_encode($p,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);$rows[]=['station'=>$station,'name'=>$p['StationName']??$station,'observed'=>$time->getTimestamp(),'payload'=>$json,'hash'=>hash('sha256',$json)];}return $rows;
 }finally{libxml_clear_errors();libxml_use_internal_errors($previous);}
}
function rainStore(int $region,array $rows):array {
 return transaction(function()use($region,$rows){$added=0;$revised=0;foreach($rows as $r){query('INSERT INTO rain_stations(id,name,region_id) VALUES(?,?,?) ON CONFLICT(id) DO UPDATE SET name=excluded.name',[$r['station'],$r['name'],$region]);$old=query('SELECT * FROM rain_observations WHERE station=? AND observed=?',[$r['station'],$r['observed']])->fetch();if($old&&$old['hash']===$r['hash'])continue;if($old){query('INSERT INTO rain_revisions(station,observed,payload,hash,replaced) VALUES(?,?,?,?,?)',[$old['station'],$old['observed'],$old['payload'],$old['hash'],time()]);$revised++;}else $added++;query('INSERT INTO rain_observations(station,observed,payload,hash,received) VALUES(?,?,?,?,?) ON CONFLICT(station,observed) DO UPDATE SET payload=excluded.payload,hash=excluded.hash,received=excluded.received',[$r['station'],$r['observed'],$r['payload'],$r['hash'],time()]);}return ['added'=>$added,'revised'=>$revised];});
}
function rainFetch(string $url):string {
 if(!extension_loaded('curl'))throw new RuntimeException('CoCoRaHS requires PHP cURL.');$body='';$c=curl_init($url);$options=[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>20,CURLOPT_HTTPHEADER=>['Accept: application/xml','User-Agent: RiverWatch-CoCoRaHS/0.3.0'],CURLOPT_WRITEFUNCTION=>static function($c,string $chunk)use(&$body):int{if(strlen($body)+strlen($chunk)>4194304)return 0;$body.=$chunk;return strlen($chunk);}];if(PHP_OS_FAMILY==='Windows'&&defined('CURLSSLOPT_NATIVE_CA'))$options[CURLOPT_SSL_OPTIONS]=CURLSSLOPT_NATIVE_CA;curl_setopt_array($c,$options);$ok=curl_exec($c);$status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);$error=curl_error($c);unset($c);if($ok===false||$status!==200)throw new RuntimeException('CoCoRaHS export failed (HTTP '.$status.'). '.substr($error,0,160));return $body;
}
function rainPoll(?int $id=null,?callable $transport=null):array {
 $regions=$id===null?query('SELECT * FROM rain_regions WHERE enabled=1 ORDER BY COALESCE(last_check,0) LIMIT 1')->fetchAll():query('SELECT * FROM rain_regions WHERE id=?',[$id])->fetchAll();$results=[];
 foreach($regions as $region){$now=time();$claimed=query('UPDATE rain_regions SET last_check=? WHERE id=? AND (last_check IS NULL OR last_check<=?)',[$now,$region['id'],$now-1800])->rowCount();if(!$claimed){$results[]=['id'=>$region['id'],'cached'=>true];continue;}
 try{$url=rainUrl($region['state'],$region['county'],new DateTimeImmutable('today',new DateTimeZone('UTC')));$body=$transport?$transport($url):rainFetch($url);$stored=rainStore($region['id'],rainParse($body,$region['state'],$region['county']));query('UPDATE rain_regions SET error=NULL WHERE id=?',[$region['id']]);$results[]=['id'=>$region['id']]+$stored;}
 catch(Throwable $e){query('UPDATE rain_regions SET error=? WHERE id=?',[substr($e->getMessage(),0,500),$region['id']]);$results[]=['id'=>$region['id'],'error'=>$e->getMessage()];}}
 return $results;
}
function rainValue(array $payload,string $field='TotalPrecipAmt'):string {
 $v=strtoupper($payload[$field]??'NA');return in_array($v,['T','TRACE'],true)?'Trace':(in_array($v,['','NA'],true)?'Not reported':$v.' in');
}
function rainState():array {
 $stations=query('SELECT s.*,r.state,r.county,r.error,r.last_check FROM rain_stations s JOIN rain_regions r ON r.id=s.region_id ORDER BY s.id LIMIT 2000')->fetchAll();foreach($stations as &$s){$r=query('SELECT * FROM rain_observations WHERE station=? ORDER BY observed DESC LIMIT 1',[$s['id']])->fetch();$s['latest']=$r?['observed'=>$r['observed'],'received'=>$r['received'],'payload'=>json_decode($r['payload'],true,32,JSON_THROW_ON_ERROR)]:null;}unset($s);return ['regions'=>query('SELECT * FROM rain_regions ORDER BY id')->fetchAll(),'stations'=>$stations,'simplexml'=>function_exists('simplexml_load_string')];
}
function rainSnapshot(int $start,int $end):array {
 $stations=query('SELECT * FROM rain_stations WHERE selected=1 ORDER BY id LIMIT 50')->fetchAll();$out=[];foreach($stations as $s){$rows=query('SELECT * FROM rain_observations WHERE station=? AND observed>=? AND observed<=? ORDER BY observed DESC LIMIT 1001',[$s['id'],$start,$end])->fetchAll();$truncated=count($rows)>1000;$rows=array_slice($rows,0,1000);foreach($rows as &$r){$r['payload']=json_decode($r['payload'],true,32,JSON_THROW_ON_ERROR);unset($r['hash']);}unset($r);$out[]=['id'=>$s['id'],'name'=>$s['name'],'rows'=>$rows,'truncated'=>$truncated];}return $out;
}
function rainApi(string $action,array $in):?array {
 switch($action){case 'rain-state':return rainState();
 case 'rain-region':[$state,$county]=rainRegion((string)($in['state']??''),(string)($in['county']??''));if((int)query('SELECT COUNT(*) FROM rain_regions')->fetchColumn()>=10&&!query('SELECT id FROM rain_regions WHERE state=? AND county=?',[$state,$county])->fetch())throw new InvalidArgumentException('Maximum 10 regions.');query('INSERT INTO rain_regions(state,county) VALUES(?,?) ON CONFLICT(state,county) DO UPDATE SET enabled=1',[$state,$county]);audit('rain.region_saved',['state'=>$state,'county'=>$county]);return ['ok'=>true];
 case 'rain-region-toggle':query('UPDATE rain_regions SET enabled=? WHERE id=?',[!empty($in['enabled'])?1:0,(int)$in['id']]);return ['ok'=>true];
 case 'rain-poll':session_write_close();return ['results'=>rainPoll(isset($in['id'])?(int)$in['id']:null)];
 case 'rain-select':$station=textField($in['station']??'',40);if(!query('SELECT id FROM rain_stations WHERE id=?',[$station])->fetch())throw new InvalidArgumentException('Station not found.');if(!empty($in['selected'])&&(int)query('SELECT COUNT(*) FROM rain_stations WHERE selected=1 AND id<>?',[$station])->fetchColumn()>=50)throw new InvalidArgumentException('Select at most 50 stations.');query('UPDATE rain_stations SET selected=? WHERE id=?',[!empty($in['selected'])?1:0,$station]);return ['ok'=>true];
 case 'rain-history':$station=textField($in['station']??'',40);$start=isoTime($in['start']??'');$end=isoTime($in['end']??'');if($start>$end)throw new InvalidArgumentException('Invalid date range.');$rows=query('SELECT observed,payload,received FROM rain_observations WHERE station=? AND observed>=? AND observed<=? ORDER BY observed DESC LIMIT 1001',[$station,$start,$end])->fetchAll();$truncated=count($rows)>1000;$rows=array_slice($rows,0,1000);foreach($rows as &$r)$r['payload']=json_decode($r['payload'],true,32,JSON_THROW_ON_ERROR);return ['rows'=>$rows,'truncated'=>$truncated];
 }return null;
}

function rainCsv(array $in):never {
 $station=textField($in['station']??'',40);$start=isoTime($in['start']??'');$end=isoTime($in['end']??'');if($start>$end)throw new InvalidArgumentException('Invalid date range.');header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="cocorahs-history.csv"');session_write_close();$f=fopen('php://output','wb');fputcsv($f,['station','observed_utc','rain_inches_raw','new_snow_inches_raw','snow_on_ground_inches_raw','entered_utc_raw','source'],',','"','');$q=query('SELECT observed,payload FROM rain_observations WHERE station=? AND observed>=? AND observed<=? ORDER BY observed',[$station,$start,$end]);while($row=$q->fetch()){$p=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);fputcsv($f,[csvSafe($station),gmdate('c',$row['observed']),csvSafe($p['TotalPrecipAmt']??'NA'),csvSafe($p['NewSnowDepth']??'NA'),csvSafe($p['TotalSnowDepth']??'NA'),csvSafe($p['EntryDateTime']??''),'CoCoRaHS Daily XML Export'],',','"','');}fclose($f);exit;
}

function rainTileState():array {
 $stations=query('SELECT s.*,r.enabled,r.error FROM rain_stations s JOIN rain_regions r ON r.id=s.region_id ORDER BY s.id LIMIT 2000')->fetchAll();$used=[];foreach(query('SELECT tiles FROM dashboards')->fetchAll() as $d)foreach(json_decode($d['tiles'],true,32,JSON_THROW_ON_ERROR) as $t)if(in_array($t['type']??'', ['rain-latest','rain-history'],true))$used[$t['station']??'']=true;
 foreach($stations as &$s){$s['history']=[];$latest=query('SELECT observed,payload FROM rain_observations WHERE station=? ORDER BY observed DESC LIMIT 1',[$s['id']])->fetch();$s['latest']=$latest?['observed'=>$latest['observed'],'payload'=>json_decode($latest['payload'],true,32,JSON_THROW_ON_ERROR)]:null;if(isset($used[$s['id']])){$rows=query('SELECT observed,payload FROM rain_observations WHERE station=? ORDER BY observed DESC LIMIT 30',[$s['id']])->fetchAll();foreach(array_reverse($rows) as $row)$s['history'][]=['observed'=>$row['observed'],'payload'=>json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR)];}}unset($s);return $stations;
}
