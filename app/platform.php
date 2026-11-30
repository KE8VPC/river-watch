<?php
declare(strict_types=1);
function rootDataDirectory():string {return getenv('RIVER_DATA_DIR')?:dirname(__DIR__).'/data';}
function identityQuery(string $sql,array $args=[]):PDOStatement {$q=dbForAgency(1)->prepare($sql);$q->execute($args);return $q;}
function activeAgencyId():int {
 if(PHP_SAPI==='cli'&&isset($GLOBALS['river_worker_agency']))return (int)$GLOBALS['river_worker_agency'];
 if(empty($_SESSION['user_id']))return 1;
 $u=identityQuery('SELECT u.enabled,u.auth_version,COALESCE(r.agency_id,1) agency_id,u.role FROM users u LEFT JOIN account_roles r ON r.user_id=u.id WHERE u.id=?',[(int)$_SESSION['user_id']])->fetch();
 if(!$u||!$u['enabled']||$u['auth_version']!==(int)($_SESSION['auth_version']??0))return 1;
 return $u['role']==='admin'&&$u['agency_id']===1?max(1,(int)($_SESSION['agency_id']??1)):(int)$u['agency_id'];
}
function dataDirectory():string {$id=activeAgencyId();return rootDataDirectory().($id===1?'':'/agencies/'.$id);}
function platformSchema(PDO $db,bool $identity):void {
 $db->exec("CREATE TABLE IF NOT EXISTS report_revisions(id INTEGER PRIMARY KEY,report_id INTEGER NOT NULL,version INTEGER NOT NULL,body TEXT NOT NULL,created INTEGER NOT NULL,actor TEXT NOT NULL,source TEXT NOT NULL,UNIQUE(report_id,version));
 CREATE TABLE IF NOT EXISTS provider_jobs(id INTEGER PRIMARY KEY,gauge_id INTEGER NOT NULL,start INTEGER NOT NULL,end INTEGER NOT NULL,cursor INTEGER NOT NULL,status TEXT NOT NULL DEFAULT 'pending',error TEXT,next_try INTEGER NOT NULL DEFAULT 0,created INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS datum_versions(id INTEGER PRIMARY KEY,gauge_id INTEGER NOT NULL,fingerprint TEXT NOT NULL,metadata TEXT NOT NULL,reference TEXT NOT NULL,received INTEGER NOT NULL,UNIQUE(gauge_id,fingerprint));
 CREATE TABLE IF NOT EXISTS extended_rain(station TEXT NOT NULL,kind TEXT NOT NULL,provider_id TEXT NOT NULL,start INTEGER,end INTEGER NOT NULL,payload TEXT NOT NULL,hash TEXT NOT NULL,received INTEGER NOT NULL,PRIMARY KEY(kind,provider_id));
 CREATE TABLE IF NOT EXISTS extended_rain_revisions(id INTEGER PRIMARY KEY,kind TEXT NOT NULL,provider_id TEXT NOT NULL,payload TEXT NOT NULL,hash TEXT NOT NULL,replaced INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS alert_acknowledgements(notification_id INTEGER PRIMARY KEY REFERENCES notifications(id),acknowledged_at INTEGER NOT NULL,actor_id INTEGER NOT NULL,actor_name TEXT NOT NULL,actor_username TEXT NOT NULL);
 CREATE INDEX IF NOT EXISTS notifications_acknowledged_id ON notifications(acknowledged,id DESC);
 CREATE INDEX IF NOT EXISTS notifications_acknowledged_kind_id ON notifications(acknowledged,kind,id DESC);
 CREATE TABLE IF NOT EXISTS alert_mail(id INTEGER PRIMARY KEY,notification_id INTEGER NOT NULL REFERENCES notifications(id),recipient TEXT NOT NULL,status TEXT NOT NULL DEFAULT 'pending',attempts INTEGER NOT NULL DEFAULT 0,next_try INTEGER NOT NULL,created INTEGER NOT NULL,sent INTEGER,error TEXT,UNIQUE(notification_id,recipient));
 CREATE INDEX IF NOT EXISTS alert_mail_pending ON alert_mail(status,next_try,id);
 CREATE TABLE IF NOT EXISTS rainfall_rules(id INTEGER PRIMARY KEY,station TEXT NOT NULL,hours INTEGER NOT NULL,threshold REAL NOT NULL,enabled INTEGER NOT NULL DEFAULT 1,triggered INTEGER NOT NULL DEFAULT 0,last_checked INTEGER);");
 // Keep every metadata transition, including a return to an earlier datum.
 $datumSql=$db->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='datum_versions'")->fetchColumn();
 if(str_contains((string)$datumSql,'UNIQUE(gauge_id,fingerprint)')){
  $db->beginTransaction();try{$db->exec('ALTER TABLE datum_versions RENAME TO datum_versions_old; CREATE TABLE datum_versions(id INTEGER PRIMARY KEY,gauge_id INTEGER NOT NULL,fingerprint TEXT NOT NULL,metadata TEXT NOT NULL,reference TEXT NOT NULL,received INTEGER NOT NULL); INSERT INTO datum_versions SELECT * FROM datum_versions_old; DROP TABLE datum_versions_old');$db->commit();}catch(Throwable $e){$db->rollBack();throw $e;}
 }
 $columns=array_column($db->query('PRAGMA table_info(provider_jobs)')->fetchAll(),'name');if(!in_array('window_seconds',$columns,true))$db->exec('ALTER TABLE provider_jobs ADD COLUMN window_seconds INTEGER NOT NULL DEFAULT 21600');
 if(!$identity)return;
 $db->exec("CREATE TABLE IF NOT EXISTS agencies(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT NOT NULL,created INTEGER NOT NULL);
 INSERT OR IGNORE INTO agencies(id,name,created) VALUES(1,'Default agency',strftime('%s','now'));
 CREATE TABLE IF NOT EXISTS account_roles(user_id INTEGER PRIMARY KEY,role TEXT NOT NULL CHECK(role IN ('admin','editor','reviewer','viewer')),agency_id INTEGER NOT NULL REFERENCES agencies(id));
 INSERT OR IGNORE INTO account_roles SELECT id,role,1 FROM users;
 CREATE TABLE IF NOT EXISTS account_security(user_id INTEGER PRIMARY KEY,email TEXT COLLATE NOCASE,totp_secret TEXT,totp_pending TEXT,totp_last INTEGER NOT NULL DEFAULT -1,recovery_hashes TEXT NOT NULL DEFAULT '[]');
 CREATE UNIQUE INDEX IF NOT EXISTS account_email ON account_security(email) WHERE email IS NOT NULL;
 CREATE TABLE IF NOT EXISTS account_tokens(hash TEXT PRIMARY KEY,user_id INTEGER NOT NULL,kind TEXT NOT NULL,expires INTEGER NOT NULL,created INTEGER NOT NULL,auth_version INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS mail_queue(id INTEGER PRIMARY KEY,user_id INTEGER NOT NULL,recipient TEXT NOT NULL,subject TEXT NOT NULL,body TEXT NOT NULL,status TEXT NOT NULL DEFAULT 'pending',attempts INTEGER NOT NULL DEFAULT 0,next_try INTEGER NOT NULL DEFAULT 0,error TEXT,created INTEGER NOT NULL);");
 retireAuthenticator($db);
}
function retireAuthenticator(PDO $db):void {
 if($db->query("SELECT value FROM settings WHERE key='authenticator_retired'")->fetchColumn()==='1')return;
 $db->exec('BEGIN IMMEDIATE');try{
  $db->exec("UPDATE users SET auth_version=auth_version+1 WHERE id IN (SELECT user_id FROM account_security WHERE totp_secret IS NOT NULL); UPDATE account_security SET totp_secret=NULL,totp_pending=NULL,totp_last=-1,recovery_hashes='[]'; INSERT OR REPLACE INTO settings(key,value) VALUES('authenticator_retired','1')");$db->exec('COMMIT');
 }catch(Throwable $e){$db->exec('ROLLBACK');throw $e;}
}
function accountRecord(int $id):?array {
 $u=identityQuery('SELECT u.*,COALESCE(r.role,u.role) effective_role,COALESCE(r.agency_id,1) agency_id,s.email,s.totp_secret,s.totp_last,s.recovery_hashes FROM users u LEFT JOIN account_roles r ON r.user_id=u.id LEFT JOIN account_security s ON s.user_id=u.id WHERE u.id=?',[$id])->fetch();
 if(!$u)return null;$u['role']=$u['effective_role'];unset($u['effective_role']);return $u;
}
function canReview(?array $user=null):bool {return in_array(($user??currentUser())['role']??'', ['admin','reviewer'],true);}
function canEdit(?array $user=null):bool {return in_array(($user??currentUser())['role']??'', ['admin','editor'],true);}
function platformAdmin():array {$u=requireAdmin();if($u['agency_id']!==1)throw new RuntimeException('Installation administrator required.',403);return $u;}
function agencyState():array {
 $u=currentUser();return ['active'=>activeAgencyId(),'agencies'=>($u['role']==='admin'&&$u['agency_id']===1)?identityQuery('SELECT * FROM agencies ORDER BY id')->fetchAll():identityQuery('SELECT * FROM agencies WHERE id=?',[$u['agency_id']])->fetchAll()];
}
function saveAgency(array $in):array {
 platformAdmin();$name=textField($in['name']??'',160);identityQuery('INSERT INTO agencies(name,created) VALUES(?,?)',[$name,time()]);$id=(int)dbForAgency(1)->lastInsertId();
 // Prepare isolated storage now; operational records are never copied between agencies.
 dbForAgency($id)->exec("INSERT INTO dashboards(name,tiles) VALUES('Main dashboard','[]')");audit('agency.created',['agency_id'=>$id,'name'=>$name]);return ['id'=>$id];
}
function switchAgency(int $id):void {
 platformAdmin();if(!identityQuery('SELECT id FROM agencies WHERE id=?',[$id])->fetch())throw new InvalidArgumentException('Agency not found.');
 unset($_SESSION['discovery'],$_SESSION['csv'],$_SESSION['csv_parsed']);$_SESSION['agency_id']=$id;session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(24));
}
