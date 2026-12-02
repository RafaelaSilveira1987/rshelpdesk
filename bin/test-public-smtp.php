<?php
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/bootstrap.php';require __DIR__.'/../app/public_access.php';
try{$cfg=hd_public_mail_config();if(!$cfg)throw new RuntimeException('SMTP não configurado ou acesso público desabilitado.');echo 'E-mail de teste: ';$email=hd_public_email(trim(fgets(STDIN)));hd_public_send_code($cfg,$email,str_pad((string)random_int(0,99999999),8,'0',STR_PAD_LEFT));echo "[OK] SMTP aceitou mensagem de teste. Confira a caixa de entrada; este código não autentica.\n";}catch(Throwable $e){fwrite(STDERR,"[FAIL] Não foi possível enviar. Confira host, porta, TLS, usuário, senha e remetente.\n");exit(1);}
