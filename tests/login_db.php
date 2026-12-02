<?php
// Optional integration test. Creates one randomly named synthetic key, then deletes it.
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/bootstrap.php';require __DIR__.'/../app/security.php';
$p=db();$key=hash('sha256',random_bytes(32));$now=1800000000;$success=false;
try{
 for($i=1;$i<=8;$i++)if(!hd_login_reserve($p,$key,$now))throw new RuntimeException('Tentativa válida bloqueada: '.$i);
 if(hd_login_reserve($p,$key,$now))throw new RuntimeException('Nona tentativa não bloqueada.');
 if(!hd_login_reserve($p,$key,$now+900))throw new RuntimeException('Nova janela bloqueada.');
 hd_login_clear($p,$key,$now+900);
 if(!hd_login_reserve($p,$key,$now+900))throw new RuntimeException('Limpeza da chave falhou.');
 echo "[OK] Limite, janela e limpeza no banco real.\n";$success=true;
}finally{$p->prepare('DELETE FROM hd_login_attempts WHERE attempt_key=?')->execute([$key]);}
exit($success?0:1);
