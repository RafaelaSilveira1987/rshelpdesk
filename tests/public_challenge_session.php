<?php
// Real PHP file-session persistence across close/reopen; no SMTP or SQL.
require __DIR__.'/../app/Core/Env.php';require __DIR__.'/../app/Core/Csrf.php';require __DIR__.'/../app/public_access.php';
$count=0;$out=[];function ok($v,$label){global $count,$out;if(!$v)throw new RuntimeException($label);$count++;$out[]='[OK] '.$label;}
function rejects(&$s,$tid,$ref,$code,$now,$fragment){try{hd_public_verify_challenge($s,$tid,$ref,$code,$now);}catch(DomainException $e){ok(str_contains($e->getMessage(),$fragment),$fragment);return;}throw new RuntimeException('Unexpected approval');}
$dir=sys_get_temp_dir().'/hd-session-'.bin2hex(random_bytes(8));mkdir($dir,0700);session_save_path($dir);ini_set('session.use_cookies','0');ini_set('session.cache_limiter','');ini_set('session.use_strict_mode','1');
try{
 session_start();$id=session_id();$now=time();$c=hd_public_challenge(2,'aluno@example.invalid','Aluno','new','00123456',$now);$ref=$c['reference'];$_SESSION['public_challenge']=$c;$csrf=\App\Core\Csrf::token();ok(session_write_close(),'Grava sessão antes do redirecionamento');
 session_id($id);session_start();ok(\App\Core\Csrf::validate($csrf),'CSRF persiste na sessão reaberta');ok($_SESSION['public_challenge']['reference']===$ref,'Referência persiste na sessão reaberta');
 rejects($_SESSION,3,$ref,'00123456',$now,'não está nesta sessão');
 rejects($_SESSION,2,'000000000000','00123456',$now,'solicitação anterior');ok($_SESSION['public_challenge']['attempts']===0,'Tela antiga não consome tentativa');
 rejects($_SESSION,2,$ref,'11111111',$now,'Código incorreto');ok($_SESSION['public_challenge']['attempts']===1,'Tentativa incorreta contada');session_write_close();session_id($id);session_start();ok($_SESSION['public_challenge']['attempts']===1,'Tentativa persiste após reabrir sessão');
 $result=hd_public_verify_challenge($_SESSION,2,$ref,'00123456',$now);ok($result['email']==='aluno@example.invalid','Código correto confirma com zeros iniciais');ok(!isset($_SESSION['public_challenge']),'Código consumido uma única vez');session_write_close();session_id($id);session_start();rejects($_SESSION,2,$ref,'00123456',$now,'não está nesta sessão');
 $_SESSION['public_challenge']=hd_public_challenge(2,'aluno@example.invalid','Aluno','new','00123456',$now);$new=$_SESSION['public_challenge']['reference'];ok($new!==$ref,'Nova emissão possui referência diferente');rejects($_SESSION,2,$new,'00123456',$now+600,'expirou');$_SESSION['public_challenge']['attempts']=4;rejects($_SESSION,2,$new,'11111111',$now,'Limite de tentativas');rejects($_SESSION,2,$new,'00123456',$now,'Limite de tentativas');
 session_destroy();
}finally{if(session_status()===PHP_SESSION_ACTIVE)session_write_close();foreach(glob($dir.'/*')?:[] as $f)unlink($f);rmdir($dir);}
echo implode("\n",$out)."\n$count verificações de sessão PHP OK (sem MySQL/SMTP).\n";
