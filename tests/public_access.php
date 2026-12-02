<?php
require __DIR__.'/../app/Core/Env.php';require __DIR__.'/../app/Core/Csrf.php';function e(string $s):string{return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}require __DIR__.'/../app/security.php';require __DIR__.'/../app/tenant.php';require __DIR__.'/../app/public_access.php';
$count=0;function ok($v,$s){global $count;if(!$v)throw new RuntimeException($s);$count++;echo "[OK] $s\n";}
function rejects($f,$s){try{$f();}catch(DomainException){ok(true,$s);return;}ok(false,$s);}
foreach(['restricted','public','hybrid'] as $m)ok(hd_public_mode_value($m)===$m,'Modalidade '.$m);
foreach(['admin','',[],null] as $m)rejects(fn()=>hd_public_mode_value($m),'Modalidade inválida');
foreach(["a@b.com\r\nBcc:x@y.com",'a','',[],null] as $email)rejects(fn()=>hd_public_email($email),'E-mail inválido');
ok(hd_public_email(' ALUNO@EXAMPLE.COM ')==='aluno@example.com','Normalização de e-mail');
$now=1800000000;$c=hd_public_challenge(2,'aluno@example.com','Aluno','new','00012345',$now);
ok(!isset($c['code'])&&$c['digest']!=='00012345','Código não armazenado em claro');
ok(!hd_public_check($c,3,'00012345',$now),'Outro ambiente não valida código');
ok(!hd_public_check($c,2,'12345',$now),'Código incompleto rejeitado');
ok(hd_public_check($c,2,'00012345',$now),'Código correto com zeros iniciais');
$c=hd_public_challenge(2,'aluno@example.com','Aluno','new','00012345',$now);ok(!hd_public_check($c,2,'00012345',$now+600),'Expiração em 10 minutos');
for($i=0;$i<5;$i++)ok(!hd_public_check($c,2,'11111111',$now),'Tentativa incorreta '.($i+1));ok(!hd_public_check($c,2,'00012345',$now),'Bloqueio após 5 tentativas');
foreach(['super_admin','admin','technician','requester'] as $role){$a=['role'=>$role,'status'=>'active'];ok(hd_public_account_eligible($a,null)===($role==='requester'),'Conta global '.$role);}
$a=['role'=>'requester','status'=>'active'];ok(hd_public_account_eligible($a,['role'=>'requester','status'=>'active']),'Reutiliza vínculo ativo');ok(!hd_public_account_eligible($a,['role'=>'requester','status'=>'inactive']),'Não reativa vínculo desativado');ok(!hd_public_account_eligible($a,['role'=>'admin','status'=>'active']),'Não converte vínculo administrativo');ok(!hd_public_account_eligible(['role'=>'requester','status'=>'inactive'],null),'Não reativa conta desativada');
$s=['public_portal'=>['tid'=>2,'expires'=>$now+60]];$t=['id'=>2];
ok(hd_public_session_allows($s,$t,'portal',$a,'hybrid',$now),'Sessão de solicitante na empresa correta');ok(!hd_public_session_allows($s,['id'=>3],'portal',$a,'hybrid',$now),'Outra empresa bloqueada');ok(!hd_public_session_allows($s,$t,'team',['role'=>'admin'],'hybrid',$now),'Equipe bloqueada');ok(!hd_public_session_allows($s,null,'global',['role'=>'super_admin'],'hybrid',$now),'Admin global bloqueado');ok(!hd_public_session_allows($s,$t,'portal',$a,'restricted',$now),'Restrição revoga acesso');ok(!hd_public_session_allows($s,$t,'portal',$a,'public',$now+60),'Sessão expirada');ok(hd_public_session_allows([],$t,'team',['role'=>'admin'],'restricted',$now),'Login convencional preservado');
$_ENV['HD_PUBLIC_ENABLED']='false';ok(!hd_public_available('hybrid'),'Gate desligado');$_ENV['HD_PUBLIC_ENABLED']='true';$_ENV['HD_SMTP_HOST']='smtp.example.invalid';$_ENV['HD_SMTP_PORT']='25';$_ENV['HD_SMTP_USER']='fake';$_ENV['HD_SMTP_PASSWORD']='fake';$_ENV['HD_SMTP_FROM']='support@example.invalid';ok(hd_public_mail_config()===null,'SMTP sem TLS recusado');$_ENV['HD_SMTP_PORT']='465';ok(hd_public_available('hybrid')&&!hd_public_available('restricted'),'Gate e política por empresa');
$_SESSION=[];$url='https://example.invalid/helpdesk/empresa';$error='';$publicMode='hybrid';foreach(['','new','follow','verify'] as $publicAccess){ob_start();require __DIR__.'/../app/public_access_view.php';$html=ob_get_clean();ok(str_contains($html,$url),'Rota com prefixo: '.$publicAccess);if($publicAccess!=='')ok(preg_match('/name="_token" value="([a-f0-9]{64})"/',$html,$m)===1&&\App\Core\Csrf::validate($m[1]),'CSRF real: '.$publicAccess);}
echo "$count verificações de acesso público OK (sem MySQL e sem SMTP real).\n";
