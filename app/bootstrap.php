<?php
declare(strict_types=1);
foreach (['Env','Database','Csrf'] as $class) require __DIR__.'/Core/'.$class.'.php';
\App\Core\Env::load(dirname(__DIR__).'/.env');
function db(): PDO {return \App\Core\Database::connection();}
function e(string $s): string {return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
function audit(array $u,string $action,array $context=[]): void {db()->prepare('INSERT INTO audit_logs(tenant_id,user_id,action,context_json) VALUES(?,?,?,?)')->execute([$u['tenant_id'],$u['id'],$action,json_encode($context,JSON_THROW_ON_ERROR)]);}
function allowed(array $u,string $action): bool {return match($action){'tenant.create'=>$u['role']==='super_admin','user.create'=>in_array($u['role'],['super_admin','admin'],true),default=>false};}
