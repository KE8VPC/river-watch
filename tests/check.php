<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$path=sys_get_temp_dir().'/river-check-'.bin2hex(random_bytes(6));putenv('RIVER_DATA_DIR='.$path);
require dirname(__DIR__).'/app/core.php';
$checks=0;
function check(bool $ok,string $name):void {global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$name);$checks++;echo 'PASS: '.$name.PHP_EOL;}
function rejects(callable $fn,string $name):void {try{$fn();}catch(InvalidArgumentException){check(true,$name);return;}check(false,$name);}
try {
 check(abs(manualValue('4','7')-(4+7/12))<1e-9,'feet and inches');
 check(abs(manualValue('-4','7')-(-4-7/12))<1e-9,'negative feet and inches');
 rejects(fn()=>manualValue('4.5','7'),'fractional feet with inches rejected');
 rejects(fn()=>manualValue('4','12'),'12 inches rejected');
 rejects(fn()=>timestamp('2026-10-10T12:30:00'),'timezone required');
 rejects(fn()=>timestamp('2026-02-30T12:30:00Z'),'invalid calendar date rejected');
 rejects(fn()=>timestamp(gmdate('Y-m-d\TH:i:s\Z',time()+3600)),'future date rejected');
 rejects(fn()=>thresholds(['min'=>0,'warning'=>15,'critical'=>10,'max'=>20]),'threshold ordering');
 check(stationId('01234567')==='USGS-01234567','leading zeros preserved');
 query('INSERT INTO gauges(name,source,measurement,unit,reference) VALUES(?,?,?,?,?)',['Test','manual','Water level','ft','local-zero']);$g=gauge((int)db()->lastInsertId());
 check(insertReading($g,time()-3600,4,'Tester'),'reading insert');
 check(!insertReading($g,time()-3600,99,'Other'),'duplicate does not overwrite');
 check((float)query('SELECT value FROM readings')->fetchColumn()===4.0,'original reading retained');
 insertReading($g,time(),4+2/12,'Tester');
 $rows=query('SELECT * FROM readings ORDER BY observed DESC')->fetchAll();$s=state($g,$rows,time());
 check($s['trend']==='rising'&&abs($s['rate']-2/12)<1e-9&&$s['period']===3600,'two inches per hour with period');
 $other=$rows;$other[1]['reference']='different';check(state($g,$other,time())['rate']===null,'different datum excluded');
 $other=$rows;$other[1]['unit']='m';check(state($g,$other,time())['rate']===null,'different unit excluded');
 check(state($g,$rows,time()+7300)['status']==='stale','stale status suppresses trend');
 check(state($g,[],time())['status']==='no-data','no-data explicit');
 $critical=$rows;$critical[0]['value']=15;check(state($g,$critical,time())['status']==='critical','critical threshold equality');
 $warning=$rows;$warning[0]['value']=10;check(state($g,$warning,time())['status']==='warning','warning threshold equality');
 $falling=$rows;$falling[0]['value']=3;check(state($g,$falling,time())['trend']==='falling','falling trend');
 $steady=$rows;$steady[0]['value']=4;check(state($g,$steady,time())['trend']==='steady','steady trend');
 $short=$rows;$short[1]['observed']=time()-30;check(state($g,$short,time())['rate']===null,'short trend interval rejected');
 $tiles=validateTiles([['gauge'=>$g['id'],'type'=>'graph','width'=>99,'height'=>99]]);check($tiles[0]['width']===4&&$tiles[0]['height']===3,'tile sizes bounded');
 rejects(fn()=>validateTiles([['gauge'=>$g['id'],'type'=>'unknown']]),'unknown tile rejected');
 check(count(snapshot()['gauges'][0]['history'])===2,'retained compatible history');
 // Provider fixtures go through the real discovery/poll parsing and storage paths.
 $station='USGS-01234567';$series='test-series';
 $cache=function($collection,$params,$features){$key=hash('sha256',$collection.json_encode($params));query('INSERT INTO cache VALUES(?,?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value',[$key,time()+300,json_encode($features)]);};
 $cache('monitoring-locations',['id'=>$station],[['properties'=>['id'=>$station,'monitoring_location_name'=>'Synthetic station']]]);
 $cache('time-series-metadata',['monitoring_location_id'=>$station],[['properties'=>['id'=>$series,'monitoring_location_id'=>$station,'computation_period_identifier'=>'Points','unit_of_measure'=>'ft','parameter_description'=>'Gage height']],['properties'=>['id'=>'daily','monitoring_location_id'=>$station,'computation_period_identifier'=>'Daily','unit_of_measure'=>'ft']]]);
 $point=['monitoring_location_id'=>$station,'time_series_id'=>$series,'unit_of_measure'=>'ft','time'=>gmdate('Y-m-d\TH:i:s\Z'),'value'=>4.5,'approval_status'=>'Provisional'];
 $cache('latest-continuous',['monitoring_location_id'=>$station],[['properties'=>$point]]);
 $discovered=discover('01234567');check(count($discovered['choices'])===1&&$discovered['choices'][0]['series']===$series,'provider discovery exposes continuous measurement choices');
 query('INSERT INTO gauges(name,source,station,series,measurement,unit,reference) VALUES(?,?,?,?,?,?,?)',['Provider fixture','usgs',$station,$series,'Gage height','ft',$series]);$ug=gauge((int)db()->lastInsertId());
 $wrong=$point;$wrong['unit_of_measure']='m';$bad=$point;$bad['value']=null;$other=$point;$other['time_series_id']='other-series';
 $cache('latest-continuous',['monitoring_location_id'=>$station,'time_series_id'=>$series],[['properties'=>$point],['properties'=>$wrong],['properties'=>$bad],['properties'=>$other]]);
 $result=pollGauge($ug);check(($result['inserted']??0)===1,'provider poll ignores wrong units, series and missing values');
 check(query('SELECT quality FROM readings WHERE gauge_id=?',[$ug['id']])->fetchColumn()==='Provisional','provider quality retained');
 check(!empty(pollGauge(gauge($ug['id']))['cached']),'five-minute polling limit');
 setSetting('retry_after',(string)(time()+600));$failed=pollGauge($ug,true);check(isset($failed['error'])&&query('SELECT COUNT(*) FROM readings WHERE gauge_id=?',[$ug['id']])->fetchColumn()===1,'provider failure retains saved observations');
 $camera=['type'=>'camera','name'=>'Synthetic bridge camera','url'=>'https://camera.example.test/image.jpg','mode'=>'snapshot','refresh'=>30,'cache_bust'=>true,'width'=>2,'height'=>2];
 $ct=validateTiles([$camera]);check($ct[0]['type']==='camera'&&!isset($ct[0]['gauge'])&&strlen($ct[0]['camera_id'])===32,'camera independent of gauge and stable identity');
 foreach(['snapshot','mjpeg','video','embed'] as $mode){$c=$camera;$c['mode']=$mode;check(validateTiles([$c])[0]['mode']===$mode,'camera mode '.$mode);}
 foreach(['javascript:alert(1)','file:///etc/passwd','rtsp://camera.example.test/live','https://user:secret@camera.example.test/image.jpg',"https://camera.ex\nample.test/image.jpg"] as $bad){$c=$camera;$c['url']=$bad;rejects(fn()=>validateTiles([$c]),'unsafe or unsupported camera URL rejected');}
 $c=$camera;$c['refresh']=4;rejects(fn()=>validateTiles([$c]),'camera refresh below bound rejected');
 $c=$camera;$c['mode']='script';rejects(fn()=>validateTiles([$c]),'unknown camera mode rejected');
 query('INSERT INTO dashboards(name,tiles) VALUES(?,?)',['Camera dashboard',json_encode($ct)]);$saved=json_decode(query('SELECT tiles FROM dashboards WHERE name=?',['Camera dashboard'])->fetchColumn(),true);check($saved[0]['url']===$camera['url']&&$saved[0]['camera_id']===$ct[0]['camera_id'],'camera settings retained in SQLite dashboard');
 rejects(fn()=>validateTiles([$ct[0],$ct[0]]),'duplicate camera identities rejected');
 $local=$camera;$local['url']='http://localhost:8080/image.jpg';check(validateTiles([$local])[0]['url']===$local['url'],'browser-accessible local camera URL accepted');
 echo "$checks checks passed. Temporary test database: $path".PHP_EOL;
}finally { /* Separate synthetic database, never the installation data. */ }
