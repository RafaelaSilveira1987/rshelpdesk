<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/../app/security.php';
require __DIR__.'/../app/export.php';
$count=0;
function verify(bool $ok,string $label):void{global $count;if(!$ok){fwrite(STDERR,"[FAIL] $label\n");exit(1);}echo "[OK] $label\n";$count++;}
verify(hd_cookie_options('http://rshelpdesk.test')['secure']===false,'HTTP local permitido');
$c=hd_cookie_options('https://rsdigitallab.com/helpdesk/');verify($c['secure']&&$c['httponly']&&$c['samesite']==='Lax'&&$c['path']==='/helpdesk','Cookie HTTPS por APP_URL, restrito ao prefixo');
verify(hd_cookie_options('https://example.test')['path']==='/','Domínio dedicado usa /');
foreach(['ftp://example.test','https://example.test/?x=1','https://user:pass@example.test','https://example.test/../a','https://example.test/a%2Fb','/helpdesk'] as $bad){try{hd_app_url($bad);verify(false,'URL inválida');}catch(RuntimeException $e){verify(true,'URL inválida rejeitada');}}
verify(hd_login_window(1799)===900&&hd_login_window(1800)===1800,'Janela de 15 minutos');
verify(hd_login_limit_key(' A@EXAMPLE.TEST ','127.0.0.1')===hd_login_limit_key('a@example.test','127.0.0.1'),'Chave de login normalizada');
verify(hd_login_limit_key('a@example.test','127.0.0.1')!==hd_login_limit_key('a@example.test','127.0.0.2'),'Endereço remoto separado');
verify(hd_login_limit_key('a@example.test','127.0.0.1')!==hd_login_limit_key('b@example.test','127.0.0.1'),'Conta separada');
foreach(['=1+1','  +cmd','@SUM(1)','-2',"\t=1", "\nhello"] as $s)verify(hd_csv_cell($s)==="'".$s,'Neutralização de fórmula CSV');
verify(hd_csv_cell('RS Connect')==='RS Connect'&&hd_csv_cell(42)==='42','Dados comuns preservados');
$stream=fopen('php://temp','w+');hd_csv_write($stream,['Empresa','Total'],[['A; B',1],['=1',0]]);rewind($stream);$csv=stream_get_contents($stream);fclose($stream);verify(str_starts_with($csv,"\xEF\xBB\xBF")&&str_contains($csv,'"A; B";1')&&str_contains($csv,"'=1;0"),'CSV UTF-8, separador e escape');
foreach(['global','team','portal'] as $mode)foreach(['super_admin','admin','technician','requester'] as $role)foreach(['reports','productivity','tickets'] as $page)verify(hd_export_allowed($mode,$role,$page)===($mode==='global'&&$role==='super_admin'&&$page!=='tickets'),'Exportação: '.$mode.' '.$role.' '.$page);
echo "$count verificações de implantação e exportação OK (sem MySQL).\n";
