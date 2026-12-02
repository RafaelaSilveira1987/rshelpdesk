<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/../app/security.php';
require __DIR__.'/../app/upload.php';
require __DIR__.'/../app/public_access.php';
use App\Core\Env;
$fail=0;$warn=0;
function verify(bool $ok,string $label,bool $optional=false): void {global $fail,$warn;if(!$ok){if($optional)$warn++;else $fail++;}echo ($ok?'[OK] ':($optional?'[AVISO] ':'[FAIL] ')).$label.PHP_EOL;}
verify(PHP_VERSION_ID>=80300,'PHP 8.3 ou superior');
verify(hd_effective_upload_limit()>=HD_ATTACHMENT_MAX,'PHP CLI aceita anexos de 5 MB (confira também PHP do Apache)',true);
echo 'PHP CLI: upload_max_filesize='.ini_get('upload_max_filesize').'; post_max_size='.ini_get('post_max_size').PHP_EOL;
foreach(['pdo_mysql','fileinfo','iconv','session'] as $ext)verify(extension_loaded($ext),'Extensão '.$ext);
try{$url=hd_app_url((string)Env::get('APP_URL',''));verify(!hd_production()||$url['secure'],'APP_URL válida e HTTPS em produção');}catch(Throwable $e){verify(false,'APP_URL inválida');}
if(hd_production()){
 verify((string)Env::get('DB_USERNAME','root')!=='root','Usuário do banco dedicado (não root)');
 verify((string)Env::get('DB_PASSWORD','')!=='','Senha do banco configurada');
 verify(filter_var(Env::get('SECURITY_CSRF_ORIGIN_CHECK',true),FILTER_VALIDATE_BOOL),'Validação de origem CSRF ativa');
 verify(!filter_var(Env::get('HD_UPLOAD_TRACE',false),FILTER_VALIDATE_BOOL),'Rastreamento de upload desativado');
 verify(!str_ends_with(strtolower((string)Env::get('DB_DATABASE','')),'_test'),'Banco de produção não é banco de teste');
}
if(filter_var(Env::get('HD_PUBLIC_ENABLED',false),FILTER_VALIDATE_BOOL))verify(hd_public_mail_config()!==null,'Configuração SMTP para acesso público (sem teste de entrega)');
if(extension_loaded('pdo_mysql'))try{
 $p=db();verify(true,'Conexão MySQL/MariaDB');
 foreach(['tenants','users','company_memberships','audit_logs','hd_teams','hd_team_members','hd_categories','hd_tickets','hd_messages','hd_attachments','hd_reads','hd_sla_policies','hd_login_attempts','hd_submissions','hd_notifications','hd_branding','hd_public_portals'] as $table){$q=$p->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$table]);verify(strcasecmp((string)$q->fetchColumn(),'InnoDB')===0,'Tabela '.$table.' existe e usa InnoDB');}
 verify((int)$p->query("SELECT COUNT(*) FROM users WHERE role='super_admin' AND status='active'")->fetchColumn()>0,'Superadministrador ativo');
 verify((int)$p->query('SELECT @@max_allowed_packet')->fetchColumn()>=8388608,'max_allowed_packet >= 8 MiB (anexos)',!hd_production());
 verify((int)$p->query("SELECT COUNT(*) FROM hd_attachments a LEFT JOIN hd_messages m ON m.id=a.message_id AND m.tenant_id=a.tenant_id WHERE m.id IS NULL")->fetchColumn()===0,'Anexos vinculados a mensagens do mesmo ambiente');
 verify((int)$p->query("SELECT COUNT(*) FROM hd_tickets t WHERE (t.status='open' AND t.assignee_id IS NOT NULL) OR (t.status IN ('assigned','waiting_requester','waiting_internal') AND t.assignee_id IS NULL)")->fetchColumn()===0,'Consistência de fila e responsável');
 foreach($p->query("SELECT x.id,x.name FROM tenants x WHERE x.status='active' AND NOT EXISTS(SELECT 1 FROM hd_categories c JOIN hd_teams t ON t.tenant_id=c.tenant_id AND t.id=c.team_id WHERE c.tenant_id=x.id AND c.status='active' AND t.status='active')")->fetchAll() as $r)verify(false,'Empresa #'.$r['id'].' sem classificação ativa com fila ativa',true);
}catch(Throwable $e){verify(false,'Falha de conexão ou estrutura do banco; confira configuração e migrations (sem exibir credenciais).');}
echo "$fail falha(s), $warn aviso(s).\n";exit($fail?1:0);
