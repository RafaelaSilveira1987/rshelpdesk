<?php
// Integration with real SQL; only disposable *_test database, no e-mail sent.
foreach(['HD_PUBLIC_ENABLED'=>'true','HD_SMTP_HOST'=>'smtp.example.invalid','HD_SMTP_PORT'=>'465','HD_SMTP_USER'=>'fake','HD_SMTP_PASSWORD'=>'fake','HD_SMTP_FROM'=>'support@example.invalid'] as $k=>$v){putenv($k.'='.$v);$_SERVER[$k]=$v;$_ENV[$k]=$v;}
require __DIR__.'/../app/bootstrap.php';require __DIR__.'/../app/security.php';require __DIR__.'/../app/tenant.php';require __DIR__.'/../app/dashboard.php';require __DIR__.'/../app/helpdesk.php';require __DIR__.'/../app/public_access.php';
if(PHP_SAPI!=='cli'||hd_production()||!str_ends_with((string)\App\Core\Env::get('DB_DATABASE',''),'_test')){fwrite(STDERR,"Use ambiente local e banco descartável *_test.\n");exit(1);}
$p=db();if(!str_ends_with((string)$p->query('SELECT DATABASE()')->fetchColumn(),'_test'))exit(1);
if(!hd_public_mail_config())throw new RuntimeException('Configuração de teste indisponível.');
function ok($v,$s){if(!$v)throw new RuntimeException($s);echo "[OK] $s\n";}
function rejects($f,$s){try{$f();}catch(DomainException){ok(true,$s);return;}throw new RuntimeException($s);}
$tag=bin2hex(random_bytes(8));$tenants=[];$users=[];
try{
 foreach(['a','b'] as $x){$p->prepare('INSERT INTO tenants(name,slug) VALUES(?,?)')->execute(['Teste '.$tag,$tag.$x]);$tenants[]=(int)$p->lastInsertId();}[$a,$b]=$tenants;
 ok(hd_public_mode($a)==='restricted','Portal restrito por padrão');
 $p->prepare("INSERT INTO hd_public_portals(tenant_id,access_mode) VALUES(?,'hybrid')")->execute([$a]);
 $c=['email'=>$tag.'@example.invalid','name'=>'Aluno teste','intent'=>'new'];$r=hd_public_account($a,$c);$uid=(int)$r['id'];$users[]=$uid;
 ok((int)hd_one("SELECT COUNT(*) n FROM company_memberships WHERE tenant_id=? AND user_id=? AND role='requester'",[$a,$uid])['n']===1,'Cadastro e vínculo de solicitante');
 ok((int)hd_public_account($a,$c)['id']===$uid,'Reutilização sem duplicar cadastro');
 ok((int)hd_public_account($a,array_replace($c,['intent'=>'follow']))['id']===$uid,'Acompanhamento existente');
 $p->prepare('INSERT INTO hd_teams(tenant_id,name) VALUES(?,?)')->execute([$a,'Suporte']);$team=(int)$p->lastInsertId();$p->prepare('INSERT INTO hd_categories(tenant_id,team_id,name) VALUES(?,?,?)')->execute([$a,$team,'Acesso']);$cat=(int)$p->lastInsertId();
 $r['tenant_id']=$a;$r['public_access']=true;$t=['id'=>$a];$data=['_submission'=>bin2hex(random_bytes(16)),'subject'=>'Problema de teste','body'=>'Descrição de teste','priority'=>'normal','category_id'=>$cat];[, $ticket]=hd_post($r,$t,'portal','ticket.create',$data);ok(count(hd_ticket_list($a,$r,'portal','all',$ticket))===1,'Chamado real do novo solicitante');[, $again]=hd_post($r,$t,'portal','ticket.create',$data);ok($again===$ticket,'Repetição de envio preserva protocolo');
 $p->prepare("UPDATE hd_public_portals SET access_mode='restricted' WHERE tenant_id=?")->execute([$a]);ok(!hd_ticket_list($a,$r,'portal','all',$ticket),'Desativar portal bloqueia leitura da sessão pública');$p->prepare("UPDATE hd_public_portals SET access_mode='hybrid' WHERE tenant_id=?")->execute([$a]);
 rejects(fn()=>hd_public_account($b,$c),'Empresa restrita bloqueia cadastro');
 $p->prepare("INSERT INTO hd_public_portals(tenant_id,access_mode) VALUES(?,'public')")->execute([$b]);
 rejects(fn()=>hd_public_account($b,array_replace($c,['intent'=>'follow'])),'Não acompanha em empresa sem vínculo');
 ok((int)hd_public_account($b,$c)['id']===$uid,'Vínculo adicional somente após confirmação');
 $p->prepare("UPDATE company_memberships SET status='inactive' WHERE tenant_id=? AND user_id=?")->execute([$a,$uid]);
 rejects(fn()=>hd_public_account($a,$c),'Vínculo revogado não reativado');
 $p->prepare("INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,'super_admin')")->execute(['Teste admin',$tag.'admin@example.invalid',password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT)]);$users[]=(int)$p->lastInsertId();
 rejects(fn()=>hd_public_account($a,['email'=>$tag.'admin@example.invalid','name'=>'Teste','intent'=>'new']),'Superadministrador não acessa por código público');
}finally{if($p->inTransaction())$p->rollBack();foreach($tenants as $tid)foreach(['hd_notifications','hd_submissions','hd_attachments','hd_reads','hd_messages','hd_tickets','hd_categories','hd_team_members','hd_teams','audit_logs','hd_public_portals','company_memberships'] as $table)$p->prepare('DELETE FROM '.$table.' WHERE tenant_id=?')->execute([$tid]);foreach($users as $id)$p->prepare('DELETE FROM users WHERE id=?')->execute([$id]);foreach($tenants as $tid)$p->prepare('DELETE FROM tenants WHERE id=?')->execute([$tid]);}
