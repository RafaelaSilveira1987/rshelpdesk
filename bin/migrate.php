<?php
require_once __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/../app/tenant.php';
if(PHP_SAPI!=='cli') exit(1);
$p=db();
if(!$p->query("SHOW COLUMNS FROM tenants LIKE 'slug'")->fetch()) $p->exec('ALTER TABLE tenants ADD slug VARCHAR(190) NULL UNIQUE');
$p->exec("CREATE TABLE IF NOT EXISTS company_memberships (tenant_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,role ENUM('admin','technician','requester') NOT NULL,status ENUM('active','inactive') NOT NULL DEFAULT 'active',PRIMARY KEY(tenant_id,user_id),FOREIGN KEY(tenant_id) REFERENCES tenants(id),FOREIGN KEY(user_id) REFERENCES users(id)) ENGINE=InnoDB");
$p->beginTransaction();
try {foreach($p->query('SELECT id,name FROM tenants WHERE slug IS NULL')->fetchAll() as $t){$slug=substr(portal_slug($t['name']),0,150).'-'.$t['id'];$p->prepare('UPDATE tenants SET slug=? WHERE id=?')->execute([$slug,$t['id']]);}
$p->exec("INSERT IGNORE INTO company_memberships(tenant_id,user_id,role,status) SELECT tenant_id,id,role,status FROM users WHERE tenant_id IS NOT NULL AND role<>'super_admin'");$p->commit();}catch(Throwable $e){$p->rollBack();throw $e;} echo "Migration 002 OK\n";
foreach(explode(';',file_get_contents(__DIR__.'/../database/003.sql')) as $sql) if(trim($sql)!=='') $p->exec($sql);
echo "Migration 003 OK\n";
if(!str_contains($p->query("SHOW COLUMNS FROM hd_tickets LIKE 'status'")->fetch()['Type'],'waiting_requester')) $p->exec("ALTER TABLE hd_tickets MODIFY status ENUM('open','assigned','resolved','waiting_requester','waiting_internal','closed') NOT NULL DEFAULT 'open'");
if(!$p->query("SHOW COLUMNS FROM hd_messages LIKE 'visibility'")->fetch()) $p->exec("ALTER TABLE hd_messages ADD visibility ENUM('public','internal') NOT NULL DEFAULT 'public'");
foreach(explode(';',file_get_contents(__DIR__.'/../database/004.sql')) as $sql) if(trim($sql)!=='') $p->exec($sql);
echo "Migration 004 OK\n";
foreach(explode(';',file_get_contents(__DIR__.'/../database/005.sql')) as $sql) if(trim($sql)!=='') $p->exec($sql);
echo "Migration 005 OK\n";
foreach(explode(';',file_get_contents(__DIR__.'/../database/006.sql')) as $sql) if(trim($sql)!=='') $p->exec($sql);
echo "Migration 006 OK\n";
foreach(explode(';',file_get_contents(__DIR__.'/../database/007.sql')) as $sql) if(trim($sql)!=='') $p->exec($sql);
echo "Migration 007 OK\n";
foreach(explode(';',file_get_contents(__DIR__.'/../database/008.sql')) as $sql) if(trim($sql)!=='') $p->exec($sql);
echo "Migration 008 OK\n";
foreach(explode(';',file_get_contents(__DIR__.'/../database/009.sql')) as $sql) if(trim($sql)!=='') $p->exec($sql);
echo "Migration 009 OK\n";
